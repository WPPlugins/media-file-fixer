<?php
/**
 * One media occurrence found in stored content.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner\Content;

defined( 'ABSPATH' ) || exit;

/**
 * An independently editable place in content that points at media, before normalization.
 */
final class ContentOccurrence {

	const KIND_URL        = 'url';
	const KIND_ATTACHMENT = 'attachment';

	/**
	 * KIND_URL or KIND_ATTACHMENT.
	 *
	 * @var string
	 */
	public $kind;

	/**
	 * Raw URL as stored (entities decoded) or attachment ID string.
	 *
	 * @var string
	 */
	public $value;

	/**
	 * Deterministic locator inside the field (block path, tag, index, attribute, candidate).
	 *
	 * @var array<string, mixed>
	 */
	public $field_path;

	/**
	 * Expected media type from context (e.g. img → image), or null.
	 *
	 * @var string|null
	 */
	public $media_hint;

	/**
	 * Whether the URL must have a supported media extension to count (links, embeds, inline CSS).
	 *
	 * @var bool
	 */
	public $require_extension;

	/**
	 * Attachment ID explicitly associated in content (wp-image-N class, data-id, block attribute).
	 *
	 * @var int|null
	 */
	public $attachment_id;

	/**
	 * Constructor.
	 *
	 * @param string               $kind              Kind.
	 * @param string               $value             Value.
	 * @param array<string, mixed> $field_path        Locator.
	 * @param string|null          $media_hint        Media type hint.
	 * @param bool                 $require_extension Extension required.
	 * @param int|null             $attachment_id     Attachment hint.
	 */
	public function __construct( string $kind, string $value, array $field_path, ?string $media_hint = null, bool $require_extension = false, ?int $attachment_id = null ) {
		$this->kind              = $kind;
		$this->value             = $value;
		$this->field_path        = $field_path;
		$this->media_hint        = $media_hint;
		$this->require_extension = $require_extension;
		$this->attachment_id     = $attachment_id;
	}
}
