<?php
/**
 * Repair action contract.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

use MediaFileFixer\Database\Entities\Issue;
use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Database\Entities\Repair;

defined( 'ABSPATH' ) || exit;

/**
 * One repair operation, split into the steps of the Safe Repair Principle: `analyze()` says exactly
 * what would happen (and is safe to call at any time), `apply()` performs it after the caller has
 * snapshotted the original state, and `verify()` proves the result before the issue may be resolved.
 *
 * Implementations never resolve issues, never write history rows and never decide on their own that
 * a repair is allowed: `RepairService` owns that order.
 */
interface RepairActionInterface {

	/**
	 * Action key stored in `repairs.action`.
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Human label for the button and the history.
	 *
	 * @return string
	 */
	public function label(): string;

	/**
	 * Whether this action could address an issue at all (cheap check, no filesystem work).
	 *
	 * @param Issue         $issue Issue.
	 * @param MediaResource $media Resource.
	 * @return bool
	 */
	public function supports( Issue $issue, MediaResource $media ): bool;

	/**
	 * Whether a completed repair of this kind can be undone from its snapshot.
	 *
	 * True only when undoing restores exactly what was there before and takes nothing else away.
	 * An action that created something rather than replacing it (generated image sizes, for
	 * example) says false: putting the site back would mean deleting files it now uses.
	 *
	 * @return bool
	 */
	public function reversible(): bool;

	/**
	 * What the action needs from the person before it can run (a file, a URL, a location).
	 *
	 * @return array<string, mixed> Description for the screen: `needs` (library|url|none), `location`
	 *                              (whether a usage location has to be chosen) and the labels shown with them.
	 */
	public function inputs(): array;

	/**
	 * Analyze: what exactly would happen, or why nothing safe can be done.
	 *
	 * @param Issue         $issue   Issue.
	 * @param MediaResource $media   Resource.
	 * @param RepairRequest $request What was chosen on screen.
	 * @return RepairPlan
	 */
	public function analyze( Issue $issue, MediaResource $media, RepairRequest $request ): RepairPlan;

	/**
	 * Fields whose current value must be snapshotted before the repair runs.
	 *
	 * @param Issue         $issue   Issue.
	 * @param MediaResource $media   Resource.
	 * @param RepairRequest $request What was chosen on screen.
	 * @return array<int, array{object_type: string, object_id: int, field: string, value: string, format: string}>
	 */
	public function snapshot( Issue $issue, MediaResource $media, RepairRequest $request ): array;

	/**
	 * Repair: performs the planned changes.
	 *
	 * @param Repair        $repair  Repair history row (already running).
	 * @param RepairPlan    $plan    Plan produced by `analyze()`.
	 * @param Issue         $issue   Issue.
	 * @param MediaResource $media   Resource.
	 * @param RepairRequest $request What was chosen on screen.
	 * @return RepairOutcome
	 */
	public function apply( Repair $repair, RepairPlan $plan, Issue $issue, MediaResource $media, RepairRequest $request ): RepairOutcome;

	/**
	 * Verify: proves that what the action promised is really in place.
	 *
	 * This is the action's own promise (the file exists, the content now points at the new file) —
	 * not whether the issue is gone, which `RepairService` decides by re-validating the media.
	 *
	 * @param Repair        $repair Repair history row.
	 * @param Issue         $issue  Issue.
	 * @param MediaResource $media  Resource.
	 * @return bool
	 */
	public function verify( Repair $repair, Issue $issue, MediaResource $media ): bool;

	/**
	 * Undoes the changes this action made when the repair failed, leaving the site as it was.
	 *
	 * @param Repair               $repair   Repair history row.
	 * @param array<string, mixed> $snapshot Stored original values, keyed by field.
	 * @return void
	 */
	public function revert( Repair $repair, array $snapshot ): void;
}
