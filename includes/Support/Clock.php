<?php
/**
 * Clock.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Source of the current time. All persisted times are UTC. Injectable so tests can freeze time.
 */
class Clock {

	/**
	 * Current Unix timestamp.
	 *
	 * @return int
	 */
	public function timestamp(): int {
		return time();
	}

	/**
	 * Current UTC time as a MySQL DATETIME string.
	 *
	 * @param int $offset_seconds Seconds to add (may be negative).
	 * @return string
	 */
	public function now( int $offset_seconds = 0 ): string {
		return gmdate( 'Y-m-d H:i:s', $this->timestamp() + $offset_seconds );
	}
}
