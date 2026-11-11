<?php
/**
 * Resource validation facade.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Validation;

use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Database\Repositories\WordPressContentRepository;
use MediaFileFixer\Media\ResourceLocation;
use MediaFileFixer\Scanner\AttachmentResolver;

defined( 'ABSPATH' ) || exit;

/**
 * Prefetches batch data and routes each resource to the local or external validator.
 */
class ResourceValidator {

	/**
	 * Content repository.
	 *
	 * @var WordPressContentRepository
	 */
	private $content;

	/**
	 * Attachment resolver.
	 *
	 * @var AttachmentResolver
	 */
	private $resolver;

	/**
	 * Local validator.
	 *
	 * @var LocalValidator
	 */
	private $local;

	/**
	 * External validator.
	 *
	 * @var ExternalValidator
	 */
	private $external;

	/**
	 * Constructor.
	 *
	 * @param WordPressContentRepository $content  Content repository.
	 * @param AttachmentResolver         $resolver Attachment resolver.
	 * @param LocalValidator             $local    Local validator.
	 * @param ExternalValidator          $external External validator.
	 */
	public function __construct( WordPressContentRepository $content, AttachmentResolver $resolver, LocalValidator $local, ExternalValidator $external ) {
		$this->content  = $content;
		$this->resolver = $resolver;
		$this->local    = $local;
		$this->external = $external;
	}

	/**
	 * Loads attachments, metadata and old-domain owners for a batch with a bounded number of queries.
	 *
	 * @param MediaResource[] $resources Resources.
	 * @return ValidationBatch
	 */
	public function prepare( array $resources ): ValidationBatch {
		$batch    = new ValidationBatch();
		$ids      = array();
		$relative = array();

		foreach ( $resources as $media ) {
			if ( null !== $media->attachment_id ) {
				$ids[] = (int) $media->attachment_id;
			}

			if ( ResourceLocation::EXTERNAL === $media->location ) {
				$path = $this->external->uploads_relative( (string) $media->url );

				if ( null !== $path ) {
					$relative[] = $path;
				}
			}
		}

		if ( ! empty( $ids ) ) {
			$batch->attachments = $this->content->attachments( $ids );
			$batch->metadata    = $this->content->attachment_metadata( $ids );
		}

		if ( ! empty( $relative ) ) {
			$batch->old_domain_owners = $this->resolver->resolve_files( $relative );
		}

		return $batch;
	}

	/**
	 * Validates one resource.
	 *
	 * @param MediaResource     $media   Resource.
	 * @param ValidationBatch   $batch      Prefetched data.
	 * @param ValidationOptions $options    Options.
	 * @param float             $time_limit Seconds available for external checks.
	 * @return ValidationResult
	 */
	public function validate( MediaResource $media, ValidationBatch $batch, ValidationOptions $options, float $time_limit = 10.0 ): ValidationResult {
		if ( ResourceLocation::EXTERNAL === $media->location ) {
			return $this->external->validate( $media, $batch, $options, $time_limit );
		}

		return $this->local->validate( $media, $batch, $options );
	}
}
