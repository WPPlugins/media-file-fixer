<?php
/**
 * Job handler contract.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Queue;

use MediaFileFixer\Database\Entities\Job;

defined( 'ABSPATH' ) || exit;

/**
 * Handles one bounded batch of a job type. Must be idempotent: a batch may be re-run after a crash
 * before its checkpoint was saved.
 */
interface JobHandlerInterface {

	/**
	 * Job type handled (jobs.job_type).
	 *
	 * @return string
	 */
	public function type(): string;

	/**
	 * Processes one batch.
	 *
	 * @param Job    $job    Claimed job (payload + checkpoint).
	 * @param Budget $budget Request budget (informational; the worker stops between batches).
	 * @return JobResult
	 */
	public function handle( Job $job, Budget $budget ): JobResult;
}
