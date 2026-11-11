<?php
/**
 * What is known about the file that needs replacing.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Repair\Candidates;

use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Media\MediaTypes;

defined( 'ABSPATH' ) || exit;

/**
 * The broken file, reduced to the facts a replacement can be compared against.
 *
 * Everything here comes from the resource row the scanner already stored: its address, file name,
 * media type and the attachment it belonged to. Nothing is fetched and no file is opened. When the
 * missing file has no name at all — a featured image whose attachment was deleted, recorded as
 * `attachment:<id>` — there is nothing honest to compare, and `from_resource()` says so with null
 * instead of suggesting files at random.
 */
final class ReplacementTarget {

	/**
	 * Resource ID.
	 *
	 * @var int
	 */
	public $resource_id;

	/**
	 * Attachment the missing file belonged to (0 when none). Never suggested back.
	 *
	 * @var int
	 */
	public $attachment_id;

	/**
	 * Canonical address of the missing file ('' when it has none).
	 *
	 * @var string
	 */
	public $url;

	/**
	 * MediaTypes value.
	 *
	 * @var string
	 */
	public $media_type;

	/**
	 * The file name, parsed.
	 *
	 * @var FileName
	 */
	public $file;

	/**
	 * Uploads month folder (`2024/05`), or '' when the address has none.
	 *
	 * @var string
	 */
	public $folder = '';

	/**
	 * Constructor.
	 *
	 * @param int      $resource_id   Resource ID.
	 * @param int      $attachment_id Attachment ID.
	 * @param string   $url           Address.
	 * @param string   $media_type    MediaTypes value.
	 * @param FileName $file          File name.
	 */
	public function __construct( int $resource_id, int $attachment_id, string $url, string $media_type, FileName $file ) {
		$this->resource_id   = $resource_id;
		$this->attachment_id = max( 0, $attachment_id );
		$this->url           = $url;
		$this->media_type    = $media_type;
		$this->file          = $file;
		$this->folder        = self::month_folder( $url );
	}

	/**
	 * The target for a resource, or null when it has nothing to match on.
	 *
	 * @param MediaResource $media Resource.
	 * @return self|null
	 */
	public static function from_resource( MediaResource $media ): ?self {
		$url  = (string) $media->url;
		$name = '' !== (string) $media->file_name ? (string) $media->file_name : (string) wp_parse_url( $url, PHP_URL_PATH );
		$file = FileName::parse( rawurldecode( $name ) );

		if ( '' === $file->family || '' === $file->extension ) {
			return null;
		}

		$type = (string) $media->media_type;

		if ( '' === $type || MediaTypes::OTHER === $type ) {
			$type = (string) ( MediaTypes::from_extension( $file->extension ) ?? MediaTypes::OTHER );
		}

		// Without a known kind of media the "never suggest the wrong type" rule cannot be applied,
		// so nothing is suggested at all.
		if ( MediaTypes::OTHER === $type ) {
			return null;
		}

		return new self( (int) $media->id, (int) $media->attachment_id, $url, $type, $file );
	}

	/**
	 * The `YYYY/MM` uploads folder in an address or path, or ''.
	 *
	 * @param string $path Address or uploads-relative path.
	 * @return string
	 */
	public static function month_folder( string $path ): string {
		$path = (string) wp_parse_url( $path, PHP_URL_PATH );

		return 1 === preg_match( '#(?:^|/)(\d{4}/\d{2})/[^/]+$#', $path, $match ) ? $match[1] : '';
	}
}
