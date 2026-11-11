<?php
/**
 * MediaResource entity.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Entities;

use MediaFileFixer\Database\Repositories\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * A media resource (validated once, referenced many times). Row of `{prefix}media_file_fixer_resources`.
 *
 * Plain data holder hydrated by repositories; mutate through repositories only.
 */
final class MediaResource {

	/**
	 * Resource ID.
	 *
	 * @var int
	 */
	public $id;

	/**
	 * SHA-256 identity hash.
	 *
	 * @var string
	 */
	public $identity_hash;

	/**
	 * ResourceIdentity type.
	 *
	 * @var string
	 */
	public $identity_type;

	/**
	 * ResourceLocation value.
	 *
	 * @var string
	 */
	public $location;

	/**
	 * Canonical absolute URL.
	 *
	 * @var string|null
	 */
	public $url;

	/**
	 * Display file name.
	 *
	 * @var string
	 */
	public $file_name;

	/**
	 * Attachment ID.
	 *
	 * @var int|null
	 */
	public $attachment_id;

	/**
	 * Generated size name.
	 *
	 * @var string|null
	 */
	public $size_name;

	/**
	 * Path relative to uploads basedir.
	 *
	 * @var string|null
	 */
	public $file_path;

	/**
	 * MediaTypes key.
	 *
	 * @var string
	 */
	public $media_type;

	/**
	 * MIME type.
	 *
	 * @var string|null
	 */
	public $mime_type;

	/**
	 * ResourceHealth value.
	 *
	 * @var string
	 */
	public $health_status;

	/**
	 * Last HTTP status.
	 *
	 * @var int|null
	 */
	public $http_status;

	/**
	 * Last validation evidence.
	 *
	 * @var array<mixed>
	 */
	public $validation = array();

	/**
	 * Active references.
	 *
	 * @var int
	 */
	public $reference_count;

	/**
	 * First seen (UTC).
	 *
	 * @var string
	 */
	public $first_seen_at;

	/**
	 * Last seen (UTC).
	 *
	 * @var string
	 */
	public $last_seen_at;

	/**
	 * Last scan that saw it.
	 *
	 * @var int
	 */
	public $last_seen_scan_id;

	/**
	 * Last validated (UTC).
	 *
	 * @var string|null
	 */
	public $last_checked_at;

	/**
	 * Created (UTC).
	 *
	 * @var string
	 */
	public $created_at;

	/**
	 * Updated (UTC).
	 *
	 * @var string
	 */
	public $updated_at;

	/**
	 * Hydrates an entity from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return self
	 */
	public static function from_row( array $row ): self {
		$entity = new self();

		$entity->id                = (int) ( $row['id'] ?? 0 );
		$entity->identity_hash     = (string) ( $row['identity_hash'] ?? '' );
		$entity->identity_type     = (string) ( $row['identity_type'] ?? '' );
		$entity->location          = (string) ( $row['location'] ?? '' );
		$entity->url               = isset( $row['url'] ) ? (string) $row['url'] : null;
		$entity->file_name         = (string) ( $row['file_name'] ?? '' );
		$entity->attachment_id     = isset( $row['attachment_id'] ) ? (int) $row['attachment_id'] : null;
		$entity->size_name         = isset( $row['size_name'] ) ? (string) $row['size_name'] : null;
		$entity->file_path         = isset( $row['file_path'] ) ? (string) $row['file_path'] : null;
		$entity->media_type        = (string) ( $row['media_type'] ?? '' );
		$entity->mime_type         = isset( $row['mime_type'] ) ? (string) $row['mime_type'] : null;
		$entity->health_status     = (string) ( $row['health_status'] ?? '' );
		$entity->http_status       = isset( $row['http_status'] ) ? (int) $row['http_status'] : null;
		$entity->validation        = Repository::decode_json( $row['validation'] ?? null );
		$entity->reference_count   = (int) ( $row['reference_count'] ?? 0 );
		$entity->first_seen_at     = (string) ( $row['first_seen_at'] ?? '' );
		$entity->last_seen_at      = (string) ( $row['last_seen_at'] ?? '' );
		$entity->last_seen_scan_id = (int) ( $row['last_seen_scan_id'] ?? 0 );
		$entity->last_checked_at   = isset( $row['last_checked_at'] ) ? (string) $row['last_checked_at'] : null;
		$entity->created_at        = (string) ( $row['created_at'] ?? '' );
		$entity->updated_at        = (string) ( $row['updated_at'] ?? '' );

		return $entity;
	}
}
