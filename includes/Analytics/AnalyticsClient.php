<?php
/**
 * The HTTP calls behind optional installation analytics.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Analytics;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to Media File Fixer's own analytics routes, and only after an administrator opted in.
 *
 * One short request per call, no redirects, small replies, no retry and no queue: a call that fails
 * is simply tried again at the next daily check-in. Only the API's own JSON answer counts as an answer.
 */
class AnalyticsClient {

	/** Where analytics go. */
	const BASE = 'https://api.mediafilefixer.com/api/v1/analytics/';

	/** Seconds a background call (registration, check-in, deletion) may take. */
	const TIMEOUT = 5;

	/** Seconds an activation or deactivation report may take: someone is waiting for that screen. */
	const EVENT_TIMEOUT = 3;

	/**
	 * Sends one call.
	 *
	 * @param string               $route   `register`, `checkin`, `event` or `delete`.
	 * @param array<string, mixed> $body    The documented fields only.
	 * @param string|null          $secret  The installation's secret (every route but `register`).
	 * @param int                  $timeout Seconds.
	 * @return array{status: int, data: array<string, mixed>|null}
	 */
	public function call( string $route, array $body, ?string $secret, int $timeout = self::TIMEOUT ): array {
		$headers = array(
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
		);

		if ( null !== $secret ) {
			$headers['Authorization'] = 'Bearer ' . $secret;
		}

		$response = wp_safe_remote_post(
			self::BASE . $route,
			array(
				'timeout'             => $timeout,
				'redirection'         => 0,
				'limit_response_size' => 4096,
				'headers'             => $headers,
				'user-agent'          => 'MediaFileFixer/' . MEDIA_FILE_FIXER_VERSION . ' (installation analytics; +https://mediafilefixer.com/)',
				'body'                => (string) wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'status' => 0,
				'data'   => null,
			);
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$type    = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		// A challenge page, a proxy error or anything that is not the API's JSON is no answer at all.
		if ( 0 !== strpos( $type, 'application/json' ) || ! is_array( $decoded ) ) {
			return array(
				'status' => 0,
				'data'   => null,
			);
		}

		return array(
			'status' => $status,
			'data'   => $decoded,
		);
	}
}
