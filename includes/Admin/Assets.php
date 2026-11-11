<?php
/**
 * Admin asset loading.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin;

use MediaFileFixer\Rest\Controller;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues styles and scripts on Media File Fixer screens only.
 */
class Assets {

	const STYLE_HANDLE    = 'media-file-fixer-admin';
	const SCRIPT_HANDLE   = 'media-file-fixer-admin';
	const SETTINGS_HANDLE = 'media-file-fixer-settings';
	const ISSUES_HANDLE   = 'media-file-fixer-issues';
	const REPAIRS_HANDLE  = 'media-file-fixer-repairs';

	const SCAN_HANDLE = 'media-file-fixer-scan';

	/**
	 * Admin menu (knows which hook suffixes belong to the plugin).
	 *
	 * @var Menu
	 */
	private $menu;

	/**
	 * Constructor.
	 *
	 * @param Menu $menu Admin menu.
	 */
	public function __construct( Menu $menu ) {
		$this->menu = $menu;
	}

	/**
	 * Hooks into WordPress.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * `admin_enqueue_scripts` callback.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		$screen = $this->menu->screen_for_hook( (string) $hook_suffix );

		if ( null === $screen ) {
			return;
		}

		wp_enqueue_style(
			self::STYLE_HANDLE,
			MEDIA_FILE_FIXER_URL . 'assets/css/admin.css',
			array(),
			$this->version( 'assets/css/admin.css' )
		);

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			MEDIA_FILE_FIXER_URL . 'assets/js/admin.js',
			array( 'wp-a11y', 'wp-dom-ready', 'wp-i18n' ),
			$this->version( 'assets/js/admin.js' ),
			true
		);
		wp_set_script_translations( self::SCRIPT_HANDLE, 'media-file-fixer', MEDIA_FILE_FIXER_PATH . 'languages' );

		if ( 'settings' === $screen->id() ) {
			wp_enqueue_script(
				self::SETTINGS_HANDLE,
				MEDIA_FILE_FIXER_URL . 'assets/js/settings.js',
				array( self::SCRIPT_HANDLE, 'wp-api-fetch', 'wp-dom-ready', 'wp-i18n' ),
				$this->version( 'assets/js/settings.js' ),
				true
			);
			wp_set_script_translations( self::SETTINGS_HANDLE, 'media-file-fixer', MEDIA_FILE_FIXER_PATH . 'languages' );
		}

		if ( 'issues' === $screen->id() ) {
			// The repair card uses the WordPress media picker to choose or upload a replacement.
			wp_enqueue_media();
			wp_enqueue_script(
				self::ISSUES_HANDLE,
				MEDIA_FILE_FIXER_URL . 'assets/js/issues.js',
				array( self::SCRIPT_HANDLE, 'wp-a11y', 'wp-api-fetch', 'wp-dom-ready', 'wp-i18n' ),
				$this->version( 'assets/js/issues.js' ),
				true
			);
			wp_set_script_translations( self::ISSUES_HANDLE, 'media-file-fixer', MEDIA_FILE_FIXER_PATH . 'languages' );
		}

		if ( 'repairs' === $screen->id() ) {
			wp_enqueue_script(
				self::REPAIRS_HANDLE,
				MEDIA_FILE_FIXER_URL . 'assets/js/repairs.js',
				array( self::SCRIPT_HANDLE, 'wp-a11y', 'wp-api-fetch', 'wp-dom-ready', 'wp-i18n' ),
				$this->version( 'assets/js/repairs.js' ),
				true
			);
			wp_set_script_translations( self::REPAIRS_HANDLE, 'media-file-fixer', MEDIA_FILE_FIXER_PATH . 'languages' );
		}

		if ( 'scan' === $screen->id() ) {
			wp_enqueue_script(
				self::SCAN_HANDLE,
				MEDIA_FILE_FIXER_URL . 'assets/js/scan.js',
				array( self::SCRIPT_HANDLE, 'wp-a11y', 'wp-api-fetch', 'wp-dom-ready', 'wp-i18n' ),
				$this->version( 'assets/js/scan.js' ),
				true
			);
			wp_set_script_translations( self::SCAN_HANDLE, 'media-file-fixer', MEDIA_FILE_FIXER_PATH . 'languages' );
		}

		wp_add_inline_script(
			self::SCRIPT_HANDLE,
			'window.mediaFileFixerAdmin = ' . wp_json_encode(
				array(
					'restNamespace' => Controller::REST_NAMESPACE,
					'screen'        => $screen->id(),
					'version'       => MEDIA_FILE_FIXER_VERSION,
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Cache-busting version: file modification time while SCRIPT_DEBUG is on, plugin version otherwise.
	 *
	 * @param string $relative_path Path relative to the plugin directory.
	 * @return string
	 */
	private function version( string $relative_path ): string {
		if ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) {
			$mtime = @filemtime( MEDIA_FILE_FIXER_PATH . $relative_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing file falls back to the plugin version.

			if ( false !== $mtime ) {
				return (string) $mtime;
			}
		}

		return MEDIA_FILE_FIXER_VERSION;
	}
}
