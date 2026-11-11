<?php
/**
 * Correct a broken or outdated media URL in one place.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair\Actions;

use MediaFileFixer\Database\Entities\Issue;
use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Media\ResourceLocation;
use MediaFileFixer\Repair\RepairAction;
use MediaFileFixer\Repair\RepairRequest;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the address stored in one usage location with a corrected one — for a link that points at
 * an old domain, a mistyped path, or a file that has moved inside the uploads folder.
 *
 * The corrected address must belong to this site and the file behind it must exist, so the repair
 * cannot swap a broken link for another broken link.
 */
final class FixUrl extends ReferenceRepair {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return RepairAction::FIX_URL;
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return RepairAction::label( RepairAction::FIX_URL );
	}

	/**
	 * {@inheritDoc}
	 */
	public function inputs(): array {
		return array(
			'needs'       => 'url',
			'location'    => true,
			'title'       => __( 'Correct the Address', 'media-file-fixer' ),
			'description' => __( 'Enter the address this should point at. It must be a file on this site that really exists.', 'media-file-fixer' ),
			'choose'      => __( 'New address', 'media-file-fixer' ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Issue         $issue Issue.
	 * @param MediaResource $media Resource.
	 */
	public function supports( Issue $issue, MediaResource $media ): bool {
		// A featured image is an attachment ID, not an address, so there is no URL to correct.
		foreach ( $this->usages( (int) $media->id ) as $usage ) {
			if ( ! $this->is_meta( $usage ) ) {
				return parent::supports( $issue, $media );
			}
		}

		return false;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Issue         $issue   Issue.
	 * @param MediaResource $media   Resource.
	 * @param RepairRequest $request Request.
	 */
	protected function replacement( Issue $issue, MediaResource $media, RepairRequest $request ) {
		unset( $issue );

		if ( '' === $request->url ) {
			return new \WP_Error( 'media_file_fixer_no_url', __( 'Enter the address this should point at.', 'media-file-fixer' ) );
		}

		$normalized = $this->normalizer->normalize( $request->url );

		if ( null === $normalized ) {
			return new \WP_Error( 'media_file_fixer_bad_url', __( 'That is not an address WordPress can use for a media file.', 'media-file-fixer' ) );
		}

		if ( ResourceLocation::LOCAL !== $normalized->location() ) {
			return new \WP_Error( 'media_file_fixer_external_url', __( 'Only addresses on this site can be checked, so only those can be used here.', 'media-file-fixer' ) );
		}

		$file = $this->paths->map_url( $normalized->absolute() );

		if ( null === $file || ! $this->paths->is_safe_file( $file['path'] ) ) {
			return new \WP_Error( 'media_file_fixer_url_missing', __( 'There is no file at that address, so it would still be broken.', 'media-file-fixer' ) );
		}

		unset( $media );

		return array(
			'url'           => $normalized->absolute(),
			'attachment_id' => 0,
			'label'         => wp_basename( $file['path'] ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array{url: string, attachment_id: int, label: string} $replacement Replacement.
	 */
	protected function source_step( array $replacement ): string {
		return sprintf(
			/* translators: %s: Corrected address. */
			__( 'Check that %s exists on this site — it does.', 'media-file-fixer' ),
			$replacement['url']
		);
	}
}
