<?php
/**
 * Container exception.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a service cannot be resolved.
 */
final class ContainerException extends \RuntimeException {

	/**
	 * Creates an exception for an unknown service.
	 *
	 * @param string $id Service identifier.
	 * @return self
	 */
	public static function not_found( string $id ): self {
		return new self( sprintf( 'Service "%s" is not registered.', $id ) );
	}

	/**
	 * Creates an exception for a circular dependency.
	 *
	 * @param string $id Service identifier.
	 * @return self
	 */
	public static function circular( string $id ): self {
		return new self( sprintf( 'Circular dependency detected while resolving "%s".', $id ) );
	}
}
