<?php
/**
 * On-demand re-check of a single media resource.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Validation;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Core\Settings;
use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Database\Repositories\ReferenceRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Diagnosis\Diagnoser;
use MediaFileFixer\Diagnosis\Diagnosis;

defined( 'ABSPATH' ) || exit;

/**
 * Validates and diagnoses one resource right now, exactly like the validation stage of a scan does,
 * and stores the result: health, evidence, new or refreshed issues, and issues of the types that were
 * evaluated but no longer detected are resolved.
 *
 * Used by the "Recheck" action on the Issues screens. It is not part of a scan, so it records no scan
 * ID and never touches the usage index: a re-check answers "is this still a problem?", nothing more.
 * Ignored issues stay ignored while the problem persists (ADR-025).
 */
class ResourceRecheck {

	/**
	 * Seconds one external check may take (HEAD, redirects and the ranged GET fallback).
	 */
	const EXTERNAL_SECONDS = 10.0;

	/**
	 * Resources.
	 *
	 * @var ResourceRepository
	 */
	private $resources;

	/**
	 * References (usage sources feed diagnosis).
	 *
	 * @var ReferenceRepository
	 */
	private $references;

	/**
	 * Issues.
	 *
	 * @var IssueRepository
	 */
	private $issues;

	/**
	 * Validator.
	 *
	 * @var ResourceValidator
	 */
	private $validator;

	/**
	 * Diagnoser.
	 *
	 * @var Diagnoser
	 */
	private $diagnoser;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param ResourceRepository  $resources  Resources.
	 * @param ReferenceRepository $references References.
	 * @param IssueRepository     $issues     Issues.
	 * @param ResourceValidator   $validator  Validator.
	 * @param Diagnoser           $diagnoser  Diagnoser.
	 * @param Settings            $settings   Settings.
	 * @param LoggerInterface     $logger     Logger.
	 */
	public function __construct(
		ResourceRepository $resources,
		ReferenceRepository $references,
		IssueRepository $issues,
		ResourceValidator $validator,
		Diagnoser $diagnoser,
		Settings $settings,
		LoggerInterface $logger
	) {
		$this->resources  = $resources;
		$this->references = $references;
		$this->issues     = $issues;
		$this->validator  = $validator;
		$this->diagnoser  = $diagnoser;
		$this->settings   = $settings;
		$this->logger     = $logger;
	}

	/**
	 * Re-checks one resource with the current settings and stores the outcome.
	 *
	 * @param MediaResource $media Resource.
	 * @return Diagnosis
	 * @throws \MediaFileFixer\Database\DatabaseException When the result cannot be stored.
	 */
	public function check( MediaResource $media ): Diagnosis {
		$options   = ValidationOptions::from_settings( $this->settings );
		$batch     = $this->validator->prepare( array( $media ) );
		$sources   = $this->references->usage_sources( array( $media->id ) );
		$result    = $this->validator->validate( $media, $batch, $options, self::EXTERNAL_SECONDS );
		$diagnosis = $this->diagnoser->diagnose( $media, $result, $sources[ $media->id ] ?? array(), $options->thumbnails );

		$this->resources->record_validation( $media->id, $diagnosis->health, $result->to_array(), $result->http_status );

		foreach ( $diagnosis->detections as $detection ) {
			$this->issues->record_detection( $media->id, $detection );
		}

		$this->issues->resolve_not_detected( $media->id, Diagnosis::types_of( $diagnosis->detections ), $diagnosis->evaluated );

		$this->logger->debug(
			'Resource re-checked.',
			array(
				'resource_id' => $media->id,
				'health'      => $diagnosis->health,
				'detections'  => count( $diagnosis->detections ),
			)
		);

		return $diagnosis;
	}
}
