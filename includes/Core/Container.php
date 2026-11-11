<?php
/**
 * Minimal service container.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Lazily builds and shares services by identifier.
 *
 * Services are registered as factories and instantiated once on first use, so nothing is
 * constructed on requests that never need it (e.g. admin services on frontend requests).
 */
final class Container {

	/**
	 * Registered factories keyed by service identifier.
	 *
	 * @var array<string, callable>
	 */
	private $factories = array();

	/**
	 * Instantiated shared services keyed by service identifier.
	 *
	 * @var array<string, mixed>
	 */
	private $instances = array();

	/**
	 * Services currently being resolved, used to detect circular dependencies.
	 *
	 * @var array<string, bool>
	 */
	private $resolving = array();

	/**
	 * Registers a shared service factory.
	 *
	 * The factory receives the container and must return the service instance.
	 * Re-registering an identifier replaces the factory and discards any built instance.
	 *
	 * @param string   $id      Service identifier (usually the class name).
	 * @param callable $factory Factory callback: function ( Container $container ): mixed.
	 * @return void
	 */
	public function set( string $id, callable $factory ): void {
		$this->factories[ $id ] = $factory;
		unset( $this->instances[ $id ] );
	}

	/**
	 * Whether a service is registered.
	 *
	 * @param string $id Service identifier.
	 * @return bool
	 */
	public function has( string $id ): bool {
		return isset( $this->factories[ $id ] ) || array_key_exists( $id, $this->instances );
	}

	/**
	 * Returns the shared instance of a service, building it on first access.
	 *
	 * @param string $id Service identifier.
	 * @return mixed
	 * @throws ContainerException When the service is unknown or has a circular dependency.
	 */
	public function get( string $id ) {
		if ( array_key_exists( $id, $this->instances ) ) {
			return $this->instances[ $id ];
		}

		if ( ! isset( $this->factories[ $id ] ) ) {
			throw ContainerException::not_found( esc_html( $id ) );
		}

		if ( isset( $this->resolving[ $id ] ) ) {
			throw ContainerException::circular( esc_html( $id ) );
		}

		$this->resolving[ $id ] = true;

		try {
			$this->instances[ $id ] = ( $this->factories[ $id ] )( $this );
		} finally {
			unset( $this->resolving[ $id ] );
		}

		return $this->instances[ $id ];
	}
}
