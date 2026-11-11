<?php
/**
 * Job queue repository.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Repositories;

use MediaFileFixer\Database\Entities\Job;
use MediaFileFixer\Database\Tables;
use MediaFileFixer\Queue\JobStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal durable queue for batched scan work (CLAUDE.md ADR-026).
 *
 * Claiming is a compare-and-set UPDATE, so two workers can never own the same job. Jobs hold a lock
 * token; completing, releasing or failing requires the token, so a worker whose lock expired (and
 * whose job was recovered by someone else) cannot overwrite the new owner's state.
 */
class JobRepository extends Repository {

	/**
	 * Default lock duration in seconds.
	 */
	const DEFAULT_LOCK_SECONDS = 300;

	/**
	 * Base retry delay in seconds (doubles per attempt).
	 */
	const RETRY_BASE_SECONDS = 30;

	/**
	 * Maximum retry delay in seconds.
	 */
	const RETRY_MAX_SECONDS = 900;

	/**
	 * Enqueues a job.
	 *
	 * @param int                  $scan_id      Scan ID (0 = not scan-bound).
	 * @param string               $job_type     Handler key ([a-z0-9_.-], ≤ 64).
	 * @param array<string, mixed> $payload      Handler arguments.
	 * @param int                  $priority     Lower runs first.
	 * @param int                  $max_attempts Attempts before failing (1–20).
	 * @return int Job ID.
	 * @throws \InvalidArgumentException For an invalid job type.
	 */
	public function enqueue( int $scan_id, string $job_type, array $payload = array(), int $priority = 10, int $max_attempts = 3 ): int {
		if ( ! preg_match( '/^[a-z0-9][a-z0-9_.\-]{0,63}$/', $job_type ) ) {
			throw new \InvalidArgumentException( 'Invalid job type.' );
		}

		$now = $this->now();

		return $this->insert_row(
			Tables::JOBS,
			array(
				'scan_id'      => max( 0, $scan_id ),
				'job_type'     => $job_type,
				'status'       => JobStatus::QUEUED,
				'priority'     => max( 0, min( 65535, $priority ) ),
				'payload'      => $this->encode_json( $payload ),
				'max_attempts' => max( 1, min( 20, $max_attempts ) ),
				'available_at' => $now,
				'created_at'   => $now,
				'updated_at'   => $now,
			),
			'jobs.enqueue'
		);
	}

	/**
	 * Finds a job.
	 *
	 * @param int $id Job ID.
	 * @return Job|null
	 */
	public function find( int $id ): ?Job {
		$wpdb = $this->wpdb;
		$row  = $this->fetch_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table( Tables::JOBS ), $id ), 'jobs.find' );

		return null === $row ? null : Job::from_row( $row );
	}

	/**
	 * Claims the next runnable job for any of the given scans.
	 *
	 * @param int[] $scan_ids     Scans whose jobs may run (e.g. running scans only — paused scans are excluded by the caller).
	 * @param int   $lock_seconds Lock duration.
	 * @return Job|null The claimed job (status running, lock_token set), or null.
	 */
	public function claim( array $scan_ids, int $lock_seconds = self::DEFAULT_LOCK_SECONDS ): ?Job {
		$scan_ids = array_values( array_unique( array_map( 'intval', $scan_ids ) ) );

		if ( empty( $scan_ids ) ) {
			return null;
		}

		$wpdb = $this->wpdb;
		$now  = $this->now();

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- Dynamic %d list sized to the integer-cast scan IDs.
		$sql = $wpdb->prepare(
			'SELECT id FROM %i WHERE status = %s AND available_at <= %s AND scan_id IN (' . implode( ',', array_fill( 0, count( $scan_ids ), '%d' ) ) . ') ORDER BY priority ASC, id ASC LIMIT 5',
			array_merge( array( $this->table( Tables::JOBS ), JobStatus::QUEUED, $now ), $scan_ids )
		);
		// phpcs:enable

		$candidates = $this->fetch_all( $sql, 'jobs.claim.select' );

		foreach ( $candidates as $candidate ) {
			$token   = bin2hex( random_bytes( 16 ) );
			$claimed = $this->execute(
				$wpdb->prepare(
					'UPDATE %i SET status = %s, lock_token = %s, locked_until = %s, started_at = COALESCE(started_at, %s), updated_at = %s WHERE id = %d AND status = %s',
					$this->table( Tables::JOBS ),
					JobStatus::RUNNING,
					$token,
					$this->now( max( 1, $lock_seconds ) ),
					$now,
					$now,
					(int) $candidate['id'],
					JobStatus::QUEUED
				),
				'jobs.claim.update'
			);

			if ( 1 === $claimed ) {
				return $this->find( (int) $candidate['id'] );
			}
		}//end foreach

		return null;
	}

	/**
	 * Marks a claimed job completed.
	 *
	 * @param Job                       $job        Claimed job.
	 * @param array<string, mixed>|null $checkpoint Final checkpoint to keep (null keeps the stored one).
	 * @return bool False when the caller no longer owns the job.
	 */
	public function complete( Job $job, ?array $checkpoint = null ): bool {
		$wpdb  = $this->wpdb;
		$now   = $this->now();
		$table = $this->table( Tables::JOBS );

		// $wpdb->prepare() turns null into '', so the "keep stored checkpoint" case uses its own statement.
		$sql = empty( $checkpoint )
			? $wpdb->prepare(
				'UPDATE %i SET status = %s, lock_token = NULL, locked_until = NULL, finished_at = %s, updated_at = %s WHERE id = %d AND status = %s AND lock_token = %s',
				$table,
				JobStatus::COMPLETED,
				$now,
				$now,
				$job->id,
				JobStatus::RUNNING,
				(string) $job->lock_token
			)
			: $wpdb->prepare(
				'UPDATE %i SET status = %s, checkpoint = %s, lock_token = NULL, locked_until = NULL, finished_at = %s, updated_at = %s WHERE id = %d AND status = %s AND lock_token = %s',
				$table,
				JobStatus::COMPLETED,
				(string) $this->encode_json( $checkpoint ),
				$now,
				$now,
				$job->id,
				JobStatus::RUNNING,
				(string) $job->lock_token
			);

		return 1 === $this->execute( $sql, 'jobs.complete' );
	}

	/**
	 * Returns a claimed job to the queue with a checkpoint (more work remains; not a failure).
	 *
	 * Progress resets the failure counter: `max_attempts` limits consecutive failures, so a long job
	 * that occasionally crashes and then progresses is not failed permanently.
	 *
	 * @param Job                  $job        Claimed job.
	 * @param array<string, mixed> $checkpoint Resume position.
	 * @return bool False when the caller no longer owns the job.
	 */
	public function release( Job $job, array $checkpoint ): bool {
		$wpdb = $this->wpdb;
		$now  = $this->now();

		return 1 === $this->execute(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, checkpoint = %s, attempts = 0, lock_token = NULL, locked_until = NULL, available_at = %s, updated_at = %s WHERE id = %d AND status = %s AND lock_token = %s',
				$this->table( Tables::JOBS ),
				JobStatus::QUEUED,
				(string) $this->encode_json( $checkpoint ),
				$now,
				$now,
				$job->id,
				JobStatus::RUNNING,
				(string) $job->lock_token
			),
			'jobs.release'
		);
	}

	/**
	 * Records a failed attempt: requeues with back-off, or fails permanently at max attempts.
	 *
	 * @param Job    $job   Claimed job.
	 * @param string $error Error summary (no sensitive data).
	 * @return string|null New JobStatus, or null when the caller no longer owns the job.
	 */
	public function fail( Job $job, string $error ): ?string {
		$attempts = $job->attempts + 1;
		$status   = $attempts >= $job->max_attempts ? JobStatus::FAILED : JobStatus::QUEUED;
		$now      = $this->now();
		$wpdb     = $this->wpdb;

		$affected = $this->execute(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, attempts = %d, last_error = %s, lock_token = NULL, locked_until = NULL, available_at = %s, finished_at = %s, updated_at = %s WHERE id = %d AND status = %s AND lock_token = %s',
				$this->table( Tables::JOBS ),
				$status,
				$attempts,
				substr( sanitize_text_field( $error ), 0, 1000 ),
				JobStatus::FAILED === $status ? $now : $this->now( self::retry_delay( $attempts ) ),
				JobStatus::FAILED === $status ? $now : null,
				$now,
				$job->id,
				JobStatus::RUNNING,
				(string) $job->lock_token
			),
			'jobs.fail'
		);

		return 1 === $affected ? $status : null;
	}

	/**
	 * Recovers running jobs whose lock expired (crashed or timed-out workers), counting a failed attempt.
	 *
	 * @param int $limit Maximum jobs to recover per call.
	 * @return int Jobs recovered.
	 */
	public function recover_expired( int $limit = 100 ): int {
		$wpdb    = $this->wpdb;
		$expired = $this->fetch_all(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE status = %s AND locked_until < %s ORDER BY id ASC LIMIT %d',
				$this->table( Tables::JOBS ),
				JobStatus::RUNNING,
				$this->now(),
				max( 1, $limit )
			),
			'jobs.recover_expired.select'
		);

		$recovered = 0;

		foreach ( $expired as $row ) {
			if ( null !== $this->fail( Job::from_row( $row ), 'Lock expired before the job finished.' ) ) {
				++$recovered;
			}
		}

		return $recovered;
	}

	/**
	 * Cancels all queued and running jobs of a scan.
	 *
	 * @param int $scan_id Scan ID.
	 * @return int Jobs cancelled.
	 */
	public function cancel_for_scan( int $scan_id ): int {
		$wpdb = $this->wpdb;
		$now  = $this->now();

		return $this->execute(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, lock_token = NULL, locked_until = NULL, finished_at = %s, updated_at = %s WHERE scan_id = %d AND status IN (%s, %s)',
				$this->table( Tables::JOBS ),
				JobStatus::CANCELLED,
				$now,
				$now,
				$scan_id,
				JobStatus::QUEUED,
				JobStatus::RUNNING
			),
			'jobs.cancel_for_scan'
		);
	}

	/**
	 * Requeues permanently failed jobs of a scan with a fresh attempt budget.
	 *
	 * @param int $scan_id Scan ID.
	 * @return int Jobs requeued.
	 */
	public function retry_failed( int $scan_id ): int {
		$wpdb = $this->wpdb;
		$now  = $this->now();

		return $this->execute(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, attempts = 0, finished_at = NULL, available_at = %s, updated_at = %s WHERE scan_id = %d AND status = %s',
				$this->table( Tables::JOBS ),
				JobStatus::QUEUED,
				$now,
				$now,
				$scan_id,
				JobStatus::FAILED
			),
			'jobs.retry_failed'
		);
	}

	/**
	 * All jobs of a scan, in execution order.
	 *
	 * @param int $scan_id Scan ID.
	 * @return Job[]
	 */
	public function for_scan( int $scan_id ): array {
		$wpdb = $this->wpdb;
		$rows = $this->fetch_all(
			$wpdb->prepare( 'SELECT * FROM %i WHERE scan_id = %d ORDER BY priority ASC, id ASC LIMIT 200', $this->table( Tables::JOBS ), $scan_id ),
			'jobs.for_scan'
		);

		return array_map( array( Job::class, 'from_row' ), $rows );
	}

	/**
	 * Job counts per status for a scan (all statuses present, zero-filled).
	 *
	 * @param int $scan_id Scan ID.
	 * @return array<string, int>
	 */
	public function counts_for_scan( int $scan_id ): array {
		$wpdb   = $this->wpdb;
		$rows   = $this->fetch_all(
			$wpdb->prepare( 'SELECT status, COUNT(*) AS total FROM %i WHERE scan_id = %d GROUP BY status', $this->table( Tables::JOBS ), $scan_id ),
			'jobs.counts_for_scan'
		);
		$counts = array_fill_keys( JobStatus::all(), 0 );

		foreach ( $rows as $row ) {
			if ( isset( $counts[ $row['status'] ] ) ) {
				$counts[ $row['status'] ] = (int) $row['total'];
			}
		}

		return $counts;
	}

	/**
	 * Deletes completed/cancelled (and optionally failed) jobs finished before a time.
	 *
	 * Retention helper only — not scheduled anywhere until the retention policy is approved.
	 *
	 * @param string $before         UTC datetime.
	 * @param bool   $include_failed Also delete failed jobs.
	 * @param int    $limit          Maximum rows per call.
	 * @return int Rows deleted.
	 */
	public function delete_finished_before( string $before, bool $include_failed = false, int $limit = 500 ): int {
		$wpdb = $this->wpdb;

		return $this->execute(
			$wpdb->prepare(
				'DELETE FROM %i WHERE finished_at < %s AND status IN (%s, %s, %s) LIMIT %d',
				$this->table( Tables::JOBS ),
				$before,
				JobStatus::COMPLETED,
				JobStatus::CANCELLED,
				// Repeating an allowed status is harmless when failed jobs must be kept.
				$include_failed ? JobStatus::FAILED : JobStatus::COMPLETED,
				max( 1, $limit )
			),
			'jobs.delete_finished_before'
		);
	}

	/**
	 * Retry delay for an attempt number (30 s, 60 s, 120 s … capped at 15 min).
	 *
	 * @param int $attempts Attempts so far (≥ 1).
	 * @return int Seconds.
	 */
	public static function retry_delay( int $attempts ): int {
		return (int) min( self::RETRY_MAX_SECONDS, self::RETRY_BASE_SECONDS * ( 2 ** max( 0, $attempts - 1 ) ) );
	}
}
