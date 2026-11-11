<?php
/**
 * Repository base.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Repositories;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Tables;
use MediaFileFixer\Support\Clock;

defined( 'ABSPATH' ) || exit;

/**
 * Shared data-access plumbing. The only place (besides Schema) that talks to `$wpdb`.
 *
 * - Every statement is built with `$wpdb->prepare()` by the concrete repository **before** it reaches
 *   the four helpers below, which receive the finished string (ADR-028). Values are bound with
 *   placeholders and identifiers with `%i` or fixed allowlists; no caller concatenates request data.
 * - Database errors are never printed; they are logged (without query values) and raised as
 *   DatabaseException so callers can degrade gracefully.
 *
 * WordPress.org's Plugin Check reports four warnings here (`PluginCheck.Security.DirectDB.
 * UnescapedDBParameter`), one per helper: a static analyser cannot see that the string was prepared
 * by the caller. The warnings are left visible on purpose — these four lines are exactly where a
 * reviewer should look — and the invariant behind them is checked whenever this class changes: all
 * 73 call sites pass `$wpdb->prepare()` output (Phase 9.1 review).
 */
abstract class Repository {

	/**
	 * Default maximum size of a JSON column value in bytes.
	 */
	const MAX_JSON_BYTES = 65536;

	/**
	 * WordPress database object.
	 *
	 * @var \wpdb
	 */
	protected $wpdb;

	/**
	 * Table names.
	 *
	 * @var Tables
	 */
	protected $tables;

	/**
	 * Clock.
	 *
	 * @var Clock
	 */
	protected $clock;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	protected $logger;

	/**
	 * Constructor.
	 *
	 * @param \wpdb           $wpdb   WordPress database object.
	 * @param Tables          $tables Table names.
	 * @param Clock           $clock  Clock.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct( \wpdb $wpdb, Tables $tables, Clock $clock, LoggerInterface $logger ) {
		$this->wpdb   = $wpdb;
		$this->tables = $tables;
		$this->clock  = $clock;
		$this->logger = $logger;
	}

	/**
	 * Full table name.
	 *
	 * @param string $suffix Tables constant.
	 * @return string
	 */
	protected function table( string $suffix ): string {
		return $this->tables->name( $suffix );
	}

	/**
	 * Current UTC datetime string.
	 *
	 * @param int $offset_seconds Offset.
	 * @return string
	 */
	protected function now( int $offset_seconds = 0 ): string {
		return $this->clock->now( $offset_seconds );
	}

	/**
	 * Runs a `$wpdb` call with errors suppressed and converts failures into DatabaseException.
	 *
	 * @param callable $operation Receives no arguments; returns the `$wpdb` result.
	 * @param string   $context   Developer-facing operation name for logs.
	 * @return mixed
	 * @throws DatabaseException When the database reports an error.
	 */
	protected function guard( callable $operation, string $context ) {
		$suppress = $this->wpdb->suppress_errors( true );

		try {
			$result = $operation();
			$error  = (string) $this->wpdb->last_error;
		} finally {
			$this->wpdb->suppress_errors( $suppress );
		}

		if ( '' !== $error || false === $result ) {
			$this->logger->error(
				'Database operation failed.',
				array(
					'operation'  => $context,
					'repository' => static::class,
					'error'      => self::safe_error( $error ),
				)
			);

			throw new DatabaseException( sprintf( 'Database operation "%s" failed.', esc_html( $context ) ) );
		}

		return $result;
	}

	/**
	 * A driver error reduced to something safe to write to a log file.
	 *
	 * Keeps the first line, then removes every quoted run. Database drivers put exactly the things a
	 * log must not repeat inside quotes: table and column names (`Table 'wp_x' doesn't exist`,
	 * `Unknown column 'y' in 'field list'`) and, worse, the offending value itself
	 * (`Duplicate entry 'whatever-was-being-saved' for key 'z'`). What is left still says what went
	 * wrong — "Table ? doesn't exist" — without naming the schema or echoing data (ADR-028).
	 *
	 * @param string $error Raw `$wpdb->last_error`.
	 * @return string
	 */
	private static function safe_error( string $error ): string {
		$first    = (string) strtok( $error, "\n" );
		$redacted = preg_replace( '/([\'"`])(?:\\\\.|(?!\1).)*\1/', '?', $first );

		return substr( null === $redacted ? $first : $redacted, 0, 160 );
	}

	/**
	 * Executes a prepared write statement.
	 *
	 * @param string $sql     SQL produced by `$wpdb->prepare()`.
	 * @param string $context Operation name.
	 * @return int Affected rows.
	 */
	protected function execute( string $sql, string $context ): int {
		return (int) $this->guard(
			function () use ( $sql ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is already the output of $wpdb->prepare() (see the class docblock).
				return $this->wpdb->query( $sql );
			},
			$context
		);
	}

	/**
	 * Fetches one row as an associative array.
	 *
	 * @param string $sql     SQL produced by `$wpdb->prepare()`.
	 * @param string $context Operation name.
	 * @return array<string, mixed>|null
	 */
	protected function fetch_row( string $sql, string $context ): ?array {
		$row = $this->guard(
			function () use ( $sql ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is already the output of $wpdb->prepare() (see the class docblock).
				$row = $this->wpdb->get_row( $sql, ARRAY_A );

				return null === $row ? array() : $row;
			},
			$context
		);

		return empty( $row ) ? null : $row;
	}

	/**
	 * Fetches rows as associative arrays.
	 *
	 * @param string $sql     SQL produced by `$wpdb->prepare()`.
	 * @param string $context Operation name.
	 * @return array<int, array<string, mixed>>
	 */
	protected function fetch_all( string $sql, string $context ): array {
		return (array) $this->guard(
			function () use ( $sql ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is already the output of $wpdb->prepare() (see the class docblock).
				$rows = $this->wpdb->get_results( $sql, ARRAY_A );

				return is_array( $rows ) ? $rows : array();
			},
			$context
		);
	}

	/**
	 * Fetches a single value.
	 *
	 * @param string $sql     SQL produced by `$wpdb->prepare()`.
	 * @param string $context Operation name.
	 * @return string|null
	 */
	protected function fetch_var( string $sql, string $context ): ?string {
		$value = $this->guard(
			function () use ( $sql ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is already the output of $wpdb->prepare() (see the class docblock).
				$value = $this->wpdb->get_var( $sql );

				return array( 'value' => $value );
			},
			$context
		);

		return null === $value['value'] ? null : (string) $value['value'];
	}

	/**
	 * Inserts a row and returns its ID.
	 *
	 * @param string               $suffix  Tables constant.
	 * @param array<string, mixed> $data    Column => value (null writes NULL).
	 * @param string               $context Operation name.
	 * @return int
	 */
	protected function insert_row( string $suffix, array $data, string $context ): int {
		$table   = $this->table( $suffix );
		$formats = $this->formats( $data );

		$this->guard(
			function () use ( $table, $data, $formats ) {
				return $this->wpdb->insert( $table, $data, $formats );
			},
			$context
		);

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Updates rows matching exact column values.
	 *
	 * @param string               $suffix  Tables constant.
	 * @param array<string, mixed> $data    Column => value.
	 * @param array<string, mixed> $where   Column => value.
	 * @param string               $context Operation name.
	 * @return int Affected rows.
	 */
	protected function update_rows( string $suffix, array $data, array $where, string $context ): int {
		$table = $this->table( $suffix );

		return (int) $this->guard(
			function () use ( $table, $data, $where ) {
				return $this->wpdb->update( $table, $data, $where, $this->formats( $data ), $this->formats( $where ) );
			},
			$context
		);
	}

	/**
	 * `$wpdb` formats for values.
	 *
	 * @param array<string, mixed> $data Values.
	 * @return string[]
	 */
	private function formats( array $data ): array {
		return array_map(
			static function ( $value ): string {
				return is_int( $value ) || is_bool( $value ) ? '%d' : '%s';
			},
			array_values( $data )
		);
	}

	/**
	 * Placeholder list for an IN clause.
	 *
	 * @param array<int, mixed> $values Values.
	 * @param string            $format Placeholder.
	 * @return string e.g. "%d,%d,%d".
	 */
	protected function placeholders( array $values, string $format = '%d' ): string {
		return implode( ',', array_fill( 0, count( $values ), $format ) );
	}

	/**
	 * Encodes a JSON column value, enforcing a size cap.
	 *
	 * @param array<mixed>|null $value     Value.
	 * @param int               $max_bytes Maximum encoded size.
	 * @return string|null
	 * @throws DatabaseException When the value cannot be encoded or is too large.
	 */
	protected function encode_json( ?array $value, int $max_bytes = self::MAX_JSON_BYTES ): ?string {
		if ( null === $value ) {
			return null;
		}

		$json = wp_json_encode( $value );

		if ( false === $json ) {
			throw new DatabaseException( 'Value could not be encoded as JSON.' );
		}

		if ( strlen( $json ) > $max_bytes ) {
			throw new DatabaseException( sprintf( 'JSON value exceeds %d bytes.', (int) $max_bytes ) );
		}

		return $json;
	}

	/**
	 * Decodes a JSON column value.
	 *
	 * @param mixed $json Stored value.
	 * @return array<mixed>
	 */
	public static function decode_json( $json ): array {
		if ( ! is_string( $json ) || '' === $json ) {
			return array();
		}

		$decoded = json_decode( $json, true );

		return is_array( $decoded ) ? $decoded : array();
	}
}
