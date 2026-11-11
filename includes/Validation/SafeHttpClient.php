<?php
/**
 * SSRF-safe HTTP client for external media checks.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Validation;

defined( 'ABSPATH' ) || exit;

/**
 * Checks whether an external URL loads, without downloading it and without reaching internal hosts.
 *
 * - http/https only, default ports only (80, 443, 8080; filter `media_file_fixer_external_ports`),
 *   URLs with credentials refused.
 * - Every hop's host is resolved first; all resolved addresses must be public (IpRules), otherwise
 *   the request is never sent. With the cURL transport the vetted address is pinned
 *   (CURLOPT_RESOLVE) so DNS cannot change between the check and the connection.
 * - Redirects are followed manually (redirection = 0), at most MAX_REDIRECTS, and every target is
 *   vetted again; non-http(s) targets are refused.
 * - HEAD first; GET fallback (Range: bytes=0-1023, response capped at 1 KB) only when HEAD was
 *   answered with an error status or failed for a reason other than timeout/DNS/blocking.
 * - Strict per-request timeout and an overall deadline per URL; TLS verification on.
 */
class SafeHttpClient {

	const MAX_REDIRECTS = 3;

	const DEFAULT_TIMEOUT = 4;

	const GET_BYTES = 1024;

	/**
	 * Resolver.
	 *
	 * @var HostResolverInterface
	 */
	private $resolver;

	/**
	 * Per-request timeout (seconds).
	 *
	 * @var float
	 */
	private $timeout;

	/**
	 * Constructor.
	 *
	 * @param HostResolverInterface $resolver Resolver.
	 * @param float                 $timeout  Per-request timeout in seconds.
	 */
	public function __construct( HostResolverInterface $resolver, float $timeout = self::DEFAULT_TIMEOUT ) {
		$this->resolver = $resolver;
		$this->timeout  = max( 1.0, min( 15.0, $timeout ) );
	}

	/**
	 * Checks a URL.
	 *
	 * @param string $url        Absolute http(s) URL.
	 * @param float  $time_limit Overall seconds allowed for this URL (HEAD, redirects and fallback).
	 * @return HttpCheck
	 */
	public function check( string $url, float $time_limit = 10.0 ): HttpCheck {
		$deadline = microtime( true ) + max( 1.0, $time_limit );
		$head     = $this->follow( 'HEAD', $url, $deadline );

		if ( HttpCheck::BLOCKED === $head->outcome ) {
			return $head;
		}

		if ( HttpCheck::RESPONSE === $head->outcome && $head->status < 400 ) {
			return $head;
		}

		if ( HttpCheck::ERROR === $head->outcome && in_array( $head->code, array( 'timeout', 'dns_unresolvable', 'too_many_redirects', 'invalid_redirect', 'deadline' ), true ) ) {
			return $head;
		}

		// HEAD answered with an error status (many servers mishandle HEAD) or failed oddly: confirm with a tiny GET.
		$get = $this->follow( 'GET', $url, $deadline );

		if ( HttpCheck::ERROR === $get->outcome && 'deadline' === $get->code ) {
			return $head;
		}

		$get->fallback    = true;
		$get->head_status = $head->status;

		return $get;
	}

	/**
	 * Performs one method, following redirects manually.
	 *
	 * @param string $method   HEAD or GET.
	 * @param string $url      URL.
	 * @param float  $deadline Absolute deadline (microtime).
	 * @return HttpCheck
	 */
	private function follow( string $method, string $url, float $deadline ): HttpCheck {
		$current   = $url;
		$redirects = array();

		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			$target = $this->vet( $current );

			if ( is_string( $target ) ) {
				$check = new HttpCheck( 0 === strpos( $target, 'blocked_' ) ? HttpCheck::BLOCKED : HttpCheck::ERROR, $target );

				return $this->finish( $check, $method, $redirects );
			}

			$remaining = $deadline - microtime( true );

			if ( $remaining < 0.5 ) {
				return $this->finish( new HttpCheck( HttpCheck::ERROR, 'deadline' ), $method, $redirects );
			}

			$response = $this->send( $method, $current, $target, min( $this->timeout, $remaining ) );

			if ( is_wp_error( $response ) ) {
				$code = self::classify_error( $response );

				return $this->finish( new HttpCheck( 0 === strpos( $code, 'blocked_' ) ? HttpCheck::BLOCKED : HttpCheck::ERROR, $code ), $method, $redirects );
			}

			$status   = (int) wp_remote_retrieve_response_code( $response );
			$location = (string) wp_remote_retrieve_header( $response, 'location' );

			if ( $status >= 300 && $status < 400 && '' !== $location ) {
				if ( $hop >= self::MAX_REDIRECTS ) {
					return $this->finish( new HttpCheck( HttpCheck::ERROR, 'too_many_redirects', $status ), $method, $redirects );
				}

				$next = \WP_Http::make_absolute_url( $location, $current );

				if ( ! in_array( strtolower( (string) wp_parse_url( $next, PHP_URL_SCHEME ) ), array( 'http', 'https' ), true ) ) {
					return $this->finish( new HttpCheck( HttpCheck::BLOCKED, 'blocked_scheme', $status ), $method, $redirects );
				}

				$redirects[] = $next;
				$current     = $next;
				continue;
			}

			$check               = new HttpCheck( HttpCheck::RESPONSE, '', $status );
			$check->content_type = strtolower( trim( explode( ';', (string) wp_remote_retrieve_header( $response, 'content-type' ) )[0] ) );

			return $this->finish( $check, $method, $redirects );
		}//end for

		return $this->finish( new HttpCheck( HttpCheck::ERROR, 'too_many_redirects' ), $method, $redirects );
	}

	/**
	 * Adds method and redirect facts.
	 *
	 * @param HttpCheck $check     Check.
	 * @param string    $method    Method.
	 * @param string[]  $redirects Redirects followed.
	 * @return HttpCheck
	 */
	private function finish( HttpCheck $check, string $method, array $redirects ): HttpCheck {
		$check->method    = $method;
		$check->redirects = $redirects;

		return $check;
	}

	/**
	 * Validates a URL target and resolves it to a public address.
	 *
	 * @param string $url URL.
	 * @return array{host: string, port: int, ip: string}|string Target, or an error/block code.
	 */
	public function vet( string $url ) {
		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return 'invalid_url';
		}

		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return 'blocked_scheme';
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return 'blocked_credentials';
		}

		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );

		/**
		 * Filters the ports external media checks may connect to.
		 *
		 * @since 0.3.0
		 *
		 * @param int[] $ports Allowed ports.
		 */
		$ports = array_map( 'intval', (array) apply_filters( 'media_file_fixer_external_ports', array( 80, 443, 8080 ) ) );

		if ( ! in_array( $port, $ports, true ) ) {
			return 'blocked_port';
		}

		$host      = strtolower( trim( (string) $parts['host'], '[]' ) );
		$addresses = $this->resolver->resolve( $host );

		if ( empty( $addresses ) ) {
			return 'dns_unresolvable';
		}

		foreach ( $addresses as $address ) {
			if ( ! IpRules::is_public( (string) $address ) ) {
				return 'blocked_address';
			}
		}

		return array(
			'host' => $host,
			'port' => $port,
			'ip'   => (string) $addresses[0],
		);
	}

	/**
	 * Sends one request without following redirects.
	 *
	 * @param string                                     $method  HEAD or GET.
	 * @param string                                     $url     URL.
	 * @param array{host: string, port: int, ip: string} $target  Vetted target.
	 * @param float                                      $timeout Timeout.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function send( string $method, string $url, array $target, float $timeout ) {
		$args = array(
			'method'              => $method,
			'timeout'             => $timeout,
			'redirection'         => 0,
			'httpversion'         => '1.1',
			'sslverify'           => true,
			'reject_unsafe_urls'  => true,
			'blocking'            => true,
			'decompress'          => false,
			'user-agent'          => 'MediaFileFixer/' . ( defined( 'MEDIA_FILE_FIXER_VERSION' ) ? MEDIA_FILE_FIXER_VERSION : '0' ) . ' (media link check; +https://mediafilefixer.com/)',
			'headers'             => array( 'Accept' => '*/*' ),
			'limit_response_size' => self::GET_BYTES,
		);

		if ( 'GET' === $method ) {
			$args['headers']['Range'] = 'bytes=0-' . ( self::GET_BYTES - 1 );
		}

		$pin = static function ( $handle, $parsed_args, $request_url ) use ( $url, $target ) {
			unset( $parsed_args );

			if ( $request_url === $url && defined( 'CURLOPT_RESOLVE' ) ) {
				$address = false !== strpos( $target['ip'], ':' ) ? '[' . $target['ip'] . ']' : $target['ip'];
				curl_setopt( $handle, CURLOPT_RESOLVE, array( $target['host'] . ':' . $target['port'] . ':' . $address ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Pins the vetted address on the WordPress-managed cURL handle.
			}
		};

		add_action( 'http_api_curl', $pin, 10, 3 );

		try {
			return wp_remote_request( $url, $args );
		} finally {
			remove_action( 'http_api_curl', $pin, 10 );
		}
	}

	/**
	 * Maps a transport error to a stable code (message text is never stored).
	 *
	 * @param \WP_Error $error Error.
	 * @return string
	 */
	public static function classify_error( \WP_Error $error ): string {
		$message = strtolower( $error->get_error_message() );

		if ( preg_match( '/timed out|timeout|curl error 28/', $message ) ) {
			return 'timeout';
		}

		if ( preg_match( '/could not resolve|curl error 6\b|getaddrinfo|name resolution|no such host/', $message ) ) {
			return 'dns_unresolvable';
		}

		if ( preg_match( '/ssl|certificate|curl error (35|51|58|60)\b/', $message ) ) {
			return 'tls_error';
		}

		if ( false !== strpos( $message, 'a valid url was not provided' ) ) {
			// WordPress's own unsafe-URL guard refused the request.
			return 'blocked_unsafe_url';
		}

		if ( preg_match( '/connection refused|failed to connect|couldn\'t connect|curl error 7\b/', $message ) ) {
			return 'connection_failed';
		}

		return 'request_failed';
	}
}
