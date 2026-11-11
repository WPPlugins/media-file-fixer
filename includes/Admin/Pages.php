<?php
/**
 * Admin page slugs and URLs.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for admin page slugs.
 */
final class Pages {

	const DASHBOARD = 'media-file-fixer';
	const SCAN      = 'media-file-fixer-scan';
	const ISSUES    = 'media-file-fixer-issues';
	const REPAIRS   = 'media-file-fixer-repairs';
	const SETTINGS  = 'media-file-fixer-settings';

	/**
	 * URL of an admin page.
	 *
	 * @param string               $slug Page slug.
	 * @param array<string, mixed> $args Extra query arguments.
	 * @return string Unescaped URL.
	 */
	public static function url( string $slug, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * URL of an issue's detail view.
	 *
	 * @param int                   $issue_id Issue ID.
	 * @param array<string, scalar> $args     Extra query arguments (e.g. the usage page).
	 * @return string Unescaped URL.
	 */
	public static function issue_url( int $issue_id, array $args = array() ): string {
		return self::url( self::ISSUES, array( 'issue' => $issue_id ) + $args );
	}

	/**
	 * URL of a repair's detail view.
	 *
	 * @param int                   $repair_id Repair ID.
	 * @param array<string, scalar> $args      Extra query arguments.
	 * @return string Unescaped URL.
	 */
	public static function repair_url( int $repair_id, array $args = array() ): string {
		return self::url( self::REPAIRS, array( 'repair' => $repair_id ) + $args );
	}
}
