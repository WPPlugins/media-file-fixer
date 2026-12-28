<?php
/**
 * The optional feedback form shown when Media File Fixer is deactivated from the Plugins screen.
 *
 * @package MediaFileFixer
 */

namespace MediaFileFixer\Feedback;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the modal on the Plugins screen and relays a consented submission.
 *
 * The modal is progressive enhancement over WordPress's own Deactivate link: without JavaScript,
 * from a bulk action, from WP-CLI or from anywhere else the plugin deactivates exactly as before and
 * this class does nothing. The link's URL, its nonce and WordPress's permission checks are left
 * untouched; the modal only decides whether to send feedback before following it.
 *
 * Nothing is sent unless the person chose a reason and ticked the consent box, and the browser's
 * request comes here (capability and nonce checked) rather than to a third party.
 */
final class DeactivationFeedback {

	/** The admin-ajax action and nonce action. */
	const ACTION = 'media_file_fixer_deactivation_feedback';

	/** Script and style handle. */
	const HANDLE = 'media-file-fixer-deactivation-feedback';

	/** The longest "Other" explanation accepted, in characters. */
	const MAX_DETAILS = 1000;

	/** The published privacy policy (verified 200 before use). */
	const PRIVACY_URL = 'https://mediafilefixer.com/privacy-policy/';

	/** How long a submission token is remembered, so a repeated click sends nothing new. */
	const DUPLICATE_WINDOW = 600;

	/**
	 * Sender.
	 *
	 * @var FeedbackClient
	 */
	private $client;

	/**
	 * Whether the modal's assets were enqueued on this request.
	 *
	 * @var bool
	 */
	private $enqueued = false;

	/**
	 * Constructor.
	 *
	 * @param FeedbackClient $client Sender.
	 */
	public function __construct( FeedbackClient $client ) {
		$this->client = $client;
	}

	/**
	 * Hooks. Admin requests only.
	 */
	public function register_hooks(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		// `admin_footer` runs before footer scripts print (admin_footer-{page} runs after them), so the
		// markup exists when the script looks for it. render() prints only where enqueue() ran.
		add_action( 'admin_footer', array( $this, 'render' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * The reasons, in the order shown. Keys are stable and match the API's.
	 *
	 * @return array<string, string>
	 */
	public static function reasons(): array {
		return array(
			'no_longer_needed' => __( 'I no longer need the plugin.', 'media-file-fixer' ),
			'found_better'     => __( 'I found a better plugin.', 'media-file-fixer' ),
			'not_working'      => __( "The plugin isn't working as expected.", 'media-file-fixer' ),
			'slowing_site'     => __( 'The plugin is slowing down my website.', 'media-file-fixer' ),
			'missing_feature'  => __( 'A feature I need is missing.', 'media-file-fixer' ),
			'difficult'        => __( 'The plugin is difficult to use.', 'media-file-fixer' ),
			'temporary'        => __( "I'm temporarily deactivating the plugin.", 'media-file-fixer' ),
			'other'            => __( 'Other.', 'media-file-fixer' ),
		);
	}

	/**
	 * Whether the current person may deactivate this plugin, which is who the modal is for.
	 */
	private function allowed(): bool {
		return current_user_can( 'deactivate_plugin', MEDIA_FILE_FIXER_BASENAME );
	}

	/**
	 * Loads the modal's script and style on the Plugins screen only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue( $hook_suffix ): void {
		if ( 'plugins.php' !== $hook_suffix || ! $this->allowed() ) {
			return;
		}

		wp_enqueue_style( self::HANDLE, MEDIA_FILE_FIXER_URL . 'assets/css/deactivation-feedback.css', array(), MEDIA_FILE_FIXER_VERSION );
		wp_enqueue_script( self::HANDLE, MEDIA_FILE_FIXER_URL . 'assets/js/deactivation-feedback.js', array(), MEDIA_FILE_FIXER_VERSION, true );
		$this->enqueued = true;
	}

	/**
	 * Prints the (hidden) modal in the Plugins screen's footer.
	 */
	public function render(): void {
		if ( ! $this->enqueued ) {
			return;
		}

		$reasons = self::reasons();
		$logo    = MEDIA_FILE_FIXER_URL . 'assets/images/logo-horizontal.png';
		include MEDIA_FILE_FIXER_PATH . 'templates/admin/deactivation-feedback.php';
	}

	/**
	 * Relays one consented submission. Always answers JSON; the browser deactivates regardless.
	 */
	public function handle(): void {
		if ( false === check_ajax_referer( self::ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'code' => 'expired' ), 403 );
		}

		if ( ! $this->allowed() ) {
			wp_send_json_error( array( 'code' => 'forbidden' ), 403 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked above with check_ajax_referer().
		$reason     = isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : '';
		$consent    = isset( $_POST['consent'] ) ? sanitize_key( wp_unslash( $_POST['consent'] ) ) : '';
		$submission = isset( $_POST['submission'] ) ? sanitize_key( wp_unslash( $_POST['submission'] ) ) : '';
		$raw        = isset( $_POST['details'] ) ? sanitize_textarea_field( wp_unslash( $_POST['details'] ) ) : null;
		// phpcs:enable

		if ( '1' !== $consent ) {
			// Without consent nothing is sent, whatever else the request says.
			wp_send_json_success( array( 'sent' => false ) );
		}

		if ( ! array_key_exists( $reason, self::reasons() ) || 1 !== preg_match( '/^[a-f0-9]{32}$/', $submission ) ) {
			wp_send_json_error( array( 'code' => 'invalid' ), 400 );
		}

		$details = null;

		if ( 'other' === $reason ) {
			$details = self::clean_details( (string) $raw );

			if ( null === $details ) {
				wp_send_json_error( array( 'code' => 'details' ), 400 );
			}
		}

		$key = 'mff_feedback_' . $submission;

		if ( false !== get_transient( $key ) ) {
			wp_send_json_success( array( 'sent' => false ) );
		}

		set_transient( $key, 1, self::DUPLICATE_WINDOW );

		wp_send_json_success( array( 'sent' => $this->client->send( $reason, $details, $submission ) ) );
	}

	/**
	 * The "Other" explanation, or null when nothing usable is left: no markup, no control
	 * characters other than tab and newline, trimmed, 1–1000 characters.
	 *
	 * @param string $details What was typed, already through sanitize_textarea_field().
	 */
	public static function clean_details( string $details ): ?string {
		$details = wp_check_invalid_utf8( $details );
		$details = (string) preg_replace( '/[^\P{C}\t\n]/u', '', str_replace( array( "\r\n", "\r" ), "\n", $details ) );
		$details = trim( $details );

		if ( '' === $details || mb_strlen( $details, 'UTF-8' ) > self::MAX_DETAILS ) {
			return null;
		}

		return $details;
	}
}
