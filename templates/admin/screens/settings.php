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
