<?php
/**
 * RepairItemStatus state vocabulary.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

use MediaFileFixer\Support\States;

defined( 'ABSPATH' ) || exit;

/**
 * Per-location repair outcome (repair_items.status).
 */
final class RepairItemStatus extends States {

	/**
	 * Not processed yet.
	 */
	const PENDING = 'pending';

	/**
	 * Change written.
	 */
	const APPLIED = 'applied';

	/**
	 * Change could not be written.
	 */
	const FAILED = 'failed';

	/**
	 * Location no longer matched the preview.
	 */
	const SKIPPED = 'skipped';

	/**
	 * Change reverted.
	 */
	const ROLLED_BACK = 'rolled_back';

	/**
	 * {@inheritDoc}
	 */
	public static function all(): array {
		return array(
			self::PENDING,
			self::APPLIED,
			self::FAILED,
			self::SKIPPED,
			self::ROLLED_BACK,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public static function transitions(): array {
		return array(
			self::PENDING     => array( self::APPLIED, self::FAILED, self::SKIPPED ),
			self::APPLIED     => array( self::ROLLED_BACK ),
			self::FAILED      => array(),
			self::SKIPPED     => array(),
			self::ROLLED_BACK => array(),
		);
	}
}
