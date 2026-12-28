<?php
/**
 * Plugin Name:       Media File Fixer
 * Plugin URI:        https://mediafilefixer.com/
 * Description:       Find broken images and media files, see everywhere they are used, understand why they broke, and repair them safely.
 * Version:           1.0.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Potens Digital
 * Author URI:        https://potensdigital.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       media-file-fixer
 * Domain Path:       /languages
 *
 * @package MediaFileFixer
 */

defined( 'ABSPATH' ) || exit;

// Guard against a second copy of the plugin being loaded.
if ( defined( 'MEDIA_FILE_FIXER_VERSION' ) ) {
	return;
}

define( 'MEDIA_FILE_FIXER_VERSION', '1.0.1' );
define( 'MEDIA_FILE_FIXER_FILE', __FILE__ );
define( 'MEDIA_FILE_FIXER_PATH', plugin_dir_path( __FILE__ ) );
define( 'MEDIA_FILE_FIXER_URL', plugin_dir_url( __FILE__ ) );
define( 'MEDIA_FILE_FIXER_BASENAME', plugin_basename( __FILE__ ) );
define( 'MEDIA_FILE_FIXER_MIN_PHP', '7.4' );
define( 'MEDIA_FILE_FIXER_MIN_WP', '6.5' );

if ( ! function_exists( 'media_file_fixer_requirements_notice' ) ) {
	/**
	 * Renders an admin notice explaining that the environment does not meet the requirements.
	 *
	 * @return void
	 */
	function media_file_fixer_requirements_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$message = sprintf(
			/* translators: 1: Required PHP version, 2: Required WordPress version, 3: Current PHP version, 4: Current WordPress version. */
			__( 'Media File Fixer requires PHP %1$s+ and WordPress %2$s+. This site runs PHP %3$s and WordPress %4$s, so the plugin has not been loaded.', 'media-file-fixer' ),
			MEDIA_FILE_FIXER_MIN_PHP,
			MEDIA_FILE_FIXER_MIN_WP,
			PHP_VERSION,
			$GLOBALS['wp_version']
		);

		printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $message ) );
	}
}//end if

/*
 * WordPress blocks activation when the "Requires PHP" / "Requires at least" headers are not met,
 * but an already-active copy can still be loaded after a server or core downgrade. This file
 * therefore uses only syntax that older PHP versions can parse, and bails out before loading
 * any PHP 7.4+ code.
 */
if (
	version_compare( PHP_VERSION, MEDIA_FILE_FIXER_MIN_PHP, '<' )
	|| version_compare( $GLOBALS['wp_version'], MEDIA_FILE_FIXER_MIN_WP, '<' )
) {
	add_action( 'admin_notices', 'media_file_fixer_requirements_notice' );
	return;
}

require_once MEDIA_FILE_FIXER_PATH . 'includes/Autoloader.php';

MediaFileFixer\Autoloader::register( 'MediaFileFixer\\', MEDIA_FILE_FIXER_PATH . 'includes/' );

register_activation_hook( __FILE__, array( 'MediaFileFixer\\Core\\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MediaFileFixer\\Core\\Deactivator', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'MediaFileFixer\\Core\\Plugin', 'boot_instance' ) );
