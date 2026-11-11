<?php
/**
 * Issues screen (list + detail).
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin\Screens;

use MediaFileFixer\Admin\IssueOverview;
use MediaFileFixer\Admin\Pages;
use MediaFileFixer\Admin\UpgradePrompts;
use MediaFileFixer\Admin\ViewRenderer;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Diagnosis\IssuePresenter;
use MediaFileFixer\Diagnosis\IssueResolution;
use MediaFileFixer\Diagnosis\IssueStatus;
use MediaFileFixer\Diagnosis\IssueTypes;
use MediaFileFixer\Diagnosis\Severity;
use MediaFileFixer\Media\MediaTypes;
use MediaFileFixer\Media\ResourceHealth;
use MediaFileFixer\Media\ResourceLocation;

defined( 'ABSPATH' ) || exit;

/**
 * Lists detected issues and shows a single issue's details (`&issue=ID`).
 *
 * Real data since Phase 4: open issues with group/type filters, search and pagination, and issue details
 * with cause, guidance, evidence and usage locations. Repairs and ignore actions arrive later (Phases 6–7).
 */
final class IssuesScreen extends AbstractScreen {

	/**
	 * Upgrade prompts.
	 *
	 * @var UpgradePrompts
	 */
	private $upgrade_prompts;

	/**
	 * Returns the IssueOverview service (resolved lazily, only when the screen renders).
	 *
	 * @var callable|null
	 */
	private $overview;

	/**
	 * Constructor.
	 *
	 * @param ViewRenderer   $renderer        Template renderer.
	 * @param UpgradePrompts $upgrade_prompts Upgrade prompts.
	 * @param callable|null  $overview        Returns an IssueOverview.
	 */
	public function __construct( ViewRenderer $renderer, UpgradePrompts $upgrade_prompts, ?callable $overview = null ) {
		parent::__construct( $renderer );
		$this->upgrade_prompts = $upgrade_prompts;
		$this->overview        = $overview;
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'issues';
	}

	/**
	 * {@inheritDoc}
	 */
	public function slug(): string {
		return Pages::ISSUES;
	}

	/**
	 * {@inheritDoc}
	 */
	public function page_title(): string {
		return __( 'Issues — Media File Fixer', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function menu_title(): string {
		return __( 'Issues', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Screen state.
	 */
	protected function template( array $data ): string {
		return $data['issue_id'] > 0 ? 'screens/issue-detail' : 'screens/issues';
	}

	/**
	 * Sanitized list filters from the query string.
	 *
	 * Read-only navigation parameters; no state is changed, so no nonce is required.
	 *
	 * @return array{status: string, group: string, search: string, issue_type: string, severity: string, location: string, orderby: string}
	 */
	private function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view filters.
		$group      = isset( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : '';
		$search     = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$issue_type = isset( $_GET['issue_type'] ) ? sanitize_key( wp_unslash( $_GET['issue_type'] ) ) : '';
		$status     = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$severity   = isset( $_GET['severity'] ) ? sanitize_key( wp_unslash( $_GET['severity'] ) ) : '';
		$location   = isset( $_GET['location'] ) ? sanitize_key( wp_unslash( $_GET['location'] ) ) : '';
		$orderby    = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return array(
			'status'     => IssueStatus::is_valid( $status ) ? $status : IssueStatus::OPEN,
			'group'      => array_key_exists( $group, IssueTypes::groups() ) ? $group : '',
			'search'     => mb_substr( $search, 0, 100 ),
			'issue_type' => null !== IssueTypes::get( $issue_type ) ? $issue_type : '',
			'severity'   => null !== Severity::get( $severity ) ? $severity : '',
			'location'   => ResourceLocation::is_valid( $location ) ? $location : '',
			'orderby'    => array_key_exists( $orderby, self::order_options() ) ? $orderby : IssueRepository::ORDER_RECENT,
		);
	}

	/**
	 * Sort options for the list.
	 *
	 * @return array<string, string>
	 */
	private static function order_options(): array {
		return array(
			IssueRepository::ORDER_RECENT   => __( 'Most recently detected', 'media-file-fixer' ),
			IssueRepository::ORDER_OLDEST   => __( 'Oldest first', 'media-file-fixer' ),
			IssueRepository::ORDER_SEVERITY => __( 'Most severe first', 'media-file-fixer' ),
			IssueRepository::ORDER_FILENAME => __( 'File name (A–Z)', 'media-file-fixer' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function data(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing parameters.
		$issue_id   = isset( $_GET['issue'] ) ? absint( $_GET['issue'] ) : 0;
		$page       = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$usage_page = isset( $_GET['usage_page'] ) ? max( 1, absint( $_GET['usage_page'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$filters  = $this->filters();
		$overview = null === $this->overview ? null : ( $this->overview )();
		$data     = array(
			'issue_id'      => $issue_id,
			'filters'       => $filters,
			'counts'        => array(),
			'status_counts' => array(),
			'issues'        => array(),
			'issue'         => null,
			'page'          => 1,
			'pages'         => 1,
			'total'         => 0,
		);

		if ( ! $overview instanceof IssueOverview ) {
			return $data;
		}

		if ( $issue_id > 0 ) {
			$data['issue'] = $overview->detail( $issue_id, $usage_page );
			return $data;
		}

		$list = $overview->page( $filters, $page, $filters['orderby'] );

		return array_merge(
			$data,
			array(
				'counts'        => $overview->counts( $filters['status'] ),
				'status_counts' => $overview->status_counts( $filters ),
				'issues'        => $list['issues'],
				'page'          => $list['page'],
				'pages'         => $list['pages'],
				'total'         => $list['total'],
			)
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Screen state.
	 */
	protected function present( array $data ): array {
		if ( $data['issue_id'] > 0 ) {
			return $this->present_detail( is_array( $data['issue'] ) ? $data['issue'] : null );
		}

		return $this->present_list( $data );
	}

	/**
	 * Presentation for the list view.
	 *
	 * @param array<string, mixed> $data Screen state.
	 * @return array<string, mixed>
	 */
	private function present_list( array $data ): array {
		$counts  = (array) $data['counts'];
		$filters = (array) $data['filters'];
		$total   = (int) ( $counts['all'] ?? 0 );
		$keep    = array_filter(
			array(
				'status'   => IssueStatus::OPEN === $filters['status'] ? '' : $filters['status'],
				's'        => $filters['search'],
				'severity' => $filters['severity'],
				'location' => $filters['location'],
				'orderby'  => IssueRepository::ORDER_RECENT === $filters['orderby'] ? '' : $filters['orderby'],
			)
		);
		$pills   = array(
			array(
				'label'  => __( 'All', 'media-file-fixer' ),
				'count'  => $total,
				'url'    => Pages::url( Pages::ISSUES, $keep ),
				'active' => '' === $filters['group'],
			),
		);

		foreach ( IssueTypes::groups() as $group => $label ) {
			$pills[] = array(
				'label'  => $label,
				'count'  => (int) ( $counts[ $group ] ?? 0 ),
				'url'    => Pages::url( Pages::ISSUES, $keep + array( 'group' => $group ) ),
				'active' => $group === $filters['group'],
			);
		}

		$issue_type_options = array();

		foreach ( IssueTypes::all() as $key => $definition ) {
			$issue_type_options[ $key ] = $definition['label'];
		}

		$rows = array();

		foreach ( (array) $data['issues'] as $issue ) {
			if ( is_array( $issue ) ) {
				$rows[] = $this->present_row( $issue );
			}
		}

		$page          = max( 1, (int) ( $data['page'] ?? 1 ) );
		$pages         = max( 1, (int) ( $data['pages'] ?? 1 ) );
		$status_counts = (array) $data['status_counts'];
		$query_args    = $keep + array_filter(
			array(
				'group'      => $filters['group'],
				'issue_type' => $filters['issue_type'],
			)
		);
		$narrowed      = '' !== $filters['group'] || '' !== $filters['search'] || '' !== $filters['issue_type'] || '' !== $filters['severity'] || '' !== $filters['location'];
		$listed        = (int) ( $data['total'] ?? 0 );
		$statuses      = array();

		foreach ( IssuePresenter::statuses() as $key => $label ) {
			/* translators: 1: Name of a filter (a status, a result or a group of issues), 2: How many items match it. */
			$statuses[ $key ] = sprintf( __( '%1$s (%2$s)', 'media-file-fixer' ), $label, number_format_i18n( (int) ( $status_counts[ $key ] ?? 0 ) ) );
		}

		$severity_options = array();

		foreach ( Severity::all() as $key => $definition ) {
			$severity_options[ $key ] = (string) $definition['label'];
		}

		return array(
			'title'              => __( 'Media Issues', 'media-file-fixer' ),
			'subtitle'           => __( 'View and fix all detected media file issues.', 'media-file-fixer' ),
			'actions'            => array(
				array(
					'label'   => __( 'Scan Again', 'media-file-fixer' ),
					'url'     => Pages::url( Pages::SCAN ),
					'icon'    => 'refresh',
					'variant' => 'primary',
				),
			),
			'has_issues'         => $total > 0 || array_sum( array_map( 'intval', $status_counts ) ) > 0,
			'pills'              => $pills,
			'filters'            => $filters,
			'form_action'        => admin_url( 'admin.php' ),
			'page_slug'          => Pages::ISSUES,
			'issue_type_options' => $issue_type_options,
			'status_options'     => $statuses,
			'severity_options'   => $severity_options,
			'location_options'   => array(
				ResourceLocation::LOCAL    => __( 'This site', 'media-file-fixer' ),
				ResourceLocation::EXTERNAL => __( 'Another website', 'media-file-fixer' ),
			),
			'order_options'      => self::order_options(),
			'reset_url'          => Pages::url( Pages::ISSUES ),
			'rows'               => $rows,
			'listed'             => $listed,
			/* translators: %s: Number of issues matching the filters. */
			'result_summary'     => sprintf( _n( '%s issue matches these filters.', '%s issues match these filters.', $listed, 'media-file-fixer' ), number_format_i18n( $listed ) ),
			'filtered_empty'     => empty( $rows ) && ( $narrowed || 0 === $listed ),
			'narrowed'           => $narrowed,
			'empty_filtered'     => array(
				'icon'         => 'search',
				'title'        => __( 'No issues match these filters', 'media-file-fixer' ),
				'text'         => __( 'Try a different search, status or filter combination.', 'media-file-fixer' ),
				'action_label' => __( 'Clear filters', 'media-file-fixer' ),
				'action_url'   => Pages::url( Pages::ISSUES ),
			),
			'empty_status'       => array(
				IssueStatus::IGNORED  => __( 'No ignored issues. Ignoring an issue keeps it out of the open list while the problem is still there.', 'media-file-fixer' ),
				IssueStatus::RESOLVED => __( 'No resolved issues yet. Issues move here once a scan or a re-check no longer finds them.', 'media-file-fixer' ),
			),
			'pagination'         => array(
				'show'     => $pages > 1,
				/* translators: 1: Current page, 2: Total pages. */
				'label'    => sprintf( __( 'Page %1$s of %2$s', 'media-file-fixer' ), number_format_i18n( $page ), number_format_i18n( $pages ) ),
				'prev_url' => $page > 1 ? Pages::url( Pages::ISSUES, $query_args + array( 'paged' => $page - 1 ) ) : '',
				'next_url' => $page < $pages ? Pages::url( Pages::ISSUES, $query_args + array( 'paged' => $page + 1 ) ) : '',
			),
			'empty'              => array(
				'icon'         => 'check-circle',
				'title'        => __( 'No open issues', 'media-file-fixer' ),
				'text'         => __( 'Nothing missing, broken, at risk, or unverifiable was found in the media checked by your scans. Run a scan to check again.', 'media-file-fixer' ),
				'action_label' => __( 'Go to Scan', 'media-file-fixer' ),
				'action_url'   => Pages::url( Pages::SCAN ),
			),
		);
	}

	/**
	 * Presentation for one table row.
	 *
	 * @param array<string, mixed> $issue Raw issue.
	 * @return array<string, mixed>
	 */
	private function present_row( array $issue ): array {
		$type       = IssueTypes::get( (string) ( $issue['issue_type'] ?? '' ) );
		$severity   = Severity::get( (string) ( $issue['severity'] ?? ( $type['severity'] ?? '' ) ) );
		$media_type = MediaTypes::get( (string) ( $issue['media_type'] ?? '' ) );
		$external   = 'external' === ( $issue['location'] ?? '' );
		$usage      = (int) ( $issue['usage_count'] ?? 0 );
		$where      = array_filter( array_map( 'strval', (array) ( $issue['usage_where'] ?? array() ) ) );

		return array(
			'filename'    => (string) ( $issue['filename'] ?? '' ),
			'detail_url'  => Pages::issue_url( (int) ( $issue['id'] ?? 0 ) ),
			'issue_label' => $type['label'] ?? __( 'Unknown issue', 'media-file-fixer' ),
			'tone'        => $severity['tone'] ?? 'neutral',
			/* translators: %s: Number of places the file is used. */
			'usage'       => sprintf( _n( '%s location', '%s locations', $usage, 'media-file-fixer' ), number_format_i18n( $usage ) ),
			'usage_where' => 0 === $usage ? __( 'Not used in scanned content', 'media-file-fixer' ) : implode( ' · ', $where ),
			'type_label'  => $external ? __( 'External', 'media-file-fixer' ) : $media_type['label'],
			'icon'        => $external ? 'globe' : $media_type['icon'],
			'media_type'  => $external ? 'external' : (string) ( $issue['media_type'] ?? MediaTypes::OTHER ),
			'detected'    => $this->format_date( $issue['detected_at'] ?? 0 ),
			'id'          => (int) ( $issue['id'] ?? 0 ),
			'status'      => IssuePresenter::status( (string) ( $issue['status'] ?? IssueStatus::OPEN ) ),
			'severity'    => IssuePresenter::severity( (string) ( $issue['severity'] ?? '' ) ),
			'actions'     => (array) ( $issue['actions'] ?? IssuePresenter::actions( (string) ( $issue['status'] ?? IssueStatus::OPEN ) ) ),
		);
	}

	/**
	 * Presentation for the detail view.
	 *
	 * @param array<string, mixed>|null $issue Raw issue, or null when not found.
	 * @return array<string, mixed>
	 */
	private function present_detail( ?array $issue ): array {
		$view = array(
			'back_url'   => Pages::url( Pages::ISSUES ),
			'back_label' => __( 'Back to Issues', 'media-file-fixer' ),
			'found'      => null !== $issue,
			'not_found'  => array(
				'icon'         => 'search',
				'title'        => __( 'Issue not found', 'media-file-fixer' ),
				'text'         => __( 'This issue may have been resolved or removed. Return to the issues list to see current problems.', 'media-file-fixer' ),
				'action_label' => __( 'Back to Issues', 'media-file-fixer' ),
				'action_url'   => Pages::url( Pages::ISSUES ),
			),
		);

		if ( null === $issue ) {
			return $view;
		}

		$row       = $this->present_row( $issue );
		$type      = IssueTypes::get( (string) ( $issue['issue_type'] ?? '' ) );
		$locations = is_array( $issue['usage'] ?? null ) ? (array) $issue['usage'] : array();
		$usage     = (int) ( $locations['total'] ?? 0 );

		// The Media Library record is the file's own entry, not a place where it is used.
		$library_item = (string) ( $locations['record'] ?? '' );

		return array_merge(
			$view,
			$row,
			array(
				'url'             => (string) ( $issue['url'] ?? '' ),
				'preview_url'     => (string) ( $issue['preview_url'] ?? '' ),
				'root_cause'      => $type['root_cause'] ?? '',
				'cause_text'      => (string) ( $issue['cause_text'] ?? '' ),
				'guidance'        => (string) ( $issue['guidance'] ?? '' ),
				'status_badge'    => $this->status_badge( (string) ( $issue['status'] ?? IssueStatus::OPEN ) ),
				'issue_id'        => (int) ( $issue['id'] ?? 0 ),
				'severity_badge'  => IssuePresenter::severity( (string) ( $issue['severity'] ?? '' ) ),
				'issue_actions'   => (array) ( $issue['actions'] ?? array() ),
				'meta'            => $this->present_issue_meta( $issue ),
				'repair'          => $this->present_repair( $issue ),
				'repair_history'  => array_values( (array) ( $issue['repair_history'] ?? array() ) ),
				'usage_count'     => number_format_i18n( $usage ),
				/* translators: %s: Number of usage locations. */
				'usage_tab_label' => sprintf( __( 'Usage Locations (%s)', 'media-file-fixer' ), number_format_i18n( $usage ) ),
				'usage'           => $this->present_usage( $locations, (int) ( $issue['id'] ?? 0 ), '' !== $library_item ),
				'suggestion_text' => '' !== (string) ( $issue['guidance'] ?? '' ) ? (string) $issue['guidance'] : __( 'Check the file at its source and upload it again if it is gone.', 'media-file-fixer' ),
				'library_item'    => $library_item,
				'details'         => $this->present_file_details( $issue ),
			)
		);
	}

	/**
	 * Title of the Media Library item that owns the file, if recorded.
	 *
	 * @param array<string, mixed> $issue Raw issue.
	 * @return string
	 */
	private function library_item_label( array $issue ): string {
		return is_array( $issue['usage'] ?? null ) ? (string) ( $issue['usage']['record'] ?? '' ) : '';
	}

	/**
	 * Presentation of the Used In tab: one group per content item, with its occurrences.
	 *
	 * @param array<string, mixed> $locations  Usage payload from UsageLocations.
	 * @param int                  $issue_id   Issue ID (pagination links).
	 * @param bool                 $in_library Whether the file has a Media Library record.
	 * @return array<string, mixed>
	 */
	private function present_usage( array $locations, int $issue_id, bool $in_library ): array {
		$total   = (int) ( $locations['total'] ?? 0 );
		$objects = (int) ( $locations['objects'] ?? 0 );
		$stale   = (int) ( $locations['stale'] ?? 0 );
		$page    = max( 1, (int) ( $locations['page'] ?? 1 ) );
		$pages   = max( 1, (int) ( $locations['pages'] ?? 1 ) );
		$groups  = array();

		foreach ( (array) ( $locations['groups'] ?? array() ) as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}

			$occurrences = array();

			foreach ( (array) ( $group['occurrences'] ?? array() ) as $occurrence ) {
				$label = trim( (string) ( $occurrence['label'] ?? '' ) );

				$occurrences[] = array(
					'label'     => '' === $label ? (string) ( $occurrence['source'] ?? '' ) : $label,
					'reference' => (string) ( $occurrence['reference'] ?? '' ),
				);
			}

			$count    = count( $occurrences );
			$groups[] = array(
				'title'        => (string) ( $group['title'] ?? '' ),
				'type_label'   => (string) ( $group['type_label'] ?? '' ),
				'status_label' => (string) ( $group['status_label'] ?? '' ),
				'sources'      => implode( ' · ', array_map( 'strval', (array) ( $group['sources'] ?? array() ) ) ),
				'occurrences'  => $occurrences,
				/* translators: %s: Number of times the file is referenced in one content item. */
				'count_label'  => $count > 1 ? sprintf( _n( '%s occurrence', '%s occurrences', $count, 'media-file-fixer' ), number_format_i18n( $count ) ) : '',
				'edit_url'     => (string) ( $group['edit_url'] ?? '' ),
				'view_url'     => (string) ( $group['view_url'] ?? '' ),
			);
		}//end foreach

		return array(
			'total'      => $total,
			'groups'     => $groups,
			'summary'    => $objects > 0
				/* translators: 1: Number of usage locations, 2: Number of content items. */
				? sprintf( _n( 'Used in %1$s location across %2$s content item.', 'Used in %1$s locations across %2$s content items.', $total, 'media-file-fixer' ), number_format_i18n( $total ), number_format_i18n( $objects ) )
				: '',
			'stale_note' => $stale > 0
				/* translators: %s: Number of locations that no longer reference the file. */
				? sprintf( _n( '%s location stopped referencing this file. It is kept for history and is not counted above.', '%s locations stopped referencing this file. They are kept for history and are not counted above.', $stale, 'media-file-fixer' ), number_format_i18n( $stale ) )
				: '',
			'empty_text' => $in_library
				? __( 'This file is in your Media Library but is not used in any scanned content. That is information only, not a problem.', 'media-file-fixer' )
				: __( 'No usage locations have been recorded for this file.', 'media-file-fixer' ),
			'pagination' => array(
				'show'     => $pages > 1,
				/* translators: 1: Current page, 2: Total pages. */
				'label'    => sprintf( __( 'Page %1$s of %2$s', 'media-file-fixer' ), number_format_i18n( $page ), number_format_i18n( $pages ) ),
				'prev_url' => $page > 1 ? Pages::issue_url( $issue_id, array( 'usage_page' => $page - 1 ) ) . '#mff-panel-usage' : '',
				'next_url' => $page < $pages ? Pages::issue_url( $issue_id, array( 'usage_page' => $page + 1 ) ) . '#mff-panel-usage' : '',
			),
		);
	}

	/**
	 * Badge for the issue status (always shown on the detail view).
	 *
	 * @param string $status Issue status.
	 * @return array{key: string, label: string, tone: string}
	 */
	private function status_badge( string $status ): array {
		return IssuePresenter::status( $status );
	}

	/**
	 * The repair card: what a repair would do, or why there is none.
	 *
	 * @param array<string, mixed> $issue Raw issue.
	 * @return array<string, mixed>
	 */
	private function present_repair( array $issue ): array {
		$plan = (array) ( $issue['repair'] ?? array() );

		$actions   = array();
		$locations = array();

		foreach ( (array) ( $plan['actions'] ?? array() ) as $action ) {
			$actions[] = array(
				'action'      => (string) ( $action['action'] ?? '' ),
				'label'       => (string) ( $action['label'] ?? '' ),
				'needs'       => (string) ( $action['needs'] ?? 'none' ),
				'location'    => ! empty( $action['location'] ),
				'recommended' => ! empty( $action['recommended'] ),
				'title'       => (string) ( $action['title'] ?? '' ),
				'description' => (string) ( $action['description'] ?? '' ),
				'choose'      => (string) ( $action['choose'] ?? '' ),
			);
		}

		foreach ( (array) ( $plan['locations'] ?? array() ) as $location ) {
			$locations[] = array(
				'id'    => (int) ( $location['id'] ?? 0 ),
				'label' => (string) ( $location['label'] ?? '' ),
			);
		}

		$suggestions = array();

		foreach ( (array) ( $plan['suggestions'] ?? array() ) as $suggestion ) {
			$suggestions[] = $this->present_suggestion( (array) $suggestion );
		}

		// The first repair is the one to recommend; the rest are alternatives, so the choice reads as
		// "this one, unless you want something else" instead of a flat list.
		$recommended  = array_slice( $actions, 0, 1 );
		$alternatives = array_slice( $actions, 1 );

		return array(
			'show'               => ! empty( $actions ),
			'possible'           => ! empty( $plan['possible'] ),
			'action'             => (string) ( $plan['action'] ?? '' ),
			'title'              => __( 'Repair this issue', 'media-file-fixer' ),
			'label'              => (string) ( $plan['label'] ?? '' ),
			'reason'             => (string) ( $plan['reason'] ?? '' ),
			'steps'              => array_map( 'strval', (array) ( $plan['steps'] ?? array() ) ),
			'safeguards'         => array_map( 'strval', (array) ( $plan['safeguards'] ?? array() ) ),
			'intro'              => __( 'You always see exactly what a repair will do, and nothing runs until you confirm.', 'media-file-fixer' ),
			'confirm'            => __( 'Run this repair now?', 'media-file-fixer' ),
			'run_label'          => __( 'Yes, repair now', 'media-file-fixer' ),
			'cancel'             => __( 'Cancel', 'media-file-fixer' ),
			'preview_label'      => __( 'Preview Repair', 'media-file-fixer' ),
			'actions'            => $actions,
			'recommended'        => $recommended,
			'alternatives'       => $alternatives,
			'recommended_title'  => __( 'Recommended Repair', 'media-file-fixer' ),
			'alternatives_title' => __( 'Other Repair Options', 'media-file-fixer' ),
			'recommended_badge'  => __( 'Recommended', 'media-file-fixer' ),
			'locations'          => $locations,
			'location_label'     => __( 'Choose location', 'media-file-fixer' ),
			'location_single'    => __( 'This repair changes', 'media-file-fixer' ),
			'all'                => array(
				'available' => ! empty( $plan['all']['available'] ),
				'count'     => (int) ( $plan['all']['count'] ?? 0 ),
				'summary'   => (string) ( $plan['all']['summary'] ?? '' ),
				'label'     => (string) ( $plan['all']['label'] ?? '' ),
				'one'       => (string) ( $plan['all']['one'] ?? '' ),
				'title'     => __( 'Repair All Locations', 'media-file-fixer' ),
			),
			'media_title'        => __( 'Choose a replacement file', 'media-file-fixer' ),
			'media_button'       => __( 'Use this file', 'media-file-fixer' ),
			'media_label'        => empty( $suggestions )
				? __( 'Choose or upload a replacement', 'media-file-fixer' )
				: __( 'Or choose a file yourself', 'media-file-fixer' ),
			'picker_label'       => empty( $suggestions )
				? __( 'Choose or upload a file', 'media-file-fixer' )
				: __( 'Choose another file from Media Library', 'media-file-fixer' ),
			'suggestions'        => $suggestions,
			'suggestions_shown'  => ! empty( $plan['suggestions_checked'] ),
			'suggestions_title'  => __( 'Recommended replacements', 'media-file-fixer' ),
			'suggestions_intro'  => __( 'Files in your Media Library that look like the missing one. Choosing one shows you exactly what the repair would do; nothing changes until you confirm.', 'media-file-fixer' ),
			'suggestions_empty'  => __( 'No confident replacement suggestions found.', 'media-file-fixer' ),
			'suggestions_help'   => __( 'Nothing in your Media Library looks enough like the missing file to recommend. Choose or upload the right file yourself.', 'media-file-fixer' ),
			'use_label'          => __( 'Use this file', 'media-file-fixer' ),
			'url_label'          => __( 'Enter the correct URL', 'media-file-fixer' ),
			'loading'            => __( 'Checking what this repair would do…', 'media-file-fixer' ),
		);
	}

	/**
	 * One replacement suggestion, ready to print.
	 *
	 * @param array<string, mixed> $suggestion `Suggestion::to_array()`.
	 * @return array<string, mixed>
	 */
	private function present_suggestion( array $suggestion ): array {
		$facts  = array();
		$width  = (int) ( $suggestion['width'] ?? 0 );
		$height = (int) ( $suggestion['height'] ?? 0 );

		if ( $width > 0 && $height > 0 ) {
			/* translators: 1: Width in pixels. 2: Height in pixels. */
			$facts[] = sprintf( __( '%1$s × %2$s', 'media-file-fixer' ), number_format_i18n( $width ), number_format_i18n( $height ) );
		}

		$uploaded = strtotime( (string) ( $suggestion['uploaded'] ?? '' ) . ' UTC' );

		if ( false !== $uploaded && $uploaded > 0 ) {
			/* translators: %s: Upload date. */
			$facts[] = sprintf( __( 'Uploaded %s', 'media-file-fixer' ), (string) date_i18n( (string) get_option( 'date_format' ), $uploaded ) );
		}

		$name = (string) ( $suggestion['file_name'] ?? '' );

		return array(
			'attachment_id' => (int) ( $suggestion['attachment_id'] ?? 0 ),
			'file_name'     => $name,
			'label'         => (string) ( $suggestion['label'] ?? '' ),
			'tone'          => (string) ( $suggestion['tone'] ?? 'info' ),
			'thumbnail'     => (string) ( $suggestion['thumbnail'] ?? '' ),
			'icon'          => MediaTypes::get( (string) ( $suggestion['media_type'] ?? MediaTypes::OTHER ) )['icon'],
			'facts'         => implode( ' · ', $facts ),
			'reasons'       => implode( ' · ', array_map( 'strval', (array) ( $suggestion['reasons'] ?? array() ) ) ),
			/* translators: %s: File name. */
			'use_aria'      => sprintf( __( 'Use this file: %s', 'media-file-fixer' ), $name ),
		);
	}

	/**
	 * Status, severity and dates shown with the issue.
	 *
	 * @param array<string, mixed> $issue Raw issue.
	 * @return array<int, array{label: string, value: string}>
	 */
	private function present_issue_meta( array $issue ): array {
		$status     = (string) ( $issue['status'] ?? IssueStatus::OPEN );
		$resolution = (string) ( $issue['resolution'] ?? '' );
		$reopened   = (int) ( $issue['reopen_count'] ?? 0 );
		$reasons    = array(
			IssueResolution::REPAIRED             => __( 'Repaired', 'media-file-fixer' ),
			IssueResolution::NOT_DETECTED         => __( 'No longer detected', 'media-file-fixer' ),
			IssueResolution::NO_LONGER_REFERENCED => __( 'The file is no longer used', 'media-file-fixer' ),
			IssueResolution::MANUAL               => __( 'Marked resolved', 'media-file-fixer' ),
		);

		$meta = array(
			array( __( 'First detected', 'media-file-fixer' ), $this->format_date( $issue['detected_at'] ?? 0 ) ),
			array( __( 'Last detected', 'media-file-fixer' ), $this->format_date( $issue['last_detected'] ?? 0 ) ),
			array( __( 'Last checked', 'media-file-fixer' ), $this->format_date( $issue['last_checked_at'] ?? 0 ) ),
		);

		if ( IssueStatus::RESOLVED === $status ) {
			$meta[] = array( __( 'Resolved', 'media-file-fixer' ), $this->format_date( $issue['resolved_at'] ?? 0 ) );
			$meta[] = array( __( 'Reason', 'media-file-fixer' ), (string) ( $reasons[ $resolution ] ?? $resolution ) );
		}

		if ( $reopened > 0 ) {
			/* translators: %s: Number of times the issue came back after being resolved. */
			$meta[] = array( __( 'Came back', 'media-file-fixer' ), sprintf( _n( '%s time', '%s times', $reopened, 'media-file-fixer' ), number_format_i18n( $reopened ) ) );
		}

		return array_map(
			static function ( array $row ): array {
				return array(
					'label' => $row[0],
					'value' => '' === $row[1] ? '—' : $row[1],
				);
			},
			$meta
		);
	}

	/**
	 * Human label of a resource health status.
	 *
	 * @param string $health ResourceHealth value.
	 * @return string
	 */
	public static function health_label( string $health ): string {
		$labels = array(
			ResourceHealth::HEALTHY    => __( 'Healthy', 'media-file-fixer' ),
			ResourceHealth::BROKEN     => __( 'Broken', 'media-file-fixer' ),
			ResourceHealth::AT_RISK    => __( 'At risk', 'media-file-fixer' ),
			ResourceHealth::UNVERIFIED => __( 'Could not verify', 'media-file-fixer' ),
			ResourceHealth::UNCHECKED  => __( 'Not checked', 'media-file-fixer' ),
			ResourceHealth::UNKNOWN    => __( 'Not checked yet', 'media-file-fixer' ),
		);

		return $labels[ $health ] ?? '';
	}

	/**
	 * Key/value rows for the File Details tab.
	 *
	 * @param array<string, mixed> $issue Raw issue.
	 * @return array<int, array{label: string, value: string}>
	 */
	private function present_file_details( array $issue ): array {
		$rows = array(
			array( __( 'File name', 'media-file-fixer' ), (string) ( $issue['filename'] ?? '' ) ),
			array( __( 'URL', 'media-file-fixer' ), (string) ( $issue['url'] ?? '' ) ),
			array( __( 'Attachment ID', 'media-file-fixer' ), empty( $issue['attachment_id'] ) ? '' : '#' . (int) $issue['attachment_id'] ),
			array( __( 'Media Library item', 'media-file-fixer' ), $this->library_item_label( $issue ) ),
			array( __( 'MIME type', 'media-file-fixer' ), (string) ( $issue['mime_type'] ?? '' ) ),
			array( __( 'Path in uploads', 'media-file-fixer' ), (string) ( $issue['file_path'] ?? '' ) ),
			array( __( 'Health', 'media-file-fixer' ), self::health_label( (string) ( $issue['health_status'] ?? '' ) ) ),
			array( __( 'HTTP status', 'media-file-fixer' ), empty( $issue['http_status'] ) ? '' : (string) (int) $issue['http_status'] ),
			array( __( 'First detected', 'media-file-fixer' ), $this->format_date( $issue['detected_at'] ?? 0 ) ),
			array( __( 'Last checked', 'media-file-fixer' ), $this->format_date( $issue['last_checked_at'] ?? 0 ) ),
		);

		$details = array();

		foreach ( $rows as $row ) {
			$details[] = array(
				'label' => $row[0],
				'value' => '' === $row[1] ? '—' : $row[1],
			);
		}

		return $details;
	}
}
