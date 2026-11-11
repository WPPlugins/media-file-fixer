<?php
/**
 * Repair History screen (list + detail).
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin\Screens;

use MediaFileFixer\Admin\Pages;
use MediaFileFixer\Admin\RepairOverview;
use MediaFileFixer\Admin\ViewRenderer;
use MediaFileFixer\Repair\RepairStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Everything Media File Fixer has changed on this site, newest first, and the detail of one repair
 * (`&repair=ID`) with the values before and after, where it happened, the issue it addressed and —
 * when it can be done safely — the option to undo it.
 */
final class RepairHistoryScreen extends AbstractScreen {

	/**
	 * Returns the RepairOverview service (resolved lazily, only when the screen renders).
	 *
	 * @var callable|null
	 */
	private $overview;

	/**
	 * Constructor.
	 *
	 * @param ViewRenderer  $renderer Template renderer.
	 * @param callable|null $overview Returns a RepairOverview.
	 */
	public function __construct( ViewRenderer $renderer, ?callable $overview = null ) {
		parent::__construct( $renderer );
		$this->overview = $overview;
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'repairs';
	}

	/**
	 * {@inheritDoc}
	 */
	public function slug(): string {
		return Pages::REPAIRS;
	}

	/**
	 * {@inheritDoc}
	 */
	public function page_title(): string {
		return __( 'Repair History — Media File Fixer', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function menu_title(): string {
		return __( 'Repair History', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Screen state.
	 */
	protected function template( array $data ): string {
		return $data['repair_id'] > 0 ? 'screens/repair-detail' : 'screens/repairs';
	}

	/**
	 * Sanitized filters from the query string.
	 *
	 * Read-only navigation parameters; no state is changed, so no nonce is required.
	 *
	 * @return array{status: string, action: string, search: string}
	 */
	private function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view filters.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$action = isset( $_GET['repair_action'] ) ? sanitize_key( wp_unslash( $_GET['repair_action'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return array(
			'status' => RepairStatus::is_valid( $status ) ? $status : '',
			'action' => array_key_exists( $action, RepairOverview::action_labels() ) ? $action : '',
			'search' => mb_substr( $search, 0, 100 ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function data(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view parameters.
		$repair_id = isset( $_GET['repair'] ) ? absint( wp_unslash( $_GET['repair'] ) ) : 0;
		$paged     = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$overview = null === $this->overview ? null : ( $this->overview )();
		$filters  = $this->filters();

		if ( $repair_id > 0 ) {
			return array(
				'repair_id' => $repair_id,
				'repair'    => null === $overview ? null : $overview->detail( $repair_id ),
				'filters'   => $filters,
				'history'   => array(),
			);
		}

		return array(
			'repair_id' => 0,
			'repair'    => null,
			'filters'   => $filters,
			'history'   => null === $overview ? array(
				'rows'   => array(),
				'total'  => 0,
				'page'   => 1,
				'pages'  => 1,
				'counts' => array(),
			) : $overview->history( $filters, $paged ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Screen state.
	 */
	protected function present( array $data ): array {
		return $data['repair_id'] > 0 ? $this->present_detail( $data ) : $this->present_list( $data );
	}

	/**
	 * The history list.
	 *
	 * @param array<string, mixed> $data Screen state.
	 * @return array<string, mixed>
	 */
	private function present_list( array $data ): array {
		$history  = (array) $data['history'];
		$filters  = (array) $data['filters'];
		$rows     = (array) ( $history['rows'] ?? array() );
		$total    = (int) ( $history['total'] ?? 0 );
		$page     = (int) ( $history['page'] ?? 1 );
		$pages    = (int) ( $history['pages'] ?? 1 );
		$counts   = (array) ( $history['counts'] ?? array() );
		$filtered = '' !== (string) $filters['status'] || '' !== (string) $filters['action'] || '' !== (string) $filters['search'];

		return array(
			'title'          => __( 'Repair History', 'media-file-fixer' ),
			'subtitle'       => __( 'Everything Media File Fixer has changed on this site, newest first.', 'media-file-fixer' ),
			'page_slug'      => Pages::REPAIRS,
			'form_action'    => admin_url( 'admin.php' ),
			'filters'        => $filters,
			'has_repairs'    => ! empty( $rows ),
			'is_filtered'    => $filtered,
			'rows'           => $rows,
			'statuses'       => $this->status_options( $counts ),
			'repair_actions' => RepairOverview::action_labels(),
			'clear_url'      => Pages::url( Pages::REPAIRS ),
			'empty'          => $filtered
				? array(
					'icon'  => 'clock',
					'title' => __( 'No repairs match these filters', 'media-file-fixer' ),
					'text'  => __( 'Try a different result or search term.', 'media-file-fixer' ),
				)
				: array(
					'icon'  => 'clock',
					'title' => __( 'No repairs yet', 'media-file-fixer' ),
					'text'  => __( 'When you repair an issue, exactly what changed is recorded here — including how to undo it.', 'media-file-fixer' ),
				),
			/* translators: %s: Number of repairs. */
			'count_label'    => sprintf( _n( '%s repair', '%s repairs', $total, 'media-file-fixer' ), number_format_i18n( $total ) ),
			'pagination'     => array(
				'show'     => $pages > 1,
				/* translators: 1: Current page, 2: Total pages. */
				'label'    => sprintf( __( 'Page %1$s of %2$s', 'media-file-fixer' ), number_format_i18n( $page ), number_format_i18n( $pages ) ),
				'prev_url' => $page > 1 ? Pages::url( Pages::REPAIRS, $this->query_args( $filters, $page - 1 ) ) : '',
				'next_url' => $page < $pages ? Pages::url( Pages::REPAIRS, $this->query_args( $filters, $page + 1 ) ) : '',
			),
		);
	}

	/**
	 * One repair's detail.
	 *
	 * @param array<string, mixed> $data Screen state.
	 * @return array<string, mixed>
	 */
	private function present_detail( array $data ): array {
		$repair = is_array( $data['repair'] ) ? $data['repair'] : null;

		if ( null === $repair ) {
			return array(
				'title'      => __( 'Repair History', 'media-file-fixer' ),
				'subtitle'   => '',
				'found'      => false,
				'back_url'   => Pages::url( Pages::REPAIRS ),
				'back_label' => __( 'Back to Repair History', 'media-file-fixer' ),
				'not_found'  => array(
					'icon'         => 'clock',
					'title'        => __( 'Repair not found', 'media-file-fixer' ),
					'text'         => __( 'This repair is not in your history.', 'media-file-fixer' ),
					'action_label' => __( 'Back to Repair History', 'media-file-fixer' ),
					'action_url'   => Pages::url( Pages::REPAIRS ),
				),
			);
		}

		$undo = (array) $repair['undo'];

		return array(
			'title'         => (string) $repair['action'],
			'subtitle'      => (string) $repair['date'],
			'found'         => true,
			'back_url'      => Pages::url( Pages::REPAIRS ),
			'back_label'    => __( 'Back to Repair History', 'media-file-fixer' ),
			'repair_id'     => (int) $repair['id'],
			'repair'        => $repair,
			'meta'          => $this->detail_meta( $repair ),
			'changes'       => (array) $repair['changes'],
			'issue'         => (array) $repair['issue'],
			'undo'          => array(
				'show'          => (bool) $undo['supported'],
				'possible'      => (bool) $undo['possible'],
				'reason'        => (string) $undo['reason'],
				'steps'         => (array) $undo['steps'],
				'safeguards'    => (array) $undo['safeguards'],
				'title'         => __( 'Undo this repair', 'media-file-fixer' ),
				'intro'         => __( 'This puts back exactly what was there before. You see what will happen before anything changes.', 'media-file-fixer' ),
				'preview_label' => __( 'Preview Undo', 'media-file-fixer' ),
				'confirm'       => __( 'Undo this repair now?', 'media-file-fixer' ),
				'run_label'     => __( 'Yes, undo it', 'media-file-fixer' ),
				'cancel'        => __( 'Cancel', 'media-file-fixer' ),
				'loading'       => __( 'Checking what undoing this would do…', 'media-file-fixer' ),
				'unsupported'   => __( 'This repair cannot be undone. It did not replace anything, so there is no earlier version to put back.', 'media-file-fixer' ),
			),
			'changes_title' => __( 'What changed', 'media-file-fixer' ),
			'before_label'  => __( 'Before', 'media-file-fixer' ),
			'after_label'   => __( 'After', 'media-file-fixer' ),
			'empty_value'   => __( '(nothing)', 'media-file-fixer' ),
		);
	}

	/**
	 * The facts listed with a repair.
	 *
	 * @param array<string, mixed> $repair Repair detail.
	 * @return array<int, array{key: string, label: string, value: string}>
	 */
	private function detail_meta( array $repair ): array {
		$file = (array) $repair['file'];
		$meta = array(
			array( __( 'When', 'media-file-fixer' ), (string) $repair['date'], 'date' ),
			array( __( 'Repair', 'media-file-fixer' ), (string) $repair['action'], 'action' ),
			array( __( 'File', 'media-file-fixer' ), (string) ( $file['name'] ?? '' ), 'file' ),
			array( __( 'Where', 'media-file-fixer' ), (string) $repair['location'], 'location' ),
			array( __( 'Result', 'media-file-fixer' ), (string) $repair['status'], 'status' ),
			array( __( 'Check', 'media-file-fixer' ), (string) $repair['verification'], 'verification' ),
			array( __( 'By', 'media-file-fixer' ), (string) $repair['user'], 'user' ),
		);

		if ( '' !== (string) $repair['error'] ) {
			$meta[] = array( __( 'Problem', 'media-file-fixer' ), (string) $repair['error'], 'error' );
		}

		return array_values(
			array_map(
				static function ( array $row ): array {
					return array(
						'key'   => (string) ( $row[2] ?? '' ),
						'label' => $row[0],
						'value' => '' === $row[1] ? '—' : $row[1],
					);
				},
				array_filter(
					$meta,
					static function ( array $row ): bool {
						return '' !== $row[0];
					}
				)
			)
		);
	}

	/**
	 * Status filter options with their counts.
	 *
	 * @param array<string, int> $counts Counts per status.
	 * @return array<int, array{value: string, label: string}>
	 */
	private function status_options( array $counts ): array {
		$labels = array(
			RepairStatus::COMPLETED   => __( 'Completed', 'media-file-fixer' ),
			RepairStatus::PARTIAL     => __( 'Partly done', 'media-file-fixer' ),
			RepairStatus::FAILED      => __( 'Failed', 'media-file-fixer' ),
			RepairStatus::ROLLED_BACK => __( 'Undone', 'media-file-fixer' ),
			RepairStatus::CANCELLED   => __( 'Cancelled', 'media-file-fixer' ),
		);

		$options = array(
			array(
				'value' => '',
				'label' => __( 'All results', 'media-file-fixer' ),
			),
		);

		foreach ( $labels as $value => $label ) {
			$options[] = array(
				'value' => $value,
				/* translators: 1: Name of a filter (a status, a result or a group of issues), 2: How many items match it. */
				'label' => sprintf( __( '%1$s (%2$s)', 'media-file-fixer' ), $label, number_format_i18n( (int) ( $counts[ $value ] ?? 0 ) ) ),
			);
		}

		return $options;
	}

	/**
	 * Query arguments that keep the current filters.
	 *
	 * @param array<string, string> $filters Filters.
	 * @param int                   $page    Page.
	 * @return array<string, scalar>
	 */
	private function query_args( array $filters, int $page ): array {
		$args = array();

		if ( '' !== (string) $filters['status'] ) {
			$args['status'] = (string) $filters['status'];
		}

		if ( '' !== (string) $filters['action'] ) {
			$args['repair_action'] = (string) $filters['action'];
		}

		if ( '' !== (string) $filters['search'] ) {
			$args['s'] = (string) $filters['search'];
		}

		if ( $page > 1 ) {
			$args['paged'] = $page;
		}

		return $args;
	}
}
