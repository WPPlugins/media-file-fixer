<?php
/**
 * Reference entity.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Entities;

use MediaFileFixer\Database\Repositories\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * One usage location of a resource. Row of `{prefix}media_file_fixer_references`.
 *
 * Plain data holder hydrated by repositories; mutate through repositories only.
 */
final class Reference {

	/**
	 * Reference ID.
	 *
	 * @var int
	 */
	public $id;

	/**
	 * Location hash.
	 *
	 * @var string
	 */
	public $reference_hash;

	/**
	 * Resource ID.
	 *
	 * @var int
	 */
	public $resource_id;

	/**
	 * Provider ID.
	 *
	 * @var string
	 */
	public $provider;

	/**
	 * Source kind.
	 *
	 * @var string
	 */
	public $source;

	/**
	 * ObjectType value.
	 *
	 * @var string
	 */
	public $object_type;

	/**
	 * Object ID.
	 *
	 * @var int
	 */
	public $object_id;

	/**
	 * Post type / taxonomy.
	 *
	 * @var string
	 */
	public $object_subtype;

	/**
	 * Field.
	 *
	 * @var string
	 */
	public $field;

	/**
	 * Position inside the field.
	 *
	 * @var array<mixed>
	 */
	public $field_path = array();

	/**
	 * Exact stored reference.
	 *
	 * @var string|null
	 */
	public $raw_value;

	/**
	 * Explicit attachment ID.
	 *
	 * @var int|null
	 */
	public $attachment_id;

	/**
	 * Seen by the latest covering scan.
	 *
	 * @var bool
	 */
	public $is_active;

	/**
	 * ReferenceType value.
	 *
	 * @var string
	 */
	public $reference_type;

	/**
	 * First scan.
	 *
	 * @var int
	 */
	public $first_seen_scan_id;

	/**
	 * Last scan.
	 *
	 * @var int
	 */
	public $last_seen_scan_id;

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
	 * Hydrates an entity from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return self
	 */
	public static function from_row( array $row ): self {
		$entity = new self();

		$entity->id                 = (int) ( $row['id'] ?? 0 );
		$entity->reference_hash     = (string) ( $row['reference_hash'] ?? '' );
		$entity->resource_id        = (int) ( $row['resource_id'] ?? 0 );
		$entity->provider           = (string) ( $row['provider'] ?? '' );
		$entity->source             = (string) ( $row['source'] ?? '' );
		$entity->object_type        = (string) ( $row['object_type'] ?? '' );
		$entity->object_id          = (int) ( $row['object_id'] ?? 0 );
		$entity->object_subtype     = (string) ( $row['object_subtype'] ?? '' );
		$entity->field              = (string) ( $row['field'] ?? '' );
		$entity->field_path         = Repository::decode_json( $row['field_path'] ?? null );
		$entity->raw_value          = isset( $row['raw_value'] ) ? (string) $row['raw_value'] : null;
		$entity->attachment_id      = isset( $row['attachment_id'] ) ? (int) $row['attachment_id'] : null;
		$entity->is_active          = ! empty( $row['is_active'] );
		$entity->reference_type     = (string) ( $row['reference_type'] ?? 'usage' );
		$entity->first_seen_scan_id = (int) ( $row['first_seen_scan_id'] ?? 0 );
		$entity->last_seen_scan_id  = (int) ( $row['last_seen_scan_id'] ?? 0 );
		$entity->first_seen_at      = (string) ( $row['first_seen_at'] ?? '' );
		$entity->last_seen_at       = (string) ( $row['last_seen_at'] ?? '' );

		return $entity;
	}
}
