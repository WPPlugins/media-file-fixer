<?php
/**
 * Media resource repository.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Repositories;

use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Database\Tables;
use MediaFileFixer\Diagnosis\IssueStatus;
use MediaFileFixer\Diagnosis\Severity;
use MediaFileFixer\Media\MediaTypes;
use MediaFileFixer\Media\ResourceHealth;
use MediaFileFixer\Media\ResourceIdentity;
use MediaFileFixer\Media\ResourceLocation;
use MediaFileFixer\Usage\ReferenceType;

defined( 'ABSPATH' ) || exit;

/**
 * Persistence for first-class media resources (CLAUDE.md ADR-024).
 */
class ResourceRepository extends Repository {

	/**
	 * Registers that a resource was seen in a scan, creating it on first sight.
	 *
	 * Idempotent: repeated calls for the same identity update last-seen data only. Provided
	 * attributes refresh stored values; omitted/null attributes never erase known values.
	 *
	 * @param ResourceIdentity     $identity   Identity.
	 * @param int                  $scan_id    Scan ID.
	 * @param array<string, mixed> $attributes Optional: file_name, attachment_id, size_name, file_path, media_type, mime_type.
	 * @return int Resource ID.
	 * @throws DatabaseException When the row cannot be written or read back.
	 */
	public function upsert( ResourceIdentity $identity, int $scan_id, array $attributes = array() ): int {
		$now    = $this->now();
		$url    = $identity->url();
		$values = $this->clean_attributes( $identity, $attributes );

		$insert = array_merge(
			array(
				'identity_hash'     => $identity->hash(),
				'identity_type'     => $identity->type(),
				'location'          => $identity->location(),
				'url'               => null === $url ? null : $url->absolute(),
				'file_name'         => '',
				'media_type'        => MediaTypes::OTHER,
				'health_status'     => ResourceHealth::UNKNOWN,
				'first_seen_at'     => $now,
				'last_seen_at'      => $now,
				'last_seen_scan_id' => max( 0, $scan_id ),
				'created_at'        => $now,
				'updated_at'        => $now,
			),
			$values
		);

		$wpdb    = $this->wpdb;
		$columns = array_keys( $insert );
		$updates = array( 'last_seen_at = %s', 'last_seen_scan_id = GREATEST(last_seen_scan_id, %d)', 'updated_at = %s' );
		$params  = array( $now, max( 0, $scan_id ), $now );

		foreach ( $values as $column => $value ) {
			$updates[] = $column . ' = ' . ( is_int( $value ) ? '%d' : '%s' );
			$params[]  = $value;
		}

		// Column names come from fixed arrays in this method; every value is a placeholder.
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = $wpdb->prepare(
			'INSERT INTO %i (' . implode( ',', $columns ) . ') VALUES (' . implode( ',', array_map( array( $this, 'placeholder_for' ), $insert ) ) . ') ON DUPLICATE KEY UPDATE ' . implode( ', ', $updates ),
			array_merge( array( $this->table( Tables::RESOURCES ) ), array_values( array_filter( $insert, 'is_scalar' ) ), $params )
		);
		// phpcs:enable

		$this->execute( $sql, 'resources.upsert' );

		$resource = $this->find_by_hash( $identity->hash() );

		if ( null === $resource ) {
			throw new DatabaseException( 'Resource could not be read back after upsert.' );
		}

		return $resource->id;
	}

	/**
	 * Finds a resource.
	 *
	 * @param int $id Resource ID.
	 * @return MediaResource|null
	 */
	public function find( int $id ): ?MediaResource {
		$wpdb = $this->wpdb;
		$row  = $this->fetch_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table( Tables::RESOURCES ), $id ), 'resources.find' );

		return null === $row ? null : MediaResource::from_row( $row );
	}

	/**
	 * Finds a resource by identity hash.
	 *
	 * @param string $identity_hash SHA-256 identity hash.
	 * @return MediaResource|null
	 */
	public function find_by_hash( string $identity_hash ): ?MediaResource {
		$wpdb = $this->wpdb;
		$row  = $this->fetch_row( $wpdb->prepare( 'SELECT * FROM %i WHERE identity_hash = %s', $this->table( Tables::RESOURCES ), $identity_hash ), 'resources.find_by_hash' );

		return null === $row ? null : MediaResource::from_row( $row );
	}

	/**
	 * All resources (original and sizes) belonging to an attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $limit         Maximum rows.
	 * @return MediaResource[]
	 */
	public function find_by_attachment( int $attachment_id, int $limit = 200 ): array {
		$wpdb = $this->wpdb;
		$rows = $this->fetch_all(
			$wpdb->prepare( 'SELECT * FROM %i WHERE attachment_id = %d ORDER BY id ASC LIMIT %d', $this->table( Tables::RESOURCES ), $attachment_id, max( 1, $limit ) ),
			'resources.find_by_attachment'
		);

		return array_map( array( MediaResource::class, 'from_row' ), $rows );
	}

	/**
	 * Resources seen by a scan that have not been validated since it started (validation batches).
	 *
	 * @param int    $scan_id  Scan ID.
	 * @param string $since    UTC datetime (scan start).
	 * @param int    $limit    Batch size.
	 * @param int    $after_id Keyset pagination cursor.
	 * @return MediaResource[]
	 */
	public function pending_validation( int $scan_id, string $since, int $limit = 100, int $after_id = 0 ): array {
		$wpdb = $this->wpdb;
		$rows = $this->fetch_all(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE last_seen_scan_id = %d AND (last_checked_at IS NULL OR last_checked_at < %s) AND id > %d ORDER BY id ASC LIMIT %d',
				$this->table( Tables::RESOURCES ),
				$scan_id,
				$since,
				$after_id,
				max( 1, $limit )
			),
			'resources.pending_validation'
		);

		return array_map( array( MediaResource::class, 'from_row' ), $rows );
	}

	/**
	 * Resources of a location not checked since a time (monitoring).
	 *
	 * @param string $location ResourceLocation value.
	 * @param string $before   UTC datetime.
	 * @param int    $limit    Batch size.
	 * @return MediaResource[]
	 */
	public function due_for_check( string $location, string $before, int $limit = 100 ): array {
		$wpdb = $this->wpdb;
		$rows = $this->fetch_all(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE location = %s AND (last_checked_at IS NULL OR last_checked_at < %s) ORDER BY last_checked_at ASC, id ASC LIMIT %d',
				$this->table( Tables::RESOURCES ),
				ResourceLocation::assert_valid( $location ),
				$before,
				max( 1, $limit )
			),
			'resources.due_for_check'
		);

		return array_map( array( MediaResource::class, 'from_row' ), $rows );
	}

	/**
	 * Stores the result of validating a resource.
	 *
	 * @param int                  $id          Resource ID.
	 * @param string               $health      ResourceHealth value.
	 * @param array<string, mixed> $evidence    Validation evidence.
	 * @param int|null             $http_status HTTP status for external checks.
	 * @param string|null          $mime_type   Detected MIME type.
	 * @return void
	 */
	public function record_validation( int $id, string $health, array $evidence = array(), ?int $http_status = null, ?string $mime_type = null ): void {
		$now  = $this->now();
		$data = array(
			'health_status'   => ResourceHealth::assert_valid( $health ),
			'validation'      => $this->encode_json( $evidence ),
			'http_status'     => null === $http_status ? null : max( 0, min( 65535, $http_status ) ),
			'last_checked_at' => $now,
			'updated_at'      => $now,
		);

		if ( null !== $mime_type ) {
			$data['mime_type'] = substr( sanitize_mime_type( $mime_type ), 0, 100 );
		}

		$this->update_rows( Tables::RESOURCES, $data, array( 'id' => $id ), 'resources.record_validation' );
	}

	/**
	 * Recomputes `reference_count` (active **usage** references; Media Library records excluded) for resources.
	 *
	 * @param int[] $ids Resource IDs (batch).
	 * @return void
	 */
	public function recount_references( array $ids ): void {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );

		if ( empty( $ids ) ) {
			return;
		}

		$wpdb = $this->wpdb;

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- Dynamic %d list sized to the integer-cast IDs.
		$sql = $wpdb->prepare(
			'UPDATE %i SET reference_count = (SELECT COUNT(*) FROM %i WHERE resource_id = %i.id AND is_active = 1 AND reference_type = %s), updated_at = %s WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
			array_merge( array( $this->table( Tables::RESOURCES ), $this->table( Tables::REFERENCES ), $this->table( Tables::RESOURCES ), ReferenceType::USAGE, $this->now() ), $ids )
		);
		// phpcs:enable

		$this->execute( $sql, 'resources.recount_references' );
	}

	/**
	 * Resources seen by a scan (progress counter; uses the seen_checked index).
	 *
	 * @param int $scan_id Scan ID.
	 * @return int
	 */
	public function count_seen_by_scan( int $scan_id ): int {
		$wpdb = $this->wpdb;

		return (int) $this->fetch_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE last_seen_scan_id = %d', $this->table( Tables::RESOURCES ), $scan_id ),
			'resources.count_seen_by_scan'
		);
	}

	/**
	 * Resources last seen by a scan after a cursor (validation batches).
	 *
	 * Walks the primary key and filters by scan, so each batch stops after `$limit` matches; total work is
	 * linear in the table size (no per-batch sort of the whole scan).
	 *
	 * @param int $scan_id  Scan ID.
	 * @param int $after_id Cursor.
	 * @param int $limit    Batch size.
	 * @return MediaResource[]
	 */
	public function seen_by_scan_after( int $scan_id, int $after_id, int $limit = 100 ): array {
		$wpdb = $this->wpdb;
		$rows = $this->fetch_all(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id > %d AND last_seen_scan_id = %d ORDER BY id ASC LIMIT %d', $this->table( Tables::RESOURCES ), $after_id, $scan_id, max( 1, $limit ) ),
			'resources.seen_by_scan_after'
		);

		return array_map( array( MediaResource::class, 'from_row' ), $rows );
	}

	/**
	 * Health counts of resources seen by a scan (all statuses present, zero-filled).
	 *
	 * @param int $scan_id Scan ID.
	 * @return array<string, int>
	 */
	public function health_counts_for_scan( int $scan_id ): array {
		$wpdb = $this->wpdb;

		return $this->health_counts(
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- health_counts_sql() returns placeholders only; values follow.
			$wpdb->prepare( $this->health_counts_sql( 'r.last_seen_scan_id = %d' ), $this->health_counts_args( array( $scan_id ) ) ),
			'resources.health_counts_for_scan'
		);
	}

	/**
	 * Health counts of resources that are still referenced (any active usage or Media Library record).
	 *
	 * @return array<string, int>
	 */
	public function health_counts_referenced(): array {
		$wpdb = $this->wpdb;

		return $this->health_counts(
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- health_counts_sql() returns placeholders only; values follow.
			$wpdb->prepare( $this->health_counts_sql( 'EXISTS (SELECT 1 FROM %i f WHERE f.resource_id = r.id AND f.is_active = 1)' ), $this->health_counts_args( array( $this->table( Tables::REFERENCES ) ) ) ),
			'resources.health_counts_referenced'
		);
	}

	/**
	 * Grouped health query in which "healthy" means validated **and** free of open issues.
	 *
	 * A resource can keep an open issue that the latest scan did not evaluate (for example after
	 * "Check Thumbnails" was switched off), so the buckets are derived from the stored health plus the
	 * highest severity still open: critical → broken, anything else → at risk. Broken, at-risk,
	 * unverified and unchecked resources keep their validated status, so the buckets never overlap.
	 *
	 * @param string $where Condition on the resources alias `r` (may contain one `%i` placeholder).
	 * @return string Query with placeholders, to be passed through `$wpdb->prepare()`.
	 */
	private function health_counts_sql( string $where ): string {
		$health = 'CASE WHEN r.health_status = %s AND open_issues.severity_rank = 2 THEN %s'
			. ' WHEN r.health_status = %s AND open_issues.severity_rank IS NOT NULL THEN %s'
			. ' ELSE r.health_status END';

		return 'SELECT ' . $health . ' AS health_status, COUNT(*) AS total FROM %i r'
			. ' LEFT JOIN (SELECT resource_id, MAX(CASE WHEN severity = %s THEN 2 ELSE 1 END) AS severity_rank FROM %i WHERE status = %s GROUP BY resource_id) open_issues'
			. ' ON open_issues.resource_id = r.id'
			. ' WHERE ' . $where
			. ' GROUP BY ' . $health;
	}

	/**
	 * Values for `health_counts_sql()` in placeholder order.
	 *
	 * @param array<int, int|string> $where_args Values of the WHERE clause.
	 * @return array<int, int|string>
	 */
	private function health_counts_args( array $where_args ): array {
		$buckets = array( ResourceHealth::HEALTHY, ResourceHealth::BROKEN, ResourceHealth::HEALTHY, ResourceHealth::AT_RISK );

		return array_merge(
			$buckets,
			array( $this->table( Tables::RESOURCES ), Severity::CRITICAL, $this->table( Tables::ISSUES ), IssueStatus::OPEN ),
			$where_args,
			$buckets
		);
	}

	/**
	 * Zero-filled health counts from a grouped query.
	 *
	 * @param string $sql     Prepared query returning health_status, total.
	 * @param string $context Operation name.
	 * @return array<string, int>
	 */
	private function health_counts( string $sql, string $context ): array {
		$counts = array_fill_keys( ResourceHealth::all(), 0 );

		foreach ( $this->fetch_all( $sql, $context ) as $row ) {
			if ( isset( $counts[ $row['health_status'] ] ) ) {
				$counts[ $row['health_status'] ] = (int) $row['total'];
			}
		}

		return $counts;
	}

	/**
	 * Resource IDs after a cursor (keyset batches over the whole table, e.g. for recounting).
	 *
	 * @param int $after_id Cursor.
	 * @param int $limit    Batch size.
	 * @return int[]
	 */
	public function ids_after( int $after_id, int $limit = 500 ): array {
		$wpdb = $this->wpdb;
		$rows = $this->fetch_all(
			$wpdb->prepare( 'SELECT id FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d', $this->table( Tables::RESOURCES ), $after_id, max( 1, $limit ) ),
			'resources.ids_after'
		);

		return array_map( 'intval', array_column( $rows, 'id' ) );
	}

	/**
	 * Resource counts per health status (all statuses present, zero-filled).
	 *
	 * @return array<string, int>
	 */
	public function counts_by_health(): array {
		$wpdb   = $this->wpdb;
		$rows   = $this->fetch_all(
			$wpdb->prepare( 'SELECT health_status, COUNT(*) AS total FROM %i GROUP BY health_status', $this->table( Tables::RESOURCES ) ),
			'resources.counts_by_health'
		);
		$counts = array_fill_keys( ResourceHealth::all(), 0 );

		foreach ( $rows as $row ) {
			if ( isset( $counts[ $row['health_status'] ] ) ) {
				$counts[ $row['health_status'] ] = (int) $row['total'];
			}
		}

		return $counts;
	}

	/**
	 * Validates and normalizes optional attributes.
	 *
	 * @param ResourceIdentity     $identity   Identity.
	 * @param array<string, mixed> $attributes Raw attributes.
	 * @return array<string, int|string>
	 * @throws \InvalidArgumentException For unknown keys or invalid values.
	 */
	private function clean_attributes( ResourceIdentity $identity, array $attributes ): array {
		$allowed = array( 'file_name', 'attachment_id', 'size_name', 'file_path', 'media_type', 'mime_type' );
		$unknown = array_diff( array_keys( $attributes ), $allowed );

		if ( ! empty( $unknown ) ) {
			throw new \InvalidArgumentException( 'Unknown resource attributes.' );
		}

		$url = $identity->url();

		if ( ! isset( $attributes['file_name'] ) && null !== $url ) {
			$attributes['file_name'] = $url->file_name();
		}

		if ( ! isset( $attributes['attachment_id'] ) && null !== $identity->attachment_id() ) {
			$attributes['attachment_id'] = $identity->attachment_id();
			$attributes['size_name']     = $attributes['size_name'] ?? $identity->size_name();
		}

		$clean = array();

		foreach ( $attributes as $key => $value ) {
			if ( null === $value ) {
				continue;
			}

			switch ( $key ) {
				case 'attachment_id':
					if ( (int) $value <= 0 ) {
						throw new \InvalidArgumentException( 'Invalid attachment ID.' );
					}
					$clean[ $key ] = (int) $value;
					break;
				case 'media_type':
					if ( ! array_key_exists( (string) $value, MediaTypes::all() ) ) {
						throw new \InvalidArgumentException( 'Unknown media type.' );
					}
					$clean[ $key ] = (string) $value;
					break;
				case 'file_path':
					$path = ltrim( str_replace( '\\', '/', (string) $value ), '/' );
					if ( false !== strpos( '/' . $path . '/', '/../' ) ) {
						throw new \InvalidArgumentException( 'File path must be relative to the uploads directory.' );
					}
					$clean[ $key ] = $path;
					break;
				case 'file_name':
					$clean[ $key ] = substr( wp_basename( (string) $value ), 0, 191 );
					break;
				case 'size_name':
					$clean[ $key ] = substr( sanitize_key( (string) $value ), 0, 64 );
					break;
				case 'mime_type':
					$clean[ $key ] = substr( sanitize_mime_type( (string) $value ), 0, 100 );
					break;
			}//end switch
		}//end foreach

		return $clean;
	}

	/**
	 * Placeholder for a value; null values become a NULL literal (and are not passed as parameters).
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private function placeholder_for( $value ): string {
		if ( null === $value ) {
			return 'NULL';
		}

		return is_int( $value ) ? '%d' : '%s';
	}
}
