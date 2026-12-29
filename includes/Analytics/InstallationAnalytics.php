<?php
/**
 * Optional, consent-based installation analytics (Free 1.0.2).
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Analytics;

use MediaFileFixer\Contracts\LoggerInterface;
use MediaFileFixer\Core\Edition;
use MediaFileFixer\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reports a few technical facts about this installation to Media File Fixer — only while an
 * administrator has switched "Share installation analytics" on (off by default, including after an
 * update from 1.0.1, and off whenever the setting is missing or unreadable).
 *
 * **What is sent:** the site's domain (host only), a random installation id, the plugin, WordPress and
 * PHP versions, Free or Pro, and — when they happen — "activated" or "deactivated". The server records
 * its own times (first reported, last check-in). Nothing else: no e-mail, user, licence, path, query
 * string, content, media or visitor information.
 *
 * **When:** once after consent (registration), then one check-in a day by WP-Cron, plus a short report
 * when the plugin is activated or deactivated. Never on a front-end visit and never on an ordinary admin
 * page load. A failed call is not retried; the next daily check-in tries again. Nothing ever waits on
 * the analytics service except the plugin's own deactivation, for at most a few seconds.
 *
 * **Withdrawing consent** stops every routine request at once (the cron event is removed and every
 * call re-checks the setting). The record already sent then stops updating and is removed by the server
 * once it has been silent for 13 months, or straight away with "Delete analytics data", which sends one
 * deletion request — the only call made after withdrawal, and only when asked for.
 *
 * **Identity.** The plugin generates a random id; the server returns a secret at registration, which
 * the plugin keeps (option `media_file_fixer_analytics`, not autoloaded) and must present for every later
 * call, so the id alone authorizes nothing. A copy of the site on another domain (a clone, a staging
 * copy, a move) notices the domain changed and registers as a new installation; the old record ages out
 * if nothing reports for it any more.
 */
class InstallationAnalytics {

	/** The local identity (not autoloaded). */
	const OPTION = 'media_file_fixer_analytics';

	/** The daily check-in. */
	const HOOK = 'media_file_fixer_analytics_checkin';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * HTTP client.
	 *
	 * @var AnalyticsClient
	 */
	private $client;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param Settings        $settings Settings.
	 * @param AnalyticsClient $client   HTTP client.
	 * @param LoggerInterface $logger   Logger.
	 */
	public function __construct( Settings $settings, AnalyticsClient $client, LoggerInterface $logger ) {
		$this->settings = $settings;
		$this->client   = $client;
		$this->logger   = $logger;
	}

	/**
	 * Hooks. No hook makes a request on a page load: only the cron event and the lifecycle hooks do.
	 */
	public function register_hooks(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'update_option_' . Settings::OPTION, array( $this, 'settings_changed' ), 10, 2 );
		add_action( 'add_option_' . Settings::OPTION, array( $this, 'settings_added' ), 10, 2 );
		add_action( 'media_file_fixer_upgraded', array( $this, 'schedule_soon' ) );

		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'reconcile' ) );
		}
	}

	/**
	 * Whether the administrator has opted in. Anything but a stored `true` is "no".
	 */
	public function consented(): bool {
		return true === $this->settings->get( Settings::ANALYTICS );
	}

	/**
	 * Keeps the cron event matching the setting (no request is made).
	 */
	public function reconcile(): void {
		$scheduled = wp_next_scheduled( self::HOOK );

		if ( $this->consented() && false === $scheduled ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'daily', self::HOOK );
		} elseif ( ! $this->consented() && false !== $scheduled ) {
			wp_unschedule_hook( self::HOOK );
		}
	}

	/**
	 * Runs straight after consent is given, and stops everything when it is withdrawn.
	 *
	 * @param mixed $old Previous settings.
	 * @param mixed $updated New settings.
	 */
	public function settings_changed( $old, $updated ): void {
		$before = is_array( $old ) && true === ( $old[ Settings::ANALYTICS ] ?? null );
		$after  = is_array( $updated ) && true === ( $updated[ Settings::ANALYTICS ] ?? null );

		if ( $before === $after ) {
			return;
		}

		$this->settings->flush_cache();

		if ( $after ) {
			wp_unschedule_hook( self::HOOK );
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::HOOK );
			$this->schedule_soon();
		} else {
			wp_unschedule_hook( self::HOOK );
		}
	}

	/**
	 * The settings option created for the first time.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Value.
	 */
	public function settings_added( $option, $value ): void {
		unset( $option );
		$this->settings_changed( array(), $value );
	}

	/**
	 * A check-in in the next WP-Cron run (after consent, or after an update), if consented.
	 */
	public function schedule_soon(): void {
		if ( $this->consented() ) {
			wp_schedule_single_event( time(), self::HOOK, array( 'soon' ) );
		}
	}

	/**
	 * The cron callback: registers if needed, otherwise checks in.
	 */
	public function run(): void {
		if ( ! $this->consented() ) {
			wp_unschedule_hook( self::HOOK );

			return;
		}

		$report = $this->report();

		if ( null === $report ) {
			return;
		}

		$identity = $this->identity( $report['domain'] );

		if ( '' === $identity['secret'] ) {
			$this->register( $identity, $report );

			return;
		}

		$answer = $this->client->call( 'checkin', array( 'installation_id' => $identity['installation_id'] ) + $report, $identity['secret'] );

		if ( 200 === $answer['status'] ) {
			$this->save( array( 'last_success' => time() ) + $identity );
		} elseif ( 401 === $answer['status'] ) {
			// The record is gone (deleted, or retired after a long silence): start again, now.
			$this->register( $this->fresh( $report['domain'] ), $report );
		} else {
			$this->logger->info( 'Installation analytics check-in did not complete.', array( 'status' => $answer['status'] ) );
		}
	}

	/**
	 * The plugin was activated: report it, and resume the daily check-in.
	 */
	public function activated(): void {
		$this->report_event( 'activated' );
		$this->reconcile();
	}

	/**
	 * The plugin is being deactivated: report it (short timeout, no retry). The cron event is removed by
	 * the deactivation routine itself.
	 */
	public function deactivated(): void {
		$this->report_event( 'deactivated' );
	}

	/**
	 * Asks the server to delete this installation's analytics record. Works with or without consent;
	 * it is the one call made after withdrawal, and only when an administrator asks for it.
	 *
	 * @return string `deleted`, `nothing` (no record known here) or `failed`.
	 */
	public function delete(): string {
		$identity = $this->stored();

		if ( '' === $identity['secret'] ) {
			delete_option( self::OPTION );

			return 'nothing';
		}

		$answer = $this->client->call( 'delete', array( 'installation_id' => $identity['installation_id'] ), $identity['secret'] );

		// 401: the server no longer has it (already deleted or retired). Either way it is gone.
		if ( 200 === $answer['status'] || 401 === $answer['status'] ) {
			delete_option( self::OPTION );

			return 'deleted';
		}

		return 'failed';
	}

	/**
	 * What the settings screen shows.
	 *
	 * @return array{consented: bool, has_record: bool, last_success: int}
	 */
	public function status(): array {
		$identity = $this->stored();

		return array(
			'consented'    => $this->consented(),
			'has_record'   => '' !== $identity['secret'],
			'last_success' => (int) $identity['last_success'],
		);
	}

	/**
	 * The facts sent, or null when the domain cannot be expressed as a plain host name.
	 *
	 * @return array{domain: string, edition: string, plugin_version: string, wp_version: string, php_version: string}|null
	 */
	public function report(): ?array {
		$host = strtolower( rtrim( (string) wp_parse_url( home_url(), PHP_URL_HOST ), '.' ) );

		if ( '' === $host || 1 !== preg_match( '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/', $host ) || strlen( $host ) > 253 ) {
			return null;
		}

		return array(
			'domain'         => $host,
			'edition'        => Edition::is_pro() ? 'pro' : 'free',
			'plugin_version' => self::version( MEDIA_FILE_FIXER_VERSION ),
			'wp_version'     => self::version( (string) get_bloginfo( 'version' ) ),
			'php_version'    => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION,
		);
	}

	/**
	 * Registers, choosing a new id if the server says it is taken (once).
	 *
	 * @param array<string, mixed>  $identity Identity.
	 * @param array<string, string> $report  Facts.
	 */
	private function register( array $identity, array $report ): void {
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			$answer = $this->client->call( 'register', array( 'installation_id' => $identity['installation_id'] ) + $report, null );
			$secret = $answer['data']['data']['secret'] ?? null;

			if ( 200 === $answer['status'] && is_string( $secret ) && 1 === preg_match( '/^[0-9a-f]{64}$/', $secret ) ) {
				$this->save(
					array(
						'secret'       => $secret,
						'last_success' => time(),
					) + $identity
				);

				return;
			}

			if ( 409 !== $answer['status'] ) {
				$this->logger->info( 'Installation analytics registration did not complete.', array( 'status' => $answer['status'] ) );

				return;
			}

			$identity = $this->fresh( $report['domain'] );
		}//end for
	}

	/**
	 * Sends an activation or deactivation, if consented and registered.
	 *
	 * @param string $event `activated` or `deactivated`.
	 */
	private function report_event( string $event ): void {
		if ( ! $this->consented() ) {
			return;
		}

		$report   = $this->report();
		$identity = $this->stored();

		if ( null === $report || '' === $identity['secret'] || $identity['host'] !== $report['domain'] ) {
			return;
		}

		$answer = $this->client->call( 'event', array( 'installation_id' => $identity['installation_id'] ) + $report + array( 'event' => $event ), $identity['secret'], AnalyticsClient::EVENT_TIMEOUT );

		if ( 200 === $answer['status'] ) {
			$this->save( array( 'last_success' => time() ) + $identity );
		}
	}

	/**
	 * The stored identity, or a new one when there is none or the domain has changed (a copy or a move
	 * registers as a new installation).
	 *
	 * @param string $host Current host.
	 * @return array{installation_id: string, secret: string, host: string, last_success: int}
	 */
	private function identity( string $host ): array {
		$identity = $this->stored();

		if ( '' === $identity['installation_id'] || $identity['host'] !== $host ) {
			return $this->fresh( $host );
		}

		return $identity;
	}

	/**
	 * A new identity (saved, with no secret yet).
	 *
	 * @param string $host Host.
	 * @return array{installation_id: string, secret: string, host: string, last_success: int}
	 */
	private function fresh( string $host ): array {
		$identity = array(
			'installation_id' => strtolower( wp_generate_uuid4() ),
			'secret'          => '',
			'host'            => $host,
			'last_success'    => 0,
		);
		$this->save( $identity );

		return $identity;
	}

	/**
	 * The identity as stored, normalised.
	 *
	 * @return array{installation_id: string, secret: string, host: string, last_success: int}
	 */
	private function stored(): array {
		$value = get_option( self::OPTION );
		$value = is_array( $value ) ? $value : array();
		$id    = isset( $value['installation_id'] ) && is_string( $value['installation_id'] ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $value['installation_id'] ) ? $value['installation_id'] : '';

		return array(
			'installation_id' => $id,
			'secret'          => '' !== $id && isset( $value['secret'] ) && is_string( $value['secret'] ) && 1 === preg_match( '/^[0-9a-f]{64}$/', $value['secret'] ) ? $value['secret'] : '',
			'host'            => isset( $value['host'] ) && is_string( $value['host'] ) ? $value['host'] : '',
			'last_success'    => isset( $value['last_success'] ) ? (int) $value['last_success'] : 0,
		);
	}

	/**
	 * Saves the identity (never autoloaded).
	 *
	 * @param array<string, mixed> $identity Identity.
	 */
	private function save( array $identity ): void {
		$value = array_intersect_key( $identity, array_flip( array( 'installation_id', 'secret', 'host', 'last_success' ) ) );

		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, $value, '', false );
		} else {
			update_option( self::OPTION, $value, false );
		}
	}

	/**
	 * A version as the API accepts it (`[0-9A-Za-z.+-]`, ≤ 40), or "unknown".
	 *
	 * @param string $version Version.
	 */
	private static function version( string $version ): string {
		$version = (string) preg_replace( '/[^0-9A-Za-z.+-]/', '', $version );

		return '' === $version ? 'unknown' : substr( $version, 0, 40 );
	}
}
