<?php
/**
 * REST service provider.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Rest;

use MediaFileFixer\Contracts\ServiceProviderInterface;
use MediaFileFixer\Analytics\InstallationAnalytics;
use MediaFileFixer\Core\Capabilities;
use MediaFileFixer\Core\Container;
use MediaFileFixer\Core\Settings;
use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Database\Repositories\ReferenceRepository;
use MediaFileFixer\Database\Repositories\RepairRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Database\Repositories\ScanRepository;
use MediaFileFixer\Scanner\ScanPresenter;
use MediaFileFixer\Scanner\ScanService;
use MediaFileFixer\Repair\RepairService;
use MediaFileFixer\Repair\RollbackService;
use MediaFileFixer\Validation\ResourceRecheck;

defined( 'ABSPATH' ) || exit;

/**
 * Registers REST controllers under `media-file-fixer/v1`.
 */
final class RestServiceProvider implements ServiceProviderInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$container->set(
			SettingsController::class,
			static function ( Container $c ): SettingsController {
				return new SettingsController( $c->get( Capabilities::class ), $c->get( Settings::class ) );
			}
		);

		$container->set(
			IssuesController::class,
			static function ( Container $c ): IssuesController {
				return new IssuesController(
					$c->get( Capabilities::class ),
					$c->get( IssueRepository::class ),
					$c->get( ResourceRepository::class ),
					$c->get( ResourceRecheck::class ),
					$c->get( RepairService::class ),
					$c->get( RepairRepository::class ),
					$c->get( ReferenceRepository::class ),
					$c->get( LoggerInterface::class )
				);
			}
		);

		$container->set(
			RepairsController::class,
			static function ( Container $c ): RepairsController {
				return new RepairsController(
					$c->get( Capabilities::class ),
					$c->get( RepairRepository::class ),
					$c->get( RollbackService::class ),
					$c->get( LoggerInterface::class )
				);
			}
		);

		$container->set(
			AnalyticsController::class,
			static function ( Container $c ): AnalyticsController {
				return new AnalyticsController( $c->get( Capabilities::class ), $c->get( InstallationAnalytics::class ) );
			}
		);

		$container->set(
			ScansController::class,
			static function ( Container $c ): ScansController {
				return new ScansController( $c->get( Capabilities::class ), $c->get( ScanService::class ), $c->get( ScanRepository::class ), $c->get( ScanPresenter::class ) );
			}
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * Controllers are only built when the REST API is actually served.
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		add_action(
			'rest_api_init',
			static function () use ( $container ): void {
				foreach ( self::controllers() as $controller_id ) {
					$container->get( $controller_id )->register_routes();
				}
			}
		);
	}

	/**
	 * Controller service identifiers.
	 *
	 * @return string[]
	 */
	private static function controllers(): array {
		return array(
			SettingsController::class,
			ScansController::class,
			IssuesController::class,
			RepairsController::class,
			AnalyticsController::class,
		);
	}
}
