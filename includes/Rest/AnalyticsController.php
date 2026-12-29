<?php
/**
 * REST: deleting this installation's analytics record.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Rest;

use MediaFileFixer\Analytics\InstallationAnalytics;
use MediaFileFixer\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * `POST media-file-fixer/v1/analytics/delete` — asks Media File Fixer to delete the installation
 * analytics already sent from this site. Administrators only (capability + REST nonce). The one request
 * it makes is the deletion itself, and it is made only when this route is called.
 */
final class AnalyticsController extends Controller {

	/**
	 * Analytics service.
	 *
	 * @var InstallationAnalytics
	 */
	private $analytics;

	/**
	 * Constructor.
	 *
	 * @param Capabilities          $capabilities Capability checks.
	 * @param InstallationAnalytics $analytics    Analytics service.
	 */
	public function __construct( Capabilities $capabilities, InstallationAnalytics $analytics ) {
		parent::__construct( $capabilities );

		$this->rest_base = 'analytics';
		$this->analytics = $analytics;
	}

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/delete',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'delete_record' ),
					'permission_callback' => array( $this, 'check_manage_permission' ),
				),
			)
		);
	}

	/**
	 * Sends the deletion request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_record( $request ) {
		unset( $request );

		$result = $this->analytics->delete();

		if ( 'failed' === $result ) {
			return new \WP_Error( 'media_file_fixer_analytics_delete_failed', __( 'The deletion request could not reach Media File Fixer. Nothing was deleted yet — please try again in a moment.', 'media-file-fixer' ), array( 'status' => 503 ) );
		}

		return rest_ensure_response(
			array(
				'result'  => $result,
				'message' => 'deleted' === $result
					? __( 'The installation analytics sent from this site have been deleted.', 'media-file-fixer' )
					: __( 'No installation analytics from this site are on record.', 'media-file-fixer' ),
			)
		);
	}
}
