<?php
/**
 * Discovery sink contract.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Usage;

defined( 'ABSPATH' ) || exit;

/**
 * Receives what reference providers find. Providers only discover; the sink owns normalization,
 * identity, deduplication and persistence (CLAUDE.md "Normalization pipeline").
 */
interface DiscoverySinkInterface {

	/**
	 * A URL written at a location.
	 *
	 * @param string        $url      URL exactly as stored (entities decoded).
	 * @param ReferenceData $location Location; `raw_value` should equal the stored URL.
	 * @param string|null   $media_hint        Expected media type from context, or null.
	 * @param bool          $require_extension Ignore the URL unless it has a supported media extension.
	 * @return void
	 */
	public function add_url( string $url, ReferenceData $location, ?string $media_hint = null, bool $require_extension = false ): void;

	/**
	 * An attachment referenced by ID at a location (featured image, block ID, Media Library record).
	 *
	 * @param int                  $attachment_id Attachment ID.
	 * @param ReferenceData        $location      Location.
	 * @param array<string, mixed> $known         Optional known data: attached_file, mime_type, exists.
	 * @return void
	 */
	public function add_attachment( int $attachment_id, ReferenceData $location, array $known = array() ): void;

	/**
	 * A content item that could not be processed. Must not contain content or personal data.
	 *
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object ID.
	 * @param string $reason      Short reason (exception class or code).
	 * @return void
	 */
	public function item_error( string $object_type, int $object_id, string $reason ): void;
}
