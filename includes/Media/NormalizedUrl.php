<?php
/**
 * Normalized URL value object.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Media;

defined( 'ABSPATH' ) || exit;

/**
 * A URL after Media File Fixer normalization (see UrlNormalizer and CLAUDE.md "Resource identity").
 */
final class NormalizedUrl {

	/**
	 * Lowercase scheme (http or https).
	 *
	 * @var string
	 */
	private $scheme;

	/**
	 * Lowercase host without trailing dot.
	 *
	 * @var string
	 */
	private $host;

	/**
	 * Non-default port or null.
	 *
	 * @var int|null
	 */
	private $port;

	/**
	 * Normalized, percent-encoded path starting with "/".
	 *
	 * @var string
	 */
	private $path;

	/**
	 * Query string without "?" ('' when none or when dropped).
	 *
	 * @var string
	 */
	private $query;

	/**
	 * ResourceLocation value.
	 *
	 * @var string
	 */
	private $location;

	/**
	 * Constructor.
	 *
	 * @param string   $scheme   Scheme.
	 * @param string   $host     Host.
	 * @param int|null $port     Port.
	 * @param string   $path     Path.
	 * @param string   $query    Query.
	 * @param string   $location ResourceLocation value.
	 */
	public function __construct( string $scheme, string $host, ?int $port, string $path, string $query, string $location ) {
		$this->scheme   = $scheme;
		$this->host     = $host;
		$this->port     = $port;
		$this->path     = $path;
		$this->query    = $query;
		$this->location = ResourceLocation::assert_valid( $location );
	}

	/**
	 * Scheme.
	 *
	 * @return string
	 */
	public function scheme(): string {
		return $this->scheme;
	}

	/**
	 * Host.
	 *
	 * @return string
	 */
	public function host(): string {
		return $this->host;
	}

	/**
	 * "host" or "host:port".
	 *
	 * @return string
	 */
	public function authority(): string {
		return null === $this->port ? $this->host : $this->host . ':' . $this->port;
	}

	/**
	 * Path.
	 *
	 * @return string
	 */
	public function path(): string {
		return $this->path;
	}

	/**
	 * Query ('' when none).
	 *
	 * @return string
	 */
	public function query(): string {
		return $this->query;
	}

	/**
	 * ResourceLocation value.
	 *
	 * @return string
	 */
	public function location(): string {
		return $this->location;
	}

	/**
	 * Whether the URL is served by this site.
	 *
	 * @return bool
	 */
	public function is_local(): bool {
		return ResourceLocation::LOCAL === $this->location;
	}

	/**
	 * Last path segment, decoded for display (e.g. "old-banner.jpg").
	 *
	 * @return string
	 */
	public function file_name(): string {
		$segments = explode( '/', rtrim( $this->path, '/' ) );

		return rawurldecode( (string) end( $segments ) );
	}

	/**
	 * Canonical absolute URL.
	 *
	 * @return string
	 */
	public function absolute(): string {
		return $this->scheme . '://' . $this->authority() . $this->path . ( '' === $this->query ? '' : '?' . $this->query );
	}

	/**
	 * Identity string (ADR-024): "local:<path>[?query]" or "external:<absolute URL>".
	 *
	 * @return string
	 */
	public function identity(): string {
		if ( $this->is_local() ) {
			return 'local:' . $this->path . ( '' === $this->query ? '' : '?' . $this->query );
		}

		return 'external:' . $this->absolute();
	}
}
