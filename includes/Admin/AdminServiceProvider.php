<?php
/**
 * Admin service provider.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin;

use MediaFileFixer\Analytics\InstallationAnalytics;
use MediaFileFixer\Admin\Screens\DashboardScreen;
use MediaFileFixer\Admin\Screens\IssuesScreen;
use MediaFileFixer\Admin\Screens\RepairHistoryScreen;
use MediaFileFixer\Admin\Screens\ScanScreen;
use MediaFileFixer\Admin\Screens\SettingsScreen;
use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Contracts\ServiceProviderInterface;
use MediaFileFixer\Core\Capabilities;
use MediaFileFixer\Core\Container;
use MediaFileFixer\Core\Settings;
use MediaFileFixer\Database\DatabaseStatus;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Database\Repositories\ReferenceRepository;
use MediaFileFixer\Database\Repositories\RepairRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Database\Repositories\ScanRepository;
use MediaFileFixer\Feedback\DeactivationFeedback;
use MediaFileFixer\Feedback\FeedbackClient;
use MediaFileFixer\Scanner\ScanPresenter;
use MediaFileFixer\Repair\Candidates\CandidateMatcher;
use MediaFileFixer\Repair\RepairService;
use MediaFileFixer\Repair\RollbackService;
use MediaFileFixer\Usage\UsageLocations;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the admin app. Nothing here is built or hooked on frontend requests.
 */
final class AdminServiceProvider implements ServiceProviderInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$container->set(
			UpgradePrompts::class,
			static function (): UpgradePrompts {
				return new UpgradePrompts();
			}
		);

		$container->set(
			Navigation::class,
			static function (): Navigation {
				return new Navigation();
			}
		);

		$container->set(
			ViewRenderer::class,
			static function ( Container $c ): ViewRenderer {
				return new ViewRenderer(
					MEDIA_FILE_FIXER_PATH . 'templates/admin/',
					$c->get( Navigation::class ),
					$c->get( UpgradePrompts::class ),
					$c->get( LoggerInterface::class ),
					$c->get( DatabaseStatus::class )
				);
			}
		);

		$container->set(
			Menu::class,
			static function ( Container $c ): Menu {
				$renderer = $c->get( ViewRenderer::class );
				$settings = $c->get( Settings::class );
				$prompts  = $c->get( UpgradePrompts::class );
				$overview = static function () use ( $c ): ScanOverview {
					return $c->get( ScanOverview::class );
				};
				$issues   = static function () use ( $c ): IssueOverview {
					return $c->get( IssueOverview::class );
				};
				$repairs  = static function () use ( $c ): RepairOverview {
					return $c->get( RepairOverview::class );
				};

				return new Menu(
					$c->get( Capabilities::class ),
					$prompts,
					array(
						new DashboardScreen( $renderer, $overview, $issues, $repairs ),
						new ScanScreen( $renderer, $overview ),
						new IssuesScreen( $renderer, $prompts, $issues ),
						new RepairHistoryScreen( $renderer, $repairs ),
						new SettingsScreen( $renderer, $settings, $prompts, $c->has( InstallationAnalytics::class ) ? $c->get( InstallationAnalytics::class ) : null ),
					)
				);
			}
		);

		$container->set(
			ScanOverview::class,
			static function ( Container $c ): ScanOverview {
				return new ScanOverview( $c->get( ScanRepository::class ), $c->get( ScanPresenter::class ), $c->get( LoggerInterface::class ), $c->get( ResourceRepository::class ) );
			}
		);

		$container->set(
			IssueOverview::class,
			static function ( Container $c ): IssueOverview {
				return new IssueOverview(
					$c->get( IssueRepository::class ),
					$c->get( ResourceRepository::class ),
					$c->get( ReferenceRepository::class ),
					$c->get( LoggerInterface::class ),
					new UsageLocations( $c->get( ReferenceRepository::class ), $c->get( LoggerInterface::class ) ),
					$c->get( RepairService::class ),
					$c->get( RepairRepository::class ),
					$c->get( CandidateMatcher::class )
				);
			}
		);

		$container->set(
			RepairOverview::class,
			static function ( Container $c ): RepairOverview {
				return new RepairOverview(
					$c->get( RepairRepository::class ),
					$c->get( IssueRepository::class ),
					$c->get( ResourceRepository::class ),
					$c->get( LoggerInterface::class ),
					$c->get( RollbackService::class )
				);
			}
		);

		$container->set(
			Assets::class,
			static function ( Container $c ): Assets {
				return new Assets( $c->get( Menu::class ) );
			}
		);

		// Optional deactivation feedback on the Plugins screen (1.0.1). Sends nothing without consent.
		$container->set(
			DeactivationFeedback::class,
			static function ( Container $c ): DeactivationFeedback {
				return new DeactivationFeedback( new FeedbackClient( $c->get( LoggerInterface::class ) ) );
			}
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		if ( ! is_admin() ) {
			return;
		}

		$container->get( Menu::class )->register_hooks();
		$container->get( Assets::class )->register_hooks();
		$container->get( DeactivationFeedback::class )->register_hooks();
	}
}
