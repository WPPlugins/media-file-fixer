<?php
/**
 * Queue worker.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Queue;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\Entities\Job;
use MediaFileFixer\Database\Repositories\JobRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Claims and runs job batches until the budget is exhausted, there is no runnable job, or the
 * caller says to stop (e.g. the scan was paused or cancelled). Independent of how it is triggered
 * (REST, WP-Cron, CLI): runners only decide when to call it.
 */
class Worker {

	/**
	 * Jobs.
	 *
	 * @var JobRepository
	 */
	private $jobs;

	/**
	 * Handlers.
	 *
	 * @var JobHandlerRegistry
	 */
	private $handlers;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param JobRepository      $jobs     Jobs.
	 * @param JobHandlerRegistry $handlers Handlers.
	 * @param LoggerInterface    $logger   Logger.
	 */
	public function __construct( JobRepository $jobs, JobHandlerRegistry $handlers, LoggerInterface $logger ) {
		$this->jobs     = $jobs;
		$this->handlers = $handlers;
		$this->logger   = $logger;
	}

	/**
	 * Runs batches.
	 *
	 * @param int[]         $scan_ids        Scans whose jobs may run.
	 * @param Budget        $budget          Budget.
	 * @param callable|null $should_continue Returns false to stop before the next batch.
	 * @param callable|null $after_batch     Receives (Job $job, JobResult $result, ?string $status_after, bool $owned).
	 * @return array{batches: int, completed: int, progressed: int, failed: int, lost: int, stopped_by: string}
	 */
	public function run( array $scan_ids, Budget $budget, ?callable $should_continue = null, ?callable $after_batch = null ): array {
		$report = array(
			'batches'    => 0,
			'completed'  => 0,
			'progressed' => 0,
			'failed'     => 0,
			'lost'       => 0,
			'stopped_by' => 'idle',
		);

		$this->jobs->recover_expired();

		while ( true ) {
			if ( $budget->exhausted() ) {
				$report['stopped_by'] = 'budget';
				break;
			}

			if ( null !== $should_continue && ! $should_continue() ) {
				$report['stopped_by'] = 'caller';
				break;
			}

			$job = $this->jobs->claim( $scan_ids, $budget->lease_seconds() );

			if ( null === $job ) {
				$report['stopped_by'] = 'idle';
				break;
			}

			$result = $this->handle( $job, $budget );
			$status = null;
			$owned  = true;

			switch ( $result->outcome ) {
				case JobResult::COMPLETE:
					$owned                = $this->jobs->complete( $job, $result->checkpoint );
					$status               = $owned ? JobStatus::COMPLETED : null;
					$report['completed'] += $owned ? 1 : 0;
					break;
				case JobResult::PROGRESS:
					$owned                 = $this->jobs->release( $job, $result->checkpoint );
					$status                = $owned ? JobStatus::QUEUED : null;
					$report['progressed'] += $owned ? 1 : 0;
					break;
				default:
					$status            = $this->jobs->fail( $job, $result->error );
					$owned             = null !== $status;
					$report['failed'] += $owned ? 1 : 0;
			}

			if ( ! $owned ) {
				// Cancelled or recovered by someone else meanwhile: never overwrite their state.
				++$report['lost'];
			}

			++$report['batches'];
			$budget->record_batch();

			if ( null !== $after_batch ) {
				$after_batch( $job, $result, $status, $owned );
			}
		}//end while

		return $report;
	}

	/**
	 * Runs a handler, converting exceptions into failed attempts.
	 *
	 * @param Job    $job    Job.
	 * @param Budget $budget Budget.
	 * @return JobResult
	 */
	private function handle( Job $job, Budget $budget ): JobResult {
		$handler = $this->handlers->get( $job->job_type );

		if ( null === $handler ) {
			return JobResult::fail( 'No handler for job type.' );
		}

		try {
			return $handler->handle( $job, $budget );
		} catch ( \Throwable $exception ) {
			$this->logger->error(
				'Job batch failed.',
				array(
					'job_id'    => $job->id,
					'job_type'  => $job->job_type,
					'exception' => get_class( $exception ),
					'message'   => substr( $exception->getMessage(), 0, 200 ),
				)
			);

			return JobResult::fail( ( new \ReflectionClass( $exception ) )->getShortName() . ': ' . substr( $exception->getMessage(), 0, 200 ) );
		}
	}
}
