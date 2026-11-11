<?php
/**
 * Host name resolution contract.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Validation;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves a host name to IP addresses (swappable in tests).
 */
interface HostResolverInterface {

	/**
	 * IPv4 and IPv6 addresses of a host; an IP literal resolves to itself.
	 *
	 * @param string $host Host name or IP literal.
	 * @return string[] Addresses (empty when the host does not resolve).
	 */
	public function resolve( string $host ): array;
}
