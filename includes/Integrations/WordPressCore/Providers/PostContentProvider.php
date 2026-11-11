<?php
/**
 * Post content reference provider.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Integrations\WordPressCore\Providers;

use MediaFileFixer\Database\Repositories\WordPressContentRepository;
use MediaFileFixer\Integrations\BuilderSources;
use MediaFileFixer\Scanner\Content\ContentOccurrence;
use MediaFileFixer\Scanner\Content\ContentParser;
use MediaFileFixer\Scanner\ScanScope;
use MediaFileFixer\Usage\DiscoveryBatch;
use MediaFileFixer\Usage\DiscoverySinkInterface;
use MediaFileFixer\Usage\ReferenceData;
use MediaFileFixer\Usage\ReferenceProviderInterface;
use MediaFileFixer\Usage\ReferenceType;
use MediaFileFixer\Usage\ObjectType;

defined( 'ABSPATH' ) || exit;

/**
 * Media in stored `post_content` of scanned post types (Gutenberg blocks + HTML).
 *
 * On a page whose content a builder owns, `post_content` is not content at all: Elementor and
 * builders like it render from their own storage and rewrite `post_content` as a plain-text copy
 * whenever the page is saved. Those references are still recorded — the copy really does name the
 * file, so recording it keeps the media discovered, validated and reported even when it comes from a
 * widget this plugin cannot read — but they are recorded as `ReferenceType::GENERATED`, so they are
 * never counted as a location and never repaired. The real location comes from the builder's own
 * provider (see `Integrations\Elementor`).
 */
final class PostContentProvider implements ReferenceProviderInterface {

	const KEY      = 'core.post_content';
	const PROVIDER = 'wordpress-core';
	const SOURCE   = 'post_content';

	/**
	 * Most content bytes loaded per batch (a single larger post is still processed alone).
	 */
	const BATCH_BYTES = 8388608;

	/**
	 * Content repository.
	 *
	 * @var WordPressContentRepository
	 */
	private $content;

	/**
	 * Parser.
	 *
	 * @var ContentParser
	 */
	private $parser;

	/**
	 * Builders that own a post's content, making `post_content` generated output.
	 *
	 * @var BuilderSources
	 */
	private $builders;

	/**
	 * Constructor.
	 *
	 * @param WordPressContentRepository $content  Content repository.
	 * @param ContentParser              $parser   Parser.
	 * @param BuilderSources             $builders Builder detection.
	 */
	public function __construct( WordPressContentRepository $content, ContentParser $parser, BuilderSources $builders ) {
		$this->content  = $content;
		$this->parser   = $parser;
		$this->builders = $builders;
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
		return __( 'Scanning content', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function priority(): int {
		return 10;
	}

	/**
	 * {@inheritDoc}
	 */
	public function batch_size(): int {
		return 25;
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
		return $this->content->count_posts( $scope->post_types(), ScanScope::POST_STATUSES );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Reads content sizes first and loads content only up to BATCH_BYTES per batch (always at least
	 * one post), so a batch of very large posts cannot exhaust memory. Posts above the parser's
	 * maximum are reported as skipped items without loading their content.
	 *
	 * @param ScanScope              $scope      Scope.
	 * @param array<string, mixed>   $checkpoint Checkpoint.
	 * @param int                    $limit      Limit.
	 * @param DiscoverySinkInterface $sink       Sink.
	 */
	public function discover( ScanScope $scope, array $checkpoint, int $limit, DiscoverySinkInterface $sink ): DiscoveryBatch {
		$after    = max( 0, (int) ( $checkpoint['after_id'] ?? 0 ) );
		$rows     = $this->content->posts_after( $scope->post_types(), ScanScope::POST_STATUSES, $after, $limit );
		$max      = ContentParser::max_bytes();
		$included = array();
		$bytes    = 0;

		foreach ( $rows as $row ) {
			$size = (int) $row['bytes'];

			if ( ! empty( $included ) && $size <= $max && $bytes + $size > self::BATCH_BYTES ) {
				break;
			}

			$included[] = $row;
			$bytes     += $size <= $max ? $size : 0;
		}

		$load = array();
		foreach ( $included as $row ) {
			if ( (int) $row['bytes'] <= $max ) {
				$load[] = (int) $row['ID'];
			}
		}

		$contents = empty( $load ) ? array() : $this->content->post_contents( $load );

		foreach ( $included as $row ) {
			$post_id = (int) $row['ID'];
			$after   = $post_id;

			if ( (int) $row['bytes'] > $max ) {
				$sink->item_error( ObjectType::POST, $post_id, 'ContentTooLargeException' );
				continue;
			}

			try {
				$occurrences = $this->parser->parse( $contents[ $post_id ] ?? '' );
			} catch ( \Throwable $exception ) {
				$sink->item_error( ObjectType::POST, $post_id, ( new \ReflectionClass( $exception ) )->getShortName() );
				continue;
			}

			// Output, not a location, when a builder renders this page from its own storage.
			$type = null === $this->builders->controlling( $post_id ) ? ReferenceType::USAGE : ReferenceType::GENERATED;

			foreach ( $occurrences as $occurrence ) {
				try {
					$location = new ReferenceData( self::PROVIDER, self::SOURCE, ObjectType::POST, $post_id, 'post_content', $occurrence->value, $occurrence->field_path, (string) $row['post_type'], $occurrence->attachment_id, $type );
				} catch ( \InvalidArgumentException $exception ) {
					// Unusable raw value (e.g. absurdly long URL): not a reference we can locate.
					continue;
				}

				if ( ContentOccurrence::KIND_ATTACHMENT === $occurrence->kind ) {
					$sink->add_attachment( (int) $occurrence->value, $location );
				} else {
					$sink->add_url( $occurrence->value, $location, $occurrence->media_hint, $occurrence->require_extension );
				}
			}
		}//end foreach

		$done = count( $included ) === count( $rows ) && count( $rows ) < $limit;

		return new DiscoveryBatch( array( 'after_id' => $after ), count( $included ), $done );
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
