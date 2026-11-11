<?php
/**
 * Result of one provider batch.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Usage;

defined( 'ABSPATH' ) || exit;

/**
 * Checkpoint and counters returned by ReferenceProviderInterface::discover().
 */
final class DiscoveryBatch {

	/**
	 * Resume position (e.g. ['after_id' => 1234]).
	 *
	 * @var array<string, mixed>
	 */
	public $checkpoint;

	/**
	 * Items processed in this batch.
	 *
	 * @var int
	 */
	public $processed;

	/**
	 * Whether the provider has no more items.
	 *
	 * @var bool
	 */
	public $done;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $checkpoint Resume position.
	 * @param int                  $processed  Items processed.
	 * @param bool                 $done       No more items.
	 */
	public function __construct( array $checkpoint, int $processed, bool $done ) {
		$this->checkpoint = $checkpoint;
		$this->processed  = max( 0, $processed );
		$this->done       = $done;
	}
}
