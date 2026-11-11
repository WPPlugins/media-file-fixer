<?php
/**
 * ScanType state vocabulary.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner;

use MediaFileFixer\Support\States;

defined( 'ABSPATH' ) || exit;

/**
 * Scan types (scans.scan_type).
 */
final class ScanType extends States {

	/**
	 * Started by a user.
	 */
	const MANUAL = 'manual';

	/**
	 * Started by a schedule (Pro).
	 */
	const SCHEDULED = 'scheduled';

	/**
	 * Targeted re-validation of selected resources.
	 */
	const RECHECK = 'recheck';

	/**
	 * {@inheritDoc}
	 */
	public static function all(): array {
		return array(
			self::MANUAL,
			self::SCHEDULED,
			self::RECHECK,
		);
	}
}
