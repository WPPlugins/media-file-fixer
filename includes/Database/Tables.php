<?php
/**
 * Custom table name registry.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves Media File Fixer table names from the WordPress table prefix.
 *
 * Names are computed on every call so `switch_to_blog()` on multisite resolves the right site's
 * tables. Never hard-code "wp_".
 */
class Tables {

	const SCANS            = 'scans';
	const JOBS             = 'jobs';
	const RESOURCES        = 'resources';
	const REFERENCES       = 'references';
	const ISSUES           = 'issues';
	const REPAIRS          = 'repairs';
	const REPAIR_SNAPSHOTS = 'repair_snapshots';
	const REPAIR_ITEMS     = 'repair_items';

	/**
	 * Infix between the WordPress prefix and the table suffix.
	 */
	const INFIX = 'media_file_fixer_';

	/**
	 * WordPress database object.
	 *
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * Optional fixed prefix (tests); null follows `$wpdb->prefix`.
	 *
	 * @var string|null
	 */
	private $prefix;

	/**
	 * Constructor.
	 *
	 * @param \wpdb       $wpdb   WordPress database object.
	 * @param string|null $prefix Fixed table prefix, or null to follow `$wpdb->prefix`.
	 */
	public function __construct( \wpdb $wpdb, ?string $prefix = null ) {
		$this->wpdb   = $wpdb;
		$this->prefix = $prefix;
	}

	/**
	 * Table suffixes in dependency-free creation order.
	 *
	 * @return string[]
	 */
	public static function suffixes(): array {
		return array(
			self::SCANS,
			self::JOBS,
			self::RESOURCES,
			self::REFERENCES,
			self::ISSUES,
			self::REPAIRS,
			self::REPAIR_SNAPSHOTS,
			self::REPAIR_ITEMS,
		);
	}

	/**
	 * Current table prefix.
	 *
	 * @return string
	 */
	public function prefix(): string {
		return null === $this->prefix ? (string) $this->wpdb->prefix : $this->prefix;
	}

	/**
	 * Full name of a table.
	 *
	 * @param string $suffix One of the class constants.
	 * @return string
	 * @throws \InvalidArgumentException For unknown tables.
	 */
	public function name( string $suffix ): string {
		if ( ! in_array( $suffix, self::suffixes(), true ) ) {
			throw new \InvalidArgumentException( sprintf( 'Unknown table "%s".', esc_html( $suffix ) ) );
		}

		return $this->prefix() . self::INFIX . $suffix;
	}

	/**
	 * All full table names keyed by suffix.
	 *
	 * @return array<string, string>
	 */
	public function all(): array {
		$names = array();

		foreach ( self::suffixes() as $suffix ) {
			$names[ $suffix ] = $this->name( $suffix );
		}

		return $names;
	}

	/**
	 * All table names for an arbitrary prefix (e.g. another multisite site's prefix).
	 *
	 * @param string $prefix Table prefix.
	 * @return string[]
	 */
	public static function for_prefix( string $prefix ): array {
		return array_map(
			static function ( string $suffix ) use ( $prefix ): string {
				return $prefix . self::INFIX . $suffix;
			},
			self::suffixes()
		);
	}
}
