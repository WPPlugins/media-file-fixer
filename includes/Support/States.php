<?php
/**
 * Base for centralized state vocabularies.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Support;

defined( 'ABSPATH' ) || exit;

/**
 * A closed set of string states with optional transition rules.
 *
 * Subclasses declare constants, list them in all() and, when the state is a lifecycle, the
 * allowed transitions. Stored values must never be renamed once released.
 */
abstract class States {

	/**
	 * All allowed values.
	 *
	 * @return string[]
	 */
	abstract public static function all(): array;

	/**
	 * Allowed transitions: from => list of to. Empty when any value may follow any other.
	 *
	 * @return array<string, string[]>
	 */
	public static function transitions(): array {
		return array();
	}

	/**
	 * Whether a value is allowed.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function is_valid( string $value ): bool {
		return in_array( $value, static::all(), true );
	}

	/**
	 * Throws unless the value is allowed.
	 *
	 * @param string $value Value.
	 * @return string The value.
	 * @throws InvalidStateException When invalid.
	 */
	public static function assert_valid( string $value ): string {
		if ( ! static::is_valid( $value ) ) {
			throw new InvalidStateException( sprintf( 'Invalid %s value "%s".', esc_html( static::class ), esc_html( $value ) ) );
		}

		return $value;
	}

	/**
	 * Whether moving from one state to another is allowed. Staying in the same state is allowed.
	 *
	 * @param string $from Current state.
	 * @param string $to   Target state.
	 * @return bool
	 */
	public static function can_transition( string $from, string $to ): bool {
		if ( ! static::is_valid( $from ) || ! static::is_valid( $to ) ) {
			return false;
		}

		if ( $from === $to ) {
			return true;
		}

		$transitions = static::transitions();

		if ( empty( $transitions ) ) {
			return true;
		}

		return in_array( $to, $transitions[ $from ] ?? array(), true );
	}

	/**
	 * Throws unless the transition is allowed.
	 *
	 * @param string $from Current state.
	 * @param string $to   Target state.
	 * @return void
	 * @throws InvalidStateException When not allowed.
	 */
	public static function assert_transition( string $from, string $to ): void {
		if ( ! static::can_transition( $from, $to ) ) {
			throw new InvalidStateException( sprintf( 'Transition %s → %s is not allowed for %s.', esc_html( $from ), esc_html( $to ), esc_html( static::class ) ) );
		}
	}

	/**
	 * States with no outgoing transitions.
	 *
	 * @return string[]
	 */
	public static function terminal(): array {
		$transitions = static::transitions();

		if ( empty( $transitions ) ) {
			return array();
		}

		return array_values(
			array_filter(
				static::all(),
				static function ( string $state ) use ( $transitions ): bool {
					return empty( $transitions[ $state ] );
				}
			)
		);
	}
}
