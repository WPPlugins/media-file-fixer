<?php
/**
 * Safe repair pipeline.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Entities\Issue;
use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Database\Entities\Repair;
use MediaFileFixer\Database\Entities\RepairSnapshot;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Database\Repositories\ReferenceRepository;
use MediaFileFixer\Database\Repositories\RepairRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Diagnosis\IssueStatus;
use MediaFileFixer\Usage\LocationKey;
use MediaFileFixer\Usage\ReferenceType;
use MediaFileFixer\Validation\ResourceRecheck;

defined( 'ABSPATH' ) || exit;

// The refusal messages below are plain sentences for the person who asked for the repair; the REST
// layer returns them as data and the admin screens escape them on output.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Runs repairs in the order the Safe Repair Principle requires:
 * **Analyze → Preview → Snapshot → Repair → Verify → Log**.
 *
 * - *Analyze* asks the action what it would do; nothing is touched.
 * - *Preview* is that plan shown to the person, who confirms before anything runs.
 * - *Snapshot* stores the original value of every field the repair may change (a repair that cannot
 *   be snapshotted is refused).
 * - *Repair* performs the change through the action.
 * - *Verify* re-validates the media afterwards; the issue is resolved **only** when the problem is
 *   really gone. A failed repair leaves the issue open and restores what the action changed.
 * - *Log* writes the history row, its items and the outcome.
 */
class RepairService {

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
	 * Re-check (the Verify step).
	 *
	 * @var ResourceRecheck
	 */
	private $recheck;

	/**
	 * References (counting the locations that still point at a file).
	 *
	 * @var ReferenceRepository
	 */
	private $references;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param RepairRepository    $repairs   Repairs.
	 * @param IssueRepository     $issues    Issues.
	 * @param ResourceRepository  $resources Resources.
	 * @param RepairRegistry      $registry  Actions.
	 * @param ResourceRecheck     $recheck    Re-check service.
	 * @param ReferenceRepository $references References.
	 * @param LoggerInterface     $logger    Logger.
	 */
	public function __construct(
		RepairRepository $repairs,
		IssueRepository $issues,
		ResourceRepository $resources,
		RepairRegistry $registry,
		ResourceRecheck $recheck,
		ReferenceRepository $references,
		LoggerInterface $logger
	) {
		$this->repairs    = $repairs;
		$this->issues     = $issues;
		$this->resources  = $resources;
		$this->registry   = $registry;
		$this->recheck    = $recheck;
		$this->references = $references;
		$this->logger     = $logger;
	}

	/**
	 * Analyze + Preview: what a repair of this issue would do.
	 *
	 * @param Issue              $issue   Issue.
	 * @param RepairRequest|null $request What was chosen on screen.
	 * @return RepairPlan|null Null when no action handles this issue at all.
	 */
	public function preview( Issue $issue, ?RepairRequest $request = null ): ?RepairPlan {
		$media   = $this->media_of( $issue );
		$request = $request instanceof RepairRequest ? $request : new RepairRequest();

		if ( null === $media || IssueStatus::RESOLVED === $issue->status ) {
			return null;
		}

		$action = $this->action_for( $issue, $media, $request );

		return null === $action ? null : $action->analyze( $issue, $media, $request );
	}

	/**
	 * The repairs that could apply to an issue, in the order they are offered.
	 *
	 * @param Issue $issue Issue.
	 * @return RepairActionInterface[]
	 */
	public function actions_for( Issue $issue ): array {
		$media = $this->media_of( $issue );

		if ( null === $media || IssueStatus::RESOLVED === $issue->status ) {
			return array();
		}

		return array_values(
			array_filter(
				$this->registry->all(),
				static function ( RepairActionInterface $action ) use ( $issue, $media ): bool {
					return $action->supports( $issue, $media );
				}
			)
		);
	}

	/**
	 * The action a request asks for, or the first one that handles the issue.
	 *
	 * @param Issue         $issue   Issue.
	 * @param MediaResource $media   Resource.
	 * @param RepairRequest $request Request.
	 * @return RepairActionInterface|null
	 */
	private function action_for( Issue $issue, MediaResource $media, RepairRequest $request ): ?RepairActionInterface {
		if ( '' !== $request->action ) {
			$actions = $this->registry->all();
			$action  = $actions[ $request->action ] ?? null;

			return null !== $action && $action->supports( $issue, $media ) ? $action : null;
		}

		return $this->registry->for_issue( $issue, $media );
	}

	/**
	 * Snapshot → Repair → Verify → Log.
	 *
	 * @param Issue              $issue   Issue.
	 * @param int                $user_id Person who confirmed the repair.
	 * @param RepairRequest|null $request What was chosen on screen.
	 * @return RepairOutcome
	 * @throws RepairRefusedException When the repair must not start (nothing has been changed).
	 */
	public function run( Issue $issue, int $user_id, ?RepairRequest $request = null ): RepairOutcome {
		$media   = $this->media_of( $issue );
		$request = $request instanceof RepairRequest ? $request : new RepairRequest();

		if ( null === $media ) {
			throw new RepairRefusedException( __( 'The file this issue belongs to could not be found.', 'media-file-fixer' ) );
		}

		if ( IssueStatus::RESOLVED === $issue->status ) {
			throw new RepairRefusedException( __( 'This issue is already resolved.', 'media-file-fixer' ) );
		}

		$action = $this->action_for( $issue, $media, $request );

		if ( null === $action ) {
			throw new RepairRefusedException( __( 'Media File Fixer cannot repair this issue automatically yet.', 'media-file-fixer' ) );
		}

		if ( $this->repairs->is_repairing( (int) $media->id ) ) {
			throw new RepairRefusedException( __( 'A repair of this file is already running.', 'media-file-fixer' ) );
		}

		$plan = $action->analyze( $issue, $media, $request );

		if ( ! $plan->possible ) {
			throw new RepairRefusedException( $plan->reason );
		}

		$repair = $this->repairs->create(
			$action->id(),
			RepairScope::SINGLE,
			(int) $media->id,
			(int) $issue->id,
			array(
				'attachment_id' => (int) $media->attachment_id,
				'issue_type'    => $issue->issue_type,
				'items'         => $plan->items,
				'request'       => $request->to_array(),
			),
			$user_id
		);

		$snapshots = $this->store_snapshots( $repair, $action, $issue, $media, $request );

		$this->repairs->transition( (int) $repair->id, RepairStatus::RUNNING, $user_id );
		$this->repairs->update_counts( (int) $repair->id, count( $plan->items ), 0, 0 );

		$repair = $this->repairs->find( (int) $repair->id );

		try {
			$outcome = $action->apply( $repair, $plan, $issue, $media, $request );
		} catch ( \Throwable $exception ) {
			$this->logger->error(
				'Repair failed.',
				array(
					'repair_id' => (int) $repair->id,
					'exception' => get_class( $exception ),
				)
			);

			$outcome = new RepairOutcome(
				RepairStatus::FAILED,
				VerificationStatus::FAILED,
				__( 'The repair stopped because of an unexpected problem. Nothing was marked as fixed.', 'media-file-fixer' )
			);
		}

		return $this->finish( $repair, $action, $issue, $media, $outcome, $snapshots, $user_id );
	}

	/**
	 * Verify + Log: records the outcome and resolves the issue only when the problem is gone.
	 *
	 * @param Repair                $repair    Repair row.
	 * @param RepairActionInterface $action    Action.
	 * @param Issue                 $issue     Issue.
	 * @param MediaResource         $media     Resource.
	 * @param RepairOutcome         $outcome   Outcome from the action.
	 * @param RepairSnapshot[]      $snapshots Stored original values.
	 * @param int                   $user_id   Person who confirmed the repair.
	 * @return RepairOutcome
	 */
	private function finish( Repair $repair, RepairActionInterface $action, Issue $issue, MediaResource $media, RepairOutcome $outcome, array $snapshots, int $user_id ): RepairOutcome {
		$repair_id = (int) $repair->id;

		// The action itself can report that what it wrote cannot be trusted; that is a failed repair,
		// whatever it managed to write, and the issue must stay open.
		$repair->result = $outcome->result;

		if ( VerificationStatus::FAILED === $outcome->verification && RepairStatus::FAILED !== $outcome->status ) {
			$this->repairs->transition( $repair_id, RepairStatus::FAILED, $user_id, $outcome->result, $outcome->message );
			$this->repairs->set_verification( $repair_id, VerificationStatus::FAILED );
			$this->repairs->update_counts( $repair_id, $outcome->succeeded + $outcome->failed, $outcome->succeeded, $outcome->failed );
			$action->revert( $repair, $this->values_of( $snapshots ) );

			return new RepairOutcome( RepairStatus::FAILED, VerificationStatus::FAILED, $outcome->message, $outcome->succeeded, $outcome->failed, $outcome->result );
		}

		if ( RepairStatus::FAILED === $outcome->status ) {
			$this->repairs->transition( $repair_id, RepairStatus::FAILED, $user_id, $outcome->result, $outcome->message );
			$this->repairs->set_verification( $repair_id, VerificationStatus::FAILED );
			$this->repairs->update_counts( $repair_id, $outcome->succeeded + $outcome->failed, $outcome->succeeded, $outcome->failed );
			$action->revert( $repair, $this->values_of( $snapshots ) );

			return $outcome;
		}

		// Verify, step 1: the action proves that what it promised is really in place. It reads what the
		// repair wrote from the outcome, which is not stored yet.
		$repair->result = $outcome->result;

		if ( ! $action->verify( $repair, $issue, $media ) ) {
			$message = trim( $outcome->message . ' ' . __( 'The result could not be confirmed, so the repair was undone and the issue is still open.', 'media-file-fixer' ) );

			$this->repairs->transition( $repair_id, RepairStatus::FAILED, $user_id, $outcome->result, $message );
			$this->repairs->set_verification( $repair_id, VerificationStatus::FAILED );
			$this->repairs->update_counts( $repair_id, $outcome->succeeded + $outcome->failed, $outcome->succeeded, $outcome->failed );
			$action->revert( $repair, $this->values_of( $snapshots ) );

			return new RepairOutcome( RepairStatus::FAILED, VerificationStatus::FAILED, $message, $outcome->succeeded, $outcome->failed, $outcome->result );
		}

		// Verify, step 2: look at the media again with the normal validation rules, then let the issue
		// resolve itself only if the problem is really gone.
		$resolved = $this->revalidate( $repair_id, $issue, $media, $outcome );
		$message  = $resolved ? $outcome->message : trim( $outcome->message . ' ' . $this->still_open_reason( $media, $outcome ) );

		$verification = VerificationStatus::PASSED;
		$status       = $outcome->status;
		$result       = $outcome->result + array(
			'verified'  => true,
			'resolved'  => $resolved,
			'succeeded' => $outcome->succeeded,
			'failed'    => $outcome->failed,
		);

		$this->repairs->transition( $repair_id, $status, $user_id, $result, null );
		$this->repairs->set_verification( $repair_id, $verification );
		$this->repairs->update_counts( $repair_id, $outcome->succeeded + $outcome->failed, $outcome->succeeded, $outcome->failed );
		$this->record_written_state( $snapshots );

		$this->logger->info(
			'Repair finished.',
			array(
				'repair_id'    => $repair_id,
				'status'       => $status,
				'verification' => $verification,
			)
		);

		return new RepairOutcome( $status, $verification, $message, $outcome->succeeded, $outcome->failed, $result );
	}

	/**
	 * Re-validates the media a repair touched and reports whether the issue ended up resolved.
	 *
	 * Resources the action lists in `revalidate` are checked as well, so a replacement file gets its
	 * own health. An old file that nothing references any more has its issues resolved as history.
	 *
	 * @param int           $repair_id Repair ID.
	 * @param Issue         $issue     Issue.
	 * @param MediaResource $media     Resource the issue belongs to.
	 * @param RepairOutcome $outcome   Outcome from the action.
	 * @return bool Whether the issue is resolved afterwards.
	 */
	private function revalidate( int $repair_id, Issue $issue, MediaResource $media, RepairOutcome $outcome ): bool {
		$ids = array_map( 'intval', (array) ( $outcome->result['revalidate'] ?? array() ) );
		$ids = array_values( array_unique( array_merge( array( (int) $media->id ), $ids ) ) );

		$checked = array();

		foreach ( $ids as $resource_id ) {
			try {
				$resource = $this->resources->find( $resource_id );

				if ( null !== $resource ) {
					$this->recheck->check( $resource );
					$checked[] = $resource;
				}
			} catch ( \Throwable $exception ) {
				$this->logger->warning(
					'Repair verification could not re-check a file.',
					array(
						'repair_id'   => $repair_id,
						'resource_id' => $resource_id,
						'exception'   => get_class( $exception ),
					)
				);
			}
		}

		// Repairing one image can free several media files at once: an `<img>` names the original in
		// `src` and a generated size in each `srcset` candidate, and the usage index counts each of
		// those as a file of its own. Every file the repair freed is considered, not only the one whose
		// issue was repaired — otherwise the sizes keep an open issue nothing points at any more.
		foreach ( $checked as $resource ) {
			try {
				// A file nothing points at any more keeps its history, not an open issue — unless the
				// Media Library itself still holds it (see `held_by_media_library()`).
				if ( ! $this->held_by_media_library( $resource ) ) {
					$this->issues->resolve_unreferenced_resource( (int) $resource->id );
				}
			} catch ( DatabaseException $exception ) {
				$this->logger->warning( 'Unreferenced issues could not be resolved after a repair.', array( 'repair_id' => $repair_id ) );
			}
		}

		$after = $this->issues->find( (int) $issue->id );

		return null !== $after && IssueStatus::RESOLVED === $after->status;
	}

	/**
	 * Whether the Media Library itself still holds this file.
	 *
	 * Repairing the last place that *used* a file is not the same as the file being gone: an
	 * attachment's own file is still in the Media Library, broken, whether or not anything embeds it.
	 * Such a resource is therefore never resolved as "no longer referenced" by a repair, even when the
	 * scan that found it did not cover the Media Library and so recorded no `record` reference for it.
	 *
	 * A generated size (`size_name`) is not the attachment's own file: it exists only because content
	 * asked for it, so repairing every usage of it does resolve the issue.
	 *
	 * @param MediaResource $media Resource.
	 * @return bool
	 */
	private function held_by_media_library( MediaResource $media ): bool {
		$attachment_id = (int) $media->attachment_id;

		return $attachment_id > 0
			&& null === $media->size_name
			&& 'attachment' === get_post_type( $attachment_id );
	}

	/**
	 * Why an issue is still open after a repair that itself succeeded.
	 *
	 * A repair changes one location at a time, so the honest answer is usually arithmetic: how many
	 * places were repaired, and how many still point at the broken file.
	 *
	 * @param MediaResource $media   Resource the issue belongs to.
	 * @param RepairOutcome $outcome Outcome from the action.
	 * @return string
	 */
	private function still_open_reason( MediaResource $media, RepairOutcome $outcome ): string {
		if ( ! isset( $outcome->result['reference_id'] ) ) {
			// Not a repair of a usage location (regenerating sizes, for example).
			return __( 'The issue stays open: this file still has the problem somewhere else.', 'media-file-fixer' );
		}

		$remaining = $this->remaining_usages( $media );

		if ( $remaining < 1 ) {
			if ( $this->held_by_media_library( $media ) ) {
				return __( 'Nothing uses this file any more, but the Media Library still holds it, so the issue stays open until the file itself is sorted out.', 'media-file-fixer' );
			}

			// Nothing uses it, and the Media Library does not hold it either, yet the issue is still
			// open — so something names it that a repair does not change. A page builder's regenerated
			// copy of a page is the usual one. Blaming the Media Library here would be a guess, and the
			// wrong one, so the message says what is actually true and what will settle it.
			return __( 'Nothing uses this file any more. It is still named in content this repair does not change — a copy of a page rebuilt by a page builder, for instance — so the issue stays open until the next scan settles it.', 'media-file-fixer' );
		}

		$repaired = max( 1, (int) $outcome->succeeded );
		$done     = sprintf(
			/* translators: %d: Number of usage locations this repair changed. */
			_n( '%d location repaired.', '%d locations repaired.', $repaired, 'media-file-fixer' ),
			$repaired
		);
		$left = sprintf(
			/* translators: %d: Number of usage locations that still point at the broken file. */
			_n( '%d location still needs attention.', '%d locations still need attention.', $remaining, 'media-file-fixer' ),
			$remaining
		);

		return $done . ' ' . $left;
	}

	/**
	 * Active usage locations of a file right now.
	 *
	 * Read back from the resource row, which the action recounted after deactivating the location it
	 * repaired, so the number is the one every other screen shows.
	 *
	 * @param MediaResource $media Resource.
	 * @return int
	 */
	private function remaining_usages( MediaResource $media ): int {
		try {
			// Counted as locations, the same way the repair counts what it changed: an image whose
			// `srcset` names the file several times is one place that still needs attention, not five.
			return LocationKey::count( $this->references->for_resource( (int) $media->id, 500, 0, true, ReferenceType::USAGE ) );
		} catch ( DatabaseException $exception ) {
			return 0;
		}
	}

	/**
	 * Stores the original values the action needs before anything is changed.
	 *
	 * @param Repair                $repair Repair row.
	 * @param RepairActionInterface $action Action.
	 * @param Issue                 $issue  Issue.
	 * @param MediaResource         $media   Resource.
	 * @param RepairRequest         $request Request.
	 * @return RepairSnapshot[] Stored snapshots.
	 * @throws RepairRefusedException When a value cannot be stored (the repair must not run).
	 */
	private function store_snapshots( Repair $repair, RepairActionInterface $action, Issue $issue, MediaResource $media, RepairRequest $request ): array {
		$stored = array();

		foreach ( $action->snapshot( $issue, $media, $request ) as $snapshot ) {
			try {
				$stored[] = $this->repairs->add_snapshot(
					(int) $repair->id,
					(string) $snapshot['object_type'],
					(int) $snapshot['object_id'],
					(string) $snapshot['field'],
					(string) $snapshot['value'],
					(string) $snapshot['format']
				);
			} catch ( DatabaseException $exception ) {
				$this->repairs->transition( (int) $repair->id, RepairStatus::CANCELLED, null, null, 'snapshot_failed' );

				throw new RepairRefusedException( __( 'The current state of this file could not be saved, so the repair was not started.', 'media-file-fixer' ) );
			}
		}

		return $stored;
	}

	/**
	 * Records what the repair left in place, so a later rollback can tell whether anything changed
	 * since (CLAUDE.md ADR-045). Without it, undoing could overwrite someone else's newer edit.
	 *
	 * @param RepairSnapshot[] $snapshots Stored snapshots.
	 * @return void
	 */
	private function record_written_state( array $snapshots ): void {
		foreach ( $snapshots as $snapshot ) {
			$current = FieldState::current(
				(string) $snapshot->object_type,
				(int) $snapshot->object_id,
				(string) $snapshot->field,
				(string) $snapshot->value_format
			);

			if ( null === $current ) {
				continue;
			}

			try {
				$this->repairs->set_snapshot_after( (int) $snapshot->id, $current );
			} catch ( DatabaseException $exception ) {
				$this->logger->warning( 'The state a repair wrote could not be recorded.', array( 'snapshot_id' => (int) $snapshot->id ) );
			}
		}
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
	 * Resource an issue belongs to.
	 *
	 * @param Issue $issue Issue.
	 * @return MediaResource|null
	 */
	private function media_of( Issue $issue ): ?MediaResource {
		return $this->resources->find( (int) $issue->resource_id );
	}
}
