<?php
/**
 * Usage reference repository.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Repositories;

use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Entities\Reference;
use MediaFileFixer\Database\Tables;
use MediaFileFixer\Usage\ObjectType;
use MediaFileFixer\Usage\ReferenceData;
use MediaFileFixer\Usage\ReferenceType;

defined( 'ABSPATH' ) || exit;

/**
 * Persistence for the usage index ("where is this media used?").
 */
class ReferenceRepository extends Repository {

	/**
	 * Records a usage location seen in a scan (idempotent per location + resource).
	 *
	 * @param int           $resource_id            Resource ID.
	 * @param string        $resource_identity_hash Resource identity hash (part of the reference hash).
	 * @param ReferenceData $data                   Location.
	 * @param int           $scan_id                Scan ID.
	 * @return int Reference ID.
	 * @throws DatabaseException When the row cannot be written or read back.
	 */
	public function upsert( int $resource_id, string $resource_identity_hash, ReferenceData $data, int $scan_id ): int {
		$wpdb     = $this->wpdb;
		$now      = $this->now();
		$hash     = $data->hash( $resource_identity_hash );
		$scan_id  = max( 0, $scan_id );
		$attach   = null === $data->attachment_id ? 'NULL' : (string) (int) $data->attachment_id;
		$table    = $this->table( Tables::REFERENCES );
		$template = 'INSERT INTO %i (reference_hash, resource_id, provider, source, object_type, object_id, object_subtype, field, field_path, raw_value, attachment_id, is_active, reference_type, first_seen_scan_id, last_seen_scan_id, first_seen_at, last_seen_at)'
			. ' VALUES (%s, %d, %s, %s, %s, %d, %s, %s, %s, %s, ' . $attach . ', 1, %s, %d, %d, %s, %s)'
			. ' ON DUPLICATE KEY UPDATE is_active = 1, last_seen_scan_id = GREATEST(last_seen_scan_id, %d), last_seen_at = %s, raw_value = %s, object_subtype = %s, reference_type = %s, attachment_id = ' . $attach;

		// $attach is an integer-cast ID or the NULL literal; every other value is a placeholder.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$sql = $wpdb->prepare( $template, $table, $hash, $resource_id, $data->provider, $data->source, $data->object_type, $data->object_id, $data->object_subtype, $data->field, $data->field_path_json(), $data->raw_value, $data->reference_type, $scan_id, $scan_id, $now, $now, $scan_id, $now, $data->raw_value, $data->object_subtype, $data->reference_type );

		$this->execute( $sql, 'references.upsert' );

		$id = $this->fetch_var( $wpdb->prepare( 'SELECT id FROM %i WHERE reference_hash = %s', $table, $hash ), 'references.upsert.read' );

		if ( null === $id ) {
			throw new DatabaseException( 'Reference could not be read back after upsert.' );
		}

		return (int) $id;
	}

	/**
	 * Finds a reference.
	 *
	 * @param int $id Reference ID.
	 * @return Reference|null
	 */
	public function find( int $id ): ?Reference {
		$wpdb = $this->wpdb;
		$row  = $this->fetch_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table( Tables::REFERENCES ), $id ), 'references.find' );

		return null === $row ? null : Reference::from_row( $row );
	}

	/**
	 * References of a resource.
	 *
	 * @param int         $resource_id    Resource ID.
	 * @param int         $limit          Page size (1–500).
	 * @param int         $offset         Offset.
	 * @param bool        $active_only    Only locations seen by the latest covering scan.
	 * @param string|null $reference_type ReferenceType value, or null for all types.
	 * @return Reference[]
	 */
	public function for_resource( int $resource_id, int $limit = 50, int $offset = 0, bool $active_only = true, ?string $reference_type = null ): array {
		$wpdb  = $this->wpdb;
		$table = $this->table( Tables::REFERENCES );
		$limit = max( 1, min( 500, $limit ) );

		$sql = null === $reference_type
			? $wpdb->prepare( 'SELECT * FROM %i WHERE resource_id = %d AND is_active >= %d ORDER BY object_type ASC, object_id ASC, id ASC LIMIT %d OFFSET %d', $table, $resource_id, $active_only ? 1 : 0, $limit, max( 0, $offset ) )
			: $wpdb->prepare( 'SELECT * FROM %i WHERE resource_id = %d AND is_active >= %d AND reference_type = %s ORDER BY object_type ASC, object_id ASC, id ASC LIMIT %d OFFSET %d', $table, $resource_id, $active_only ? 1 : 0, ReferenceType::assert_valid( $reference_type ), $limit, max( 0, $offset ) );

		return array_map( array( Reference::class, 'from_row' ), $this->fetch_all( $sql, 'references.for_resource' ) );
	}

	/**
	 * Distinct sources of active usage references per resource (e.g. post_content, featured_image).
	 *
	 * @param int[] $resource_ids Resource IDs (batch).
	 * @return array<int, string[]> Resource ID => sources.
	 */
	public function usage_sources( array $resource_ids ): array {
		$ids    = array_values( array_unique( array_filter( array_map( 'intval', $resource_ids ) ) ) );
		$wpdb   = $this->wpdb;
		$result = array();

		foreach ( array_chunk( $ids, 200 ) as $chunk ) {
			// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- %d list sized to the int-cast chunk.
			$sql = $wpdb->prepare(
				'SELECT resource_id, source FROM %i WHERE resource_id IN (' . $this->placeholders( $chunk ) . ') AND is_active = 1 AND reference_type = %s GROUP BY resource_id, source',
				array_merge( array( $this->table( Tables::REFERENCES ) ), $chunk, array( ReferenceType::USAGE ) )
			);
			// phpcs:enable

			foreach ( $this->fetch_all( $sql, 'references.usage_sources' ) as $row ) {
				$result[ (int) $row['resource_id'] ][] = (string) $row['source'];
			}
		}

		return $result;
	}

	/**
	 * Number of references of a resource — by default active **usages** ("Used in N locations").
	 *
	 * @param int         $resource_id    Resource ID.
	 * @param bool        $active_only    Only active references.
	 * @param string|null $reference_type ReferenceType value, or null for all types.
	 * @return int
	 */
	public function count_for_resource( int $resource_id, bool $active_only = true, ?string $reference_type = ReferenceType::USAGE ): int {
		$wpdb  = $this->wpdb;
		$table = $this->table( Tables::REFERENCES );

		$sql = null === $reference_type
			? $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE resource_id = %d AND is_active >= %d', $table, $resource_id, $active_only ? 1 : 0 )
			: $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE resource_id = %d AND is_active >= %d AND reference_type = %s', $table, $resource_id, $active_only ? 1 : 0, ReferenceType::assert_valid( $reference_type ) );

		return (int) $this->fetch_var( $sql, 'references.count_for_resource' );
	}

	/**
	 * Marks one reference as no longer active (a repair moved that usage elsewhere).
	 *
	 * The row keeps its history, exactly as the end-of-scan sweep leaves rows it no longer sees.
	 *
	 * @param int $id Reference ID.
	 * @return void
	 */
	public function deactivate( int $id ): void {
		$this->update_rows( Tables::REFERENCES, array( 'is_active' => 0 ), array( 'id' => $id ), 'references.deactivate' );
	}

	/**
	 * Marks one reference as active again (a failed repair was undone).
	 *
	 * @param int $id Reference ID.
	 * @return void
	 */
	public function activate( int $id ): void {
		$this->update_rows( Tables::REFERENCES, array( 'is_active' => 1 ), array( 'id' => $id ), 'references.activate' );
	}

	/**
	 * Number of distinct objects holding active **usage** references of a resource
	 * ("used in 8 locations across 5 items").
	 *
	 * @param int  $resource_id Resource ID.
	 * @param bool $active_only Only active references.
	 * @return int
	 */
	public function count_objects_for_resource( int $resource_id, bool $active_only = true ): int {
		$wpdb = $this->wpdb;

		return (int) $this->fetch_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM (SELECT DISTINCT object_type, object_id FROM %i WHERE resource_id = %d AND is_active >= %d AND reference_type = %s) AS objects',
				$this->table( Tables::REFERENCES ),
				$resource_id,
				$active_only ? 1 : 0,
				ReferenceType::USAGE
			),
			'references.count_objects_for_resource'
		);
	}

	/**
	 * Active references seen by a scan (progress counter; uses the active_seen index).
	 *
	 * @param int $scan_id Scan ID.
	 * @return int
	 */
	public function count_seen_by_scan( int $scan_id ): int {
		$wpdb = $this->wpdb;

		return (int) $this->fetch_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE is_active = 1 AND last_seen_scan_id = %d', $this->table( Tables::REFERENCES ), $scan_id ),
			'references.count_seen_by_scan'
		);
	}

	/**
	 * Media references held by one object (post, term, …).
	 *
	 * @param string $object_type ObjectType value.
	 * @param int    $object_id   Object ID.
	 * @param bool   $active_only Only active references.
	 * @param int    $limit       Maximum rows.
	 * @return Reference[]
	 */
	public function for_object( string $object_type, int $object_id, bool $active_only = true, int $limit = 500 ): array {
		$wpdb = $this->wpdb;
		$rows = $this->fetch_all(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE object_type = %s AND object_id = %d AND is_active >= %d ORDER BY id ASC LIMIT %d',
				$this->table( Tables::REFERENCES ),
				ObjectType::assert_valid( $object_type ),
				$object_id,
				$active_only ? 1 : 0,
				max( 1, $limit )
			),
			'references.for_object'
		);

		return array_map( array( Reference::class, 'from_row' ), $rows );
	}

	/**
	 * Deactivates references a **successfully completed** scan did not see, limited to the scope it covered.
	 *
	 * Callers must only use this after a scan completed its whole discovery scope (CLAUDE.md principle 13).
	 * Call repeatedly until it returns 0 (batched). References are deactivated, never deleted.
	 *
	 * @param int               $scan_id Completed scan ID.
	 * @param array<int, array> $scope   Entries [provider, source|null, object_subtype|null].
	 * @param int               $limit   Maximum rows per scope entry per call.
	 * @return int References deactivated.
	 */
	public function deactivate_unseen( int $scan_id, array $scope, int $limit = 1000 ): int {
		$wpdb        = $this->wpdb;
		$table       = $this->table( Tables::REFERENCES );
		$limit       = max( 1, $limit );
		$deactivated = 0;

		foreach ( $scope as $entry ) {
			$provider = (string) ( $entry[0] ?? '' );
			$source   = isset( $entry[1] ) ? (string) $entry[1] : null;
			$subtype  = isset( $entry[2] ) ? (string) $entry[2] : null;

			if ( '' === $provider ) {
				continue;
			}

			if ( null === $source ) {
				$sql = $wpdb->prepare( 'UPDATE %i SET is_active = 0 WHERE is_active = 1 AND last_seen_scan_id < %d AND provider = %s LIMIT %d', $table, $scan_id, $provider, $limit );
			} elseif ( null === $subtype ) {
				$sql = $wpdb->prepare( 'UPDATE %i SET is_active = 0 WHERE is_active = 1 AND last_seen_scan_id < %d AND provider = %s AND source = %s LIMIT %d', $table, $scan_id, $provider, $source, $limit );
			} else {
				$sql = $wpdb->prepare( 'UPDATE %i SET is_active = 0 WHERE is_active = 1 AND last_seen_scan_id < %d AND provider = %s AND source = %s AND object_subtype = %s LIMIT %d', $table, $scan_id, $provider, $source, $subtype, $limit );
			}

			$deactivated += $this->execute( $sql, 'references.deactivate_unseen' );
		}

		return $deactivated;
	}
}
