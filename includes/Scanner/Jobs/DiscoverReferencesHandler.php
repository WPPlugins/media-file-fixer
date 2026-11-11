<?php
/**
 * Discovery job handler.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner\Jobs;

use MediaFileFixer\Database\Entities\Job;
use MediaFileFixer\Database\Repositories\ScanRepository;
use MediaFileFixer\Queue\Budget;
use MediaFileFixer\Queue\JobHandlerInterface;
use MediaFileFixer\Queue\JobResult;
use MediaFileFixer\Scanner\ScanScope;
use MediaFileFixer\Usage\ReferenceProviderRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Runs one provider batch and persists it through the discovery pipeline.
 *
 * Counters live in the job checkpoint, which is saved atomically with the requeue. If a worker
 * crashes after persisting a batch but before saving the checkpoint, the batch is re-run: upserts
 * are idempotent and counters are recomputed from the old checkpoint, so nothing is double-counted.
 */
final class DiscoverReferencesHandler implements JobHandlerInterface {

	const TYPE = 'discover';

	/**
	 * Scans.
	 *
	 * @var ScanRepository
	 */
	private $scans;

	/**
	 * Providers.
	 *
	 * @var ReferenceProviderRegistry
	 */
	private $providers;

	/**
	 * Returns a fresh DiscoveryPipeline.
	 *
	 * @var callable
	 */
	private $pipeline_factory;

	/**
	 * Constructor.
	 *
	 * @param ScanRepository            $scans            Scans.
	 * @param ReferenceProviderRegistry $providers        Providers.
	 * @param callable                  $pipeline_factory Returns a DiscoveryPipeline.
	 */
	public function __construct( ScanRepository $scans, ReferenceProviderRegistry $providers, callable $pipeline_factory ) {
		$this->scans            = $scans;
		$this->providers        = $providers;
		$this->pipeline_factory = $pipeline_factory;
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

		$scan     = $this->scans->find( $job->scan_id );
		$provider = $this->providers->get( (string) ( $job->payload['provider'] ?? '' ) );

		if ( null === $scan ) {
			return JobResult::fail( 'Scan not found.' );
		}

		if ( null === $provider ) {
			return JobResult::fail( 'Reference provider is not registered.' );
		}

		/**
		 * Filters a provider's batch size (items per batch).
		 *
		 * @since 0.1.0
		 *
		 * @param int    $batch_size   Batch size.
		 * @param string $provider_key Provider key.
		 */
		$limit = (int) apply_filters( 'media_file_fixer_scan_batch_size', $provider->batch_size(), $provider->key() );
		$limit = max( 1, min( 1000, $limit ) );

		$checkpoint = $job->checkpoint;
		$pipeline   = ( $this->pipeline_factory )();
		$batch      = $provider->discover( ScanScope::from_options( $scan->options ), (array) ( $checkpoint['cursor'] ?? array() ), $limit, $pipeline );
		$flushed    = $pipeline->flush( $scan->id );

		$next = array(
			'cursor'        => $batch->checkpoint,
			'processed'     => (int) ( $checkpoint['processed'] ?? 0 ) + $batch->processed,
			'references'    => (int) ( $checkpoint['references'] ?? 0 ) + $flushed['references'],
			'skipped'       => (int) ( $checkpoint['skipped'] ?? 0 ) + $flushed['skipped'],
			'errors'        => (int) ( $checkpoint['errors'] ?? 0 ) + $flushed['errors'],
			'error_samples' => array_slice( array_merge( (array) ( $checkpoint['error_samples'] ?? array() ), $flushed['error_samples'] ), 0, 5 ),
		);

		return $batch->done ? JobResult::complete( $next ) : JobResult::progress( $next );
	}
}
