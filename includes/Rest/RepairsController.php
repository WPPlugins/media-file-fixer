<?php
/**
 * Repairs REST controller.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Rest;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Core\Capabilities;
use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Repositories\RepairRepository;
use MediaFileFixer\Repair\RepairAction;
use MediaFileFixer\Repair\RepairPresenter;
use MediaFileFixer\Repair\RepairRefusedException;
use MediaFileFixer\Repair\RollbackService;

defined( 'ABSPATH' ) || exit;

/**
 * Admin-only rollback endpoints under `media-file-fixer/v1/repairs`.
 *
 * `GET …/rollback` explains what undoing a repair would do and changes nothing; `POST …/rollback`
 * performs the confirmed rollback through Verify → Restore → Recheck → Log. A refusal (the content
 * changed since the repair, the repair cannot be undone, another repair is running) is a 409 with
 * a plain reason, and nothing on the site has been touched.
 */
final class RepairsController extends Controller {

	/**
	 * Repair history.
	 *
	 * @var RepairRepository
	 */
	private $repairs;

	/**
	 * Rollback pipeline.
	 *
	 * @var RollbackService
	 */
	private $rollback;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param Capabilities     $capabilities Capability checks.
	 * @param RepairRepository $repairs      Repair history.
	 * @param RollbackService  $rollback     Rollback pipeline.
	 * @param LoggerInterface  $logger       Logger.
	 */
	public function __construct( Capabilities $capabilities, RepairRepository $repairs, RollbackService $rollback, LoggerInterface $logger ) {
		parent::__construct( $capabilities );

		$this->rest_base = 'repairs';
		$this->repairs   = $repairs;
		$this->rollback  = $rollback;
		$this->logger    = $logger;
	}

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$permission = array( $this, 'check_manage_permission' );
		$args       = array(
			'id' => array(
				'type'              => 'integer',
				'minimum'           => 1,
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/rollback',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'rollback_preview' ),
					'permission_callback' => $permission,
					'args'                => $args,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rollback_run' ),
					'permission_callback' => $permission,
					'args'                => $args,
				),
			)
		);
	}

	/**
	 * GET /repairs/{id}/rollback — what undoing this repair would do. Changes nothing.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rollback_preview( $request ) {
		try {
			$repair = $this->repairs->find( (int) $request['id'] );

			if ( null === $repair ) {
				return $this->not_found();
			}

			$plan = $this->rollback->preview( $repair );

			return rest_ensure_response(
				array(
					'plan'      => RepairPresenter::plan( $plan, RepairAction::label( RepairAction::ROLLBACK ) ),
					'supported' => $this->rollback->supports( $repair ),
					'repair'    => RepairPresenter::history_row( $repair ),
				)
			);
		} catch ( DatabaseException $exception ) {
			$this->logger->error( 'Rollback preview failed.', array( 'repair_id' => (int) $request['id'] ) );

			return new \WP_Error(
				'media_file_fixer_database',
				__( 'Undoing this repair could not be prepared.', 'media-file-fixer' ),
				array( 'status' => 500 )
			);
		}//end try
	}

	/**
	 * POST /repairs/{id}/rollback — performs the confirmed rollback.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rollback_run( $request ) {
		$id = (int) $request['id'];

		try {
			$repair = $this->repairs->find( $id );

			if ( null === $repair ) {
				return $this->not_found();
			}

			$outcome = $this->rollback->undo( $repair, get_current_user_id() );
			$after   = $this->repairs->find( $id ) ?? $repair;

			return rest_ensure_response(
				array(
					'outcome' => RepairPresenter::outcome( $outcome ),
					'repair'  => RepairPresenter::history_row( $after ),
				)
			);
		} catch ( RepairRefusedException $exception ) {
			// Nothing was changed; the message explains why.
			return new \WP_Error( 'media_file_fixer_rollback_refused', $exception->getMessage(), array( 'status' => 409 ) );
		} catch ( DatabaseException $exception ) {
			$this->logger->error( 'Rollback failed.', array( 'repair_id' => $id ) );

			return new \WP_Error(
				'media_file_fixer_database',
				__( 'Undoing this repair could not be recorded, so nothing was changed.', 'media-file-fixer' ),
				array( 'status' => 500 )
			);
		}//end try
	}

	/**
	 * The "repair not found" error.
	 *
	 * @return \WP_Error
	 */
	private function not_found(): \WP_Error {
		return new \WP_Error(
			'media_file_fixer_repair_not_found',
			__( 'This repair is not in your history.', 'media-file-fixer' ),
			array( 'status' => 404 )
		);
	}
}
