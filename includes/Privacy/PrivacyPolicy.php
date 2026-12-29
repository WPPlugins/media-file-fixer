<?php
/**
 * Suggested privacy policy content.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Privacy;

defined( 'ABSPATH' ) || exit;

/**
 * Adds Media File Fixer's section to Settings → Privacy → Suggested text.
 *
 * The plugin collects nothing about visitors and sends nothing to Potens Digital without consent (the
 * one exception is consented deactivation feedback, 1.0.1), so there is no
 * personal-data exporter or eraser (CLAUDE.md Phase 9): the only person named in its data is the
 * logged-in administrator who ran a repair or ignored an issue, recorded as an ID so the repair
 * history can say who changed what — the audit trail that makes undoing a repair accountable.
 */
final class PrivacyPolicy {

	/**
	 * Hooks into WordPress.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'add_suggested_content' ) );
	}

	/**
	 * `admin_init` callback.
	 *
	 * @return void
	 */
	public function add_suggested_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content( __( 'Media File Fixer', 'media-file-fixer' ), $this->content() );
	}

	/**
	 * The suggested text, in the format WordPress expects (headings and paragraphs).
	 *
	 * @return string
	 */
	private function content(): string {
		$sections = array(
			array(
				__( 'What this plugin stores', 'media-file-fixer' ),
				__( 'Media File Fixer records where media files are used on this website, whether those files are reachable, what is wrong with them, and every repair made with the plugin. This information describes your own website and its files. It contains no information about visitors: no names, email addresses, IP addresses, cookies or behaviour.', 'media-file-fixer' ),
			),
			array(
				__( 'Who is recorded', 'media-file-fixer' ),
				__( 'When a logged-in administrator repairs a file, undoes a repair or ignores an issue, the plugin records which user account did it, so the repair history can show who changed what and a repair can be undone safely. No other account information is stored.', 'media-file-fixer' ),
			),
			array(
				__( 'What leaves this website', 'media-file-fixer' ),
				__( 'Media File Fixer does not track visitors and sends nothing without an administrator’s consent. By default it contacts no other website. If an administrator turns on “Check external media URLs”, the plugin asks the websites your own content already loads media from whether those files still exist, by sending a small request directly to each file’s address. Those servers see this server’s IP address, the address of the file and a user agent naming the plugin and its version. The requests contain no information about visitors, no cookies and no login details. Private and internal network addresses are never contacted. Turning the setting off stops these requests.', 'media-file-fixer' ),
			),
			array(
				__( 'Optional installation analytics', 'media-file-fixer' ),
				__( 'Installation analytics are off by default. If an administrator turns on “Share installation analytics” in Media File Fixer → Settings, this website’s domain (host name only), a random installation ID, the Media File Fixer, WordPress and PHP versions, whether Free or Pro is installed, and activation and deactivation events are sent to the Media File Fixer server (api.mediafilefixer.com, operated by Potens Digital) once a day, to decide which versions to support and test. No e-mail address, username, password, license key, content, media or visitor information is sent, and the data is not linked to any customer account. The server sees this server’s IP address, uses it only to limit abuse and does not store it with the analytics. Only authorized members of the Media File Fixer team can see it, in an internal dashboard and in exports made for analysis. Turning the setting off stops all reporting; the record is deleted after 13 months without a check-in, or at once with “Delete analytics data”. Restricted server backups may hold deleted data for at most 12 months longer. See https://mediafilefixer.com/privacy-policy/.', 'media-file-fixer' ),
			),
			array(
				__( 'Optional deactivation feedback', 'media-file-fixer' ),
				__( 'When an administrator deactivates Media File Fixer from the Plugins screen, a form asks why. Nothing is sent unless the administrator chooses a reason and ticks a box agreeing to send it. Then the chosen reason and, for “Other”, the text typed are sent to the Media File Fixer server (api.mediafilefixer.com, operated by Potens Digital) with a random one-time number that prevents duplicates. No website address, e-mail address, username, license or visitor information is sent. The server sees this server’s IP address, uses it only to limit abuse and does not store it with the feedback. Only authorized members of the Media File Fixer team can see it, in an internal dashboard and in exports made for analysis. Feedback is kept for 12 months and then deleted; restricted server backups may hold it for at most 12 months longer. See https://mediafilefixer.com/privacy-policy/.', 'media-file-fixer' ),
			),
			array(
				__( 'How long it is kept', 'media-file-fixer' ),
				__( 'Scan results, issues and repair history are kept until you remove them. Deactivating the plugin keeps everything. Deleting the plugin removes its data only if “Delete Data on Uninstall” was switched on in its settings first; your media files are never deleted.', 'media-file-fixer' ),
			),
		);

		$content = '';

		foreach ( $sections as $section ) {
			$content .= '<h3 class="privacy-policy-tutorial">' . esc_html( $section[0] ) . '</h3>';
			$content .= '<p class="privacy-policy-tutorial">' . esc_html( $section[1] ) . '</p>';
		}

		return $content;
	}
}
