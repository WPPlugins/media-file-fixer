<?php
/**
 * Repair history repository.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Repositories;

use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Entities\Repair;
use MediaFileFixer\Database\Entities\RepairItem;
use MediaFileFixer\Database\Entities\RepairSnapshot;
use MediaFileFixer\Database\Tables;
use MediaFileFixer\Repair\RepairItemStatus;
use MediaFileFixer\Repair\RepairScope;
use MediaFileFixer\Repair\RepairStatus;
use MediaFileFixer\Repair\VerificationStatus;
use MediaFileFixer\Usage\ObjectType;

defined( 'ABSPATH' ) || exit;

/**
 * Persistence for repairs, field snapshots and per-location items (CLAUDE.md ADR-027).
 *
 * Phase 2 provides storage only; the repair engine (Analyze → Preview → Snapshot → Repair →
 * Verify → Log) is built in Phase 7.
 */
class RepairRepository extends Repository {

	/**
	 * Largest snapshot value stored (bytes). Larger values make the repair refuse to proceed.
	 */
	const MAX_SNAPSHOT_BYTES = 8388608;

	/**
	 * Allowed snapshot value formats.
	 */
	const VALUE_FORMATS = array( 'raw', 'serialized', 'json', 'file' );

	/**
	 * Creates a pending repair.
	 *
	 * @param string               $action      Action key ([a-z0-9_], ≤ 40).
	 * @param string               $scope       RepairScope value.
	 * @param int|null             $resource_id Affected resource.
	 * @param int|null             $issue_id    Addressed issue.
	 * @param array<string, mixed> $parameters  Inputs.
	 * @param int                  $user_id     User ID.
	 * @return Repair
	 * @throws \InvalidArgumentException For an invalid action key.
	 */
	public function create( string $action, string $scope, ?int $resource_id, ?int $issue_id, array $parameters, int $user_id ): Repair {
		if ( ! preg_match( '/^[a-z0-9_]{1,40}$/', $action ) ) {
			throw new \InvalidArgumentException( 'Invalid repair action.' );
		}

		$now = $this->now();
		$id  = $this->insert_row(
			Tables::REPAIRS,
			array(
				'action'              => $action,
				'status'              => RepairStatus::PENDING,
				'scope'               => RepairScope::assert_valid( $scope ),
				'resource_id'         => null === $resource_id ? null : $resource_id,
				'issue_id'            => null === $issue_id ? null : $issue_id,
				'parameters'          => $this->encode_json( $parameters ),
				'verification_status' => VerificationStatus::PENDING,
				'user_id'             => max( 0, $user_id ),
				'created_at'          => $now,
				'updated_at'          => $now,
			),
			'repairs.create'
		);

		return $this->require_repair( $id );
	}

	/**
	 * Finds a repair.
	 *
	 * @param int $id Repair ID.
	 * @return Repair|null
	 */
	public function find( int $id ): ?Repair {
		$wpdb = $this->wpdb;
		$row  = $this->fetch_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table( Tables::REPAIRS ), $id ), 'repairs.find' );

		return null === $row ? null : Repair::from_row( $row );
	}

	/**
	 * Moves a repair to a new status (compare-and-set).
	 *
	 * @param int                       $id      Repair ID.
	 * @param string                    $to      RepairStatus value.
	 * @param int|null                  $user_id Acting user (recorded for rollbacks).
	 * @param array<string, mixed>|null $result  Outcome summary.
	 * @param string|null               $error   Error summary.
	 * @return Repair
	 * @throws DatabaseException When the repair is missing or changed concurrently. An
	 *                           InvalidStateException is raised for disallowed transitions.
	 */
	public function transition( int $id, string $to, ?int $user_id = null, ?array $result = null, ?string $error = null ): Repair {
		$repair = $this->require_repair( $id );

		RepairStatus::assert_transition( $repair->status, $to );

		if ( $repair->status === $to ) {
			return $repair;
		}

		$now  = $this->now();
		$data = array(
			'status'     => $to,
			'updated_at' => $now,
		);

		if ( RepairStatus::RUNNING === $to ) {
			$data['started_at'] = $now;
		}

		if ( in_array( $to, array( RepairStatus::COMPLETED, RepairStatus::PARTIAL, RepairStatus::FAILED, RepairStatus::CANCELLED ), true ) ) {
			$data['finished_at'] = $now;
		}

		if ( RepairStatus::ROLLED_BACK === $to ) {
			$data['rolled_back_at'] = $now;
			$data['rolled_back_by'] = null === $user_id ? null : max( 0, $user_id );
		}

		if ( null !== $result ) {
			$data['result'] = $this->encode_json( $result );
		}

		if ( null !== $error ) {
			$data['last_error'] = substr( sanitize_text_field( $error ), 0, 1000 );
		}

		$affected = $this->update_rows(
			Tables::REPAIRS,
			$data,
			array(
				'id'     => $id,
				'status' => $repair->status,
			),
			'repairs.transition'
		);

		if ( 1 !== $affected ) {
			throw new DatabaseException( 'Repair status changed concurrently.' );
		}

		return $this->require_repair( $id );
	}

	/**
	 * Updates item counters.
	 *
	 * @param int $id        Repair ID.
	 * @param int $total     Locations targeted.
	 * @param int $succeeded Locations applied.
	 * @param int $failed    Locations failed.
	 * @return void
	 */
	public function update_counts( int $id, int $total, int $succeeded, int $failed ): void {
		$this->update_rows(
			Tables::REPAIRS,
			array(
				'items_total'     => max( 0, $total ),
				'items_succeeded' => max( 0, $succeeded ),
				'items_failed'    => max( 0, $failed ),
				'updated_at'      => $this->now(),
			),
			array( 'id' => $id ),
			'repairs.update_counts'
		);
	}

	/**
	 * Records the verification result.
	 *
	 * @param int    $id     Repair ID.
	 * @param string $status VerificationStatus value.
	 * @return void
	 */
	public function set_verification( int $id, string $status ): void {
		$this->update_rows(
			Tables::REPAIRS,
			array(
				'verification_status' => VerificationStatus::assert_valid( $status ),
				'updated_at'          => $this->now(),
			),
			array( 'id' => $id ),
			'repairs.set_verification'
		);
	}

	/**
	 * Stores the original value of a field once per repair (idempotent).
	 *
	 * @param int    $repair_id    Repair ID.
	 * @param string $object_type  ObjectType value.
	 * @param int    $object_id    Object ID.
	 * @param string $field        Field.
	 * @param string $value_before Original value.
	 * @param string $format       raw, serialized, json or file.
	 * @return RepairSnapshot
	 * @throws \InvalidArgumentException For an invalid format or field.
	 * @throws DatabaseException When the value is too large (the repair must not proceed) or cannot be stored.
	 */
	public function add_snapshot( int $repair_id, string $object_type, int $object_id, string $field, string $value_before, string $format = 'raw' ): RepairSnapshot {
		ObjectType::assert_valid( $object_type );

		if ( ! in_array( $format, self::VALUE_FORMATS, true ) || strlen( $field ) > 191 ) {
			throw new \InvalidArgumentException( 'Invalid snapshot format or field.' );
		}

		if ( strlen( $value_before ) > self::MAX_SNAPSHOT_BYTES ) {
			throw new DatabaseException( 'Snapshot value too large; refusing to modify this field.' );
		}

		$key      = self::snapshot_key( $repair_id, $object_type, $object_id, $field );
		$existing = $this->find_snapshot_by_key( $key );

		if ( null !== $existing ) {
			return $existing;
		}

		$this->insert_row(
			Tables::REPAIR_SNAPSHOTS,
			array(
				'repair_id'       => $repair_id,
				'object_type'     => $object_type,
				'object_id'       => max( 0, $object_id ),
				'field'           => $field,
				'snapshot_key'    => $key,
				'value_before'    => $value_before,
				'value_format'    => $format,
				'checksum_before' => hash( 'sha256', $value_before ),
				'created_at'      => $this->now(),
			),
			'repairs.add_snapshot'
		);

		$snapshot = $this->find_snapshot_by_key( $key );

		if ( null === $snapshot ) {
			throw new DatabaseException( 'Snapshot could not be read back.' );
		}

		return $snapshot;
	}

	/**
	 * Stores the checksum of the value the repair wrote (for rollback conflict detection).
	 *
	 * @param int    $snapshot_id Snapshot ID.
	 * @param string $value_after Value written by the repair.
	 * @return void
	 */
	public function set_snapshot_after( int $snapshot_id, string $value_after ): void {
		$this->update_rows( Tables::REPAIR_SNAPSHOTS, array( 'checksum_after' => hash( 'sha256', $value_after ) ), array( 'id' => $snapshot_id ), 'repairs.set_snapshot_after' );
	}

	/**
	 * Adds a per-location item.
	 *
	 * @param int                  $repair_id    Repair ID.
	 * @param array<string, mixed> $location     provider, source, object_type, object_id, field, field_path (array).
	 * @param string|null          $old_value    Reference before.
	 * @param string|null          $new_value    Reference after.
	 * @param int|null             $snapshot_id  Snapshot ID.
	 * @param int|null             $reference_id Reference ID.
	 * @return int Item ID.
	 */
	public function add_item( int $repair_id, array $location, ?string $old_value, ?string $new_value, ?int $snapshot_id = null, ?int $reference_id = null ): int {
		$now = $this->now();

		return $this->insert_row(
			Tables::REPAIR_ITEMS,
			array(
				'repair_id'    => $repair_id,
				'snapshot_id'  => $snapshot_id,
				'reference_id' => $reference_id,
				'provider'     => substr( sanitize_key( (string) ( $location['provider'] ?? '' ) ), 0, 64 ),
				'source'       => substr( sanitize_key( (string) ( $location['source'] ?? '' ) ), 0, 64 ),
				'object_type'  => ObjectType::assert_valid( (string) ( $location['object_type'] ?? '' ) ),
				'object_id'    => max( 0, (int) ( $location['object_id'] ?? 0 ) ),
				'field'        => substr( (string) ( $location['field'] ?? '' ), 0, 191 ),
				'field_path'   => $this->encode_json( (array) ( $location['field_path'] ?? array() ), 2048 ),
				'old_value'    => $old_value,
				'new_value'    => $new_value,
				'status'       => RepairItemStatus::PENDING,
				'created_at'   => $now,
				'updated_at'   => $now,
			),
			'repairs.add_item'
		);
	}

	/**
	 * Moves an item to a new status.
	 *
	 * @param int         $item_id Item ID.
	 * @param string      $to      RepairItemStatus value.
	 * @param string|null $error   Error message.
	 * @return RepairItem
	 * @throws DatabaseException When the item is missing or changed concurrently.
	 */
	public function transition_item( int $item_id, string $to, ?string $error = null ): RepairItem {
		$item = $this->find_item( $item_id );

		if ( null === $item ) {
			throw new DatabaseException( 'Repair item not found.' );
		}

		RepairItemStatus::assert_transition( $item->status, $to );

		$data = array(
			'status'     => $to,
			'updated_at' => $this->now(),
		);

		if ( null !== $error ) {
			$data['error_message'] = substr( sanitize_text_field( $error ), 0, 1000 );
		}

		if ( $item->status !== $to && 1 !== $this->update_rows(
			Tables::REPAIR_ITEMS,
			$data,
			array(
				'id'     => $item_id,
				'status' => $item->status,
			),
			'repairs.transition_item'
		) ) {
			throw new DatabaseException( 'Repair item changed concurrently.' );
		}

		return $this->find_item( $item_id );
	}

	/**
	 * Items of a repair.
	 *
	 * @param int $repair_id Repair ID.
	 * @return RepairItem[]
	 */
	public function items( int $repair_id ): array {
		$wpdb = $this->wpdb;
		$rows = $this->fetch_all( $wpdb->prepare( 'SELECT * FROM %i WHERE repair_id = %d ORDER BY id ASC', $this->table( Tables::REPAIR_ITEMS ), $repair_id ), 'repairs.items' );

		return array_map( array( RepairItem::class, 'from_row' ), $rows );
	}

	/**
	 * Snapshots of a repair.
	 *
	 * @param int $repair_id Repair ID.
	 * @return RepairSnapshot[]
	 */
	public function snapshots( int $repair_id ): array {
		$wpdb = $this->wpdb;
		$rows = $this->fetch_all( $wpdb->prepare( 'SELECT * FROM %i WHERE repair_id = %d ORDER BY id ASC', $this->table( Tables::REPAIR_SNAPSHOTS ), $repair_id ), 'repairs.snapshots' );

		return array_map( array( RepairSnapshot::class, 'from_row' ), $rows );
	}

	/**
	 * Repair history of a resource, newest first.
	 *
	 * @param int $resource_id Resource ID.
	 * @param int $limit       Maximum rows.
	 * @return Repair[]
	 */
	public function for_resource( int $resource_id, int $limit = 20 ): array {
		$wpdb = $this->wpdb;
		$rows = $this->fetch_all(
			$wpdb->prepare( 'SELECT * FROM %i WHERE resource_id = %d ORDER BY id DESC LIMIT %d', $this->table( Tables::REPAIRS ), $resource_id, max( 1, $limit ) ),
			'repairs.for_resource'
		);

		return array_map( array( Repair::class, 'from_row' ), $rows );
	}

	/**
	 * A page of repairs joined with the file they changed, newest first.
	 *
	 * @param array<string, mixed> $filters Filters (see `list_conditions()`).
	 * @param int                  $limit   Page size (1–100).
	 * @param int                  $offset  Offset.
	 * @return array<int, array<string, mixed>> Rows with repair columns and resource columns prefixed `resource_`.
	 */
	public function list_with_resources( array $filters, int $limit, int $offset ): array {
		list( $where, $params ) = $this->list_conditions( $filters );
		$wpdb                   = $this->wpdb;

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- Conditions are allowlisted fragments with placeholders.
		$sql = $wpdb->prepare(
			'SELECT p.*, r.file_name AS resource_file_name, r.url AS resource_url, r.media_type AS resource_media_type, r.location AS resource_location, r.attachment_id AS resource_attachment_id FROM %i p LEFT JOIN %i r ON r.id = p.resource_id WHERE ' . $where . ' ORDER BY p.id DESC LIMIT %d OFFSET %d',
			array_merge( array( $this->table( Tables::REPAIRS ), $this->table( Tables::RESOURCES ) ), $params, array( max( 1, min( 100, $limit ) ), max( 0, $offset ) ) )
		);
		// phpcs:enable

		return $this->fetch_all( $sql, 'repairs.list_with_resources' );
	}

	/**
	 * Number of repairs matching list filters.
	 *
	 * @param array<string, mixed> $filters Filters (see `list_conditions()`).
	 * @return int
	 */
	public function count_with_resources( array $filters ): int {
		list( $where, $params ) = $this->list_conditions( $filters );
		$wpdb                   = $this->wpdb;

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- Conditions built from placeholders only.
		$sql = $wpdb->prepare(
			'SELECT COUNT(*) FROM %i p LEFT JOIN %i r ON r.id = p.resource_id WHERE ' . $where,
			array_merge( array( $this->table( Tables::REPAIRS ), $this->table( Tables::RESOURCES ) ), $params )
		);
		// phpcs:enable

		return (int) $this->fetch_var( $sql, 'repairs.count_with_resources' );
	}

	/**
	 * Repair counts per status for the other filters in force (all statuses present, zero-filled).
	 *
	 * @param array<string, mixed> $filters Filters; `status` is ignored.
	 * @return array<string, int>
	 */
	public function counts_by_status( array $filters = array() ): array {
		unset( $filters['status'] );
		list( $where, $params ) = $this->list_conditions( $filters );
		$wpdb                   = $this->wpdb;

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- Conditions built from placeholders only.
		$sql = $wpdb->prepare(
			'SELECT p.status AS grouped, COUNT(*) AS total FROM %i p LEFT JOIN %i r ON r.id = p.resource_id WHERE ' . $where . ' GROUP BY p.status',
			array_merge( array( $this->table( Tables::REPAIRS ), $this->table( Tables::RESOURCES ) ), $params )
		);
		// phpcs:enable

		$counts = array_fill_keys( RepairStatus::all(), 0 );

		foreach ( $this->fetch_all( $sql, 'repairs.counts_by_status' ) as $row ) {
			if ( isset( $counts[ $row['grouped'] ] ) ) {
				$counts[ (string) $row['grouped'] ] = (int) $row['total'];
			}
		}

		return $counts;
	}

	/**
	 * WHERE fragment and parameters for the history list.
	 *
	 * Supported filters: `status` (RepairStatus), `action` (action key), `resource_id`,
	 * `search` (file name or URL). Unknown values are ignored rather than trusted.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	private function list_conditions( array $filters ): array {
		$where  = array( '1 = 1' );
		$params = array();
		$status = (string) ( $filters['status'] ?? '' );

		if ( '' !== $status && RepairStatus::is_valid( $status ) ) {
			$where[]  = 'p.status = %s';
			$params[] = $status;
		}

		$action = (string) ( $filters['action'] ?? '' );

		if ( '' !== $action && preg_match( '/^[a-z0-9_]{1,40}$/', $action ) ) {
			$where[]  = 'p.action = %s';
			$params[] = $action;
		}

		$resource_id = (int) ( $filters['resource_id'] ?? 0 );

		if ( $resource_id > 0 ) {
			$where[]  = 'p.resource_id = %d';
			$params[] = $resource_id;
		}

		$search = trim( (string) ( $filters['search'] ?? '' ) );

		if ( '' !== $search ) {
			$like     = '%' . $this->wpdb->esc_like( substr( $search, 0, 100 ) ) . '%';
			$where[]  = '(r.file_name LIKE %s OR r.url LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		return array( implode( ' AND ', $where ), $params );
	}

	/**
	 * Whether a repair is currently running for a resource (derived "repairing" state, ADR-025).
	 *
	 * @param int $resource_id Resource ID.
	 * @return bool
	 */
	public function is_repairing( int $resource_id ): bool {
		$wpdb = $this->wpdb;

		return null !== $this->fetch_var(
			$wpdb->prepare( 'SELECT id FROM %i WHERE resource_id = %d AND status = %s LIMIT 1', $this->table( Tables::REPAIRS ), $resource_id, RepairStatus::RUNNING ),
			'repairs.is_repairing'
		);
	}

	/**
	 * Deterministic snapshot key.
	 *
	 * @param int    $repair_id   Repair ID.
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object ID.
	 * @param string $field       Field.
	 * @return string
	 */
	public static function snapshot_key( int $repair_id, string $object_type, int $object_id, string $field ): string {
		return hash( 'sha256', implode( "\x1F", array( (string) $repair_id, $object_type, (string) $object_id, $field ) ) );
	}

	/**
	 * Finds a snapshot by key.
	 *
	 * @param string $key Snapshot key.
	 * @return RepairSnapshot|null
	 */
	private function find_snapshot_by_key( string $key ): ?RepairSnapshot {
		$wpdb = $this->wpdb;
		$row  = $this->fetch_row( $wpdb->prepare( 'SELECT * FROM %i WHERE snapshot_key = %s', $this->table( Tables::REPAIR_SNAPSHOTS ), $key ), 'repairs.find_snapshot_by_key' );

		return null === $row ? null : RepairSnapshot::from_row( $row );
	}

	/**
	 * Finds an item.
	 *
	 * @param int $id Item ID.
	 * @return RepairItem|null
	 */
	private function find_item( int $id ): ?RepairItem {
		$wpdb = $this->wpdb;
		$row  = $this->fetch_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table( Tables::REPAIR_ITEMS ), $id ), 'repairs.find_item' );

		return null === $row ? null : RepairItem::from_row( $row );
	}

	/**
	 * Finds a repair or throws.
	 *
	 * @param int $id Repair ID.
	 * @return Repair
	 * @throws DatabaseException When not found.
	 */
	private function require_repair( int $id ): Repair {
		$repair = $this->find( $id );

		if ( null === $repair ) {
			throw new DatabaseException( 'Repair not found.' );
		}

		return $repair;
	}
}
