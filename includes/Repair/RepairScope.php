<?php
/**
 * RepairScope state vocabulary.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

use MediaFileFixer\Support\States;

defined( 'ABSPATH' ) || exit;

/**
 * Repair scope (repairs.scope).
 */
final class RepairScope extends States {

	/**
	 * One usage location.
	 */
	const SINGLE = 'single';

	/**
	 * Many locations at once (Pro).
	 */
	const BULK = 'bulk';

	/**
	 * {@inheritDoc}
	 */
	public static function all(): array {
		return array(
			self::SINGLE,
			self::BULK,
		);
	}
}
