<?php
/**
 * Maps local upload URLs and attachment IDs to Media Library attachments.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner;

use MediaFileFixer\Database\Repositories\WordPressContentRepository;
use MediaFileFixer\Media\NormalizedUrl;

defined( 'ABSPATH' ) || exit;

/**
 * Batch lookups (never one query per URL) used by the discovery pipeline:
 *
 * - uploads-relative path of a local URL;
 * - attachment (and generated size) owning an uploads file, including `-WxH` size variants and
 *   `-scaled` big-image originals;
 * - current file of attachments referenced by ID.
 *
 * Uses the unfiltered uploads base URL so CDN/offload URL filters never turn local files into
 * external identities. Never touches the filesystem (that is Phase 4).
 */
class AttachmentResolver {

	/**
	 * Content repository.
	 *
	 * @var WordPressContentRepository
	 */
	private $content;

	/**
	 * Uploads base URL (no trailing slash) or null when unavailable.
	 *
	 * @var string|null
	 */
	private $base_url;

	/**
	 * Normalized path of the uploads base URL (no trailing slash).
	 *
	 * @var string|null
	 */
	private $base_path = null;

	/**
	 * Constructor.
	 *
	 * @param WordPressContentRepository $content  Content repository.
	 * @param string|null                $base_url Uploads base URL (defaults to wp_upload_dir()).
	 */
	public function __construct( WordPressContentRepository $content, ?string $base_url = null ) {
		$this->content = $content;

		if ( null === $base_url ) {
			$uploads  = wp_upload_dir( null, false );
			$base_url = is_array( $uploads ) && ! empty( $uploads['baseurl'] ) ? (string) $uploads['baseurl'] : null;
		}

		$this->base_url = null === $base_url ? null : rtrim( $base_url, '/' );
	}

	/**
	 * Absolute URL of an uploads-relative file.
	 *
	 * @param string $relative_file `_wp_attached_file` value.
	 * @return string|null Null when the value is unusable.
	 */
	public function url_for_attached_file( string $relative_file ): ?string {
		$relative_file = trim( str_replace( '\\', '/', $relative_file ) );

		if ( '' === $relative_file ) {
			return null;
		}

		if ( preg_match( '#^https?://#i', $relative_file ) ) {
			return $relative_file;
		}

		$uploads = wp_upload_dir( null, false );
		$basedir = is_array( $uploads ) && ! empty( $uploads['basedir'] ) ? rtrim( str_replace( '\\', '/', (string) $uploads['basedir'] ), '/' ) . '/' : null;

		// Legacy absolute paths inside the uploads directory.
		if ( null !== $basedir && 0 === strpos( $relative_file, $basedir ) ) {
			$relative_file = substr( $relative_file, strlen( $basedir ) );
		}

		if ( null === $this->base_url || false !== strpos( '/' . $relative_file . '/', '/../' ) || 0 === strpos( $relative_file, '/' ) ) {
			return null;
		}

		return $this->base_url . '/' . ltrim( $relative_file, '/' );
	}

	/**
	 * Uploads-relative file path of a local URL, or null when the URL is not inside the uploads base.
	 *
	 * @param NormalizedUrl $url     Normalized URL.
	 * @param NormalizedUrl $base    Normalized uploads base URL.
	 * @return string|null Decoded relative path (as stored in `_wp_attached_file`).
	 */
	public static function relative_path( NormalizedUrl $url, NormalizedUrl $base ): ?string {
		if ( ! $url->is_local() || ! $base->is_local() ) {
			return null;
		}

		$prefix = rtrim( $base->path(), '/' ) . '/';

		if ( 0 !== strpos( $url->path(), $prefix ) ) {
			return null;
		}

		$relative = rawurldecode( substr( $url->path(), strlen( $prefix ) ) );

		return '' === $relative || '/' === substr( $relative, -1 ) ? null : $relative;
	}

	/**
	 * Uploads base URL.
	 *
	 * @return string|null
	 */
	public function base_url(): ?string {
		return $this->base_url;
	}

	/**
	 * Attachments owning uploads-relative files.
	 *
	 * @param string[] $relative_files Uploads-relative files.
	 * @return array<string, array{attachment_id: int, size_name: string|null}> File => owner.
	 */
	public function resolve_files( array $relative_files ): array {
		$relative_files = array_values( array_unique( array_filter( array_map( 'strval', $relative_files ) ) ) );

		if ( empty( $relative_files ) ) {
			return array();
		}

		$candidates = array();

		foreach ( $relative_files as $file ) {
			foreach ( self::candidates( $file ) as $candidate ) {
				$candidates[ $candidate ][] = $file;
			}
		}

		$owners   = $this->content->attachment_ids_for_files( array_keys( $candidates ) );
		$result   = array();
		$variants = array();

		foreach ( $relative_files as $file ) {
			foreach ( self::candidates( $file ) as $candidate ) {
				if ( ! isset( $owners[ $candidate ] ) ) {
					continue;
				}

				if ( $candidate === $file ) {
					$result[ $file ] = array(
						'attachment_id' => $owners[ $candidate ],
						'size_name'     => null,
					);
				} else {
					$variants[ $file ] = array( $owners[ $candidate ], $candidate );
				}

				break;
			}
		}

		if ( empty( $variants ) ) {
			return $result;
		}

		$metadata = $this->content->attachment_metadata( array_column( $variants, 0 ) );

		foreach ( $variants as $file => $owner ) {
			$result[ $file ] = array(
				'attachment_id' => $owner[0],
				'size_name'     => self::size_name( $file, $owner[1], $metadata[ $owner[0] ] ?? array() ),
			);
		}

		return $result;
	}

	/**
	 * Current facts of attachments referenced by ID.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return array<int, array{exists: bool, attached_file: string, mime_type: string}>
	 */
	public function resolve_ids( array $ids ): array {
		$found  = $this->content->attachments( $ids );
		$result = array();

		foreach ( array_values( array_unique( array_map( 'intval', $ids ) ) ) as $id ) {
			$row           = $found[ $id ] ?? null;
			$result[ $id ] = array(
				'exists'        => null !== $row && 'attachment' === $row['post_type'],
				'attached_file' => null !== $row && 'attachment' === $row['post_type'] ? $row['attached_file'] : '',
				'mime_type'     => null !== $row ? $row['mime_type'] : '',
			);
		}

		return $result;
	}

	/**
	 * Files that could be the attachment file for a requested file, most specific first.
	 *
	 * @param string $file Uploads-relative file.
	 * @return string[]
	 */
	public static function candidates( string $file ): array {
		$directory  = false === strrpos( $file, '/' ) ? '' : substr( $file, 0, (int) strrpos( $file, '/' ) + 1 );
		$name       = substr( $file, strlen( $directory ) );
		$candidates = array( $file );

		if ( preg_match( '/^(.+)\.([A-Za-z0-9]+)$/', $name, $parts ) ) {
			list( , $stem, $extension ) = $parts;

			if ( preg_match( '/^(.+)-\d+x\d+$/', $stem, $size ) ) {
				$candidates[] = $directory . $size[1] . '.' . $extension;
				$candidates[] = $directory . $size[1] . '-scaled.' . $extension;
			} elseif ( ! preg_match( '/-scaled$/', $stem ) ) {
				// The requested file may be the pre-scale original of a "-scaled" attachment.
				$candidates[] = $directory . $stem . '-scaled.' . $extension;
			}
		}

		return array_values( array_unique( $candidates ) );
	}

	/**
	 * Generated size name for a file variant, from attachment metadata.
	 *
	 * @param string               $file          Requested file.
	 * @param string               $attached_file Attachment's file.
	 * @param array<string, mixed> $metadata      Attachment metadata.
	 * @return string|null
	 */
	private static function size_name( string $file, string $attached_file, array $metadata ): ?string {
		$basename = wp_basename( $file );

		foreach ( (array) ( $metadata['sizes'] ?? array() ) as $name => $size ) {
			if ( is_array( $size ) && isset( $size['file'] ) && $basename === $size['file'] ) {
				return substr( sanitize_key( (string) $name ), 0, 64 );
			}
		}

		unset( $attached_file );

		return null;
	}
}
