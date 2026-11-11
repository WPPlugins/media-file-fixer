<?php
/**
 * Scan screen.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin\Screens;

use MediaFileFixer\Admin\Pages;
use MediaFileFixer\Admin\ScanOverview;
use MediaFileFixer\Admin\ViewRenderer;
use MediaFileFixer\Scanner\ScanScope;
use MediaFileFixer\Scanner\ScanStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Start a scan and follow its real, persisted progress.
 *
 * The server renders the current state (no scan, active scan, or last finished scan); the scan
 * script (`assets/js/scan.js`) then drives the scan through the REST API and updates the same
 * markup. Phases: `none` (never scanned), `active` (pending/running/paused), `finished`
 * (completed/cancelled/failed). Only discovery results are shown: no health verdicts before
 * validation exists (Phase 4).
 */
final class ScanScreen extends AbstractScreen {

	const PHASE_NONE     = 'none';
	const PHASE_ACTIVE   = 'active';
	const PHASE_FINISHED = 'finished';

	/**
	 * Returns the ScanOverview service (resolved lazily, only when the screen renders).
	 *
	 * @var callable
	 */
	private $overview;

	/**
	 * Constructor.
	 *
	 * @param ViewRenderer $renderer Template renderer.
	 * @param callable     $overview Returns a ScanOverview.
	 */
	public function __construct( ViewRenderer $renderer, callable $overview ) {
		parent::__construct( $renderer );
		$this->overview = $overview;
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'scan';
	}

	/**
	 * {@inheritDoc}
	 */
	public function slug(): string {
		return Pages::SCAN;
	}

	/**
	 * {@inheritDoc}
	 */
	public function page_title(): string {
		return __( 'Scan — Media File Fixer', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function menu_title(): string {
		return __( 'Scan', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Screen state.
	 */
	protected function template( array $data ): string {
		return 'screens/scan';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function data(): array {
		$overview = ( $this->overview )();

		return array(
			'scan' => $overview instanceof ScanOverview ? $overview->current() : null,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Screen state.
	 */
	protected function present( array $data ): array {
		$scan   = is_array( $data['scan'] ) ? $data['scan'] : null;
		$status = null === $scan ? 'none' : (string) $scan['status'];
		$phase  = self::phase( $scan );

		$titles = array(
			self::PHASE_NONE     => array( __( 'Scan Your Website', 'media-file-fixer' ), __( 'Find missing, broken, and at-risk media across your content and Media Library.', 'media-file-fixer' ) ),
			self::PHASE_ACTIVE   => array( __( 'Scanning Your Website', 'media-file-fixer' ), __( 'Media File Fixer is finding and checking the media used across your site.', 'media-file-fixer' ) ),
			self::PHASE_FINISHED => array( __( 'Scan Your Website', 'media-file-fixer' ), __( 'Find missing, broken, and at-risk media across your content and Media Library.', 'media-file-fixer' ) ),
		);

		$counters = null === $scan ? array() : (array) $scan['counters'];

		return array(
			'title'           => $titles[ $phase ][0],
			'subtitle'        => $titles[ $phase ][1],
			'titles'          => array(
				'idle'     => $titles[ self::PHASE_NONE ][0],
				'active'   => $titles[ self::PHASE_ACTIVE ][0],
				'idle_sub' => $titles[ self::PHASE_NONE ][1],
				'act_sub'  => $titles[ self::PHASE_ACTIVE ][1],
			),
			'phase'           => $phase,
			'status'          => $status,
			'scan_json'       => null === $scan ? '' : (string) wp_json_encode( $scan ),
			'percent'         => null === $scan || null === $scan['percent'] ? null : (int) $scan['percent'],
			'stage_label'     => null === $scan ? '' : (string) $scan['stage_label'],
			'status_label'    => null === $scan ? '' : (string) $scan['status_label'],
			'counters'        => array(
				'items_processed'  => number_format_i18n( (int) ( $counters['items_processed'] ?? 0 ) ),
				'items_total'      => number_format_i18n( (int) ( $counters['items_total'] ?? 0 ) ),
				'references_found' => number_format_i18n( (int) ( $counters['references_found'] ?? 0 ) ),
				'resources_found'  => number_format_i18n( (int) ( $counters['resources_found'] ?? 0 ) ),
				'issues_found'     => number_format_i18n( (int) ( $counters['issues_found'] ?? 0 ) ),
				'errors'           => number_format_i18n( (int) ( $counters['errors'] ?? 0 ) ),
			),
			'issues_found'    => (int) ( $counters['issues_found'] ?? 0 ),
			'health'          => $this->present_health( null === $scan ? array() : (array) ( $scan['health'] ?? array() ) ),
			'external_off'    => null !== $scan && empty( $scan['validation']['external'] ),
			'issues_url'      => Pages::url( Pages::ISSUES ),
			'dashboard_url'   => Pages::url( Pages::DASHBOARD ),
			'settings_url'    => Pages::url( Pages::SETTINGS ),
			// After a finished scan, reading the results matters more than starting another one; a scan
			// that did not finish keeps "Scan Again" as the prominent way forward.
			'restart_variant' => ScanStatus::COMPLETED === $status ? 'secondary' : 'primary',
			'has_errors'      => (int) ( $counters['errors'] ?? 0 ) > 0,
			'duration'        => null === $scan ? '' : self::duration( $scan['duration'] ),
			'last_error'      => null === $scan ? '' : (string) $scan['last_error'],
			'error_samples'   => null === $scan ? array() : (array) $scan['error_samples'],
			'stages'          => null === $scan ? array() : $this->present_stages( (array) $scan['stages'] ),
			'scan_actions'    => null === $scan ? array() : (array) $scan['actions'],
			'stage_states'    => self::stage_state_icons(),
			'sources'         => $this->present_sources( $scan ),
			'progress_note'   => array(
				__( 'You can leave this page while the scan runs. Background progress may depend on your WordPress site’s scheduled task activity.', 'media-file-fixer' ),
				__( 'Scanning is fastest while this page stays open. A scan never changes your content or files.', 'media-file-fixer' ),
			),
			'confirm_cancel'  => __( 'Cancel this scan? Media found so far is kept, but the results will be incomplete.', 'media-file-fixer' ),
			'select_a_source' => __( 'Select at least one thing to scan.', 'media-file-fixer' ),
		);
	}

	/**
	 * Health breakdown rows.
	 *
	 * @param array<string, mixed> $health Counts by status.
	 * @return array<int, array{key: string, label: string, value: string, tone: string}>
	 */
	private function present_health( array $health ): array {
		$rows = array(
			array( 'broken', __( 'Broken', 'media-file-fixer' ), 'danger' ),
			array( 'at_risk', __( 'At risk', 'media-file-fixer' ), 'warning' ),
			array( 'unverified', __( 'Could not verify', 'media-file-fixer' ), 'info' ),
			array( 'healthy', __( 'Healthy', 'media-file-fixer' ), 'success' ),
			array( 'unchecked', __( 'Not checked', 'media-file-fixer' ), 'neutral' ),
		);

		return array_map(
			static function ( array $row ) use ( $health ): array {
				return array(
					'key'   => $row[0],
					'label' => $row[1],
					'value' => number_format_i18n( (int) ( $health[ $row[0] ] ?? 0 ) ),
					'tone'  => $row[2],
				);
			},
			$rows
		);
	}

	/**
	 * UI phase for a scan payload.
	 *
	 * @param array<string, mixed>|null $scan Presenter payload.
	 * @return string
	 */
	public static function phase( ?array $scan ): string {
		if ( null === $scan ) {
			return self::PHASE_NONE;
		}

		return empty( $scan['is_active'] ) ? self::PHASE_FINISHED : self::PHASE_ACTIVE;
	}

	/**
	 * Human duration ("< 1 s", "45 s", "3 min 20 s", "1 h 5 min").
	 *
	 * @param mixed $seconds Seconds or null.
	 * @return string
	 */
	public static function duration( $seconds ): string {
		if ( null === $seconds ) {
			return '—';
		}

		$seconds = max( 0, (int) $seconds );

		if ( $seconds < 1 ) {
			return __( '< 1 s', 'media-file-fixer' );
		}

		if ( $seconds < 60 ) {
			/* translators: %s: Number of seconds. */
			return sprintf( __( '%s s', 'media-file-fixer' ), number_format_i18n( $seconds ) );
		}

		if ( $seconds < HOUR_IN_SECONDS ) {
			/* translators: 1: Minutes, 2: Seconds. */
			return sprintf( __( '%1$s min %2$s s', 'media-file-fixer' ), number_format_i18n( (int) floor( $seconds / 60 ) ), number_format_i18n( $seconds % 60 ) );
		}

		/* translators: 1: Hours, 2: Minutes. */
		return sprintf( __( '%1$s h %2$s min', 'media-file-fixer' ), number_format_i18n( (int) floor( $seconds / HOUR_IN_SECONDS ) ), number_format_i18n( (int) floor( ( $seconds % HOUR_IN_SECONDS ) / 60 ) ) );
	}

	/**
	 * Icon per stage state (shared with the scan script through the stage row template).
	 *
	 * @return array<string, string>
	 */
	public static function stage_state_icons(): array {
		return array(
			'done'    => 'check-circle',
			'active'  => 'loader',
			'pending' => 'clock',
			'stopped' => 'broken',
		);
	}

	/**
	 * Stage rows for the initial render.
	 *
	 * @param array<int, mixed> $stages Presenter stages.
	 * @return array<int, array{key: string, label: string, state: string, progress: string}>
	 */
	private function present_stages( array $stages ): array {
		$rows = array();

		foreach ( $stages as $stage ) {
			if ( ! is_array( $stage ) || ! isset( $stage['key'], $stage['label'], $stage['state'] ) ) {
				continue;
			}

			$rows[] = array(
				'key'      => (string) $stage['key'],
				'label'    => (string) $stage['label'],
				'state'    => (string) $stage['state'],
				'progress' => self::stage_progress( $stage ),
			);
		}

		return $rows;
	}

	/**
	 * Progress text of a stage.
	 *
	 * @param array<string, mixed> $stage Presenter stage.
	 * @return string
	 */
	public static function stage_progress( array $stage ): string {
		if ( null === ( $stage['total'] ?? null ) ) {
			$labels = array(
				'done'    => __( 'Done', 'media-file-fixer' ),
				'active'  => __( 'In progress', 'media-file-fixer' ),
				'pending' => __( 'Pending', 'media-file-fixer' ),
				'stopped' => __( 'Stopped', 'media-file-fixer' ),
			);

			return $labels[ $stage['state'] ] ?? '';
		}

		if ( 'pending' === $stage['state'] && 0 === (int) ( $stage['processed'] ?? 0 ) ) {
			return __( 'Pending', 'media-file-fixer' );
		}

		return sprintf(
			/* translators: 1: Items processed, 2: Total items. */
			__( '%1$s / %2$s', 'media-file-fixer' ),
			number_format_i18n( (int) $stage['processed'] ),
			number_format_i18n( (int) $stage['total'] )
		);
	}

	/**
	 * Source checkboxes, pre-selected from the last scan when there is one.
	 *
	 * @param array<string, mixed>|null $scan Presenter payload.
	 * @return array<int, array{id: string, label: string, description: string, icon: string, checked: bool}>
	 */
	private function present_sources( ?array $scan ): array {
		$types   = null === $scan ? array( 'post', 'page' ) : (array) ( $scan['sources']['post_types'] ?? array() );
		$library = null === $scan ? true : ! empty( $scan['sources']['media_library'] );

		return array(
			array(
				'id'          => ScanScope::SOURCE_POSTS,
				'label'       => __( 'Posts', 'media-file-fixer' ),
				'description' => __( 'Images and files used in posts, including drafts and scheduled posts.', 'media-file-fixer' ),
				'icon'        => 'file-text',
				'checked'     => in_array( 'post', $types, true ),
			),
			array(
				'id'          => ScanScope::SOURCE_PAGES,
				'label'       => __( 'Pages', 'media-file-fixer' ),
				'description' => __( 'Images and files used on your pages.', 'media-file-fixer' ),
				'icon'        => 'file',
				'checked'     => in_array( 'page', $types, true ),
			),
			array(
				'id'          => ScanScope::SOURCE_MEDIA_LIBRARY,
				'label'       => __( 'Media Library', 'media-file-fixer' ),
				'description' => __( 'Every attachment, including files not used anywhere yet.', 'media-file-fixer' ),
				'icon'        => 'image',
				'checked'     => $library,
			),
		);
	}
}
