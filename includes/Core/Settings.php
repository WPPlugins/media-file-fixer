<?php
/**
 * Plugin settings repository.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, validates and persists the plugin settings stored in a single small option.
 *
 * The schema is the single source of truth for keys, types and defaults; the REST settings
 * endpoint derives its arguments from it (CLAUDE.md ADR-011).
 */
class Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'media_file_fixer_settings';

	/**
	 * The administrator's consent to contact the servers hosting external media.
	 *
	 * Off until somebody turns it on. Builds before the WordPress.org review stored this under
	 * `include_external`, which defaulted to on, so a stored `true` there cannot be told from nobody
	 * having been asked. Using a new key means no old value can ever be read as consent, whichever way
	 * a site arrives at this code: no upgrade routine has to run for that to hold.
	 */
	const EXTERNAL_CHECKS = 'check_external_media';

	/**
	 * Cached, sanitized settings for the current request.
	 *
	 * @var array<string, mixed>|null
	 */
	private $cache = null;

	/**
	 * Settings schema.
	 *
	 * Each entry: type (boolean only for now), default, and a translatable label and description
	 * used by the settings screen.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function schema(): array {
		return array(
			self::EXTERNAL_CHECKS      => array(
				'type'        => 'boolean',
				'default'     => false,
				'label'       => __( 'Check external media URLs', 'media-file-fixer' ),
				'description' => __( 'When enabled, Media File Fixer sends requests to external media URLs found on your site to check whether those files are available. These requests are sent directly to the third-party servers hosting those files, which see your server’s IP address and the address of the file. While this is off, no request is sent and those files are reported as Not Checked.', 'media-file-fixer' ),
			),
			'check_thumbnails'         => array(
				'type'        => 'boolean',
				'default'     => true,
				'label'       => __( 'Check Thumbnails', 'media-file-fixer' ),
				'description' => __( 'Verify the generated image sizes (thumbnails) of Media Library images.', 'media-file-fixer' ),
			),
			'suggest_replacements'     => array(
				'type'        => 'boolean',
				'default'     => true,
				'label'       => __( 'Auto-suggest Replacements', 'media-file-fixer' ),
				'description' => __( 'Suggest similar files from your Media Library when a file is missing.', 'media-file-fixer' ),
			),
			'debug_logging'            => array(
				'type'        => 'boolean',
				'default'     => false,
				'label'       => __( 'Debug Logging', 'media-file-fixer' ),
				'description' => __( 'Write diagnostic messages to the PHP error log. Leave off unless troubleshooting.', 'media-file-fixer' ),
			),
			'delete_data_on_uninstall' => array(
				'type'        => 'boolean',
				'default'     => false,
				'label'       => __( 'Delete Data on Uninstall', 'media-file-fixer' ),
				'description' => __( 'Remove Media File Fixer settings, scan results and history when the plugin is deleted. Your media files are never deleted.', 'media-file-fixer' ),
			),
		);
	}

	/**
	 * Default values keyed by setting name.
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		$defaults = array();

		foreach ( $this->schema() as $key => $definition ) {
			$defaults[ $key ] = $definition['default'];
		}

		return $defaults;
	}

	/**
	 * All settings, merged over defaults and sanitized.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$this->cache = $this->sanitize( is_array( $stored ) ? $stored : array() );
		}

		return $this->cache;
	}

	/**
	 * Returns a single setting value.
	 *
	 * @param string $key Setting name.
	 * @return mixed|null Value, or null for unknown keys.
	 */
	public function get( string $key ) {
		$all = $this->all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Merges values into the stored settings and persists them.
	 *
	 * Unknown keys are ignored; known keys are coerced to their schema type.
	 *
	 * @param array<string, mixed> $values Values to update.
	 * @return array<string, mixed> The settings after the update.
	 */
	public function update( array $values ): array {
		$settings = $this->sanitize( array_merge( $this->all(), $values ) );

		update_option( self::OPTION, $settings, true );
		$this->cache = $settings;

		return $settings;
	}

	/**
	 * Stores defaults when the option does not exist yet. Existing values are never overwritten.
	 *
	 * @return void
	 */
	public function ensure_defaults(): void {
		add_option( self::OPTION, $this->defaults(), '', true );
		$this->cache = null;
	}

	/**
	 * Produces a complete, type-safe settings array from untrusted input.
	 *
	 * @param array<string, mixed> $input Raw values.
	 * @return array<string, mixed>
	 */
	public function sanitize( array $input ): array {
		$clean = array();

		foreach ( $this->schema() as $key => $definition ) {
			$value = array_key_exists( $key, $input ) ? $input[ $key ] : $definition['default'];

			$clean[ $key ] = $this->sanitize_value( $value, $definition );
		}

		return $clean;
	}

	/**
	 * Coerces a single value to its schema type.
	 *
	 * @param mixed                $value      Raw value.
	 * @param array<string, mixed> $definition Schema definition.
	 * @return mixed
	 */
	private function sanitize_value( $value, array $definition ) {
		switch ( $definition['type'] ) {
			case 'boolean':
				return (bool) rest_sanitize_boolean( is_scalar( $value ) ? $value : false );
			default:
				return $definition['default'];
		}
	}

	/**
	 * Clears the per-request cache (used after external option changes).
	 *
	 * @return void
	 */
	public function flush_cache(): void {
		$this->cache = null;
	}
}
