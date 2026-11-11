<?php
/**
 * Per-request work budget.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Decides when a worker must stop so a request never runs into PHP's execution-time or memory
 * limits (CLAUDE.md "Performance safeguards"). Checked between batches; each batch is bounded by
 * its provider's batch size.
 */
final class Budget {

	const CONTEXT_REST = 'rest';
	const CONTEXT_CRON = 'cron';
	const CONTEXT_CLI  = 'cli';

	/**
	 * Extra lease/lock seconds beyond the time budget, covering the batch that is running when time runs out.
	 */
	const LEASE_MARGIN_SECONDS = 60;

	/**
	 * Start time (float seconds).
	 *
	 * @var float
	 */
	private $started;

	/**
	 * Maximum seconds of work.
	 *
	 * @var float
	 */
	private $max_seconds;

	/**
	 * Memory ceiling in bytes.
	 *
	 * @var int
	 */
	private $memory_ceiling;

	/**
	 * Maximum batches.
	 *
	 * @var int
	 */
	private $max_batches;

	/**
	 * Batches used.
	 *
	 * @var int
	 */
	private $batches = 0;

	/**
	 * Time source returning float seconds.
	 *
	 * @var callable
	 */
	private $time;

	/**
	 * Memory source returning bytes.
	 *
	 * @var callable
	 */
	private $memory;

	/**
	 * Constructor.
	 *
	 * @param float         $max_seconds    Maximum seconds.
	 * @param int           $memory_ceiling Memory ceiling in bytes.
	 * @param int           $max_batches    Maximum batches.
	 * @param callable|null $time           Time source (tests).
	 * @param callable|null $memory         Memory source (tests).
	 */
	public function __construct( float $max_seconds, int $memory_ceiling, int $max_batches = 1000, ?callable $time = null, ?callable $memory = null ) {
		$this->time           = $time ?? static fn(): float => microtime( true );
		$this->memory         = $memory ?? static fn(): int => memory_get_usage( true );
		$this->started        = ( $this->time )();
		$this->max_seconds    = max( 0.5, $max_seconds );
		$this->memory_ceiling = max( 16 * 1024 * 1024, $memory_ceiling );
		$this->max_batches    = max( 1, $max_batches );
	}

	/**
	 * Budget for a runner context, respecting this host's PHP limits.
	 *
	 * REST batches stay short so the admin UI remains responsive and proxies do not time out; cron
	 * runs longer. Never more than half of max_execution_time; memory ceiling at 70 % of memory_limit.
	 *
	 * @param string $context Budget::CONTEXT_* value.
	 * @return self
	 */
	public static function for_context( string $context ): self {
		$defaults = array(
			self::CONTEXT_REST => 8.0,
			self::CONTEXT_CRON => 20.0,
			self::CONTEXT_CLI  => 20.0,
		);

		$seconds       = $defaults[ $context ] ?? 8.0;
		$max_execution = (int) ini_get( 'max_execution_time' );

		if ( $max_execution > 0 ) {
			$seconds = min( $seconds, $max_execution * 0.5 );
		}

		$limit  = function_exists( 'wp_convert_hr_to_bytes' ) ? wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) ) : -1;
		$memory = $limit > 0 ? (int) ( $limit * 0.7 ) : 512 * 1024 * 1024;

		$settings = array(
			'max_seconds'    => $seconds,
			'memory_ceiling' => $memory,
			'max_batches'    => 1000,
		);

		/**
		 * Filters the worker budget for a runner context.
		 *
		 * @since 0.1.0
		 *
		 * @param array{max_seconds: float, memory_ceiling: int, max_batches: int} $settings Budget.
		 * @param string                                                          $context  rest, cron or cli.
		 */
		$settings = (array) apply_filters( 'media_file_fixer_worker_budget', $settings, $context );

		return new self( (float) ( $settings['max_seconds'] ?? $seconds ), (int) ( $settings['memory_ceiling'] ?? $memory ), (int) ( $settings['max_batches'] ?? 1000 ) );
	}

	/**
	 * A copy limited to at most `$seconds` (e.g. the short first batch of a start request).
	 *
	 * @param float $seconds Maximum seconds.
	 * @return self
	 */
	public function limited( float $seconds ): self {
		return new self( min( $this->max_seconds, $seconds ), $this->memory_ceiling, $this->max_batches, $this->time, $this->memory );
	}

	/**
	 * Whether no further batch should start.
	 *
	 * @return bool
	 */
	public function exhausted(): bool {
		return $this->elapsed() >= $this->max_seconds
			|| ( $this->memory )() >= $this->memory_ceiling
			|| $this->batches >= $this->max_batches;
	}

	/**
	 * Records a processed batch.
	 *
	 * @return void
	 */
	public function record_batch(): void {
		++$this->batches;
	}

	/**
	 * Batches processed.
	 *
	 * @return int
	 */
	public function batches(): int {
		return $this->batches;
	}

	/**
	 * Seconds left before the time budget is exhausted (never negative).
	 *
	 * @return float
	 */
	public function remaining(): float {
		return max( 0.0, $this->max_seconds - $this->elapsed() );
	}

	/**
	 * Seconds elapsed.
	 *
	 * @return float
	 */
	public function elapsed(): float {
		return ( $this->time )() - $this->started;
	}

	/**
	 * Lease and lock duration covering this budget.
	 *
	 * @return int
	 */
	public function lease_seconds(): int {
		return (int) ceil( $this->max_seconds ) + self::LEASE_MARGIN_SECONDS;
	}
}
