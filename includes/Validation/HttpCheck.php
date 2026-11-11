<?php
/**
 * Outcome of a safe external HTTP check.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Validation;

defined( 'ABSPATH' ) || exit;

/**
 * Facts about one external URL check (no response body is kept).
 */
final class HttpCheck {

	const RESPONSE = 'response';
	const ERROR    = 'error';
	const BLOCKED  = 'blocked';

	/**
	 * RESPONSE, ERROR or BLOCKED.
	 *
	 * @var string
	 */
	public $outcome;

	/**
	 * Final HTTP status (RESPONSE outcomes and too_many_redirects), or null.
	 *
	 * @var int|null
	 */
	public $status = null;

	/**
	 * Error or block code: timeout, dns_unresolvable, connection_failed, tls_error, request_failed,
	 * too_many_redirects, invalid_redirect, deadline, blocked_scheme, blocked_port, blocked_address,
	 * blocked_credentials, invalid_url.
	 *
	 * @var string
	 */
	public $code = '';

	/**
	 * Last method used (HEAD or GET).
	 *
	 * @var string
	 */
	public $method = 'HEAD';

	/**
	 * HEAD status when a GET fallback was used.
	 *
	 * @var int|null
	 */
	public $head_status = null;

	/**
	 * Whether the result comes from the GET fallback.
	 *
	 * @var bool
	 */
	public $fallback = false;

	/**
	 * Redirect targets followed, in order.
	 *
	 * @var string[]
	 */
	public $redirects = array();

	/**
	 * Response Content-Type (lowercase media type without parameters), or ''.
	 *
	 * @var string
	 */
	public $content_type = '';

	/**
	 * Constructor.
	 *
	 * @param string   $outcome Outcome.
	 * @param string   $code    Error/block code.
	 * @param int|null $status  HTTP status.
	 */
	public function __construct( string $outcome, string $code = '', ?int $status = null ) {
		$this->outcome = $outcome;
		$this->code    = $code;
		$this->status  = $status;
	}

	/**
	 * Evidence array stored with the resource validation (no URLs with credentials, no bodies).
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'outcome'      => $this->outcome,
			'code'         => $this->code,
			'status'       => $this->status,
			'method'       => $this->method,
			'head_status'  => $this->head_status,
			'fallback'     => $this->fallback,
			'redirects'    => count( $this->redirects ),
			'final_host'   => empty( $this->redirects ) ? null : (string) wp_parse_url( (string) end( $this->redirects ), PHP_URL_HOST ),
			'content_type' => $this->content_type,
		);
	}
}
