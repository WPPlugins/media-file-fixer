<?php
/**
 * Reference provider contract.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Usage;

use MediaFileFixer\Scanner\ScanScope;

defined( 'ABSPATH' ) || exit;

/**
 * Discovers media usages in one kind of storage (post content, featured images, Media Library,
 * and later WooCommerce, Elementor, ACF…).
 *
 * Public extension point: register providers on `media_file_fixer_register_reference_providers`.
 * Providers must be deterministic and resumable: `discover()` processes at most `$limit` items
 * after `$checkpoint` using stable keyset ordering, never OFFSET pagination.
 */
interface ReferenceProviderInterface {

	/**
	 * Unique key ([a-z0-9_.-]), e.g. "core.post_content".
	 *
	 * @return string
	 */
	public function key(): string;

	/**
	 * Stage label shown while this provider runs (e.g. "Scanning content").
	 *
	 * @return string
	 */
	public function label(): string;

	/**
	 * Execution order (lower runs first).
	 *
	 * @return int
	 */
	public function priority(): int;

	/**
	 * Default batch size (items per batch); filterable by the scanner.
	 *
	 * @return int
	 */
	public function batch_size(): int;

	/**
	 * Whether this provider participates in a scan scope.
	 *
	 * @param ScanScope $scope Scope.
	 * @return bool
	 */
	public function supports( ScanScope $scope ): bool;

	/**
	 * Total items for progress (may be approximate; content changing during a scan is tolerated).
	 *
	 * @param ScanScope $scope Scope.
	 * @return int
	 */
	public function count( ScanScope $scope ): int;

	/**
	 * Processes the next batch and reports findings to the sink.
	 *
	 * @param ScanScope              $scope      Scope.
	 * @param array<string, mixed>   $checkpoint Position returned by the previous batch ([] to start).
	 * @param int                    $limit      Maximum items.
	 * @param DiscoverySinkInterface $sink       Sink.
	 * @return DiscoveryBatch
	 */
	public function discover( ScanScope $scope, array $checkpoint, int $limit, DiscoverySinkInterface $sink ): DiscoveryBatch;

	/**
	 * Reference scope this provider fully covers when its discovery completes:
	 * list of [provider id, source, object_subtype|null]. Used for stale reconciliation after a
	 * successfully completed scan only.
	 *
	 * @param ScanScope $scope Scope.
	 * @return array<int, array{0: string, 1: string, 2: string|null}>
	 */
	public function reconciliation_scope( ScanScope $scope ): array;
}
