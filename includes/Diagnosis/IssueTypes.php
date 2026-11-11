<?php
/**
 * Issue type (root-cause classification) definitions.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Diagnosis;

defined( 'ABSPATH' ) || exit;

/**
 * Central registry of issue types and their user-facing text.
 *
 * Keys are stable identifiers stored in the database; never rename a released key. Diagnosis
 * logic arrives in Phase 4 — this class only defines the vocabulary so every screen, badge and
 * filter uses the same labels.
 */
final class IssueTypes {

	const MISSING_LOCAL_FILE       = 'missing_local_file';
	const BROKEN_LOCAL_URL         = 'broken_local_url';
	const MISSING_THUMBNAIL        = 'missing_thumbnail';
	const DEAD_EXTERNAL_FILE       = 'dead_external_file';
	const AT_RISK_EXTERNAL_FILE    = 'at_risk_external_file';
	const UNVERIFIED_EXTERNAL_FILE = 'unverified_external_file';
	const OLD_DOMAIN_REFERENCE     = 'old_domain_reference';
	const MISSING_FEATURED_IMAGE   = 'missing_featured_image';
	const ATTACHMENT_MISSING       = 'attachment_missing';
	const BROKEN_DOCUMENT          = 'broken_document';
	const BROKEN_AUDIO_VIDEO       = 'broken_audio_video';
	const INVALID_MEDIA_PATH       = 'invalid_media_path';
	const MISSING_GENERATED_SIZE   = 'missing_generated_size';

	/**
	 * Filter groups shown as pills on the Issues screen.
	 */
	const GROUP_MISSING    = 'missing';
	const GROUP_EXTERNAL   = 'external';
	const GROUP_THUMBNAILS = 'thumbnails';
	const GROUP_AT_RISK    = 'at_risk';

	/**
	 * All issue type definitions.
	 *
	 * @return array<string, array{label: string, severity: string, group: string, root_cause: string}>
	 */
	public static function all(): array {
		return array(
			self::MISSING_LOCAL_FILE       => array(
				'label'      => __( 'Missing local file', 'media-file-fixer' ),
				'severity'   => Severity::CRITICAL,
				'group'      => self::GROUP_MISSING,
				'root_cause' => __( 'The attachment exists in your database, but the physical file is missing from the server.', 'media-file-fixer' ),
			),
			self::BROKEN_LOCAL_URL         => array(
				'label'      => __( 'Broken local URL', 'media-file-fixer' ),
				'severity'   => Severity::CRITICAL,
				'group'      => self::GROUP_MISSING,
				'root_cause' => __( 'The content links to a file on this site that does not exist at that address.', 'media-file-fixer' ),
			),
			self::MISSING_THUMBNAIL        => array(
				'label'      => __( 'Missing thumbnail', 'media-file-fixer' ),
				'severity'   => Severity::WARNING,
				'group'      => self::GROUP_THUMBNAILS,
				'root_cause' => __( 'The original image exists, but a thumbnail WordPress expects is missing.', 'media-file-fixer' ),
			),
			self::DEAD_EXTERNAL_FILE       => array(
				'label'      => __( 'Dead external file', 'media-file-fixer' ),
				'severity'   => Severity::CRITICAL,
				'group'      => self::GROUP_EXTERNAL,
				'root_cause' => __( 'The file is hosted on another website and can no longer be loaded from there.', 'media-file-fixer' ),
			),
			self::AT_RISK_EXTERNAL_FILE    => array(
				'label'      => __( 'At-risk external file', 'media-file-fixer' ),
				'severity'   => Severity::WARNING,
				'group'      => self::GROUP_AT_RISK,
				'root_cause' => __( 'The file works today, but it is hosted on another website you do not control, so it can stop working at any time.', 'media-file-fixer' ),
			),
			self::UNVERIFIED_EXTERNAL_FILE => array(
				'label'      => __( 'Could not verify external file', 'media-file-fixer' ),
				'severity'   => Severity::NOTICE,
				'group'      => self::GROUP_EXTERNAL,
				'root_cause' => __( 'The website hosting this file did not let us confirm that it works. It may load for visitors, or it may be temporarily or permanently unavailable.', 'media-file-fixer' ),
			),
			self::OLD_DOMAIN_REFERENCE     => array(
				'label'      => __( 'Old domain reference', 'media-file-fixer' ),
				'severity'   => Severity::WARNING,
				'group'      => self::GROUP_AT_RISK,
				'root_cause' => __( 'The content still points to a previous domain, such as a staging or pre-migration address.', 'media-file-fixer' ),
			),
			self::MISSING_FEATURED_IMAGE   => array(
				'label'      => __( 'Missing featured image', 'media-file-fixer' ),
				'severity'   => Severity::WARNING,
				'group'      => self::GROUP_MISSING,
				'root_cause' => __( 'The content is set to use a featured image that no longer exists.', 'media-file-fixer' ),
			),
			self::ATTACHMENT_MISSING       => array(
				'label'      => __( 'Attachment missing', 'media-file-fixer' ),
				'severity'   => Severity::CRITICAL,
				'group'      => self::GROUP_MISSING,
				'root_cause' => __( 'The content references a Media Library item that has been deleted.', 'media-file-fixer' ),
			),
			self::BROKEN_DOCUMENT          => array(
				'label'      => __( 'Broken document', 'media-file-fixer' ),
				'severity'   => Severity::CRITICAL,
				'group'      => self::GROUP_MISSING,
				'root_cause' => __( 'A linked PDF or downloadable document cannot be found.', 'media-file-fixer' ),
			),
			self::BROKEN_AUDIO_VIDEO       => array(
				'label'      => __( 'Broken audio/video', 'media-file-fixer' ),
				'severity'   => Severity::CRITICAL,
				'group'      => self::GROUP_MISSING,
				'root_cause' => __( 'An audio or video file used in your content cannot be found.', 'media-file-fixer' ),
			),
			self::INVALID_MEDIA_PATH       => array(
				'label'      => __( 'Invalid media path', 'media-file-fixer' ),
				'severity'   => Severity::WARNING,
				'group'      => self::GROUP_MISSING,
				'root_cause' => __( 'The stored file path is malformed or points outside your uploads folder.', 'media-file-fixer' ),
			),
			self::MISSING_GENERATED_SIZE   => array(
				'label'      => __( 'Missing generated size', 'media-file-fixer' ),
				'severity'   => Severity::NOTICE,
				'group'      => self::GROUP_THUMBNAILS,
				'root_cause' => __( 'An image size registered by your theme or plugins was never generated for this image.', 'media-file-fixer' ),
			),
		);
	}

	/**
	 * Returns one issue type definition.
	 *
	 * @param string $type Issue type key.
	 * @return array{label: string, severity: string, group: string, root_cause: string}|null
	 */
	public static function get( string $type ): ?array {
		$all = self::all();

		return $all[ $type ] ?? null;
	}

	/**
	 * Filter groups with labels, in display order.
	 *
	 * @return array<string, string>
	 */
	public static function groups(): array {
		return array(
			self::GROUP_MISSING    => __( 'Missing Files', 'media-file-fixer' ),
			self::GROUP_EXTERNAL   => __( 'External', 'media-file-fixer' ),
			self::GROUP_THUMBNAILS => __( 'Thumbnails', 'media-file-fixer' ),
			self::GROUP_AT_RISK    => __( 'At Risk', 'media-file-fixer' ),
		);
	}
}
