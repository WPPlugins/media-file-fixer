<?php
/**
 * Maps local URLs to filesystem paths.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Validation;

defined( 'ABSPATH' ) || exit;

/**
 * Translates this site's URLs into paths under known roots — the uploads directory
 * (`wp_upload_dir()`), the content directory (`content_url()` → WP_CONTENT_DIR) and the WordPress
 * directory (`site_url()` → ABSPATH) — never assuming `/wp-content/uploads/`.
 *
 * Paths are decoded, rejected when they contain `..`, NUL bytes or backslashes, and existing files
 * must resolve (realpath) inside their root.
 */
class LocalPaths {

	/**
	 * Roots, most specific first: [url path prefix (decoded, no trailing slash), directory, name].
	 *
	 * @var array<int, array{0: string, 1: string, 2: string}>
	 */
	private $roots;

	/**
	 * Constructor.
	 *
	 * @param array<int, array{0: string, 1: string, 2: string}> $roots [url, directory, name] triples.
	 */
	public function __construct( array $roots ) {
		$clean = array();

		foreach ( $roots as list( $url, $directory, $name ) ) {
			$path = wp_parse_url( (string) $url, PHP_URL_PATH );

			if ( '' === (string) $directory ) {
				continue;
			}

			$clean[] = array( rtrim( rawurldecode( (string) $path ), '/' ), rtrim( str_replace( '\\', '/', (string) $directory ), '/' ), (string) $name );
		}

		usort(
			$clean,
			static function ( array $a, array $b ): int {
				return strlen( $b[0] ) <=> strlen( $a[0] );
			}
		);

		$this->roots = $clean;
	}

	/**
	 * Roots of the current site.
	 *
	 * @return self
	 */
	public static function from_wordpress(): self {
		$uploads = wp_upload_dir( null, false );
		$roots   = array();

		if ( is_array( $uploads ) && empty( $uploads['error'] ) && ! empty( $uploads['baseurl'] ) && ! empty( $uploads['basedir'] ) ) {
			$roots[] = array( (string) $uploads['baseurl'], (string) $uploads['basedir'], 'uploads' );
		}

		$roots[] = array( content_url(), WP_CONTENT_DIR, 'content' );
		$roots[] = array( site_url( '/' ), ABSPATH, 'wordpress' );

		return new self( $roots );
	}

	/**
	 * Uploads directory, or null.
	 *
	 * @return string|null
	 */
	public function uploads_dir(): ?string {
		foreach ( $this->roots as $root ) {
			if ( 'uploads' === $root[2] ) {
				return $root[1];
			}
		}

		return null;
	}

	/**
	 * Uploads URL path prefix (decoded, no trailing slash), or null.
	 *
	 * @return string|null
	 */
	public function uploads_url_path(): ?string {
		foreach ( $this->roots as $root ) {
			if ( 'uploads' === $root[2] ) {
				return $root[0];
			}
		}

		return null;
	}

	/**
	 * Maps a local absolute URL (or URL path) to a file path.
	 *
	 * @param string $url URL or path.
	 * @return array{path: string, root: string, relative: string}|null Null when outside every root or unsafe.
	 */
	public function map_url( string $url ): ?array {
		$path = wp_parse_url( $url, PHP_URL_PATH );

		if ( ! is_string( $path ) || '' === $path ) {
			return null;
		}

		$decoded = rawurldecode( $path );

		foreach ( $this->roots as list( $prefix, $directory, $name ) ) {
			if ( '' !== $prefix && 0 !== strpos( $decoded, $prefix . '/' ) ) {
				continue;
			}

			$relative = ltrim( substr( $decoded, strlen( $prefix ) ), '/' );
			$file     = $this->join( $directory, $relative );

			return null === $file ? null : array(
				'path'     => $file,
				'root'     => $name,
				'relative' => $relative,
			);
		}

		return null;
	}

	/**
	 * Path of an uploads-relative file (e.g. `_wp_attached_file`), or null when unsafe/unavailable.
	 *
	 * @param string $relative Uploads-relative path.
	 * @return string|null
	 */
	public function uploads_file( string $relative ): ?string {
		$directory = $this->uploads_dir();

		return null === $directory ? null : $this->join( $directory, ltrim( str_replace( '\\', '/', $relative ), '/' ) );
	}

	/**
	 * Whether a path is an existing regular, readable file inside its root (symlinks resolved).
	 *
	 * @param string $path Path from map_url()/uploads_file().
	 * @return bool
	 */
	public function is_safe_file( string $path ): bool {
		clearstatcache( true, $path );

		if ( ! @is_file( $path ) || ! @is_readable( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir restrictions must not emit warnings.
			return false;
		}

		$real = realpath( $path );

		if ( false === $real ) {
			return false;
		}

		$real = str_replace( '\\', '/', $real );

		foreach ( $this->roots as $root ) {
			$base = realpath( $root[1] );

			if ( false !== $base && 0 === strpos( $real, rtrim( str_replace( '\\', '/', $base ), '/' ) . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Joins a root and a relative path when the relative path is safe.
	 *
	 * @param string $directory Root directory.
	 * @param string $relative  Relative path.
	 * @return string|null
	 */
	private function join( string $directory, string $relative ): ?string {
		if ( '' === $relative || false !== strpos( $relative, "\0" ) || false !== strpos( $relative, '\\' ) || '/' === substr( $relative, -1 ) ) {
			return null;
		}

		foreach ( explode( '/', $relative ) as $segment ) {
			if ( '..' === $segment || '.' === $segment ) {
				return null;
			}
		}

		return $directory . '/' . $relative;
	}
}
