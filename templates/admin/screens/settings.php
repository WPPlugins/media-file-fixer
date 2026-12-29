<?php
/**
 * Settings screen.
 *
 * @package MediaFileFixer
 *
 * @var \MediaFileFixer\Admin\ViewRenderer $this
 * @var array<string, mixed>               $view
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Templates are included inside ViewRenderer::render(), so every variable here is local to that
// method and never reaches the global scope. The project ruleset says the same in phpcs.xml.dist;
// this repeats it inline so tools that use their own ruleset (WordPress.org's Plugin Check) agree.

$this->render( 'partials/page-header', $view );
?>
<noscript>
	<div class="notice notice-warning inline"><p><?php esc_html_e( 'Saving settings requires JavaScript.', 'media-file-fixer' ); ?></p></div>
</noscript>

<form class="mff-settings" data-mff-settings-form novalidate>
	<nav class="mff-subnav" aria-label="<?php esc_attr_e( 'Settings sections', 'media-file-fixer' ); ?>">
		<ul class="mff-subnav__list">
			<?php foreach ( $view['sections'] as $mff_index => $mff_section ) : ?>
				<li>
					<a
						class="mff-subnav__link<?php echo 0 === $mff_index ? ' is-active' : ''; ?>"
						href="#mff-settings-<?php echo esc_attr( $mff_section['id'] ); ?>"
						data-mff-section-link="mff-settings-<?php echo esc_attr( $mff_section['id'] ); ?>"
						<?php echo 0 === $mff_index ? 'aria-current="true"' : ''; ?>
					>
						<?php $this->icon( $mff_section['icon'] ); ?>
						<span><?php echo esc_html( $mff_section['label'] ); ?></span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	</nav>

	<div class="mff-settings__panels">
		<?php foreach ( $view['sections'] as $mff_section ) : ?>
			<section class="mff-card mff-settings__panel" id="mff-settings-<?php echo esc_attr( $mff_section['id'] ); ?>" data-mff-section aria-labelledby="mff-settings-<?php echo esc_attr( $mff_section['id'] ); ?>-title">
				<h2 class="mff-card__title" id="mff-settings-<?php echo esc_attr( $mff_section['id'] ); ?>-title"><?php echo esc_html( $mff_section['title'] ); ?></h2>

				<?php if ( ! empty( $mff_section['intro'] ) ) : ?>
					<div class="mff-settings__intro">
						<p><?php echo esc_html( $mff_section['intro'] ); ?></p>
						<p class="mff-settings__intro-heading"><?php esc_html_e( 'What is shared, only after you turn this on:', 'media-file-fixer' ); ?></p>
						<ul class="mff-settings__list">
							<?php foreach ( $mff_section['collected'] as $mff_item ) : ?>
								<li><?php echo esc_html( $mff_item ); ?></li>
							<?php endforeach; ?>
						</ul>
						<p><?php echo esc_html( $mff_section['not_collected'] ); ?></p>
						<p>
							<?php esc_html_e( 'The data is used only by the Media File Fixer team to improve the plugin, and is never sold or published.', 'media-file-fixer' ); ?>
							<a class="mff-link" href="<?php echo esc_url( $mff_section['privacy_url'] ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'Privacy Policy', 'media-file-fixer' ); ?>
								<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'media-file-fixer' ); ?></span>
							</a>
						</p>
					</div>
				<?php endif; ?>

				<?php foreach ( $mff_section['fields'] as $mff_field ) : ?>
					<?php
					$mff_field_id = 'mff-setting-' . $mff_field['id'];
					$mff_help_id  = $mff_field_id . '-help';
					?>
					<div class="mff-setting<?php echo 0 === strpos( $mff_field['type'], 'pro-' ) ? ' mff-setting--pro' : ''; ?>">
						<div class="mff-setting__label">
							<label for="<?php echo esc_attr( $mff_field_id ); ?>"><?php echo esc_html( $mff_field['label'] ); ?></label>
							<?php if ( 0 === strpos( $mff_field['type'], 'pro-' ) ) : ?>
								<span class="mff-badge mff-badge--pro"><?php esc_html_e( 'Pro', 'media-file-fixer' ); ?></span>
							<?php endif; ?>
						</div>

						<div class="mff-setting__control">
							<?php if ( 'toggle' === $mff_field['type'] ) : ?>
								<span class="mff-toggle">
									<input
										class="mff-toggle__input"
										type="checkbox"
										role="switch"
										id="<?php echo esc_attr( $mff_field_id ); ?>"
										name="<?php echo esc_attr( $mff_field['id'] ); ?>"
										aria-describedby="<?php echo esc_attr( $mff_help_id ); ?>"
										<?php checked( $mff_field['checked'] ); ?>
									>
									<span class="mff-toggle__track" aria-hidden="true"><span class="mff-toggle__thumb"></span></span>
								</span>
							<?php elseif ( 'pro-toggle' === $mff_field['type'] ) : ?>
								<span class="mff-toggle">
									<input class="mff-toggle__input" type="checkbox" role="switch" id="<?php echo esc_attr( $mff_field_id ); ?>" aria-describedby="<?php echo esc_attr( $mff_help_id ); ?>" disabled>
									<span class="mff-toggle__track" aria-hidden="true"><span class="mff-toggle__thumb"></span></span>
								</span>
							<?php elseif ( 'pro-select' === $mff_field['type'] ) : ?>
								<select class="mff-select" id="<?php echo esc_attr( $mff_field_id ); ?>" aria-describedby="<?php echo esc_attr( $mff_help_id ); ?>" disabled>
									<option><?php echo esc_html( $mff_field['value_label'] ); ?></option>
								</select>
							<?php endif; ?>

							<p class="mff-help<?php echo ! empty( $mff_field['caution'] ) ? ' mff-help--caution' : ''; ?>" id="<?php echo esc_attr( $mff_help_id ); ?>">
								<?php echo esc_html( $mff_field['description'] ); ?>
								<?php if ( 0 === strpos( $mff_field['type'], 'pro-' ) ) : ?>
									<a class="mff-link" href="<?php echo esc_url( $view['pricing_url'] ); ?>" target="_blank" rel="noopener noreferrer">
										<?php esc_html_e( 'Learn about Pro', 'media-file-fixer' ); ?>
										<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'media-file-fixer' ); ?></span>
									</a>
								<?php endif; ?>
							</p>
						</div>
					</div>
				<?php endforeach; ?>

				<?php if ( isset( $mff_section['status'] ) ) : ?>
					<div class="mff-settings__record" data-mff-analytics>
						<p class="mff-help"><?php echo esc_html( $mff_section['withdrawal'] ); ?></p>
						<?php if ( $mff_section['status']['has_record'] ) : ?>
							<p class="mff-help" data-mff-analytics-state>
								<?php
								echo esc_html(
									$mff_section['status']['last_success'] > 0
										/* translators: %s: date and time */
										? sprintf( __( 'Installation analytics from this site are on record. Last sent: %s.', 'media-file-fixer' ), wp_date( get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' ), $mff_section['status']['last_success'] ) )
										: __( 'Installation analytics from this site are on record.', 'media-file-fixer' )
								);
								?>
							</p>
							<button type="button" class="mff-btn mff-btn--secondary" data-mff-analytics-delete>
								<?php $this->icon( 'x' ); ?>
								<span><?php esc_html_e( 'Delete analytics data', 'media-file-fixer' ); ?></span>
							</button>
						<?php else : ?>
							<p class="mff-help" data-mff-analytics-state><?php esc_html_e( 'No installation analytics from this site are on record.', 'media-file-fixer' ); ?></p>
						<?php endif; ?>
						<p class="mff-inline-notice" data-mff-analytics-status role="status" aria-live="polite" hidden></p>
					</div>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>

		<div class="mff-settings__footer">
			<p class="mff-inline-notice" data-mff-settings-status role="status" aria-live="polite" hidden></p>
			<button type="submit" class="mff-btn mff-btn--primary" data-mff-settings-save>
				<?php $this->icon( 'check' ); ?>
				<span><?php echo esc_html( $view['save_label'] ); ?></span>
			</button>
		</div>
	</div>
</form>
