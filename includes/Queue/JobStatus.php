<?php
/**
 * JobStatus state vocabulary.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Queue;

use MediaFileFixer\Support\States;

defined( 'ABSPATH' ) || exit;

/**
 * Job queue states (jobs.status).
 */
final class JobStatus extends States {

	/**
	 * Waiting to be claimed (new, released or retrying).
	 */
	const QUEUED = 'queued';

	/**
	 * Claimed by a worker holding the lock token.
	 */
	const RUNNING = 'running';

	/**
	 * Finished successfully.
	 */
	const COMPLETED = 'completed';

	/**
	 * Gave up after max attempts.
	 */
	const FAILED = 'failed';

	/**
	 * Cancelled with its scan.
	 */
	const CANCELLED = 'cancelled';

	/**
	 * {@inheritDoc}
	 */
	public static function all(): array {
		return array(
			self::QUEUED,
			self::RUNNING,
			self::COMPLETED,
			self::FAILED,
			self::CANCELLED,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public static function transitions(): array {
		return array(
			self::QUEUED    => array( self::RUNNING, self::CANCELLED ),
			self::RUNNING   => array( self::COMPLETED, self::QUEUED, self::FAILED, self::CANCELLED ),
			self::COMPLETED => array(),
			self::FAILED    => array( self::QUEUED ),
			self::CANCELLED => array(),
		);
	}
}
