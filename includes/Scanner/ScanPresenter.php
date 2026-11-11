<?php
/**
 * Scan progress presentation.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner;

use MediaFileFixer\Database\Entities\Scan;
use MediaFileFixer\Database\Repositories\JobRepository;
use MediaFileFixer\Media\ResourceHealth;
use MediaFileFixer\Queue\JobStatus;
use MediaFileFixer\Scanner\Jobs\DiscoverReferencesHandler;
use MediaFileFixer\Scanner\Jobs\FinalizeScanHandler;
use MediaFileFixer\Scanner\Jobs\ValidateResourcesHandler;
use MediaFileFixer\Validation\ValidationOptions;
use MediaFileFixer\Usage\ReferenceProviderRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Turns persisted scan state into the payload used by the REST API and the Scan screen.
 *
 * Only real, persisted values are shown. The percentage is items processed / items planned; it is
 * capped below 100 until the scan completes, and omitted when nothing was planned.
 */
class ScanPresenter {

	/**
	 * Jobs.
	 *
	 * @var JobRepository
	 */
	private $jobs;

	/**
	 * Providers.
	 *
	 * @var ReferenceProviderRegistry
	 */
	private $providers;

	/**
	 * Constructor.
	 *
	 * @param JobRepository             $jobs      Jobs.
	 * @param ReferenceProviderRegistry $providers Providers.
	 */
	public function __construct( JobRepository $jobs, ReferenceProviderRegistry $providers ) {
		$this->jobs      = $jobs;
		$this->providers = $providers;
	}

	/**
	 * Describes a scan.
	 *
	 * @param Scan $scan Scan.
	 * @return array<string, mixed>
	 */
	public function describe( Scan $scan ): array {
		$stages     = array();
		$finalize   = null;
		$validate   = null;
		$current    = false;
		$scope      = ScanScope::from_options( $scan->options );
		$disc_total = 0;
		$disc_done  = 0;

		foreach ( $this->jobs->for_scan( $scan->id ) as $job ) {
			if ( FinalizeScanHandler::TYPE === $job->job_type ) {
				$finalize = $job;
				continue;
			}

			if ( ValidateResourcesHandler::TYPE === $job->job_type ) {
				$validate = $job;
				continue;
			}

			if ( DiscoverReferencesHandler::TYPE !== $job->job_type ) {
				continue;
			}

			$key      = (string) ( $job->payload['provider'] ?? '' );
			$provider = $this->providers->get( $key );
			$state    = $this->stage_state( $job->status, $scan->status, $current );

			if ( 'active' === $state ) {
				$current = true;
			}

			$disc_total += (int) ( $job->payload['total'] ?? 0 );
			$disc_done  += min( (int) ( $job->checkpoint['processed'] ?? 0 ), (int) ( $job->payload['total'] ?? 0 ) );

			$stages[] = array(
				'key'       => $key,
				'label'     => null === $provider ? $key : $provider->label(),
				'state'     => $state,
				'processed' => (int) ( $job->checkpoint['processed'] ?? 0 ),
				'total'     => (int) ( $job->payload['total'] ?? 0 ),
			);
		}//end foreach

		$validate_state = 'pending';

		if ( null !== $validate ) {
			$validate_state = $this->stage_state( $validate->status, $scan->status, $current );
		} elseif ( in_array( $scan->status, array( ScanStatus::CANCELLED, ScanStatus::FAILED ), true ) ) {
			$validate_state = 'stopped';
		} elseif ( in_array( $scan->status, array( ScanStatus::COMPLETED, ScanStatus::FINALIZING ), true ) ) {
			$validate_state = 'done';
		}

		$val_total = null === $validate ? 0 : (int) ( $validate->payload['total'] ?? 0 );
		$val_done  = null === $validate ? 0 : min( $val_total, (int) ( $validate->checkpoint['processed'] ?? 0 ) );

		$stages[] = array(
			'key'       => 'validate',
			'label'     => __( 'Checking media files', 'media-file-fixer' ),
			'state'     => $validate_state,
			'processed' => $val_done,
			'total'     => $val_total,
		);

		$finalize_state = 'pending';

		if ( ScanStatus::COMPLETED === $scan->status || ( null !== $finalize && JobStatus::COMPLETED === $finalize->status ) ) {
			$finalize_state = 'done';
		} elseif ( ScanStatus::FINALIZING === $scan->status ) {
			$finalize_state = 'active';
		} elseif ( null !== $finalize && JobStatus::CANCELLED === $finalize->status ) {
			$finalize_state = 'stopped';
		}

		$stages[] = array(
			'key'       => 'finalize',
			'label'     => __( 'Finalizing references', 'media-file-fixer' ),
			'state'     => $finalize_state,
			'processed' => null,
			'total'     => null,
		);

		$percent = null;

		// Discovery counts for 60 % of the bar and validation for 40 % (validation size is only known after discovery).
		if ( ScanStatus::COMPLETED === $scan->status ) {
			$percent = 100;
		} elseif ( ScanStatus::FINALIZING === $scan->status ) {
			$percent = 99;
		} elseif ( null !== $validate ) {
			$percent = (int) min( 99, floor( 60 + 40 * ( $val_total > 0 ? $val_done / $val_total : 1 ) ) );
		} elseif ( $disc_total > 0 ) {
			$percent = (int) min( 99, floor( 60 * $disc_done / $disc_total ) );
		}

		$summary_health = isset( $scan->summary['health'] ) && is_array( $scan->summary['health'] ) ? $scan->summary['health'] : null;
		$live_health    = null === $validate ? array() : (array) ( $validate->checkpoint['health'] ?? array() );
		$validation     = ValidationOptions::from_scan_options( $scan->options );

		$started  = null === $scan->started_at ? null : strtotime( $scan->started_at . ' UTC' );
		$finished = null === $scan->finished_at ? null : strtotime( $scan->finished_at . ' UTC' );
		$duration = null === $started ? null : max( 0, ( $finished ?? time() ) - $started );

		return array(
			'id'            => $scan->id,
			'type'          => $scan->scan_type,
			'status'        => $scan->status,
			'status_label'  => ScanStatus::label( $scan->status ),
			'stage'         => $scan->stage,
			'stage_label'   => $this->stage_label( $scan, $stages ),
			'is_active'     => in_array( $scan->status, ScanStatus::active(), true ),
			'percent'       => $percent,
			'counters'      => array(
				'items_total'       => $scan->items_total,
				'items_processed'   => $scan->items_processed,
				'references_found'  => $scan->references_found,
				'resources_found'   => $scan->resources_found,
				'resources_checked' => $val_done,
				'issues_found'      => $scan->issues_found,
				'errors'            => $scan->errors_count,
			),
			'health'        => $this->health_counts( $summary_health ?? $live_health ),
			'validation'    => array(
				'external'   => $validation->external,
				'thumbnails' => $validation->thumbnails,
				'started'    => null !== $validate,
			),
			'sources'       => array(
				'post_types'    => $scope->post_types(),
				'media_library' => $scope->includes_media_library(),
			),
			'stages'        => $stages,
			'started_at'    => null === $started ? null : gmdate( 'c', $started ),
			'finished_at'   => null === $finished ? null : gmdate( 'c', $finished ),
			'duration'      => $duration,
			'last_error'    => ScanStatus::FAILED === $scan->status ? (string) $scan->last_error : '',
			'error_samples' => $this->error_samples( (array) ( $scan->progress['error_samples'] ?? array() ) ),
			'actions'       => array(
				'pause'   => ScanStatus::RUNNING === $scan->status,
				'resume'  => ScanStatus::PAUSED === $scan->status,
				// Finalization is short and non-cancellable (Phase 3.1).
				'cancel'  => in_array( $scan->status, array( ScanStatus::PENDING, ScanStatus::RUNNING, ScanStatus::PAUSED ), true ),
				'restart' => in_array( $scan->status, ScanStatus::terminal(), true ),
			),
		);
	}

	/**
	 * Health counts with every status present.
	 *
	 * @param array<string, mixed> $counts Counts.
	 * @return array<string, int>
	 */
	private function health_counts( array $counts ): array {
		$result = array();

		foreach ( ResourceHealth::all() as $status ) {
			$result[ $status ] = (int) ( $counts[ $status ] ?? 0 );
		}

		return $result;
	}

	/**
	 * Skipped-item samples with a human reason (internal reason codes are never shown as-is).
	 *
	 * @param array<int, mixed> $samples Stored samples: object, reason.
	 * @return array<int, array{object: string, reason: string, label: string}>
	 */
	private function error_samples( array $samples ): array {
		$labels = array(
			'ContentTooLargeException' => __( 'Content is larger than the scan size limit.', 'media-file-fixer' ),
			'DatabaseException'        => __( 'The result could not be saved.', 'media-file-fixer' ),
		);
		$result = array();

		foreach ( array_slice( $samples, 0, 5 ) as $sample ) {
			if ( ! is_array( $sample ) ) {
				continue;
			}

			$reason   = sanitize_text_field( (string) ( $sample['reason'] ?? '' ) );
			$result[] = array(
				'object' => sanitize_text_field( (string) ( $sample['object'] ?? '' ) ),
				'reason' => $reason,
				'label'  => $labels[ $reason ] ?? __( 'The content could not be read.', 'media-file-fixer' ),
			);
		}

		return $result;
	}

	/**
	 * Stage state from job + scan status.
	 *
	 * @param string $job_status  Job status.
	 * @param string $scan_status Scan status.
	 * @param bool   $has_current Whether an earlier stage is already active.
	 * @return string done, active, pending or stopped.
	 */
	private function stage_state( string $job_status, string $scan_status, bool $has_current ): string {
		if ( JobStatus::COMPLETED === $job_status ) {
			return 'done';
		}

		if ( in_array( $job_status, array( JobStatus::CANCELLED, JobStatus::FAILED ), true ) ) {
			return 'stopped';
		}

		if ( ! $has_current && in_array( $scan_status, array( ScanStatus::RUNNING, ScanStatus::PAUSED, ScanStatus::PENDING ), true ) ) {
			return 'active';
		}

		return 'pending';
	}

	/**
	 * Human label for the current stage.
	 *
	 * @param Scan                             $scan   Scan.
	 * @param array<int, array<string, mixed>> $stages Stages.
	 * @return string
	 */
	private function stage_label( Scan $scan, array $stages ): string {
		if ( ScanStatus::PENDING === $scan->status || ( ScanStatus::RUNNING === $scan->status && 'preparing' === $scan->stage ) ) {
			return __( 'Preparing scan', 'media-file-fixer' );
		}

		if ( ScanStatus::COMPLETED === $scan->status ) {
			return __( 'Complete', 'media-file-fixer' );
		}

		if ( ScanStatus::FINALIZING === $scan->status ) {
			return __( 'Finalizing references', 'media-file-fixer' );
		}

		if ( in_array( $scan->status, array( ScanStatus::CANCELLED, ScanStatus::FAILED ), true ) ) {
			return ScanStatus::label( $scan->status );
		}

		foreach ( $stages as $stage ) {
			if ( 'active' === $stage['state'] ) {
				return (string) $stage['label'];
			}
		}

		return ScanStatus::label( $scan->status );
	}
}
