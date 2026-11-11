<?php
/**
 * What counts as one "location" to the person reading the screen.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Usage;

use MediaFileFixer\Database\Entities\Reference;

defined( 'ABSPATH' ) || exit;

/**
 * Groups usage references into the locations a person can actually see and count.
 *
 * The usage index records every independently editable occurrence, which is what a repair needs: an
 * `<img>` holds the original in `src` and each generated size in `srcset`, and all of them have to be
 * rewritten together. But a person looking at the page sees **one image**. Counting references
 * instead produced "All 80 locations now point at the new file." for 16 images — a number that cannot
 * be checked against anything on screen, and that disagreed with the "16 locations" the same issue
 * reported a moment earlier.
 *
 * So the references stay as they are and only the counting changes: every reference inside one image
 * element shares one key, and anything that is a location in its own right — a featured image, a
 * link to a file, a CSS background — keeps its own.
 *
 * One definition, used by the repair engine and by the screens, so a count never disagrees with
 * itself depending on where it was worked out.
 */
final class LocationKey {

	/**
	 * Attributes that describe the same single image.
	 *
	 * @var string[]
	 */
	const IMAGE_ATTRIBUTES = array( 'src', 'srcset' );

	/**
	 * The key of the location a reference belongs to.
	 *
	 * References in the same image element share a key. Everything else gets a key of its own, so it
	 * is counted once and never merged with anything.
	 *
	 * @param Reference $reference Reference.
	 * @return string
	 */
	public static function for_reference( Reference $reference ): string {
		$element = self::element( $reference );

		return null === $element ? 'reference:' . (int) $reference->id : $element;
	}

	/**
	 * The key of the image element a reference sits in, or null when it is not one.
	 *
	 * @param Reference $reference Reference.
	 * @return string|null
	 */
	public static function element( Reference $reference ): ?string {
		if ( '_thumbnail_id' === (string) $reference->field || ObjectType::POST !== (string) $reference->object_type ) {
			return null;
		}

		$path = (array) $reference->field_path;
		$tag  = isset( $path['tag'] ) ? (string) $path['tag'] : '';
		$attr = isset( $path['attr'] ) ? (string) $path['attr'] : '';

		if ( 'img' !== $tag || ! in_array( $attr, self::IMAGE_ATTRIBUTES, true ) ) {
			return null;
		}

		return implode(
			'|',
			array(
				(int) $reference->object_id,
				(string) $reference->field,
				isset( $path['block'] ) ? (string) $path['block'] : '',
				$tag,
				isset( $path['index'] ) ? (string) $path['index'] : '',
			)
		);
	}

	/**
	 * How many locations a set of references is.
	 *
	 * @param Reference[] $references References.
	 * @return int
	 */
	public static function count( array $references ): int {
		$keys = array();

		foreach ( $references as $reference ) {
			if ( $reference instanceof Reference ) {
				$keys[ self::for_reference( $reference ) ] = true;
			}
		}

		return count( $keys );
	}
}
