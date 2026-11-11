<?php
/**
 * Base REST controller.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Rest;

use MediaFileFixer\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Shared behaviour for Media File Fixer REST controllers.
 *
 * Every route must use a real permission callback; anonymous access is never allowed.
 * Authentication for the admin app is WordPress cookie auth + the `wp_rest` nonce, which
 * `wp.apiFetch` sends automatically.
 */
abstract class Controller extends \WP_REST_Controller {

	/**
	 * REST namespace for the Free plugin.
	 */
	const REST_NAMESPACE = 'media-file-fixer/v1';

	/**
	 * Capability checks.
	 *
	 * @var Capabilities
	 */
	protected $capabilities;

	/**
	 * Constructor.
	 *
	 * @param Capabilities $capabilities Capability checks.
	 */
	public function __construct( Capabilities $capabilities ) {
		$this->namespace    = self::REST_NAMESPACE;
		$this->capabilities = $capabilities;
	}

	/**
	 * Permission callback for routes that require the Media File Fixer capability.
	 *
	 * @return true|\WP_Error
	 */
	public function check_manage_permission() {
		if ( $this->capabilities->current_user_can_manage() ) {
			return true;
		}

		return new \WP_Error(
			'media_file_fixer_forbidden',
			__( 'Sorry, you are not allowed to manage Media File Fixer.', 'media-file-fixer' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
