<?php
/**
 * DB version 1: initial schema.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Migrations;

use MediaFileFixer\Database\MigrationInterface;
use MediaFileFixer\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the eight Media File Fixer tables and verifies every table and index exists.
 *
 * Idempotent: dbDelta() is a no-op for existing tables and completes partially created ones.
 */
final class Migration001InitialSchema implements MigrationInterface {

	/**
	 * Schema.
	 *
	 * @var Schema
	 */
	private $schema;

	/**
	 * Constructor.
	 *
	 * @param Schema $schema Schema.
	 */
	public function __construct( Schema $schema ) {
		$this->schema = $schema;
	}

	/**
	 * {@inheritDoc}
	 */
	public function version(): int {
		return 1;
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Create scans, jobs, resources, references, issues, repairs, repair_snapshots and repair_items tables.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function up(): void {
		$this->schema->install();
		$this->schema->verify();
	}
}
