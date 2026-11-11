<?php
/**
 * RepairStatus state vocabulary.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

use MediaFileFixer\Support\States;

defined( 'ABSPATH' ) || exit;

/**
 * Repair run states (repairs.status). See CLAUDE.md ADR-027.
 */
final class RepairStatus extends States {

	/**
	 * Created/previewed, not started.
	 */
	const PENDING = 'pending';

	/**
	 * Changes are being applied.
	 */
	const RUNNING = 'running';

	/**
	 * All items applied.
	 */
	const COMPLETED = 'completed';

	/**
	 * Some items applied, some failed.
	 */
	const PARTIAL = 'partial';

	/**
	 * No item could be applied or the run aborted.
	 */
	const FAILED = 'failed';

	/**
	 * Abandoned before starting.
	 */
	const CANCELLED = 'cancelled';

	/**
	 * Applied changes were reverted from snapshots.
	 */
	const ROLLED_BACK = 'rolled_back';

	/**
	 * {@inheritDoc}
	 */
	public static function all(): array {
		return array(
			self::PENDING,
			self::RUNNING,
			self::COMPLETED,
			self::PARTIAL,
			self::FAILED,
			self::CANCELLED,
			self::ROLLED_BACK,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public static function transitions(): array {
		return array(
			self::PENDING     => array( self::RUNNING, self::CANCELLED ),
			self::RUNNING     => array( self::COMPLETED, self::PARTIAL, self::FAILED ),
			self::COMPLETED   => array( self::ROLLED_BACK ),
			self::PARTIAL     => array( self::ROLLED_BACK ),
			self::FAILED      => array( self::ROLLED_BACK ),
			self::CANCELLED   => array(),
			self::ROLLED_BACK => array(),
		);
	}
}
