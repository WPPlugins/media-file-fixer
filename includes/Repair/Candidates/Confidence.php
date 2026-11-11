<?php
/**
 * How sure a replacement suggestion is.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair\Candidates;

use MediaFileFixer\Support\States;

defined( 'ABSPATH' ) || exit;

/**
 * Two levels, and deliberately no percentage.
 *
 * The matcher compares names, dimensions and dates, which are facts; it does not estimate a
 * probability, and printing "87 %" would claim a precision the comparison does not have. What it
 * can say honestly is which evidence it found, so a suggestion carries a level and the reasons
 * behind it — and below "possible" it says nothing at all rather than guessing.
 *
 * - **Strong**: evidence that identifies the file — the same file name in another folder, the same
 *   original name, an image whose own generated sizes include the missing file's name, or the same
 *   name confirmed by dimensions, proportions or upload month.
 * - **Possible**: a name that resembles the missing one — the same name alone, a WordPress copy
 *   number, shared words, or a title that matches — with nothing to confirm it.
 */
final class Confidence extends States {

	const STRONG   = 'strong';
	const POSSIBLE = 'possible';

	/**
	 * {@inheritDoc}
	 */
	public static function all(): array {
		return array( self::STRONG, self::POSSIBLE );
	}

	/**
	 * Words shown for a level.
	 *
	 * @param string $confidence Confidence value.
	 * @return string
	 */
	public static function label( string $confidence ): string {
		return self::STRONG === $confidence
			? __( 'Strong match', 'media-file-fixer' )
			: __( 'Possible match', 'media-file-fixer' );
	}

	/**
	 * Badge tone of a level.
	 *
	 * @param string $confidence Confidence value.
	 * @return string
	 */
	public static function tone( string $confidence ): string {
		return self::STRONG === $confidence ? 'success' : 'info';
	}

	/**
	 * Sort rank (lower first).
	 *
	 * @param string $confidence Confidence value.
	 * @return int
	 */
	public static function rank( string $confidence ): int {
		return self::STRONG === $confidence ? 0 : 1;
	}
}
