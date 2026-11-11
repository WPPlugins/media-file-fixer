<?php
/**
 * Empty state.
 *
 * Expects: icon, title, text, optional action_label + action_url.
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
<div class="mff-empty-state">
	<span class="mff-icon-tile mff-icon-tile--info mff-icon-tile--lg"><?php $this->icon( $view['icon'] ); ?></span>
	<h2 class="mff-empty-state__title"><?php echo esc_html( $view['title'] ); ?></h2>
	<p class="mff-empty-state__text"><?php echo esc_html( $view['text'] ); ?></p>
	<?php if ( ! empty( $view['action_url'] ) ) : ?>
		<a class="mff-btn mff-btn--secondary" href="<?php echo esc_url( $view['action_url'] ); ?>">
			<?php echo esc_html( $view['action_label'] ); ?>
		</a>
	<?php endif; ?>
</div>
