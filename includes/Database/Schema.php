<?php
/**
 * Current database schema.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database;

defined( 'ABSPATH' ) || exit;

/**
 * The single, current schema definition (CLAUDE.md "Database Architecture", ADR-023).
 *
 * Applied with dbDelta(), which only adds tables, columns and indexes. Destructive changes need an
 * explicit migration. Keep the dbDelta formatting rules: one column per line, two spaces after
 * "PRIMARY KEY", named KEY/UNIQUE KEY definitions.
 */
class Schema {

	/**
	 * WordPress database object.
	 *
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * Table names.
	 *
	 * @var Tables
	 */
	private $tables;

	/**
	 * Constructor.
	 *
	 * @param \wpdb  $wpdb   WordPress database object.
	 * @param Tables $tables Table names.
	 */
	public function __construct( \wpdb $wpdb, Tables $tables ) {
		$this->wpdb   = $wpdb;
		$this->tables = $tables;
	}

	/**
	 * Table names service.
	 *
	 * @return Tables
	 */
	public function tables(): Tables {
		return $this->tables;
	}

	/**
	 * Column and index definitions per table suffix (without CREATE TABLE wrapper).
	 *
	 * @return array<string, string>
	 */
	public function definitions(): array {
		return array(
			Tables::SCANS            => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
scan_type varchar(20) NOT NULL DEFAULT 'manual',
status varchar(20) NOT NULL DEFAULT 'pending',
stage varchar(32) NOT NULL DEFAULT '',
options longtext NULL,
items_total bigint(20) unsigned NOT NULL DEFAULT 0,
items_processed bigint(20) unsigned NOT NULL DEFAULT 0,
references_found bigint(20) unsigned NOT NULL DEFAULT 0,
resources_found bigint(20) unsigned NOT NULL DEFAULT 0,
issues_found bigint(20) unsigned NOT NULL DEFAULT 0,
errors_count int(10) unsigned NOT NULL DEFAULT 0,
progress longtext NULL,
summary longtext NULL,
health_score tinyint(3) unsigned NULL,
cancel_requested tinyint(1) unsigned NOT NULL DEFAULT 0,
last_error text NULL,
lease_token char(32) NULL,
lease_until datetime NULL,
created_by bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
started_at datetime NULL,
finished_at datetime NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY status_finished (status,finished_at)",

			Tables::JOBS             => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
scan_id bigint(20) unsigned NOT NULL DEFAULT 0,
job_type varchar(64) NOT NULL,
status varchar(20) NOT NULL DEFAULT 'queued',
priority smallint(5) unsigned NOT NULL DEFAULT 10,
payload longtext NULL,
checkpoint longtext NULL,
attempts smallint(5) unsigned NOT NULL DEFAULT 0,
max_attempts smallint(5) unsigned NOT NULL DEFAULT 3,
available_at datetime NOT NULL,
lock_token char(32) NULL,
locked_until datetime NULL,
last_error text NULL,
created_at datetime NOT NULL,
started_at datetime NULL,
finished_at datetime NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY scan_status (scan_id,status),
KEY status_available (status,available_at)",

			Tables::RESOURCES        => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
identity_hash char(64) NOT NULL,
identity_type varchar(20) NOT NULL,
location varchar(10) NOT NULL,
url text NULL,
file_name varchar(191) NOT NULL DEFAULT '',
attachment_id bigint(20) unsigned NULL,
size_name varchar(64) NULL,
file_path text NULL,
media_type varchar(20) NOT NULL DEFAULT 'other',
mime_type varchar(100) NULL,
health_status varchar(20) NOT NULL DEFAULT 'unknown',
http_status smallint(5) unsigned NULL,
validation longtext NULL,
reference_count int(10) unsigned NOT NULL DEFAULT 0,
first_seen_at datetime NOT NULL,
last_seen_at datetime NOT NULL,
last_seen_scan_id bigint(20) unsigned NOT NULL DEFAULT 0,
last_checked_at datetime NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY identity_hash (identity_hash),
KEY attachment_id (attachment_id),
KEY health_status (health_status),
KEY seen_checked (last_seen_scan_id,last_checked_at),
KEY location_checked (location,last_checked_at)",

			Tables::REFERENCES       => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
reference_hash char(64) NOT NULL,
resource_id bigint(20) unsigned NOT NULL,
provider varchar(64) NOT NULL,
source varchar(64) NOT NULL,
object_type varchar(20) NOT NULL,
object_id bigint(20) unsigned NOT NULL DEFAULT 0,
object_subtype varchar(64) NOT NULL DEFAULT '',
field varchar(191) NOT NULL DEFAULT '',
field_path text NULL,
raw_value text NULL,
attachment_id bigint(20) unsigned NULL,
is_active tinyint(1) unsigned NOT NULL DEFAULT 1,
reference_type varchar(20) NOT NULL DEFAULT 'usage',
first_seen_scan_id bigint(20) unsigned NOT NULL DEFAULT 0,
last_seen_scan_id bigint(20) unsigned NOT NULL DEFAULT 0,
first_seen_at datetime NOT NULL,
last_seen_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY reference_hash (reference_hash),
KEY resource_active (resource_id,is_active),
KEY object (object_type,object_id),
KEY active_seen (is_active,last_seen_scan_id)",

			Tables::ISSUES           => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
resource_id bigint(20) unsigned NOT NULL,
issue_type varchar(40) NOT NULL,
severity varchar(10) NOT NULL,
status varchar(20) NOT NULL DEFAULT 'open',
cause_code varchar(64) NOT NULL DEFAULT '',
details longtext NULL,
is_repairable tinyint(1) unsigned NOT NULL DEFAULT 0,
reopen_count smallint(5) unsigned NOT NULL DEFAULT 0,
first_detected_at datetime NOT NULL,
last_detected_at datetime NOT NULL,
first_detected_scan_id bigint(20) unsigned NOT NULL DEFAULT 0,
last_detected_scan_id bigint(20) unsigned NOT NULL DEFAULT 0,
last_checked_at datetime NULL,
resolved_at datetime NULL,
resolution varchar(32) NOT NULL DEFAULT '',
ignored_at datetime NULL,
ignored_by bigint(20) unsigned NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY resource_issue (resource_id,issue_type),
KEY status_type (status,issue_type),
KEY status_severity (status,severity)",

			Tables::REPAIRS          => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
action varchar(40) NOT NULL,
status varchar(20) NOT NULL DEFAULT 'pending',
scope varchar(20) NOT NULL DEFAULT 'single',
resource_id bigint(20) unsigned NULL,
issue_id bigint(20) unsigned NULL,
parameters longtext NULL,
result longtext NULL,
items_total int(10) unsigned NOT NULL DEFAULT 0,
items_succeeded int(10) unsigned NOT NULL DEFAULT 0,
items_failed int(10) unsigned NOT NULL DEFAULT 0,
verification_status varchar(20) NOT NULL DEFAULT 'pending',
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
last_error text NULL,
created_at datetime NOT NULL,
started_at datetime NULL,
finished_at datetime NULL,
rolled_back_at datetime NULL,
rolled_back_by bigint(20) unsigned NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY resource_id (resource_id),
KEY issue_id (issue_id),
KEY status_created (status,created_at)",

			Tables::REPAIR_SNAPSHOTS => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
repair_id bigint(20) unsigned NOT NULL,
object_type varchar(20) NOT NULL,
object_id bigint(20) unsigned NOT NULL DEFAULT 0,
field varchar(191) NOT NULL DEFAULT '',
snapshot_key char(64) NOT NULL,
value_before longtext NULL,
value_format varchar(20) NOT NULL DEFAULT 'raw',
checksum_before char(64) NOT NULL,
checksum_after char(64) NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY snapshot_key (snapshot_key),
KEY repair_id (repair_id),
KEY object (object_type,object_id)",

			Tables::REPAIR_ITEMS     => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
repair_id bigint(20) unsigned NOT NULL,
snapshot_id bigint(20) unsigned NULL,
reference_id bigint(20) unsigned NULL,
provider varchar(64) NOT NULL DEFAULT '',
source varchar(64) NOT NULL DEFAULT '',
object_type varchar(20) NOT NULL DEFAULT '',
object_id bigint(20) unsigned NOT NULL DEFAULT 0,
field varchar(191) NOT NULL DEFAULT '',
field_path text NULL,
old_value text NULL,
new_value text NULL,
status varchar(20) NOT NULL DEFAULT 'pending',
error_message text NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY repair_status (repair_id,status)",
		);
	}

	/**
	 * Column names expected per table suffix.
	 *
	 * @return array<string, string[]>
	 */
	public function expected_columns(): array {
		$columns = array();

		foreach ( $this->definitions() as $suffix => $definition ) {
			preg_match_all( '/^([a-z_]+) (?:bigint|int|smallint|tinyint|varchar|char|text|longtext|datetime)/m', $definition, $matches );
			$columns[ $suffix ] = $matches[1];
		}

		return $columns;
	}

	/**
	 * Expected columns that do not exist, keyed by full table name (existing tables only).
	 *
	 * @return array<string, string[]>
	 */
	public function missing_columns(): array {
		$wpdb     = $this->wpdb;
		$missing  = array();
		$suppress = $wpdb->suppress_errors( true );

		foreach ( $this->expected_columns() as $suffix => $expected ) {
			$table = $this->tables->name( $suffix );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema introspection of the plugin's own table.
			$actual = $wpdb->get_col( $wpdb->prepare( 'DESCRIBE %i', $table ) );

			if ( ! is_array( $actual ) || empty( $actual ) ) {
				continue;
			}

			$absent = array_values( array_diff( $expected, $actual ) );

			if ( ! empty( $absent ) ) {
				$missing[ $table ] = $absent;
			}
		}

		$wpdb->suppress_errors( $suppress );

		return $missing;
	}

	/**
	 * Index names expected per table suffix (PRIMARY included).
	 *
	 * @return array<string, string[]>
	 */
	public function expected_indexes(): array {
		$indexes = array();

		foreach ( $this->definitions() as $suffix => $definition ) {
			preg_match_all( '/^(?:UNIQUE )?KEY (\w+) \(/m', $definition, $matches );
			$indexes[ $suffix ] = array_merge( array( 'PRIMARY' ), $matches[1] );
		}

		return $indexes;
	}

	/**
	 * CREATE TABLE statements for dbDelta().
	 *
	 * @return string[]
	 */
	public function create_statements(): array {
		$charset_collate = $this->wpdb->get_charset_collate();
		$statements      = array();

		foreach ( $this->definitions() as $suffix => $definition ) {
			$statements[] = 'CREATE TABLE ' . $this->tables->name( $suffix ) . " (\n" . $definition . "\n) " . $charset_collate . ';';
		}

		return $statements;
	}

	/**
	 * Creates or additively updates all tables.
	 *
	 * @return array<string, string> dbDelta messages.
	 */
	public function install(): array {
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$suppress = $this->wpdb->suppress_errors( true );
		$result   = dbDelta( $this->create_statements() );
		$this->wpdb->suppress_errors( $suppress );

		return is_array( $result ) ? $result : array();
	}

	/**
	 * Tables that do not exist (full names). One query.
	 *
	 * @return string[]
	 */
	public function missing_tables(): array {
		$wpdb     = $this->wpdb;
		$pattern  = $wpdb->esc_like( $this->tables->prefix() . Tables::INFIX ) . '%';
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema introspection.
		$existing = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $pattern ) );
		$wpdb->suppress_errors( $suppress );

		return array_values( array_diff( array_values( $this->tables->all() ), is_array( $existing ) ? $existing : array() ) );
	}

	/**
	 * Expected indexes that do not exist, keyed by full table name.
	 *
	 * @return array<string, string[]>
	 */
	public function missing_indexes(): array {
		$wpdb     = $this->wpdb;
		$missing  = array();
		$suppress = $wpdb->suppress_errors( true );

		foreach ( $this->expected_indexes() as $suffix => $expected ) {
			$table = $this->tables->name( $suffix );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema introspection of the plugin's own table.
			$rows   = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $table ), ARRAY_A );
			$actual = is_array( $rows ) ? array_unique( array_column( $rows, 'Key_name' ) ) : array();
			$absent = array_values( array_diff( $expected, $actual ) );

			if ( ! empty( $absent ) ) {
				$missing[ $table ] = $absent;
			}
		}

		$wpdb->suppress_errors( $suppress );

		return $missing;
	}

	/**
	 * Throws when any table, column or index is missing.
	 *
	 * @return void
	 * @throws DatabaseException When verification fails.
	 */
	public function verify(): void {
		$missing_tables = $this->missing_tables();

		if ( ! empty( $missing_tables ) ) {
			throw new DatabaseException( sprintf( 'Missing tables: %s.', esc_html( implode( ', ', $missing_tables ) ) ) );
		}

		$missing_columns = $this->missing_columns();

		if ( ! empty( $missing_columns ) ) {
			$details = array();

			foreach ( $missing_columns as $table => $columns ) {
				$details[] = $table . ' (' . implode( ', ', $columns ) . ')';
			}

			throw new DatabaseException( sprintf( 'Missing columns: %s.', esc_html( implode( '; ', $details ) ) ) );
		}

		$missing_indexes = $this->missing_indexes();

		if ( ! empty( $missing_indexes ) ) {
			$details = array();

			foreach ( $missing_indexes as $table => $indexes ) {
				$details[] = $table . ' (' . implode( ', ', $indexes ) . ')';
			}

			throw new DatabaseException( sprintf( 'Missing indexes: %s.', esc_html( implode( '; ', $details ) ) ) );
		}
	}

	/**
	 * Drops all plugin tables. Only called by the opt-in uninstaller.
	 *
	 * @return void
	 */
	public function drop_all(): void {
		$wpdb = $this->wpdb;

		foreach ( array_reverse( array_values( $this->tables->all() ) ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Opt-in uninstall of the plugin's own tables.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
		}
	}
}
