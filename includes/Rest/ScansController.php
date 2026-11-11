<?php
/**
 * Scans REST controller.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Rest;

use MediaFileFixer\Core\Capabilities;
use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Entities\Scan;
use MediaFileFixer\Database\Repositories\ScanRepository;
use MediaFileFixer\Queue\Budget;
use MediaFileFixer\Scanner\ActiveScanException;
use MediaFileFixer\Scanner\ScanPresenter;
use MediaFileFixer\Scanner\ScanScope;
use MediaFileFixer\Scanner\ScanService;
use MediaFileFixer\Scanner\ScanStatus;
use MediaFileFixer\Support\InvalidStateException;

defined( 'ABSPATH' ) || exit;

/**
 * Admin-only scan endpoints under `media-file-fixer/v1/scans`.
 *
 * All state changes go through ScanService. Repeated progress, run, pause and cancel requests are
 * safe; concurrent run requests never process the same batch twice (scan lease + job claims).
 */
final class ScansController extends Controller {

	/**
	 * Scan service.
	 *
	 * @var ScanService
	 */
	private $service;

	/**
	 * Scan repository.
	 *
	 * @var ScanRepository
	 */
	private $scans;

	/**
	 * Presenter.
	 *
	 * @var ScanPresenter
	 */
	private $presenter;

	/**
	 * Constructor.
	 *
	 * @param Capabilities   $capabilities Capability checks.
	 * @param ScanService    $service      Scan service.
	 * @param ScanRepository $scans        Scan repository.
	 * @param ScanPresenter  $presenter    Presenter.
	 */
	public function __construct( Capabilities $capabilities, ScanService $service, ScanRepository $scans, ScanPresenter $presenter ) {
		parent::__construct( $capabilities );

		$this->rest_base = 'scans';
		$this->service   = $service;
		$this->scans     = $scans;
		$this->presenter = $presenter;
	}

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$permission = array( $this, 'check_manage_permission' );
		$id_arg     = array(
			'id' => array(
				'type'              => 'integer',
				'minimum'           => 1,
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'start' ),
				'permission_callback' => $permission,
				'args'                => array(
					'sources' => array(
						'type'     => 'array',
						'required' => true,
						'minItems' => 1,
						'items'    => array(
							'type' => 'string',
							'enum' => array( ScanScope::SOURCE_POSTS, ScanScope::SOURCE_PAGES, ScanScope::SOURCE_MEDIA_LIBRARY ),
						),
					),
				),
			)
		);

		foreach ( array( 'active', 'latest' ) as $which ) {
			register_rest_route(
				$this->namespace,
				'/' . $this->rest_base . '/' . $which,
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_' . $which ),
					'permission_callback' => $permission,
				)
			);
		}

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_scan' ),
				'permission_callback' => $permission,
				'args'                => $id_arg,
			)
		);

		foreach ( array( 'run', 'pause', 'resume', 'cancel', 'restart' ) as $action ) {
			register_rest_route(
				$this->namespace,
				'/' . $this->rest_base . '/(?P<id>\d+)/' . $action,
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'action_' . $action ),
					'permission_callback' => $permission,
					'args'                => $id_arg,
				)
			);
		}
	}

	/**
	 * POST /scans — starts a scan and processes a short first batch.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function start( $request ) {
		return $this->guarded(
			function () use ( $request ) {
				$scope = ScanScope::from_sources( array_map( 'sanitize_key', (array) $request->get_param( 'sources' ) ) );
				$scan  = $this->service->start( $scope, get_current_user_id() );

				$result = $this->service->process( $scan->id, Budget::for_context( Budget::CONTEXT_REST )->limited( 3.0 ) );

				return new \WP_REST_Response( $this->payload( $result['scan'], $result['busy'] ), 201 );
			}
		);
	}

	/**
	 * GET /scans/active.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_active() {
		return $this->guarded(
			function () {
				$scan = $this->service->active();

				return rest_ensure_response( array( 'scan' => null === $scan ? null : $this->presenter->describe( $scan ) ) );
			}
		);
	}

	/**
	 * GET /scans/latest.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_latest() {
		return $this->guarded(
			function () {
				$recent = $this->scans->recent( 1 );

				return rest_ensure_response( array( 'scan' => empty( $recent ) ? null : $this->presenter->describe( $recent[0] ) ) );
			}
		);
	}

	/**
	 * GET /scans/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_scan( $request ) {
		return $this->with_scan(
			$request,
			function ( Scan $scan ) {
				return rest_ensure_response( $this->payload( $scan, false ) );
			}
		);
	}

	/**
	 * POST /scans/{id}/run — processes one short budget of batches.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function action_run( $request ) {
		return $this->with_scan(
			$request,
			function ( Scan $scan ) {
				$result = $this->service->process( $scan->id, Budget::for_context( Budget::CONTEXT_REST ) );

				return rest_ensure_response( $this->payload( $result['scan'], $result['busy'] ) );
			}
		);
	}

	/**
	 * POST /scans/{id}/pause.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function action_pause( $request ) {
		return $this->with_scan(
			$request,
			function ( Scan $scan ) {
				return $this->unless_finalizing(
					$scan,
					function () use ( $scan ) {
						return rest_ensure_response( $this->payload( $this->service->pause( $scan->id ), false ) );
					}
				);
			}
		);
	}

	/**
	 * POST /scans/{id}/resume.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function action_resume( $request ) {
		return $this->with_scan(
			$request,
			function ( Scan $scan ) {
				return rest_ensure_response( $this->payload( $this->service->resume( $scan->id ), false ) );
			}
		);
	}

	/**
	 * POST /scans/{id}/cancel.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function action_cancel( $request ) {
		return $this->with_scan(
			$request,
			function ( Scan $scan ) {
				return $this->unless_finalizing(
					$scan,
					function () use ( $scan ) {
						return rest_ensure_response( $this->payload( $this->service->cancel( $scan->id ), false ) );
					}
				);
			}
		);
	}

	/**
	 * Runs a pause/cancel operation, explaining a refusal caused by finalization (also when the scan
	 * entered finalization while the request was on its way).
	 *
	 * @param Scan     $scan      Scan loaded for the request.
	 * @param callable $operation Operation.
	 * @return \WP_REST_Response|\WP_Error
	 * @throws InvalidStateException When refused for another reason (mapped by guarded()).
	 */
	private function unless_finalizing( Scan $scan, callable $operation ) {
		try {
			return $operation();
		} catch ( InvalidStateException $exception ) {
			$current = $this->scans->find( $scan->id );

			if ( null !== $current && ScanStatus::FINALIZING === $current->status ) {
				return new \WP_Error(
					'media_file_fixer_scan_finalizing',
					__( 'The scan is finalizing its results and will finish in a moment. It can no longer be paused or cancelled.', 'media-file-fixer' ),
					array(
						'status' => 409,
						'scan'   => $this->presenter->describe( $current ),
					)
				);
			}

			throw $exception;
		}
	}

	/**
	 * POST /scans/{id}/restart — new scan with the same sources as a finished scan.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function action_restart( $request ) {
		return $this->with_scan(
			$request,
			function ( Scan $scan ) {
				$new    = $this->service->restart( $scan->id, get_current_user_id() );
				$result = $this->service->process( $new->id, Budget::for_context( Budget::CONTEXT_REST )->limited( 3.0 ) );

				return new \WP_REST_Response( $this->payload( $result['scan'], $result['busy'] ), 201 );
			}
		);
	}

	/**
	 * Response payload.
	 *
	 * @param Scan $scan Scan.
	 * @param bool $busy Whether another worker holds the scan lease.
	 * @return array<string, mixed>
	 */
	private function payload( Scan $scan, bool $busy ): array {
		return array(
			'scan' => $this->presenter->describe( $scan ),
			'busy' => $busy,
		);
	}

	/**
	 * Loads the scan from the route or returns 404.
	 *
	 * @param \WP_REST_Request $request  Request.
	 * @param callable         $callback Receives the Scan.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function with_scan( $request, callable $callback ) {
		return $this->guarded(
			function () use ( $request, $callback ) {
				$scan = $this->scans->find( (int) $request->get_param( 'id' ) );

				if ( null === $scan ) {
					return new \WP_Error( 'media_file_fixer_scan_not_found', __( 'Scan not found.', 'media-file-fixer' ), array( 'status' => 404 ) );
				}

				return $callback( $scan );
			}
		);
	}

	/**
	 * Maps domain exceptions to REST errors without leaking internals.
	 *
	 * @param callable $callback Operation.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function guarded( callable $callback ) {
		try {
			return $callback();
		} catch ( ActiveScanException $exception ) {
			$active = $exception->scan();

			return new \WP_Error(
				'media_file_fixer_scan_active',
				__( 'A media scan is already running.', 'media-file-fixer' ),
				array(
					'status' => 409,
					'scan'   => null === $active ? null : $this->presenter->describe( $active ),
				)
			);
		} catch ( InvalidStateException $exception ) {
			return new \WP_Error( 'media_file_fixer_scan_state', __( 'That action is not available for this scan right now.', 'media-file-fixer' ), array( 'status' => 409 ) );
		} catch ( \InvalidArgumentException $exception ) {
			return new \WP_Error( 'media_file_fixer_scan_invalid', __( 'Select at least one thing to scan.', 'media-file-fixer' ), array( 'status' => 400 ) );
		} catch ( DatabaseException $exception ) {
			return new \WP_Error( 'media_file_fixer_database', __( 'The scan could not be updated because of a database problem. Please try again.', 'media-file-fixer' ), array( 'status' => 500 ) );
		}
	}
}
