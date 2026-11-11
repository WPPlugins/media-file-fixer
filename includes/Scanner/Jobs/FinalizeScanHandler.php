<?php
/**
 * Scan finalization job handler.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner\Jobs;

use MediaFileFixer\Database\Entities\Job;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Database\Repositories\JobRepository;
use MediaFileFixer\Database\Repositories\ReferenceRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Database\Repositories\ScanRepository;
use MediaFileFixer\Health\HealthScore;
use MediaFileFixer\Queue\Budget;
use MediaFileFixer\Queue\JobHandlerInterface;
use MediaFileFixer\Queue\JobResult;
use MediaFileFixer\Queue\JobStatus;
use MediaFileFixer\Scanner\ScanStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Finalizes a scan whose discovery jobs all completed, in resumable steps:
 *
 * Runs after discovery and validation completed:
 *
 * 1. reconcile — deactivate references in the covered scope that this scan did not see;
 * 2. recount  — recompute usage counts for all resources (keyset batches);
 * 3. resolve  — resolve issues of resources with no active references;
 * 4. summary  — store aggregates and mark the scan completed.
 *
 * This is the only code that reconciles stale references, and it refuses to run unless the scan is
 * `finalizing` — entered by compare-and-set only after every discovery job completed — so a pause or
 * cancel can never interrupt it half-way (CLAUDE.md principle 13, Phase 3.1).
 */
final class FinalizeScanHandler implements JobHandlerInterface {

	const TYPE = 'finalize';

	const BATCH = 500;

	/**
	 * Scans.
	 *
	 * @var ScanRepository
	 */
	private $scans;

	/**
	 * Jobs.
	 *
	 * @var JobRepository
	 */
	private $jobs;

	/**
	 * References.
	 *
	 * @var ReferenceRepository
	 */
	private $references;

	/**
	 * Resources.
	 *
	 * @var ResourceRepository
	 */
	private $resources;

	/**
	 * Issues.
	 *
	 * @var IssueRepository
	 */
	private $issues;

	/**
	 * Constructor.
	 *
	 * @param ScanRepository      $scans      Scans.
	 * @param JobRepository       $jobs       Jobs.
	 * @param ReferenceRepository $references References.
	 * @param ResourceRepository  $resources  Resources.
	 * @param IssueRepository     $issues     Issues.
	 */
	public function __construct( ScanRepository $scans, JobRepository $jobs, ReferenceRepository $references, ResourceRepository $resources, IssueRepository $issues ) {
		$this->scans      = $scans;
		$this->jobs       = $jobs;
		$this->references = $references;
		$this->resources  = $resources;
		$this->issues     = $issues;
	}

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return self::TYPE;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Job    $job    Job.
	 * @param Budget $budget Budget.
	 */
	public function handle( Job $job, Budget $budget ): JobResult {
		unset( $budget );

		$scan = $this->scans->find( $job->scan_id );

		if ( null === $scan || ScanStatus::FINALIZING !== $scan->status ) {
			return JobResult::fail( 'Scan is not finalizing.' );
		}

		foreach ( $this->jobs->for_scan( $scan->id ) as $other ) {
			if ( in_array( $other->job_type, array( DiscoverReferencesHandler::TYPE, ValidateResourcesHandler::TYPE ), true ) && JobStatus::COMPLETED !== $other->status ) {
				return JobResult::fail( 'Discovery or validation is incomplete; references are not reconciled.' );
			}
		}

		$checkpoint = $job->checkpoint;
		$step       = (string) ( $checkpoint['step'] ?? 'reconcile' );

		switch ( $step ) {
			case 'reconcile':
				$count                     = $this->references->deactivate_unseen( $scan->id, (array) ( $job->payload['scope'] ?? array() ), 1000 );
				$checkpoint['deactivated'] = (int) ( $checkpoint['deactivated'] ?? 0 ) + $count;

				if ( 0 === $count ) {
					$checkpoint['step']   = 'recount';
					$checkpoint['cursor'] = 0;
				}

				return JobResult::progress( $checkpoint );

			case 'recount':
				$ids = $this->resources->ids_after( (int) ( $checkpoint['cursor'] ?? 0 ), self::BATCH );

				if ( empty( $ids ) ) {
					$checkpoint['step'] = 'resolve';
					return JobResult::progress( $checkpoint );
				}

				$this->resources->recount_references( $ids );
				$checkpoint['cursor'] = (int) end( $ids );

				return JobResult::progress( $checkpoint );

			case 'resolve':
				$count                  = $this->issues->resolve_unreferenced( self::BATCH );
				$checkpoint['resolved'] = (int) ( $checkpoint['resolved'] ?? 0 ) + $count;

				if ( $count < self::BATCH ) {
					$checkpoint['step'] = 'summary';
				}

				return JobResult::progress( $checkpoint );

			default:
				$summary = array(
					'references_seen'         => $this->references->count_seen_by_scan( $scan->id ),
					'resources_seen'          => $this->resources->count_seen_by_scan( $scan->id ),
					'references_deactivated'  => (int) ( $checkpoint['deactivated'] ?? 0 ),
					'issues_no_longer_needed' => (int) ( $checkpoint['resolved'] ?? 0 ),
					'health'                  => $this->resources->health_counts_for_scan( $scan->id ),
					'issues_detected'         => $this->issues->count_detected_in_scan( $scan->id ),
					'issues_open_by_severity' => $this->issues->counts_by_severity(),
					'validation'              => (array) ( $scan->options['validation'] ?? array() ),
				);

				// Recorded with the scan so the health of a site can be followed over time, and so the
				// number on the Dashboard can always be traced back to a scan that produced it.
				$this->scans->save_summary( $scan->id, $summary, HealthScore::for_counts( $summary['health'] ) );
				$this->scans->update_progress(
					$scan->id,
					array(
						'references_found' => $summary['references_seen'],
						'resources_found'  => $summary['resources_seen'],
						'issues_found'     => $summary['issues_detected'],
					),
					'complete'
				);
				$this->scans->transition( $scan->id, ScanStatus::COMPLETED );

				return JobResult::complete( $checkpoint );
		}//end switch
	}
}
