<?php
/**
 * Scan repository.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Database\Repositories;

use MediaFileFixer\Database\DatabaseException;
use MediaFileFixer\Database\Entities\Scan;
use MediaFileFixer\Database\Tables;
use MediaFileFixer\Scanner\ScanStatus;
use MediaFileFixer\Scanner\ScanType;

defined( 'ABSPATH' ) || exit;

/**
 * Persistence for scan runs.
 */
class ScanRepository extends Repository {

	/**
	 * Counter columns that may be set or incremented.
	 */
	const COUNTERS = array( 'items_total', 'items_processed', 'references_found', 'resources_found', 'issues_found', 'errors_count' );

	/**
	 * Creates a pending scan.
	 *
	 * @param string               $scan_type ScanType value.
	 * @param array<string, mixed> $options   Options snapshot.
	 * @param int                  $user_id   Creating user (0 = system).
	 * @return Scan
	 */
	public function create( string $scan_type, array $options = array(), int $user_id = 0 ): Scan {
		$now = $this->now();
		$id  = $this->insert_row(
			Tables::SCANS,
			array(
				'scan_type'  => ScanType::assert_valid( $scan_type ),
				'status'     => ScanStatus::PENDING,
				'options'    => $this->encode_json( $options ),
				'created_by' => max( 0, $user_id ),
				'created_at' => $now,
				'updated_at' => $now,
			),
			'scans.create'
		);

		return $this->require_scan( $id );
	}

	/**
	 * Finds a scan.
	 *
	 * @param int $id Scan ID.
	 * @return Scan|null
	 */
	public function find( int $id ): ?Scan {
		$wpdb = $this->wpdb;
		$row  = $this->fetch_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table( Tables::SCANS ), $id ), 'scans.find' );

		return null === $row ? null : Scan::from_row( $row );
	}

	/**
	 * The most recent scan that is pending, running or paused.
	 *
	 * @return Scan|null
	 */
	public function find_active(): ?Scan {
		$wpdb = $this->wpdb;
		$sql  = $wpdb->prepare(
			'SELECT * FROM %i WHERE status IN (%s, %s, %s, %s) ORDER BY id DESC LIMIT 1',
			$this->table( Tables::SCANS ),
			ScanStatus::PENDING,
			ScanStatus::RUNNING,
			ScanStatus::PAUSED,
			ScanStatus::FINALIZING
		);
		$row  = $this->fetch_row( $sql, 'scans.find_active' );

		return null === $row ? null : Scan::from_row( $row );
	}

	/**
	 * The most recently finished scan with the given status.
	 *
	 * @param string $status Terminal ScanStatus value.
	 * @return Scan|null
	 */
	public function latest_finished( string $status = ScanStatus::COMPLETED ): ?Scan {
		$wpdb = $this->wpdb;
		$row  = $this->fetch_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY finished_at DESC, id DESC LIMIT 1', $this->table( Tables::SCANS ), ScanStatus::assert_valid( $status ) ),
			'scans.latest_finished'
		);

		return null === $row ? null : Scan::from_row( $row );
	}

	/**
	 * Recent scans, newest first.
	 *
	 * @param int $limit  Page size (1–100).
	 * @param int $offset Offset.
	 * @return Scan[]
	 */
	public function recent( int $limit = 20, int $offset = 0 ): array {
		$wpdb = $this->wpdb;
		$rows = $this->fetch_all(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $this->table( Tables::SCANS ), max( 1, min( 100, $limit ) ), max( 0, $offset ) ),
			'scans.recent'
		);

		return array_map( array( Scan::class, 'from_row' ), $rows );
	}

	/**
	 * Moves a scan to a new status (compare-and-set on the current status).
	 *
	 * @param int         $id     Scan ID.
	 * @param string      $to     Target ScanStatus.
	 * @param string|null $error  Error summary when failing.
	 * @return Scan
	 * @throws DatabaseException When the scan is missing or changed concurrently. An
	 *                           InvalidStateException is raised for disallowed transitions.
	 */
	public function transition( int $id, string $to, ?string $error = null ): Scan {
		$scan = $this->require_scan( $id );

		ScanStatus::assert_transition( $scan->status, $to );

		if ( $scan->status === $to ) {
			return $scan;
		}

		$now  = $this->now();
		$data = array(
			'status'     => $to,
			'updated_at' => $now,
		);

		if ( ScanStatus::RUNNING === $to && null === $scan->started_at ) {
			$data['started_at'] = $now;
		}

		if ( in_array( $to, ScanStatus::terminal(), true ) ) {
			$data['finished_at'] = $now;
		}

		if ( ScanStatus::FAILED === $to && null !== $error ) {
			$data['last_error'] = substr( sanitize_text_field( $error ), 0, 1000 );
		}

		$affected = $this->update_rows(
			Tables::SCANS,
			$data,
			array(
				'id'     => $id,
				'status' => $scan->status,
			),
			'scans.transition'
		);

		if ( 1 !== $affected ) {
			throw new DatabaseException( 'Scan status changed concurrently.' );
		}

		return $this->require_scan( $id );
	}

	/**
	 * Flags an active scan for cancellation (acknowledged by the runner between batches).
	 *
	 * @param int $id Scan ID.
	 * @return bool Whether an active scan was flagged.
	 */
	public function request_cancel( int $id ): bool {
		$wpdb = $this->wpdb;
		$sql  = $wpdb->prepare(
			'UPDATE %i SET cancel_requested = 1, updated_at = %s WHERE id = %d AND status IN (%s, %s, %s)',
			$this->table( Tables::SCANS ),
			$this->now(),
			$id,
			ScanStatus::PENDING,
			ScanStatus::RUNNING,
			ScanStatus::PAUSED
		);

		return 1 === $this->execute( $sql, 'scans.request_cancel' );
	}

	/**
	 * Sets absolute counter values and optionally the stage and per-stage progress.
	 *
	 * @param int                       $id       Scan ID.
	 * @param array<string, int>        $counters Counter => value (see COUNTERS).
	 * @param string|null               $stage    Stage key.
	 * @param array<string, mixed>|null $progress Per-stage progress.
	 * @return void
	 */
	public function update_progress( int $id, array $counters, ?string $stage = null, ?array $progress = null ): void {
		$data = array( 'updated_at' => $this->now() );

		foreach ( $this->filter_counters( $counters ) as $column => $value ) {
			$data[ $column ] = max( 0, $value );
		}

		if ( null !== $stage ) {
			$data['stage'] = substr( sanitize_key( $stage ), 0, 32 );
		}

		if ( null !== $progress ) {
			$data['progress'] = $this->encode_json( $progress );
		}

		$this->update_rows( Tables::SCANS, $data, array( 'id' => $id ), 'scans.update_progress' );
	}

	/**
	 * Atomically adds to counters (safe when several batches report at once).
	 *
	 * @param int                $id     Scan ID.
	 * @param array<string, int> $deltas Counter => amount to add (non-negative).
	 * @return void
	 */
	public function increment( int $id, array $deltas ): void {
		$deltas = array_filter(
			$this->filter_counters( $deltas ),
			static function ( int $delta ): bool {
				return $delta > 0;
			}
		);

		if ( empty( $deltas ) ) {
			return;
		}

		$wpdb = $this->wpdb;

		// One statement per counter keeps every query fully prepared; each is atomic (col = col + n).
		foreach ( $deltas as $column => $delta ) {
			$this->execute(
				$wpdb->prepare( 'UPDATE %i SET %i = %i + %d, updated_at = %s WHERE id = %d', $this->table( Tables::SCANS ), $column, $column, $delta, $this->now(), $id ),
				'scans.increment'
			);
		}
	}

	/**
	 * Acquires the scan-level worker lease (compare-and-set). Only one worker may process a scan at a time.
	 *
	 * @param int $id      Scan ID.
	 * @param int $seconds Lease duration.
	 * @return string|null Lease token, or null when another worker holds a valid lease.
	 */
	public function acquire_lease( int $id, int $seconds ): ?string {
		$wpdb  = $this->wpdb;
		$token = bin2hex( random_bytes( 16 ) );
		$now   = $this->now();

		$acquired = $this->execute(
			$wpdb->prepare(
				'UPDATE %i SET lease_token = %s, lease_until = %s WHERE id = %d AND (lease_until IS NULL OR lease_until < %s)',
				$this->table( Tables::SCANS ),
				$token,
				$this->now( max( 1, $seconds ) ),
				$id,
				$now
			),
			'scans.acquire_lease'
		);

		return 1 === $acquired ? $token : null;
	}

	/**
	 * Releases the lease if the caller still owns it.
	 *
	 * @param int    $id    Scan ID.
	 * @param string $token Lease token.
	 * @return bool
	 */
	public function release_lease( int $id, string $token ): bool {
		$wpdb = $this->wpdb;

		return 1 === $this->execute(
			$wpdb->prepare( 'UPDATE %i SET lease_token = NULL, lease_until = NULL WHERE id = %d AND lease_token = %s', $this->table( Tables::SCANS ), $id, $token ),
			'scans.release_lease'
		);
	}

	/**
	 * Stores final aggregates (and the health score once Phase 8 computes it).
	 *
	 * @param int                  $id           Scan ID.
	 * @param array<string, mixed> $summary      Aggregates.
	 * @param int|null             $health_score Score 0–100.
	 * @return void
	 */
	public function save_summary( int $id, array $summary, ?int $health_score = null ): void {
		$this->update_rows(
			Tables::SCANS,
			array(
				'summary'      => $this->encode_json( $summary ),
				'health_score' => null === $health_score ? null : max( 0, min( 100, $health_score ) ),
				'updated_at'   => $this->now(),
			),
			array( 'id' => $id ),
			'scans.save_summary'
		);
	}

	/**
	 * Allowed counters only, cast to int.
	 *
	 * @param array<string, mixed> $counters Counters.
	 * @return array<string, int>
	 */
	private function filter_counters( array $counters ): array {
		$filtered = array();

		foreach ( $counters as $column => $value ) {
			if ( in_array( $column, self::COUNTERS, true ) ) {
				$filtered[ $column ] = (int) $value;
			}
		}

		return $filtered;
	}

	/**
	 * Finds a scan or throws.
	 *
	 * @param int $id Scan ID.
	 * @return Scan
	 * @throws DatabaseException When not found.
	 */
	private function require_scan( int $id ): Scan {
		$scan = $this->find( $id );

		if ( null === $scan ) {
			throw new DatabaseException( 'Scan not found.' );
		}

		return $scan;
	}
}
