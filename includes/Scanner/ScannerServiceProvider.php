<?php
/**
 * Scanner service provider.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Contracts\ServiceProviderInterface;
use MediaFileFixer\Core\Container;
use MediaFileFixer\Core\Settings;
use MediaFileFixer\Diagnosis\Diagnoser;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Database\Repositories\JobRepository;
use MediaFileFixer\Database\Repositories\ReferenceRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Database\Repositories\ScanRepository;
use MediaFileFixer\Database\Repositories\WordPressContentRepository;
use MediaFileFixer\Media\SiteContext;
use MediaFileFixer\Media\UrlNormalizer;
use MediaFileFixer\Queue\Budget;
use MediaFileFixer\Queue\JobHandlerRegistry;
use MediaFileFixer\Queue\Worker;
use MediaFileFixer\Scanner\Content\BlockReferenceExtractor;
use MediaFileFixer\Scanner\Content\ContentParser;
use MediaFileFixer\Scanner\Content\HtmlReferenceExtractor;
use MediaFileFixer\Scanner\Jobs\DiscoverReferencesHandler;
use MediaFileFixer\Scanner\Jobs\FinalizeScanHandler;
use MediaFileFixer\Scanner\Jobs\ValidateResourcesHandler;
use MediaFileFixer\Scanner\Runners\CronRunner;
use MediaFileFixer\Scanner\Runners\RestRunner;
use MediaFileFixer\Usage\ReferenceProviderRegistry;
use MediaFileFixer\Validation\DnsHostResolver;
use MediaFileFixer\Validation\ExternalValidator;
use MediaFileFixer\Validation\LocalPaths;
use MediaFileFixer\Validation\LocalValidator;
use MediaFileFixer\Validation\ResourceRecheck;
use MediaFileFixer\Validation\ResourceValidator;
use MediaFileFixer\Validation\SafeHttpClient;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the discovery engine. Everything is built lazily; on ordinary requests only the WP-Cron
 * hook callback is registered.
 */
final class ScannerServiceProvider implements ServiceProviderInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$container->set(
			UrlNormalizer::class,
			static function (): UrlNormalizer {
				return new UrlNormalizer( SiteContext::from_wordpress() );
			}
		);

		$container->set(
			ContentParser::class,
			static function (): ContentParser {
				return new ContentParser( new BlockReferenceExtractor( new HtmlReferenceExtractor() ) );
			}
		);

		$container->set(
			AttachmentResolver::class,
			static function ( Container $c ): AttachmentResolver {
				return new AttachmentResolver( $c->get( WordPressContentRepository::class ) );
			}
		);

		$container->set(
			ResourceRecheck::class,
			static function ( Container $c ): ResourceRecheck {
				return new ResourceRecheck(
					$c->get( ResourceRepository::class ),
					$c->get( ReferenceRepository::class ),
					$c->get( IssueRepository::class ),
					$c->get( ResourceValidator::class ),
					new Diagnoser(),
					$c->get( Settings::class ),
					$c->get( LoggerInterface::class )
				);
			}
		);

		$container->set(
			ResourceValidator::class,
			static function ( Container $c ): ResourceValidator {
				$paths = LocalPaths::from_wordpress();

				/**
				 * Filters the per-request timeout (seconds) of external media checks.
				 *
				 * @since 0.3.0
				 *
				 * @param float $timeout Seconds (1–15).
				 */
				$timeout = (float) apply_filters( 'media_file_fixer_external_timeout', SafeHttpClient::DEFAULT_TIMEOUT );

				return new ResourceValidator(
					$c->get( WordPressContentRepository::class ),
					$c->get( AttachmentResolver::class ),
					new LocalValidator( $paths ),
					new ExternalValidator( new SafeHttpClient( new DnsHostResolver(), $timeout ), $paths, $c->get( Settings::class ) )
				);
			}
		);

		$container->set(
			ReferenceProviderRegistry::class,
			static function (): ReferenceProviderRegistry {
				$registry = new ReferenceProviderRegistry();

				/**
				 * Fires when the reference provider registry is built (only when scanning).
				 *
				 * Media File Fixer Pro and extensions add ReferenceProviderInterface implementations.
				 *
				 * @since 0.1.0
				 *
				 * @param ReferenceProviderRegistry $registry Registry; call add().
				 */
				do_action( 'media_file_fixer_register_reference_providers', $registry );

				return $registry;
			}
		);

		$container->set(
			JobHandlerRegistry::class,
			static function ( Container $c ): JobHandlerRegistry {
				$registry = new JobHandlerRegistry();

				$registry->add(
					new DiscoverReferencesHandler(
						$c->get( ScanRepository::class ),
						$c->get( ReferenceProviderRegistry::class ),
						static function () use ( $c ): DiscoveryPipeline {
							return new DiscoveryPipeline(
								$c->get( UrlNormalizer::class ),
								$c->get( AttachmentResolver::class ),
								$c->get( ResourceRepository::class ),
								$c->get( ReferenceRepository::class ),
								$c->get( LoggerInterface::class )
							);
						}
					)
				);

				$registry->add(
					new ValidateResourcesHandler(
						$c->get( ScanRepository::class ),
						$c->get( ResourceRepository::class ),
						$c->get( ReferenceRepository::class ),
						$c->get( IssueRepository::class ),
						$c->get( ResourceValidator::class ),
						new Diagnoser(),
						$c->get( LoggerInterface::class )
					)
				);

				$registry->add(
					new FinalizeScanHandler(
						$c->get( ScanRepository::class ),
						$c->get( JobRepository::class ),
						$c->get( ReferenceRepository::class ),
						$c->get( ResourceRepository::class ),
						$c->get( IssueRepository::class )
					)
				);

				return $registry;
			}
		);

		$container->set(
			Worker::class,
			static function ( Container $c ): Worker {
				return new Worker( $c->get( JobRepository::class ), $c->get( JobHandlerRegistry::class ), $c->get( LoggerInterface::class ) );
			}
		);

		$container->set(
			CronRunner::class,
			static function (): CronRunner {
				return new CronRunner();
			}
		);

		$container->set(
			ScanService::class,
			static function ( Container $c ): ScanService {
				/**
				 * Filters the runners that continue scans (REST client + WP-Cron by default).
				 *
				 * @since 0.1.0
				 *
				 * @param \MediaFileFixer\Queue\RunnerInterface[] $runners Runners.
				 */
				$runners = (array) apply_filters( 'media_file_fixer_scan_runners', array( new RestRunner(), $c->get( CronRunner::class ) ) );

				return new ScanService(
					$c->get( ScanRepository::class ),
					$c->get( JobRepository::class ),
					$c->get( ReferenceRepository::class ),
					$c->get( ResourceRepository::class ),
					$c->get( ReferenceProviderRegistry::class ),
					$c->get( Worker::class ),
					$runners,
					$c->get( LoggerInterface::class ),
					$c->get( IssueRepository::class ),
					$c->get( Settings::class )
				);
			}
		);

		$container->set(
			ScanPresenter::class,
			static function ( Container $c ): ScanPresenter {
				return new ScanPresenter( $c->get( JobRepository::class ), $c->get( ReferenceProviderRegistry::class ) );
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
			CronRunner::HOOK,
			static function ( $scan_id ) use ( $container ): void {
				try {
					$container->get( ScanService::class )->process( (int) $scan_id, Budget::for_context( Budget::CONTEXT_CRON ) );
				} catch ( \Throwable $exception ) {
					$container->get( LoggerInterface::class )->error(
						'Background scan batch failed.',
						array(
							'scan_id'   => (int) $scan_id,
							'exception' => get_class( $exception ),
						)
					);
				}
			}
		);
	}
}
