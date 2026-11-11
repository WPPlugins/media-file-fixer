<?php
/**
 * Dashboard screen.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin\Screens;

use MediaFileFixer\Admin\IssueOverview;
use MediaFileFixer\Admin\Pages;
use MediaFileFixer\Admin\RepairOverview;
use MediaFileFixer\Admin\ScanOverview;
use MediaFileFixer\Admin\ViewRenderer;
use MediaFileFixer\Diagnosis\IssueStatus;
use MediaFileFixer\Diagnosis\IssueTypes;
use MediaFileFixer\Diagnosis\Severity;
use MediaFileFixer\Health\HealthRating;

defined( 'ABSPATH' ) || exit;

/**
 * Answers: how healthy is my media, what is broken, what needs attention, what next.
 *
 * Until a scan has completed the screen is the onboarding state: an explanation and one button.
 * Numbers are only shown once they are real — a count the plugin has not measured stays an em dash,
 * and the health score is absent until something has actually been checked (Phase 8).
 */
final class DashboardScreen extends AbstractScreen {

	/**
	 * How many critical issues and recent repairs the Dashboard lists.
	 */
	const LIST_LIMIT = 4;

	/**
	 * Returns the ScanOverview service (resolved lazily, only when the screen renders).
	 *
	 * @var callable
	 */
	private $overview;

	/**
	 * Returns the IssueOverview service, or null when issues are not available.
	 *
	 * @var callable|null
	 */
	private $issues;

	/**
	 * Returns the RepairOverview service, or null when repairs are not available.
	 *
	 * @var callable|null
	 */
	private $repairs;

	/**
	 * Constructor.
	 *
	 * @param ViewRenderer  $renderer Template renderer.
	 * @param callable      $overview Returns a ScanOverview.
	 * @param callable|null $issues   Returns an IssueOverview.
	 * @param callable|null $repairs  Returns a RepairOverview.
	 */
	public function __construct( ViewRenderer $renderer, callable $overview, ?callable $issues = null, ?callable $repairs = null ) {
		parent::__construct( $renderer );
		$this->overview = $overview;
		$this->issues   = $issues;
		$this->repairs  = $repairs;
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'dashboard';
	}

	/**
	 * {@inheritDoc}
	 */
	public function slug(): string {
		return Pages::DASHBOARD;
	}

	/**
	 * {@inheritDoc}
	 */
	public function page_title(): string {
		return __( 'Dashboard — Media File Fixer', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function menu_title(): string {
		return __( 'Dashboard', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Screen state.
	 */
	protected function template( array $data ): string {
		return 'screens/dashboard';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function data(): array {
		$overview = ( $this->overview )();
		$scan     = $overview instanceof ScanOverview ? $overview->current() : null;
		$health   = $overview instanceof ScanOverview ? $overview->health() : null;
		$counts   = null === $health ? null : (array) $health['counts'];
		$issues   = null === $this->issues ? null : ( $this->issues )();
		$repairs  = null === $this->repairs ? null : ( $this->repairs )();

		return array(
			'has_scan'     => null !== $scan,
			'onboarding'   => ! ( $overview instanceof ScanOverview && $overview->has_completed_scan() ),
			'scan'         => $scan,
			'broken'       => null === $counts ? null : $counts['broken'],
			'at_risk'      => null === $counts ? null : $counts['at_risk'],
			'healthy'      => null === $counts ? null : $counts['healthy'],
			'unverified'   => null === $counts ? null : $counts['unverified'],
			'unchecked'    => null === $counts ? null : $counts['unchecked'],
			'health_score' => null === $health ? null : $health['score'],
			'assessed'     => null === $health ? 0 : (int) $health['assessed'],
			'critical'     => $issues instanceof IssueOverview ? $issues->critical( self::LIST_LIMIT ) : null,
			'repairs'      => $repairs instanceof RepairOverview ? $repairs->recent( self::LIST_LIMIT ) : null,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Screen state.
	 */
	protected function present( array $data ): array {
		$onboarding = (bool) $data['onboarding'];
		$scan       = is_array( $data['scan'] ?? null ) ? $data['scan'] : null;
		$active     = null !== $scan && ! empty( $scan['is_active'] );

		return array(
			'title'         => __( 'Dashboard', 'media-file-fixer' ),
			'subtitle'      => __( 'Keep your media files healthy and your website running smoothly.', 'media-file-fixer' ),
			'actions'       => array(
				array(
					'label'   => $active ? __( 'View Scan Progress', 'media-file-fixer' ) : __( 'Scan Website', 'media-file-fixer' ),
					'url'     => Pages::url( Pages::SCAN ),
					'icon'    => 'scan',
					'variant' => 'primary',
				),
			),
			'onboarding'    => $onboarding ? $this->present_onboarding( $active, (bool) $data['has_scan'] ) : null,
			'show_data'     => ! $onboarding,
			'unverified'    => $this->present_unverified( $data['unverified'] ?? null ),
			'last_scan'     => $this->present_scan( $scan ),
			'scan_url'      => Pages::url( Pages::SCAN ),
			'logo_url'      => MEDIA_FILE_FIXER_URL . 'assets/images/logo-mark.png',
			'stats'         => array(
				array(
					'value'      => $this->format_count( $data['broken'] ),
					'label'      => __( 'Broken Files', 'media-file-fixer' ),
					'tone'       => 'danger',
					'icon'       => 'broken',
					'link_label' => __( 'View Issues', 'media-file-fixer' ),
					'link_url'   => Pages::url( Pages::ISSUES, array( 'severity' => Severity::CRITICAL ) ),
				),
				array(
					'value'      => $this->format_count( $data['at_risk'] ),
					'label'      => __( 'At Risk Files', 'media-file-fixer' ),
					'tone'       => 'warning',
					'icon'       => 'alert-triangle',
					'link_label' => __( 'View Details', 'media-file-fixer' ),
					'link_url'   => Pages::url( Pages::ISSUES, array( 'group' => IssueTypes::GROUP_AT_RISK ) ),
				),
				array(
					'value'      => $this->format_count( $data['unverified'] ),
					'label'      => __( 'Could Not Verify', 'media-file-fixer' ),
					'tone'       => 'info',
					'icon'       => 'help',
					'link_label' => __( 'View Details', 'media-file-fixer' ),
					'link_url'   => Pages::url( Pages::ISSUES, array( 'issue_type' => IssueTypes::UNVERIFIED_EXTERNAL_FILE ) ),
				),
				array(
					'value'      => $this->format_count( $data['healthy'] ),
					'label'      => __( 'Healthy Files', 'media-file-fixer' ),
					'tone'       => 'success',
					'icon'       => 'shield-check',
					'link_label' => __( 'View Media', 'media-file-fixer' ),
					'link_url'   => admin_url( 'upload.php' ),
				),
			),
			'health'        => $this->present_health( $data ),
			'critical'      => $this->present_critical( is_array( $data['critical'] ?? null ) ? $data['critical'] : null ),
			'repairs'       => $this->present_repairs( is_array( $data['repairs'] ?? null ) ? $data['repairs'] : null ),
			'quick_actions' => array(
				array(
					'title'       => __( 'Scan Website', 'media-file-fixer' ),
					'description' => __( 'Check for broken media files', 'media-file-fixer' ),
					'icon'        => 'scan',
					'tone'        => 'info',
					'url'         => Pages::url( Pages::SCAN ),
				),
				array(
					'title'       => __( 'View Issues', 'media-file-fixer' ),
					'description' => __( 'See and fix detected problems', 'media-file-fixer' ),
					'icon'        => 'alert-triangle',
					'tone'        => 'danger',
					'url'         => Pages::url( Pages::ISSUES ),
				),
				array(
					'title'       => __( 'Repair History', 'media-file-fixer' ),
					'description' => __( 'Review and undo past repairs', 'media-file-fixer' ),
					'icon'        => 'clock',
					'tone'        => 'info',
					'url'         => Pages::url( Pages::REPAIRS ),
				),
				array(
					'title'       => __( 'Media Library', 'media-file-fixer' ),
					'description' => __( 'Browse all media files', 'media-file-fixer' ),
					'icon'        => 'image',
					'tone'        => 'info',
					'url'         => admin_url( 'upload.php' ),
				),
				array(
					'title'       => __( 'Settings', 'media-file-fixer' ),
					'description' => __( 'Configure scan and repair options', 'media-file-fixer' ),
					'icon'        => 'settings',
					'tone'        => 'neutral',
					'url'         => Pages::url( Pages::SETTINGS ),
				),
			),
		);
	}

	/**
	 * First-run state: what the plugin does, what a scan touches, and one button.
	 *
	 * It stays until a scan has completed, because only a completed scan can tell the person anything
	 * about their media. While the very first scan is running, the button points at its progress
	 * instead of offering to start another one.
	 *
	 * @param bool $active   Whether a scan is running right now.
	 * @param bool $has_scan Whether any scan exists (a cancelled or failed one, for example).
	 * @return array<string, mixed>
	 */
	private function present_onboarding( bool $active, bool $has_scan ): array {
		$text = __( 'Media File Fixer looks through your posts, pages and Media Library for every image, document and file they use, then checks whether those files are really there. Nothing on your site is changed by a scan.', 'media-file-fixer' );

		if ( $active ) {
			$text = __( 'Your first scan is running. You can leave this page — when it finishes, this Dashboard shows the health of your media.', 'media-file-fixer' );
		} elseif ( $has_scan ) {
			$text = __( 'No scan has finished yet, so there is nothing to report. Start a scan to see which of your media files are missing, broken or at risk. Nothing on your site is changed by a scan.', 'media-file-fixer' );
		}

		return array(
			'title'  => __( 'Welcome to Media File Fixer', 'media-file-fixer' ),
			'text'   => $text,
			'label'  => $active ? __( 'View Scan Progress', 'media-file-fixer' ) : __( 'Start First Scan', 'media-file-fixer' ),
			'url'    => Pages::url( Pages::SCAN ),
			'steps'  => array(
				array(
					'icon'        => 'scan',
					'title'       => __( 'Scan', 'media-file-fixer' ),
					'description' => __( 'Find every media file your content uses.', 'media-file-fixer' ),
				),
				array(
					'icon'        => 'alert-triangle',
					'title'       => __( 'Diagnose', 'media-file-fixer' ),
					'description' => __( 'See what is broken, why, and where it is used.', 'media-file-fixer' ),
				),
				array(
					'icon'        => 'wrench',
					'title'       => __( 'Repair', 'media-file-fixer' ),
					'description' => __( 'Fix one location at a time, with an undo.', 'media-file-fixer' ),
				),
			),
			'active' => $active,
		);
	}

	/**
	 * The Media Health Score card: the number, the rating and what is behind it.
	 *
	 * @param array<string, mixed> $data Screen state.
	 * @return array<string, mixed>
	 */
	private function present_health( array $data ): array {
		$score    = null === $data['health_score'] ? null : (int) $data['health_score'];
		$rating   = null === $score ? null : HealthRating::for_score( $score );
		$assessed = (int) ( $data['assessed'] ?? 0 );

		return array(
			'has_score'  => null !== $rating,
			'score'      => null === $rating ? '—' : number_format_i18n( $rating['score'] ),
			'percent'    => null === $rating ? 0 : $rating['score'],
			'max'        => number_format_i18n( 100 ),
			'label'      => __( 'Media Health Score', 'media-file-fixer' ),
			'rating'     => null === $rating ? '' : $rating['label'],
			'tone'       => null === $rating ? 'neutral' : $rating['tone'],
			'empty_text' => (bool) $data['onboarding'] ? __( 'Calculated after your first scan', 'media-file-fixer' ) : __( 'No media file has been checked yet', 'media-file-fixer' ),
			'summary'    => null === $rating
				? ''
				/* translators: %s: Number of media files. */
				: sprintf( _n( 'Based on the %s media file that was checked. Each file counts once, however often it is used.', 'Based on the %s media files that were checked. Each file counts once, however often it is used.', $assessed, 'media-file-fixer' ), number_format_i18n( $assessed ) ),
			'factors'    => null === $rating ? array() : $this->present_factors( $data ),
		);
	}

	/**
	 * Plain sentences for what is holding the score down, and what was left out of it.
	 *
	 * @param array<string, mixed> $data Screen state.
	 * @return string[]
	 */
	private function present_factors( array $data ): array {
		$broken     = (int) ( $data['broken'] ?? 0 );
		$at_risk    = (int) ( $data['at_risk'] ?? 0 );
		$unverified = (int) ( $data['unverified'] ?? 0 );
		$unchecked  = (int) ( $data['unchecked'] ?? 0 );
		$factors    = array();

		if ( $broken > 0 ) {
			/* translators: %s: Number of broken files. */
			$factors[] = sprintf( _n( '%s broken file weighs heaviest on the score.', '%s broken files weigh heaviest on the score.', $broken, 'media-file-fixer' ), number_format_i18n( $broken ) );
		}

		if ( $at_risk > 0 ) {
			/* translators: %s: Number of at-risk files. */
			$factors[] = sprintf( _n( '%s file is at risk, which costs less than a broken one.', '%s files are at risk, which costs less than a broken one.', $at_risk, 'media-file-fixer' ), number_format_i18n( $at_risk ) );
		}

		if ( $unverified > 0 ) {
			/* translators: %s: Number of files that could not be verified. */
			$factors[] = sprintf( _n( '%s file could not be verified, so it is not counted as healthy.', '%s files could not be verified, so they are not counted as healthy.', $unverified, 'media-file-fixer' ), number_format_i18n( $unverified ) );
		}

		if ( $unchecked > 0 ) {
			/* translators: %s: Number of files that were not checked. */
			$factors[] = sprintf( _n( '%s file was not checked and is left out of the score entirely.', '%s files were not checked and are left out of the score entirely.', $unchecked, 'media-file-fixer' ), number_format_i18n( $unchecked ) );
		}

		if ( empty( $factors ) ) {
			$factors[] = __( 'Every media file that was checked is healthy.', 'media-file-fixer' );
		}

		return $factors;
	}

	/**
	 * The critical issues card: the few most recent, plus how many there are in total.
	 *
	 * @param array<string, mixed>|null $critical Raw critical issue data.
	 * @return array<string, mixed>
	 */
	private function present_critical( ?array $critical ): array {
		$issues = null === $critical ? array() : (array) $critical['issues'];
		$total  = null === $critical ? 0 : (int) $critical['total'];
		$rows   = array();

		foreach ( $issues as $issue ) {
			$definition = IssueTypes::get( (string) $issue['issue_type'] );

			$rows[] = array(
				'filename' => (string) $issue['filename'],
				'label'    => null === $definition ? (string) $issue['issue_type'] : (string) $definition['label'],
				'url'      => Pages::issue_url( (int) $issue['id'] ),
			);
		}

		return array(
			'title'      => __( 'Critical Issues', 'media-file-fixer' ),
			'total'      => $total,
			'count'      => number_format_i18n( $total ),
			'rows'       => $rows,
			'link_label' => __( 'View all critical issues', 'media-file-fixer' ),
			'link_url'   => Pages::url(
				Pages::ISSUES,
				array(
					'severity' => Severity::CRITICAL,
					'status'   => IssueStatus::OPEN,
				)
			),
			'empty'      => array(
				'icon'  => 'shield-check',
				'title' => __( 'No critical issues', 'media-file-fixer' ),
				'text'  => __( 'Nothing needs urgent attention in the media that was checked.', 'media-file-fixer' ),
			),
		);
	}

	/**
	 * The recent repairs card: what Media File Fixer last changed.
	 *
	 * @param array<string, mixed>|null $repairs Raw repair data.
	 * @return array<string, mixed>
	 */
	private function present_repairs( ?array $repairs ): array {
		$rows   = null === $repairs ? array() : (array) $repairs['rows'];
		$mapped = array();

		foreach ( $rows as $row ) {
			$mapped[] = array(
				'action'   => (string) $row['action'],
				'filename' => '' === (string) $row['file']['name'] ? __( '(file removed)', 'media-file-fixer' ) : (string) $row['file']['name'],
				'status'   => (string) $row['status'],
				'tone'     => (string) $row['tone'],
				'date'     => (string) $row['date'],
				'url'      => (string) $row['detail_url'],
			);
		}

		return array(
			'title'      => __( 'Recent Repairs', 'media-file-fixer' ),
			'rows'       => $mapped,
			'link_label' => __( 'View repair history', 'media-file-fixer' ),
			'link_url'   => Pages::url( Pages::REPAIRS ),
			'empty'      => array(
				'icon'  => 'wrench',
				'title' => __( 'No repairs yet', 'media-file-fixer' ),
				'text'  => __( 'Repairs you run from an issue appear here, with a way to undo them.', 'media-file-fixer' ),
			),
		);
	}

	/**
	 * Note about external files that could not be verified (never counted as healthy or broken).
	 *
	 * @param mixed $count Count or null.
	 * @return array{text: string, link_label: string, link_url: string}|null
	 */
	private function present_unverified( $count ): ?array {
		$count = (int) $count;

		if ( $count <= 0 ) {
			return null;
		}

		return array(
			/* translators: %s: Number of external files. */
			'text'       => sprintf( _n( '%s external file could not be verified. It is not counted as healthy or broken.', '%s external files could not be verified. They are not counted as healthy or broken.', $count, 'media-file-fixer' ), number_format_i18n( $count ) ),
			'link_label' => __( 'View details', 'media-file-fixer' ),
			'link_url'   => Pages::url( Pages::ISSUES, array( 'issue_type' => IssueTypes::UNVERIFIED_EXTERNAL_FILE ) ),
		);
	}

	/**
	 * Latest scan card values (status and discovery counts only).
	 *
	 * @param array<string, mixed>|null $scan Presenter payload.
	 * @return array<string, mixed>|null
	 */
	private function present_scan( ?array $scan ): ?array {
		if ( null === $scan ) {
			return null;
		}

		$tones    = array(
			'pending'    => 'info',
			'running'    => 'info',
			'paused'     => 'warning',
			'finalizing' => 'info',
			'completed'  => 'success',
			'cancelled'  => 'neutral',
			'failed'     => 'danger',
		);
		$started  = empty( $scan['started_at'] ) ? 0 : (int) strtotime( (string) $scan['started_at'] );
		$counters = (array) $scan['counters'];
		$active   = ! empty( $scan['is_active'] );

		return array(
			'status_label' => (string) $scan['status_label'],
			'tone'         => $tones[ $scan['status'] ] ?? 'neutral',
			'is_active'    => $active,
			'percent'      => null === $scan['percent'] ? null : number_format_i18n( (int) $scan['percent'] ) . '%',
			'stage_label'  => (string) $scan['stage_label'],
			'started'      => $started > 0
				/* translators: 1: Date, 2: Time. */
				? sprintf( __( 'Started %1$s at %2$s', 'media-file-fixer' ), wp_date( (string) get_option( 'date_format' ), $started ), wp_date( (string) get_option( 'time_format' ), $started ) )
				: '',
			'partial'      => in_array( $scan['status'], array( 'cancelled', 'failed' ), true ),
			'counts'       => array(
				array(
					'value' => number_format_i18n( (int) ( $counters['items_processed'] ?? 0 ) ),
					'label' => __( 'Items checked', 'media-file-fixer' ),
				),
				array(
					'value' => number_format_i18n( (int) ( $counters['references_found'] ?? 0 ) ),
					'label' => __( 'References found', 'media-file-fixer' ),
				),
				array(
					'value' => number_format_i18n( (int) ( $counters['resources_found'] ?? 0 ) ),
					'label' => __( 'Media files found', 'media-file-fixer' ),
				),
				array(
					'value' => number_format_i18n( (int) ( $counters['issues_found'] ?? 0 ) ),
					'label' => __( 'Issues found', 'media-file-fixer' ),
				),
			),
			'link_label'   => $active ? __( 'View Scan Progress', 'media-file-fixer' ) : __( 'View Scan', 'media-file-fixer' ),
			'link_url'     => Pages::url( Pages::SCAN ),
		);
	}

	/**
	 * Formats a count, or an em dash when there is no data yet.
	 *
	 * @param mixed $count Count or null.
	 * @return string
	 */
	private function format_count( $count ): string {
		return null === $count ? '—' : number_format_i18n( (int) $count );
	}
}
