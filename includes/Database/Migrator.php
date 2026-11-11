<?php
/**
 * Versioned schema migrator.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database;

use MediaFileFixer\Contracts\LoggerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Applies pending migrations in order, one version at a time, under a lock.
 *
 * - The stored schema version only advances after a migration succeeds, so an interrupted
 *   upgrade resumes where it stopped.
 * - A short-lived lock prevents concurrent requests from migrating at the same time.
 * - After a failure, attempts are paused for a back-off period to avoid retrying on every request.
 */
class Migrator {

	/**
	 * Option holding the applied schema version.
	 */
	const VERSION_OPTION = 'media_file_fixer_db_version';

	/**
	 * Option used as an atomic lock (add_option fails when the row already exists).
	 */
	const LOCK_OPTION = 'media_file_fixer_migration_lock';

	/**
	 * Transient set after a failed migration to pause retries.
	 */
	const FAILURE_TRANSIENT = 'media_file_fixer_migration_failed';

	/**
	 * Seconds after which a lock is considered stale (e.g. a crashed request).
	 */
	const LOCK_TIMEOUT = 300;

	/**
	 * Seconds to wait before retrying after a failure.
	 */
	const FAILURE_BACKOFF = 300;

	/**
	 * Migrations sorted by version.
	 *
	 * @var MigrationInterface[]
	 */
	private $migrations;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param MigrationInterface[] $migrations Migrations (any order).
	 * @param LoggerInterface      $logger     Logger.
	 * @throws \InvalidArgumentException When a migration is invalid or versions are duplicated.
	 */
	public function __construct( array $migrations, LoggerInterface $logger ) {
		$sorted = array();

		foreach ( $migrations as $migration ) {
			if ( ! $migration instanceof MigrationInterface ) {
				throw new \InvalidArgumentException( 'Migrations must implement MigrationInterface.' );
			}

			$version = $migration->version();

			if ( $version < 1 || isset( $sorted[ $version ] ) ) {
				throw new \InvalidArgumentException( sprintf( 'Invalid or duplicate migration version %d.', (int) $version ) );
			}

			$sorted[ $version ] = $migration;
		}

		ksort( $sorted );

		$this->migrations = array_values( $sorted );
		$this->logger     = $logger;
	}

	/**
	 * Currently applied schema version (0 when nothing has been applied).
	 *
	 * @return int
	 */
	public function current_version(): int {
		return max( 0, (int) get_option( self::VERSION_OPTION, 0 ) );
	}

	/**
	 * Schema version this plugin build expects.
	 *
	 * @return int
	 */
	public function target_version(): int {
		$last = end( $this->migrations );

		return $last instanceof MigrationInterface ? $last->version() : 0;
	}

	/**
	 * Whether there are migrations that have not been applied.
	 *
	 * @return bool
	 */
	public function needs_migration(): bool {
		return $this->current_version() < $this->target_version();
	}

	/**
	 * Whether the stored schema was created by a newer plugin version than this code knows
	 * (e.g. after a plugin downgrade). Migrations never run in that state.
	 *
	 * @return bool
	 */
	public function is_ahead_of_code(): bool {
		return $this->current_version() > $this->target_version();
	}

	/**
	 * Whether a previous failure is still inside its back-off window.
	 *
	 * @return bool
	 */
	public function is_backing_off(): bool {
		return false !== get_transient( self::FAILURE_TRANSIENT );
	}

	/**
	 * Applies all pending migrations.
	 *
	 * @return bool True when the schema is up to date afterwards.
	 */
	public function migrate(): bool {
		if ( ! $this->needs_migration() ) {
			return true;
		}

		if ( $this->is_backing_off() || ! $this->acquire_lock() ) {
			return false;
		}

		try {
			foreach ( $this->migrations as $migration ) {
				if ( $migration->version() <= $this->current_version() ) {
					continue;
				}

				$this->logger->info(
					'Applying database migration.',
					array(
						'version'     => $migration->version(),
						'description' => $migration->description(),
					)
				);

				$migration->up();
				update_option( self::VERSION_OPTION, $migration->version(), true );
			}
		} catch ( \Throwable $exception ) {
			$this->logger->error(
				'Database migration failed.',
				array(
					'current_version' => $this->current_version(),
					'exception'       => get_class( $exception ),
					'message'         => $exception->getMessage(),
				)
			);
			set_transient( self::FAILURE_TRANSIENT, time(), self::FAILURE_BACKOFF );

			return false;
		} finally {
			$this->release_lock();
		}//end try

		delete_transient( self::FAILURE_TRANSIENT );

		return true;
	}

	/**
	 * Acquires the migration lock, clearing a stale one if necessary.
	 *
	 * @return bool
	 */
	private function acquire_lock(): bool {
		if ( add_option( self::LOCK_OPTION, time(), '', false ) ) {
			return true;
		}

		$locked_at = (int) get_option( self::LOCK_OPTION, 0 );

		if ( $locked_at > 0 && ( time() - $locked_at ) < self::LOCK_TIMEOUT ) {
			return false;
		}

		// Stale lock: remove it and try once more so only one request wins.
		delete_option( self::LOCK_OPTION );

		return add_option( self::LOCK_OPTION, time(), '', false );
	}

	/**
	 * Releases the migration lock.
	 *
	 * @return void
	 */
	private function release_lock(): void {
		delete_option( self::LOCK_OPTION );
	}
}
