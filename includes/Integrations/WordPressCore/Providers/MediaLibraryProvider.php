<?php
/**
 * Media Library reference provider.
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
use MediaFileFixer\Usage\ReferenceType;

defined( 'ABSPATH' ) || exit;

/**
 * Every Media Library attachment, used or not (CLAUDE.md principle 12).
 *
 * Emits a `record` reference (the attachment's `_wp_attached_file`), never a usage, so unused
 * attachments are validated later but show "Used in 0 locations" and are never an issue for being
 * unused. Performs no filesystem checks (Phase 4).
 */
final class MediaLibraryProvider implements ReferenceProviderInterface {

	const KEY      = 'core.media_library';
	const PROVIDER = 'wordpress-core';
	const SOURCE   = 'media_library';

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
		return __( 'Scanning Media Library', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function priority(): int {
		return 30;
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
		return $scope->includes_media_library();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ScanScope $scope Scope.
	 */
	public function count( ScanScope $scope ): int {
		return $this->content->count_attachments( ScanScope::ATTACHMENT_STATUSES );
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
		$rows  = $this->content->attachments_after( ScanScope::ATTACHMENT_STATUSES, $after, $limit );

		foreach ( $rows as $row ) {
			$id       = (int) $row['ID'];
			$after    = $id;
			$attached = trim( (string) ( $row['attached_file'] ?? '' ) );

			$sink->add_attachment(
				$id,
				new ReferenceData( self::PROVIDER, self::SOURCE, ObjectType::POST, $id, '_wp_attached_file', '' === $attached ? (string) $id : $attached, array( 'meta' => '_wp_attached_file' ), 'attachment', $id, ReferenceType::RECORD ),
				array(
					'exists'        => true,
					'attached_file' => $attached,
					'mime_type'     => (string) $row['post_mime_type'],
				)
			);
		}

		return new DiscoveryBatch( array( 'after_id' => $after ), count( $rows ), count( $rows ) < $limit );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ScanScope $scope Scope.
	 */
	public function reconciliation_scope( ScanScope $scope ): array {
		return array( array( self::PROVIDER, self::SOURCE, null ) );
	}
}
