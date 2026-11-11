<?php
/**
 * WP-Cron runner.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner\Runners;

use MediaFileFixer\Queue\RunnerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Fallback background runner. WP-Cron is traffic-driven: events run on a later page load, not at an
 * exact time, so the UI never promises immediate background progress (CLAUDE.md Phase 3 decision).
 */
final class CronRunner implements RunnerInterface {

	const HOOK = 'media_file_fixer_run_scan';

	/**
	 * Seconds until the next attempt.
	 */
	const DELAY = 60;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'wp-cron';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $scan_id Scan ID.
	 */
	public function schedule( int $scan_id ): void {
		if ( false === wp_next_scheduled( self::HOOK, array( $scan_id ) ) ) {
			wp_schedule_single_event( time() + self::DELAY, self::HOOK, array( $scan_id ) );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $scan_id Scan ID.
	 */
	public function unschedule( int $scan_id ): void {
		wp_clear_scheduled_hook( self::HOOK, array( $scan_id ) );
	}
}
