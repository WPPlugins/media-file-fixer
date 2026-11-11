<?php
/**
 * Repair action registry.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

use MediaFileFixer\Database\Entities\Issue;
use MediaFileFixer\Database\Entities\MediaResource;

defined( 'ABSPATH' ) || exit;

/**
 * The repair actions this site can run, in the order they are offered.
 *
 * Pro and integrations add their own through `media_file_fixer_repair_actions`; the Free plugin
 * registers only the actions it has really implemented (ADR-012).
 */
class RepairRegistry {

	/**
	 * Actions by key.
	 *
	 * @var array<string, RepairActionInterface>
	 */
	private $actions = array();

	/**
	 * Whether the filter has run.
	 *
	 * @var bool
	 */
	private $filtered = false;

	/**
	 * Constructor.
	 *
	 * @param RepairActionInterface[] $actions Built-in actions.
	 */
	public function __construct( array $actions = array() ) {
		foreach ( $actions as $action ) {
			$this->add( $action );
		}
	}

	/**
	 * Registers an action.
	 *
	 * @param RepairActionInterface $action Action.
	 * @return void
	 */
	public function add( RepairActionInterface $action ): void {
		$this->actions[ $action->id() ] = $action;
	}

	/**
	 * All registered actions.
	 *
	 * @return array<string, RepairActionInterface>
	 */
	public function all(): array {
		if ( ! $this->filtered ) {
			$this->filtered = true;

			/**
			 * Filters the repair actions available on this site.
			 *
			 * @since 0.6.0
			 *
			 * @param array<string, RepairActionInterface> $actions Actions by key.
			 */
			$filtered = apply_filters( 'media_file_fixer_repair_actions', $this->actions );

			if ( is_array( $filtered ) ) {
				$this->actions = array();

				foreach ( $filtered as $action ) {
					if ( $action instanceof RepairActionInterface ) {
						$this->add( $action );
					}
				}
			}
		}//end if

		return $this->actions;
	}

	/**
	 * The action that handles an issue, or null when none does.
	 *
	 * @param Issue         $issue Issue.
	 * @param MediaResource $media Resource.
	 * @return RepairActionInterface|null
	 */
	public function for_issue( Issue $issue, MediaResource $media ): ?RepairActionInterface {
		foreach ( $this->all() as $action ) {
			if ( $action->supports( $issue, $media ) ) {
				return $action;
			}
		}

		return null;
	}
}
