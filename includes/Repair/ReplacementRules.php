<?php
/**
 * What may replace what.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

use MediaFileFixer\Media\MediaTypes;

defined( 'ABSPATH' ) || exit;

/**
 * The one rule deciding whether a file may stand in for another.
 *
 * Images replace images, documents replace documents, and only file types WordPress itself allows
 * are accepted. It lives here, rather than inside the repair action, because two things need the
 * same answer: the repair, which refuses an incompatible replacement, and the candidate matcher,
 * which must never *suggest* one. Two copies of the rule is how a suggestion could come to be
 * offered and then refused — so there is one.
 */
final class ReplacementRules {

	/**
	 * Whether a file may replace a file of a given media type.
	 *
	 * @param string $original_type MediaTypes value of the file being replaced.
	 * @param string $file_name     File name (or path) of the replacement.
	 * @return true|\WP_Error
	 */
	public static function compatible( string $original_type, string $file_name ) {
		$checked   = wp_check_filetype( wp_basename( $file_name ), null );
		$extension = strtolower( (string) ( $checked['ext'] ?? '' ) );

		if ( '' === $extension || '' === (string) ( $checked['type'] ?? '' ) ) {
			return new \WP_Error( 'media_file_fixer_unsafe_type', __( 'WordPress does not allow that kind of file, so it cannot be used as a replacement.', 'media-file-fixer' ) );
		}

		$replacement_type = (string) ( MediaTypes::from_extension( $extension ) ?? MediaTypes::OTHER );

		if ( MediaTypes::OTHER === $replacement_type ) {
			return new \WP_Error( 'media_file_fixer_unsafe_type', __( 'That file type is not a media file Media File Fixer can work with.', 'media-file-fixer' ) );
		}

		if ( MediaTypes::OTHER !== $original_type && $replacement_type !== $original_type ) {
			return new \WP_Error(
				'media_file_fixer_incompatible_type',
				sprintf(
					/* translators: 1: Kind of the replacement (image, document…), 2: Kind of the original. */
					__( 'A %1$s cannot replace a %2$s. Choose a file of the same kind.', 'media-file-fixer' ),
					MediaTypes::get( $replacement_type )['label'],
					MediaTypes::get( $original_type )['label']
				)
			);
		}

		return true;
	}
}
