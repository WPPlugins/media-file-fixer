<?php
/**
 * Makes a repaired image element describe the replacement attachment, not the old one.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

defined( 'ABSPATH' ) || exit;

/**
 * Finishes an image repair by bringing the rest of the image's markup in line with the file it now
 * points at.
 *
 * Replacing the URLs inside an `<img>` is not enough to make a page right again. WordPress stores
 * several pieces of information about the same image next to each other, and they have to agree:
 *
 * - `src` — the address the browser loads (repaired by {@see ContentRewriter}).
 * - `srcset` and `sizes` — the responsive variants, one per generated size.
 * - `width` and `height` — the dimensions of the file in `src`.
 * - `class="wp-image-123"` — which attachment this is, which is how WordPress finds the metadata it
 *   needs to work the others out.
 * - a block's `id` attribute in the block delimiter, which is what the editor reads.
 *
 * Leave the attachment ID pointing at a file that was deleted and every one of those derived values
 * is stale: the responsive variants still name files that are gone, so a browser choosing one of
 * them shows a broken image even though `src` itself is fine, and WordPress cannot work them out
 * again because the attachment it is told to read no longer exists.
 *
 * This class therefore does two things, both of them narrow:
 *
 * 1. On the elements a repair has just pointed at the replacement, it swaps the attachment class
 *    over and rewrites the derived attributes — each value taken from WordPress's own functions for
 *    the replacement, and only for attributes the markup already had.
 * 2. It retargets the attachment ID inside block delimiters, so the editor opens the block on the
 *    replacement instead of on something that no longer exists.
 *
 * Nothing here searches for a URL and replaces it. An element is only touched when its `src` already
 * holds the exact replacement address *and* it still claims to be the old attachment — a combination
 * that only exists on an element the repair itself has just written.
 */
class ImageMarkupRewriter {

	/**
	 * Points image elements at a replacement attachment and rewrites what WordPress derives from it.
	 *
	 * The derived attributes are rewritten rather than deleted. Deleting them and letting
	 * `wp_filter_content_tags()` put them back would work on the front end, but only there: a theme
	 * reading `get_the_content()`, the REST API, a feed or a search index all see the stored markup,
	 * and that markup should be right on its own. Rewriting also keeps the document's shape — an
	 * attribute is only touched if it was already there, so content that never carried a `srcset`
	 * does not acquire one.
	 *
	 * Every value comes from WordPress's own functions for the replacement attachment, so the result
	 * is what core would have written for that image.
	 *
	 * @param string $content        Content whose URLs have already been repaired.
	 * @param string $new_url        Address the repair wrote into `src`.
	 * @param int    $old_attachment Attachment the markup still claims to show.
	 * @param int    $new_attachment Attachment it should claim to show.
	 * @return array{content: string, elements: int} Updated content and how many elements changed.
	 */
	public function retarget_elements( string $content, string $new_url, int $old_attachment, int $new_attachment ): array {
		if ( $old_attachment < 1 || $new_attachment < 1 || '' === $new_url || false === strpos( $content, '<' ) ) {
			return array(
				'content'  => $content,
				'elements' => 0,
			);
		}

		$processor = new \WP_HTML_Tag_Processor( $content );
		$old_class = 'wp-image-' . $old_attachment;
		$derived   = $this->derived_attributes( $new_attachment );
		$changed   = 0;

		while ( $processor->next_tag( array( 'tag_name' => 'IMG' ) ) ) {
			if ( ! $this->is_repaired_element( $processor, $new_url, $old_class ) ) {
				continue;
			}

			// The element is this attachment's now, so the metadata WordPress reads is the right one.
			$processor->remove_class( $old_class );
			$processor->add_class( 'wp-image-' . $new_attachment );

			foreach ( $derived as $attribute => $value ) {
				if ( null === $processor->get_attribute( $attribute ) ) {
					// Not in this markup to begin with; adding it is not this repair's business.
					continue;
				}

				if ( null === $value ) {
					$processor->remove_attribute( $attribute );
					continue;
				}

				$processor->set_attribute( $attribute, $value );
			}

			++$changed;
		}//end while

		return array(
			'content'  => 0 === $changed ? $content : $processor->get_updated_html(),
			'elements' => $changed,
		);
	}

	/**
	 * What WordPress derives from an attachment for a full-size image: its variants and dimensions.
	 *
	 * A null value means there is nothing correct to put there, so the attribute is removed instead of
	 * being left describing the file that was replaced.
	 *
	 * @param int $attachment_id Replacement attachment.
	 * @return array<string, string|null>
	 */
	private function derived_attributes( int $attachment_id ): array {
		$srcset = wp_get_attachment_image_srcset( $attachment_id, 'full' );
		$sizes  = wp_get_attachment_image_sizes( $attachment_id, 'full' );
		$meta   = wp_get_attachment_metadata( $attachment_id );
		$width  = is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : 0;
		$height = is_array( $meta ) && isset( $meta['height'] ) ? (int) $meta['height'] : 0;

		return array(
			'srcset' => is_string( $srcset ) && '' !== $srcset ? $srcset : null,
			'sizes'  => is_string( $sizes ) && '' !== $sizes ? $sizes : null,
			'width'  => $width > 0 ? (string) $width : null,
			'height' => $height > 0 ? (string) $height : null,
		);
	}

	/**
	 * Whether this element is one the repair has just pointed at the replacement.
	 *
	 * Both halves are required: the address the repair wrote, and the attachment the markup still
	 * claims. An element the repair did not touch still holds its old address and is left alone.
	 *
	 * @param \WP_HTML_Tag_Processor $processor Processor positioned on an `img`.
	 * @param string                 $new_url   Address the repair wrote.
	 * @param string                 $old_class Attachment class the markup should still carry.
	 * @return bool
	 */
	private function is_repaired_element( \WP_HTML_Tag_Processor $processor, string $new_url, string $old_class ): bool {
		$src = $processor->get_attribute( 'src' );

		if ( ! is_string( $src ) || trim( $src ) !== $new_url ) {
			return false;
		}

		return $processor->has_class( $old_class );
	}

	/**
	 * Retargets an attachment ID held in block delimiters (what the editor reads).
	 *
	 * Only the numeric `id` and `mediaId` attributes of the attachment being replaced are changed, and
	 * only inside block delimiter comments — never in the markup or anywhere else in the content.
	 *
	 * @param string $content        Content.
	 * @param int    $old_attachment Attachment being replaced.
	 * @param int    $new_attachment Replacement attachment.
	 * @return array{content: string, blocks: int} Updated content and how many attributes changed.
	 */
	public function retarget_block_ids( string $content, int $old_attachment, int $new_attachment ): array {
		$unchanged = array(
			'content' => $content,
			'blocks'  => 0,
		);

		if ( $old_attachment < 1 || $new_attachment < 1 || false === strpos( $content, '<!-- wp:' ) ) {
			return $unchanged;
		}

		$changed = 0;
		$updated = preg_replace_callback(
			// A block delimiter comment and nothing else.
			'/<!--\s+\/?wp:.*?-->/s',
			static function ( array $delimiter ) use ( $old_attachment, $new_attachment, &$changed ): string {
				$replaced = preg_replace(
					'/"(id|mediaId)":' . $old_attachment . '(?=[,}\s])/',
					'"$1":' . $new_attachment,
					$delimiter[0],
					-1,
					$count
				);

				if ( ! is_string( $replaced ) ) {
					return $delimiter[0];
				}

				$changed += (int) $count;

				return $replaced;
			},
			$content
		);

		if ( ! is_string( $updated ) || 0 === $changed ) {
			return $unchanged;
		}

		// The result has to still be the same blocks, now naming the replacement.
		if ( ! $this->blocks_name_attachment( $updated, $new_attachment ) || $this->blocks_name_attachment( $updated, $old_attachment ) ) {
			return $unchanged;
		}

		return array(
			'content' => $updated,
			'blocks'  => $changed,
		);
	}

	/**
	 * Whether any block in the content carries this attachment in an `id` or `mediaId` attribute.
	 *
	 * @param string $content       Content.
	 * @param int    $attachment_id Attachment ID.
	 * @return bool
	 */
	private function blocks_name_attachment( string $content, int $attachment_id ): bool {
		foreach ( $this->flatten( parse_blocks( $content ) ) as $block ) {
			$attributes = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

			foreach ( array( 'id', 'mediaId' ) as $key ) {
				if ( isset( $attributes[ $key ] ) && is_numeric( $attributes[ $key ] ) && (int) $attributes[ $key ] === $attachment_id ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Every block in the tree, inner blocks included.
	 *
	 * @param array<int, mixed> $blocks Parsed blocks.
	 * @return array<int, array<string, mixed>>
	 */
	private function flatten( array $blocks ): array {
		$flat = array();

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$flat[] = $block;

			if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$flat = array_merge( $flat, $this->flatten( $block['innerBlocks'] ) );
			}
		}

		return $flat;
	}
}
