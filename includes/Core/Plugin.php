<?php
/**
 * Plugin kernel.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Core;

use MediaFileFixer\Admin\AdminServiceProvider;
use MediaFileFixer\Contracts\ServiceProviderInterface;
use MediaFileFixer\Database\DatabaseServiceProvider;
use MediaFileFixer\Integrations\IntegrationsServiceProvider;
use MediaFileFixer\Rest\RestServiceProvider;
use MediaFileFixer\Repair\RepairServiceProvider;
use MediaFileFixer\Scanner\ScannerServiceProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the service container and the lifecycle of service providers.
 */
final class Plugin {

	/**
	 * Shared plugin instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Service container.
	 *
	 * @var Container
	 */
	private $container;

	/**
	 * Registered service providers.
	 *
	 * @var ServiceProviderInterface[]
	 */
	private $providers = array();

	/**
	 * Whether providers have been booted.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Constructor.
	 *
	 * @param Container $container Service container.
	 */
	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Returns the shared plugin instance with core services registered (but not booted).
	 *
	 * Activation hooks run outside the normal `plugins_loaded` flow, so they use this to reach
	 * services without hooking the whole plugin into WordPress.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self( new Container() );
			self::$instance->register_provider( new CoreServiceProvider() );
		}

		return self::$instance;
	}

	/**
	 * `plugins_loaded` callback: boots the shared instance.
	 *
	 * @return void
	 */
	public static function boot_instance(): void {
		self::instance()->boot();
	}

	/**
	 * Registers the remaining providers, boots all of them and announces that the plugin is loaded.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		$providers = array(
			new DatabaseServiceProvider(),
			new ScannerServiceProvider(),
			new RepairServiceProvider(),
			new IntegrationsServiceProvider(),
			new RestServiceProvider(),
			new AdminServiceProvider(),
		);

		/**
		 * Filters the service providers booted by Media File Fixer.
		 *
		 * Media File Fixer Pro and extensions append providers implementing
		 * ServiceProviderInterface. Invalid entries are ignored.
		 *
		 * @since 0.1.0
		 *
		 * @param ServiceProviderInterface[] $providers Service providers.
		 */
		$providers = apply_filters( 'media_file_fixer_service_providers', $providers );

		foreach ( (array) $providers as $provider ) {
			if ( $provider instanceof ServiceProviderInterface ) {
				$this->register_provider( $provider );
			}
		}

		foreach ( $this->providers as $provider ) {
			$provider->boot( $this->container );
		}

		/**
		 * Fires once Media File Fixer has booted all service providers.
		 *
		 * This is the entry point for Media File Fixer Pro and extensions.
		 *
		 * @since 0.1.0
		 *
		 * @param Plugin $plugin The plugin kernel.
		 */
		do_action( 'media_file_fixer_loaded', $this );
	}

	/**
	 * Registers a provider's services exactly once.
	 *
	 * @param ServiceProviderInterface $provider Service provider.
	 * @return void
	 */
	private function register_provider( ServiceProviderInterface $provider ): void {
		$class = get_class( $provider );

		if ( isset( $this->providers[ $class ] ) ) {
			return;
		}

		$provider->register( $this->container );
		$this->providers[ $class ] = $provider;
	}

	/**
	 * Returns the service container.
	 *
	 * @return Container
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Whether the plugin has booted.
	 *
	 * @return bool
	 */
	public function is_booted(): bool {
		return $this->booted;
	}

	/**
	 * Plugin version.
	 *
	 * @return string
	 */
	public function version(): string {
		return MEDIA_FILE_FIXER_VERSION;
	}
}
