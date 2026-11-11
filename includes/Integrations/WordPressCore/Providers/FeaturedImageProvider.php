<?php
/**
 * Featured image reference provider.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Integrations\WordPressCore\Providers;

use MediaFileFixer\Database\Repositories\WordPressContentRepository;
use MediaFileFixer\Scanner\ScanScope;
use MediaFileFixer\Usage\DiscoveryBatch;
use MediaFileFixer\Usage\DiscoverySinkInterface;
use MediaFileFixer\Usage\ObjectType;
use MediaFileFixer\Usage\ReferenceData;
use MediaFileFixer\Usage\ReferenceProviderInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Featured images (`_thumbnail_id`) of scanned post types, including ones that never appear in content.
 */
final class FeaturedImageProvider implements ReferenceProviderInterface {

	const KEY      = 'core.featured_image';
	const PROVIDER = 'wordpress-core';
	const SOURCE   = 'featured_image';

	/**
	 * Content repository.
	 *
	 * @var WordPressContentRepository
	 */
	private $content;

	/**
	 * Constructor.
	 *
	 * @param WordPressContentRepository $content Content repository.
	 */
	public function __construct( WordPressContentRepository $content ) {
		$this->content = $content;
	}

	/**
	 * {@inheritDoc}
	 */
	public function key(): string {
		return self::KEY;
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Scanning featured images', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function priority(): int {
		return 20;
	}

	/**
	 * {@inheritDoc}
	 */
	public function batch_size(): int {
		return 200;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ScanScope $scope Scope.
	 */
	public function supports( ScanScope $scope ): bool {
		return ! empty( $scope->post_types() );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ScanScope $scope Scope.
	 */
	public function count( ScanScope $scope ): int {
		return $this->content->count_featured_images( $scope->post_types(), ScanScope::POST_STATUSES );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ScanScope              $scope      Scope.
	 * @param array<string, mixed>   $checkpoint Checkpoint.
	 * @param int                    $limit      Limit.
	 * @param DiscoverySinkInterface $sink       Sink.
	 */
	public function discover( ScanScope $scope, array $checkpoint, int $limit, DiscoverySinkInterface $sink ): DiscoveryBatch {
		$after     = max( 0, (int) ( $checkpoint['after_id'] ?? 0 ) );
		$rows      = $this->content->featured_images_after( $scope->post_types(), ScanScope::POST_STATUSES, $after, $limit );
		$processed = array();

		foreach ( $rows as $row ) {
			$post_id = (int) $row['ID'];
			$raw     = trim( (string) $row['meta_value'] );
			$after   = max( $after, $post_id );

			$processed[ $post_id ] = true;

			// Unset/placeholder values (0, -1, empty) mean "no featured image"; garbage is not a reference either.
			if ( ! ctype_digit( $raw ) || (int) $raw <= 0 ) {
				continue;
			}

			$sink->add_attachment(
				(int) $raw,
				new ReferenceData( self::PROVIDER, self::SOURCE, ObjectType::POST, $post_id, '_thumbnail_id', $raw, array( 'meta' => '_thumbnail_id' ), (string) $row['post_type'], (int) $raw )
			);
		}

		return new DiscoveryBatch( array( 'after_id' => $after ), count( $processed ), count( $rows ) < $limit );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ScanScope $scope Scope.
	 */
	public function reconciliation_scope( ScanScope $scope ): array {
		return array_map(
			static function ( string $type ): array {
				return array( self::PROVIDER, self::SOURCE, $type );
			},
			$scope->post_types()
		);
	}
}
