<?php
/**
 * What is known about one Media Library file that might replace the missing one.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair\Candidates;

use MediaFileFixer\Media\MediaTypes;

defined( 'ABSPATH' ) || exit;

/**
 * One attachment, read from rows the matcher already loaded in one batch.
 *
 * Only the **original** of an image is ever a candidate. Its generated sizes are recorded as facts
 * about the original — "this image has a 300 × 200 size called photo-300x200.jpg" — and are never
 * offered as replacements in their own right. WordPress serves sizes from the original, and the
 * repair rebuilds the size list from it, so suggesting a size file would be suggesting a part of an
 * image instead of the image.
 */
final class CandidateFile {

	/**
	 * Attachment ID.
	 *
	 * @var int
	 */
	public $id;

	/**
	 * Title.
	 *
	 * @var string
	 */
	public $title;

	/**
	 * Slug.
	 *
	 * @var string
	 */
	public $slug;

	/**
	 * MIME type.
	 *
	 * @var string
	 */
	public $mime_type;

	/**
	 * Post status.
	 *
	 * @var string
	 */
	public $status;

	/**
	 * Uploads-relative attached file.
	 *
	 * @var string
	 */
	public $attached_file;

	/**
	 * The attached file's name, parsed.
	 *
	 * @var FileName
	 */
	public $file;

	/**
	 * Name of the original before WordPress scaled it (`original_image`), when there is one.
	 *
	 * @var FileName|null
	 */
	public $original = null;

	/**
	 * Width of the original, or 0.
	 *
	 * @var int
	 */
	public $width = 0;

	/**
	 * Height of the original, or 0.
	 *
	 * @var int
	 */
	public $height = 0;

	/**
	 * Generated sizes: file name (lower-cased) => [width, height].
	 *
	 * @var array<string, array{0: int, 1: int}>
	 */
	public $sizes = array();

	/**
	 * Uploads month folder, or ''.
	 *
	 * @var string
	 */
	public $folder;

	/**
	 * Upload date (UTC).
	 *
	 * @var string
	 */
	public $date_gmt;

	/**
	 * Builds a candidate from its loaded rows.
	 *
	 * @param int                  $id       Attachment ID.
	 * @param array<string, mixed> $details  Row from `WordPressContentRepository::attachment_details()`.
	 * @param array<string, mixed> $metadata `_wp_attachment_metadata`, or an empty array.
	 * @return self
	 */
	public static function from_rows( int $id, array $details, array $metadata ): self {
		$candidate                = new self();
		$candidate->id            = $id;
		$candidate->title         = (string) ( $details['title'] ?? '' );
		$candidate->slug          = (string) ( $details['slug'] ?? '' );
		$candidate->mime_type     = strtolower( (string) ( $details['mime_type'] ?? '' ) );
		$candidate->status        = (string) ( $details['status'] ?? '' );
		$candidate->attached_file = (string) ( $details['attached_file'] ?? '' );
		$candidate->file          = FileName::parse( $candidate->attached_file );
		$candidate->folder        = ReplacementTarget::month_folder( $candidate->attached_file );
		$candidate->date_gmt      = (string) ( $details['date_gmt'] ?? '' );
		$candidate->width         = isset( $metadata['width'] ) ? max( 0, (int) $metadata['width'] ) : 0;
		$candidate->height        = isset( $metadata['height'] ) ? max( 0, (int) $metadata['height'] ) : 0;

		if ( ! empty( $metadata['original_image'] ) && is_string( $metadata['original_image'] ) ) {
			$candidate->original = FileName::parse( $metadata['original_image'] );
		}

		foreach ( (array) ( $metadata['sizes'] ?? array() ) as $size ) {
			if ( is_array( $size ) && ! empty( $size['file'] ) && is_string( $size['file'] ) ) {
				$candidate->sizes[ strtolower( wp_basename( $size['file'] ) ) ] = array( (int) ( $size['width'] ?? 0 ), (int) ( $size['height'] ?? 0 ) );
			}
		}

		return $candidate;
	}

	/**
	 * The kind of media, from the file's extension (the same reading the repair uses).
	 *
	 * @return string MediaTypes value.
	 */
	public function media_type(): string {
		return (string) ( MediaTypes::from_extension( $this->file->extension ) ?? MediaTypes::OTHER );
	}

	/**
	 * The name of the original this attachment was made from.
	 *
	 * WordPress keeps the pre-scaling name in `original_image`; otherwise the attached file's own
	 * family name is the original's.
	 *
	 * @return string
	 */
	public function original_name(): string {
		return null !== $this->original ? $this->original->basename : $this->file->original();
	}

	/**
	 * Whether the original or one of its generated sizes has exactly these dimensions.
	 *
	 * @param int $width  Width.
	 * @param int $height Height.
	 * @return bool
	 */
	public function has_dimensions( int $width, int $height ): bool {
		if ( $width < 1 || $height < 1 ) {
			return false;
		}

		if ( $this->width === $width && $this->height === $height ) {
			return true;
		}

		foreach ( $this->sizes as $size ) {
			if ( $size[0] === $width && $size[1] === $height ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the original has the same proportions as a width and height, within 1 %.
	 *
	 * WordPress crops some sizes to a fixed shape, so this is only meaningful against a size that
	 * keeps proportions; the matcher treats it as supporting evidence, never as identification.
	 *
	 * @param int $width  Width.
	 * @param int $height Height.
	 * @return bool
	 */
	public function has_proportions( int $width, int $height ): bool {
		if ( $width < 1 || $height < 1 || $this->width < 1 || $this->height < 1 ) {
			return false;
		}

		$theirs = $width / $height;
		$mine   = $this->width / $this->height;

		return abs( $mine - $theirs ) / $theirs <= 0.01;
	}
}
