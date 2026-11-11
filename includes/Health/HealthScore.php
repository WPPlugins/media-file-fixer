<?php
/**
 * Media health score.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Health;

use MediaFileFixer\Media\ResourceHealth;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the health of the media files on a site into one number from 0 to 100.
 *
 * The score is deterministic and counts **media files**, never usage locations: a broken file used on
 * fifty pages weighs exactly as much as the same file used once, so a popular image cannot sink the
 * score fifty times over (CLAUDE.md Phase 8, ADR-046).
 *
 * The input is the mutually exclusive health breakdown of ADR-041, in which a file with an open issue
 * is never counted as healthy: critical problems land in `broken`, lesser ones in `at_risk`.
 * The weights below therefore *are* the severity weighting.
 *
 *   penalty  = 2.00 × broken + 0.50 × at_risk + 0.25 × unverified
 *   assessed = healthy + broken + at_risk + unverified
 *   score    = round( 100 × ( 1 − min( 1, penalty ÷ assessed ) ) ), capped at 99 while anything is wrong
 *
 * Files that were never checked (`unchecked`, `unknown`) are left out of both sides: the plugin has no
 * evidence about them, so they are neither counted as healthy nor held against the site. They are
 * reported next to the score instead. Nothing has been assessed → there is no score (`null`), never a
 * flattering 100.
 *
 * It is a product health metric and never an SEO or search-ranking signal.
 */
final class HealthScore {

	/**
	 * A broken file costs twice its share: it is actively serving a missing file to visitors.
	 */
	const WEIGHT_BROKEN = 2.0;

	/**
	 * A file that loads but is fragile (a warning or notice) costs a quarter of a broken one.
	 */
	const WEIGHT_AT_RISK = 0.5;

	/**
	 * A file we could not confirm either way costs half of an at-risk file.
	 */
	const WEIGHT_UNVERIFIED = 0.25;

	/**
	 * Highest score a site can reach while any file is not healthy.
	 */
	const IMPERFECT_MAX = 99;

	/**
	 * Score for a health breakdown, or null when nothing has been assessed yet.
	 *
	 * @param array<string, int> $counts Health counts keyed by ResourceHealth value (missing = 0).
	 * @return int|null 0–100, or null when no file has been assessed.
	 */
	public static function for_counts( array $counts ): ?int {
		$parts = self::breakdown( $counts );

		if ( 0 === $parts['assessed'] ) {
			return null;
		}

		$score = (int) round( 100 * ( 1 - $parts['penalty_ratio'] ) );

		if ( $parts['penalty'] > 0.0 ) {
			$score = min( self::IMPERFECT_MAX, $score );
		}

		return max( 0, min( 100, $score ) );
	}

	/**
	 * The numbers behind a score, for explaining it on screen and in tests.
	 *
	 * @param array<string, int> $counts Health counts keyed by ResourceHealth value.
	 * @return array{assessed: int, excluded: int, penalty: float, penalty_ratio: float, weights: array<string, float>}
	 */
	public static function breakdown( array $counts ): array {
		$weights  = self::weights();
		$assessed = (int) max( 0, (int) ( $counts[ ResourceHealth::HEALTHY ] ?? 0 ) );
		$penalty  = 0.0;

		foreach ( $weights as $status => $weight ) {
			$count     = (int) max( 0, (int) ( $counts[ $status ] ?? 0 ) );
			$assessed += $count;
			$penalty  += $count * $weight;
		}

		return array(
			'assessed'      => $assessed,
			'excluded'      => (int) max( 0, (int) ( $counts[ ResourceHealth::UNCHECKED ] ?? 0 ) ) + (int) max( 0, (int) ( $counts[ ResourceHealth::UNKNOWN ] ?? 0 ) ),
			'penalty'       => $penalty,
			'penalty_ratio' => 0 === $assessed ? 0.0 : min( 1.0, $penalty / $assessed ),
			'weights'       => $weights,
		);
	}

	/**
	 * Penalty weight per assessed file, by health status. Healthy files carry no weight.
	 *
	 * @return array<string, float>
	 */
	public static function weights(): array {
		return array(
			ResourceHealth::BROKEN     => self::WEIGHT_BROKEN,
			ResourceHealth::AT_RISK    => self::WEIGHT_AT_RISK,
			ResourceHealth::UNVERIFIED => self::WEIGHT_UNVERIFIED,
		);
	}
}
