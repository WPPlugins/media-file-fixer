<?php
/**
 * Runner contract.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Decides *when* queued scan work is processed (browser-driven REST batches, WP-Cron fallback,
 * and later Pro scheduling). Runners never process work themselves; they call
 * ScanService::process(), which owns leases, the worker and scan state.
 */
interface RunnerInterface {

	/**
	 * Runner ID.
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Ensures processing of a running scan will continue (no-op for runners driven by a client).
	 *
	 * @param int $scan_id Scan ID.
	 * @return void
	 */
	public function schedule( int $scan_id ): void;

	/**
	 * Removes any pending trigger for a scan (paused, cancelled, finished).
	 *
	 * @param int $scan_id Scan ID.
	 * @return void
	 */
	public function unschedule( int $scan_id ): void;
}
