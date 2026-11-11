<?php
/**
 * Local media validation (facts only).
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Validation;

use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Media\MediaTypes;
use MediaFileFixer\Media\ResourceIdentity;

defined( 'ABSPATH' ) || exit;

/**
 * Checks this site's media with WordPress data and the filesystem: attachment exists, physical file
 * exists (inside a known root), attachment metadata, generated sizes, URL ↔ attachment mapping, and
 * cheap document sanity (empty file, PDF signature in the first kilobyte). Never renders or parses
 * media (SVG included) and never reads more than 1 KB of a file.
 */
class LocalValidator {

	const MAX_SIZES = 50;

	/**
	 * Path mapper.
	 *
	 * @var LocalPaths
	 */
	private $paths;

	/**
	 * Constructor.
	 *
	 * @param LocalPaths $paths Path mapper.
	 */
	public function __construct( LocalPaths $paths ) {
		$this->paths = $paths;
	}

	/**
	 * Validates a local resource.
	 *
	 * @param MediaResource     $media Resource.
	 * @param ValidationBatch   $batch    Prefetched data.
	 * @param ValidationOptions $options  Options.
	 * @return ValidationResult
	 */
	public function validate( MediaResource $media, ValidationBatch $batch, ValidationOptions $options ): ValidationResult {
		if ( ResourceIdentity::TYPE_ATTACHMENT === $media->identity_type ) {
			return $this->validate_attachment_reference( $media, $batch );
		}

		return $this->validate_file_url( $media, $batch, $options );
	}

	/**
	 * `attachment:<id>` resources: the attachment could not be resolved to a file during discovery.
	 *
	 * @param MediaResource   $media Resource.
	 * @param ValidationBatch $batch    Prefetched data.
	 * @return ValidationResult
	 */
	private function validate_attachment_reference( MediaResource $media, ValidationBatch $batch ): ValidationResult {
		$id    = (int) $media->attachment_id;
		$row   = $batch->attachments[ $id ] ?? null;
		$facts = array(
			'attachment_id'     => $id,
			'attachment_exists' => null !== $row,
			'is_attachment'     => null !== $row && 'attachment' === $row['post_type'],
		);

		if ( ! $facts['is_attachment'] ) {
			return ValidationResult::checked( ValidationResult::KIND_ATTACHMENT, $facts );
		}

		$attached               = trim( (string) $row['attached_file'] );
		$facts['attached_file'] = '' === $attached ? null : $attached;

		if ( '' === $attached ) {
			return ValidationResult::checked( ValidationResult::KIND_ATTACHMENT, $facts );
		}

		$file = $this->paths->uploads_file( $attached );

		if ( null === $file ) {
			return ValidationResult::unchecked( ValidationResult::KIND_ATTACHMENT, 'invalid_attached_file_path', $facts );
		}

		$facts['file_exists'] = $this->paths->is_safe_file( $file );

		return ValidationResult::checked( ValidationResult::KIND_ATTACHMENT, $facts );
	}

	/**
	 * Local URL resources.
	 *
	 * @param MediaResource     $media Resource.
	 * @param ValidationBatch   $batch    Prefetched data.
	 * @param ValidationOptions $options  Options.
	 * @return ValidationResult
	 */
	private function validate_file_url( MediaResource $media, ValidationBatch $batch, ValidationOptions $options ): ValidationResult {
		$url       = (string) $media->url;
		$extension = MediaTypes::extension_of( (string) wp_parse_url( $url, PHP_URL_PATH ) );

		if ( '' === $extension ) {
			// Routes and scripts without a file extension cannot be judged by looking for a file.
			return ValidationResult::unchecked( ValidationResult::KIND_LOCAL_FILE, 'no_file_extension' );
		}

		$mapped = $this->paths->map_url( $url );

		if ( null === $mapped ) {
			return ValidationResult::unchecked( ValidationResult::KIND_LOCAL_FILE, 'unmapped_local_path' );
		}

		$facts = array(
			'root'          => $mapped['root'],
			'relative_path' => $mapped['relative'],
			'extension'     => $extension,
			'file_exists'   => $this->paths->is_safe_file( $mapped['path'] ),
		);

		if ( $facts['file_exists'] ) {
			$size               = @filesize( $mapped['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Unreadable size is reported as null.
			$facts['file_size'] = false === $size ? null : (int) $size;

			if ( 'pdf' === $extension ) {
				$facts['pdf_signature'] = $this->has_pdf_signature( $mapped['path'] );
			}
		}

		if ( null !== $media->attachment_id && 'uploads' === $mapped['root'] ) {
			$facts = array_merge( $facts, $this->attachment_facts( $media, $mapped['relative'], $batch, $options, $facts['file_exists'] ) );
		}

		return ValidationResult::checked( ValidationResult::KIND_LOCAL_FILE, $facts );
	}

	/**
	 * Facts about the attachment a local file URL belongs to.
	 *
	 * @param MediaResource     $media    Resource.
	 * @param string            $relative    Uploads-relative path of the URL.
	 * @param ValidationBatch   $batch       Prefetched data.
	 * @param ValidationOptions $options     Options.
	 * @param bool              $file_exists Whether the URL's file exists.
	 * @return array<string, mixed>
	 */
	private function attachment_facts( MediaResource $media, string $relative, ValidationBatch $batch, ValidationOptions $options, bool $file_exists ): array {
		$id    = (int) $media->attachment_id;
		$row   = $batch->attachments[ $id ] ?? null;
		$facts = array(
			'attachment_id'     => $id,
			'attachment_exists' => null !== $row && 'attachment' === $row['post_type'],
		);

		if ( ! $facts['attachment_exists'] ) {
			return $facts;
		}

		$attached  = trim( (string) $row['attached_file'] );
		$metadata  = $batch->metadata[ $id ] ?? array();
		$directory = false === strrpos( $attached, '/' ) ? '' : substr( $attached, 0, (int) strrpos( $attached, '/' ) + 1 );
		$sizes     = isset( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ? $metadata['sizes'] : array();
		$original  = isset( $metadata['original_image'] ) && is_string( $metadata['original_image'] ) ? $directory . $metadata['original_image'] : null;
		$size_file = null;

		foreach ( $sizes as $name => $size ) {
			if ( is_array( $size ) && isset( $size['file'] ) && $directory . $size['file'] === $relative ) {
				$size_file = (string) $name;
				break;
			}
		}

		$attached_path = '' === $attached ? null : $this->paths->uploads_file( $attached );

		$facts['attached_file']      = '' === $attached ? null : $attached;
		$facts['metadata_exists']    = ! empty( $metadata );
		$facts['is_original']        = $relative === $attached || $relative === $original;
		$facts['size_in_metadata']   = null !== $size_file;
		$facts['maps_to_attachment'] = $facts['is_original'] || null !== $size_file;
		$facts['original_exists']    = null !== $attached_path && $this->paths->is_safe_file( $attached_path );
		$facts['is_image']           = (bool) preg_match( '#^image/(jpe?g|png|gif|webp|avif|heic)$#', (string) $row['mime_type'] );

		if ( null !== $media->size_name ) {
			$facts['size_name'] = $media->size_name;
		}

		// Generated sizes are checked on the attachment's original file only, when it exists.
		if ( ! $options->thumbnails || ! $facts['is_original'] || ! $file_exists || ! $facts['is_image'] ) {
			return $facts;
		}

		if ( ! $facts['metadata_exists'] ) {
			$facts['metadata_missing'] = true;
			return $facts;
		}

		$missing = array();
		$checked = array();

		foreach ( array_slice( $sizes, 0, self::MAX_SIZES, true ) as $name => $size ) {
			if ( ! is_array( $size ) || empty( $size['file'] ) || ! is_string( $size['file'] ) ) {
				continue;
			}

			$file = $directory . $size['file'];

			if ( ! isset( $checked[ $file ] ) ) {
				$path             = $this->paths->uploads_file( $file );
				$checked[ $file ] = null !== $path && $this->paths->is_safe_file( $path );
			}

			if ( ! $checked[ $file ] ) {
				$missing[] = substr( sanitize_key( (string) $name ), 0, 64 );
			}
		}

		$facts['missing_size_files'] = $missing;
		$facts['missing_subsizes']   = $this->missing_subsizes( $id );

		return $facts;
	}

	/**
	 * Registered image sizes WordPress would generate for this image but that are not in its metadata.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string[]
	 */
	private function missing_subsizes( int $attachment_id ): array {
		if ( ! function_exists( 'wp_get_missing_image_subsizes' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$missing = wp_get_missing_image_subsizes( $attachment_id );

		return is_array( $missing ) ? array_slice( array_map( 'sanitize_key', array_keys( $missing ) ), 0, self::MAX_SIZES ) : array();
	}

	/**
	 * Whether a file starts with a PDF header within its first kilobyte (as the PDF specification allows).
	 *
	 * @param string $path File path.
	 * @return bool
	 */
	private function has_pdf_signature( string $path ): bool {
		$head = @file_get_contents( $path, false, null, 0, 1024 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads at most 1 KB of a local upload.

		return is_string( $head ) && false !== strpos( $head, '%PDF-' );
	}
}
