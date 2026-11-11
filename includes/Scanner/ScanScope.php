<?php
/**
 * Scan scope.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Scanner;

defined( 'ABSPATH' ) || exit;

/**
 * What a scan covers. Built from user-selected sources and persisted in `scans.options`.
 *
 * Free 1.0 sources: posts, pages, media_library. Additional post types can be made available with
 * the `media_file_fixer_scan_post_types` filter (not scanned automatically).
 */
final class ScanScope {

	const SOURCE_POSTS         = 'posts';
	const SOURCE_PAGES         = 'pages';
	const SOURCE_MEDIA_LIBRARY = 'media_library';

	/**
	 * Content statuses scanned (CLAUDE.md Phase 3 decision). Trash, auto-draft and revisions are excluded.
	 */
	const POST_STATUSES = array( 'publish', 'private', 'future', 'draft', 'pending' );

	/**
	 * Attachment statuses scanned by the Media Library provider.
	 */
	const ATTACHMENT_STATUSES = array( 'inherit', 'private' );

	/**
	 * Post types to scan.
	 *
	 * @var string[]
	 */
	private $post_types;

	/**
	 * Whether Media Library attachments are scanned.
	 *
	 * @var bool
	 */
	private $media_library;

	/**
	 * Constructor.
	 *
	 * @param string[] $post_types    Post types.
	 * @param bool     $media_library Media Library included.
	 * @throws \InvalidArgumentException When nothing is selected or a post type is not allowed.
	 */
	public function __construct( array $post_types, bool $media_library ) {
		$allowed    = self::allowed_post_types();
		$post_types = array_values( array_unique( array_map( 'strval', $post_types ) ) );

		foreach ( $post_types as $post_type ) {
			if ( ! in_array( $post_type, $allowed, true ) ) {
				throw new \InvalidArgumentException( 'Post type is not available for scanning.' );
			}
		}

		if ( empty( $post_types ) && ! $media_library ) {
			throw new \InvalidArgumentException( 'Select at least one scan source.' );
		}

		sort( $post_types );

		$this->post_types    = $post_types;
		$this->media_library = $media_library;
	}

	/**
	 * Post types that may be scanned.
	 *
	 * @return string[]
	 */
	public static function allowed_post_types(): array {
		/**
		 * Filters the post types Media File Fixer is allowed to scan. Defaults to posts and pages.
		 *
		 * Extension point for future custom post type providers; adding a type here does not scan it
		 * unless a scan's options include it.
		 *
		 * @since 0.1.0
		 *
		 * @param string[] $post_types Post type names.
		 */
		$types = apply_filters( 'media_file_fixer_scan_post_types', array( 'post', 'page' ) );

		return array_values(
			array_filter(
				array_map( 'strval', (array) $types ),
				static function ( string $type ): bool {
					return 'attachment' !== $type && 'revision' !== $type && (bool) preg_match( '/^[a-z0-9_\-]{1,20}$/', $type );
				}
			)
		);
	}

	/**
	 * Scope from UI sources.
	 *
	 * @param string[] $sources posts, pages, media_library.
	 * @return self
	 */
	public static function from_sources( array $sources ): self {
		$types = array();

		if ( in_array( self::SOURCE_POSTS, $sources, true ) ) {
			$types[] = 'post';
		}

		if ( in_array( self::SOURCE_PAGES, $sources, true ) ) {
			$types[] = 'page';
		}

		return new self( $types, in_array( self::SOURCE_MEDIA_LIBRARY, $sources, true ) );
	}

	/**
	 * Scope from persisted scan options.
	 *
	 * @param array<string, mixed> $options Options.
	 * @return self
	 */
	public static function from_options( array $options ): self {
		return new self( (array) ( $options['post_types'] ?? array() ), ! empty( $options['media_library'] ) );
	}

	/**
	 * Persistable options.
	 *
	 * @return array<string, mixed>
	 */
	public function to_options(): array {
		return array(
			'post_types'    => $this->post_types,
			'media_library' => $this->media_library,
			'post_statuses' => self::POST_STATUSES,
		);
	}

	/**
	 * Post types.
	 *
	 * @return string[]
	 */
	public function post_types(): array {
		return $this->post_types;
	}

	/**
	 * Whether the Media Library is included.
	 *
	 * @return bool
	 */
	public function includes_media_library(): bool {
		return $this->media_library;
	}
}
