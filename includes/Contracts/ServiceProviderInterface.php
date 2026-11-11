<?php
/**
 * Service provider contract.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Contracts;

use MediaFileFixer\Core\Container;

defined( 'ABSPATH' ) || exit;

/**
 * A service provider registers services in the container and then hooks them into WordPress.
 *
 * Public extension point: Media File Fixer Pro and third parties add providers through the
 * `media_file_fixer_service_providers` filter.
 */
interface ServiceProviderInterface {

	/**
	 * Registers service factories. Must not add WordPress hooks or build services eagerly.
	 *
	 * @param Container $container Service container.
	 * @return void
	 */
	public function register( Container $container ): void;

	/**
	 * Hooks registered services into WordPress. Runs after every provider has registered.
	 *
	 * @param Container $container Service container.
	 * @return void
	 */
	public function boot( Container $container ): void;
}
