<?php
/**
 * Site context for URL normalization.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Knows which hosts belong to this site and how to resolve relative URLs.
 *
 * Immutable and free of WordPress calls (except the from_wordpress() factory) so normalization is
 * deterministic and unit-testable.
 */
final class SiteContext {

	/**
	 * Local authorities ("host" or "host:port", lowercase, default ports removed).
	 *
	 * @var array<string, bool>
	 */
	private $local_authorities = array();

	/**
	 * Absolute home URL used to resolve relative URLs (always ends with "/").
	 *
	 * @var string
	 */
	private $home_url;

	/**
	 * Constructor.
	 *
	 * @param string   $home_url    Absolute site home URL.
	 * @param string[] $local_urls  URLs whose authority counts as local (home, site, uploads, CDN aliases).
	 * @throws \InvalidArgumentException When the home URL is not absolute http(s).
	 */
	public function __construct( string $home_url, array $local_urls = array() ) {
		$parts = wp_parse_url( $home_url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) ) {
			throw new \InvalidArgumentException( 'SiteContext requires an absolute http(s) home URL.' );
		}

		$this->home_url = rtrim( $home_url, '/' ) . '/';

		foreach ( array_merge( array( $home_url ), $local_urls ) as $url ) {
			$authority = self::authority_of( (string) $url );

			if ( null !== $authority ) {
				$this->local_authorities[ $authority ] = true;
			}
		}
	}

	/**
	 * Builds the context for the current WordPress site.
	 *
	 * @return self
	 */
	public static function from_wordpress(): self {
		$uploads = wp_upload_dir( null, false );
		$urls    = array( home_url( '/' ), site_url( '/' ) );

		if ( is_array( $uploads ) && ! empty( $uploads['baseurl'] ) ) {
			$urls[] = (string) $uploads['baseurl'];
		}

		/**
		 * Filters URLs whose host is treated as local to this site (e.g. an alternate domain that
		 * serves the same uploads directory). Only the scheme-less authority is used.
		 *
		 * @since 0.1.0
		 *
		 * @param string[] $urls Local URLs.
		 */
		$urls = (array) apply_filters( 'media_file_fixer_local_hosts', $urls );

		return new self( home_url( '/' ), array_map( 'strval', $urls ) );
	}

	/**
	 * Home URL (absolute, trailing slash).
	 *
	 * @return string
	 */
	public function home_url(): string {
		return $this->home_url;
	}

	/**
	 * Scheme used for protocol-relative URLs.
	 *
	 * @return string
	 */
	public function scheme(): string {
		return 0 === strpos( $this->home_url, 'https:' ) ? 'https' : 'http';
	}

	/**
	 * Whether an authority belongs to this site.
	 *
	 * @param string $authority "host" or "host:port" as produced by NormalizedUrl::authority().
	 * @return bool
	 */
	public function is_local_authority( string $authority ): bool {
		return isset( $this->local_authorities[ strtolower( $authority ) ] );
	}

	/**
	 * Normalized authority of an absolute URL, or null.
	 *
	 * @param string $url URL.
	 * @return string|null
	 */
	private static function authority_of( string $url ): ?string {
		$parts = wp_parse_url( trim( $url ) );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return null;
		}

		$scheme = strtolower( $parts['scheme'] ?? 'https' );
		$host   = rtrim( strtolower( $parts['host'] ), '.' );
		$port   = isset( $parts['port'] ) ? (int) $parts['port'] : null;

		if ( null !== $port && ( ( 'http' === $scheme && 80 === $port ) || ( 'https' === $scheme && 443 === $port ) ) ) {
			$port = null;
		}

		return null === $port ? $host : $host . ':' . $port;
	}
}
