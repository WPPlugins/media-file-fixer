<?php
/**
 * Display data for repairs.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

use MediaFileFixer\Database\Entities\Reference;
use MediaFileFixer\Database\Entities\Repair;
use MediaFileFixer\Diagnosis\IssuePresenter;
use MediaFileFixer\Usage\UsageLabels;

defined( 'ABSPATH' ) || exit;

/**
 * Turns plans, outcomes and history rows into the values the Issues screen and the REST responses
 * both show, so a panel updated by JavaScript says what a reloaded page says.
 */
class RepairPresenter {

	/**
	 * A plan for the confirmation step.
	 *
	 * @param RepairPlan|null $plan  Plan, or null when no action handles the issue.
	 * @param string          $label Action label.
	 * @return array<string, mixed>
	 */
	public static function plan( ?RepairPlan $plan, string $label = '' ): array {
		if ( null === $plan ) {
			return array(
				'available'  => false,
				'possible'   => false,
				'reason'     => __( 'Media File Fixer cannot repair this issue automatically yet.', 'media-file-fixer' ),
				'action'     => '',
				'label'      => '',
				'steps'      => array(),
				'safeguards' => array(),
				'count'      => 0,
			);
		}

		return array(
			'available'  => true,
			'possible'   => $plan->possible,
			'reason'     => $plan->reason,
			'action'     => $plan->action,
			'label'      => $label,
			'steps'      => $plan->steps,
			'safeguards' => $plan->safeguards,
			'count'      => count( $plan->items ),
		);
	}

	/**
	 * The repairs on offer and the places they can be pointed at.
	 *
	 * @param RepairActionInterface[] $actions Actions that handle the issue.
	 * @param Reference[]             $usages  Active usage locations of the file.
	 * @return array<string, mixed>
	 */
	public static function options( array $actions, array $usages = array() ): array {
		$choices = array();

		foreach ( array_values( $actions ) as $index => $action ) {
			$choices[] = array_merge(
				array(
					'action' => $action->id(),
					'label'  => $action->label(),
				),
				$action->inputs(),
				// The registry lists actions least invasive first, so the first one that handles this
				// issue is the one to recommend.
				array( 'recommended' => 0 === $index )
			);
		}

		$locations = array();

		foreach ( $usages as $usage ) {
			$post  = get_post( (int) $usage->object_id );
			$title = $post instanceof \WP_Post ? trim( wp_strip_all_tags( $post->post_title ) ) : '';
			$place = UsageLabels::occurrence_label( (array) $usage->field_path, (string) $usage->source );

			$locations[] = array(
				'id'    => (int) $usage->id,
				/* translators: %d: Content ID. */
				'label' => ( '' === $title ? sprintf( __( 'Item #%d', 'media-file-fixer' ), (int) $usage->object_id ) : $title )
					. ' · ' . UsageLabels::source_label( (string) $usage->source, (string) $usage->provider )
					. ( '' === $place ? '' : ' · ' . $place ),
				'value' => (string) $usage->raw_value,
			);
		}

		$count = count( $locations );

		return array(
			'actions'   => $choices,
			'locations' => $locations,
			// Repair All Locations: offered only when there really is more than one place to repair.
			'all'       => array(
				'available' => $count > 1,
				'count'     => $count,
				'summary'   => sprintf(
					/* translators: %s: Number of places the file is used. */
					_n( 'This file is used in %s location.', 'This file is used in %s locations.', $count, 'media-file-fixer' ),
					number_format_i18n( $count )
				),
				'label'     => sprintf(
					/* translators: %s: Number of places the file is used. */
					_n( 'Repair all %s location', 'Repair all %s locations', $count, 'media-file-fixer' ),
					number_format_i18n( $count )
				),
				'one'       => __( 'Repair one location only', 'media-file-fixer' ),
			),
		);
	}

	/**
	 * The result of a repair.
	 *
	 * @param RepairOutcome $outcome Outcome.
	 * @return array<string, mixed>
	 */
	public static function outcome( RepairOutcome $outcome ): array {
		return array(
			'status'       => $outcome->status,
			'verification' => $outcome->verification,
			'message'      => $outcome->message,
			'succeeded'    => $outcome->succeeded,
			'failed'       => $outcome->failed,
			'repaired'     => VerificationStatus::PASSED === $outcome->verification,
		);
	}

	/**
	 * One history row.
	 *
	 * @param Repair $repair Repair.
	 * @return array<string, mixed>
	 */
	public static function history_row( Repair $repair ): array {
		$statuses = array(
			RepairStatus::PENDING     => __( 'Not started', 'media-file-fixer' ),
			RepairStatus::RUNNING     => __( 'Running', 'media-file-fixer' ),
			RepairStatus::COMPLETED   => __( 'Completed', 'media-file-fixer' ),
			RepairStatus::PARTIAL     => __( 'Partly done', 'media-file-fixer' ),
			RepairStatus::FAILED      => __( 'Failed', 'media-file-fixer' ),
			RepairStatus::CANCELLED   => __( 'Cancelled', 'media-file-fixer' ),
			RepairStatus::ROLLED_BACK => __( 'Undone', 'media-file-fixer' ),
		);
		$checks   = array(
			VerificationStatus::PENDING => __( 'Not checked', 'media-file-fixer' ),
			VerificationStatus::PASSED  => __( 'Checked: problem gone', 'media-file-fixer' ),
			VerificationStatus::FAILED  => __( 'Checked: problem still there', 'media-file-fixer' ),
			VerificationStatus::SKIPPED => __( 'Not checked', 'media-file-fixer' ),
		);
		$tones    = array(
			RepairStatus::COMPLETED => 'success',
			RepairStatus::PARTIAL   => 'warning',
			RepairStatus::FAILED    => 'danger',
		);

		$user = get_userdata( (int) $repair->user_id );

		return array(
			'id'           => (int) $repair->id,
			'action'       => RepairAction::label( $repair->action ),
			'status'       => (string) ( $statuses[ $repair->status ] ?? $repair->status ),
			'tone'         => (string) ( $tones[ $repair->status ] ?? 'neutral' ),
			'verification' => (string) ( $checks[ $repair->verification_status ] ?? $repair->verification_status ),
			'changed'      => (int) $repair->items_succeeded,
			'failed'       => (int) $repair->items_failed,
			'user'         => false === $user ? '' : (string) $user->display_name,
			'date'         => IssuePresenter::date( (string) ( $repair->finished_at ?? $repair->created_at ) ),
			'error'        => (string) $repair->last_error,
		);
	}
}
