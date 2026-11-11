<?php
/**
 * Database health for admin screens.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Detects database states that prevent Media File Fixer from working, so screens can explain
 * the problem instead of failing.
 */
class DatabaseStatus {

	const NEWER_SCHEMA     = 'newer_schema';
	const MIGRATION_FAILED = 'migration_failed';
	const MISSING_TABLES   = 'missing_tables';

	/**
	 * Migrator.
	 *
	 * @var Migrator
	 */
	private $migrator;

	/**
	 * Schema.
	 *
	 * @var Schema
	 */
	private $schema;

	/**
	 * Per-request cache.
	 *
	 * @var array{code: string, message: string}|false|null
	 */
	private $problem = null;

	/**
	 * Constructor.
	 *
	 * @param Migrator $migrator Migrator.
	 * @param Schema   $schema   Schema.
	 */
	public function __construct( Migrator $migrator, Schema $schema ) {
		$this->migrator = $migrator;
		$this->schema   = $schema;
	}

	/**
	 * The current problem, or null when the database is ready.
	 *
	 * @return array{code: string, message: string}|null
	 */
	public function problem(): ?array {
		if ( null === $this->problem ) {
			$this->problem = $this->detect() ?? false;
		}

		return false === $this->problem ? null : $this->problem;
	}

	/**
	 * Runs the checks.
	 *
	 * @return array{code: string, message: string}|null
	 */
	private function detect(): ?array {
		if ( $this->migrator->is_ahead_of_code() ) {
			return array(
				'code'    => self::NEWER_SCHEMA,
				'message' => __( 'The Media File Fixer database was created by a newer version of the plugin. Update Media File Fixer to continue; your data has not been changed.', 'media-file-fixer' ),
			);
		}

		if ( $this->migrator->is_backing_off() ) {
			return array(
				'code'    => self::MIGRATION_FAILED,
				'message' => __( 'Media File Fixer could not update its database tables. It will retry automatically in a few minutes. If this keeps happening, check that the database user can create and alter tables.', 'media-file-fixer' ),
			);
		}

		if ( ! $this->migrator->needs_migration() && ! empty( $this->schema->missing_tables() ) ) {
			return array(
				'code'    => self::MISSING_TABLES,
				'message' => __( 'Some Media File Fixer database tables are missing. Deactivate and reactivate the plugin to recreate them.', 'media-file-fixer' ),
			);
		}

		return null;
	}
}
