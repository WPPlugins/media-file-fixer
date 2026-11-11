<?php
/**
 * Capability checks.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Central place for deciding who may use Media File Fixer (CLAUDE.md ADR-009).
 */
class Capabilities {

	/**
	 * Default capability required for every screen and endpoint.
	 */
	const DEFAULT_CAPABILITY = 'manage_options';

	/**
	 * Capability required to view and operate Media File Fixer.
	 *
	 * @return string
	 */
	public function manage_capability(): string {
		/**
		 * Filters the capability required to use Media File Fixer.
		 *
		 * @since 0.1.0
		 *
		 * @param string $capability Capability name. Default 'manage_options'.
		 */
		$capability = apply_filters( 'media_file_fixer_capability', self::DEFAULT_CAPABILITY );

		if ( ! is_string( $capability ) || '' === trim( $capability ) ) {
			return self::DEFAULT_CAPABILITY;
		}

		return $capability;
	}

	/**
	 * Whether the current user may use Media File Fixer.
	 *
	 * @return bool
	 */
	public function current_user_can_manage(): bool {
		return current_user_can( $this->manage_capability() );
	}
}
