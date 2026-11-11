<?php
/**
 * Integrations service provider.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Integrations;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Contracts\ServiceProviderInterface;
use MediaFileFixer\Core\Container;
use MediaFileFixer\Integrations\Elementor\ElementorDocument;
use MediaFileFixer\Integrations\Elementor\ElementorIntegration;
use MediaFileFixer\Integrations\WordPressCore\WordPressCoreIntegration;

defined( 'ABSPATH' ) || exit;

/**
 * Collects integrations and registers the available ones.
 */
final class IntegrationsServiceProvider implements ServiceProviderInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container Service container.
	 */
	public function register( Container $container ): void {
		$container->set(
			ElementorDocument::class,
			static function ( Container $c ): ElementorDocument {
				return new ElementorDocument( $c->get( LoggerInterface::class ) );
			}
		);

		$container->set(
			BuilderSources::class,
			static function (): BuilderSources {
				return new BuilderSources();
			}
		);

		$container->set(
			IntegrationRegistry::class,
			static function ( Container $c ): IntegrationRegistry {
				$registry = new IntegrationRegistry( $c->get( LoggerInterface::class ) );
				$registry->add( new WordPressCoreIntegration() );
				$registry->add( new ElementorIntegration() );

				return $registry;
			}
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * Runs on `init` so that other plugins (WooCommerce, Elementor, ACF) are fully loaded before
	 * availability is checked.
	 *
	 * @param Container $container Service container.
	 */
	public function boot( Container $container ): void {
		add_action(
			'init',
			static function () use ( $container ): void {
				$registry = $container->get( IntegrationRegistry::class );

				/**
				 * Fires when integrations can be added.
				 *
				 * @since 0.1.0
				 *
				 * @param IntegrationRegistry $registry Integration registry; call add() with an IntegrationInterface.
				 */
				do_action( 'media_file_fixer_register_integrations', $registry );

				$registry->register_available( $container );
			},
			5
		);
	}
}
