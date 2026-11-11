<?php
/**
 * ResourceHealth state vocabulary.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Media;

use MediaFileFixer\Support\States;

defined( 'ABSPATH' ) || exit;

/**
 * Last known health of a resource (resources.health_status).
 */
final class ResourceHealth extends States {

	/**
	 * Not validated yet.
	 */
	const UNKNOWN = 'unknown';

	/**
	 * Validated and loading correctly.
	 */
	const HEALTHY = 'healthy';

	/**
	 * Missing or failing to load.
	 */
	const BROKEN = 'broken';

	/**
	 * Loads today but is fragile: hosted by a third party, referenced through an old domain, or missing
	 * generated sizes.
	 */
	const AT_RISK = 'at_risk';

	/**
	 * Checked, but the result could not confirm whether the file works (access denied, rate limited, server
	 * error, timeout, DNS/TLS/connection failure, redirect loop…). Never healthy, never broken (Phase 4.1).
	 */
	const UNVERIFIED = 'unverified';

	/**
	 * Deliberately not checked (e.g. external checking disabled, blocked address, unmappable path).
	 * Never counted as healthy or broken.
	 */
	const UNCHECKED = 'unchecked';

	/**
	 * {@inheritDoc}
	 */
	public static function all(): array {
		return array(
			self::UNKNOWN,
			self::HEALTHY,
			self::BROKEN,
			self::AT_RISK,
			self::UNVERIFIED,
			self::UNCHECKED,
		);
	}
}
