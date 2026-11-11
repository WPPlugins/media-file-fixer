<?php
/**
 * Settings REST controller.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Rest;

use MediaFileFixer\Core\Capabilities;
use MediaFileFixer\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * GET/POST `media-file-fixer/v1/settings`.
 */
final class SettingsController extends Controller {

	/**
	 * Settings repository.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Capabilities $capabilities Capability checks.
	 * @param Settings     $settings     Settings repository.
	 */
	public function __construct( Capabilities $capabilities, Settings $settings ) {
		parent::__construct( $capabilities );

		$this->rest_base = 'settings';
		$this->settings  = $settings;
	}

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'check_manage_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'check_manage_permission' ),
					'args'                => $this->get_endpoint_args_for_item_schema( \WP_REST_Server::EDITABLE ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Returns the settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_item( $request ) {
		unset( $request );

		return rest_ensure_response( $this->settings->all() );
	}

	/**
	 * Updates the settings. Only keys present in the request are changed.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function update_item( $request ) {
		$values = array();

		foreach ( array_keys( $this->settings->schema() ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$values[ $key ] = $request->get_param( $key );
			}
		}

		return rest_ensure_response( $this->settings->update( $values ) );
	}

	/**
	 * JSON schema derived from the settings schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->add_additional_fields_schema( $this->schema );
		}

		$properties = array();

		foreach ( $this->settings->schema() as $key => $definition ) {
			$properties[ $key ] = array(
				'type'        => $definition['type'],
				'description' => $definition['description'],
				'default'     => $definition['default'],
				'context'     => array( 'edit' ),
			);
		}

		$this->schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'media-file-fixer-settings',
			'type'       => 'object',
			'properties' => $properties,
		);

		return $this->add_additional_fields_schema( $this->schema );
	}
}
