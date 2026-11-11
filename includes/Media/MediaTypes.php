<?php
/**
 * Media type definitions.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Central media type vocabulary (stored in resources.media_type + presentation). Detection logic arrives in Phase 3.
 */
final class MediaTypes {

	const IMAGE    = 'image';
	const DOCUMENT = 'document';
	const VIDEO    = 'video';
	const AUDIO    = 'audio';
	const OTHER    = 'other';

	/**
	 * Media type definitions.
	 *
	 * @return array<string, array{label: string, icon: string}>
	 */
	public static function all(): array {
		return array(
			self::IMAGE    => array(
				'label' => __( 'Image', 'media-file-fixer' ),
				'icon'  => 'image',
			),
			self::DOCUMENT => array(
				'label' => __( 'Document', 'media-file-fixer' ),
				'icon'  => 'file-text',
			),
			self::VIDEO    => array(
				'label' => __( 'Video', 'media-file-fixer' ),
				'icon'  => 'video',
			),
			self::AUDIO    => array(
				'label' => __( 'Audio', 'media-file-fixer' ),
				'icon'  => 'file',
			),
			self::OTHER    => array(
				'label' => __( 'File', 'media-file-fixer' ),
				'icon'  => 'file',
			),
		);
	}

	/**
	 * Supported file extensions and their media type (Phase 3 discovery scope, CLAUDE.md).
	 *
	 * @return array<string, string>
	 */
	public static function extensions(): array {
		$map = array();

		foreach ( array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'svg', 'bmp', 'ico', 'heic', 'tif', 'tiff' ) as $ext ) {
			$map[ $ext ] = self::IMAGE;
		}

		foreach ( array( 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'csv', 'zip', 'rar', '7z', 'gz' ) as $ext ) {
			$map[ $ext ] = self::DOCUMENT;
		}

		foreach ( array( 'mp3', 'wav', 'ogg', 'oga', 'm4a', 'flac', 'aac' ) as $ext ) {
			$map[ $ext ] = self::AUDIO;
		}

		foreach ( array( 'mp4', 'webm', 'ogv', 'mov', 'm4v', 'avi', 'wmv' ) as $ext ) {
			$map[ $ext ] = self::VIDEO;
		}

		/**
		 * Filters the file extensions Media File Fixer recognises as media, mapped to a media type key.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string, string> $map Extension (lowercase, no dot) => media type.
		 */
		$filtered = function_exists( 'apply_filters' ) ? apply_filters( 'media_file_fixer_media_extensions', $map ) : $map;

		return is_array( $filtered ) ? $filtered : $map;
	}

	/**
	 * Lowercase extension of a URL path or file name ('' when none). Query strings and fragments are ignored.
	 *
	 * @param string $path URL, path or file name.
	 * @return string
	 */
	public static function extension_of( string $path ): string {
		$path = (string) preg_replace( '/[?#].*$/', '', $path );
		$name = (string) substr( $path, (int) strrpos( $path, '/' ) + ( false === strrpos( $path, '/' ) ? 0 : 1 ) );

		if ( ! preg_match( '/\.([A-Za-z0-9]{1,5})$/', $name, $matches ) ) {
			return '';
		}

		return strtolower( $matches[1] );
	}

	/**
	 * Media type for an extension, or null when the extension is not a supported media file.
	 *
	 * @param string $extension Extension without dot.
	 * @return string|null
	 */
	public static function from_extension( string $extension ): ?string {
		$map = self::extensions();
		$ext = strtolower( ltrim( $extension, '.' ) );

		return $map[ $ext ] ?? null;
	}

	/**
	 * Media type from a MIME type (attachments). Unknown types are "other".
	 *
	 * @param string $mime_type MIME type.
	 * @return string
	 */
	public static function from_mime( string $mime_type ): string {
		$mime_type = strtolower( trim( $mime_type ) );

		foreach ( array(
			'image/' => self::IMAGE,
			'video/' => self::VIDEO,
			'audio/' => self::AUDIO,
		) as $prefix => $type ) {
			if ( 0 === strpos( $mime_type, $prefix ) ) {
				return $type;
			}
		}

		if ( 0 === strpos( $mime_type, 'application/' ) || 0 === strpos( $mime_type, 'text/csv' ) ) {
			return self::DOCUMENT;
		}

		return self::OTHER;
	}

	/**
	 * Returns a media type definition, falling back to "other".
	 *
	 * @param string $type Media type key.
	 * @return array{label: string, icon: string}
	 */
	public static function get( string $type ): array {
		$all = self::all();

		return $all[ $type ] ?? $all[ self::OTHER ];
	}
}
