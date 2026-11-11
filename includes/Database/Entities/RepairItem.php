<?php
/**
 * RepairItem entity.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Entities;

use MediaFileFixer\Database\Repositories\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * One usage location changed by a repair. Row of `{prefix}media_file_fixer_repair_items`.
 *
 * Plain data holder hydrated by repositories; mutate through repositories only.
 */
final class RepairItem {

	/**
	 * Item ID.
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
	 * Snapshot ID.
	 *
	 * @var int|null
	 */
	public $snapshot_id;

	/**
	 * Reference ID at the time.
	 *
	 * @var int|null
	 */
	public $reference_id;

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
	 * Reference before.
	 *
	 * @var string|null
	 */
	public $old_value;

	/**
	 * Reference after.
	 *
	 * @var string|null
	 */
	public $new_value;

	/**
	 * RepairItemStatus value.
	 *
	 * @var string
	 */
	public $status;

	/**
	 * Error.
	 *
	 * @var string|null
	 */
	public $error_message;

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

		$entity->id            = (int) ( $row['id'] ?? 0 );
		$entity->repair_id     = (int) ( $row['repair_id'] ?? 0 );
		$entity->snapshot_id   = isset( $row['snapshot_id'] ) ? (int) $row['snapshot_id'] : null;
		$entity->reference_id  = isset( $row['reference_id'] ) ? (int) $row['reference_id'] : null;
		$entity->provider      = (string) ( $row['provider'] ?? '' );
		$entity->source        = (string) ( $row['source'] ?? '' );
		$entity->object_type   = (string) ( $row['object_type'] ?? '' );
		$entity->object_id     = (int) ( $row['object_id'] ?? 0 );
		$entity->field         = (string) ( $row['field'] ?? '' );
		$entity->field_path    = Repository::decode_json( $row['field_path'] ?? null );
		$entity->old_value     = isset( $row['old_value'] ) ? (string) $row['old_value'] : null;
		$entity->new_value     = isset( $row['new_value'] ) ? (string) $row['new_value'] : null;
		$entity->status        = (string) ( $row['status'] ?? '' );
		$entity->error_message = isset( $row['error_message'] ) ? (string) $row['error_message'] : null;
		$entity->created_at    = (string) ( $row['created_at'] ?? '' );
		$entity->updated_at    = (string) ( $row['updated_at'] ?? '' );

		return $entity;
	}
}
