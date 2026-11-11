<?php
/**
 * Reads what is stored at a repaired location right now.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair;

use MediaFileFixer\Usage\ObjectType;

defined( 'ABSPATH' ) || exit;

/**
 * One definition of "what does this field hold at this moment", used both when a repair records
 * what it wrote and when a rollback checks that nothing changed since.
 *
 * Snapshots record `object_type`, `object_id`, `field` and a value format; this class turns that
 * back into the value WordPress stores today, in exactly the form the snapshot was taken in, so the
 * two can be compared byte for byte.
 */
final class FieldState {

	/**
	 * The value stored at a snapshot's location right now, or null when it cannot be read.
	 *
	 * @param string $object_type ObjectType value.
	 * @param int    $object_id   Object ID.
	 * @param string $field       Field name.
	 * @param string $format      Snapshot value format (`raw`, `json`, …).
	 * @return string|null
	 */
	public static function current( string $object_type, int $object_id, string $field, string $format = 'raw' ): ?string {
		if ( ObjectType::POST !== $object_type || $object_id < 1 ) {
			return null;
		}

		$post = get_post( $object_id );

		if ( ! $post instanceof \WP_Post ) {
			return null;
		}

		if ( 'post_content' === $field ) {
			return (string) $post->post_content;
		}

		if ( '_wp_attachment_metadata' === $field ) {
			$metadata = wp_get_attachment_metadata( $object_id, true );

			return (string) wp_json_encode( is_array( $metadata ) ? $metadata : array() );
		}

		$value = get_post_meta( $object_id, $field, true );

		if ( 'json' === $format ) {
			return (string) wp_json_encode( is_array( $value ) ? $value : array() );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Checksum of a stored value, in the form the snapshot table keeps it.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function checksum( string $value ): string {
		return hash( 'sha256', $value );
	}

	/**
	 * Key identifying one repaired place, used to hand snapshot values back to an action.
	 *
	 * A repair that changed several pages holds several `post_content` snapshots, so the field name
	 * alone cannot tell them apart.
	 *
	 * @param string $object_type ObjectType value.
	 * @param int    $object_id   Object ID.
	 * @param string $field       Field name.
	 * @return string
	 */
	public static function key( string $object_type, int $object_id, string $field ): string {
		return $object_type . ':' . $object_id . ':' . $field;
	}
}
