<?php
/**
 * RepairSnapshot entity.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Entities;

use MediaFileFixer\Database\Repositories\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Original value of a field before a repair modified it. Row of `{prefix}media_file_fixer_repair_snapshots`.
 *
 * Plain data holder hydrated by repositories; mutate through repositories only.
 */
final class RepairSnapshot {

	/**
	 * Snapshot ID.
	 *
	 * @var int
	 */
	public $id;

	/**
	 * Repair ID.
	 *
	 * @var int
	 */
	public $repair_id;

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
	 * Field.
	 *
	 * @var string
	 */
	public $field;

	/**
	 * Unique key.
	 *
	 * @var string
	 */
	public $snapshot_key;

	/**
	 * Original value.
	 *
	 * @var string|null
	 */
	public $value_before;

	/**
	 * Storage format: raw, serialized, json or file.
	 *
	 * @var string
	 */
	public $value_format;

	/**
	 * SHA-256 of the original value.
	 *
	 * @var string
	 */
	public $checksum_before;

	/**
	 * SHA-256 of the value written by the repair.
	 *
	 * @var string|null
	 */
	public $checksum_after;

	/**
	 * Created (UTC).
	 *
	 * @var string
	 */
	public $created_at;

	/**
	 * Hydrates an entity from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return self
	 */
	public static function from_row( array $row ): self {
		$entity = new self();

		$entity->id              = (int) ( $row['id'] ?? 0 );
		$entity->repair_id       = (int) ( $row['repair_id'] ?? 0 );
		$entity->object_type     = (string) ( $row['object_type'] ?? '' );
		$entity->object_id       = (int) ( $row['object_id'] ?? 0 );
		$entity->field           = (string) ( $row['field'] ?? '' );
		$entity->snapshot_key    = (string) ( $row['snapshot_key'] ?? '' );
		$entity->value_before    = isset( $row['value_before'] ) ? (string) $row['value_before'] : null;
		$entity->value_format    = (string) ( $row['value_format'] ?? '' );
		$entity->checksum_before = (string) ( $row['checksum_before'] ?? '' );
		$entity->checksum_after  = isset( $row['checksum_after'] ) ? (string) $row['checksum_after'] : null;
		$entity->created_at      = (string) ( $row['created_at'] ?? '' );

		return $entity;
	}
}
