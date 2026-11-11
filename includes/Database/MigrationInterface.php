<?php
/**
 * Database migration contract.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database;

defined( 'ABSPATH' ) || exit;

/**
 * A single, ordered, idempotent schema change.
 */
interface MigrationInterface {

	/**
	 * Schema version this migration upgrades the database to. Strictly increasing integers.
	 *
	 * @return int
	 */
	public function version(): int;

	/**
	 * Short developer-facing description (used in logs).
	 *
	 * @return string
	 */
	public function description(): string;

	/**
	 * Applies the change. Must be safe to run again if a previous attempt was interrupted.
	 *
	 * @return void
	 * @throws \RuntimeException When the change could not be applied.
	 */
	public function up(): void;
}
