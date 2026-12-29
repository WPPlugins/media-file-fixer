<?php
/**
 * Deactivation handler.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Runs when the plugin is deactivated.
 *
 * Deactivation never deletes data. It only stops background work; data removal is an explicit,
 * opt-in uninstall choice (see Uninstaller).
 */
final class Deactivator {

	/**
	 * Cron hooks owned by the plugin that must be unscheduled on deactivation (all argument sets).
	 *
	 * Scans left running keep their queued jobs and checkpoints; they continue from where they
	 * stopped when processing is triggered again after reactivation.
	 *
	 * @return string[]
	 */
	public static function scheduled_hooks(): array {
		return array( 'media_file_fixer_run_scan', \MediaFileFixer\Analytics\InstallationAnalytics::HOOK );
	}

	/**
	 * Deactivation hook callback.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		// Report the deactivation first, when (and only when) analytics are switched on. Bounded by a
		// short timeout, never retried, and never allowed to stop the deactivation.
		try {
			if ( class_exists( Plugin::class, false ) && Plugin::instance()->container()->has( \MediaFileFixer\Analytics\InstallationAnalytics::class ) ) {
				Plugin::instance()->container()->get( \MediaFileFixer\Analytics\InstallationAnalytics::class )->deactivated();
			}
		} catch ( \Throwable $exception ) {
			unset( $exception );
		}

		foreach ( self::scheduled_hooks() as $hook ) {
			wp_unschedule_hook( $hook );
		}

		delete_option( \MediaFileFixer\Database\Migrator::LOCK_OPTION );
		delete_option( 'media_file_fixer_scan_start_lock' );

		/**
		 * Fires after Media File Fixer has been deactivated.
		 *
		 * @since 0.1.0
		 */
		do_action( 'media_file_fixer_deactivated' );
	}
}
