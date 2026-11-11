<?php
/**
 * Outcome of handling one job batch.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * One of: complete (job done), progress (more work; checkpoint saved, job requeued) or fail (attempt failed).
 */
final class JobResult {

	const COMPLETE = 'complete';
	const PROGRESS = 'progress';
	const FAIL     = 'fail';

	/**
	 * Outcome.
	 *
	 * @var string
	 */
	public $outcome;

	/**
	 * Checkpoint to persist.
	 *
	 * @var array<string, mixed>
	 */
	public $checkpoint;

	/**
	 * Error summary for failures.
	 *
	 * @var string
	 */
	public $error;

	/**
	 * Constructor.
	 *
	 * @param string               $outcome    Outcome.
	 * @param array<string, mixed> $checkpoint Checkpoint.
	 * @param string               $error      Error.
	 */
	private function __construct( string $outcome, array $checkpoint, string $error ) {
		$this->outcome    = $outcome;
		$this->checkpoint = $checkpoint;
		$this->error      = $error;
	}

	/**
	 * Job finished.
	 *
	 * @param array<string, mixed> $checkpoint Final checkpoint (kept for progress/history).
	 * @return self
	 */
	public static function complete( array $checkpoint = array() ): self {
		return new self( self::COMPLETE, $checkpoint, '' );
	}

	/**
	 * More work remains.
	 *
	 * @param array<string, mixed> $checkpoint Resume position.
	 * @return self
	 */
	public static function progress( array $checkpoint ): self {
		return new self( self::PROGRESS, $checkpoint, '' );
	}

	/**
	 * Attempt failed (retried with back-off until max attempts).
	 *
	 * @param string $error Error summary without sensitive data.
	 * @return self
	 */
	public static function fail( string $error ): self {
		return new self( self::FAIL, array(), $error );
	}
}
