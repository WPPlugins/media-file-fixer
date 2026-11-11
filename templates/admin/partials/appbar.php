<?php
/**
 * Branded app bar: logo, compact horizontal sub-navigation, help and upgrade links.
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

$mff_home_url = '';

foreach ( $view['navigation'] as $mff_item ) {
	if ( 'dashboard' === $mff_item['id'] ) {
		$mff_home_url = $mff_item['url'];
	}
}
?>
<header class="mff-appbar">
	<a class="mff-appbar__brand" href="<?php echo esc_url( $mff_home_url ); ?>">
		<img class="mff-appbar__logo" src="<?php echo esc_url( $view['logo_url'] ); ?>" alt="<?php echo esc_attr( $view['product'] ); ?>" width="169" height="40">
	</a>

	<nav class="mff-appnav" aria-label="<?php esc_attr_e( 'Media File Fixer sections', 'media-file-fixer' ); ?>">
		<ul class="mff-appnav__list">
			<?php foreach ( $view['navigation'] as $mff_item ) : ?>
				<li class="mff-appnav__item">
					<?php if ( 'available' === $mff_item['state'] ) : ?>
						<a
							class="mff-appnav__link<?php echo $mff_item['active'] ? ' is-active' : ''; ?>"
							href="<?php echo esc_url( $mff_item['url'] ); ?>"
							<?php echo $mff_item['active'] ? 'aria-current="page"' : ''; ?>
						>
							<?php $this->icon( $mff_item['icon'] ); ?>
							<span><?php echo esc_html( $mff_item['label'] ); ?></span>
						</a>
					<?php else : ?>
						<span class="mff-appnav__link is-disabled" aria-disabled="true">
							<?php $this->icon( $mff_item['icon'] ); ?>
							<span><?php echo esc_html( $mff_item['label'] ); ?></span>
							<span class="mff-appnav__soon"><?php esc_html_e( 'Soon', 'media-file-fixer' ); ?></span>
						</span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</nav>

	<div class="mff-appbar__actions">
		<a class="mff-appbar__help" href="<?php echo esc_url( $view['support_url'] ); ?>" target="_blank" rel="noopener noreferrer">
			<?php $this->icon( 'help' ); ?>
			<span class="mff-appbar__help-label"><?php esc_html_e( 'Help', 'media-file-fixer' ); ?></span>
			<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'media-file-fixer' ); ?></span>
		</a>
		<?php if ( $view['upgrade_enabled'] ) : ?>
			<a class="mff-btn mff-btn--pro mff-btn--sm" href="<?php echo esc_url( $view['pricing_url'] ); ?>" target="_blank" rel="noopener noreferrer">
				<?php $this->icon( 'crown' ); ?>
				<span><?php esc_html_e( 'Upgrade to Pro', 'media-file-fixer' ); ?></span>
				<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'media-file-fixer' ); ?></span>
			</a>
		<?php endif; ?>
	</div>
</header>
