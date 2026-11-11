<?php
/**
 * Reference provider registry.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Usage;

use MediaFileFixer\Scanner\ScanScope;

defined( 'ABSPATH' ) || exit;

/**
 * Holds reference providers. Populated lazily (only when scanning) through the
 * `media_file_fixer_register_reference_providers` action.
 */
class ReferenceProviderRegistry {

	/**
	 * Providers keyed by key.
	 *
	 * @var array<string, ReferenceProviderInterface>
	 */
	private $providers = array();

	/**
	 * Adds a provider. A later provider with the same key replaces the earlier one.
	 *
	 * @param ReferenceProviderInterface $provider Provider.
	 * @return void
	 * @throws \InvalidArgumentException For invalid keys.
	 */
	public function add( ReferenceProviderInterface $provider ): void {
		if ( ! preg_match( '/^[a-z0-9][a-z0-9_.\-]{0,62}$/', $provider->key() ) ) {
			throw new \InvalidArgumentException( 'Invalid reference provider key.' );
		}

		$this->providers[ $provider->key() ] = $provider;
	}

	/**
	 * Provider by key.
	 *
	 * @param string $key Key.
	 * @return ReferenceProviderInterface|null
	 */
	public function get( string $key ): ?ReferenceProviderInterface {
		return $this->providers[ $key ] ?? null;
	}

	/**
	 * All providers ordered by priority then key.
	 *
	 * @return ReferenceProviderInterface[]
	 */
	public function all(): array {
		$providers = array_values( $this->providers );

		usort(
			$providers,
			static function ( ReferenceProviderInterface $a, ReferenceProviderInterface $b ): int {
				return array( $a->priority(), $a->key() ) <=> array( $b->priority(), $b->key() );
			}
		);

		return $providers;
	}

	/**
	 * Providers participating in a scope, in execution order.
	 *
	 * @param ScanScope $scope Scope.
	 * @return ReferenceProviderInterface[]
	 */
	public function for_scope( ScanScope $scope ): array {
		return array_values(
			array_filter(
				$this->all(),
				static function ( ReferenceProviderInterface $provider ) use ( $scope ): bool {
					return $provider->supports( $scope );
				}
			)
		);
	}
}
