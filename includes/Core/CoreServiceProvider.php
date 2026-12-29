<?php
/**
 * Core service provider.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Core;

use MediaFileFixer\Analytics\AnalyticsClient;
use MediaFileFixer\Analytics\InstallationAnalytics;
use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Contracts\ServiceProviderInterface;
use MediaFileFixer\Database\DatabaseStatus;
use MediaFileFixer\Database\MigrationRegistry;
use MediaFileFixer\Database\Migrator;
use MediaFileFixer\Database\Schema;
use MediaFileFixer\Database\Tables;
use MediaFileFixer\Privacy\PrivacyPolicy;
use MediaFileFixer\Support\Clock;
use MediaFileFixer\Support\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Registers services needed on every request type (settings, capabilities, logging, upgrades).
 */
final class CoreServiceProvider implements ServiceProviderInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$container->set(
			Settings::class,
			static function (): Settings {
				return new Settings();
			}
		);

		$container->set(
			Capabilities::class,
			static function (): Capabilities {
				return new Capabilities();
			}
		);

		$container->set(
			LoggerInterface::class,
			static function ( Container $c ): LoggerInterface {
				$settings = $c->get( Settings::class );

				return new Logger(
					static function () use ( $settings ): bool {
						return (bool) $settings->get( 'debug_logging' );
					}
				);
			}
		);

		$container->set(
			InstallationAnalytics::class,
			static function ( Container $c ): InstallationAnalytics {
				return new InstallationAnalytics( $c->get( Settings::class ), new AnalyticsClient(), $c->get( LoggerInterface::class ) );
			}
		);

		$container->set(
			Clock::class,
			static function (): Clock {
				return new Clock();
			}
		);

		$container->set(
			Tables::class,
			static function (): Tables {
				global $wpdb;

				return new Tables( $wpdb );
			}
		);

		$container->set(
			Schema::class,
			static function ( Container $c ): Schema {
				global $wpdb;

				return new Schema( $wpdb, $c->get( Tables::class ) );
			}
		);

		$container->set(
			Migrator::class,
			static function ( Container $c ): Migrator {
				return new Migrator( MigrationRegistry::all( $c->get( Schema::class ) ), $c->get( LoggerInterface::class ) );
			}
		);

		$container->set(
			DatabaseStatus::class,
			static function ( Container $c ): DatabaseStatus {
				return new DatabaseStatus( $c->get( Migrator::class ), $c->get( Schema::class ) );
			}
		);

		$container->set(
			Installer::class,
			static function ( Container $c ): Installer {
				return new Installer( $c->get( Settings::class ), $c->get( Migrator::class ), MEDIA_FILE_FIXER_VERSION );
			}
		);

		$container->set(
			PrivacyPolicy::class,
			static function (): PrivacyPolicy {
				return new PrivacyPolicy();
			}
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		add_action(
			'init',
			static function () use ( $container ): void {
				$container->get( Installer::class )->maybe_upgrade();
			},
			1
		);

		if ( is_admin() ) {
			$container->get( PrivacyPolicy::class )->register_hooks();
		}

		// Optional installation analytics: hooks only (the daily cron event, the setting changing and
		// the upgrade routine). Nothing here makes a request on a page load.
		$container->get( InstallationAnalytics::class )->register_hooks();

		// When a multisite site is deleted, drop its Media File Fixer tables along with core tables.
		add_filter(
			'wpmu_drop_tables',
			static function ( $tables, $site_id = 0 ) {
				global $wpdb;

				return array_merge( (array) $tables, Tables::for_prefix( $wpdb->get_blog_prefix( (int) $site_id ) ) );
			},
			10,
			2
		);
	}
}
