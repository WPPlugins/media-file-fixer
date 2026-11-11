<?php
/**
 * Media health score presentation bands.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Health;

defined( 'ABSPATH' ) || exit;

/**
 * Maps a 0–100 media health score to a qualitative rating.
 *
 * The score itself is computed by `HealthScore` (ADR-046). The bands are set so that the words match
 * what the number means under those weights: a site is only **Excellent** while at most a couple of
 * files in a hundred are broken, and falls to **Needs Attention** once roughly one file in ten is.
 * The thresholds were raised in Phase 8 from the provisional ADR-022 values (90/75/50) for that
 * reason. The score is a product health metric, never an SEO/Google ranking signal.
 */
final class HealthRating {

	const EXCELLENT       = 'excellent';
	const GOOD            = 'good';
	const NEEDS_ATTENTION = 'needs_attention';
	const CRITICAL        = 'critical';

	/**
	 * Bands ordered from best to worst; each applies when score >= min.
	 *
	 * @return array<string, array{min: int, label: string, tone: string}>
	 */
	public static function bands(): array {
		return array(
			self::EXCELLENT       => array(
				'min'   => 95,
				'label' => __( 'Excellent', 'media-file-fixer' ),
				'tone'  => 'success',
			),
			self::GOOD            => array(
				'min'   => 80,
				'label' => __( 'Good', 'media-file-fixer' ),
				'tone'  => 'info',
			),
			self::NEEDS_ATTENTION => array(
				'min'   => 50,
				'label' => __( 'Needs Attention', 'media-file-fixer' ),
				'tone'  => 'warning',
			),
			self::CRITICAL        => array(
				'min'   => 0,
				'label' => __( 'Critical', 'media-file-fixer' ),
				'tone'  => 'danger',
			),
		);
	}

	/**
	 * Rating for a score. Scores are clamped to 0–100.
	 *
	 * @param int $score Health score.
	 * @return array{key: string, label: string, tone: string, score: int}
	 */
	public static function for_score( int $score ): array {
		$score = max( 0, min( 100, $score ) );

		foreach ( self::bands() as $key => $band ) {
			if ( $score >= $band['min'] ) {
				return array(
					'key'   => $key,
					'label' => $band['label'],
					'tone'  => $band['tone'],
					'score' => $score,
				);
			}
		}

		// Unreachable: the last band starts at 0.
		return array(
			'key'   => self::CRITICAL,
			'label' => self::bands()[ self::CRITICAL ]['label'],
			'tone'  => 'danger',
			'score' => $score,
		);
	}
}
