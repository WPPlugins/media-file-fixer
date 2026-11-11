<?php
/**
 * Repair history data for the admin screens.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Entities\Repair;
use MediaFileFixer\Database\Entities\RepairItem;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Database\Repositories\RepairRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Diagnosis\IssuePresenter;
use MediaFileFixer\Diagnosis\IssueTypes;
use MediaFileFixer\Repair\RepairAction;
use MediaFileFixer\Repair\RepairPresenter;
use MediaFileFixer\Repair\RollbackService;
use MediaFileFixer\Usage\UsageLabels;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the repair history for the Repair History screen: the list of everything Media File Fixer
 * changed, and the detail of one repair with the values before and after, the place it happened,
 * the issue it addressed and whether it can still be undone.
 */
class RepairOverview {

	/**
	 * Rows per page.
	 */
	const PER_PAGE = 20;

	/**
	 * Repairs.
	 *
	 * @var RepairRepository
	 */
	private $repairs;

	/**
	 * Issues.
	 *
	 * @var IssueRepository
	 */
	private $issues;

	/**
	 * Resources.
	 *
	 * @var ResourceRepository
	 */
	private $resources;

	/**
	 * Rollback.
	 *
	 * @var RollbackService|null
	 */
	private $rollback;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param RepairRepository     $repairs   Repairs.
	 * @param IssueRepository      $issues    Issues.
	 * @param ResourceRepository   $resources Resources.
	 * @param LoggerInterface      $logger    Logger.
	 * @param RollbackService|null $rollback  Rollback service.
	 */
	public function __construct( RepairRepository $repairs, IssueRepository $issues, ResourceRepository $resources, LoggerInterface $logger, ?RollbackService $rollback = null ) {
		$this->repairs   = $repairs;
		$this->issues    = $issues;
		$this->resources = $resources;
		$this->logger    = $logger;
		$this->rollback  = $rollback;
	}

	/**
	 * A page of history rows.
	 *
	 * @param array<string, mixed> $filters Filters (status, action, search).
	 * @param int                  $page    1-based page.
	 * @return array{rows: array<int, array<string, mixed>>, total: int, page: int, pages: int, counts: array<string, int>}
	 */
	public function history( array $filters, int $page = 1 ): array {
		$empty = array(
			'rows'   => array(),
			'total'  => 0,
			'page'   => 1,
			'pages'  => 1,
			'counts' => array(),
		);

		try {
			$total  = $this->repairs->count_with_resources( $filters );
			$pages  = max( 1, (int) ceil( $total / self::PER_PAGE ) );
			$page   = max( 1, min( $page, $pages ) );
			$rows   = $this->repairs->list_with_resources( $filters, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
			$counts = $this->repairs->counts_by_status( $filters );
		} catch ( DatabaseException $exception ) {
			$this->logger->error( 'Repair history could not be read.' );

			return $empty;
		}

		return array(
			'rows'   => array_map( array( $this, 'row' ), $rows ),
			'total'  => $total,
			'page'   => $page,
			'pages'  => $pages,
			'counts' => $counts,
		);
	}

	/**
	 * The latest repairs, newest first, for the Dashboard.
	 *
	 * @param int $limit How many to list (1–10).
	 * @return array{total: int, rows: array<int, array<string, mixed>>}
	 */
	public function recent( int $limit = 4 ): array {
		try {
			$total = $this->repairs->count_with_resources( array() );
			$rows  = 0 === $total ? array() : $this->repairs->list_with_resources( array(), max( 1, min( 10, $limit ) ), 0 );
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Recent repairs unavailable for the admin screen.' );

			return array(
				'total' => 0,
				'rows'  => array(),
			);
		}

		return array(
			'total' => $total,
			'rows'  => array_map( array( $this, 'row' ), $rows ),
		);
	}

	/**
	 * Everything shown for one repair, or null when it does not exist.
	 *
	 * @param int $repair_id Repair ID.
	 * @return array<string, mixed>|null
	 */
	public function detail( int $repair_id ): ?array {
		try {
			$repair = $this->repairs->find( $repair_id );

			if ( null === $repair ) {
				return null;
			}

			$items = $this->repairs->items( $repair_id );
		} catch ( DatabaseException $exception ) {
			$this->logger->error( 'A repair could not be read.', array( 'repair_id' => $repair_id ) );

			return null;
		}

		$row  = RepairPresenter::history_row( $repair );
		$plan = null === $this->rollback ? null : $this->rollback->preview( $repair );

		return array_merge(
			$row,
			array(
				'file'        => $this->file_of( $repair ),
				'issue'       => $this->issue_of( $repair ),
				'changes'     => array_map( array( $this, 'change' ), $items ),
				'location'    => $this->location_of( $items ),
				'undo'        => array(
					'supported'  => null !== $this->rollback && $this->rollback->supports( $repair ),
					'possible'   => null !== $plan && $plan->possible,
					'reason'     => null === $plan ? '' : (string) $plan->reason,
					'steps'      => null === $plan ? array() : $plan->steps,
					'safeguards' => null === $plan ? array() : $plan->safeguards,
				),
				'error'       => (string) $repair->last_error,
				'started_at'  => (string) ( $repair->started_at ?? '' ),
				'finished_at' => (string) ( $repair->finished_at ?? '' ),
			)
		);
	}

	/**
	 * One list row.
	 *
	 * @param array<string, mixed> $raw Joined repair row.
	 * @return array<string, mixed>
	 */
	private function row( array $raw ): array {
		$repair = Repair::from_row( $raw );
		$items  = array();

		try {
			$items = $this->repairs->items( (int) $repair->id );
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Repair locations could not be read.', array( 'repair_id' => (int) $repair->id ) );
		}

		return array_merge(
			RepairPresenter::history_row( $repair ),
			array(
				'file'       => array(
					'name' => (string) ( $raw['resource_file_name'] ?? '' ),
					'url'  => (string) ( $raw['resource_url'] ?? '' ),
					'type' => (string) ( $raw['resource_media_type'] ?? '' ),
				),
				'location'   => $this->location_of( $items ),
				'detail_url' => Pages::repair_url( (int) $repair->id ),
			)
		);
	}

	/**
	 * The file a repair changed.
	 *
	 * @param Repair $repair Repair.
	 * @return array{name: string, url: string, type: string}
	 */
	private function file_of( Repair $repair ): array {
		try {
			$resource = null === $repair->resource_id ? null : $this->resources->find( (int) $repair->resource_id );
		} catch ( DatabaseException $exception ) {
			$resource = null;
		}

		return array(
			'name' => null === $resource ? '' : (string) $resource->file_name,
			'url'  => null === $resource ? '' : (string) $resource->url,
			'type' => null === $resource ? '' : (string) $resource->media_type,
		);
	}

	/**
	 * The issue a repair addressed.
	 *
	 * @param Repair $repair Repair.
	 * @return array{label: string, url: string, outcome: string, tone: string}
	 */
	private function issue_of( Repair $repair ): array {
		$empty = array(
			'label'   => '',
			'url'     => '',
			'outcome' => '',
			'tone'    => 'neutral',
		);

		if ( null === $repair->issue_id ) {
			return $empty;
		}

		try {
			$issue = $this->issues->find( (int) $repair->issue_id );
		} catch ( DatabaseException $exception ) {
			$issue = null;
		}

		if ( null === $issue ) {
			return $empty;
		}

		$definition = IssueTypes::get( (string) $issue->issue_type );
		$status     = IssuePresenter::status( (string) $issue->status );

		return array(
			'label'   => null === $definition ? (string) $issue->issue_type : (string) $definition['label'],
			'url'     => Pages::issue_url( (int) $issue->id ),
			// What became of the issue this repair was aimed at, read live rather than frozen at the
			// time of the repair: a later repair of the same file may be what finally resolved it.
			'outcome' => (string) $status['label'],
			'tone'    => (string) $status['tone'],
		);
	}

	/**
	 * One changed location, with the values before and after.
	 *
	 * @param RepairItem $item Item.
	 * @return array<string, string>
	 */
	private function change( RepairItem $item ): array {
		$statuses = array(
			'pending'     => __( 'Not changed', 'media-file-fixer' ),
			'applied'     => __( 'Changed', 'media-file-fixer' ),
			'failed'      => __( 'Failed', 'media-file-fixer' ),
			'skipped'     => __( 'Skipped', 'media-file-fixer' ),
			'rolled_back' => __( 'Undone', 'media-file-fixer' ),
		);

		return array(
			'location' => $this->describe_item( $item ),
			'before'   => (string) ( $item->old_value ?? '' ),
			'after'    => (string) ( $item->new_value ?? '' ),
			'status'   => (string) ( $statuses[ (string) $item->status ] ?? (string) $item->status ),
			'error'    => (string) ( $item->error_message ?? '' ),
		);
	}

	/**
	 * Short description of where a repair happened (the first location it touched).
	 *
	 * @param RepairItem[] $items Items.
	 * @return string
	 */
	private function location_of( array $items ): string {
		if ( empty( $items ) ) {
			return '';
		}

		$first = $this->describe_item( $items[0] );
		$more  = count( $items ) - 1;

		if ( $more < 1 ) {
			return $first;
		}

		/* translators: 1: First location, 2: Number of further locations. */
		return sprintf( _n( '%1$s and %2$s more', '%1$s and %2$s more', $more, 'media-file-fixer' ), $first, number_format_i18n( $more ) );
	}

	/**
	 * Where one item changed something, in the words the Used In list uses.
	 *
	 * @param RepairItem $item Item.
	 * @return string
	 */
	private function describe_item( RepairItem $item ): string {
		$post  = get_post( (int) $item->object_id );
		$title = $post instanceof \WP_Post ? trim( wp_strip_all_tags( $post->post_title ) ) : '';

		if ( '' === $title ) {
			/* translators: %d: Content ID. */
			$title = sprintf( __( 'Item #%d', 'media-file-fixer' ), (int) $item->object_id );
		}

		$size = (string) ( ( (array) $item->field_path )['size'] ?? '' );

		if ( '' !== $size ) {
			/* translators: 1: File name, 2: Image size name. */
			return sprintf( __( '%1$s · image size “%2$s”', 'media-file-fixer' ), $title, $size );
		}

		$source = UsageLabels::source_label( (string) $item->source, (string) $item->provider );
		$place  = UsageLabels::occurrence_label( (array) $item->field_path, (string) $item->source );

		return trim( $title . ' · ' . $source . ( '' === $place ? '' : ' · ' . $place ) );
	}

	/**
	 * Labels of the actions that appear in the history filter.
	 *
	 * @return array<string, string>
	 */
	public static function action_labels(): array {
		return array(
			RepairAction::REGENERATE_SIZES => RepairAction::label( RepairAction::REGENERATE_SIZES ),
			RepairAction::REPLACE_RESOURCE => RepairAction::label( RepairAction::REPLACE_RESOURCE ),
			RepairAction::FIX_URL          => RepairAction::label( RepairAction::FIX_URL ),
			RepairAction::ROLLBACK         => RepairAction::label( RepairAction::ROLLBACK ),
		);
	}
}
