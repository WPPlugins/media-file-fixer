<?php
/**
 * Issue entity.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Entities;

use MediaFileFixer\Database\Repositories\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * A diagnosed problem of a resource. Row of `{prefix}media_file_fixer_issues`.
 *
 * Plain data holder hydrated by repositories; mutate through repositories only.
 */
final class Issue {

	/**
	 * Issue ID.
	 *
	 * @var int
	 */
	public $id;

	/**
	 * Resource ID.
	 *
	 * @var int
	 */
	public $resource_id;

	/**
	 * IssueTypes key.
	 *
	 * @var string
	 */
	public $issue_type;

	/**
	 * Severity value.
	 *
	 * @var string
	 */
	public $severity;

	/**
	 * IssueStatus value.
	 *
	 * @var string
	 */
	public $status;

	/**
	 * Specific cause.
	 *
	 * @var string
	 */
	public $cause_code;

	/**
	 * Evidence.
	 *
	 * @var array<mixed>
	 */
	public $details = array();

	/**
	 * Repair available.
	 *
	 * @var bool
	 */
	public $is_repairable;

	/**
	 * Times reopened.
	 *
	 * @var int
	 */
	public $reopen_count;

	/**
	 * First detected (UTC).
	 *
	 * @var string
	 */
	public $first_detected_at;

	/**
	 * Last detected (UTC).
	 *
	 * @var string
	 */
	public $last_detected_at;

	/**
	 * First detecting scan.
	 *
	 * @var int
	 */
	public $first_detected_scan_id;

	/**
	 * Last detecting scan.
	 *
	 * @var int
	 */
	public $last_detected_scan_id;

	/**
	 * Last checked (UTC).
	 *
	 * @var string|null
	 */
	public $last_checked_at;

	/**
	 * Resolved (UTC).
	 *
	 * @var string|null
	 */
	public $resolved_at;

	/**
	 * IssueResolution value or empty.
	 *
	 * @var string
	 */
	public $resolution;

	/**
	 * Ignored (UTC).
	 *
	 * @var string|null
	 */
	public $ignored_at;

	/**
	 * Ignoring user ID.
	 *
	 * @var int|null
	 */
	public $ignored_by;

	/**
	 * Created (UTC).
	 *
	 * @var string
	 */
	public $created_at;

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

		$entity->id                     = (int) ( $row['id'] ?? 0 );
		$entity->resource_id            = (int) ( $row['resource_id'] ?? 0 );
		$entity->issue_type             = (string) ( $row['issue_type'] ?? '' );
		$entity->severity               = (string) ( $row['severity'] ?? '' );
		$entity->status                 = (string) ( $row['status'] ?? '' );
		$entity->cause_code             = (string) ( $row['cause_code'] ?? '' );
		$entity->details                = Repository::decode_json( $row['details'] ?? null );
		$entity->is_repairable          = ! empty( $row['is_repairable'] );
		$entity->reopen_count           = (int) ( $row['reopen_count'] ?? 0 );
		$entity->first_detected_at      = (string) ( $row['first_detected_at'] ?? '' );
		$entity->last_detected_at       = (string) ( $row['last_detected_at'] ?? '' );
		$entity->first_detected_scan_id = (int) ( $row['first_detected_scan_id'] ?? 0 );
		$entity->last_detected_scan_id  = (int) ( $row['last_detected_scan_id'] ?? 0 );
		$entity->last_checked_at        = isset( $row['last_checked_at'] ) ? (string) $row['last_checked_at'] : null;
		$entity->resolved_at            = isset( $row['resolved_at'] ) ? (string) $row['resolved_at'] : null;
		$entity->resolution             = (string) ( $row['resolution'] ?? '' );
		$entity->ignored_at             = isset( $row['ignored_at'] ) ? (string) $row['ignored_at'] : null;
		$entity->ignored_by             = isset( $row['ignored_by'] ) ? (int) $row['ignored_by'] : null;
		$entity->created_at             = (string) ( $row['created_at'] ?? '' );
		$entity->updated_at             = (string) ( $row['updated_at'] ?? '' );

		return $entity;
	}
}
