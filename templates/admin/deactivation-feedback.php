<?php
/**
 * The optional deactivation feedback modal, printed hidden in the Plugins screen's footer.
 *
 * Two action buttons only: Cancel (keeps the plugin active) and Deactivate (follows WordPress's own
 * Deactivate link, sending feedback first only when a reason is chosen and consent is ticked).
 *
 * @package MediaFileFixer
 *
 * @var array<string, string> $reasons Reason key => label.
 * @var string                $logo    Logo URL.
 */

use MediaFileFixer\Feedback\DeactivationFeedback;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside DeactivationFeedback::render(), so every variable here is local to that method.
?>
<div class="mff-feedback" id="mff-feedback" hidden
	data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
	data-action="<?php echo esc_attr( DeactivationFeedback::ACTION ); ?>"
	data-nonce="<?php echo esc_attr( wp_create_nonce( DeactivationFeedback::ACTION ) ); ?>"
	data-plugin="<?php echo esc_attr( MEDIA_FILE_FIXER_BASENAME ); ?>"
	data-max="<?php echo esc_attr( (string) DeactivationFeedback::MAX_DETAILS ); ?>"
	data-msg-empty="<?php esc_attr_e( 'Please tell us why, or untick the consent box below to deactivate without sending feedback.', 'media-file-fixer' ); ?>"
	data-msg-long="<?php esc_attr_e( 'Please keep your reason to 1,000 characters or fewer.', 'media-file-fixer' ); ?>"
	data-msg-busy="<?php esc_attr_e( 'Deactivating…', 'media-file-fixer' ); ?>">
	<div class="mff-feedback__backdrop" data-mff-feedback-cancel></div>
	<div class="mff-feedback__dialog" role="dialog" aria-modal="true" aria-labelledby="mff-feedback-title" aria-describedby="mff-feedback-desc">
		<form class="mff-feedback__form" novalidate>
			<div class="mff-feedback__header">
				<img class="mff-feedback__logo" src="<?php echo esc_url( $logo ); ?>" width="152" height="36" alt="<?php esc_attr_e( 'Media File Fixer', 'media-file-fixer' ); ?>">
				<button type="button" class="mff-feedback__close" data-mff-feedback-cancel aria-label="<?php esc_attr_e( 'Close and keep Media File Fixer active', 'media-file-fixer' ); ?>">
					<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M18 6 6 18M6 6l12 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
				</button>
			</div>

			<h2 class="mff-feedback__title" id="mff-feedback-title"><?php esc_html_e( 'Quick Feedback', 'media-file-fixer' ); ?></h2>
			<p class="mff-feedback__desc" id="mff-feedback-desc"><?php esc_html_e( "We're sorry to see you go. Please let us know why you're deactivating Media File Fixer. Your feedback helps us improve.", 'media-file-fixer' ); ?></p>

			<fieldset class="mff-feedback__reasons">
				<legend class="screen-reader-text"><?php esc_html_e( 'Why are you deactivating Media File Fixer? (optional)', 'media-file-fixer' ); ?></legend>
				<?php foreach ( $reasons as $key => $label ) : ?>
					<label class="mff-feedback__reason">
						<input type="radio" name="mff_feedback_reason" value="<?php echo esc_attr( $key ); ?>"<?php echo 'other' === $key ? ' aria-controls="mff-feedback-other"' : ''; ?>>
						<span><?php echo esc_html( $label ); ?></span>
					</label>
					<?php if ( 'other' === $key ) : ?>
						<div class="mff-feedback__other" id="mff-feedback-other" hidden>
							<label class="mff-feedback__label" for="mff-feedback-details">
								<?php esc_html_e( 'Please tell us why.', 'media-file-fixer' ); ?>
								<span class="mff-feedback__required"><?php esc_html_e( '(required to send feedback)', 'media-file-fixer' ); ?></span>
							</label>
							<textarea class="mff-feedback__textarea" id="mff-feedback-details" rows="3" maxlength="<?php echo esc_attr( (string) DeactivationFeedback::MAX_DETAILS ); ?>" aria-describedby="mff-feedback-details-help mff-feedback-details-error" placeholder="<?php esc_attr_e( 'Share your reason for deactivating Media File Fixer...', 'media-file-fixer' ); ?>"></textarea>
							<p class="mff-feedback__help" id="mff-feedback-details-help">
								<span><?php esc_html_e( 'Please do not include passwords, license keys or personal information.', 'media-file-fixer' ); ?></span>
								<span class="mff-feedback__count" data-mff-feedback-count aria-hidden="true">0 / 1000</span>
							</p>
							<p class="mff-feedback__error" id="mff-feedback-details-error" hidden></p>
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
			</fieldset>

			<div class="mff-feedback__consent">
				<label class="mff-feedback__check">
					<input type="checkbox" id="mff-feedback-consent">
					<span><?php esc_html_e( 'I agree to send my selected reason and any feedback I enter to Media File Fixer to help improve the plugin.', 'media-file-fixer' ); ?></span>
				</label>
				<p class="mff-feedback__note">
					<?php esc_html_e( 'Feedback is optional. It is sent to the Media File Fixer server only if you tick this box; otherwise Deactivate simply deactivates the plugin and sends nothing.', 'media-file-fixer' ); ?>
					<a href="<?php echo esc_url( DeactivationFeedback::PRIVACY_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy Policy', 'media-file-fixer' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'media-file-fixer' ); ?></span></a>
				</p>
			</div>

			<p class="mff-feedback__status" role="status" aria-live="polite"></p>

			<div class="mff-feedback__actions">
				<button type="button" class="mff-feedback__btn mff-feedback__btn--secondary" data-mff-feedback-cancel><?php esc_html_e( 'Cancel', 'media-file-fixer' ); ?></button>
				<button type="submit" class="mff-feedback__btn mff-feedback__btn--primary"><?php esc_html_e( 'Deactivate', 'media-file-fixer' ); ?></button>
			</div>
		</form>
	</div>
</div>
