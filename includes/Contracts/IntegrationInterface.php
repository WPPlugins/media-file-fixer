<?php
/**
 * Integration contract.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Contracts;

use MediaFileFixer\Core\Container;

defined( 'ABSPATH' ) || exit;

/**
 * An integration teaches Media File Fixer about a platform's media structures
 * (WordPress core, Gutenberg, WooCommerce, Elementor, ACF, …).
 *
 * Public extension point: register integrations on `media_file_fixer_register_integrations`.
 * Later phases add dedicated provider interfaces (reference discovery, repair adapters) that
 * integrations register from `register()`.
 */
interface IntegrationInterface {

	/**
	 * Unique, stable identifier (e.g. "wordpress-core", "woocommerce").
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Human-readable name.
	 *
	 * @return string
	 */
	public function name(): string;

	/**
	 * Whether the integrated platform is present on this site.
	 *
	 * @return bool
	 */
	public function is_available(): bool;

	/**
	 * Registers the integration's services. Called only when available.
	 *
	 * @param Container $container Service container.
	 * @return void
	 */
	public function register( Container $container ): void;
}
