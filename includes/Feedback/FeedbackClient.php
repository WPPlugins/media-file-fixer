<?php
/**
 * Sends one consented deactivation feedback submission to the Media File Fixer server.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Feedback;

use MediaFileFixer\Contracts\LoggerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * The only outbound request the free plugin makes to Media File Fixer's own server.
 *
 * It is made once, from the WordPress Plugins screen, after an administrator chose a reason **and**
 * ticked the consent box — never otherwise. It carries the reason, the text typed for "Other", and a
 * random token used only to stop a double click storing the same submission twice. No site address,
 * e-mail, user, licence or installation identifier is sent. There is no retry and no queue: a
 * submission that fails is dropped, and the plugin is deactivated anyway.
 */
final class FeedbackClient {

	/** Where feedback goes. Write-only: nothing reads feedback back over HTTP. */
	const ENDPOINT = 'https://api.mediafilefixer.com/api/v1/feedback/deactivation';

	/**
	 * Seconds the request may take. Deactivation waits for this at most.
	 *
	 * 5 since 1.0.2 (was 3): measured on a host whose PHP cURL spends 2 s on every DNS lookup, a normal
	 * submission took 2.7 s and two of nine consented ones were lost at 3 s. At 5 s a reply arriving
	 * within 4.8 s is received; anything slower still fails at exactly 5 s and deactivation goes ahead.
	 */
	const TIMEOUT = 5;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct( LoggerInterface $logger ) {
		$this->logger = $logger;
	}

	/**
	 * Sends a validated submission. True only when the server said it received it.
	 *
	 * @param string      $reason     A key of DeactivationFeedback::reasons().
	 * @param string|null $details    The "Other" explanation, or null.
	 * @param string      $submission 32 lowercase hex characters.
	 */
	public function send( string $reason, ?string $details, string $submission ): bool {
		$body = array(
			'reason'     => $reason,
			'submission' => $submission,
		);

		if ( null !== $details ) {
			$body['details'] = $details;
		}

		$response = wp_safe_remote_post(
			self::ENDPOINT,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'limit_response_size' => 4096,
				'headers'             => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'user-agent'          => 'MediaFileFixer/' . MEDIA_FILE_FIXER_VERSION . ' (deactivation feedback; +https://mediafilefixer.com/)',
				'body'                => (string) wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->logger->warning( 'Deactivation feedback could not be sent.', array( 'error' => $response->get_error_code() ) );

			return false;
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$type    = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		// Only the API's own answer counts. A challenge page, a proxy error or anything else is
		// "not received", whatever its status says.
		$received = 200 === $status
			&& 0 === strpos( $type, 'application/json' )
			&& is_array( $decoded )
			&& isset( $decoded['data']['received'] )
			&& true === $decoded['data']['received'];

		if ( ! $received ) {
			$this->logger->warning( 'Deactivation feedback was not accepted.', array( 'status' => $status ) );
		}

		return $received;
	}
}
