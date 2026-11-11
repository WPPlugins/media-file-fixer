<?php
/**
 * IssueResolution state vocabulary.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Diagnosis;

use MediaFileFixer\Support\States;

defined( 'ABSPATH' ) || exit;

/**
 * Why an issue was resolved (issues.resolution).
 */
final class IssueResolution extends States {

	/**
	 * A verified repair fixed it.
	 */
	const REPAIRED = 'repaired';

	/**
	 * A later validation no longer found the problem.
	 */
	const NOT_DETECTED = 'not_detected';

	/**
	 * Nothing references the resource any more.
	 */
	const NO_LONGER_REFERENCED = 'no_longer_referenced';

	/**
	 * Marked resolved by a user.
	 */
	const MANUAL = 'manual';

	/**
	 * {@inheritDoc}
	 */
	public static function all(): array {
		return array(
			self::REPAIRED,
			self::NOT_DETECTED,
			self::NO_LONGER_REFERENCED,
			self::MANUAL,
		);
	}
}
