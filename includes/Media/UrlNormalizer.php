<?php
/**
 * URL normalizer.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Turns URLs found in content into canonical NormalizedUrl objects so the same media resource is
 * recognised however it was written (CLAUDE.md "Resource identity", ADR-024).
 *
 * Input must already be HTML-entity decoded by the discovery layer.
 */
final class UrlNormalizer {

	/**
	 * Longest URL accepted.
	 */
	const MAX_LENGTH = 8192;

	/**
	 * Characters kept literally inside a path segment (RFC 3986 pchar without pct-encoded).
	 */
	const PATH_SAFE = '/[A-Za-z0-9\-._~!$&\'()*+,;=:@]/';

	/**
	 * Site context.
	 *
	 * @var SiteContext
	 */
	private $site;

	/**
	 * Constructor.
	 *
	 * @param SiteContext $site Site context.
	 */
	public function __construct( SiteContext $site ) {
		$this->site = $site;
	}

	/**
	 * Normalizes a URL.
	 *
	 * @param string      $url      URL as found (absolute, protocol-relative, root- or document-relative).
	 * @param string|null $base_url Absolute URL of the document the URL appeared in (defaults to home URL).
	 * @return NormalizedUrl|null Null when the value is not a supported media URL.
	 */
	public function normalize( string $url, ?string $base_url = null ): ?NormalizedUrl {
		$url = trim( $url );

		if ( '' === $url || strlen( $url ) > self::MAX_LENGTH || preg_match( '/[\x00-\x1F\x7F]/', $url ) ) {
			return null;
		}

		$absolute = $this->to_absolute( $url, $base_url ?? $this->site->home_url() );

		if ( null === $absolute ) {
			return null;
		}

		$parts = wp_parse_url( $absolute );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return null;
		}

		$scheme = strtolower( $parts['scheme'] );

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return null;
		}

		$host = rtrim( function_exists( 'mb_strtolower' ) ? mb_strtolower( $parts['host'], 'UTF-8' ) : strtolower( $parts['host'] ), '.' );

		// Reject empty hosts, forbidden characters and invalid UTF-8 (preg_match returns false).
		if ( '' === $host || 0 !== preg_match( '/[\s\/\\\\?#@<>"]/u', $host ) ) {
			return null;
		}

		$port = isset( $parts['port'] ) ? (int) $parts['port'] : null;

		if ( null !== $port && ( ( 'http' === $scheme && 80 === $port ) || ( 'https' === $scheme && 443 === $port ) ) ) {
			$port = null;
		}

		$authority = null === $port ? $host : $host . ':' . $port;
		$local     = $this->site->is_local_authority( $authority );
		$path      = $this->normalize_path( (string) ( $parts['path'] ?? '/' ) );
		$query     = isset( $parts['query'] ) ? (string) $parts['query'] : '';

		// Static local files ignore query strings (?ver=, cache busters); dynamic local endpoints keep them.
		if ( $local && $this->has_file_extension( $path ) ) {
			$query = '';
		}

		return new NormalizedUrl(
			$scheme,
			$host,
			$port,
			$path,
			$query,
			$local ? ResourceLocation::LOCAL : ResourceLocation::EXTERNAL
		);
	}

	/**
	 * Resolves the supported URL forms to an absolute URL string (fragment removed).
	 *
	 * Userinfo (user:pass@) is discarded so credentials are never stored.
	 *
	 * @param string $url      URL.
	 * @param string $base_url Absolute base URL.
	 * @return string|null
	 */
	private function to_absolute( string $url, string $base_url ): ?string {
		$hash = strpos( $url, '#' );

		if ( false !== $hash ) {
			$url = substr( $url, 0, $hash );
		}

		if ( '' === $url || '?' === $url[0] ) {
			return null;
		}

		if ( 0 === strpos( $url, '//' ) ) {
			$url = $this->site->scheme() . ':' . $url;
		} elseif ( preg_match( '/^[a-zA-Z][a-zA-Z0-9+.\-]*:/', $url ) ) {
			if ( ! preg_match( '#^https?://#i', $url ) ) {
				return null;
			}
		} else {
			$base = wp_parse_url( $base_url );

			if ( ! is_array( $base ) || empty( $base['host'] ) || empty( $base['scheme'] ) ) {
				return null;
			}

			$origin = strtolower( $base['scheme'] ) . '://' . $base['host'] . ( isset( $base['port'] ) ? ':' . (int) $base['port'] : '' );

			if ( '/' === $url[0] ) {
				$url = $origin . $url;
			} else {
				$base_path = (string) ( $base['path'] ?? '/' );
				$directory = substr( $base_path, 0, (int) strrpos( $base_path, '/' ) + 1 );
				$url       = $origin . ( '' === $directory ? '/' : $directory ) . $url;
			}
		}//end if

		// Drop userinfo.
		return (string) preg_replace( '#^(https?://)[^/?\#]*@#i', '$1', $url );
	}

	/**
	 * Removes dot segments and canonicalizes percent-encoding per segment.
	 *
	 * @param string $path Raw path.
	 * @return string
	 */
	private function normalize_path( string $path ): string {
		if ( '' === $path ) {
			return '/';
		}

		$output = array();

		foreach ( explode( '/', $path ) as $index => $segment ) {
			$decoded = rawurldecode( $segment );

			if ( '.' === $decoded ) {
				continue;
			}

			if ( '..' === $decoded ) {
				if ( count( $output ) > 1 ) {
					array_pop( $output );
				}
				continue;
			}

			if ( 0 === $index && '' === $segment ) {
				$output[] = '';
				continue;
			}

			$output[] = $this->encode_segment( $decoded );
		}//end foreach

		$normalized = implode( '/', $output );

		// Preserve a trailing slash, including after a removed "." or ".." segment.
		if ( preg_match( '#/(\.{1,2})?$#', rawurldecode( $path ) ) && '/' !== substr( $normalized, -1 ) ) {
			$normalized .= '/';
		}

		return 0 === strpos( $normalized, '/' ) ? $normalized : '/' . $normalized;
	}

	/**
	 * Percent-encodes every byte that is not a literal path character.
	 *
	 * @param string $segment Decoded segment.
	 * @return string
	 */
	private function encode_segment( string $segment ): string {
		$encoded = '';
		$length  = strlen( $segment );

		for ( $i = 0; $i < $length; $i++ ) {
			$char     = $segment[ $i ];
			$encoded .= preg_match( self::PATH_SAFE, $char ) ? $char : sprintf( '%%%02X', ord( $char ) );
		}

		return $encoded;
	}

	/**
	 * Whether the last path segment has a file extension.
	 *
	 * @param string $path Normalized path.
	 * @return bool
	 */
	private function has_file_extension( string $path ): bool {
		$last = (string) substr( $path, (int) strrpos( $path, '/' ) + 1 );

		return (bool) preg_match( '/\.[A-Za-z0-9]{1,8}$/', $last );
	}
}
