<?php
/**
 * Elementor Image widget reference provider.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Integrations\Elementor\Providers;

use MediaFileFixer\Database\Repositories\WordPressContentRepository;
use MediaFileFixer\Integrations\Elementor\ElementorDocument;
use MediaFileFixer\Scanner\ScanScope;
use MediaFileFixer\Usage\DiscoveryBatch;
use MediaFileFixer\Usage\DiscoverySinkInterface;
use MediaFileFixer\Usage\ObjectType;
use MediaFileFixer\Usage\ReferenceData;
use MediaFileFixer\Usage\ReferenceProviderInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Images used by Elementor Image widgets, read from the page's own `_elementor_data`.
 *
 * This is the location that matters on an Elementor page. The widget is what Elementor renders from,
 * so it is the only place where changing the image changes what a visitor sees — and it is therefore
 * the location this plugin reports and repairs. The copy Elementor leaves in `post_content` is
 * recorded separately as generated output and never counted (`ReferenceType::GENERATED`).
 *
 * One widget becomes **one** reference. The widget holds the address and the attachment id as two
 * settings, but they describe a single picture, so recording them separately would show one image
 * the person sees once as two locations. The address is the reference (it is what a browser requests,
 * which is the identity rule in CLAUDE.md ADR-024) and the attachment id travels with it as the hint
 * a repair needs.
 *
 * Read-only, like every provider. Nothing here writes to the page.
 */
final class ImageWidgetProvider implements ReferenceProviderInterface {

	const KEY      = 'elementor.image_widget';
	const PROVIDER = 'elementor';
	const SOURCE   = 'elementor_image';

	/**
	 * Content repository.
	 *
	 * @var WordPressContentRepository
	 */
	private $content;

	/**
	 * Elementor data.
	 *
	 * @var ElementorDocument
	 */
	private $document;

	/**
	 * Whether the site holds any Elementor data at all, remembered per scan.
	 *
	 * @var bool|null
	 */
	private $has_data = null;

	/**
	 * Constructor.
	 *
	 * @param WordPressContentRepository $content  Content repository.
	 * @param ElementorDocument          $document Elementor data.
	 */
	public function __construct( WordPressContentRepository $content, ElementorDocument $document ) {
		$this->content  = $content;
		$this->document = $document;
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
		return __( 'Scanning Elementor pages', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * After the content providers: the Elementor data is the source of truth, but the order only
	 * decides which stage the person sees first.
	 */
	public function priority(): int {
		return 25;
	}

	/**
	 * {@inheritDoc}
	 */
	public function batch_size(): int {
		return 50;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ScanScope $scope Scope.
	 */
	public function supports( ScanScope $scope ): bool {
		if ( empty( $scope->post_types() ) ) {
			return false;
		}

		// Normally: Elementor is running, so there are widgets to read.
		//
		// But this provider also has to take part when Elementor has been **deactivated** and its data
		// left behind. It emits nothing then — a dormant widget is not a location, because nothing
		// renders it — and that is precisely the point: taking part means its reconciliation scope is
		// declared, so the widget references found by earlier scans are deactivated instead of being
		// counted for ever beside the `post_content` that now renders in their place.
		//
		// A site that has never had Elementor is skipped entirely, so no scan of it mentions Elementor.
		return $this->document->is_active() || $this->has_data( $scope );
	}

	/**
	 * Whether any scanned post holds Elementor data (one indexed count, remembered per instance).
	 *
	 * @param ScanScope $scope Scope.
	 * @return bool
	 */
	private function has_data( ScanScope $scope ): bool {
		if ( null === $this->has_data ) {
			$this->has_data = $this->content->count_posts_with_meta( ElementorDocument::DATA_META, $scope->post_types(), ScanScope::POST_STATUSES ) > 0;
		}

		return $this->has_data;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ScanScope $scope Scope.
	 */
	public function count( ScanScope $scope ): int {
		// Nothing is read when Elementor is not running, so nothing is counted towards progress either.
		return $this->document->is_active()
			? $this->content->count_posts_with_meta( ElementorDocument::DATA_META, $scope->post_types(), ScanScope::POST_STATUSES )
			: 0;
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
		$after = max( 0, (int) ( $checkpoint['after_id'] ?? 0 ) );

		if ( ! $this->document->is_active() ) {
			// Elementor is gone: its widgets render nothing, so they are no longer locations. Finishing
			// immediately still lets the scan reconcile this provider's scope, which is what retires
			// the references earlier scans recorded.
			return new DiscoveryBatch( $checkpoint, 0, true );
		}

		$rows = $this->content->posts_with_meta_after( ElementorDocument::DATA_META, $scope->post_types(), ScanScope::POST_STATUSES, $after, $limit );

		foreach ( $rows as $row ) {
			$post_id = (int) $row['ID'];
			$after   = $post_id;

			try {
				$widgets = $this->document->image_widgets( $this->document->decode( (string) $row['meta_value'] ) );
			} catch ( \Throwable $exception ) {
				$sink->item_error( ObjectType::POST, $post_id, ( new \ReflectionClass( $exception ) )->getShortName() );
				continue;
			}

			foreach ( $widgets as $widget ) {
				try {
					$location = new ReferenceData(
						self::PROVIDER,
						self::SOURCE,
						ObjectType::POST,
						$post_id,
						ElementorDocument::DATA_META,
						$widget->url,
						$widget->field_path(),
						(string) $row['post_type'],
						$widget->attachment_id > 0 ? $widget->attachment_id : null
					);
				} catch ( \InvalidArgumentException $exception ) {
					// Unusable address or locator: not a reference that could be found again.
					continue;
				}

				$sink->add_url( $widget->url, $location, 'image' );
			}
		}//end foreach

		return new DiscoveryBatch( array( 'after_id' => $after ), count( $rows ), count( $rows ) < $limit );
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
