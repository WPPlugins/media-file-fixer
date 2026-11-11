<?php
/**
 * Human text for diagnosis causes and fix guidance.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Diagnosis;

defined( 'ABSPATH' ) || exit;

/**
 * Central, translatable explanations for cause codes and per-type guidance (no repair actions).
 */
final class CauseLabels {

	/**
	 * Explanation of a specific cause.
	 *
	 * @param string               $cause_code Cause code.
	 * @param array<string, mixed> $details    Issue details (evidence).
	 * @return string
	 */
	public static function describe( string $cause_code, array $details = array() ): string {
		$sizes         = implode( ', ', array_map( 'strval', (array) ( $details['sizes'] ?? array() ) ) );
		$attachment_id = (int) ( $details['attachment_id'] ?? 0 );
		$host          = (string) ( $details['host'] ?? '' );

		switch ( $cause_code ) {
			case 'file_missing':
				return __( 'The file does not exist on the server.', 'media-file-fixer' );
			case 'no_attached_file':
				return __( 'The Media Library item has no file attached.', 'media-file-fixer' );
			case 'size_file_missing':
				return __( 'This generated image size is listed for the image, but its file is missing.', 'media-file-fixer' );
			case 'size_not_in_metadata':
				return __( 'This image size is no longer listed for the image and its file is missing.', 'media-file-fixer' );
			case 'generated_size_files_missing':
				/* translators: %s: Comma-separated image size names. */
				return sprintf( __( 'Files are missing for these image sizes: %s.', 'media-file-fixer' ), $sizes );
			case 'registered_sizes_not_generated':
				/* translators: %s: Comma-separated image size names. */
				return sprintf( __( 'These registered image sizes were never generated: %s.', 'media-file-fixer' ), $sizes );
			case 'attachment_metadata_missing':
				return __( 'WordPress has no size information (metadata) for this image, so no thumbnails or responsive sizes are available.', 'media-file-fixer' );
			case 'attachment_deleted':
				/* translators: %d: Attachment ID. */
				return sprintf( __( 'Media Library item #%d no longer exists.', 'media-file-fixer' ), $attachment_id );
			case 'not_an_attachment':
				/* translators: %d: Post ID. */
				return sprintf( __( 'Item #%d is not a Media Library item.', 'media-file-fixer' ), $attachment_id );
			case 'empty_file':
				return __( 'The file is empty (0 bytes).', 'media-file-fixer' );
			case 'invalid_pdf':
				return __( 'The file does not start like a PDF document, so it is probably damaged or not a PDF.', 'media-file-fixer' );
			case 'local_uploads_file':
				/* translators: %s: Host name. */
				return sprintf( __( 'The address uses another domain (%s) for a file that exists in your uploads folder.', 'media-file-fixer' ), $host );
			case 'previous_domain':
				/* translators: %s: Host name. */
				return sprintf( __( 'The address uses a previous domain of this site (%s).', 'media-file-fixer' ), $host );
			case 'timeout':
				return __( 'The server hosting the file did not answer in time. The problem may be temporary.', 'media-file-fixer' );
			case 'dns_unresolvable':
				return __( 'The host name of the file could not be found right now.', 'media-file-fixer' );
			case 'tls_error':
				return __( 'A secure (HTTPS) connection to the file’s server could not be established.', 'media-file-fixer' );
			case 'connection_failed':
				return __( 'The server hosting the file could not be reached.', 'media-file-fixer' );
			case 'too_many_redirects':
				return __( 'The address redirects too many times, so the file could not be reached.', 'media-file-fixer' );
			case 'unexpected_content_type':
				return __( 'The address returns a web page instead of the media file, so the file could not be confirmed.', 'media-file-fixer' );
			case 'third_party_host':
				/* translators: %s: Host name. */
				return sprintf( __( 'The file currently loads from %s, a website outside your site.', 'media-file-fixer' ), $host );
			case 'request_failed':
				return __( 'The file could not be requested.', 'media-file-fixer' );
		}//end switch

		if ( preg_match( '/^http_(\d{3})$/', $cause_code, $matches ) ) {
			$status = (int) $matches[1];

			if ( in_array( $status, array( 404, 410 ), true ) ) {
				/* translators: %d: HTTP status code. */
				return sprintf( __( 'The server answered HTTP %d: the file is not there anymore.', 'media-file-fixer' ), $status );
			}

			if ( in_array( $status, array( 401, 403 ), true ) ) {
				/* translators: %d: HTTP status code. */
				return sprintf( __( 'The server answered HTTP %d (access denied), so the file could not be verified. Visitors may or may not be able to see it.', 'media-file-fixer' ), $status );
			}

			if ( 429 === $status ) {
				return __( 'The server answered HTTP 429 (too many requests), so the file could not be verified right now.', 'media-file-fixer' );
			}

			if ( $status >= 500 ) {
				/* translators: %d: HTTP status code. */
				return sprintf( __( 'The server answered HTTP %d (server error), so the file could not be verified. The problem may be temporary.', 'media-file-fixer' ), $status );
			}

			/* translators: %d: HTTP status code. */
			return sprintf( __( 'The server answered HTTP %d, so the file could not be verified.', 'media-file-fixer' ), $status );
		}//end if

		return '';
	}

	/**
	 * Guidance for fixing an issue type (information only; repairs are not available yet).
	 *
	 * @param string $issue_type Issue type.
	 * @return string
	 */
	public static function guidance( string $issue_type ): string {
		$guidance = array(
			IssueTypes::MISSING_LOCAL_FILE       => __( 'Upload the file again or restore it from a backup, or replace the media where it is used.', 'media-file-fixer' ),
			IssueTypes::BROKEN_LOCAL_URL         => __( 'Update the content to point to an existing file, or put the file back at this address.', 'media-file-fixer' ),
			IssueTypes::MISSING_THUMBNAIL        => __( 'Regenerate the image sizes for this image, or use the original image where it is shown.', 'media-file-fixer' ),
			IssueTypes::MISSING_GENERATED_SIZE   => __( 'Regenerate thumbnails for this image so WordPress can serve every registered size.', 'media-file-fixer' ),
			IssueTypes::DEAD_EXTERNAL_FILE       => __( 'Replace the link with a working copy of the file, ideally uploaded to your Media Library.', 'media-file-fixer' ),
			IssueTypes::AT_RISK_EXTERNAL_FILE    => __( 'Consider uploading a copy to your Media Library and linking to it, so the file does not depend on another website.', 'media-file-fixer' ),
			IssueTypes::UNVERIFIED_EXTERNAL_FILE => __( 'Open the file in a browser. If it does not load, replace the link; if it does, the host may be blocking automated checks. It is checked again on every scan.', 'media-file-fixer' ),
			IssueTypes::OLD_DOMAIN_REFERENCE     => __( 'Update the content so the address uses your current domain.', 'media-file-fixer' ),
			IssueTypes::MISSING_FEATURED_IMAGE   => __( 'Choose a new featured image for the affected content.', 'media-file-fixer' ),
			IssueTypes::ATTACHMENT_MISSING       => __( 'Restore the Media Library item, or choose a replacement in the affected content.', 'media-file-fixer' ),
			IssueTypes::BROKEN_DOCUMENT          => __( 'Upload a working copy of the document and update the link.', 'media-file-fixer' ),
		);

		return $guidance[ $issue_type ] ?? '';
	}
}
