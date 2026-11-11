<?php
/**
 * WordPress admin menu registration.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin;

use MediaFileFixer\Core\Edition;
use MediaFileFixer\Admin\Screens\AbstractScreen;
use MediaFileFixer\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the top-level menu and one submenu per available screen (the primary navigation —
 * CLAUDE.md ADR-021), and remembers the page hook suffixes so assets and body classes are limited
 * to Media File Fixer screens.
 */
class Menu {

	/**
	 * Capability checks.
	 *
	 * @var Capabilities
	 */
	private $capabilities;

	/**
	 * Screens in submenu order. The first screen is the top-level page.
	 *
	 * @var AbstractScreen[]
	 */
	private $screens;

	/**
	 * Upgrade prompts.
	 *
	 * @var UpgradePrompts
	 */
	private $upgrade_prompts;

	/**
	 * Page hook suffix => screen.
	 *
	 * @var array<string, AbstractScreen>
	 */
	private $hook_suffixes = array();

	/**
	 * Constructor.
	 *
	 * @param Capabilities     $capabilities    Capability checks.
	 * @param UpgradePrompts   $upgrade_prompts Upgrade prompts.
	 * @param AbstractScreen[] $screens         Screens in submenu order.
	 */
	public function __construct( Capabilities $capabilities, UpgradePrompts $upgrade_prompts, array $screens ) {
		$this->capabilities    = $capabilities;
		$this->upgrade_prompts = $upgrade_prompts;
		$this->screens         = array_values( $screens );
	}

	/**
	 * Hooks into WordPress.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_filter( 'admin_body_class', array( $this, 'filter_body_class' ) );
	}

	/**
	 * `admin_menu` callback.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		if ( empty( $this->screens ) ) {
			return;
		}

		$capability = $this->capabilities->manage_capability();
		$main       = $this->screens[0];

		// Named for the edition that is running, so a Pro install says so everywhere it appears.
		$product = Edition::label();

		// No position, on purpose: WordPress's documented default appends the item to the bottom of the
		// menu, after Settings (80) and the last separator (99), away from the core content menus.
		add_menu_page(
			$product,
			$product,
			$capability,
			$main->slug(),
			array( $main, 'render' ),
			Icons::menu_icon_data_uri()
		);

		foreach ( $this->screens as $screen ) {
			$hook = add_submenu_page(
				$main->slug(),
				$screen->page_title(),
				$screen->menu_title(),
				$capability,
				$screen->slug(),
				array( $screen, 'render' )
			);

			if ( is_string( $hook ) && '' !== $hook ) {
				$this->hook_suffixes[ $hook ] = $screen;
				add_action( 'load-' . $hook, array( $screen, 'load' ) );
			}
		}

		if ( $this->upgrade_prompts->enabled() ) {
			// WordPress renders a submenu slug containing "://" as a direct link.
			add_submenu_page(
				$main->slug(),
				__( 'Upgrade to Pro', 'media-file-fixer' ),
				'<span class="media-file-fixer-menu-upgrade" style="color:#fbbf24;font-weight:600">' . esc_html__( 'Upgrade to Pro', 'media-file-fixer' ) . '</span>',
				$capability,
				$this->upgrade_prompts->pricing_url()
			);
		}
	}

	/**
	 * Returns the screen for a page hook suffix.
	 *
	 * @param string $hook_suffix Page hook suffix.
	 * @return AbstractScreen|null
	 */
	public function screen_for_hook( string $hook_suffix ): ?AbstractScreen {
		return $this->hook_suffixes[ $hook_suffix ] ?? null;
	}

	/**
	 * The current Media File Fixer screen, if any.
	 *
	 * @return AbstractScreen|null
	 */
	public function current_screen(): ?AbstractScreen {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen instanceof \WP_Screen ) {
			return null;
		}

		return $this->screen_for_hook( (string) $screen->id );
	}

	/**
	 * Adds a scoping body class on Media File Fixer screens only.
	 *
	 * @param string $classes Space-separated body classes.
	 * @return string
	 */
	public function filter_body_class( $classes ): string {
		$current = $this->current_screen();

		if ( null === $current ) {
			return (string) $classes;
		}

		return trim( (string) $classes . ' media-file-fixer-page media-file-fixer-page--' . sanitize_html_class( $current->id() ) );
	}
}
