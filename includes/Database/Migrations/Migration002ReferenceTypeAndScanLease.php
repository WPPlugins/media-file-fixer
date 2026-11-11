<?php
/**
 * DB version 2: reference types and scan worker lease.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Migrations;

use MediaFileFixer\Database\MigrationInterface;
use MediaFileFixer\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Additive change (CLAUDE.md "Database Changes", ADR-031):
 *
 * - `references.reference_type` (`usage` | `record`, default `usage`): distinguishes content usages
 *   from Media Library records so usage counts exclude the attachment's own file record. Existing
 *   v1 rows are content usages and receive the default.
 * - `scans.lease_token`, `scans.lease_until`: scan-level worker lease.
 *
 * Idempotent; no data is removed or rewritten.
 */
final class Migration002ReferenceTypeAndScanLease implements MigrationInterface {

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
		return 2;
	}

	/**
	 * {@inheritDoc}
	 */
	public function description(): string {
		return 'Add references.reference_type and scans.lease_token/lease_until.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function up(): void {
		$this->schema->install();
		$this->schema->verify();
	}
}
