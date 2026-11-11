<?php
/**
 * Human labels for usage locations.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Usage;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the stored reference vocabulary (provider, source, `field_path`) into readable text.
 *
 * Pure presentation: no database, no WordPress objects. Providers added later (WooCommerce,
 * Elementor, ACF) register their own wording through `media_file_fixer_usage_source_labels`
 * and `media_file_fixer_usage_occurrence` instead of changing this class.
 */
class UsageLabels {

	/**
	 * Labels of the core reference sources.
	 *
	 * @return array<string, string> Source key => label.
	 */
	public static function sources(): array {
		$sources = array(
			'post_content'    => __( 'Post content', 'media-file-fixer' ),
			'featured_image'  => __( 'Featured image', 'media-file-fixer' ),
			'media_library'   => __( 'Media Library record', 'media-file-fixer' ),
			'elementor_image' => __( 'Elementor', 'media-file-fixer' ),
		);

		/**
		 * Filters the labels of reference sources shown in usage lists.
		 *
		 * @since 0.4.0
		 *
		 * @param array<string, string> $sources Source key => label.
		 */
		$filtered = apply_filters( 'media_file_fixer_usage_source_labels', $sources );

		return is_array( $filtered ) ? $filtered : $sources;
	}

	/**
	 * Label of one source, falling back to a readable form of the stored key.
	 *
	 * @param string $source   Source key.
	 * @param string $provider Provider key (context for extensions).
	 * @return string
	 */
	public static function source_label( string $source, string $provider = '' ): string {
		$sources = self::sources();

		if ( isset( $sources[ $source ] ) ) {
			return (string) $sources[ $source ];
		}

		unset( $provider );

		return self::humanize( $source );
	}

	/**
	 * Where inside the content the reference sits ("Image block · img · src"), or '' when the
	 * source label already says everything (a featured image has one location per post).
	 *
	 * @param array<string, mixed> $field_path Stored locator.
	 * @param string               $source     Source key.
	 * @return string
	 */
	public static function occurrence_label( array $field_path, string $source = '' ): string {
		$parts = array();

		if ( 'elementor_image' === $source ) {
			// A widget, not a tag and an attribute: the person edits it as one thing in Elementor.
			$parts[] = __( 'Image widget', 'media-file-fixer' );

			if ( isset( $field_path['size'] ) && is_string( $field_path['size'] ) && '' !== $field_path['size'] ) {
				$parts[] = $field_path['size'];
			}

			/** This filter is documented below. */
			return (string) apply_filters( 'media_file_fixer_usage_occurrence', implode( ' · ', $parts ), $field_path, $source );
		}

		if ( isset( $field_path['name'] ) && is_string( $field_path['name'] ) ) {
			/* translators: %s: Block name, e.g. "Image". */
			$parts[] = sprintf( __( '%s block', 'media-file-fixer' ), self::block_label( $field_path['name'] ) );
		}

		if ( isset( $field_path['tag'] ) && is_string( $field_path['tag'] ) ) {
			$index   = isset( $field_path['index'] ) ? (int) $field_path['index'] : 0;
			$parts[] = $index > 0
				/* translators: 1: HTML tag name, 2: Position of the tag in the content. */
				? sprintf( _x( '%1$s #%2$s', 'HTML tag and its position in the content', 'media-file-fixer' ), $field_path['tag'], number_format_i18n( $index + 1 ) )
				: (string) $field_path['tag'];
		}

		if ( isset( $field_path['attr'] ) && is_string( $field_path['attr'] ) ) {
			$parts[] = self::attribute_label( $field_path['attr'], isset( $field_path['candidate'] ) ? (int) $field_path['candidate'] : null );
		}

		$label = implode( ' · ', array_filter( $parts ) );

		/**
		 * Filters the occurrence description of one usage location.
		 *
		 * @since 0.4.0
		 *
		 * @param string               $label      Description ('' when there is nothing to add).
		 * @param array<string, mixed> $field_path Stored locator.
		 * @param string               $source     Source key.
		 */
		return (string) apply_filters( 'media_file_fixer_usage_occurrence', $label, $field_path, $source );
	}

	/**
	 * Readable block name ("core/media-text" → "Media & Text").
	 *
	 * @param string $name Block name.
	 * @return string
	 */
	public static function block_label( string $name ): string {
		$known = array(
			'core/image'      => __( 'Image', 'media-file-fixer' ),
			'core/gallery'    => __( 'Gallery', 'media-file-fixer' ),
			'core/cover'      => __( 'Cover', 'media-file-fixer' ),
			'core/media-text' => __( 'Media & Text', 'media-file-fixer' ),
			'core/file'       => __( 'File', 'media-file-fixer' ),
			'core/video'      => __( 'Video', 'media-file-fixer' ),
			'core/audio'      => __( 'Audio', 'media-file-fixer' ),
			'core/html'       => __( 'Custom HTML', 'media-file-fixer' ),
			'core/paragraph'  => __( 'Paragraph', 'media-file-fixer' ),
		);

		if ( isset( $known[ $name ] ) ) {
			return (string) $known[ $name ];
		}

		$position = strpos( $name, '/' );

		return self::humanize( false === $position ? $name : substr( $name, $position + 1 ) );
	}

	/**
	 * Readable attribute of an occurrence ("srcset" plus its entry, "src", "inline style").
	 *
	 * @param string   $attribute Attribute name.
	 * @param int|null $candidate Zero-based srcset entry, when the attribute holds several URLs.
	 * @return string
	 */
	private static function attribute_label( string $attribute, ?int $candidate = null ): string {
		if ( 'srcset' === $attribute && null !== $candidate ) {
			/* translators: %s: Position of the entry inside the srcset attribute. */
			return sprintf( __( 'srcset entry %s', 'media-file-fixer' ), number_format_i18n( $candidate + 1 ) );
		}

		$known = array(
			'style'     => __( 'inline style', 'media-file-fixer' ),
			'mediaLink' => __( 'media link', 'media-file-fixer' ),
			'mediaId'   => __( 'media ID', 'media-file-fixer' ),
			'id'        => __( 'block ID', 'media-file-fixer' ),
			'ids'       => __( 'gallery IDs', 'media-file-fixer' ),
		);

		return isset( $known[ $attribute ] ) ? (string) $known[ $attribute ] : $attribute;
	}

	/**
	 * "post_content" → "Post content".
	 *
	 * @param string $key Stored key.
	 * @return string
	 */
	private static function humanize( string $key ): string {
		$text = trim( str_replace( array( '_', '-', '.' ), ' ', $key ) );

		return '' === $text ? '' : ucfirst( $text );
	}
}
