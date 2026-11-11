<?php
/**
 * Repair service provider.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Contracts\ServiceProviderInterface;
use MediaFileFixer\Core\Container;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Database\Repositories\ReferenceRepository;
use MediaFileFixer\Database\Repositories\RepairRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Database\Repositories\WordPressContentRepository;
use MediaFileFixer\Integrations\BuilderSources;
use MediaFileFixer\Integrations\Elementor\ElementorDocument;
use MediaFileFixer\Media\SiteContext;
use MediaFileFixer\Media\UrlNormalizer;
use MediaFileFixer\Repair\Actions\FixUrl;
use MediaFileFixer\Repair\Actions\RegenerateSizes;
use MediaFileFixer\Repair\Actions\ReplaceWithLibraryFile;
use MediaFileFixer\Repair\Candidates\CandidateMatcher;
use MediaFileFixer\Scanner\Content\ContentParser;
use MediaFileFixer\Validation\LocalPaths;
use MediaFileFixer\Validation\ResourceRecheck;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the repair engine. Services are built lazily, so a request that never repairs anything
 * pays nothing for them.
 */
final class RepairServiceProvider implements ServiceProviderInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$container->set(
			ContentRewriter::class,
			static function ( Container $c ): ContentRewriter {
				return new ContentRewriter( $c->get( ContentParser::class ), $c->get( LoggerInterface::class ) );
			}
		);

		$container->set(
			ImageMarkupRewriter::class,
			static function (): ImageMarkupRewriter {
				return new ImageMarkupRewriter();
			}
		);

		$container->set(
			RepairRegistry::class,
			static function ( Container $c ): RepairRegistry {
				$logger = $c->get( LoggerInterface::class );
				$paths  = LocalPaths::from_wordpress();
				$shared = array(
					$c->get( RepairRepository::class ),
					$c->get( ReferenceRepository::class ),
					$c->get( ResourceRepository::class ),
					$c->get( ContentRewriter::class ),
					$c->get( UrlNormalizer::class ),
					$paths,
					$c->get( WordPressContentRepository::class ),
					$c->get( ImageMarkupRewriter::class ),
					$c->get( BuilderSources::class ),
					$c->get( ElementorDocument::class ),
					$logger,
				);

				return new RepairRegistry(
					array(
						new RegenerateSizes( $c->get( RepairRepository::class ), $paths, $logger ),
						new ReplaceWithLibraryFile( ...$shared ),
						new FixUrl( ...$shared ),
					)
				);
			}
		);

		$container->set(
			RollbackService::class,
			static function ( Container $c ): RollbackService {
				return new RollbackService(
					$c->get( RepairRepository::class ),
					$c->get( IssueRepository::class ),
					$c->get( ResourceRepository::class ),
					$c->get( RepairRegistry::class ),
					$c->get( ResourceRecheck::class ),
					$c->get( LoggerInterface::class )
				);
			}
		);

		// Replacement suggestions (Phase 7.8). Built only when an issue screen or Pro asks for them;
		// they read and never write, and nothing in the repair pipeline depends on them.
		$container->set(
			CandidateMatcher::class,
			static function ( Container $c ): CandidateMatcher {
				return new CandidateMatcher(
					$c->get( WordPressContentRepository::class ),
					LocalPaths::from_wordpress(),
					SiteContext::from_wordpress(),
					$c->get( LoggerInterface::class )
				);
			}
		);

		$container->set(
			RepairService::class,
			static function ( Container $c ): RepairService {
				return new RepairService(
					$c->get( RepairRepository::class ),
					$c->get( IssueRepository::class ),
					$c->get( ResourceRepository::class ),
					$c->get( RepairRegistry::class ),
					$c->get( ResourceRecheck::class ),
					$c->get( ReferenceRepository::class ),
					$c->get( LoggerInterface::class )
				);
			}
		);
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
