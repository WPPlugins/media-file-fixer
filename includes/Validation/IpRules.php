<?php
/**
 * Public/non-public IP address rules for outbound requests.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Validation;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether an IP address may be contacted by external media checks (SSRF protection).
 *
 * Blocks loopback, private, link-local (incl. cloud metadata 169.254.169.254), carrier-grade NAT,
 * documentation/benchmark, multicast, reserved and unspecified ranges for IPv4 and IPv6, and
 * IPv6 forms that embed an IPv4 address (mapped, NAT64, 6to4) when the embedded address is blocked.
 * Independent of PHP's FILTER_FLAG_NO_PRIV_RANGE/NO_RES_RANGE, whose coverage varies by version.
 */
final class IpRules {

	/**
	 * Blocked IPv4 CIDR ranges.
	 *
	 * @return string[]
	 */
	private static function blocked_ipv4(): array {
		return array(
			'0.0.0.0/8',
			'10.0.0.0/8',
			'100.64.0.0/10',
			'127.0.0.0/8',
			'169.254.0.0/16',
			'172.16.0.0/12',
			'192.0.0.0/24',
			'192.0.2.0/24',
			'192.88.99.0/24',
			'192.168.0.0/16',
			'198.18.0.0/15',
			'198.51.100.0/24',
			'203.0.113.0/24',
			'224.0.0.0/4',
			'240.0.0.0/4',
		);
	}

	/**
	 * Blocked IPv6 CIDR ranges (embedded-IPv4 forms are handled separately).
	 *
	 * @return string[]
	 */
	private static function blocked_ipv6(): array {
		return array(
			'::/128',
			'::1/128',
			'100::/64',
			'2001::/23',
			'2001:db8::/32',
			'fc00::/7',
			'fe80::/10',
			'fec0::/10',
			'ff00::/8',
		);
	}

	/**
	 * Whether the address is a valid, publicly routable IP that external checks may contact.
	 *
	 * @param string $ip IPv4 or IPv6 address (IPv6 may be wrapped in brackets).
	 * @return bool
	 */
	public static function is_public( string $ip ): bool {
		$ip     = trim( $ip, " \t\n\r\0\x0B[]" );
		$binary = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid input returns false.

		if ( false === $binary ) {
			return false;
		}

		if ( 4 === strlen( $binary ) ) {
			return ! self::in_any( $binary, self::blocked_ipv4() );
		}

		if ( 16 !== strlen( $binary ) ) {
			return false;
		}

		$embedded = self::embedded_ipv4( $binary );

		if ( null !== $embedded ) {
			return ! self::in_any( $embedded, self::blocked_ipv4() );
		}

		return ! self::in_any( $binary, self::blocked_ipv6() );
	}

	/**
	 * IPv4 address embedded in IPv4-mapped (::ffff:0:0/96), IPv4-compatible (::/96), NAT64
	 * (64:ff9b::/96) or 6to4 (2002::/16) IPv6 addresses.
	 *
	 * @param string $binary 16-byte address.
	 * @return string|null 4-byte address.
	 */
	private static function embedded_ipv4( string $binary ): ?string {
		$prefix96 = substr( $binary, 0, 12 );

		if ( str_repeat( "\0", 10 ) . "\xff\xff" === $prefix96 || "\x00\x64\xff\x9b" . str_repeat( "\0", 8 ) === $prefix96 ) {
			return substr( $binary, 12, 4 );
		}

		if ( str_repeat( "\0", 12 ) === $prefix96 && str_repeat( "\0", 4 ) !== substr( $binary, 12, 4 ) && "\0\0\0\1" !== substr( $binary, 12, 4 ) ) {
			return substr( $binary, 12, 4 );
		}

		if ( "\x20\x02" === substr( $binary, 0, 2 ) ) {
			return substr( $binary, 2, 4 );
		}

		return null;
	}

	/**
	 * Whether a binary address is inside any of the CIDR ranges of the same family.
	 *
	 * @param string   $binary Binary address.
	 * @param string[] $ranges CIDR ranges.
	 * @return bool
	 */
	private static function in_any( string $binary, array $ranges ): bool {
		foreach ( $ranges as $range ) {
			list( $network, $bits ) = explode( '/', $range );
			$network_binary         = inet_pton( $network );

			if ( strlen( $network_binary ) !== strlen( $binary ) ) {
				continue;
			}

			if ( self::matches( $binary, $network_binary, (int) $bits ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Prefix comparison.
	 *
	 * @param string $address Binary address.
	 * @param string $network Binary network.
	 * @param int    $bits    Prefix length.
	 * @return bool
	 */
	private static function matches( string $address, string $network, int $bits ): bool {
		$bytes = intdiv( $bits, 8 );

		if ( $bytes > 0 && substr( $address, 0, $bytes ) !== substr( $network, 0, $bytes ) ) {
			return false;
		}

		$remainder = $bits % 8;

		if ( 0 === $remainder ) {
			return true;
		}

		$mask = ( 0xff << ( 8 - $remainder ) ) & 0xff;

		return ( ord( $address[ $bytes ] ) & $mask ) === ( ord( $network[ $bytes ] ) & $mask );
	}
}
