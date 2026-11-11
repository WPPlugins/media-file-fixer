<?php
/**
 * Scan screen: start form, live progress and finished-scan results.
 *
 * Every state is rendered here (hidden when not current) so all text stays translatable in PHP;
 * assets/js/scan.js switches states and fills in live numbers from the REST API.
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

/**
 * Whether an element limited to some values (space-separated) is hidden for the current value.
 *
 * @param string $values Space-separated values the element is shown for.
 * @param string $value  Current value.
 * @return bool
 */
$mff_hidden = static function ( string $values, string $value ): bool {
	return ! in_array( $value, explode( ' ', $values ), true );
};

$this->render( 'partials/page-header', $view );
?>
<div
	class="mff-scan"
	data-mff-scan
	data-phase="<?php echo esc_attr( $view['phase'] ); ?>"
	data-status="<?php echo esc_attr( $view['status'] ); ?>"
	data-scan="<?php echo esc_attr( $view['scan_json'] ); ?>"
	data-title-idle="<?php echo esc_attr( $view['titles']['idle'] ); ?>"
	data-title-active="<?php echo esc_attr( $view['titles']['active'] ); ?>"
	data-subtitle-idle="<?php echo esc_attr( $view['titles']['idle_sub'] ); ?>"
	data-subtitle-active="<?php echo esc_attr( $view['titles']['act_sub'] ); ?>"
	data-confirm-cancel="<?php echo esc_attr( $view['confirm_cancel'] ); ?>"
	data-select-source="<?php echo esc_attr( $view['select_a_source'] ); ?>"
>
	<div class="mff-scan__notice" data-mff-scan-notice hidden>
		<p class="mff-inline-notice" data-mff-scan-notice-text role="alert"></p>
		<button type="button" class="mff-btn mff-btn--secondary mff-btn--sm" data-mff-scan-action="retry" hidden>
			<?php $this->icon( 'refresh' ); ?>
			<span><?php esc_html_e( 'Try again', 'media-file-fixer' ); ?></span>
		</button>
	</div>

	<noscript>
		<p class="mff-inline-notice is-error"><?php esc_html_e( 'Scanning needs JavaScript. Please enable JavaScript to start or follow a scan.', 'media-file-fixer' ); ?></p>
	</noscript>

	<section class="mff-scan__panel" data-mff-panel="active" aria-labelledby="mff-scan-progress-title"<?php echo $mff_hidden( 'active', $view['phase'] ) ? ' hidden' : ''; ?>>
		<div class="mff-card mff-scan-progress">
			<header class="mff-scan-progress__header">
				<h2 class="mff-card__title" id="mff-scan-progress-title" tabindex="-1" data-mff-focus="active"><?php esc_html_e( 'Scan progress', 'media-file-fixer' ); ?></h2>
				<span class="mff-badge mff-badge--info" data-mff-status-badge data-mff-field="status_label"><?php echo esc_html( $view['status_label'] ); ?></span>
			</header>

			<div class="mff-progress">
				<div class="mff-progress__row">
					<div
						class="mff-progress__track<?php echo null === $view['percent'] ? ' is-indeterminate' : ''; ?>"
						role="progressbar"
						data-mff-progressbar
						aria-labelledby="mff-scan-progress-title"
						aria-valuemin="0"
						aria-valuemax="100"
						<?php if ( null !== $view['percent'] ) : ?>
							aria-valuenow="<?php echo esc_attr( (string) $view['percent'] ); ?>"
						<?php endif; ?>
						aria-valuetext="<?php echo esc_attr( null === $view['percent'] ? $view['stage_label'] : $view['percent'] . '% — ' . $view['stage_label'] ); ?>"
					>
						<span class="mff-progress__bar" data-mff-progress-bar style="width: <?php echo esc_attr( (string) (int) $view['percent'] ); ?>%;"></span>
					</div>
					<span class="mff-progress__value" data-mff-field="percent_text" aria-hidden="true"><?php echo esc_html( null === $view['percent'] ? '' : number_format_i18n( $view['percent'] ) . '%' ); ?></span>
				</div>
				<p class="mff-progress__status">
					<span data-mff-field="stage_label"><?php echo esc_html( $view['stage_label'] ); ?></span>
					<span class="mff-scan__busy" data-mff-busy-note hidden><?php esc_html_e( 'Another open tab or a background task is processing this scan.', 'media-file-fixer' ); ?></span>
				</p>
				<p class="mff-scan__paused-note" data-mff-status-when="paused"<?php echo $mff_hidden( 'paused', $view['status'] ) ? ' hidden' : ''; ?>>
					<?php esc_html_e( 'Scan paused. Progress is saved; resume whenever you are ready.', 'media-file-fixer' ); ?>
				</p>
			</div>

			<dl class="mff-scan-counters">
				<div class="mff-scan-counters__item">
					<dt><?php esc_html_e( 'Items checked', 'media-file-fixer' ); ?></dt>
					<dd>
						<span data-mff-field="items_processed"><?php echo esc_html( $view['counters']['items_processed'] ); ?></span>
						<span class="mff-scan-counters__of">
							<?php
							/* translators: %s: Total number of items planned for the scan. */
							printf( esc_html__( 'of %s', 'media-file-fixer' ), '<span data-mff-field="items_total">' . esc_html( $view['counters']['items_total'] ) . '</span>' );
							?>
						</span>
					</dd>
				</div>
				<div class="mff-scan-counters__item">
					<dt><?php esc_html_e( 'References found', 'media-file-fixer' ); ?></dt>
					<dd data-mff-field="references_found"><?php echo esc_html( $view['counters']['references_found'] ); ?></dd>
				</div>
				<div class="mff-scan-counters__item">
					<dt><?php esc_html_e( 'Media files found', 'media-file-fixer' ); ?></dt>
					<dd data-mff-field="resources_found"><?php echo esc_html( $view['counters']['resources_found'] ); ?></dd>
				</div>
				<div class="mff-scan-counters__item">
					<dt><?php esc_html_e( 'Issues found', 'media-file-fixer' ); ?></dt>
					<dd data-mff-field="issues_found"><?php echo esc_html( $view['counters']['issues_found'] ); ?></dd>
				</div>
			</dl>

			<div class="mff-scan-progress__actions">
				<button type="button" class="mff-btn mff-btn--secondary" data-mff-scan-action="pause"<?php echo empty( $view['scan_actions']['pause'] ) ? ' hidden' : ''; ?>>
					<?php $this->icon( 'pause' ); ?>
					<span><?php esc_html_e( 'Pause', 'media-file-fixer' ); ?></span>
				</button>
				<button type="button" class="mff-btn mff-btn--primary" data-mff-scan-action="resume"<?php echo empty( $view['scan_actions']['resume'] ) ? ' hidden' : ''; ?>>
					<?php $this->icon( 'play' ); ?>
					<span><?php esc_html_e( 'Resume', 'media-file-fixer' ); ?></span>
				</button>
				<button type="button" class="mff-btn mff-btn--ghost-danger" data-mff-scan-action="cancel"<?php echo empty( $view['scan_actions']['cancel'] ) ? ' hidden' : ''; ?>>
					<?php $this->icon( 'stop' ); ?>
					<span><?php esc_html_e( 'Cancel Scan', 'media-file-fixer' ); ?></span>
				</button>
			</div>
		</div>

		<ul class="mff-card mff-stage-list" data-mff-stages aria-label="<?php esc_attr_e( 'Scan stages', 'media-file-fixer' ); ?>">
			<?php foreach ( $view['stages'] as $mff_stage ) : ?>
				<li class="mff-stage" data-key="<?php echo esc_attr( $mff_stage['key'] ); ?>" data-state="<?php echo esc_attr( $mff_stage['state'] ); ?>">
					<?php foreach ( $view['stage_states'] as $mff_state => $mff_icon ) : ?>
						<span class="mff-stage__state mff-stage__state--<?php echo esc_attr( $mff_state ); ?>"><?php $this->icon( $mff_icon, 'mff-stage__icon' ); ?></span>
					<?php endforeach; ?>
					<span class="mff-stage__label" data-mff-stage-label><?php echo esc_html( $mff_stage['label'] ); ?></span>
					<span class="mff-stage__progress" data-mff-stage-progress><?php echo esc_html( $mff_stage['progress'] ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>

		<template data-mff-stage-template>
			<li class="mff-stage" data-key="" data-state="pending">
				<?php foreach ( $view['stage_states'] as $mff_state => $mff_icon ) : ?>
					<span class="mff-stage__state mff-stage__state--<?php echo esc_attr( $mff_state ); ?>"><?php $this->icon( $mff_icon, 'mff-stage__icon' ); ?></span>
				<?php endforeach; ?>
				<span class="mff-stage__label" data-mff-stage-label></span>
				<span class="mff-stage__progress" data-mff-stage-progress></span>
			</li>
		</template>

		<div class="mff-callout mff-callout--info">
			<?php $this->icon( 'info', 'mff-callout__icon' ); ?>
			<div class="mff-callout__text">
				<?php foreach ( $view['progress_note'] as $mff_line ) : ?>
					<p><?php echo esc_html( $mff_line ); ?></p>
				<?php endforeach; ?>
			</div>
		</div>
	</section>

	<section class="mff-scan__panel" data-mff-panel="finished" aria-labelledby="mff-scan-result-title"<?php echo $mff_hidden( 'finished', $view['phase'] ) ? ' hidden' : ''; ?>>
		<div class="mff-card mff-scan-result" data-status="<?php echo esc_attr( $view['status'] ); ?>">
			<div class="mff-scan-result__head">
				<span class="mff-icon-tile mff-icon-tile--success mff-icon-tile--lg" data-mff-status-when="completed"<?php echo $mff_hidden( 'completed', $view['status'] ) ? ' hidden' : ''; ?>><?php $this->icon( 'check-circle' ); ?></span>
				<span class="mff-icon-tile mff-icon-tile--neutral mff-icon-tile--lg" data-mff-status-when="cancelled"<?php echo $mff_hidden( 'cancelled', $view['status'] ) ? ' hidden' : ''; ?>><?php $this->icon( 'stop' ); ?></span>
				<span class="mff-icon-tile mff-icon-tile--danger mff-icon-tile--lg" data-mff-status-when="failed"<?php echo $mff_hidden( 'failed', $view['status'] ) ? ' hidden' : ''; ?>><?php $this->icon( 'alert-triangle' ); ?></span>

				<div class="mff-scan-result__text">
					<h2 class="mff-card__title" id="mff-scan-result-title" tabindex="-1" data-mff-focus="finished">
						<span data-mff-status-when="completed"<?php echo $mff_hidden( 'completed', $view['status'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'Scan complete', 'media-file-fixer' ); ?></span>
						<span data-mff-status-when="cancelled"<?php echo $mff_hidden( 'cancelled', $view['status'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'Scan cancelled', 'media-file-fixer' ); ?></span>
						<span data-mff-status-when="failed"<?php echo $mff_hidden( 'failed', $view['status'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'Scan failed', 'media-file-fixer' ); ?></span>
					</h2>
					<p class="mff-muted" data-mff-status-when="completed"<?php echo $mff_hidden( 'completed', $view['status'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'Media File Fixer found and checked the media used across the selected content.', 'media-file-fixer' ); ?></p>
					<p class="mff-muted" data-mff-status-when="cancelled"<?php echo $mff_hidden( 'cancelled', $view['status'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'The scan was stopped before it finished. Results so far are kept, but they are incomplete; media that was not checked keeps its previous status.', 'media-file-fixer' ); ?></p>
					<p class="mff-muted" data-mff-status-when="failed"<?php echo $mff_hidden( 'failed', $view['status'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'The scan stopped because of a problem. Media found so far is kept, but these results are incomplete. Start a new scan to try again.', 'media-file-fixer' ); ?></p>
				</div>
			</div>

			<p class="mff-inline-notice is-error mff-scan-result__error" data-mff-status-when="failed"<?php echo $mff_hidden( 'failed', $view['status'] ) ? ' hidden' : ''; ?>>
				<?php esc_html_e( 'Error:', 'media-file-fixer' ); ?>
				<span data-mff-field="last_error"><?php echo esc_html( $view['last_error'] ); ?></span>
			</p>

			<dl class="mff-scan-counters mff-scan-counters--result">
				<div class="mff-scan-counters__item">
					<dt><?php esc_html_e( 'Items checked', 'media-file-fixer' ); ?></dt>
					<dd data-mff-field="items_processed"><?php echo esc_html( $view['counters']['items_processed'] ); ?></dd>
				</div>
				<div class="mff-scan-counters__item">
					<dt><?php esc_html_e( 'References found', 'media-file-fixer' ); ?></dt>
					<dd data-mff-field="references_found"><?php echo esc_html( $view['counters']['references_found'] ); ?></dd>
				</div>
				<div class="mff-scan-counters__item">
					<dt><?php esc_html_e( 'Media files found', 'media-file-fixer' ); ?></dt>
					<dd data-mff-field="resources_found"><?php echo esc_html( $view['counters']['resources_found'] ); ?></dd>
				</div>
				<div class="mff-scan-counters__item">
					<dt><?php esc_html_e( 'Issues found', 'media-file-fixer' ); ?></dt>
					<dd data-mff-field="issues_found"><?php echo esc_html( $view['counters']['issues_found'] ); ?></dd>
				</div>
				<div class="mff-scan-counters__item">
					<dt><?php esc_html_e( 'Duration', 'media-file-fixer' ); ?></dt>
					<dd data-mff-field="duration"><?php echo esc_html( $view['duration'] ); ?></dd>
				</div>
			</dl>

			<div class="mff-scan-health" aria-label="<?php esc_attr_e( 'Media health of the checked files', 'media-file-fixer' ); ?>" role="group">
				<ul class="mff-scan-health__list">
					<?php foreach ( $view['health'] as $mff_health ) : ?>
						<li class="mff-scan-health__item">
							<span class="mff-badge mff-badge--<?php echo esc_attr( $mff_health['tone'] ); ?>" data-mff-health="<?php echo esc_attr( $mff_health['key'] ); ?>"><?php echo esc_html( $mff_health['value'] ); ?></span>
							<span><?php echo esc_html( $mff_health['label'] ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
			<p class="mff-muted" data-mff-external-off<?php echo $view['external_off'] ? '' : ' hidden'; ?>>
				<?php esc_html_e( 'External files were not checked, and no request was sent to the websites hosting them.', 'media-file-fixer' ); ?>
				<a class="mff-link" href="<?php echo esc_url( $view['settings_url'] ); ?>"><?php esc_html_e( 'Turn on “Check external media URLs” in Settings to check them.', 'media-file-fixer' ); ?></a>
			</p>

			<details class="mff-scan-skipped" data-mff-errors<?php echo ! $view['has_errors'] ? ' hidden' : ''; ?>>
				<summary>
					<?php
					/* translators: %s: Number of content items that could not be scanned. */
					printf( esc_html__( 'Items skipped: %s', 'media-file-fixer' ), '<span data-mff-field="errors">' . esc_html( $view['counters']['errors'] ) . '</span>' );
					?>
				</summary>
				<ul class="mff-scan-skipped__list" data-mff-error-samples>
					<?php foreach ( $view['error_samples'] as $mff_sample ) : ?>
						<li><strong><?php echo esc_html( $mff_sample['object'] ); ?></strong> — <?php echo esc_html( $mff_sample['label'] ); ?></li>
					<?php endforeach; ?>
				</ul>
			</details>

			<div class="mff-callout mff-callout--info" data-mff-status-when="completed" data-mff-no-issues<?php echo $mff_hidden( 'completed', $view['status'] ) || $view['issues_found'] > 0 ? ' hidden' : ''; ?>>
				<?php $this->icon( 'check-circle', 'mff-callout__icon' ); ?>
				<p class="mff-callout__text"><?php esc_html_e( 'No problems were found in the media that was checked.', 'media-file-fixer' ); ?></p>
			</div>

			<div class="mff-scan-result__actions">
				<a class="mff-btn mff-btn--primary" href="<?php echo esc_url( $view['issues_url'] ); ?>" data-mff-issues-link<?php echo 0 === $view['issues_found'] ? ' hidden' : ''; ?>>
					<?php $this->icon( 'alert-triangle' ); ?>
					<span><?php esc_html_e( 'Review Issues', 'media-file-fixer' ); ?></span>
				</a>
				<a class="mff-btn mff-btn--secondary" href="<?php echo esc_url( $view['dashboard_url'] ); ?>" data-mff-dashboard-link>
					<?php $this->icon( 'gauge' ); ?>
					<span><?php esc_html_e( 'View Dashboard', 'media-file-fixer' ); ?></span>
				</a>
				<button type="button" class="mff-btn mff-btn--<?php echo esc_attr( $view['restart_variant'] ); ?>" data-mff-scan-action="restart"<?php echo empty( $view['scan_actions']['restart'] ) ? ' hidden' : ''; ?>>
					<?php $this->icon( 'refresh' ); ?>
					<span><?php esc_html_e( 'Scan Again', 'media-file-fixer' ); ?></span>
				</button>
				<button type="button" class="mff-btn mff-btn--secondary" data-mff-show-start>
					<?php $this->icon( 'sliders' ); ?>
					<span><?php esc_html_e( 'Change what to scan', 'media-file-fixer' ); ?></span>
				</button>
			</div>
		</div>
	</section>

	<section class="mff-card mff-scan-start mff-scan__panel" data-mff-panel="none" data-mff-panel-reveal="finished" aria-labelledby="mff-scan-start-title"<?php echo $mff_hidden( 'none', $view['phase'] ) ? ' hidden' : ''; ?>>
		<form data-mff-scan-form novalidate>
			<div class="mff-scan-start__intro">
				<span class="mff-icon-tile mff-icon-tile--info mff-icon-tile--lg"><?php $this->icon( 'scan' ); ?></span>
				<div>
					<h2 class="mff-card__title" id="mff-scan-start-title" tabindex="-1" data-mff-focus="none">
						<span data-mff-phase-when="none"<?php echo $mff_hidden( 'none', $view['phase'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'Ready to check your media', 'media-file-fixer' ); ?></span>
						<span data-mff-phase-when="finished"<?php echo $mff_hidden( 'finished', $view['phase'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'Start a new scan', 'media-file-fixer' ); ?></span>
					</h2>
					<p class="mff-muted"><?php esc_html_e( 'Media File Fixer looks through your content and Media Library, records every place media is used, and checks whether each file works. A scan never changes your content or files.', 'media-file-fixer' ); ?></p>
				</div>
			</div>

			<fieldset class="mff-sources" data-mff-sources>
				<legend class="mff-sources__legend"><?php esc_html_e( 'What to scan', 'media-file-fixer' ); ?></legend>
				<div class="mff-sources__grid">
					<?php foreach ( $view['sources'] as $mff_source ) : ?>
						<label class="mff-source">
							<input class="mff-checkbox" type="checkbox" name="sources[]" value="<?php echo esc_attr( $mff_source['id'] ); ?>" <?php checked( $mff_source['checked'] ); ?>>
							<span class="mff-source__icon"><?php $this->icon( $mff_source['icon'] ); ?></span>
							<span class="mff-source__text">
								<span class="mff-source__label"><?php echo esc_html( $mff_source['label'] ); ?></span>
								<span class="mff-source__description"><?php echo esc_html( $mff_source['description'] ); ?></span>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
			</fieldset>

			<div class="mff-scan-start__footer">
				<button type="submit" class="mff-btn mff-btn--primary" data-mff-scan-start>
					<?php $this->icon( 'scan' ); ?>
					<span data-mff-phase-when="none"<?php echo $mff_hidden( 'none', $view['phase'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'Start First Scan', 'media-file-fixer' ); ?></span>
					<span data-mff-phase-when="finished"<?php echo $mff_hidden( 'finished', $view['phase'] ) ? ' hidden' : ''; ?>><?php esc_html_e( 'Start Scan', 'media-file-fixer' ); ?></span>
				</button>
			</div>
		</form>
	</section>
</div>
