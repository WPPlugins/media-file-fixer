<?php
/**
 * Issue repository.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Repositories;

use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Entities\Issue;
use MediaFileFixer\Database\Tables;
use MediaFileFixer\Diagnosis\IssueDetection;
use MediaFileFixer\Diagnosis\IssueResolution;
use MediaFileFixer\Diagnosis\IssueStatus;
use MediaFileFixer\Diagnosis\IssueTypes;
use MediaFileFixer\Diagnosis\Severity;
use MediaFileFixer\Media\ResourceLocation;

defined( 'ABSPATH' ) || exit;

/**
 * Persistence and lifecycle of issues (CLAUDE.md ADR-025). Scans never delete issues.
 */
class IssueRepository extends Repository {

	/**
	 * Sort keys for issue lists (never built from user input).
	 */
	const ORDER_RECENT = 'recent';

	const ORDER_OLDEST = 'oldest';

	const ORDER_SEVERITY = 'severity';

	const ORDER_FILENAME = 'filename';

	/**
	 * Records that diagnosis found an issue on a resource in a scan.
	 *
	 * - New: created open.
	 * - Open: evidence and last-detected data refreshed.
	 * - Ignored: last-detected data refreshed; stays ignored.
	 * - Resolved: reopened (reopen_count + 1).
	 *
	 * @param int            $resource_id Resource ID.
	 * @param IssueDetection $detection   Detection.
	 * @param int            $scan_id     Scan ID (0 for ad-hoc rechecks).
	 * @return Issue
	 * @throws DatabaseException When the issue cannot be written.
	 */
	public function record_detection( int $resource_id, IssueDetection $detection, int $scan_id = 0 ): Issue {
		$existing = $this->find_for_resource_type( $resource_id, $detection->issue_type );
		$now      = $this->now();

		if ( null === $existing ) {
			try {
				$id = $this->insert_row(
					Tables::ISSUES,
					array(
						'resource_id'            => $resource_id,
						'issue_type'             => $detection->issue_type,
						'severity'               => $detection->severity,
						'status'                 => IssueStatus::OPEN,
						'cause_code'             => $detection->cause_code,
						'details'                => $this->encode_json( $detection->details ),
						'is_repairable'          => $detection->is_repairable ? 1 : 0,
						'first_detected_at'      => $now,
						'last_detected_at'       => $now,
						'first_detected_scan_id' => max( 0, $scan_id ),
						'last_detected_scan_id'  => max( 0, $scan_id ),
						'last_checked_at'        => $now,
						'created_at'             => $now,
						'updated_at'             => $now,
					),
					'issues.record_detection.insert'
				);

				return $this->require_issue( $id );
			} catch ( DatabaseException $exception ) {
				// A concurrent request may have created the same (resource, type) row first.
				$existing = $this->find_for_resource_type( $resource_id, $detection->issue_type );

				if ( null === $existing ) {
					throw $exception;
				}
			}//end try
		}//end if

		$refresh = array(
			'last_detected_at'      => $now,
			'last_detected_scan_id' => max( $existing->last_detected_scan_id, $scan_id ),
			'last_checked_at'       => $now,
			'updated_at'            => $now,
		);

		$evidence = array(
			'severity'      => $detection->severity,
			'cause_code'    => $detection->cause_code,
			'details'       => $this->encode_json( $detection->details ),
			'is_repairable' => $detection->is_repairable ? 1 : 0,
		);

		switch ( $existing->status ) {
			case IssueStatus::IGNORED:
				$data = $refresh;
				break;
			case IssueStatus::RESOLVED:
				$data = array_merge(
					$refresh,
					$evidence,
					array(
						'status'       => IssueStatus::OPEN,
						'resolved_at'  => null,
						'resolution'   => '',
						'reopen_count' => $existing->reopen_count + 1,
					)
				);
				break;
			default:
				$data = array_merge( $refresh, $evidence );
		}

		$this->compare_and_set( $existing, $data, 'issues.record_detection.update' );

		return $this->require_issue( $existing->id );
	}

	/**
	 * Resolves open/ignored issues of a validated resource whose types were not detected again.
	 *
	 * @param int           $resource_id     Resource ID.
	 * @param string[]      $detected_types  Issue types detected in this validation.
	 * @param string[]|null $evaluated_types Issue types the validation could evaluate (null = all). Issues of
	 *                                       other types are kept: an unchecked or switched-off check proves nothing.
	 * @return int Issues resolved.
	 */
	public function resolve_not_detected( int $resource_id, array $detected_types, ?array $evaluated_types = null ): int {
		$resolved = 0;

		foreach ( $this->for_resource( $resource_id ) as $issue ) {
			if ( IssueStatus::RESOLVED === $issue->status || in_array( $issue->issue_type, $detected_types, true ) ) {
				continue;
			}

			if ( null !== $evaluated_types && ! in_array( $issue->issue_type, $evaluated_types, true ) ) {
				continue;
			}

			$this->change_status( $issue, IssueStatus::RESOLVED, $this->resolution_data( IssueResolution::NOT_DETECTED ), 'issues.resolve_not_detected' );
			++$resolved;
		}

		return $resolved;
	}

	/**
	 * Resolves open/ignored issues of resources that no longer have any active reference
	 * (neither a usage nor a Media Library record). Unused Media Library files keep their issues.
	 *
	 * Batched: call until it returns 0.
	 *
	 * @param int $limit Batch size.
	 * @return int Issues resolved.
	 */
	public function resolve_unreferenced( int $limit = 500 ): int {
		$wpdb = $this->wpdb;
		$rows = $this->fetch_all(
			$wpdb->prepare(
				'SELECT i.* FROM %i i WHERE i.status IN (%s, %s) AND NOT EXISTS (SELECT 1 FROM %i f WHERE f.resource_id = i.resource_id AND f.is_active = 1) ORDER BY i.id ASC LIMIT %d',
				$this->table( Tables::ISSUES ),
				IssueStatus::OPEN,
				IssueStatus::IGNORED,
				$this->table( Tables::REFERENCES ),
				max( 1, $limit )
			),
			'issues.resolve_unreferenced.select'
		);

		foreach ( $rows as $row ) {
			$this->change_status( Issue::from_row( $row ), IssueStatus::RESOLVED, $this->resolution_data( IssueResolution::NO_LONGER_REFERENCED ), 'issues.resolve_unreferenced' );
		}

		return count( $rows );
	}

	/**
	 * Resolves the open or ignored issues of one resource when nothing references it any more.
	 *
	 * Used after a repair that moved a usage elsewhere: the file itself may still be broken, but the
	 * site no longer points at it, so its issues become history instead of staying open.
	 *
	 * @param int $resource_id Resource ID.
	 * @return int Issues resolved.
	 * @throws DatabaseException When the issues cannot be read or updated.
	 */
	public function resolve_unreferenced_resource( int $resource_id ): int {
		$wpdb = $this->wpdb;
		$rows = $this->fetch_all(
			$wpdb->prepare(
				'SELECT i.* FROM %i i WHERE i.resource_id = %d AND i.status IN (%s, %s) AND NOT EXISTS (SELECT 1 FROM %i f WHERE f.resource_id = i.resource_id AND f.is_active = 1) ORDER BY i.id ASC',
				$this->table( Tables::ISSUES ),
				$resource_id,
				IssueStatus::OPEN,
				IssueStatus::IGNORED,
				$this->table( Tables::REFERENCES )
			),
			'issues.resolve_unreferenced_resource.select'
		);

		foreach ( $rows as $row ) {
			$this->change_status( Issue::from_row( $row ), IssueStatus::RESOLVED, $this->resolution_data( IssueResolution::NO_LONGER_REFERENCED ), 'issues.resolve_unreferenced_resource' );
		}

		return count( $rows );
	}

	/**
	 * Ignores an open issue.
	 *
	 * @param int $id      Issue ID.
	 * @param int $user_id User ID.
	 * @return Issue
	 */
	public function ignore( int $id, int $user_id ): Issue {
		$now = $this->now();

		return $this->change_status(
			$this->require_issue( $id ),
			IssueStatus::IGNORED,
			array(
				'ignored_at' => $now,
				'ignored_by' => max( 0, $user_id ),
			),
			'issues.ignore'
		);
	}

	/**
	 * Returns an ignored issue to open.
	 *
	 * @param int $id Issue ID.
	 * @return Issue
	 */
	public function unignore( int $id ): Issue {
		return $this->change_status(
			$this->require_issue( $id ),
			IssueStatus::OPEN,
			array(
				'ignored_at' => null,
				'ignored_by' => null,
			),
			'issues.unignore'
		);
	}

	/**
	 * Resolves an issue with a reason.
	 *
	 * @param int    $id         Issue ID.
	 * @param string $resolution IssueResolution value.
	 * @return Issue
	 */
	public function resolve( int $id, string $resolution ): Issue {
		return $this->change_status(
			$this->require_issue( $id ),
			IssueStatus::RESOLVED,
			$this->resolution_data( IssueResolution::assert_valid( $resolution ) ),
			'issues.resolve'
		);
	}

	/**
	 * Finds an issue.
	 *
	 * @param int $id Issue ID.
	 * @return Issue|null
	 */
	public function find( int $id ): ?Issue {
		$wpdb = $this->wpdb;
		$row  = $this->fetch_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table( Tables::ISSUES ), $id ), 'issues.find' );

		return null === $row ? null : Issue::from_row( $row );
	}

	/**
	 * All issues of a resource.
	 *
	 * @param int $resource_id Resource ID.
	 * @return Issue[]
	 */
	public function for_resource( int $resource_id ): array {
		$wpdb = $this->wpdb;
		$rows = $this->fetch_all(
			$wpdb->prepare( 'SELECT * FROM %i WHERE resource_id = %d ORDER BY id ASC', $this->table( Tables::ISSUES ), $resource_id ),
			'issues.for_resource'
		);

		return array_map( array( Issue::class, 'from_row' ), $rows );
	}

	/**
	 * A page of issues with a status, optionally of one type, most recently detected first.
	 *
	 * Full filtering/search arrives in Phase 6.
	 *
	 * @param string      $status     IssueStatus value.
	 * @param string|null $issue_type IssueTypes key.
	 * @param int         $limit      Page size (1–100).
	 * @param int         $offset     Offset.
	 * @return Issue[]
	 */
	public function paginate( string $status = IssueStatus::OPEN, ?string $issue_type = null, int $limit = 20, int $offset = 0 ): array {
		$wpdb   = $this->wpdb;
		$table  = $this->table( Tables::ISSUES );
		$status = IssueStatus::assert_valid( $status );
		$limit  = max( 1, min( 100, $limit ) );
		$offset = max( 0, $offset );

		if ( null !== $issue_type && null === IssueTypes::get( $issue_type ) ) {
			return array();
		}

		$sql = null === $issue_type
			? $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY last_detected_at DESC, id DESC LIMIT %d OFFSET %d', $table, $status, $limit, $offset )
			: $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s AND issue_type = %s ORDER BY last_detected_at DESC, id DESC LIMIT %d OFFSET %d', $table, $status, $issue_type, $limit, $offset );

		return array_map( array( Issue::class, 'from_row' ), $this->fetch_all( $sql, 'issues.paginate' ) );
	}

	/**
	 * Open or ignored issues last detected by a scan.
	 *
	 * @param int $scan_id Scan ID.
	 * @return int
	 */
	public function count_detected_in_scan( int $scan_id ): int {
		$wpdb = $this->wpdb;

		return (int) $this->fetch_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE last_detected_scan_id = %d AND status IN (%s, %s)', $this->table( Tables::ISSUES ), $scan_id, IssueStatus::OPEN, IssueStatus::IGNORED ),
			'issues.count_detected_in_scan'
		);
	}

	/**
	 * A page of issues joined with their resources.
	 *
	 * @param array<string, mixed> $filters Filters (see `list_conditions()`).
	 * @param int                  $limit   Page size (1–100).
	 * @param int                  $offset  Offset.
	 * @param string               $order   Sort key: `recent`, `oldest`, `severity` or `filename`.
	 * @return array<int, array<string, mixed>> Rows with issue columns and resource columns prefixed `resource_`.
	 */
	public function list_with_resources( array $filters, int $limit, int $offset, string $order = self::ORDER_RECENT ): array {
		list( $where, $params ) = $this->list_conditions( $filters );
		$wpdb                   = $this->wpdb;

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- Conditions and ORDER BY are allowlisted fragments with placeholders.
		$sql = $wpdb->prepare(
			'SELECT i.*, r.file_name AS resource_file_name, r.url AS resource_url, r.media_type AS resource_media_type, r.location AS resource_location, r.reference_count AS resource_reference_count, r.attachment_id AS resource_attachment_id, r.identity_type AS resource_identity_type, r.health_status AS resource_health_status, r.last_checked_at AS resource_last_checked_at FROM %i i INNER JOIN %i r ON r.id = i.resource_id WHERE ' . $where . ' ORDER BY ' . self::order_by( $order ) . ' LIMIT %d OFFSET %d',
			array_merge( array( $this->table( Tables::ISSUES ), $this->table( Tables::RESOURCES ) ), $params, array( max( 1, min( 100, $limit ) ), max( 0, $offset ) ) )
		);
		// phpcs:enable

		return $this->fetch_all( $sql, 'issues.list_with_resources' );
	}

	/**
	 * Number of issues matching list filters.
	 *
	 * @param array<string, mixed> $filters Filters (see `list_conditions()`).
	 * @return int
	 */
	public function count_with_resources( array $filters ): int {
		list( $where, $params ) = $this->list_conditions( $filters );
		$wpdb                   = $this->wpdb;

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- Conditions built from placeholders only.
		$sql = $wpdb->prepare(
			'SELECT COUNT(*) FROM %i i INNER JOIN %i r ON r.id = i.resource_id WHERE ' . $where,
			array_merge( array( $this->table( Tables::ISSUES ), $this->table( Tables::RESOURCES ) ), $params )
		);
		// phpcs:enable

		return (int) $this->fetch_var( $sql, 'issues.count_with_resources' );
	}

	/**
	 * Issue counts per status for the other filters in force (all statuses present, zero-filled).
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
			'SELECT i.status AS grouped, COUNT(*) AS total FROM %i i INNER JOIN %i r ON r.id = i.resource_id WHERE ' . $where . ' GROUP BY i.status',
			array_merge( array( $this->table( Tables::ISSUES ), $this->table( Tables::RESOURCES ) ), $params )
		);
		// phpcs:enable

		$counts = array_fill_keys( IssueStatus::all(), 0 );

		foreach ( $this->fetch_all( $sql, 'issues.counts_by_status' ) as $row ) {
			if ( isset( $counts[ $row['grouped'] ] ) ) {
				$counts[ (string) $row['grouped'] ] = (int) $row['total'];
			}
		}

		return $counts;
	}

	/**
	 * ORDER BY fragment for a sort key (allowlisted, never user input).
	 *
	 * @param string $order Sort key.
	 * @return string
	 */
	private static function order_by( string $order ): string {
		$orders = array(
			self::ORDER_RECENT   => 'i.last_detected_at DESC, i.id DESC',
			self::ORDER_OLDEST   => 'i.first_detected_at ASC, i.id ASC',
			self::ORDER_SEVERITY => "CASE i.severity WHEN 'critical' THEN 0 WHEN 'warning' THEN 1 ELSE 2 END ASC, i.last_detected_at DESC, i.id DESC",
			self::ORDER_FILENAME => 'r.file_name ASC, i.id ASC',
		);

		return $orders[ $order ] ?? $orders[ self::ORDER_RECENT ];
	}

	/**
	 * WHERE clause and parameters for issue lists.
	 *
	 * @param array{status?: string, types?: string[], search?: string, severity?: string, location?: string} $filters Filters ('' or missing = not applied).
	 * @return array{0: string, 1: array<int, string>}
	 */
	private function list_conditions( array $filters ): array {
		$where  = array( '1 = 1' );
		$params = array();
		$status = (string) ( $filters['status'] ?? '' );

		if ( '' !== $status ) {
			$where[]  = 'i.status = %s';
			$params[] = IssueStatus::assert_valid( $status );
		}

		$types = array_values( array_filter( (array) ( $filters['types'] ?? array() ), static fn( $type ): bool => null !== IssueTypes::get( (string) $type ) ) );

		if ( ! empty( $types ) ) {
			$where[] = 'i.issue_type IN (' . $this->placeholders( $types, '%s' ) . ')';
			$params  = array_merge( $params, $types );
		}

		$severity = (string) ( $filters['severity'] ?? '' );

		if ( '' !== $severity && null !== Severity::get( $severity ) ) {
			$where[]  = 'i.severity = %s';
			$params[] = $severity;
		}

		$location = (string) ( $filters['location'] ?? '' );

		if ( '' !== $location ) {
			$where[]  = 'r.location = %s';
			$params[] = ResourceLocation::assert_valid( $location );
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
	 * Issue counts per type for a status.
	 *
	 * @param string $status IssueStatus value.
	 * @return array<string, int>
	 */
	public function counts_by_type( string $status = IssueStatus::OPEN ): array {
		return $this->grouped_counts( 'issue_type', $status );
	}

	/**
	 * Issue counts per severity for a status (all severities present, zero-filled).
	 *
	 * @param string $status IssueStatus value.
	 * @return array<string, int>
	 */
	public function counts_by_severity( string $status = IssueStatus::OPEN ): array {
		return array_merge( array_fill_keys( array_keys( Severity::all() ), 0 ), $this->grouped_counts( 'severity', $status ) );
	}

	/**
	 * Grouped counts.
	 *
	 * @param string $column issue_type or severity.
	 * @param string $status IssueStatus value.
	 * @return array<string, int>
	 */
	private function grouped_counts( string $column, string $status ): array {
		$wpdb   = $this->wpdb;
		$rows   = $this->fetch_all(
			$wpdb->prepare( 'SELECT %i AS grouped, COUNT(*) AS total FROM %i WHERE status = %s GROUP BY %i', $column, $this->table( Tables::ISSUES ), IssueStatus::assert_valid( $status ), $column ),
			'issues.grouped_counts'
		);
		$counts = array();

		foreach ( $rows as $row ) {
			$counts[ (string) $row['grouped'] ] = (int) $row['total'];
		}

		return $counts;
	}

	/**
	 * Lookup by the unique (resource, type) pair.
	 *
	 * @param int    $resource_id Resource ID.
	 * @param string $issue_type  Issue type.
	 * @return Issue|null
	 */
	private function find_for_resource_type( int $resource_id, string $issue_type ): ?Issue {
		$wpdb = $this->wpdb;
		$row  = $this->fetch_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE resource_id = %d AND issue_type = %s', $this->table( Tables::ISSUES ), $resource_id, $issue_type ),
			'issues.find_for_resource_type'
		);

		return null === $row ? null : Issue::from_row( $row );
	}

	/**
	 * Columns written when resolving.
	 *
	 * @param string $resolution IssueResolution value.
	 * @return array<string, mixed>
	 */
	private function resolution_data( string $resolution ): array {
		$now = $this->now();

		return array(
			'resolution'      => $resolution,
			'resolved_at'     => $now,
			'last_checked_at' => $now,
		);
	}

	/**
	 * Validated status change with compare-and-set.
	 *
	 * @param Issue                $issue   Current issue.
	 * @param string               $to      Target status.
	 * @param array<string, mixed> $data    Extra columns.
	 * @param string               $context Operation name.
	 * @return Issue
	 */
	private function change_status( Issue $issue, string $to, array $data, string $context ): Issue {
		IssueStatus::assert_transition( $issue->status, $to );

		if ( IssueStatus::OPEN === $to ) {
			$data['resolution']  = '';
			$data['resolved_at'] = null;
		}

		$this->compare_and_set( $issue, array_merge( $data, array( 'status' => $to ) ), $context );

		return $this->require_issue( $issue->id );
	}

	/**
	 * Updates an issue only if its status has not changed since it was read.
	 *
	 * @param Issue                $issue   Issue as read.
	 * @param array<string, mixed> $data    Columns.
	 * @param string               $context Operation name.
	 * @return void
	 * @throws DatabaseException When the issue changed concurrently.
	 */
	private function compare_and_set( Issue $issue, array $data, string $context ): void {
		$data['updated_at'] = $data['updated_at'] ?? $this->now();

		$affected = $this->update_rows(
			Tables::ISSUES,
			$data,
			array(
				'id'     => $issue->id,
				'status' => $issue->status,
			),
			$context
		);

		if ( 1 === $affected ) {
			return;
		}

		// MySQL counts rows it actually *changed*, not rows matched, so an update that writes the
		// values already stored reports zero — which happens whenever two writes land in the same
		// second and only the timestamps would move (refreshing an ignored issue, for example). The
		// SQLite driver counts matched rows, so this never showed up locally. Zero is therefore not
		// proof of a conflict: re-read the row, and only refuse if it really did move on.
		$current = $this->find( (int) $issue->id );

		if ( null === $current || $current->status !== $issue->status ) {
			throw new DatabaseException( 'Issue changed concurrently.' );
		}
	}

	/**
	 * Finds an issue or throws.
	 *
	 * @param int $id Issue ID.
	 * @return Issue
	 * @throws DatabaseException When not found.
	 */
	private function require_issue( int $id ): Issue {
		$issue = $this->find( $id );

		if ( null === $issue ) {
			throw new DatabaseException( 'Issue not found.' );
		}

		return $issue;
	}
}
