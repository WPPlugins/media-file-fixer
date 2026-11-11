<?php
/**
 * IssueStatus state vocabulary.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Diagnosis;

use MediaFileFixer\Support\States;

defined( 'ABSPATH' ) || exit;

/**
 * Issue lifecycle states (issues.status). See CLAUDE.md ADR-025.
 */
final class IssueStatus extends States {

	/**
	 * Needs attention.
	 */
	const OPEN = 'open';

	/**
	 * The user chose to ignore it while it persists.
	 */
	const IGNORED = 'ignored';

	/**
	 * No longer present (see IssueResolution).
	 */
	const RESOLVED = 'resolved';

	/**
	 * {@inheritDoc}
	 */
	public static function all(): array {
		return array(
			self::OPEN,
			self::IGNORED,
			self::RESOLVED,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public static function transitions(): array {
		return array(
			self::OPEN     => array( self::IGNORED, self::RESOLVED ),
			self::IGNORED  => array( self::OPEN, self::RESOLVED ),
			self::RESOLVED => array( self::OPEN ),
		);
	}
}
