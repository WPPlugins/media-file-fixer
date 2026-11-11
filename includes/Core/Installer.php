<?php
/**
 * Install and upgrade routine.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Core;

use MediaFileFixer\Database\Migrator;

defined( 'ABSPATH' ) || exit;

/**
 * Brings a site's stored data up to date with the running plugin version.
 *
 * Runs on activation and, cheaply, on every `init` (a single autoloaded option comparison), so
 * sites updated without re-activation (e.g. auto-updates, multisite sub-sites) still upgrade.
 */
class Installer {

	/**
	 * Option holding the plugin version whose install/upgrade routine last completed.
	 */
	const VERSION_OPTION = 'media_file_fixer_version';

	/**
	 * Settings repository.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Schema migrator.
	 *
	 * @var Migrator
	 */
	private $migrator;

	/**
	 * Running plugin version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings repository.
	 * @param Migrator $migrator Schema migrator.
	 * @param string   $version  Running plugin version.
	 */
	public function __construct( Settings $settings, Migrator $migrator, string $version ) {
		$this->settings = $settings;
		$this->migrator = $migrator;
		$this->version  = $version;
	}

	/**
	 * Installed plugin version ('' when never installed).
	 *
	 * @return string
	 */
	public function installed_version(): string {
		return (string) get_option( self::VERSION_OPTION, '' );
	}

	/**
	 * Runs the install/upgrade routine when the stored version or schema is out of date.
	 *
	 * @return bool True when the site is up to date afterwards.
	 */
	public function maybe_upgrade(): bool {
		$installed = $this->installed_version();

		if ( $this->migrator->is_ahead_of_code() ) {
			// Downgrade guard (ADR-023): never touch a schema created by a newer version.
			return false;
		}

		if ( $installed === $this->version && ! $this->migrator->needs_migration() ) {
			return true;
		}

		$this->settings->ensure_defaults();

		if ( ! $this->migrator->migrate() ) {
			// Leave the version untouched so the routine is retried after the back-off window.
			return false;
		}

		update_option( self::VERSION_OPTION, $this->version, true );

		if ( '' === $installed ) {
			/**
			 * Fires after Media File Fixer has been installed on a site for the first time.
			 *
			 * @since 0.1.0
			 *
			 * @param string $version Installed plugin version.
			 */
			do_action( 'media_file_fixer_installed', $this->version );
		} elseif ( $installed !== $this->version ) {
			/**
			 * Fires after Media File Fixer has been upgraded on a site.
			 *
			 * @since 0.1.0
			 *
			 * @param string $version      New plugin version.
			 * @param string $from_version Previously installed version.
			 */
			do_action( 'media_file_fixer_upgraded', $this->version, $installed );
		}

		return true;
	}
}
