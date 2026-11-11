<?php
/**
 * System DNS host resolver.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Validation;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves A and AAAA records with PHP's resolver functions.
 */
final class DnsHostResolver implements HostResolverInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @param string $host Host name or IP literal.
	 */
	public function resolve( string $host ): array {
		$host = strtolower( trim( $host, " \t\n\r\0\x0B[]." ) );

		if ( '' === $host ) {
			return array();
		}

		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}

		$addresses = array();
		$ipv4      = @gethostbynamel( $host ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Resolution failures return false.

		if ( is_array( $ipv4 ) ) {
			$addresses = $ipv4;
		}

		if ( function_exists( 'dns_get_record' ) && defined( 'DNS_AAAA' ) ) {
			$records = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Resolution failures return false.

			foreach ( is_array( $records ) ? $records : array() as $record ) {
				if ( ! empty( $record['ipv6'] ) ) {
					$addresses[] = (string) $record['ipv6'];
				}
			}
		}

		return array_values( array_unique( $addresses ) );
	}
}
