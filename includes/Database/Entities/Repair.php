<?php
/**
 * Repair entity.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Entities;

use MediaFileFixer\Database\Repositories\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * A repair operation (history record). Row of `{prefix}media_file_fixer_repairs`.
 *
 * Plain data holder hydrated by repositories; mutate through repositories only.
 */
final class Repair {

	/**
	 * Repair ID.
	 *
	 * @var int
	 */
	public $id;

	/**
	 * Repair action key.
	 *
	 * @var string
	 */
	public $action;

	/**
	 * RepairStatus value.
	 *
	 * @var string
	 */
	public $status;

	/**
	 * RepairScope value.
	 *
	 * @var string
	 */
	public $scope;

	/**
	 * Affected resource.
	 *
	 * @var int|null
	 */
	public $resource_id;

	/**
	 * Addressed issue.
	 *
	 * @var int|null
	 */
	public $issue_id;

	/**
	 * Inputs.
	 *
	 * @var array<mixed>
	 */
	public $parameters = array();

	/**
	 * Outcome summary.
	 *
	 * @var array<mixed>
	 */
	public $result = array();

	/**
	 * Locations targeted.
	 *
	 * @var int
	 */
	public $items_total;

	/**
	 * Locations applied.
	 *
	 * @var int
	 */
	public $items_succeeded;

	/**
	 * Locations failed.
	 *
	 * @var int
	 */
	public $items_failed;

	/**
	 * VerificationStatus value.
	 *
	 * @var string
	 */
	public $verification_status;

	/**
	 * User ID.
	 *
	 * @var int
	 */
	public $user_id;

	/**
	 * Last error.
	 *
	 * @var string|null
	 */
	public $last_error;

	/**
	 * Created (UTC).
	 *
	 * @var string
	 */
	public $created_at;

	/**
	 * Started (UTC).
	 *
	 * @var string|null
	 */
	public $started_at;

	/**
	 * Finished (UTC).
	 *
	 * @var string|null
	 */
	public $finished_at;

	/**
	 * Rolled back (UTC).
	 *
	 * @var string|null
	 */
	public $rolled_back_at;

	/**
	 * Rolling-back user.
	 *
	 * @var int|null
	 */
	public $rolled_back_by;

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

		$entity->id                  = (int) ( $row['id'] ?? 0 );
		$entity->action              = (string) ( $row['action'] ?? '' );
		$entity->status              = (string) ( $row['status'] ?? '' );
		$entity->scope               = (string) ( $row['scope'] ?? '' );
		$entity->resource_id         = isset( $row['resource_id'] ) ? (int) $row['resource_id'] : null;
		$entity->issue_id            = isset( $row['issue_id'] ) ? (int) $row['issue_id'] : null;
		$entity->parameters          = Repository::decode_json( $row['parameters'] ?? null );
		$entity->result              = Repository::decode_json( $row['result'] ?? null );
		$entity->items_total         = (int) ( $row['items_total'] ?? 0 );
		$entity->items_succeeded     = (int) ( $row['items_succeeded'] ?? 0 );
		$entity->items_failed        = (int) ( $row['items_failed'] ?? 0 );
		$entity->verification_status = (string) ( $row['verification_status'] ?? '' );
		$entity->user_id             = (int) ( $row['user_id'] ?? 0 );
		$entity->last_error          = isset( $row['last_error'] ) ? (string) $row['last_error'] : null;
		$entity->created_at          = (string) ( $row['created_at'] ?? '' );
		$entity->started_at          = isset( $row['started_at'] ) ? (string) $row['started_at'] : null;
		$entity->finished_at         = isset( $row['finished_at'] ) ? (string) $row['finished_at'] : null;
		$entity->rolled_back_at      = isset( $row['rolled_back_at'] ) ? (string) $row['rolled_back_at'] : null;
		$entity->rolled_back_by      = isset( $row['rolled_back_by'] ) ? (int) $row['rolled_back_by'] : null;
		$entity->updated_at          = (string) ( $row['updated_at'] ?? '' );

		return $entity;
	}
}
