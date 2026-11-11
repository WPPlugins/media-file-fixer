<?php
/**
 * Scan state for admin screens.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Repositories\ResourceRepository;
use MediaFileFixer\Database\Repositories\ScanRepository;
use MediaFileFixer\Health\HealthScore;
use MediaFileFixer\Media\ResourceHealth;
use MediaFileFixer\Scanner\ScanPresenter;
use MediaFileFixer\Scanner\ScanStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the scan to show on the Dashboard and Scan screens: the active scan if there is one,
 * otherwise the most recent scan. Database problems degrade to "no scan" (the layout already shows
 * the database notice), never to a broken screen.
 */
class ScanOverview {

	/**
	 * Scans.
	 *
	 * @var ScanRepository
	 */
	private $scans;

	/**
	 * Presenter.
	 *
	 * @var ScanPresenter
	 */
	private $presenter;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Resources.
	 *
	 * @var ResourceRepository|null
	 */
	private $resources;

	/**
	 * Constructor.
	 *
	 * @param ScanRepository          $scans     Scans.
	 * @param ScanPresenter           $presenter Presenter.
	 * @param LoggerInterface         $logger    Logger.
	 * @param ResourceRepository|null $resources Resources (health counts).
	 */
	public function __construct( ScanRepository $scans, ScanPresenter $presenter, LoggerInterface $logger, ?ResourceRepository $resources = null ) {
		$this->scans     = $scans;
		$this->presenter = $presenter;
		$this->logger    = $logger;
		$this->resources = $resources;
	}

	/**
	 * Health of the media that is still referenced, with its score, or null when nothing has been
	 * checked yet. The score counts media files, never usage locations (`Health\HealthScore`).
	 *
	 * @return array{counts: array<string, int>, score: int|null, assessed: int, excluded: int}|null
	 */
	public function health(): ?array {
		if ( null === $this->resources ) {
			return null;
		}

		try {
			$counts = $this->resources->health_counts_referenced();
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Health counts unavailable for the admin screen.' );
			return null;
		}

		$checked = array_sum( $counts ) - (int) ( $counts[ ResourceHealth::UNKNOWN ] ?? 0 );

		if ( $checked <= 0 ) {
			return null;
		}

		$breakdown = HealthScore::breakdown( $counts );

		return array(
			'counts'   => $counts,
			'score'    => HealthScore::for_counts( $counts ),
			'assessed' => (int) $breakdown['assessed'],
			'excluded' => (int) $breakdown['excluded'],
		);
	}

	/**
	 * Whether a scan has ever run to completion. Onboarding stays until one has: a cancelled or failed
	 * scan has not told the person anything about their media yet.
	 *
	 * @return bool
	 */
	public function has_completed_scan(): bool {
		try {
			return null !== $this->scans->latest_finished( ScanStatus::COMPLETED );
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Scan history unavailable for the admin screen.' );

			return false;
		}
	}

	/**
	 * The active scan, else the most recent one, as a presenter payload.
	 *
	 * @return array<string, mixed>|null
	 */
	public function current(): ?array {
		try {
			$scan = $this->scans->find_active();

			if ( null === $scan ) {
				$recent = $this->scans->recent( 1 );
				$scan   = empty( $recent ) ? null : $recent[0];
			}

			return null === $scan ? null : $this->presenter->describe( $scan );
		} catch ( DatabaseException $exception ) {
			$this->logger->warning( 'Scan state unavailable for the admin screen.' );
			return null;
		}
	}
}
