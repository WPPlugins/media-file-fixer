<?php
/**
 * Scan entity.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Entities;

use MediaFileFixer\Database\Repositories\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * A scan run. Row of `{prefix}media_file_fixer_scans`.
 *
 * Plain data holder hydrated by repositories; mutate through repositories only.
 */
final class Scan {

	/**
	 * Scan ID.
	 *
	 * @var int
	 */
	public $id;

	/**
	 * ScanType value.
	 *
	 * @var string
	 */
	public $scan_type;

	/**
	 * ScanStatus value.
	 *
	 * @var string
	 */
	public $status;

	/**
	 * Current stage key.
	 *
	 * @var string
	 */
	public $stage;

	/**
	 * Scan options (sources, settings snapshot).
	 *
	 * @var array<mixed>
	 */
	public $options = array();

	/**
	 * Total items.
	 *
	 * @var int
	 */
	public $items_total;

	/**
	 * Processed items.
	 *
	 * @var int
	 */
	public $items_processed;

	/**
	 * References discovered.
	 *
	 * @var int
	 */
	public $references_found;

	/**
	 * Unique resources discovered.
	 *
	 * @var int
	 */
	public $resources_found;

	/**
	 * Issues found.
	 *
	 * @var int
	 */
	public $issues_found;

	/**
	 * Non-fatal item errors.
	 *
	 * @var int
	 */
	public $errors_count;

	/**
	 * Per-stage progress.
	 *
	 * @var array<mixed>
	 */
	public $progress = array();

	/**
	 * Final aggregates.
	 *
	 * @var array<mixed>
	 */
	public $summary = array();

	/**
	 * Health score (Phase 8).
	 *
	 * @var int|null
	 */
	public $health_score;

	/**
	 * Cancellation requested.
	 *
	 * @var bool
	 */
	public $cancel_requested;

	/**
	 * Last fatal error summary.
	 *
	 * @var string|null
	 */
	public $last_error;

	/**
	 * Worker lease token.
	 *
	 * @var string|null
	 */
	public $lease_token;

	/**
	 * Worker lease expiry (UTC).
	 *
	 * @var string|null
	 */
	public $lease_until;

	/**
	 * User ID (0 = system).
	 *
	 * @var int
	 */
	public $created_by;

	/**
	 * Created (UTC).
	 *
	 * @var string
	 */
	public $created_at;

	/**
	 * Started (UTC).
	 *
	 * @var string|null
	 */
	public $started_at;

	/**
	 * Finished (UTC).
	 *
	 * @var string|null
	 */
	public $finished_at;

	/**
	 * Updated (UTC).
	 *
	 * @var string
	 */
	public $updated_at;

	/**
	 * Hydrates an entity from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return self
	 */
	public static function from_row( array $row ): self {
		$entity = new self();

		$entity->id               = (int) ( $row['id'] ?? 0 );
		$entity->scan_type        = (string) ( $row['scan_type'] ?? '' );
		$entity->status           = (string) ( $row['status'] ?? '' );
		$entity->stage            = (string) ( $row['stage'] ?? '' );
		$entity->options          = Repository::decode_json( $row['options'] ?? null );
		$entity->items_total      = (int) ( $row['items_total'] ?? 0 );
		$entity->items_processed  = (int) ( $row['items_processed'] ?? 0 );
		$entity->references_found = (int) ( $row['references_found'] ?? 0 );
		$entity->resources_found  = (int) ( $row['resources_found'] ?? 0 );
		$entity->issues_found     = (int) ( $row['issues_found'] ?? 0 );
		$entity->errors_count     = (int) ( $row['errors_count'] ?? 0 );
		$entity->progress         = Repository::decode_json( $row['progress'] ?? null );
		$entity->summary          = Repository::decode_json( $row['summary'] ?? null );
		$entity->health_score     = isset( $row['health_score'] ) ? (int) $row['health_score'] : null;
		$entity->cancel_requested = ! empty( $row['cancel_requested'] );
		$entity->last_error       = isset( $row['last_error'] ) ? (string) $row['last_error'] : null;
		$entity->lease_token      = isset( $row['lease_token'] ) ? (string) $row['lease_token'] : null;
		$entity->lease_until      = isset( $row['lease_until'] ) ? (string) $row['lease_until'] : null;
		$entity->created_by       = (int) ( $row['created_by'] ?? 0 );
		$entity->created_at       = (string) ( $row['created_at'] ?? '' );
		$entity->started_at       = isset( $row['started_at'] ) ? (string) $row['started_at'] : null;
		$entity->finished_at      = isset( $row['finished_at'] ) ? (string) $row['finished_at'] : null;
		$entity->updated_at       = (string) ( $row['updated_at'] ?? '' );

		return $entity;
	}
}
