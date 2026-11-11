<?php
/**
 * What a repair did.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

defined( 'ABSPATH' ) || exit;

/**
 * Result of the Repair and Verify steps, as stored in the repair history and shown to the user.
 */
final class RepairOutcome {

	/**
	 * RepairStatus value.
	 *
	 * @var string
	 */
	public $status;

	/**
	 * VerificationStatus value.
	 *
	 * @var string
	 */
	public $verification;

	/**
	 * Message for the person who ran it.
	 *
	 * @var string
	 */
	public $message;

	/**
	 * Locations changed successfully.
	 *
	 * @var int
	 */
	public $succeeded;

	/**
	 * Locations that failed.
	 *
	 * @var int
	 */
	public $failed;

	/**
	 * Evidence stored with the history row (files written, verification details).
	 *
	 * @var array<string, mixed>
	 */
	public $result;

	/**
	 * Constructor.
	 *
	 * @param string               $status       RepairStatus value.
	 * @param string               $verification VerificationStatus value.
	 * @param string               $message      Message.
	 * @param int                  $succeeded    Successful locations.
	 * @param int                  $failed       Failed locations.
	 * @param array<string, mixed> $result       Evidence.
	 */
	public function __construct( string $status, string $verification, string $message, int $succeeded = 0, int $failed = 0, array $result = array() ) {
		$this->status       = $status;
		$this->verification = $verification;
		$this->message      = $message;
		$this->succeeded    = $succeeded;
		$this->failed       = $failed;
		$this->result       = $result;
	}
}
