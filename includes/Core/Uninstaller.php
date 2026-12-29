<?php
/**
 * Uninstall routine.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Core;

use MediaFileFixer\Database\Migrator;
use MediaFileFixer\Database\Schema;
use MediaFileFixer\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Removes plugin data on uninstall — only when the site owner opted in.
 *
 * Removes the plugin's custom tables, options and transients. Never deletes media files,
 * attachments or any WordPress core data.
 */
final class Uninstaller {

	/**
	 * Options owned by the plugin.
	 *
	 * @return string[]
	 */
	public static function options(): array {
		return array(
			Settings::OPTION,
			Installer::VERSION_OPTION,
			Migrator::VERSION_OPTION,
			Migrator::LOCK_OPTION,
			'media_file_fixer_scan_start_lock',
			\MediaFileFixer\Analytics\InstallationAnalytics::OPTION,
		);
	}

	/**
	 * Transients owned by the plugin.
	 *
	 * @return string[]
	 */
	public static function transients(): array {
		return array(
			Migrator::FAILURE_TRANSIENT,
		);
	}

	/**
	 * Uninstalls from every site (multisite) or the single site.
	 *
	 * @return void
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::uninstall_site();
			return;
		}

		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			self::uninstall_site();
			restore_current_blog();
		}
	}

	/**
	 * Uninstalls from the current site when its owner opted in to data deletion.
	 *
	 * @return void
	 */
	private static function uninstall_site(): void {
		$settings = get_option( Settings::OPTION, array() );

		if ( ! is_array( $settings ) || empty( $settings['delete_data_on_uninstall'] ) ) {
			return;
		}

		foreach ( Deactivator::scheduled_hooks() as $hook ) {
			wp_unschedule_hook( $hook );
		}

		global $wpdb;

		// Tables resolves $wpdb->prefix at call time, so this targets the current (switched) site.
		( new Schema( $wpdb, new Tables( $wpdb ) ) )->drop_all();

		foreach ( self::transients() as $transient ) {
			delete_transient( $transient );
		}

		foreach ( self::options() as $option ) {
			delete_option( $option );
		}
	}
}
