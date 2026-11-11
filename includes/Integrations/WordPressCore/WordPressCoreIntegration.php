<?php
/**
 * WordPress core integration.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Integrations\WordPressCore;

use MediaFileFixer\Contracts\IntegrationInterface;
use MediaFileFixer\Core\Container;
use MediaFileFixer\Database\Repositories\WordPressContentRepository;
use MediaFileFixer\Integrations\BuilderSources;
use MediaFileFixer\Integrations\WordPressCore\Providers\FeaturedImageProvider;
use MediaFileFixer\Integrations\WordPressCore\Providers\MediaLibraryProvider;
use MediaFileFixer\Integrations\WordPressCore\Providers\PostContentProvider;
use MediaFileFixer\Scanner\Content\ContentParser;
use MediaFileFixer\Usage\ReferenceProviderRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Media structures that ship with WordPress itself: posts, pages, attachments, featured images
 * and Gutenberg core blocks.
 */
final class WordPressCoreIntegration implements IntegrationInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'wordpress-core';
	}

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return __( 'WordPress Core', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Registers the core reference providers lazily: they are only built when the scanner builds
	 * its provider registry, never on ordinary requests.
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		add_action(
			'media_file_fixer_register_reference_providers',
			static function ( ReferenceProviderRegistry $registry ) use ( $container ): void {
				$content = $container->get( WordPressContentRepository::class );

				$registry->add( new PostContentProvider( $content, $container->get( ContentParser::class ), $container->get( BuilderSources::class ) ) );
				$registry->add( new FeaturedImageProvider( $content ) );
				$registry->add( new MediaLibraryProvider( $content ) );
			}
		);
	}
}
