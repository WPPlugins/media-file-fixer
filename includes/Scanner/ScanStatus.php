<?php
/**
 * ScanStatus state vocabulary.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner;

use MediaFileFixer\Support\States;

defined( 'ABSPATH' ) || exit;

/**
 * Scan lifecycle states (scans.status).
 */
final class ScanStatus extends States {

	/**
	 * Created, waiting for its first batch.
	 */
	const PENDING = 'pending';

	/**
	 * Batches are being processed.
	 */
	const RUNNING = 'running';

	/**
	 * Stopped by the user; resumable.
	 */
	const PAUSED = 'paused';

	/**
	 * Discovery finished; stale references are being reconciled and counts recomputed.
	 * A short, non-pausable and non-cancellable stage (it only ends as completed or failed).
	 */
	const FINALIZING = 'finalizing';

	/**
	 * All batches finished.
	 */
	const COMPLETED = 'completed';

	/**
	 * Stopped by an unrecoverable error.
	 */
	const FAILED = 'failed';

	/**
	 * Stopped by the user; not resumable.
	 */
	const CANCELLED = 'cancelled';

	/**
	 * {@inheritDoc}
	 */
	public static function all(): array {
		return array(
			self::PENDING,
			self::RUNNING,
			self::PAUSED,
			self::FINALIZING,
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
			self::PENDING    => array( self::RUNNING, self::CANCELLED, self::FAILED ),
			self::RUNNING    => array( self::PAUSED, self::FINALIZING, self::COMPLETED, self::FAILED, self::CANCELLED ),
			self::PAUSED     => array( self::RUNNING, self::CANCELLED ),
			self::FINALIZING => array( self::COMPLETED, self::FAILED ),
			self::COMPLETED  => array(),
			self::FAILED     => array(),
			self::CANCELLED  => array(),
		);
	}

	/**
	 * User-facing label for a status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function label( string $status ): string {
		$labels = array(
			self::PENDING    => __( 'Preparing', 'media-file-fixer' ),
			self::RUNNING    => __( 'Scanning', 'media-file-fixer' ),
			self::PAUSED     => __( 'Paused', 'media-file-fixer' ),
			self::FINALIZING => __( 'Finalizing', 'media-file-fixer' ),
			self::COMPLETED  => __( 'Complete', 'media-file-fixer' ),
			self::FAILED     => __( 'Failed', 'media-file-fixer' ),
			self::CANCELLED  => __( 'Cancelled', 'media-file-fixer' ),
		);

		return $labels[ $status ] ?? $status;
	}

	/**
	 * States in which a scan still occupies the scanner (only one active scan at a time).
	 *
	 * @return string[]
	 */
	public static function active(): array {
		return array( self::PENDING, self::RUNNING, self::PAUSED, self::FINALIZING );
	}
}
