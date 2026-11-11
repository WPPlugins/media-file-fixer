<?php
/**
 * Job handler registry.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Maps job types to handlers.
 */
class JobHandlerRegistry {

	/**
	 * Handlers by type.
	 *
	 * @var array<string, JobHandlerInterface>
	 */
	private $handlers = array();

	/**
	 * Adds a handler.
	 *
	 * @param JobHandlerInterface $handler Handler.
	 * @return void
	 */
	public function add( JobHandlerInterface $handler ): void {
		$this->handlers[ $handler->type() ] = $handler;
	}

	/**
	 * Handler for a type.
	 *
	 * @param string $type Job type.
	 * @return JobHandlerInterface|null
	 */
	public function get( string $type ): ?JobHandlerInterface {
		return $this->handlers[ $type ] ?? null;
	}
}
