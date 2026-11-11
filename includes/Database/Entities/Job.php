<?php
/**
 * Job entity.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Entities;

use MediaFileFixer\Database\Repositories\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * A queued unit of batched work. Row of `{prefix}media_file_fixer_jobs`.
 *
 * Plain data holder hydrated by repositories; mutate through repositories only.
 */
final class Job {

	/**
	 * Job ID.
	 *
	 * @var int
	 */
	public $id;

	/**
	 * Scan ID (0 = not scan-bound).
	 *
	 * @var int
	 */
	public $scan_id;

	/**
	 * Handler key.
	 *
	 * @var string
	 */
	public $job_type;

	/**
	 * JobStatus value.
	 *
	 * @var string
	 */
	public $status;

	/**
	 * Lower runs first.
	 *
	 * @var int
	 */
	public $priority;

	/**
	 * Handler arguments.
	 *
	 * @var array<mixed>
	 */
	public $payload = array();

	/**
	 * Resumable position.
	 *
	 * @var array<mixed>
	 */
	public $checkpoint = array();

	/**
	 * Failed attempts.
	 *
	 * @var int
	 */
	public $attempts;

	/**
	 * Attempts before giving up.
	 *
	 * @var int
	 */
	public $max_attempts;

	/**
	 * Earliest run time (UTC).
	 *
	 * @var string
	 */
	public $available_at;

	/**
	 * Claim token.
	 *
	 * @var string|null
	 */
	public $lock_token;

	/**
	 * Lock expiry (UTC).
	 *
	 * @var string|null
	 */
	public $locked_until;

	/**
	 * Last error.
	 *
	 * @var string|null
	 */
	public $last_error;

	/**
	 * Created (UTC).
	 *
	 * @var string
	 */
	public $created_at;

	/**
	 * First started (UTC).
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

		$entity->id           = (int) ( $row['id'] ?? 0 );
		$entity->scan_id      = (int) ( $row['scan_id'] ?? 0 );
		$entity->job_type     = (string) ( $row['job_type'] ?? '' );
		$entity->status       = (string) ( $row['status'] ?? '' );
		$entity->priority     = (int) ( $row['priority'] ?? 0 );
		$entity->payload      = Repository::decode_json( $row['payload'] ?? null );
		$entity->checkpoint   = Repository::decode_json( $row['checkpoint'] ?? null );
		$entity->attempts     = (int) ( $row['attempts'] ?? 0 );
		$entity->max_attempts = (int) ( $row['max_attempts'] ?? 0 );
		$entity->available_at = (string) ( $row['available_at'] ?? '' );
		$entity->lock_token   = isset( $row['lock_token'] ) ? (string) $row['lock_token'] : null;
		$entity->locked_until = isset( $row['locked_until'] ) ? (string) $row['locked_until'] : null;
		$entity->last_error   = isset( $row['last_error'] ) ? (string) $row['last_error'] : null;
		$entity->created_at   = (string) ( $row['created_at'] ?? '' );
		$entity->started_at   = isset( $row['started_at'] ) ? (string) $row['started_at'] : null;
		$entity->finished_at  = isset( $row['finished_at'] ) ? (string) $row['finished_at'] : null;
		$entity->updated_at   = (string) ( $row['updated_at'] ?? '' );

		return $entity;
	}
}
