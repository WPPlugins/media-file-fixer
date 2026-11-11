<?php
/**
 * Issues REST controller.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Rest;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Core\Capabilities;
use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Entities\Issue;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Database\Repositories\ReferenceRepository;
use MediaFileFixer\Database\Repositories\RepairRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Diagnosis\IssuePresenter;
use MediaFileFixer\Repair\RepairAction;
use MediaFileFixer\Repair\RepairPresenter;
use MediaFileFixer\Repair\RepairRequest;
use MediaFileFixer\Repair\RepairRefusedException;
use MediaFileFixer\Repair\RepairService;
use MediaFileFixer\Support\InvalidStateException;
use MediaFileFixer\Validation\ResourceRecheck;

defined( 'ABSPATH' ) || exit;

/**
 * Admin-only issue actions under `media-file-fixer/v1/issues`.
 *
 * Repeatable actions on one issue: re-check the file, ignore an issue and restore an ignored issue —
 * none of which change content or files — plus the repair endpoints: `GET …/repair` explains what a
 * repair would do (changing nothing) and `POST …/repair` runs the confirmed repair through the
 * Analyze → Preview → Snapshot → Repair → Verify → Log pipeline.
 */
final class IssuesController extends Controller {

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
	 * Re-check service.
	 *
	 * @var ResourceRecheck
	 */
	private $recheck;

	/**
	 * Repairs.
	 *
	 * @var RepairService
	 */
	private $repairs;

	/**
	 * Repair history.
	 *
	 * @var RepairRepository
	 */
	private $history;

	/**
	 * Usage locations.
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
	 * @param Capabilities        $capabilities Capability checks.
	 * @param IssueRepository     $issues       Issues.
	 * @param ResourceRepository  $resources    Resources.
	 * @param ResourceRecheck     $recheck      Re-check service.
	 * @param RepairService       $repairs      Repair pipeline.
	 * @param RepairRepository    $history      Repair history.
	 * @param ReferenceRepository $references   Usage locations.
	 * @param LoggerInterface     $logger       Logger.
	 */
	public function __construct(
		Capabilities $capabilities,
		IssueRepository $issues,
		ResourceRepository $resources,
		ResourceRecheck $recheck,
		RepairService $repairs,
		RepairRepository $history,
		ReferenceRepository $references,
		LoggerInterface $logger
	) {
		parent::__construct( $capabilities );

		$this->rest_base  = 'issues';
		$this->issues     = $issues;
		$this->resources  = $resources;
		$this->recheck    = $recheck;
		$this->repairs    = $repairs;
		$this->history    = $history;
		$this->references = $references;
		$this->logger     = $logger;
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

		foreach ( array( 'recheck', 'ignore', 'restore' ) as $action ) {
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

		$repair_args = array_merge(
			$id_arg,
			array(
				'action'        => array(
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_key',
				),
				'reference_id'  => array(
					'type'              => 'integer',
					'required'          => false,
					'sanitize_callback' => 'absint',
				),
				'attachment_id' => array(
					'type'              => 'integer',
					'required'          => false,
					'sanitize_callback' => 'absint',
				),
				'url'           => array(
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'esc_url_raw',
				),
				'source'        => array(
					'type'              => 'string',
					'required'          => false,
					'sanitize_callback' => 'sanitize_key',
				),
				'all_locations' => array(
					'type'     => 'boolean',
					'required' => false,
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/repair',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'repair_preview' ),
					'permission_callback' => $permission,
					'args'                => $repair_args,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'repair_run' ),
					'permission_callback' => $permission,
					'args'                => $repair_args,
				),
			)
		);
	}

	/**
	 * GET /issues/{id}/repair — what a repair would do. Changes nothing.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function repair_preview( $request ) {
		try {
			$issue = $this->issues->find( (int) $request['id'] );

			if ( null === $issue ) {
				return $this->not_found();
			}

			$request = RepairRequest::from_params( (array) $request->get_params() );
			$plan    = $this->repairs->preview( $issue, $request );

			return rest_ensure_response(
				array(
					'plan'    => RepairPresenter::plan( $plan, null === $plan ? '' : RepairAction::label( $plan->action ) ),
					'options' => RepairPresenter::options( $this->repairs->actions_for( $issue ), $this->usages_of( $issue ) ),
				)
			);
		} catch ( DatabaseException $exception ) {
			$this->logger->error( 'Repair preview failed.', array( 'issue_id' => (int) $request['id'] ) );

			return new \WP_Error(
				'media_file_fixer_database',
				__( 'The repair could not be prepared.', 'media-file-fixer' ),
				array( 'status' => 500 )
			);
		}//end try
	}

	/**
	 * POST /issues/{id}/repair — runs the confirmed repair.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function repair_run( $request ) {
		$id = (int) $request['id'];

		try {
			$issue = $this->issues->find( $id );

			if ( null === $issue ) {
				return $this->not_found();
			}

			$outcome = $this->repairs->run( $issue, get_current_user_id(), RepairRequest::from_params( (array) $request->get_params() ) );
			$after   = $this->issues->find( $id ) ?? $issue;
			$media   = $this->resources->find( $after->resource_id );

			return rest_ensure_response(
				array(
					'issue'   => IssuePresenter::describe( $after, $media ),
					'outcome' => RepairPresenter::outcome( $outcome ),
					// The repaired location is no longer a usage, so the chooser must be rebuilt from
					// what is left; otherwise the next repair is aimed at a place that is already fixed.
					'options' => RepairPresenter::options( $this->repairs->actions_for( $after ), $this->usages_of( $after ) ),
					'usage'   => $this->usage_summary( (int) $after->resource_id ),
					'history' => array_map( array( RepairPresenter::class, 'history_row' ), $this->repairs_for( $after->resource_id ) ),
				)
			);
		} catch ( RepairRefusedException $exception ) {
			// Nothing was changed; the message explains why.
			return new \WP_Error( 'media_file_fixer_repair_refused', $exception->getMessage(), array( 'status' => 409 ) );
		} catch ( DatabaseException $exception ) {
			$this->logger->error( 'Repair failed.', array( 'issue_id' => $id ) );

			return new \WP_Error(
				'media_file_fixer_database',
				__( 'The repair could not be recorded, so it was not started.', 'media-file-fixer' ),
				array( 'status' => 500 )
			);
		}//end try
	}

	/**
	 * How many places still use a file, and the tab label that says so.
	 *
	 * The label is built here rather than in JavaScript so the plural and the number formatting stay
	 * translatable in PHP, exactly as the rendered page builds them.
	 *
	 * @param int $resource_id Resource ID.
	 * @return array{total: int, tab_label: string}
	 */
	private function usage_summary( int $resource_id ): array {
		$total = $this->references->count_for_resource( $resource_id );

		return array(
			'total'     => $total,
			/* translators: %s: Number of usage locations. */
			'tab_label' => sprintf( __( 'Usage Locations (%s)', 'media-file-fixer' ), number_format_i18n( $total ) ),
		);
	}

	/**
	 * The usage locations a repair can be pointed at.
	 *
	 * @param \MediaFileFixer\Database\Entities\Issue $issue Issue.
	 * @return \MediaFileFixer\Database\Entities\Reference[]
	 */
	private function usages_of( $issue ): array {
		return $this->references->for_resource( (int) $issue->resource_id, 50, 0, true, \MediaFileFixer\Usage\ReferenceType::USAGE );
	}

	/**
	 * Repair history of a resource.
	 *
	 * @param int $resource_id Resource ID.
	 * @return \MediaFileFixer\Database\Entities\Repair[]
	 */
	private function repairs_for( int $resource_id ): array {
		return $this->history->for_resource( $resource_id, 10 );
	}

	/**
	 * The "issue not found" error.
	 *
	 * @return \WP_Error
	 */
	private function not_found(): \WP_Error {
		return new \WP_Error(
			'media_file_fixer_issue_not_found',
			__( 'This issue could not be found.', 'media-file-fixer' ),
			array( 'status' => 404 )
		);
	}

	/**
	 * POST /issues/{id}/recheck — validates the file again and updates its issues.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function action_recheck( $request ) {
		return $this->respond(
			(int) $request['id'],
			function ( Issue $issue ) {
				$media = $this->resources->find( $issue->resource_id );

				if ( null === $media ) {
					return new \WP_Error(
						'media_file_fixer_issue_not_found',
						__( 'This issue could not be found.', 'media-file-fixer' ),
						array( 'status' => 404 )
					);
				}

				$this->recheck->check( $media );

				// The re-check may have resolved the issue, so the row is read again.
				return $this->issues->find( $issue->id );
			}
		);
	}

	/**
	 * POST /issues/{id}/ignore — keeps the issue but stops counting it as open.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function action_ignore( $request ) {
		return $this->respond(
			(int) $request['id'],
			function ( Issue $issue ) {
				return $this->issues->ignore( $issue->id, get_current_user_id() );
			}
		);
	}

	/**
	 * POST /issues/{id}/restore — puts an ignored issue back in the open list.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function action_restore( $request ) {
		return $this->respond(
			(int) $request['id'],
			function ( Issue $issue ) {
				return $this->issues->unignore( $issue->id );
			}
		);
	}

	/**
	 * Loads the issue, runs an action on it and returns the refreshed issue.
	 *
	 * @param int      $id     Issue ID.
	 * @param callable $action Receives the Issue, returns an Issue or a WP_Error.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function respond( int $id, callable $action ) {
		try {
			$issue = $this->issues->find( $id );

			if ( null === $issue ) {
				return $this->not_found();
			}

			$result = $action( $issue );

			if ( $result instanceof \WP_Error ) {
				return $result;
			}

			$media = null === $result ? null : $this->resources->find( $result->resource_id );

			return rest_ensure_response( array( 'issue' => IssuePresenter::describe( $result ?? $issue, $media ) ) );
		} catch ( InvalidStateException $exception ) {
			// Another tab already changed this issue; the client refreshes and shows the current state.
			return new \WP_Error(
				'media_file_fixer_issue_state',
				__( 'This issue has already changed. Reload the page to see its current state.', 'media-file-fixer' ),
				array( 'status' => 409 )
			);
		} catch ( DatabaseException $exception ) {
			$this->logger->error( 'Issue action failed.', array( 'issue_id' => $id ) );

			return new \WP_Error(
				'media_file_fixer_database',
				__( 'The issue could not be updated.', 'media-file-fixer' ),
				array( 'status' => 500 )
			);
		} catch ( \Throwable $exception ) {
			$this->logger->error(
				'Issue action failed.',
				array(
					'issue_id'  => $id,
					'exception' => get_class( $exception ),
				)
			);

			return new \WP_Error(
				'media_file_fixer_issue_action_failed',
				__( 'The issue could not be updated.', 'media-file-fixer' ),
				array( 'status' => 500 )
			);
		}//end try
	}
}
