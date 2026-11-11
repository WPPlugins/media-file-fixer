<?php
/**
 * Dashboard screen.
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

<?php if ( null !== $view['onboarding'] ) : ?>
	<section class="mff-welcome" aria-labelledby="mff-welcome-title" data-mff-onboarding>
		<div class="mff-welcome__body">
			<h2 class="mff-welcome__title" id="mff-welcome-title"><?php echo esc_html( $view['onboarding']['title'] ); ?></h2>
			<p class="mff-welcome__text"><?php echo esc_html( $view['onboarding']['text'] ); ?></p>
			<ul class="mff-welcome__steps">
				<?php foreach ( $view['onboarding']['steps'] as $mff_step ) : ?>
					<li class="mff-welcome__step">
						<?php $this->icon( $mff_step['icon'], 'mff-welcome__step-icon' ); ?>
						<span class="mff-welcome__step-text">
							<span class="mff-welcome__step-title"><?php echo esc_html( $mff_step['title'] ); ?></span>
							<span class="mff-welcome__step-description"><?php echo esc_html( $mff_step['description'] ); ?></span>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
			<a class="mff-btn mff-btn--light" href="<?php echo esc_url( $view['onboarding']['url'] ); ?>" data-mff-onboarding-action>
				<?php $this->icon( 'scan' ); ?>
				<span><?php echo esc_html( $view['onboarding']['label'] ); ?></span>
			</a>
		</div>
		<img class="mff-welcome__art" src="<?php echo esc_url( $view['logo_url'] ); ?>" alt="" width="112" height="112">
	</section>
<?php endif; ?>

<?php if ( $view['show_data'] ) : ?>
	<section class="mff-card mff-health-card" aria-labelledby="mff-health-score-title" data-mff-health-score>
		<div class="mff-health-card__score">
			<span class="mff-ring mff-ring--<?php echo esc_attr( $view['health']['tone'] ); ?> mff-ring--lg" style="--mff-ring-value: <?php echo esc_attr( (string) $view['health']['percent'] ); ?>;" aria-hidden="true">
				<?php if ( ! $view['health']['has_score'] ) : ?>
					<?php $this->icon( 'gauge' ); ?>
				<?php endif; ?>
			</span>
			<div class="mff-health-card__text">
				<h2 class="mff-health-card__label" id="mff-health-score-title"><?php echo esc_html( $view['health']['label'] ); ?></h2>
				<p class="mff-health-card__value<?php echo $view['health']['has_score'] ? '' : ' is-empty'; ?>">
					<?php echo esc_html( $view['health']['score'] ); ?>
					<?php if ( $view['health']['has_score'] ) : ?>
						<span class="mff-health-card__max">/ <?php echo esc_html( $view['health']['max'] ); ?></span>
					<?php endif; ?>
				</p>
				<?php if ( $view['health']['has_score'] ) : ?>
					<span class="mff-badge mff-badge--<?php echo esc_attr( $view['health']['tone'] ); ?>"><?php echo esc_html( $view['health']['rating'] ); ?></span>
				<?php else : ?>
					<span class="mff-muted"><?php echo esc_html( $view['health']['empty_text'] ); ?></span>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( $view['health']['has_score'] ) : ?>
			<div class="mff-health-card__facts">
				<p class="mff-muted"><?php echo esc_html( $view['health']['summary'] ); ?></p>
				<ul class="mff-health-card__factors">
					<?php foreach ( $view['health']['factors'] as $mff_factor ) : ?>
						<li><?php echo esc_html( $mff_factor ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
	</section>

	<div class="mff-stats">
		<?php foreach ( $view['stats'] as $mff_stat ) : ?>
			<div class="mff-card mff-stat">
				<div class="mff-stat__main">
					<span class="mff-icon-tile mff-icon-tile--<?php echo esc_attr( $mff_stat['tone'] ); ?>"><?php $this->icon( $mff_stat['icon'] ); ?></span>
					<div class="mff-stat__text">
						<span class="mff-stat__value<?php echo '—' === $mff_stat['value'] ? ' is-empty' : ''; ?>"><?php echo esc_html( $mff_stat['value'] ); ?></span>
						<span class="mff-stat__label"><?php echo esc_html( $mff_stat['label'] ); ?></span>
					</div>
				</div>
				<div class="mff-stat__footer">
					<?php if ( '' !== $mff_stat['link_url'] ) : ?>
						<a class="mff-link" href="<?php echo esc_url( $mff_stat['link_url'] ); ?>">
							<span><?php echo esc_html( $mff_stat['link_label'] ); ?></span>
							<?php $this->icon( 'arrow-right', 'mff-icon--flip-rtl' ); ?>
						</a>
					<?php else : ?>
						<span class="mff-link is-disabled"><?php echo esc_html( $mff_stat['link_label'] ); ?></span>
					<?php endif; ?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>

	<?php if ( null !== $view['unverified'] ) : ?>
		<p class="mff-inline-notice is-info mff-dashboard-note" data-mff-unverified-note>
			<?php $this->icon( 'info' ); ?>
			<span><?php echo esc_html( $view['unverified']['text'] ); ?></span>
			<a class="mff-link" href="<?php echo esc_url( $view['unverified']['link_url'] ); ?>"><?php echo esc_html( $view['unverified']['link_label'] ); ?></a>
		</p>
	<?php endif; ?>
<?php endif; ?>

<?php if ( null !== $view['last_scan'] ) : ?>
	<section class="mff-card mff-last-scan" aria-labelledby="mff-last-scan-title">
		<div class="mff-last-scan__head">
			<span class="mff-icon-tile mff-icon-tile--info"><?php $this->icon( 'scan' ); ?></span>
			<div class="mff-last-scan__text">
				<h2 class="mff-card__title" id="mff-last-scan-title">
					<?php esc_html_e( 'Latest scan', 'media-file-fixer' ); ?>
					<span class="mff-badge mff-badge--<?php echo esc_attr( $view['last_scan']['tone'] ); ?>"><?php echo esc_html( $view['last_scan']['status_label'] ); ?></span>
				</h2>
				<p class="mff-muted">
					<?php if ( $view['last_scan']['is_active'] ) : ?>
						<?php echo esc_html( trim( $view['last_scan']['stage_label'] . ( null === $view['last_scan']['percent'] ? '' : ' · ' . $view['last_scan']['percent'] ) ) ); ?>
					<?php else : ?>
						<?php echo esc_html( $view['last_scan']['started'] ); ?>
					<?php endif; ?>
					<?php if ( $view['last_scan']['partial'] ) : ?>
						· <?php esc_html_e( 'Results are incomplete.', 'media-file-fixer' ); ?>
					<?php endif; ?>
				</p>
			</div>
			<a class="mff-btn mff-btn--secondary mff-last-scan__link" href="<?php echo esc_url( $view['last_scan']['link_url'] ); ?>">
				<span><?php echo esc_html( $view['last_scan']['link_label'] ); ?></span>
				<?php $this->icon( 'arrow-right', 'mff-icon--flip-rtl' ); ?>
			</a>
		</div>
		<dl class="mff-scan-counters mff-last-scan__counts">
			<?php foreach ( $view['last_scan']['counts'] as $mff_count ) : ?>
				<div class="mff-scan-counters__item">
					<dt><?php echo esc_html( $mff_count['label'] ); ?></dt>
					<dd><?php echo esc_html( $mff_count['value'] ); ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>
	</section>
<?php endif; ?>

<?php if ( $view['show_data'] ) : ?>
	<div class="mff-dashboard-grid">
		<section class="mff-card mff-panel" aria-labelledby="mff-critical-title" data-mff-critical>
			<header class="mff-card__header">
				<h2 class="mff-card__title" id="mff-critical-title">
					<?php echo esc_html( $view['critical']['title'] ); ?>
					<?php if ( $view['critical']['total'] > 0 ) : ?>
						<span class="mff-badge mff-badge--danger"><?php echo esc_html( $view['critical']['count'] ); ?></span>
					<?php endif; ?>
				</h2>
			</header>

			<?php if ( empty( $view['critical']['rows'] ) ) : ?>
				<div class="mff-card__body">
					<?php $this->render( 'partials/empty-state', $view['critical']['empty'] ); ?>
				</div>
			<?php else : ?>
				<ul class="mff-mini-list">
					<?php foreach ( $view['critical']['rows'] as $mff_issue ) : ?>
						<li class="mff-mini-list__item">
							<a class="mff-mini-list__link" href="<?php echo esc_url( $mff_issue['url'] ); ?>">
								<span class="mff-icon-tile mff-icon-tile--danger"><?php $this->icon( 'broken' ); ?></span>
								<span class="mff-mini-list__text">
									<span class="mff-mini-list__title"><?php echo esc_html( $mff_issue['filename'] ); ?></span>
									<span class="mff-mini-list__meta"><?php echo esc_html( $mff_issue['label'] ); ?></span>
								</span>
								<?php $this->icon( 'arrow-right', 'mff-icon--flip-rtl' ); ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
				<footer class="mff-panel__footer">
					<a class="mff-link" href="<?php echo esc_url( $view['critical']['link_url'] ); ?>">
						<span><?php echo esc_html( $view['critical']['link_label'] ); ?></span>
						<?php $this->icon( 'arrow-right', 'mff-icon--flip-rtl' ); ?>
					</a>
				</footer>
			<?php endif; ?>
		</section>

		<section class="mff-card mff-panel" aria-labelledby="mff-recent-repairs-title" data-mff-recent-repairs>
			<header class="mff-card__header">
				<h2 class="mff-card__title" id="mff-recent-repairs-title"><?php echo esc_html( $view['repairs']['title'] ); ?></h2>
			</header>

			<?php if ( empty( $view['repairs']['rows'] ) ) : ?>
				<div class="mff-card__body">
					<?php $this->render( 'partials/empty-state', $view['repairs']['empty'] ); ?>
				</div>
			<?php else : ?>
				<ul class="mff-mini-list">
					<?php foreach ( $view['repairs']['rows'] as $mff_repair ) : ?>
						<li class="mff-mini-list__item">
							<a class="mff-mini-list__link" href="<?php echo esc_url( $mff_repair['url'] ); ?>">
								<span class="mff-icon-tile mff-icon-tile--info"><?php $this->icon( 'wrench' ); ?></span>
								<span class="mff-mini-list__text">
									<span class="mff-mini-list__title"><?php echo esc_html( $mff_repair['action'] ); ?></span>
									<span class="mff-mini-list__meta"><?php echo esc_html( $mff_repair['filename'] ); ?> · <?php echo esc_html( $mff_repair['date'] ); ?></span>
								</span>
								<span class="mff-badge mff-badge--<?php echo esc_attr( $mff_repair['tone'] ); ?>"><?php echo esc_html( $mff_repair['status'] ); ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
				<footer class="mff-panel__footer">
					<a class="mff-link" href="<?php echo esc_url( $view['repairs']['link_url'] ); ?>">
						<span><?php echo esc_html( $view['repairs']['link_label'] ); ?></span>
						<?php $this->icon( 'arrow-right', 'mff-icon--flip-rtl' ); ?>
					</a>
				</footer>
			<?php endif; ?>
		</section>
	</div>
<?php endif; ?>

<section class="mff-card" aria-labelledby="mff-quick-actions-title">
	<header class="mff-card__header">
		<h2 class="mff-card__title" id="mff-quick-actions-title"><?php esc_html_e( 'Quick Actions', 'media-file-fixer' ); ?></h2>
	</header>
	<ul class="mff-action-list mff-action-list--grid">
		<?php foreach ( $view['quick_actions'] as $mff_action ) : ?>
			<li>
				<a class="mff-action" href="<?php echo esc_url( $mff_action['url'] ); ?>">
					<span class="mff-icon-tile mff-icon-tile--<?php echo esc_attr( $mff_action['tone'] ); ?>"><?php $this->icon( $mff_action['icon'] ); ?></span>
					<span class="mff-action__text">
						<span class="mff-action__title"><?php echo esc_html( $mff_action['title'] ); ?></span>
						<span class="mff-action__description"><?php echo esc_html( $mff_action['description'] ); ?></span>
					</span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
