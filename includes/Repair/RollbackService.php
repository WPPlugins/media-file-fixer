<?php
/**
 * Undoing a repair from its snapshot.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Entities\Repair;
use MediaFileFixer\Database\Entities\RepairSnapshot;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Database\Repositories\RepairRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Diagnosis\IssueStatus;
use MediaFileFixer\Validation\ResourceRecheck;

defined( 'ABSPATH' ) || exit;

// The refusal messages below are plain sentences for the person undoing the repair; REST returns
// them as data and the admin screens escape them on output.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Puts back what a repair replaced, in the same careful order a repair itself runs:
 * **Preview → Confirm → Verify current state → Restore snapshot → Recheck → Log**.
 *
 * The rule that matters most is the third step: a snapshot is only safe to restore while the
 * content still holds exactly what the repair wrote. If anyone edited that content afterwards —
 * a person, another plugin, or a later repair — undoing would silently throw their work away, so
 * it is refused instead.
 *
 * Undoing never deletes history: the original repair stays, marked as undone, and the rollback
 * itself is recorded as its own entry.
 */
class RollbackService {

	/**
	 * Repairs.
	 *
	 * @var RepairRepository
	 */
	private $repairs;

	/**
	 * Issues.
	 *
	 * @var IssueRepository
	 */
	private $issues;

	/**
	 * Resources.
	 *
	 * @var ResourceRepository
	 */
	private $resources;

	/**
	 * Actions.
	 *
	 * @var RepairRegistry
	 */
	private $registry;

	/**
	 * Re-check (the Recheck step).
	 *
	 * @var ResourceRecheck
	 */
	private $recheck;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param RepairRepository   $repairs   Repairs.
	 * @param IssueRepository    $issues    Issues.
	 * @param ResourceRepository $resources Resources.
	 * @param RepairRegistry     $registry  Actions.
	 * @param ResourceRecheck    $recheck   Re-check service.
	 * @param LoggerInterface    $logger    Logger.
	 */
	public function __construct(
		RepairRepository $repairs,
		IssueRepository $issues,
		ResourceRepository $resources,
		RepairRegistry $registry,
		ResourceRecheck $recheck,
		LoggerInterface $logger
	) {
		$this->repairs   = $repairs;
		$this->issues    = $issues;
		$this->resources = $resources;
		$this->registry  = $registry;
		$this->recheck   = $recheck;
		$this->logger    = $logger;
	}

	/**
	 * Whether this kind of repair can be undone at all (before looking at the content).
	 *
	 * @param Repair $repair Repair.
	 * @return bool
	 */
	public function supports( Repair $repair ): bool {
		$action = $this->action_of( $repair );

		return null !== $action && $action->reversible();
	}

	/**
	 * Preview: what undoing this repair would do, or why it must not happen.
	 *
	 * Nothing is changed by asking.
	 *
	 * @param Repair $repair Repair.
	 * @return RepairPlan
	 */
	public function preview( Repair $repair ): RepairPlan {
		$action = $this->action_of( $repair );

		if ( null === $action || ! $action->reversible() ) {
			return RepairPlan::impossible( RepairAction::ROLLBACK, __( 'This repair cannot be undone. It did not replace anything, so there is no earlier version to put back.', 'media-file-fixer' ) );
		}

		if ( RepairStatus::ROLLED_BACK === $repair->status ) {
			return RepairPlan::impossible( RepairAction::ROLLBACK, __( 'This repair has already been undone.', 'media-file-fixer' ) );
		}

		if ( ! in_array( (string) $repair->status, array( RepairStatus::COMPLETED, RepairStatus::PARTIAL ), true ) ) {
			return RepairPlan::impossible( RepairAction::ROLLBACK, __( 'Only a repair that finished and changed something can be undone.', 'media-file-fixer' ) );
		}

		$snapshots = $this->snapshots_of( $repair );

		if ( empty( $snapshots ) ) {
			return RepairPlan::impossible( RepairAction::ROLLBACK, __( 'No earlier version was stored for this repair, so it cannot be undone.', 'media-file-fixer' ) );
		}

		$steps = array();

		foreach ( $snapshots as $snapshot ) {
			$unchanged = $this->unchanged( $snapshot );

			if ( is_wp_error( $unchanged ) ) {
				return RepairPlan::impossible( RepairAction::ROLLBACK, (string) $unchanged->get_error_message() );
			}

			$steps[] = sprintf(
				/* translators: %s: Human description of the place that will be put back. */
				__( 'Put back what was there before in %s.', 'media-file-fixer' ),
				$this->describe( $snapshot )
			);
		}

		$steps[] = __( 'Check the file again afterwards. The issue this repair fixed will come back if the problem returns.', 'media-file-fixer' );

		return RepairPlan::possible(
			RepairAction::ROLLBACK,
			$steps,
			array(
				__( 'Only what this repair changed is put back; nothing else in the content is touched.', 'media-file-fixer' ),
				__( 'If the content changed after the repair, nothing is undone at all.', 'media-file-fixer' ),
				__( 'No file is deleted from your Media Library.', 'media-file-fixer' ),
				__( 'The repair stays in your history, marked as undone, and undoing it is recorded too.', 'media-file-fixer' ),
			),
			array_map(
				function ( RepairSnapshot $snapshot ): array {
					return array(
						'object_id' => (int) $snapshot->object_id,
						'field'     => (string) $snapshot->field,
						'label'     => $this->describe( $snapshot ),
					);
				},
				$snapshots
			)
		);
	}

	/**
	 * Verify current state → Restore snapshot → Recheck → Log.
	 *
	 * @param Repair $repair  Repair to undo.
	 * @param int    $user_id Person who confirmed it.
	 * @return RepairOutcome
	 * @throws RepairRefusedException When undoing must not happen (nothing has been changed).
	 */
	public function undo( Repair $repair, int $user_id ): RepairOutcome {
		$plan   = $this->preview( $repair );
		$action = $this->action_of( $repair );

		if ( ! $plan->possible || null === $action ) {
			throw new RepairRefusedException( $plan->reason );
		}

		$resource_id = (int) ( $repair->resource_id ?? 0 );

		if ( $resource_id > 0 && $this->repairs->is_repairing( $resource_id ) ) {
			throw new RepairRefusedException( __( 'A repair of this file is running right now. Wait for it to finish first.', 'media-file-fixer' ) );
		}

		$snapshots = $this->snapshots_of( $repair );
		$rollback  = $this->repairs->create(
			RepairAction::ROLLBACK,
			RepairScope::SINGLE,
			$resource_id > 0 ? $resource_id : null,
			null === $repair->issue_id ? null : (int) $repair->issue_id,
			array(
				'repair_id' => (int) $repair->id,
				'action'    => (string) $repair->action,
			),
			$user_id
		);

		$this->repairs->transition( (int) $rollback->id, RepairStatus::RUNNING, $user_id );
		$this->repairs->update_counts( (int) $rollback->id, count( $snapshots ), 0, 0 );

		try {
			$action->revert( $repair, $this->values_of( $snapshots ) );
		} catch ( \Throwable $exception ) {
			$this->logger->error(
				'Undoing a repair failed.',
				array(
					'repair_id' => (int) $repair->id,
					'exception' => get_class( $exception ),
				)
			);

			return $this->fail( $rollback, $snapshots, __( 'The earlier version could not be put back, so nothing was changed on your site.', 'media-file-fixer' ), $user_id );
		}

		// Verify: the content must now hold exactly what was stored before the repair.
		foreach ( $snapshots as $snapshot ) {
			$current = FieldState::current( (string) $snapshot->object_type, (int) $snapshot->object_id, (string) $snapshot->field, (string) $snapshot->value_format );

			if ( null === $current || FieldState::checksum( $current ) !== (string) $snapshot->checksum_before ) {
				return $this->fail( $rollback, $snapshots, __( 'The earlier version could not be put back exactly, so this repair is still in place.', 'media-file-fixer' ), $user_id );
			}
		}

		return $this->succeed( $repair, $rollback, $snapshots, $user_id );
	}

	/**
	 * Records a successful rollback and re-checks the file.
	 *
	 * @param Repair           $repair    Repair that was undone.
	 * @param Repair           $rollback  History row of the rollback.
	 * @param RepairSnapshot[] $snapshots Snapshots restored.
	 * @param int              $user_id   Person who confirmed it.
	 * @return RepairOutcome
	 */
	private function succeed( Repair $repair, Repair $rollback, array $snapshots, int $user_id ): RepairOutcome {
		$this->mark_items( $repair );

		try {
			$this->repairs->transition( (int) $repair->id, RepairStatus::ROLLED_BACK, $user_id );
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'A repair could not be marked as undone.', array( 'repair_id' => (int) $repair->id ) );
		}

		$reopened = $this->recheck_after( $repair );
		$count    = count( $snapshots );
		$result   = array(
			'repair_id' => (int) $repair->id,
			'restored'  => $count,
			'reopened'  => $reopened,
		);

		$this->repairs->transition( (int) $rollback->id, RepairStatus::COMPLETED, $user_id, $result, null );
		$this->repairs->set_verification( (int) $rollback->id, VerificationStatus::PASSED );
		$this->repairs->update_counts( (int) $rollback->id, $count, $count, 0 );

		$message = __( 'The earlier version is back in place.', 'media-file-fixer' );

		if ( $reopened ) {
			$message = trim( $message . ' ' . __( 'The issue this repair fixed is open again.', 'media-file-fixer' ) );
		}

		$this->logger->info(
			'Repair undone.',
			array(
				'repair_id'   => (int) $repair->id,
				'rollback_id' => (int) $rollback->id,
			)
		);

		return new RepairOutcome( RepairStatus::COMPLETED, VerificationStatus::PASSED, $message, $count, 0, $result );
	}

	/**
	 * Records a rollback that could not be completed.
	 *
	 * @param Repair           $rollback  History row of the rollback.
	 * @param RepairSnapshot[] $snapshots Snapshots it tried to restore.
	 * @param string           $message   Message for the person.
	 * @param int              $user_id   Person who confirmed it.
	 * @return RepairOutcome
	 */
	private function fail( Repair $rollback, array $snapshots, string $message, int $user_id ): RepairOutcome {
		$count = count( $snapshots );

		$this->repairs->transition( (int) $rollback->id, RepairStatus::FAILED, $user_id, array( 'restored' => 0 ), $message );
		$this->repairs->set_verification( (int) $rollback->id, VerificationStatus::FAILED );
		$this->repairs->update_counts( (int) $rollback->id, $count, 0, $count );

		return new RepairOutcome( RepairStatus::FAILED, VerificationStatus::FAILED, $message, 0, $count, array( 'restored' => 0 ) );
	}

	/**
	 * Re-checks the file (and anything the repair pointed at) and reports whether the issue is open again.
	 *
	 * @param Repair $repair Repair that was undone.
	 * @return bool
	 */
	private function recheck_after( Repair $repair ): bool {
		$ids = array_map( 'intval', (array) ( $repair->result['revalidate'] ?? array() ) );
		$ids = array_values( array_unique( array_merge( array( (int) ( $repair->resource_id ?? 0 ) ), $ids ) ) );

		foreach ( array_filter( $ids ) as $resource_id ) {
			try {
				$resource = $this->resources->find( $resource_id );

				if ( null !== $resource ) {
					$this->recheck->check( $resource );
				}
			} catch ( \Throwable $exception ) {
				$this->logger->warning(
					'A file could not be re-checked after undoing a repair.',
					array(
						'repair_id'   => (int) $repair->id,
						'resource_id' => $resource_id,
					)
				);
			}
		}

		if ( null === $repair->issue_id ) {
			return false;
		}

		try {
			$issue = $this->issues->find( (int) $repair->issue_id );
		} catch ( DatabaseException $exception ) {
			return false;
		}

		return null !== $issue && IssueStatus::RESOLVED !== $issue->status;
	}

	/**
	 * Marks the locations of the undone repair as rolled back.
	 *
	 * @param Repair $repair Repair.
	 * @return void
	 */
	private function mark_items( Repair $repair ): void {
		foreach ( $this->repairs->items( (int) $repair->id ) as $item ) {
			if ( RepairItemStatus::APPLIED !== (string) $item->status ) {
				continue;
			}

			try {
				$this->repairs->transition_item( (int) $item->id, RepairItemStatus::ROLLED_BACK );
			} catch ( \Throwable $exception ) {
				$this->logger->warning( 'A repaired location could not be marked as undone.', array( 'item_id' => (int) $item->id ) );
			}
		}
	}

	/**
	 * Whether the content still holds exactly what the repair wrote.
	 *
	 * @param RepairSnapshot $snapshot Snapshot.
	 * @return true|\WP_Error
	 */
	private function unchanged( RepairSnapshot $snapshot ) {
		if ( '' === (string) $snapshot->checksum_after ) {
			return new \WP_Error(
				'media_file_fixer_rollback_unknown_state',
				__( 'This repair was made before Media File Fixer recorded what it wrote, so undoing it cannot be done safely.', 'media-file-fixer' )
			);
		}

		$current = FieldState::current( (string) $snapshot->object_type, (int) $snapshot->object_id, (string) $snapshot->field, (string) $snapshot->value_format );

		if ( null === $current ) {
			return new \WP_Error(
				'media_file_fixer_rollback_gone',
				__( 'The content this repair changed no longer exists, so there is nothing to put back.', 'media-file-fixer' )
			);
		}

		if ( FieldState::checksum( $current ) !== (string) $snapshot->checksum_after ) {
			return new \WP_Error(
				'media_file_fixer_rollback_changed',
				sprintf(
					/* translators: %s: Human description of the changed place. */
					__( '%s changed after this repair. Undoing it now would throw those newer edits away, so it is not offered.', 'media-file-fixer' ),
					$this->describe( $snapshot )
				)
			);
		}

		return true;
	}

	/**
	 * Plain description of the place a snapshot belongs to.
	 *
	 * @param RepairSnapshot $snapshot Snapshot.
	 * @return string
	 */
	private function describe( RepairSnapshot $snapshot ): string {
		$post  = get_post( (int) $snapshot->object_id );
		$title = $post instanceof \WP_Post ? trim( wp_strip_all_tags( $post->post_title ) ) : '';
		$field = (string) $snapshot->field;

		if ( '' === $title ) {
			/* translators: %d: Content ID. */
			$title = sprintf( __( 'Item #%d', 'media-file-fixer' ), (int) $snapshot->object_id );
		}

		if ( 'post_content' === $field ) {
			/* translators: %s: Content title. */
			return sprintf( __( 'the content of “%s”', 'media-file-fixer' ), $title );
		}

		if ( '_thumbnail_id' === $field ) {
			/* translators: %s: Content title. */
			return sprintf( __( 'the featured image of “%s”', 'media-file-fixer' ), $title );
		}

		/* translators: 1: Field name, 2: Content title. */
		return sprintf( __( '%1$s of “%2$s”', 'media-file-fixer' ), $field, $title );
	}

	/**
	 * Snapshot values in the shape actions expect (field => value).
	 *
	 * @param RepairSnapshot[] $snapshots Snapshots.
	 * @return array<string, mixed>
	 */
	private function values_of( array $snapshots ): array {
		$values = array();

		foreach ( $snapshots as $snapshot ) {
			$value   = (string) $snapshot->value_before;
			$decoded = 'json' === (string) $snapshot->value_format ? json_decode( $value, true ) : $value;

			// Keyed by the exact place, because a repair that changed several pages holds several
			// `post_content` snapshots and the field name alone would collide between them.
			$values[ FieldState::key( (string) $snapshot->object_type, (int) $snapshot->object_id, (string) $snapshot->field ) ] = $decoded;
		}

		return $values;
	}

	/**
	 * Snapshots of a repair.
	 *
	 * @param Repair $repair Repair.
	 * @return RepairSnapshot[]
	 */
	private function snapshots_of( Repair $repair ): array {
		try {
			return $this->repairs->snapshots( (int) $repair->id );
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Repair snapshots could not be read.', array( 'repair_id' => (int) $repair->id ) );

			return array();
		}
	}

	/**
	 * The action that performed a repair.
	 *
	 * @param Repair $repair Repair.
	 * @return RepairActionInterface|null
	 */
	private function action_of( Repair $repair ): ?RepairActionInterface {
		$actions = $this->registry->all();

		return $actions[ (string) $repair->action ] ?? null;
	}
}
