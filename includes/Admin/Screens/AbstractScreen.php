<?php
/**
 * Base admin screen.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin\Screens;

use MediaFileFixer\Admin\ViewRenderer;

defined( 'ABSPATH' ) || exit;

/**
 * An app screen separates *state* (data) from *presentation* (present) so templates only ever
 * receive display-ready, translatable values.
 */
abstract class AbstractScreen {

	/**
	 * Template renderer.
	 *
	 * @var ViewRenderer
	 */
	protected $renderer;

	/**
	 * Constructor.
	 *
	 * @param ViewRenderer $renderer Template renderer.
	 */
	public function __construct( ViewRenderer $renderer ) {
		$this->renderer = $renderer;
	}

	/**
	 * Screen identifier (matches the navigation item id).
	 *
	 * @return string
	 */
	abstract public function id(): string;

	/**
	 * Admin page slug.
	 *
	 * @return string
	 */
	abstract public function slug(): string;

	/**
	 * Browser/page title.
	 *
	 * @return string
	 */
	abstract public function page_title(): string;

	/**
	 * WordPress submenu label.
	 *
	 * @return string
	 */
	abstract public function menu_title(): string;

	/**
	 * Template to render, relative to templates/admin/.
	 *
	 * @param array<string, mixed> $data Screen state.
	 * @return string
	 */
	abstract protected function template( array $data ): string;

	/**
	 * Current screen state (counts, records, settings…), free of presentation concerns.
	 *
	 * @return array<string, mixed>
	 */
	abstract protected function data(): array;

	/**
	 * Converts state into display-ready template values.
	 *
	 * @param array<string, mixed> $data Screen state.
	 * @return array<string, mixed>
	 */
	abstract protected function present( array $data ): array;

	/**
	 * Runs on the screen's `load-{$hook}` action, before headers are sent.
	 *
	 * @return void
	 */
	public function load(): void {
	}

	/**
	 * Page callback.
	 *
	 * @return void
	 */
	public function render(): void {
		$defaults = $this->data();

		/**
		 * Filters an admin screen's state before it is presented.
		 *
		 * Internal: used by the development demo fixtures (dev/mu-plugins) to preview populated
		 * states. The data shape is not a stable public API and may change between versions.
		 *
		 * @since 0.1.0
		 * @access private
		 *
		 * @param array<string, mixed> $data      Screen state.
		 * @param string               $screen_id Screen identifier.
		 */
		$data = apply_filters( 'media_file_fixer_admin_screen_data', $defaults, $this->id() );
		$data = is_array( $data ) ? array_merge( $defaults, $data ) : $defaults;

		$this->renderer->screen( $this->id(), $this->template( $data ), $this->present( $data ) );
	}

	/**
	 * Formats a Unix timestamp with the site's date format.
	 *
	 * @param mixed $timestamp Unix timestamp.
	 * @return string Empty string when the timestamp is missing.
	 */
	protected function format_date( $timestamp ): string {
		$timestamp = (int) $timestamp;

		if ( $timestamp <= 0 ) {
			return '';
		}

		return (string) wp_date( get_option( 'date_format' ), $timestamp );
	}
}
