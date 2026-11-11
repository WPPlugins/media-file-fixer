<?php
/**
 * Validation job handler.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner\Jobs;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\Entities\Job;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Database\Repositories\ReferenceRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Database\Repositories\ScanRepository;
use MediaFileFixer\Diagnosis\Diagnoser;
use MediaFileFixer\Diagnosis\Diagnosis;
use MediaFileFixer\Media\ResourceHealth;
use MediaFileFixer\Media\ResourceLocation;
use MediaFileFixer\Queue\Budget;
use MediaFileFixer\Queue\JobHandlerInterface;
use MediaFileFixer\Queue\JobResult;
use MediaFileFixer\Scanner\ScanStatus;
use MediaFileFixer\Validation\ResourceValidator;
use MediaFileFixer\Validation\ValidationOptions;

defined( 'ABSPATH' ) || exit;

/**
 * Validates every unique resource seen by the scan exactly once, then diagnoses it:
 * validation facts → health status → issue created / updated / reopened, and issues of evaluated types
 * that were not detected again are resolved.
 *
 * Keyset batches over resource IDs. Before each external check the remaining time budget is consulted,
 * so a batch may end early (checkpoint = last validated resource). Resources not yet validated keep
 * their previous health and issues — a cancelled or paused validation never marks them healthy.
 */
final class ValidateResourcesHandler implements JobHandlerInterface {

	const TYPE = 'validate';

	const BATCH = 100;

	/**
	 * Maximum seconds for one external URL (HEAD, redirects and GET fallback).
	 */
	const EXTERNAL_SECONDS = 10.0;

	/**
	 * Minimum remaining budget to start another external check in the same batch.
	 */
	const EXTERNAL_MIN_REMAINING = 5.0;

	/**
	 * Scans.
	 *
	 * @var ScanRepository
	 */
	private $scans;

	/**
	 * Resources.
	 *
	 * @var ResourceRepository
	 */
	private $resources;

	/**
	 * References.
	 *
	 * @var ReferenceRepository
	 */
	private $references;

	/**
	 * Issues.
	 *
	 * @var IssueRepository
	 */
	private $issues;

	/**
	 * Validator.
	 *
	 * @var ResourceValidator
	 */
	private $validator;

	/**
	 * Diagnoser.
	 *
	 * @var Diagnoser
	 */
	private $diagnoser;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param ScanRepository      $scans      Scans.
	 * @param ResourceRepository  $resources  Resources.
	 * @param ReferenceRepository $references References.
	 * @param IssueRepository     $issues     Issues.
	 * @param ResourceValidator   $validator  Validator.
	 * @param Diagnoser           $diagnoser  Diagnoser.
	 * @param LoggerInterface     $logger     Logger.
	 */
	public function __construct( ScanRepository $scans, ResourceRepository $resources, ReferenceRepository $references, IssueRepository $issues, ResourceValidator $validator, Diagnoser $diagnoser, LoggerInterface $logger ) {
		$this->scans      = $scans;
		$this->resources  = $resources;
		$this->references = $references;
		$this->issues     = $issues;
		$this->validator  = $validator;
		$this->diagnoser  = $diagnoser;
		$this->logger     = $logger;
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
		$scan = $this->scans->find( $job->scan_id );

		if ( null === $scan || ! in_array( $scan->status, array( ScanStatus::RUNNING, ScanStatus::PAUSED ), true ) ) {
			return JobResult::fail( 'Scan is not validating.' );
		}

		$options    = ValidationOptions::from_scan_options( $scan->options );
		$checkpoint = $job->checkpoint;
		$counts     = (array) ( $checkpoint['health'] ?? array() );

		/**
		 * Filters how many resources a validation batch loads.
		 *
		 * @since 0.3.0
		 *
		 * @param int $batch_size Batch size.
		 */
		$limit     = max( 1, min( 500, (int) apply_filters( 'media_file_fixer_validation_batch_size', self::BATCH ) ) );
		$resources = $this->resources->seen_by_scan_after( $scan->id, (int) ( $checkpoint['after_id'] ?? 0 ), $limit );
		$batch     = $this->validator->prepare( $resources );
		$sources   = $this->references->usage_sources(
			array_map(
				static function ( $media ): int {
					return $media->id;
				},
				$resources
			)
		);

		$after     = (int) ( $checkpoint['after_id'] ?? 0 );
		$processed = (int) ( $checkpoint['processed'] ?? 0 );
		$issues    = (int) ( $checkpoint['issues'] ?? 0 );
		$errors    = (int) ( $checkpoint['errors'] ?? 0 );
		$samples   = (array) ( $checkpoint['error_samples'] ?? array() );
		$handled   = 0;

		foreach ( $resources as $media ) {
			$external = ResourceLocation::EXTERNAL === $media->location && $options->external;

			if ( $handled > 0 && $external && $budget->remaining() < self::EXTERNAL_MIN_REMAINING ) {
				break;
			}

			try {
				$result    = $this->validator->validate( $media, $batch, $options, max( 2.0, min( self::EXTERNAL_SECONDS, $budget->remaining() ) ) );
				$diagnosis = $this->diagnoser->diagnose( $media, $result, $sources[ $media->id ] ?? array(), $options->thumbnails );

				$this->resources->record_validation( $media->id, $diagnosis->health, $result->to_array(), $result->http_status );
				$this->apply_issues( $media->id, $diagnosis, $scan->id );

				$counts[ $diagnosis->health ] = (int) ( $counts[ $diagnosis->health ] ?? 0 ) + 1;
				$issues                      += count( $diagnosis->detections );
			} catch ( \Throwable $exception ) {
				++$errors;

				if ( count( $samples ) < 5 ) {
					$samples[] = array(
						'object' => 'resource #' . $media->id,
						'reason' => ( new \ReflectionClass( $exception ) )->getShortName(),
					);
				}

				$this->logger->warning(
					'Resource validation failed.',
					array(
						'resource_id' => $media->id,
						'exception'   => get_class( $exception ),
					)
				);
			}//end try

			$after = $media->id;
			++$processed;
			++$handled;
		}//end foreach

		$next = array(
			'after_id'      => $after,
			'processed'     => $processed,
			'issues'        => $issues,
			'errors'        => $errors,
			'error_samples' => $samples,
			'health'        => array_intersect_key( $counts, array_flip( ResourceHealth::all() ) ),
		);

		$done = count( $resources ) < $limit && count( $resources ) === $handled;

		return $done ? JobResult::complete( $next ) : JobResult::progress( $next );
	}

	/**
	 * Records detections and resolves evaluated issue types that were not detected.
	 *
	 * @param int       $resource_id Resource ID.
	 * @param Diagnosis $diagnosis   Diagnosis.
	 * @param int       $scan_id     Scan ID.
	 * @return void
	 */
	private function apply_issues( int $resource_id, Diagnosis $diagnosis, int $scan_id ): void {
		foreach ( $diagnosis->detections as $detection ) {
			$this->issues->record_detection( $resource_id, $detection, $scan_id );
		}

		$this->issues->resolve_not_detected( $resource_id, Diagnosis::types_of( $diagnosis->detections ), $diagnosis->evaluated );
	}
}
