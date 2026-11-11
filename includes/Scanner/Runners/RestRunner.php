<?php
/**
 * Admin/REST runner.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner\Runners;

use MediaFileFixer\Queue\RunnerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Client-driven runner: while the Scan screen is open, the browser calls
 * `POST media-file-fixer/v1/scans/{id}/run` for one short batch at a time. Nothing to schedule
 * server-side; the scan lease makes concurrent tabs safe.
 */
final class RestRunner implements RunnerInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'rest';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $scan_id Scan ID.
	 */
	public function schedule( int $scan_id ): void {
		unset( $scan_id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $scan_id Scan ID.
	 */
	public function unschedule( int $scan_id ): void {
		unset( $scan_id );
	}
}
