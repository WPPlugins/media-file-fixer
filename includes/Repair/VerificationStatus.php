<?php
/**
 * VerificationStatus state vocabulary.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

use MediaFileFixer\Support\States;

defined( 'ABSPATH' ) || exit;

/**
 * Post-repair verification result (repairs.verification_status).
 */
final class VerificationStatus extends States {

	/**
	 * Not verified yet.
	 */
	const PENDING = 'pending';

	/**
	 * Re-validation confirmed the fix.
	 */
	const PASSED = 'passed';

	/**
	 * Re-validation still finds a problem.
	 */
	const FAILED = 'failed';

	/**
	 * Not applicable.
	 */
	const SKIPPED = 'skipped';

	/**
	 * {@inheritDoc}
	 */
	public static function all(): array {
		return array(
			self::PENDING,
			self::PASSED,
			self::FAILED,
			self::SKIPPED,
		);
	}
}
