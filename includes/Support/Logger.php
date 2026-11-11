<?php
/**
 * Error-log backed logger.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Support;

use MediaFileFixer\Contracts\LoggerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Writes redacted, single-line entries to the PHP error log.
 *
 * Disabled by default. Enabled when the "Debug Logging" setting is on, or when WordPress debug
 * logging is on (`WP_DEBUG` + `WP_DEBUG_LOG`). Errors are logged whenever WordPress debug
 * logging is on, even if the setting is off.
 */
class Logger implements LoggerInterface {

	/**
	 * Context keys whose values are always redacted.
	 */
	const SENSITIVE_KEY_PATTERN = '/(pass|secret|token|nonce|key|auth|cookie|email|signature)/i';

	/**
	 * Resolves whether the plugin's debug logging setting is enabled.
	 *
	 * @var callable
	 */
	private $setting_enabled;

	/**
	 * Output sink; defaults to error_log(). Injectable for tests.
	 *
	 * @var callable
	 */
	private $writer;

	/**
	 * Constructor.
	 *
	 * @param callable      $setting_enabled Returns true when the debug logging setting is on.
	 * @param callable|null $writer          Receives each formatted line.
	 */
	public function __construct( callable $setting_enabled, ?callable $writer = null ) {
		$this->setting_enabled = $setting_enabled;
		$this->writer          = $writer ?? static function ( string $line ): void {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Controlled, opt-in diagnostic logging.
			error_log( $line );
		};
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra context.
	 */
	public function debug( string $message, array $context = array() ): void {
		$this->log( 'debug', $message, $context );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra context.
	 */
	public function info( string $message, array $context = array() ): void {
		$this->log( 'info', $message, $context );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra context.
	 */
	public function warning( string $message, array $context = array() ): void {
		$this->log( 'warning', $message, $context );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra context.
	 */
	public function error( string $message, array $context = array() ): void {
		$this->log( 'error', $message, $context );
	}

	/**
	 * Whether a message of the given level should be written.
	 *
	 * @param string $level Log level.
	 * @return bool
	 */
	public function is_enabled( string $level = 'debug' ): bool {
		if ( ( $this->setting_enabled )() ) {
			return true;
		}

		$wp_debug_log = defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;

		return $wp_debug_log && 'error' === $level;
	}

	/**
	 * Formats and writes a log line.
	 *
	 * @param string               $level   Log level.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra context.
	 * @return void
	 */
	private function log( string $level, string $message, array $context ): void {
		if ( ! $this->is_enabled( $level ) ) {
			return;
		}

		$line = sprintf( '[Media File Fixer] [%s] %s', strtoupper( $level ), $this->single_line( $message ) );

		if ( ! empty( $context ) ) {
			$encoded = wp_json_encode( $this->redact( $context ) );
			$line   .= ' ' . ( false === $encoded ? '{}' : $encoded );
		}

		( $this->writer )( $line );
	}

	/**
	 * Recursively redacts sensitive context values.
	 *
	 * @param array<mixed> $context Context.
	 * @return array<mixed>
	 */
	public function redact( array $context ): array {
		foreach ( $context as $key => $value ) {
			if ( is_string( $key ) && preg_match( self::SENSITIVE_KEY_PATTERN, $key ) ) {
				$context[ $key ] = '[redacted]';
			} elseif ( is_array( $value ) ) {
				$context[ $key ] = $this->redact( $value );
			} elseif ( is_object( $value ) ) {
				$context[ $key ] = '[object ' . get_class( $value ) . ']';
			}
		}

		return $context;
	}

	/**
	 * Collapses newlines so every entry stays on one line (prevents log injection).
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private function single_line( string $message ): string {
		return (string) preg_replace( '/[\r\n]+/', ' ', $message );
	}
}
