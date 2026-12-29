<?php
/**
 * Settings screen.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Admin\Screens;

use MediaFileFixer\Admin\Pages;
use MediaFileFixer\Admin\UpgradePrompts;
use MediaFileFixer\Admin\ViewRenderer;
use MediaFileFixer\Analytics\InstallationAnalytics;
use MediaFileFixer\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings form. Saves through the REST settings endpoint (settings.js).
 */
final class SettingsScreen extends AbstractScreen {

	/**
	 * Settings repository.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Upgrade prompts.
	 *
	 * @var UpgradePrompts
	 */
	private $upgrade_prompts;

	/**
	 * Installation analytics (optional, consented).
	 *
	 * @var InstallationAnalytics|null
	 */
	private $analytics;

	/**
	 * Constructor.
	 *
	 * @param ViewRenderer               $renderer        Template renderer.
	 * @param Settings                   $settings        Settings repository.
	 * @param UpgradePrompts             $upgrade_prompts Upgrade prompts.
	 * @param InstallationAnalytics|null $analytics       Installation analytics.
	 */
	public function __construct( ViewRenderer $renderer, Settings $settings, UpgradePrompts $upgrade_prompts, ?InstallationAnalytics $analytics = null ) {
		parent::__construct( $renderer );
		$this->settings        = $settings;
		$this->upgrade_prompts = $upgrade_prompts;
		$this->analytics       = $analytics;
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'settings';
	}

	/**
	 * {@inheritDoc}
	 */
	public function slug(): string {
		return Pages::SETTINGS;
	}

	/**
	 * {@inheritDoc}
	 */
	public function page_title(): string {
		return __( 'Settings — Media File Fixer', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function menu_title(): string {
		return __( 'Settings', 'media-file-fixer' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Screen state.
	 */
	protected function template( array $data ): string {
		return 'screens/settings';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function data(): array {
		return array(
			'settings' => $this->settings->all(),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Screen state.
	 */
	protected function present( array $data ): array {
		$values = $this->settings->sanitize( (array) $data['settings'] );
		$schema = $this->settings->schema();
		$pro    = $this->upgrade_prompts->enabled();

		$general = array();

		if ( $pro ) {
			$general[] = array(
				'type'        => 'pro-select',
				'id'          => 'scan_schedule',
				'label'       => __( 'Scan Schedule', 'media-file-fixer' ),
				'value_label' => __( 'Manual scans only', 'media-file-fixer' ),
				'description' => __( 'Scheduled scans are available in Media File Fixer Pro.', 'media-file-fixer' ),
			);
			$general[] = array(
				'type'        => 'pro-toggle',
				'id'          => 'email_notifications',
				'label'       => __( 'Email Notifications', 'media-file-fixer' ),
				'description' => __( 'Get notified when new issues are found. Available in Media File Fixer Pro.', 'media-file-fixer' ),
			);
		}

		foreach ( array( Settings::EXTERNAL_CHECKS, 'check_thumbnails' ) as $key ) {
			$general[] = $this->toggle( $key, $schema[ $key ], $values[ $key ] );
		}

		/*
		 * "Auto-suggest Replacements" is deliberately absent: nothing reads it until the candidate
		 * matcher exists, and a released product should not ship a switch that does nothing — not even
		 * a disabled one promising "Soon" (Phase 9 UI audit, ADR-012). The key stays in the settings
		 * schema, so the feature can turn it on later without a migration.
		 */

		$advanced = array();

		foreach ( array( 'debug_logging', 'delete_data_on_uninstall' ) as $key ) {
			$advanced[] = $this->toggle( $key, $schema[ $key ], $values[ $key ] );
		}

		$status = null === $this->analytics ? array(
			'consented'    => (bool) $values[ Settings::ANALYTICS ],
			'has_record'   => false,
			'last_success' => 0,
		) : $this->analytics->status();

		$help = array(
			'id'            => 'analytics',
			'label'         => __( 'Help Improve', 'media-file-fixer' ),
			'title'         => __( 'Help Improve Media File Fixer', 'media-file-fixer' ),
			'icon'          => 'lightbulb',
			'intro'         => __( 'You can choose to share a few technical facts about this installation with Media File Fixer. It helps us see which WordPress and PHP versions to support and test, and whether updates are being adopted. Sharing is optional and off unless you turn it on; every feature works the same either way, and no account or registration is needed.', 'media-file-fixer' ),
			'collected'     => array(
				__( 'This site’s domain (for example example.com) — never a page address, path or query string', 'media-file-fixer' ),
				__( 'A random installation ID created by the plugin', 'media-file-fixer' ),
				__( 'The Media File Fixer, WordPress and PHP versions, and whether Free or Pro is installed', 'media-file-fixer' ),
				__( 'When the plugin is activated or deactivated, and a daily check-in; the times are recorded by our server', 'media-file-fixer' ),
			),
			'not_collected' => __( 'Never sent: e-mail addresses, usernames, passwords, license keys, content, media files or their addresses, or anything about your visitors. The data is not linked to any customer account or license.', 'media-file-fixer' ),
			'withdrawal'    => __( 'Turning this off stops all reporting immediately. Data already sent stops updating and is removed automatically after 13 months without a check-in — or delete it now with the button below, which sends one deletion request.', 'media-file-fixer' ),
			'privacy_url'   => 'https://mediafilefixer.com/privacy-policy/',
			'status'        => $status,
			'fields'        => array( $this->toggle( Settings::ANALYTICS, $schema[ Settings::ANALYTICS ], $values[ Settings::ANALYTICS ] ) ),
		);

		return array(
			'title'       => __( 'Settings', 'media-file-fixer' ),
			'subtitle'    => __( 'Configure how Media File Fixer scans and manages your media files.', 'media-file-fixer' ),
			'pricing_url' => $this->upgrade_prompts->pricing_url(),
			'save_label'  => __( 'Save Settings', 'media-file-fixer' ),
			'sections'    => array(
				array(
					'id'     => 'general',
					'label'  => __( 'General', 'media-file-fixer' ),
					'title'  => __( 'General Settings', 'media-file-fixer' ),
					'icon'   => 'settings',
					'fields' => $general,
				),
				$help,
				array(
					'id'     => 'advanced',
					'label'  => __( 'Advanced', 'media-file-fixer' ),
					'title'  => __( 'Advanced Settings', 'media-file-fixer' ),
					'icon'   => 'sliders',
					'fields' => $advanced,
				),
			),
		);
	}

	/**
	 * Toggle field presentation.
	 *
	 * @param string               $key        Setting key.
	 * @param array<string, mixed> $definition Schema definition.
	 * @param mixed                $value      Current value.
	 * @return array<string, mixed>
	 */
	private function toggle( string $key, array $definition, $value ): array {
		return array(
			'type'        => 'toggle',
			'id'          => $key,
			'label'       => (string) $definition['label'],
			'description' => (string) $definition['description'],
			'checked'     => (bool) $value,
			'caution'     => 'delete_data_on_uninstall' === $key,
		);
	}
}
