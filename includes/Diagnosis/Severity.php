<?php
/**
 * Issue severity definitions.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Diagnosis;

defined( 'ABSPATH' ) || exit;

/**
 * Central severity levels. Presentation text lives here, not in templates.
 */
final class Severity {

	const CRITICAL = 'critical';
	const WARNING  = 'warning';
	const NOTICE   = 'notice';

	/**
	 * Severity definitions ordered from most to least severe.
	 *
	 * `tone` maps to the admin badge styles (danger, warning, info).
	 *
	 * @return array<string, array{label: string, tone: string, weight: int}>
	 */
	public static function all(): array {
		return array(
			self::CRITICAL => array(
				'label'  => __( 'Critical', 'media-file-fixer' ),
				'tone'   => 'danger',
				'weight' => 3,
			),
			self::WARNING  => array(
				'label'  => __( 'Warning', 'media-file-fixer' ),
				'tone'   => 'warning',
				'weight' => 2,
			),
			self::NOTICE   => array(
				'label'  => __( 'Notice', 'media-file-fixer' ),
				'tone'   => 'info',
				'weight' => 1,
			),
		);
	}

	/**
	 * Returns a severity definition.
	 *
	 * @param string $severity Severity key.
	 * @return array{label: string, tone: string, weight: int}|null
	 */
	public static function get( string $severity ): ?array {
		$all = self::all();

		return $all[ $severity ] ?? null;
	}
}
