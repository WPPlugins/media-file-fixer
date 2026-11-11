<?php
/**
 * Replace one usage with a file from the Media Library.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair\Actions;

use MediaFileFixer\Database\Entities\Issue;
use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Repair\RepairAction;
use MediaFileFixer\Repair\RepairRequest;

defined( 'ABSPATH' ) || exit;

/**
 * Points usage locations at a file that already exists in the Media Library — either one that was
 * there before, or one that was just uploaded through WordPress's own uploader.
 *
 * The replacement must exist on the server and be the same kind of media as the file it replaces.
 */
final class ReplaceWithLibraryFile extends ReferenceRepair {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return RepairAction::REPLACE_RESOURCE;
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return RepairAction::label( RepairAction::REPLACE_RESOURCE );
	}

	/**
	 * {@inheritDoc}
	 */
	public function inputs(): array {
		return array(
			'needs'       => 'library',
			'location'    => true,
			'title'       => __( 'Use Another File', 'media-file-fixer' ),
			'description' => __( 'Choose a file from your Media Library, or upload a new one, and use it where this file is used now.', 'media-file-fixer' ),
			'choose'      => __( 'Choose or upload a file', 'media-file-fixer' ),
		);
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

		$attachment = $request->attachment_id;

		if ( $attachment < 1 ) {
			return new \WP_Error( 'media_file_fixer_no_replacement', __( 'Choose the file that should be used here.', 'media-file-fixer' ) );
		}

		if ( 'attachment' !== get_post_type( $attachment ) ) {
			return new \WP_Error( 'media_file_fixer_not_an_attachment', __( 'That Media Library item could not be found.', 'media-file-fixer' ) );
		}

		if ( $attachment === (int) $media->attachment_id ) {
			return new \WP_Error( 'media_file_fixer_same_file', __( 'That is the file with the problem. Choose a different one.', 'media-file-fixer' ) );
		}

		$file = get_attached_file( $attachment );

		if ( ! is_string( $file ) || '' === $file || ! $this->paths->is_safe_file( $file ) ) {
			return new \WP_Error( 'media_file_fixer_replacement_missing', __( 'That file is in your Media Library but missing from the server, so it cannot be used as a replacement.', 'media-file-fixer' ) );
		}

		$url = wp_get_attachment_url( $attachment );

		if ( ! is_string( $url ) || '' === $url ) {
			return new \WP_Error( 'media_file_fixer_replacement_missing', __( 'That file has no address WordPress can use.', 'media-file-fixer' ) );
		}

		return array(
			'url'           => $url,
			'attachment_id' => $attachment,
			'label'         => wp_basename( $file ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array{url: string, attachment_id: int, label: string} $replacement Replacement.
	 */
	protected function source_step( array $replacement ): string {
		return sprintf(
			/* translators: %s: File name of the replacement. */
			__( 'Use %s from your Media Library.', 'media-file-fixer' ),
			$replacement['label']
		);
	}
}
