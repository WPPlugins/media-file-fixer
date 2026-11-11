<?php
/**
 * Facts produced by validating one resource.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Validation;

defined( 'ABSPATH' ) || exit;

/**
 * Validation = facts only (does the attachment exist, does the file exist, what did the server answer).
 * Classification into health and issues is Diagnosis\Diagnoser's job.
 */
final class ValidationResult {

	const CHECKED   = 'checked';
	const UNCHECKED = 'unchecked';

	const KIND_LOCAL_FILE = 'local_file';
	const KIND_ATTACHMENT = 'attachment';
	const KIND_EXTERNAL   = 'external';

	/**
	 * CHECKED or UNCHECKED.
	 *
	 * @var string
	 */
	public $state;

	/**
	 * KIND_* value.
	 *
	 * @var string
	 */
	public $kind;

	/**
	 * Why the resource was not checked (UNCHECKED only).
	 *
	 * @var string
	 */
	public $reason;

	/**
	 * Evidence (JSON-serializable scalars and arrays; never file contents or response bodies).
	 *
	 * @var array<string, mixed>
	 */
	public $facts;

	/**
	 * Final HTTP status of an external check.
	 *
	 * @var int|null
	 */
	public $http_status;

	/**
	 * Constructor.
	 *
	 * @param string               $state       State.
	 * @param string               $kind        Kind.
	 * @param array<string, mixed> $facts       Facts.
	 * @param string               $reason      Unchecked reason.
	 * @param int|null             $http_status HTTP status.
	 */
	public function __construct( string $state, string $kind, array $facts = array(), string $reason = '', ?int $http_status = null ) {
		$this->state       = $state;
		$this->kind        = $kind;
		$this->facts       = $facts;
		$this->reason      = $reason;
		$this->http_status = $http_status;
	}

	/**
	 * A checked result.
	 *
	 * @param string               $kind        Kind.
	 * @param array<string, mixed> $facts       Facts.
	 * @param int|null             $http_status HTTP status.
	 * @return self
	 */
	public static function checked( string $kind, array $facts, ?int $http_status = null ): self {
		return new self( self::CHECKED, $kind, $facts, '', $http_status );
	}

	/**
	 * An unchecked result.
	 *
	 * @param string               $kind   Kind.
	 * @param string               $reason Reason code.
	 * @param array<string, mixed> $facts  Facts gathered anyway.
	 * @return self
	 */
	public static function unchecked( string $kind, string $reason, array $facts = array() ): self {
		return new self( self::UNCHECKED, $kind, $facts, $reason );
	}

	/**
	 * A fact.
	 *
	 * @param string $key     Key.
	 * @param mixed  $fallback Value when absent.
	 * @return mixed
	 */
	public function fact( string $key, $fallback = null ) {
		return array_key_exists( $key, $this->facts ) ? $this->facts[ $key ] : $fallback;
	}

	/**
	 * Whether the resource was checked.
	 *
	 * @return bool
	 */
	public function is_checked(): bool {
		return self::CHECKED === $this->state;
	}

	/**
	 * Evidence stored in `resources.validation`.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array_merge(
			array(
				'state'  => $this->state,
				'kind'   => $this->kind,
				'reason' => $this->reason,
			),
			$this->facts
		);
	}
}
