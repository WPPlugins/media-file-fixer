<?php
/**
 * App shell: branded app bar with sub-navigation + screen content.
 *
 * Primary navigation is the native WordPress admin menu (CLAUDE.md ADR-021); this layout adds
 * only a light, compact in-page bar — never a second full-height sidebar.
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
?>
<div class="wrap mff-wrap">
	<div class="mff-app" data-mff-screen="<?php echo esc_attr( $view['screen_id'] ); ?>">
		<?php $this->render( 'partials/appbar', $view ); ?>
		<div class="mff-main" id="mff-main">
			<hr class="wp-header-end">
			<div class="mff-content">
				<?php if ( '' !== $view['database_error'] ) : ?>
					<div class="mff-callout mff-callout--danger" role="alert">
						<?php $this->icon( 'alert-triangle', 'mff-callout__icon' ); ?>
						<p class="mff-callout__text"><?php echo esc_html( $view['database_error'] ); ?></p>
					</div>
				<?php endif; ?>
				<?php $this->render( $view['content'], $view['content_view'] ); ?>
			</div>
		</div>
	</div>
</div>
