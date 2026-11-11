<?php
/**
 * Integration registry.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Integrations;

use MediaFileFixer\Contracts\IntegrationInterface;
use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Core\Container;

defined( 'ABSPATH' ) || exit;

/**
 * Holds integrations and registers the ones available on this site.
 */
class IntegrationRegistry {

	/**
	 * Integrations keyed by identifier.
	 *
	 * @var array<string, IntegrationInterface>
	 */
	private $integrations = array();

	/**
	 * Identifiers of integrations that have been registered.
	 *
	 * @var array<string, bool>
	 */
	private $registered = array();

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct( LoggerInterface $logger ) {
		$this->logger = $logger;
	}

	/**
	 * Adds an integration. A later integration with the same identifier replaces the earlier one,
	 * which lets Pro supersede a Free integration deliberately.
	 *
	 * @param IntegrationInterface $integration Integration.
	 * @return void
	 */
	public function add( IntegrationInterface $integration ): void {
		$this->integrations[ $integration->id() ] = $integration;
	}

	/**
	 * All added integrations.
	 *
	 * @return array<string, IntegrationInterface>
	 */
	public function all(): array {
		return $this->integrations;
	}

	/**
	 * Whether an integration is registered and active.
	 *
	 * @param string $id Integration identifier.
	 * @return bool
	 */
	public function is_active( string $id ): bool {
		return isset( $this->registered[ $id ] );
	}

	/**
	 * Registers every available integration exactly once. Failures are isolated and logged so one
	 * broken integration cannot take down the plugin.
	 *
	 * @param Container $container Service container.
	 * @return void
	 */
	public function register_available( Container $container ): void {
		foreach ( $this->integrations as $id => $integration ) {
			if ( isset( $this->registered[ $id ] ) ) {
				continue;
			}

			try {
				if ( ! $integration->is_available() ) {
					continue;
				}

				$integration->register( $container );
				$this->registered[ $id ] = true;
			} catch ( \Throwable $exception ) {
				$this->logger->error(
					'Integration failed to register.',
					array(
						'integration' => $id,
						'exception'   => get_class( $exception ),
						'message'     => $exception->getMessage(),
					)
				);
			}
		}//end foreach
	}
}
