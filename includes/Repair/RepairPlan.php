<?php
/**
 * What a repair would do.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

defined( 'ABSPATH' ) || exit;

/**
 * The result of the Analyze step: either a plan the user can confirm, or the reason there is nothing
 * safe to do. A plan changes nothing by itself — it is the text shown before anything is touched.
 */
final class RepairPlan {

	/**
	 * Action key.
	 *
	 * @var string
	 */
	public $action;

	/**
	 * Whether the repair can run.
	 *
	 * @var bool
	 */
	public $possible;

	/**
	 * Why it cannot run ('' when it can).
	 *
	 * @var string
	 */
	public $reason;

	/**
	 * One line per thing that will happen.
	 *
	 * @var string[]
	 */
	public $steps;

	/**
	 * What the repair will not touch.
	 *
	 * @var string[]
	 */
	public $safeguards;

	/**
	 * Machine-readable items, e.g. the image sizes to generate.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $items;

	/**
	 * Constructor.
	 *
	 * @param string                           $action     Action key.
	 * @param bool                             $possible   Whether the repair can run.
	 * @param string                           $reason     Why not.
	 * @param string[]                         $steps      Steps in plain words.
	 * @param string[]                         $safeguards What stays untouched.
	 * @param array<int, array<string, mixed>> $items     Machine-readable items.
	 */
	private function __construct( string $action, bool $possible, string $reason, array $steps, array $safeguards, array $items ) {
		$this->action     = $action;
		$this->possible   = $possible;
		$this->reason     = $reason;
		$this->steps      = $steps;
		$this->safeguards = $safeguards;
		$this->items      = $items;
	}

	/**
	 * A repair that can run.
	 *
	 * @param string                           $action     Action key.
	 * @param string[]                         $steps      Steps in plain words.
	 * @param string[]                         $safeguards What stays untouched.
	 * @param array<int, array<string, mixed>> $items      Machine-readable items.
	 * @return self
	 */
	public static function possible( string $action, array $steps, array $safeguards, array $items ): self {
		return new self( $action, true, '', $steps, $safeguards, $items );
	}

	/**
	 * No safe repair for this issue.
	 *
	 * @param string $action Action key.
	 * @param string $reason Why not, in plain words.
	 * @return self
	 */
	public static function impossible( string $action, string $reason ): self {
		return new self( $action, false, $reason, array(), array(), array() );
	}
}
