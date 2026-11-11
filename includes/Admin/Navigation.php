<?php
/**
 * Admin app navigation registry.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Declares the in-page sub-navigation items and their availability (CLAUDE.md ADR-012, ADR-021).
 *
 * Only built screens are listed by default. Screens arrive here (and in the WordPress submenu)
 * when their phase ships — e.g. Repair History, Monitoring. Items in the `soon` state (possible
 * via the filter) render disabled and labeled — never as a working link.
 */
class Navigation {

	const STATE_AVAILABLE = 'available';
	const STATE_SOON      = 'soon';

	/**
	 * Default navigation items in display order.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function defaults(): array {
		return array(
			array(
				'id'    => 'dashboard',
				'label' => __( 'Dashboard', 'media-file-fixer' ),
				'icon'  => 'home',
				'url'   => Pages::url( Pages::DASHBOARD ),
				'state' => self::STATE_AVAILABLE,
			),
			array(
				'id'    => 'scan',
				'label' => __( 'Scan', 'media-file-fixer' ),
				'icon'  => 'search',
				'url'   => Pages::url( Pages::SCAN ),
				'state' => self::STATE_AVAILABLE,
			),
			array(
				'id'    => 'issues',
				'label' => __( 'Issues', 'media-file-fixer' ),
				'icon'  => 'alert-triangle',
				'url'   => Pages::url( Pages::ISSUES ),
				'state' => self::STATE_AVAILABLE,
			),
			array(
				'id'    => 'repairs',
				'label' => __( 'Repair History', 'media-file-fixer' ),
				'icon'  => 'clock',
				'url'   => Pages::url( Pages::REPAIRS ),
				'state' => self::STATE_AVAILABLE,
			),
			array(
				'id'    => 'settings',
				'label' => __( 'Settings', 'media-file-fixer' ),
				'icon'  => 'settings',
				'url'   => Pages::url( Pages::SETTINGS ),
				'state' => self::STATE_AVAILABLE,
			),
		);
	}

	/**
	 * Navigation items ready for rendering, with the active item flagged.
	 *
	 * @param string $active_id Identifier of the current screen.
	 * @return array<int, array{id: string, label: string, icon: string, url: string, state: string, active: bool}>
	 */
	public function items( string $active_id ): array {
		/**
		 * Filters the Media File Fixer in-page sub-navigation.
		 *
		 * Each item: id, label, icon (see Admin\Icons), url, state ('available' or 'soon').
		 * Media File Fixer Pro adds its License / Account item here.
		 *
		 * @since 0.1.0
		 *
		 * @param array<int, array<string, string>> $items Navigation items.
		 */
		$items = apply_filters( 'media_file_fixer_admin_navigation', $this->defaults() );

		$normalized = array();
		$seen       = array();

		foreach ( (array) $items as $item ) {
			$item = $this->normalize( $item );

			if ( null === $item || isset( $seen[ $item['id'] ] ) ) {
				continue;
			}

			$seen[ $item['id'] ] = true;
			$item['active']      = $item['id'] === $active_id;
			$normalized[]        = $item;
		}

		return $normalized;
	}

	/**
	 * Validates a (possibly third-party) navigation item.
	 *
	 * @param mixed $item Raw item.
	 * @return array{id: string, label: string, icon: string, url: string, state: string}|null
	 */
	private function normalize( $item ): ?array {
		if ( ! is_array( $item ) || empty( $item['id'] ) || empty( $item['label'] ) ) {
			return null;
		}

		$state = isset( $item['state'] ) && self::STATE_SOON === $item['state'] ? self::STATE_SOON : self::STATE_AVAILABLE;
		$url   = isset( $item['url'] ) && is_string( $item['url'] ) ? $item['url'] : '';

		// An available item without a destination would be a dead control; treat it as not ready.
		if ( '' === $url ) {
			$state = self::STATE_SOON;
		}

		return array(
			'id'    => sanitize_key( (string) $item['id'] ),
			'label' => (string) $item['label'],
			'icon'  => isset( $item['icon'] ) && is_string( $item['icon'] ) && Icons::has( $item['icon'] ) ? $item['icon'] : 'file',
			'url'   => self::STATE_SOON === $state ? '' : $url,
			'state' => $state,
		);
	}
}
