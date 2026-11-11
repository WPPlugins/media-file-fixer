<?php
/**
 * Diagnosis outcome for one resource.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Diagnosis;

defined( 'ABSPATH' ) || exit;

/**
 * Health classification, detected issues, and the issue types this diagnosis was able to evaluate.
 *
 * Only evaluated types may be resolved as "not detected": a resource that could not be checked (or a
 * check that was switched off) never resolves issues found earlier.
 */
final class Diagnosis {

	/**
	 * ResourceHealth value.
	 *
	 * @var string
	 */
	public $health;

	/**
	 * Detections.
	 *
	 * @var IssueDetection[]
	 */
	public $detections;

	/**
	 * IssueTypes keys evaluated.
	 *
	 * @var string[]
	 */
	public $evaluated;

	/**
	 * Constructor.
	 *
	 * @param string           $health     ResourceHealth value.
	 * @param IssueDetection[] $detections Detections.
	 * @param string[]         $evaluated  Evaluated issue types.
	 */
	public function __construct( string $health, array $detections, array $evaluated ) {
		$this->health     = $health;
		$this->detections = $detections;
		$this->evaluated  = array_values( array_unique( array_merge( $evaluated, self::types_of( $detections ) ) ) );
	}

	/**
	 * Issue types of detections.
	 *
	 * @param IssueDetection[] $detections Detections.
	 * @return string[]
	 */
	public static function types_of( array $detections ): array {
		return array_values(
			array_unique(
				array_map(
					static function ( IssueDetection $detection ): string {
						return $detection->issue_type;
					},
					$detections
				)
			)
		);
	}
}
