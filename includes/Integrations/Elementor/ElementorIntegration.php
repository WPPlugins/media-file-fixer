<?php
/**
 * Elementor integration.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Integrations\Elementor;

use MediaFileFixer\Contracts\IntegrationInterface;
use MediaFileFixer\Core\Container;
use MediaFileFixer\Database\Repositories\WordPressContentRepository;
use MediaFileFixer\Integrations\Elementor\Providers\ImageWidgetProvider;
use MediaFileFixer\Usage\ReferenceProviderRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Images Elementor pages use, read from where Elementor actually keeps them.
 *
 * **Scope: the Image widget, and only the Image widget.** That is the one Elementor media structure
 * this plugin has verified end to end against a real Elementor install — discovered, repaired,
 * re-read, rendered and undone. Background images, galleries, carousels, sliders, custom CSS and
 * every other Elementor media setting are stored differently and are deliberately *not* claimed:
 * they are still reported when they appear in the page copy Elementor leaves in `post_content`, but
 * this plugin does not offer to repair them. Adding one means verifying it the same way.
 *
 * Only registered when Elementor is loaded. With Elementor deactivated nothing renders
 * `_elementor_data`, so the widget locations are dormant and `post_content` is the live content
 * again — which is exactly how `Integrations\BuilderSources` treats it.
 */
final class ElementorIntegration implements IntegrationInterface {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'elementor';
	}

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return __( 'Elementor', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		// Always registered, and the provider decides what to do. It reads widgets only while Elementor
		// is loaded, but it must still take part in a scan of a site where Elementor has been
		// *deactivated* and its data left behind — that is what retires the widget locations earlier
		// scans recorded, instead of counting them for ever beside the content that now renders.
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Registers the provider lazily, so a request that never scans pays nothing for it.
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		add_action(
			'media_file_fixer_register_reference_providers',
			static function ( ReferenceProviderRegistry $registry ) use ( $container ): void {
				$registry->add(
					new ImageWidgetProvider(
						$container->get( WordPressContentRepository::class ),
						$container->get( ElementorDocument::class )
					)
				);
			}
		);
	}
}
