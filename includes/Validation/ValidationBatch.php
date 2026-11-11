<?php
/**
 * Data prefetched for one validation batch.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Validation;

defined( 'ABSPATH' ) || exit;

/**
 * Attachment rows, metadata and old-domain file owners loaded with batched queries (no N+1).
 */
final class ValidationBatch {

	/**
	 * Attachment facts by ID: post_type, mime_type, attached_file.
	 *
	 * @var array<int, array{post_type: string, mime_type: string, attached_file: string}>
	 */
	public $attachments = array();

	/**
	 * Attachment metadata by ID.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $metadata = array();

	/**
	 * Uploads-relative file => owning attachment, for external URLs under an uploads-like path.
	 *
	 * @var array<string, array{attachment_id: int, size_name: string|null}>
	 */
	public $old_domain_owners = array();
}
