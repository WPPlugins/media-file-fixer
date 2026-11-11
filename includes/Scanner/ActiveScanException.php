<?php
/**
 * Active scan exception.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner;

use MediaFileFixer\Database\Entities\Scan;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a scan cannot start because another scan is active (or starting).
 */
final class ActiveScanException extends \RuntimeException {

	/**
	 * The active scan, if known.
	 *
	 * @var Scan|null
	 */
	private $scan;

	/**
	 * Constructor.
	 *
	 * @param Scan|null $scan Active scan.
	 */
	public function __construct( ?Scan $scan ) {
		parent::__construct( 'A media scan is already running.' );
		$this->scan = $scan;
	}

	/**
	 * Active scan.
	 *
	 * @return Scan|null
	 */
	public function scan(): ?Scan {
		return $this->scan;
	}
}
