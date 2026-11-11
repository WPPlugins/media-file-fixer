<?php
/**
 * PSR-4 autoloader.
 *
 * The plugin deliberately has no runtime Composer dependency (CLAUDE.md ADR-004), so it ships
 * this small autoloader instead.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer;

defined( 'ABSPATH' ) || exit;

/**
 * Maps a namespace prefix to a base directory using PSR-4 rules.
 */
final class Autoloader {

	/**
	 * Registered namespace prefix => base directory pairs.
	 *
	 * @var array<string, string>
	 */
	private static $prefixes = array();

	/**
	 * Whether the SPL autoloader has been registered.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Registers a namespace prefix and ensures the SPL autoloader is active.
	 *
	 * @param string $prefix   Namespace prefix, e.g. "MediaFileFixer\".
	 * @param string $base_dir Absolute directory that maps to the prefix.
	 * @return void
	 */
	public static function register( string $prefix, string $base_dir ): void {
		$prefix   = trim( $prefix, '\\' ) . '\\';
		$base_dir = rtrim( $base_dir, '/\\' ) . '/';

		self::$prefixes[ $prefix ] = $base_dir;

		if ( ! self::$registered ) {
			spl_autoload_register( array( self::class, 'load' ) );
			self::$registered = true;
		}
	}

	/**
	 * Resolves the file path for a class without loading it.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return string|null Absolute file path, or null when the class is outside registered prefixes.
	 */
	public static function resolve( string $class_name ): ?string {
		$class_name = ltrim( $class_name, '\\' );

		foreach ( self::$prefixes as $prefix => $base_dir ) {
			if ( 0 !== strpos( $class_name, $prefix ) ) {
				continue;
			}

			$relative = substr( $class_name, strlen( $prefix ) );

			// Reject anything that is not a plain namespaced identifier (defence in depth).
			if ( '' === $relative || ! preg_match( '/^[A-Za-z_][A-Za-z0-9_\\\\]*$/', $relative ) ) {
				return null;
			}

			return $base_dir . str_replace( '\\', '/', $relative ) . '.php';
		}

		return null;
	}

	/**
	 * SPL autoload callback.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function load( string $class_name ): void {
		$file = self::resolve( $class_name );

		if ( null !== $file && is_readable( $file ) ) {
			require_once $file;
		}
	}
}
