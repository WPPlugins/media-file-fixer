<?php
/**
 * Issue detection produced by diagnosis.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Diagnosis;

defined( 'ABSPATH' ) || exit;

/**
 * One detected problem for a resource, validated against the central vocabularies.
 */
final class IssueDetection {

	/**
	 * IssueTypes key.
	 *
	 * @var string
	 */
	public $issue_type;

	/**
	 * Severity value.
	 *
	 * @var string
	 */
	public $severity;

	/**
	 * Specific cause code (e.g. http_404).
	 *
	 * @var string
	 */
	public $cause_code;

	/**
	 * Evidence.
	 *
	 * @var array<string, mixed>
	 */
	public $details;

	/**
	 * Whether a repair is available.
	 *
	 * @var bool
	 */
	public $is_repairable;

	/**
	 * Constructor.
	 *
	 * @param string               $issue_type    IssueTypes key.
	 * @param string|null          $severity      Severity (null = type default).
	 * @param string               $cause_code    Cause code.
	 * @param array<string, mixed> $details       Evidence.
	 * @param bool                 $is_repairable Repair available.
	 * @throws \InvalidArgumentException For unknown types, severities or malformed cause codes.
	 */
	public function __construct( string $issue_type, ?string $severity = null, string $cause_code = '', array $details = array(), bool $is_repairable = false ) {
		$type = IssueTypes::get( $issue_type );

		if ( null === $type ) {
			throw new \InvalidArgumentException( 'Unknown issue type.' );
		}

		$severity = $severity ?? $type['severity'];

		if ( null === Severity::get( $severity ) ) {
			throw new \InvalidArgumentException( 'Unknown severity.' );
		}

		if ( '' !== $cause_code && ! preg_match( '/^[a-z0-9_]{1,64}$/', $cause_code ) ) {
			throw new \InvalidArgumentException( 'Invalid cause code.' );
		}

		$this->issue_type    = $issue_type;
		$this->severity      = $severity;
		$this->cause_code    = $cause_code;
		$this->details       = $details;
		$this->is_repairable = $is_repairable;
	}
}
