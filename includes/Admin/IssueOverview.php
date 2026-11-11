<?php
/**
 * Issue data for admin screens.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Repositories\IssueRepository;
use MediaFileFixer\Diagnosis\IssuePresenter;
use MediaFileFixer\Database\Repositories\ReferenceRepository;
use MediaFileFixer\Database\Repositories\RepairRepository;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Database\Entities\Issue;
use MediaFileFixer\Diagnosis\CauseLabels;
use MediaFileFixer\Diagnosis\IssueStatus;
use MediaFileFixer\Diagnosis\IssueTypes;
use MediaFileFixer\Diagnosis\Severity;
use MediaFileFixer\Media\ResourceHealth;
use MediaFileFixer\Repair\Candidates\CandidateMatcher;
use MediaFileFixer\Repair\RepairAction;
use MediaFileFixer\Repair\RepairPresenter;
use MediaFileFixer\Repair\RepairService;
use MediaFileFixer\Database\Entities\MediaResource;
use MediaFileFixer\Media\MediaTypes;
use MediaFileFixer\Media\ResourceIdentity;
use MediaFileFixer\Media\ResourceLocation;
use MediaFileFixer\Usage\ReferenceType;
use MediaFileFixer\Usage\UsageLabels;
use MediaFileFixer\Usage\UsageLocations;
use MediaFileFixer\Validation\LocalPaths;

defined( 'ABSPATH' ) || exit;

/**
 * Reads open issues with their resources and usage locations in the raw shape the Issues screen presents.
 * Database problems degrade to empty data (the layout shows the database notice).
 */
class IssueOverview {

	const PER_PAGE = 20;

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
	 * References.
	 *
	 * @var ReferenceRepository
	 */
	private $references;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Usage locations.
	 *
	 * @var UsageLocations
	 */
	private $usage;

	/**
	 * Repair pipeline (Analyze + Preview only on this screen).
	 *
	 * @var RepairService|null
	 */
	private $repair;

	/**
	 * Repair history.
	 *
	 * @var RepairRepository|null
	 */
	private $history;

	/**
	 * Replacement suggestions (Phase 7.8).
	 *
	 * @var CandidateMatcher|null
	 */
	private $matcher;

	/**
	 * Constructor.
	 *
	 * @param IssueRepository       $issues     Issues.
	 * @param ResourceRepository    $resources  Resources.
	 * @param ReferenceRepository   $references References.
	 * @param LoggerInterface       $logger     Logger.
	 * @param UsageLocations|null   $usage      Usage locations (built from the references when omitted).
	 * @param RepairService|null    $repair     Repair pipeline; without it the screen offers no repairs.
	 * @param RepairRepository|null $history    Repair history.
	 * @param CandidateMatcher|null $matcher    Replacement suggestions; without it none are offered.
	 */
	public function __construct(
		IssueRepository $issues,
		ResourceRepository $resources,
		ReferenceRepository $references,
		LoggerInterface $logger,
		?UsageLocations $usage = null,
		?RepairService $repair = null,
		?RepairRepository $history = null,
		?CandidateMatcher $matcher = null
	) {
		$this->issues     = $issues;
		$this->resources  = $resources;
		$this->references = $references;
		$this->logger     = $logger;
		$this->usage      = $usage instanceof UsageLocations ? $usage : new UsageLocations( $references, $logger );
		$this->repair     = $repair;
		$this->history    = $history;
		$this->matcher    = $matcher;
	}

	/**
	 * Issue counts for the group pills: `all` plus one entry per filter group.
	 *
	 * @param string $status Issue status the list is showing.
	 * @return array<string, int>
	 */
	public function counts( string $status = IssueStatus::OPEN ): array {
		$counts = array_fill_keys( array_keys( IssueTypes::groups() ), 0 );
		$all    = 0;

		try {
			foreach ( $this->issues->counts_by_type( $status ) as $type => $count ) {
				$definition = IssueTypes::get( $type );
				$all       += $count;

				if ( null !== $definition ) {
					$counts[ $definition['group'] ] += $count;
				}
			}
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Issue counts unavailable for the admin screen.' );
		}

		return array( 'all' => $all ) + $counts;
	}

	/**
	 * Issue counts per status for the filters in force (so "Ignored (3)" is honest).
	 *
	 * @param array<string, mixed> $filters Sanitized filters.
	 * @return array<string, int>
	 */
	public function status_counts( array $filters ): array {
		try {
			return $this->issues->counts_by_status( $this->query_filters( $filters ) );
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Issue status counts unavailable for the admin screen.' );

			return array_fill_keys( IssueStatus::all(), 0 );
		}
	}

	/**
	 * The most recently detected open critical issues, for the Dashboard.
	 *
	 * @param int $limit How many to list (1–10).
	 * @return array{total: int, issues: array<int, array<string, mixed>>}
	 */
	public function critical( int $limit = 4 ): array {
		$query = array(
			'status'   => IssueStatus::OPEN,
			'severity' => Severity::CRITICAL,
		);

		try {
			$total = $this->issues->count_with_resources( $query );
			$rows  = 0 === $total ? array() : $this->issues->list_with_resources( $query, max( 1, min( 10, $limit ) ), 0 );
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Critical issues unavailable for the admin screen.' );

			return array(
				'total'  => 0,
				'issues' => array(),
			);
		}

		return array(
			'total'  => $total,
			'issues' => array_map( fn( array $row ): array => $this->list_row( $row ), $rows ),
		);
	}

	/**
	 * A page of issues matching the filters.
	 *
	 * @param array<string, mixed> $filters Sanitized filters (status, group, issue_type, severity, location, search).
	 * @param int                  $page    1-based page.
	 * @param string               $order   Sort key.
	 * @return array{issues: array<int, array<string, mixed>>, total: int, page: int, pages: int}
	 */
	public function page( array $filters, int $page, string $order = IssueRepository::ORDER_RECENT ): array {
		$query = $this->query_filters( $filters );

		try {
			$total = $this->issues->count_with_resources( $query );
			$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
			$page  = max( 1, min( $page, $pages ) );
			$rows  = in_array( '__none__', (array) $query['types'], true ) ? array() : $this->issues->list_with_resources( $query, self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE, $order );
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Issue list unavailable for the admin screen.' );

			return array(
				'issues' => array(),
				'total'  => 0,
				'page'   => 1,
				'pages'  => 1,
			);
		}

		$sources = array();

		try {
			$sources = $this->references->usage_sources( array_map( 'intval', array_column( $rows, 'resource_id' ) ) );
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Usage sources unavailable for the issues list.' );
		}

		return array(
			'total'  => in_array( '__none__', (array) $query['types'], true ) ? 0 : $total,
			'issues' => array_map(
				function ( array $row ) use ( $sources ): array {
					return $this->list_row( $row, $sources[ (int) $row['resource_id'] ] ?? array() );
				},
				$rows
			),
			'page'   => $page,
			'pages'  => $pages,
		);
	}

	/**
	 * Repository filters from the screen's sanitized filters (group and type collapse into types).
	 *
	 * @param array<string, mixed> $filters Sanitized filters.
	 * @return array<string, mixed>
	 */
	private function query_filters( array $filters ): array {
		$types = array();
		$group = (string) ( $filters['group'] ?? '' );
		$type  = (string) ( $filters['issue_type'] ?? '' );

		if ( '' !== $group ) {
			foreach ( IssueTypes::all() as $key => $definition ) {
				if ( $definition['group'] === $group ) {
					$types[] = $key;
				}
			}
		}

		if ( '' !== $type ) {
			// A type outside the chosen group can never match, so the query is short-circuited.
			$types = empty( $types ) || in_array( $type, $types, true ) ? array( $type ) : array( '__none__' );
		}

		return array(
			'status'   => (string) ( $filters['status'] ?? IssueStatus::OPEN ),
			'types'    => $types,
			'search'   => (string) ( $filters['search'] ?? '' ),
			'severity' => (string) ( $filters['severity'] ?? '' ),
			'location' => (string) ( $filters['location'] ?? '' ),
		);
	}

	/**
	 * One issue with resource, evidence and usage locations, or null.
	 *
	 * @param int $id         Issue ID.
	 * @param int $usage_page  1-based page of usage locations.
	 * @return array<string, mixed>|null
	 */
	public function detail( int $id, int $usage_page = 1 ): ?array {
		try {
			$issue = $this->issues->find( $id );
			$media = null === $issue ? null : $this->resources->find( $issue->resource_id );

			if ( null === $issue || null === $media ) {
				return null;
			}
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Issue details unavailable for the admin screen.' );
			return null;
		}

		$usage = $this->usage->for_resource( (int) $media->id, $usage_page );

		return array(
			'id'              => $issue->id,
			'issue_type'      => $issue->issue_type,
			'severity'        => $issue->severity,
			'status'          => $issue->status,
			'cause_code'      => $issue->cause_code,
			'cause_text'      => CauseLabels::describe( $issue->cause_code, (array) $issue->details ),
			'guidance'        => CauseLabels::guidance( $issue->issue_type ),
			'filename'        => self::file_name( (string) $media->file_name, $media->url, $media->attachment_id, $media->identity_type ),
			'url'             => (string) $media->url,
			'media_type'      => $media->media_type,
			'location'        => $media->location,
			'attachment_id'   => $media->attachment_id,
			'mime_type'       => (string) $media->mime_type,
			'file_path'       => (string) $media->file_path,
			'health_status'   => self::effective_health( $media->health_status, $issue ),
			'http_status'     => $media->http_status,
			'usage_count'     => $usage['total'],
			'detected_at'     => self::timestamp( $issue->first_detected_at ),
			'last_detected'   => self::timestamp( $issue->last_detected_at ),
			'last_checked_at' => self::timestamp( (string) $media->last_checked_at ),
			'resolution'      => (string) $issue->resolution,
			'resolved_at'     => self::timestamp( (string) $issue->resolved_at ),
			'reopen_count'    => (int) $issue->reopen_count,
			'actions'         => IssuePresenter::actions( $issue->status ),
			'preview_url'     => $this->preview_url( $media ),
			'usage'           => $usage,
			'repair'          => $this->repair_plan( $issue, $media ),
			'repair_history'  => $this->repair_history( (int) $media->id ),
		);
	}

	/**
	 * URL of a real preview image for a local image file, or '' when only a placeholder can be shown.
	 *
	 * The referenced file itself is preferred; when it is a generated size that no longer exists, the
	 * attachment's own image is used instead, so a missing thumbnail never hides a working original.
	 * External files are never loaded into the admin, and SVG files are never rendered (they are only
	 * ever treated as an image by extension).
	 *
	 * @param MediaResource $media Resource.
	 * @return string
	 */
	private function preview_url( MediaResource $media ): string {
		if ( MediaTypes::IMAGE !== $media->media_type || ResourceLocation::LOCAL !== $media->location ) {
			return '';
		}

		$paths = LocalPaths::from_wordpress();
		$url   = (string) $media->url;

		if ( '' !== $url && 'svg' !== strtolower( (string) pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) ) ) {
			$file = $paths->map_url( $url );

			if ( null !== $file && $paths->is_safe_file( $file['path'] ) ) {
				return $url;
			}
		}

		$attachment_id = (int) $media->attachment_id;

		if ( $attachment_id <= 0 || ! wp_attachment_is_image( $attachment_id ) ) {
			return '';
		}

		$original = get_attached_file( $attachment_id );

		if ( ! is_string( $original ) || '' === $original || ! $paths->is_safe_file( $original ) ) {
			return '';
		}

		foreach ( array( 'medium', 'thumbnail' ) as $size ) {
			$intermediate = image_get_intermediate_size( $attachment_id, $size );

			if ( ! is_array( $intermediate ) || empty( $intermediate['url'] ) ) {
				continue;
			}

			$file = $paths->map_url( (string) $intermediate['url'] );

			if ( null !== $file && $paths->is_safe_file( $file['path'] ) ) {
				return (string) $intermediate['url'];
			}
		}

		return (string) wp_get_attachment_url( $attachment_id );
	}

	/**
	 * List row shape.
	 *
	 * @param array<string, mixed> $row     Joined row.
	 * @param string[]             $sources Distinct usage sources of the row's resource.
	 * @return array<string, mixed>
	 */
	private function list_row( array $row, array $sources = array() ): array {
		$attachment = isset( $row['resource_attachment_id'] ) ? (int) $row['resource_attachment_id'] : null;

		return array(
			'id'          => (int) $row['id'],
			'issue_type'  => (string) $row['issue_type'],
			'severity'    => (string) $row['severity'],
			'cause_code'  => (string) $row['cause_code'],
			'filename'    => self::file_name( (string) $row['resource_file_name'], $row['resource_url'] ?? null, $attachment, (string) $row['resource_identity_type'] ),
			'url'         => (string) ( $row['resource_url'] ?? '' ),
			'media_type'  => (string) $row['resource_media_type'],
			'location'    => (string) $row['resource_location'],
			'status'      => (string) $row['status'],
			'health'      => (string) ( $row['resource_health_status'] ?? '' ),
			'actions'     => IssuePresenter::actions( (string) $row['status'] ),
			'usage_count' => (int) $row['resource_reference_count'],
			'usage_where' => self::source_labels( $sources ),
			'detected_at' => self::timestamp( (string) $row['first_detected_at'] ),
		);
	}

	/**
	 * Analyze + Preview: what a repair of this issue would do, without touching anything.
	 *
	 * @param Issue         $issue Issue.
	 * @param MediaResource $media Resource the issue belongs to.
	 * @return array<string, mixed>
	 */
	private function repair_plan( Issue $issue, MediaResource $media ): array {
		if ( ! $this->repair instanceof RepairService ) {
			return RepairPresenter::plan( null );
		}

		try {
			$plan    = $this->repair->preview( $issue );
			$actions = $this->repair->actions_for( $issue );
			$usages  = $this->references->for_resource( (int) $media->id, 50, 0, true, ReferenceType::USAGE );
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Repair preview unavailable for the admin screen.' );

			return RepairPresenter::plan( null );
		}

		return RepairPresenter::plan( $plan, null === $plan ? '' : RepairAction::label( $plan->action ) )
			+ RepairPresenter::options( $actions, $usages )
			+ $this->suggestions( $actions, $media );
	}

	/**
	 * Replacement suggestions for "Use Another File", when that repair is on offer.
	 *
	 * Asked only when it can matter: an issue no repair handles, or one only regenerating sizes can
	 * fix, gets no suggestions and pays nothing for them. `checked` tells the screen whether to say
	 * "nothing confident was found" (it looked) or to say nothing at all (it did not look).
	 *
	 * @param \MediaFileFixer\Repair\RepairActionInterface[] $actions Repairs on offer.
	 * @param MediaResource                                  $media   The file.
	 * @return array{suggestions: array<int, array<string, mixed>>, suggestions_checked: bool}
	 */
	private function suggestions( array $actions, MediaResource $media ): array {
		$offered = false;

		foreach ( $actions as $action ) {
			if ( RepairAction::REPLACE_RESOURCE === $action->id() ) {
				$offered = true;
				break;
			}
		}

		if ( ! $offered || ! $this->matcher instanceof CandidateMatcher ) {
			return array(
				'suggestions'         => array(),
				'suggestions_checked' => false,
			);
		}

		$suggestions = array();

		foreach ( $this->matcher->suggest( $media ) as $suggestion ) {
			$suggestions[] = $suggestion->to_array();
		}

		return array(
			'suggestions'         => $suggestions,
			'suggestions_checked' => true,
		);
	}

	/**
	 * Repairs already attempted on this file.
	 *
	 * @param int $resource_id Resource ID.
	 * @return array<int, array<string, mixed>>
	 */
	private function repair_history( int $resource_id ): array {
		if ( ! $this->history instanceof RepairRepository ) {
			return array();
		}

		try {
			return array_map( array( RepairPresenter::class, 'history_row' ), $this->history->for_resource( $resource_id, 10 ) );
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Repair history unavailable for the admin screen.' );

			return array();
		}
	}

	/**
	 * Health to show for a file that still has this issue open.
	 *
	 * Validation alone can call a file healthy while an issue the latest scan did not evaluate is still
	 * open (for example after "Check Thumbnails" was switched off). The health counts already keep such a
	 * file out of the healthy bucket, and the issue screen says the same thing.
	 *
	 * @param string $health Stored health status.
	 * @param Issue  $issue  Issue being shown.
	 * @return string
	 */
	private static function effective_health( string $health, Issue $issue ): string {
		if ( ResourceHealth::HEALTHY !== $health || IssueStatus::OPEN !== $issue->status ) {
			return $health;
		}

		return Severity::CRITICAL === $issue->severity ? ResourceHealth::BROKEN : ResourceHealth::AT_RISK;
	}

	/**
	 * Labels of the sources a file is used in, in the order the registry defines them
	 * (content before featured images before anything an integration added).
	 *
	 * @param string[] $sources Source keys.
	 * @return string[]
	 */
	private static function source_labels( array $sources ): array {
		$known  = array_keys( UsageLabels::sources() );
		$sorted = array_values( array_unique( array_map( 'strval', $sources ) ) );

		usort(
			$sorted,
			static function ( string $first, string $second ) use ( $known ): int {
				$a = array_search( $first, $known, true );
				$b = array_search( $second, $known, true );

				if ( false === $a && false === $b ) {
					return strcmp( $first, $second );
				}

				return ( false === $a ? PHP_INT_MAX : $a ) <=> ( false === $b ? PHP_INT_MAX : $b );
			}
		);

		return array_values( array_unique( array_map( array( UsageLabels::class, 'source_label' ), $sorted ) ) );
	}

	/**
	 * Display name of a resource.
	 *
	 * @param string      $file_name     Stored file name.
	 * @param string|null $url           URL.
	 * @param int|null    $attachment_id Attachment ID.
	 * @param string      $identity_type Identity type.
	 * @return string
	 */
	private static function file_name( string $file_name, ?string $url, ?int $attachment_id, string $identity_type ): string {
		if ( '' !== $file_name ) {
			return $file_name;
		}

		if ( ResourceIdentity::TYPE_ATTACHMENT === $identity_type && null !== $attachment_id ) {
			/* translators: %d: Attachment ID. */
			return sprintf( __( 'Media Library item #%d', 'media-file-fixer' ), $attachment_id );
		}

		return null === $url ? '' : wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	}

	/**
	 * Unix timestamp of a UTC datetime, or 0.
	 *
	 * @param string $datetime UTC datetime.
	 * @return int
	 */
	private static function timestamp( string $datetime ): int {
		return '' === $datetime ? 0 : (int) strtotime( $datetime . ' UTC' );
	}
}
