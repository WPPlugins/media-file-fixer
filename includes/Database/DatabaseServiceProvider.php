<?php
/**
 * Database service provider.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Contracts\ServiceProviderInterface;
use MediaFileFixer\Core\Container;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Database\Repositories\JobRepository;
use MediaFileFixer\Database\Repositories\ReferenceRepository;
use MediaFileFixer\Database\Repositories\RepairRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Database\Repositories\ScanRepository;
use MediaFileFixer\Database\Repositories\WordPressContentRepository;
use MediaFileFixer\Support\Clock;

defined( 'ABSPATH' ) || exit;

/**
 * Registers repositories. Built lazily; nothing queries the database until a repository is used.
 */
final class DatabaseServiceProvider implements ServiceProviderInterface {

	/**
	 * Repository classes.
	 *
	 * @return string[]
	 */
	public static function repositories(): array {
		return array(
			ScanRepository::class,
			JobRepository::class,
			ResourceRepository::class,
			ReferenceRepository::class,
			IssueRepository::class,
			RepairRepository::class,
			WordPressContentRepository::class,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		foreach ( self::repositories() as $class ) {
			$container->set(
				$class,
				static function ( Container $c ) use ( $class ) {
					global $wpdb;

					return new $class( $wpdb, $c->get( Tables::class ), $c->get( Clock::class ), $c->get( LoggerInterface::class ) );
				}
			);
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		unset( $container );
	}
}
