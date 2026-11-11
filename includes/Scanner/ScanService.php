<?php
/**
 * Scan lifecycle service.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Core\Settings;
use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Entities\Job;
use MediaFileFixer\Database\Entities\Scan;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Database\Repositories\JobRepository;
use MediaFileFixer\Database\Repositories\ReferenceRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Database\Repositories\ScanRepository;
use MediaFileFixer\Queue\Budget;
use MediaFileFixer\Queue\JobResult;
use MediaFileFixer\Queue\JobStatus;
use MediaFileFixer\Queue\RunnerInterface;
use MediaFileFixer\Queue\Worker;
use MediaFileFixer\Scanner\Jobs\DiscoverReferencesHandler;
use MediaFileFixer\Scanner\Jobs\FinalizeScanHandler;
use MediaFileFixer\Scanner\Jobs\ValidateResourcesHandler;
use MediaFileFixer\Support\InvalidStateException;
use MediaFileFixer\Usage\ReferenceProviderRegistry;
use MediaFileFixer\Validation\ValidationOptions;

defined( 'ABSPATH' ) || exit;

/**
 * The single place that decides scan lifecycle: start, pause, resume, cancel, restart and
 * processing. Controllers and runners call this service; they never change scan state directly.
 */
class ScanService {

	/**
	 * Option used as an atomic "starting a scan" lock.
	 */
	const START_LOCK_OPTION = 'media_file_fixer_scan_start_lock';

	/**
	 * Seconds after which a start lock is stale.
	 */
	const START_LOCK_TIMEOUT = 60;

	/**
	 * Priority of the validation job (after every provider).
	 */
	const VALIDATE_PRIORITY = 900;

	/**
	 * Priority of the finalize job (after validation).
	 */
	const FINALIZE_PRIORITY = 1000;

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
	 * Providers.
	 *
	 * @var ReferenceProviderRegistry
	 */
	private $providers;

	/**
	 * Worker.
	 *
	 * @var Worker
	 */
	private $worker;

	/**
	 * Runners.
	 *
	 * @var RunnerInterface[]
	 */
	private $runners;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Issues.
	 *
	 * @var IssueRepository
	 */
	private $issues;

	/**
	 * Settings (validation options are snapshotted at start).
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param ScanRepository            $scans      Scans.
	 * @param JobRepository             $jobs       Jobs.
	 * @param ReferenceRepository       $references References.
	 * @param ResourceRepository        $resources  Resources.
	 * @param ReferenceProviderRegistry $providers  Providers.
	 * @param Worker                    $worker     Worker.
	 * @param RunnerInterface[]         $runners    Runners.
	 * @param LoggerInterface           $logger     Logger.
	 * @param IssueRepository           $issues     Issues.
	 * @param Settings                  $settings   Settings.
	 */
	public function __construct( ScanRepository $scans, JobRepository $jobs, ReferenceRepository $references, ResourceRepository $resources, ReferenceProviderRegistry $providers, Worker $worker, array $runners, LoggerInterface $logger, IssueRepository $issues, Settings $settings ) {
		$this->scans      = $scans;
		$this->jobs       = $jobs;
		$this->references = $references;
		$this->resources  = $resources;
		$this->providers  = $providers;
		$this->worker     = $worker;
		$this->runners    = array_values(
			array_filter(
				$runners,
				static function ( $runner ): bool {
					return $runner instanceof RunnerInterface;
				}
			)
		);
		$this->logger     = $logger;
		$this->issues     = $issues;
		$this->settings   = $settings;
	}

	/**
	 * The active (pending, running or paused) scan.
	 *
	 * @return Scan|null
	 */
	public function active(): ?Scan {
		return $this->scans->find_active();
	}

	/**
	 * Scan by ID.
	 *
	 * @param int $id Scan ID.
	 * @return Scan|null
	 */
	public function find( int $id ): ?Scan {
		return $this->scans->find( $id );
	}

	/**
	 * Starts a scan: validates the scope, refuses when a scan is active, plans discovery jobs and
	 * moves the scan to running. Does not process any batch (callers run the first batch separately).
	 *
	 * @param ScanScope $scope   Scope.
	 * @param int       $user_id User starting the scan (0 = system).
	 * @param string    $type    ScanType value.
	 * @return Scan
	 * @throws ActiveScanException When another scan is active or starting.
	 * @throws \InvalidArgumentException When no provider supports the scope.
	 * @throws \Throwable When planning fails (the scan is marked failed first).
	 */
	public function start( ScanScope $scope, int $user_id, string $type = ScanType::MANUAL ): Scan {
		if ( ! $this->acquire_start_lock() ) {
			throw new ActiveScanException( $this->scans->find_active() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Entity carried for the caller; not output.
		}

		try {
			$active = $this->scans->find_active();

			if ( null !== $active ) {
				throw new ActiveScanException( $active ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Entity carried for the caller; not output.
			}

			$providers = $this->providers->for_scope( $scope );

			if ( empty( $providers ) ) {
				throw new \InvalidArgumentException( 'No reference provider supports the selected sources.' );
			}

			$options               = $scope->to_options();
			$options['validation'] = ValidationOptions::from_settings( $this->settings )->to_array();
			$scan                  = $this->scans->create( $type, $options, $user_id );

			try {
				$total = 0;

				foreach ( $providers as $provider ) {
					$count  = max( 0, $provider->count( $scope ) );
					$total += $count;

					$this->jobs->enqueue(
						$scan->id,
						DiscoverReferencesHandler::TYPE,
						array(
							'provider' => $provider->key(),
							'total'    => $count,
						),
						$provider->priority()
					);
				}

				$this->scans->update_progress( $scan->id, array( 'items_total' => $total ), 'preparing' );
				$scan = $this->scans->transition( $scan->id, ScanStatus::RUNNING );
			} catch ( \Throwable $exception ) {
				$this->jobs->cancel_for_scan( $scan->id );
				$this->scans->transition( $scan->id, ScanStatus::FAILED, 'The scan could not be prepared.' );
				throw $exception;
			}//end try
		} finally {
			$this->release_start_lock();
		}//end try

		$this->schedule( $scan->id );

		return $scan;
	}

	/**
	 * Pauses a running scan. The batch currently being processed (if any) finishes safely; queued
	 * work and checkpoints are kept. Repeated calls on a paused scan are safe. A finalizing scan
	 * cannot be paused.
	 *
	 * @param int $id Scan ID.
	 * @return Scan
	 */
	public function pause( int $id ): Scan {
		$scan = $this->transition( $id, ScanStatus::PAUSED );
		$this->unschedule( $id );

		return $scan;
	}

	/**
	 * Resumes a paused scan from its checkpoints. Repeated calls on a running scan are safe.
	 *
	 * @param int $id Scan ID.
	 * @return Scan
	 */
	public function resume( int $id ): Scan {
		$scan = $this->transition( $id, ScanStatus::RUNNING );
		$this->schedule( $id );

		return $scan;
	}

	/**
	 * Cancels a pending, running or paused scan. Remaining jobs are cancelled; references already
	 * discovered stay as observations, and no stale-reference reconciliation runs. Repeated calls are
	 * safe. A finalizing scan cannot be cancelled: finalization is short and always runs to the end,
	 * so reconciliation is never left half-applied.
	 *
	 * @param int $id Scan ID.
	 * @return Scan
	 */
	public function cancel( int $id ): Scan {
		$scan = $this->transition( $id, ScanStatus::CANCELLED );
		$this->jobs->cancel_for_scan( $id );
		$this->unschedule( $id );

		return $scan;
	}

	/**
	 * Starts a new scan with the same scope as a finished (completed, cancelled or failed) scan.
	 * Failed scans are never resumed.
	 *
	 * @param int $id      Finished scan ID.
	 * @param int $user_id User.
	 * @return Scan
	 * @throws \MediaFileFixer\Support\InvalidStateException When the scan is still active.
	 * @throws DatabaseException When the scan does not exist.
	 */
	public function restart( int $id, int $user_id ): Scan {
		$scan = $this->scans->find( $id );

		if ( null === $scan ) {
			throw new DatabaseException( 'Scan not found.' );
		}

		if ( ! in_array( $scan->status, ScanStatus::terminal(), true ) ) {
			throw new \MediaFileFixer\Support\InvalidStateException( 'Only finished scans can be restarted.' );
		}

		return $this->start( ScanScope::from_options( $scan->options ), $user_id, $scan->scan_type );
	}

	/**
	 * Processes queued batches of a running scan within a budget. Safe to call concurrently (two
	 * tabs, REST + WP-Cron): only the holder of the scan lease works; others return `busy`.
	 *
	 * @param int    $id     Scan ID.
	 * @param Budget $budget Budget.
	 * @return array{scan: Scan, busy: bool, report: array<string, mixed>}
	 * @throws DatabaseException When the scan does not exist.
	 */
	public function process( int $id, Budget $budget ): array {
		$scan = $this->scans->find( $id );

		if ( null === $scan ) {
			throw new DatabaseException( 'Scan not found.' );
		}

		if ( ! self::is_processing( $scan->status ) ) {
			return array(
				'scan'   => $scan,
				'busy'   => false,
				'report' => array( 'stopped_by' => 'not_running' ),
			);
		}

		$token = $this->scans->acquire_lease( $id, $budget->lease_seconds() );

		if ( null === $token ) {
			return array(
				'scan'   => $scan,
				'busy'   => true,
				'report' => array( 'stopped_by' => 'busy' ),
			);
		}

		try {
			$this->settle( $id );

			$report = $this->worker->run(
				array( $id ),
				$budget,
				function () use ( $id ): bool {
					$current = $this->scans->find( $id );

					return null !== $current && self::is_processing( $current->status );
				},
				function ( Job $job, JobResult $result, ?string $status, bool $owned ) use ( $id ): void {
					$this->after_batch( $id, $job, $result, $status, $owned );
				}
			);
		} finally {
			$this->scans->release_lease( $id, $token );
		}

		$scan = $this->scans->find( $id );

		if ( null !== $scan && self::is_processing( $scan->status ) ) {
			$this->schedule( $id );
		} else {
			$this->unschedule( $id );
		}

		return array(
			'scan'   => $scan,
			'busy'   => false,
			'report' => $report,
		);
	}

	/**
	 * Reacts to a finished batch: refresh progress, fail the scan on a permanently failed job, and
	 * enqueue finalization once every discovery job completed.
	 *
	 * @param int       $id     Scan ID.
	 * @param Job       $job    Job.
	 * @param JobResult $result Result.
	 * @param ?string   $status Job status after the batch.
	 * @param bool      $owned  Whether the worker still owned the job.
	 * @return void
	 */
	private function after_batch( int $id, Job $job, JobResult $result, ?string $status, bool $owned ): void {
		$this->refresh_progress( $id );

		if ( ! $owned ) {
			return;
		}

		if ( JobStatus::FAILED === $status ) {
			$this->fail_scan( $id, $result->error );
			return;
		}

		if ( DiscoverReferencesHandler::TYPE === $job->job_type && JobStatus::COMPLETED === $status ) {
			$this->maybe_enqueue_validation( $id );
		}

		if ( ValidateResourcesHandler::TYPE === $job->job_type && JobStatus::COMPLETED === $status ) {
			$this->maybe_enqueue_finalize( $id );
		}
	}

	/**
	 * Applies decisions that a batch finishing during a pause could not make: a permanently failed
	 * job fails the scan, and completed discovery gets its finalize job. Idempotent.
	 *
	 * @param int $id Scan ID.
	 * @return void
	 */
	private function settle( int $id ): void {
		$has_finalize = false;

		foreach ( $this->jobs->for_scan( $id ) as $job ) {
			if ( JobStatus::FAILED === $job->status ) {
				$this->fail_scan( $id, (string) $job->last_error );
				return;
			}

			if ( FinalizeScanHandler::TYPE === $job->job_type && JobStatus::CANCELLED !== $job->status ) {
				$has_finalize = true;
			}
		}

		$scan = $this->scans->find( $id );

		// A request that died between entering finalization and queueing the finalize job.
		if ( null !== $scan && ScanStatus::FINALIZING === $scan->status && ! $has_finalize ) {
			$this->enqueue_finalize( $id );
			return;
		}

		$this->maybe_enqueue_validation( $id );
		$this->maybe_enqueue_finalize( $id );
	}

	/**
	 * Queues validation once every discovery job completed (at most once). Validation is part of the
	 * running scan: it can be paused and cancelled like discovery.
	 *
	 * @param int $id Scan ID.
	 * @return void
	 */
	private function maybe_enqueue_validation( int $id ): void {
		$scan = $this->scans->find( $id );

		if ( null === $scan || ScanStatus::RUNNING !== $scan->status ) {
			return;
		}

		foreach ( $this->jobs->for_scan( $id ) as $job ) {
			if ( ValidateResourcesHandler::TYPE === $job->job_type ) {
				return;
			}

			if ( DiscoverReferencesHandler::TYPE === $job->job_type && JobStatus::COMPLETED !== $job->status ) {
				return;
			}
		}

		$this->jobs->enqueue( $id, ValidateResourcesHandler::TYPE, array( 'total' => $this->resources->count_seen_by_scan( $id ) ), self::VALIDATE_PRIORITY );
		$this->scans->update_progress( $id, array(), 'validating' );
	}

	/**
	 * Moves the scan into finalization when discovery and validation completed (at most once).
	 *
	 * The running → finalizing compare-and-set is the point of no return: from here the scan can no
	 * longer be paused or cancelled. A concurrent pause or cancel that wins the race instead leaves
	 * the scan without finalization (and without reconciliation).
	 *
	 * @param int $id Scan ID.
	 * @return void
	 */
	private function maybe_enqueue_finalize( int $id ): void {
		$scan = $this->scans->find( $id );

		if ( null === $scan || ScanStatus::RUNNING !== $scan->status ) {
			return;
		}

		$validated = false;

		foreach ( $this->jobs->for_scan( $id ) as $job ) {
			if ( FinalizeScanHandler::TYPE === $job->job_type ) {
				return;
			}

			if ( in_array( $job->job_type, array( DiscoverReferencesHandler::TYPE, ValidateResourcesHandler::TYPE ), true ) && JobStatus::COMPLETED !== $job->status ) {
				return;
			}

			if ( ValidateResourcesHandler::TYPE === $job->job_type ) {
				$validated = true;
			}
		}

		if ( ! $validated ) {
			return;
		}

		try {
			$this->scans->transition( $id, ScanStatus::FINALIZING );
		} catch ( InvalidStateException | DatabaseException $exception ) {
			// Paused or cancelled concurrently: that request won; do not finalize.
			return;
		}

		$this->enqueue_finalize( $id );
	}

	/**
	 * Queues the finalize job with the reconciliation scope of the completed providers.
	 *
	 * @param int $id Scan ID.
	 * @return void
	 */
	private function enqueue_finalize( int $id ): void {
		$scan = $this->scans->find( $id );

		if ( null === $scan ) {
			return;
		}

		$scan_scope = ScanScope::from_options( $scan->options );
		$scope      = array();

		foreach ( $this->jobs->for_scan( $id ) as $job ) {
			if ( DiscoverReferencesHandler::TYPE !== $job->job_type ) {
				continue;
			}

			$provider = $this->providers->get( (string) ( $job->payload['provider'] ?? '' ) );

			if ( null !== $provider ) {
				$scope = array_merge( $scope, $provider->reconciliation_scope( $scan_scope ) );
			}
		}

		$this->jobs->enqueue( $id, FinalizeScanHandler::TYPE, array( 'scope' => $scope ), self::FINALIZE_PRIORITY );
		$this->scans->update_progress( $id, array(), 'finalizing' );
	}

	/**
	 * Applies a user transition, turning a lost compare-and-set race into a clear refusal.
	 *
	 * @param int    $id Scan ID.
	 * @param string $to Target status.
	 * @return Scan
	 * @throws InvalidStateException When the scan's current status does not allow the transition.
	 * @throws DatabaseException When the scan does not exist.
	 */
	private function transition( int $id, string $to ): Scan {
		try {
			return $this->scans->transition( $id, $to );
		} catch ( DatabaseException $exception ) {
			$current = $this->scans->find( $id );

			if ( null === $current ) {
				throw $exception;
			}

			if ( ! ScanStatus::can_transition( $current->status, $to ) ) {
				throw new InvalidStateException( 'The scan changed state; this action is no longer available.' );
			}

			return $this->scans->transition( $id, $to );
		}
	}

	/**
	 * Whether a scan in this status has work for the worker.
	 *
	 * @param string $status Scan status.
	 * @return bool
	 */
	public static function is_processing( string $status ): bool {
		return ScanStatus::RUNNING === $status || ScanStatus::FINALIZING === $status;
	}

	/**
	 * Marks a scan failed and cancels its remaining jobs. No reconciliation happens.
	 *
	 * @param int    $id    Scan ID.
	 * @param string $error Error summary.
	 * @return void
	 */
	private function fail_scan( int $id, string $error ): void {
		$scan = $this->scans->find( $id );

		// A paused scan cannot fail directly; settle() fails it when it is resumed.
		if ( null === $scan || ! in_array( $scan->status, array( ScanStatus::PENDING, ScanStatus::RUNNING, ScanStatus::FINALIZING ), true ) ) {
			return;
		}

		try {
			$this->scans->transition( $id, ScanStatus::FAILED, $error );
		} catch ( \Throwable $exception ) {
			$this->logger->error( 'Could not mark scan failed.', array( 'scan_id' => $id ) );
			return;
		}

		$this->jobs->cancel_for_scan( $id );
		$this->unschedule( $id );
		$this->logger->error(
			'Scan failed.',
			array(
				'scan_id' => $id,
				'reason'  => substr( $error, 0, 200 ),
			)
		);
	}

	/**
	 * Recomputes persisted progress counters from job checkpoints and indexed counts (idempotent).
	 *
	 * @param int $id Scan ID.
	 * @return void
	 */
	public function refresh_progress( int $id ): void {
		$total     = 0;
		$processed = 0;
		$errors    = 0;
		$stage     = null;
		$samples   = array();

		$validation_stage = null;

		foreach ( $this->jobs->for_scan( $id ) as $job ) {
			if ( DiscoverReferencesHandler::TYPE !== $job->job_type ) {
				if ( FinalizeScanHandler::TYPE === $job->job_type && JobStatus::COMPLETED !== $job->status ) {
					$stage = 'finalizing';
				}

				if ( ValidateResourcesHandler::TYPE === $job->job_type ) {
					$errors += (int) ( $job->checkpoint['errors'] ?? 0 );
					$samples = array_merge( $samples, (array) ( $job->checkpoint['error_samples'] ?? array() ) );

					if ( in_array( $job->status, array( JobStatus::QUEUED, JobStatus::RUNNING ), true ) ) {
						$validation_stage = 'validating';
					}
				}
				continue;
			}

			$total     += (int) ( $job->payload['total'] ?? 0 );
			$processed += (int) ( $job->checkpoint['processed'] ?? 0 );
			$errors    += (int) ( $job->checkpoint['errors'] ?? 0 );
			$samples    = array_merge( $samples, (array) ( $job->checkpoint['error_samples'] ?? array() ) );

			if ( null === $stage && in_array( $job->status, array( JobStatus::QUEUED, JobStatus::RUNNING ), true ) ) {
				$stage = (string) ( $job->payload['provider'] ?? '' );
			}
		}//end foreach

		$this->scans->update_progress(
			$id,
			array(
				'items_total'      => $total,
				'items_processed'  => $processed,
				'errors_count'     => $errors,
				'references_found' => $this->references->count_seen_by_scan( $id ),
				'resources_found'  => $this->resources->count_seen_by_scan( $id ),
				'issues_found'     => $this->issues->count_detected_in_scan( $id ),
			),
			$stage ?? $validation_stage,
			array( 'error_samples' => array_slice( $samples, 0, 5 ) )
		);
	}

	/**
	 * Asks every runner to continue processing a scan.
	 *
	 * @param int $id Scan ID.
	 * @return void
	 */
	private function schedule( int $id ): void {
		foreach ( $this->runners as $runner ) {
			$runner->schedule( $id );
		}
	}

	/**
	 * Removes pending runner triggers.
	 *
	 * @param int $id Scan ID.
	 * @return void
	 */
	private function unschedule( int $id ): void {
		foreach ( $this->runners as $runner ) {
			$runner->unschedule( $id );
		}
	}

	/**
	 * Acquires the start lock (atomic add_option) with stale-lock recovery.
	 *
	 * @return bool
	 */
	private function acquire_start_lock(): bool {
		if ( add_option( self::START_LOCK_OPTION, time(), '', false ) ) {
			return true;
		}

		$locked_at = (int) get_option( self::START_LOCK_OPTION, 0 );

		if ( $locked_at > 0 && ( time() - $locked_at ) < self::START_LOCK_TIMEOUT ) {
			return false;
		}

		delete_option( self::START_LOCK_OPTION );

		return add_option( self::START_LOCK_OPTION, time(), '', false );
	}

	/**
	 * Releases the start lock.
	 *
	 * @return void
	 */
	private function release_start_lock(): void {
		delete_option( self::START_LOCK_OPTION );
	}
}
