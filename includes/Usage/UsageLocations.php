<?php
/**
 * Where a media resource is used.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Usage;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Entities\Reference;
use MediaFileFixer\Database\Repositories\ReferenceRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the usage index for one resource and describes every location in human terms:
 * which content holds it, what kind of content it is, where inside that content the
 * reference sits, and how to edit or view it.
 *
 * References are grouped by the content object, so a file used three times in one post is one
 * row with three occurrences — the scan already records occurrences without duplicating them.
 * Media Library records are never usages (CLAUDE.md principle 12): an attachment nothing uses
 * is reported as zero locations, which is information, not a problem.
 *
 * Extension points for later providers (WooCommerce, Elementor, ACF):
 * `media_file_fixer_usage_source_labels`, `media_file_fixer_usage_occurrence` (both in
 * `UsageLabels`) and `media_file_fixer_usage_object` for objects this plugin cannot resolve.
 */
class UsageLocations {

	/**
	 * Usage locations listed per page.
	 */
	const PER_PAGE = 25;

	/**
	 * References.
	 *
	 * @var ReferenceRepository
	 */
	private $references;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param ReferenceRepository $references References.
	 * @param LoggerInterface     $logger     Logger.
	 */
	public function __construct( ReferenceRepository $references, LoggerInterface $logger ) {
		$this->references = $references;
		$this->logger     = $logger;
	}

	/**
	 * Usage locations of a resource, grouped by content object and paginated.
	 *
	 * @param int $resource_id Resource ID.
	 * @param int $page        1-based page.
	 * @return array{total: int, objects: int, page: int, pages: int, per_page: int, groups: array<int, array<string, mixed>>, stale: int, record: string}
	 */
	public function for_resource( int $resource_id, int $page = 1 ): array {
		$empty = array(
			'total'    => 0,
			'objects'  => 0,
			'page'     => 1,
			'pages'    => 1,
			'per_page' => self::PER_PAGE,
			'groups'   => array(),
			'stale'    => 0,
			'record'   => '',
		);

		try {
			$total   = $this->references->count_for_resource( $resource_id );
			$objects = $this->references->count_objects_for_resource( $resource_id );
			$stale   = max( 0, $this->references->count_for_resource( $resource_id, false ) - $total );
			$pages   = max( 1, (int) ceil( $total / self::PER_PAGE ) );
			$page    = max( 1, min( $page, $pages ) );
			$rows    = 0 === $total ? array() : $this->references->for_resource( $resource_id, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE, true, ReferenceType::USAGE );
			$record  = $this->references->for_resource( $resource_id, 1, 0, true, ReferenceType::RECORD );
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Usage locations unavailable for the admin screen.' );

			return $empty;
		}

		return array(
			'total'    => $total,
			'objects'  => $objects,
			'page'     => $page,
			'pages'    => $pages,
			'per_page' => self::PER_PAGE,
			'groups'   => $this->group( $rows ),
			'stale'    => $stale,
			'record'   => empty( $record ) ? '' : $this->object_data( $record[0] )['title'],
		);
	}

	/**
	 * Groups references by content object, in the order they were read.
	 *
	 * @param Reference[] $references References of one page.
	 * @return array<int, array<string, mixed>>
	 */
	private function group( array $references ): array {
		$this->prime( $references );

		$groups = array();

		foreach ( $references as $reference ) {
			$key = $reference->object_type . ':' . $reference->object_id;

			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = $this->object_data( $reference ) + array(
					'object_type' => $reference->object_type,
					'object_id'   => (int) $reference->object_id,
					'sources'     => array(),
					'occurrences' => array(),
				);
			}

			$source = UsageLabels::source_label( $reference->source, $reference->provider );

			if ( ! in_array( $source, $groups[ $key ]['sources'], true ) ) {
				$groups[ $key ]['sources'][] = $source;
			}

			$groups[ $key ]['occurrences'][] = array(
				'label'     => UsageLabels::occurrence_label( (array) $reference->field_path, $reference->source ),
				'source'    => $source,
				'reference' => (string) $reference->raw_value,
			);
		}//end foreach

		return array_values( $groups );
	}

	/**
	 * Loads the posts of a page of references in one query.
	 *
	 * @param Reference[] $references References.
	 * @return void
	 */
	private function prime( array $references ): void {
		$ids = array();

		foreach ( $references as $reference ) {
			if ( ObjectType::POST === $reference->object_type ) {
				$ids[] = (int) $reference->object_id;
			}
		}

		if ( ! empty( $ids ) ) {
			_prime_post_caches( array_values( array_unique( $ids ) ), false, false );
		}
	}

	/**
	 * Title, content type and links of the object holding a reference.
	 *
	 * @param Reference $reference Reference.
	 * @return array{title: string, type_label: string, status_label: string, edit_url: string, view_url: string}
	 */
	private function object_data( Reference $reference ): array {
		$data = array(
			'title'        => '',
			'type_label'   => '',
			'status_label' => '',
			'edit_url'     => '',
			'view_url'     => '',
		);

		if ( ObjectType::POST === $reference->object_type ) {
			$data = $this->post_data( (int) $reference->object_id, $data );
		}

		if ( '' === $data['title'] ) {
			/* translators: 1: Object type (post, term, user…), 2: Object ID. */
			$data['title'] = sprintf( _x( '%1$s #%2$s', 'content type and the ID of an item with no title', 'media-file-fixer' ), UsageLabels::source_label( $reference->object_type ), number_format_i18n( (int) $reference->object_id ) );
		}

		if ( '' === $data['type_label'] ) {
			$data['type_label'] = UsageLabels::source_label( '' === $reference->object_subtype ? $reference->object_type : $reference->object_subtype );
		}

		/**
		 * Filters the content object described in a usage list.
		 *
		 * Lets integrations describe objects this plugin does not know (terms, users, options or
		 * their own storage) with a real title, content type and edit/view links.
		 *
		 * @since 0.4.0
		 *
		 * @param array{title: string, type_label: string, status_label: string, edit_url: string, view_url: string} $data      Description.
		 * @param Reference                                                                                          $reference Reference.
		 */
		$filtered = apply_filters( 'media_file_fixer_usage_object', $data, $reference );

		return is_array( $filtered ) ? array_merge( $data, array_intersect_key( $filtered, $data ) ) : $data;
	}

	/**
	 * Description of a WordPress post (any post type, including attachments).
	 *
	 * @param int                   $post_id Post ID.
	 * @param array<string, string> $data    Defaults.
	 * @return array<string, string>
	 */
	private function post_data( int $post_id, array $data ): array {
		$post = get_post( $post_id );

		if ( ! $post instanceof \WP_Post ) {
			return $data;
		}

		$title  = trim( wp_strip_all_tags( $post->post_title ) );
		$object = get_post_type_object( $post->post_type );
		$status = get_post_status_object( $post->post_status );

		$data['title']      = '' === $title ? __( '(no title)', 'media-file-fixer' ) : $title;
		$data['type_label'] = null === $object ? UsageLabels::source_label( $post->post_type ) : (string) $object->labels->singular_name;
		$data['edit_url']   = (string) get_edit_post_link( $post->ID, 'raw' );

		if ( 'publish' !== $post->post_status && null !== $status ) {
			$data['status_label'] = (string) $status->label;
		}

		if ( is_post_publicly_viewable( $post ) ) {
			$data['view_url'] = (string) get_permalink( $post );
		}

		return $data;
	}
}
