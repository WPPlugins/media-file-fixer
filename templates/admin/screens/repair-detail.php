<?php
/**
 * Repair detail screen.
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
<a class="mff-back-link" href="<?php echo esc_url( $view['back_url'] ); ?>">
	<?php $this->icon( 'arrow-left', 'mff-icon--flip-rtl' ); ?>
	<span><?php echo esc_html( $view['back_label'] ); ?></span>
</a>

<?php if ( ! $view['found'] ) : ?>
	<h1 class="screen-reader-text"><?php echo esc_html( $view['not_found']['title'] ); ?></h1>
	<section class="mff-card">
		<?php $this->render( 'partials/empty-state', $view['not_found'] ); ?>
	</section>
	<?php
	return;
endif;
?>

<header class="mff-page-header">
	<div class="mff-page-header__text">
		<h1 class="mff-title"><?php echo esc_html( $view['title'] ); ?></h1>
		<p class="mff-subtitle"><?php echo esc_html( $view['subtitle'] ); ?></p>
	</div>
	<div class="mff-page-header__actions">
		<span class="mff-badge mff-badge--<?php echo esc_attr( $view['repair']['tone'] ); ?>" data-mff-repair-status><?php echo esc_html( $view['repair']['status'] ); ?></span>
	</div>
</header>

<div class="mff-card mff-issue-meta">
	<dl class="mff-details">
		<?php foreach ( $view['meta'] as $mff_meta ) : ?>
			<div class="mff-details__row">
				<dt><?php echo esc_html( $mff_meta['label'] ); ?></dt>
				<dd data-mff-repair-meta="<?php echo esc_attr( $mff_meta['key'] ); ?>"><?php echo esc_html( $mff_meta['value'] ); ?></dd>
			</div>
		<?php endforeach; ?>
		<?php if ( '' !== $view['issue']['label'] ) : ?>
			<div class="mff-details__row">
				<dt><?php esc_html_e( 'Issue', 'media-file-fixer' ); ?></dt>
				<dd><a href="<?php echo esc_url( $view['issue']['url'] ); ?>"><?php echo esc_html( $view['issue']['label'] ); ?></a></dd>
			</div>
			<?php if ( '' !== $view['issue']['outcome'] ) : ?>
				<div class="mff-details__row">
					<dt><?php esc_html_e( 'Issue outcome', 'media-file-fixer' ); ?></dt>
					<dd><span class="mff-badge mff-badge--<?php echo esc_attr( $view['issue']['tone'] ); ?>"><?php echo esc_html( $view['issue']['outcome'] ); ?></span></dd>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</dl>
</div>

<section class="mff-card mff-repair-changes" aria-labelledby="mff-repair-changes-title">
	<h2 class="mff-card__title" id="mff-repair-changes-title"><?php echo esc_html( $view['changes_title'] ); ?></h2>

	<?php if ( empty( $view['changes'] ) ) : ?>
		<p class="mff-muted"><?php esc_html_e( 'This repair recorded no individual changes.', 'media-file-fixer' ); ?></p>
	<?php else : ?>
		<?php foreach ( $view['changes'] as $mff_change ) : ?>
			<div class="mff-change">
				<p class="mff-change__location">
					<span class="mff-strong"><?php echo esc_html( $mff_change['location'] ); ?></span>
					<span class="mff-badge mff-badge--neutral"><?php echo esc_html( $mff_change['status'] ); ?></span>
				</p>
				<div class="mff-change__values">
					<div class="mff-change__value">
						<span class="mff-field-label"><?php echo esc_html( $view['before_label'] ); ?></span>
						<code class="mff-change__code"><?php echo esc_html( '' === $mff_change['before'] ? $view['empty_value'] : $mff_change['before'] ); ?></code>
					</div>
					<div class="mff-change__value">
						<span class="mff-field-label"><?php echo esc_html( $view['after_label'] ); ?></span>
						<code class="mff-change__code"><?php echo esc_html( '' === $mff_change['after'] ? $view['empty_value'] : $mff_change['after'] ); ?></code>
					</div>
				</div>
				<?php if ( '' !== $mff_change['error'] ) : ?>
					<p class="mff-muted"><?php echo esc_html( $mff_change['error'] ); ?></p>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	<?php endif; ?>
</section>

<section class="mff-card mff-repair mff-rollback" data-mff-rollback="<?php echo esc_attr( (string) $view['repair_id'] ); ?>" aria-labelledby="mff-rollback-title">
	<div class="mff-repair__head">
		<span class="mff-icon-tile mff-icon-tile--info"><?php $this->icon( 'refresh' ); ?></span>
		<div>
			<h2 class="mff-insight__title" id="mff-rollback-title"><?php echo esc_html( $view['undo']['title'] ); ?></h2>
			<p class="mff-muted"><?php echo esc_html( $view['undo']['show'] ? $view['undo']['intro'] : $view['undo']['unsupported'] ); ?></p>
		</div>
	</div>

	<?php if ( $view['undo']['show'] ) : ?>
		<?php if ( ! $view['undo']['possible'] ) : ?>
			<p class="mff-inline-notice mff-inline-notice--warning" data-mff-rollback-blocked><?php echo esc_html( $view['undo']['reason'] ); ?></p>
		<?php else : ?>
			<div class="mff-repair__form">
				<div class="mff-repair__actions">
					<button type="button" class="mff-btn mff-btn--primary" data-mff-rollback-preview>
						<?php $this->icon( 'search' ); ?>
						<span><?php echo esc_html( $view['undo']['preview_label'] ); ?></span>
					</button>
				</div>
			</div>

			<div class="mff-repair__plan" data-mff-rollback-plan hidden>
				<h3 class="mff-repair__subtitle"><?php esc_html_e( 'What undoing this does', 'media-file-fixer' ); ?></h3>
				<ol class="mff-repair__list" data-mff-rollback-steps></ol>

				<h3 class="mff-repair__subtitle"><?php esc_html_e( 'What it never touches', 'media-file-fixer' ); ?></h3>
				<ul class="mff-repair__list mff-repair__list--safe" data-mff-rollback-safeguards></ul>

				<div class="mff-repair__confirm">
					<p class="mff-strong"><?php echo esc_html( $view['undo']['confirm'] ); ?></p>
					<div class="mff-repair__actions">
						<button type="button" class="mff-btn mff-btn--primary" data-mff-rollback-run><?php echo esc_html( $view['undo']['run_label'] ); ?></button>
						<button type="button" class="mff-btn mff-btn--secondary" data-mff-rollback-cancel><?php echo esc_html( $view['undo']['cancel'] ); ?></button>
					</div>
				</div>
			</div>
		<?php endif; ?>

		<p class="mff-inline-notice" data-mff-rollback-notice role="status" aria-live="polite" hidden></p>
	<?php endif; ?>
</section>
