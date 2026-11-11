<?php
/**
 * Validation options snapshot.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Validation;

use MediaFileFixer\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings used by one scan's validation stage, captured when the scan starts (`scans.options.validation`).
 */
final class ValidationOptions {

	/**
	 * Whether external URLs are requested.
	 *
	 * @var bool
	 */
	public $external;

	/**
	 * Whether generated image sizes of attachments are verified.
	 *
	 * @var bool
	 */
	public $thumbnails;

	/**
	 * Constructor.
	 *
	 * @param bool $external   External checks.
	 * @param bool $thumbnails Generated size checks.
	 */
	public function __construct( bool $external, bool $thumbnails ) {
		$this->external   = $external;
		$this->thumbnails = $thumbnails;
	}

	/**
	 * From plugin settings.
	 *
	 * @param Settings $settings Settings.
	 * @return self
	 */
	public static function from_settings( Settings $settings ): self {
		return new self( (bool) $settings->get( Settings::EXTERNAL_CHECKS ), (bool) $settings->get( 'check_thumbnails' ) );
	}

	/**
	 * From a scan options snapshot. A scan that recorded no choice has no consent to contact other
	 * websites, so external checks default to off (thumbnails, which stay on this server, to on).
	 *
	 * @param array<string, mixed> $options Scan options.
	 * @return self
	 */
	public static function from_scan_options( array $options ): self {
		$validation = (array) ( $options['validation'] ?? array() );

		return new self( (bool) ( $validation['external'] ?? false ), (bool) ( $validation['thumbnails'] ?? true ) );
	}

	/**
	 * Persistable snapshot.
	 *
	 * @return array{external: bool, thumbnails: bool}
	 */
	public function to_array(): array {
		return array(
			'external'   => $this->external,
			'thumbnails' => $this->thumbnails,
		);
	}
}
