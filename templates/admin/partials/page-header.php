<?php
/**
 * Page header: title, subtitle and primary actions.
 *
 * Expects: title, subtitle, optional actions[] (label, url, icon, variant).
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
<header class="mff-page-header">
	<div class="mff-page-header__text">
		<h1 class="mff-title"><?php echo esc_html( $view['title'] ); ?></h1>
		<?php if ( ! empty( $view['subtitle'] ) ) : ?>
			<p class="mff-subtitle"><?php echo esc_html( $view['subtitle'] ); ?></p>
		<?php endif; ?>
	</div>

	<?php if ( ! empty( $view['actions'] ) ) : ?>
		<div class="mff-page-header__actions">
			<?php foreach ( $view['actions'] as $mff_action ) : ?>
				<a class="mff-btn mff-btn--<?php echo esc_attr( $mff_action['variant'] ); ?>" href="<?php echo esc_url( $mff_action['url'] ); ?>">
					<?php $this->icon( $mff_action['icon'] ); ?>
					<span><?php echo esc_html( $mff_action['label'] ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</header>
