<?php
/**
 * Migration registry.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database;

use MediaFileFixer\Database\Migrations\Migration001InitialSchema;
use MediaFileFixer\Database\Migrations\Migration002ReferenceTypeAndScanLease;

defined( 'ABSPATH' ) || exit;

/**
 * The ordered list of schema migrations shipped with this plugin version.
 *
 * Add a new class implementing MigrationInterface for every schema change and append it here.
 * Never edit or remove a migration that has been released; document every change in the
 * "Database Changes" section of CLAUDE.md.
 */
final class MigrationRegistry {

	/**
	 * Returns all migrations.
	 *
	 * @param Schema $schema Current schema.
	 * @return MigrationInterface[]
	 */
	public static function all( Schema $schema ): array {
		return array(
			new Migration001InitialSchema( $schema ),
			new Migration002ReferenceTypeAndScanLease( $schema ),
		);
	}
}
