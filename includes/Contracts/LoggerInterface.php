<?php
/**
 * Logger contract.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Structured diagnostic logging. Implementations must never record secrets or personal data.
 */
interface LoggerInterface {

	/**
	 * Logs a debug message.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra context.
	 * @return void
	 */
	public function debug( string $message, array $context = array() ): void;

	/**
	 * Logs an informational message.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra context.
	 * @return void
	 */
	public function info( string $message, array $context = array() ): void;

	/**
	 * Logs a warning.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra context.
	 * @return void
	 */
	public function warning( string $message, array $context = array() ): void;

	/**
	 * Logs an error.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Extra context.
	 * @return void
	 */
	public function error( string $message, array $context = array() ): void;
}
