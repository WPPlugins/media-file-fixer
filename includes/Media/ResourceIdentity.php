<?php
/**
 * Resource identity value object.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Stable identity of a media resource (CLAUDE.md ADR-024).
 *
 * - URL usages: identity from the normalized URL ("local:/path" or "external:https://…").
 * - ID-only usages: "attachment:<id>" or "attachment:<id>:<size>".
 */
final class ResourceIdentity {

	const TYPE_URL        = 'url';
	const TYPE_ATTACHMENT = 'attachment';

	/**
	 * Identity type.
	 *
	 * @var string
	 */
	private $type;

	/**
	 * Identity string.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * ResourceLocation value.
	 *
	 * @var string
	 */
	private $location;

	/**
	 * Normalized URL (URL identities only).
	 *
	 * @var NormalizedUrl|null
	 */
	private $url;

	/**
	 * Attachment ID (attachment identities only).
	 *
	 * @var int|null
	 */
	private $attachment_id;

	/**
	 * Image size name (attachment identities only).
	 *
	 * @var string|null
	 */
	private $size_name;

	/**
	 * Constructor (use the named factories).
	 *
	 * @param string             $type          Identity type.
	 * @param string             $key           Identity string.
	 * @param string             $location      ResourceLocation value.
	 * @param NormalizedUrl|null $url           Normalized URL.
	 * @param int|null           $attachment_id Attachment ID.
	 * @param string|null        $size_name     Size name.
	 */
	private function __construct( string $type, string $key, string $location, ?NormalizedUrl $url, ?int $attachment_id, ?string $size_name ) {
		$this->type          = $type;
		$this->key           = $key;
		$this->location      = $location;
		$this->url           = $url;
		$this->attachment_id = $attachment_id;
		$this->size_name     = $size_name;
	}

	/**
	 * Identity for a URL usage.
	 *
	 * @param NormalizedUrl $url Normalized URL.
	 * @return self
	 */
	public static function from_url( NormalizedUrl $url ): self {
		return new self( self::TYPE_URL, $url->identity(), $url->location(), $url, null, null );
	}

	/**
	 * Identity for an attachment referenced by ID.
	 *
	 * @param int         $attachment_id Attachment ID (> 0).
	 * @param string|null $size_name     Optional registered size name.
	 * @return self
	 * @throws \InvalidArgumentException For invalid IDs or size names.
	 */
	public static function for_attachment( int $attachment_id, ?string $size_name = null ): self {
		if ( $attachment_id <= 0 ) {
			throw new \InvalidArgumentException( 'Attachment ID must be positive.' );
		}

		if ( null !== $size_name && ! preg_match( '/^[A-Za-z0-9_\-]{1,64}$/', $size_name ) ) {
			throw new \InvalidArgumentException( 'Invalid image size name.' );
		}

		$key = 'attachment:' . $attachment_id . ( null === $size_name ? '' : ':' . $size_name );

		return new self( self::TYPE_ATTACHMENT, $key, ResourceLocation::LOCAL, null, $attachment_id, $size_name );
	}

	/**
	 * Identity type.
	 *
	 * @return string
	 */
	public function type(): string {
		return $this->type;
	}

	/**
	 * Identity string.
	 *
	 * @return string
	 */
	public function key(): string {
		return $this->key;
	}

	/**
	 * SHA-256 hex of the identity string (resources.identity_hash).
	 *
	 * @return string
	 */
	public function hash(): string {
		return hash( 'sha256', $this->key );
	}

	/**
	 * ResourceLocation value.
	 *
	 * @return string
	 */
	public function location(): string {
		return $this->location;
	}

	/**
	 * Normalized URL for URL identities.
	 *
	 * @return NormalizedUrl|null
	 */
	public function url(): ?NormalizedUrl {
		return $this->url;
	}

	/**
	 * Attachment ID for attachment identities.
	 *
	 * @return int|null
	 */
	public function attachment_id(): ?int {
		return $this->attachment_id;
	}

	/**
	 * Size name for attachment identities.
	 *
	 * @return string|null
	 */
	public function size_name(): ?string {
		return $this->size_name;
	}
}
