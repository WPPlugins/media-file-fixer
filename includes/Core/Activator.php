<?php
/**
 * Activation handler.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Runs when the plugin is activated.
 */
final class Activator {

	/**
	 * Activation hook callback.
	 *
	 * On multisite network activation only the current site is prepared here; every other site
	 * is upgraded lazily by the Installer on its next request, which avoids looping over large
	 * networks inside a single activation request.
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated.
	 * @return void
	 */
	public static function activate( $network_wide = false ): void {
		unset( $network_wide );

		$installer = Plugin::instance()->container()->get( Installer::class );
		$installer->maybe_upgrade();

		// Analytics: report the activation and resume the daily check-in, only when switched on.
		try {
			Plugin::instance()->container()->get( \MediaFileFixer\Analytics\InstallationAnalytics::class )->activated();
		} catch ( \Throwable $exception ) {
			unset( $exception );
		}

		/**
		 * Fires after Media File Fixer has been activated.
		 *
		 * @since 0.1.0
		 */
		do_action( 'media_file_fixer_activated' );
	}
}
