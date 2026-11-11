<?php
/**
 * Issue detail screen.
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

<section class="mff-issue-hero">
	<span class="mff-issue-hero__preview mff-thumb--<?php echo esc_attr( $view['media_type'] ); ?><?php echo '' === $view['preview_url'] ? '' : ' has-image'; ?>">
	<?php if ( '' === $view['preview_url'] ) : ?>
		<?php $this->icon( $view['icon'] ); ?>
	<?php else : ?>
		<img class="mff-issue-hero__image" src="<?php echo esc_url( $view['preview_url'] ); ?>" alt="" loading="lazy" decoding="async">
	<?php endif; ?>
</span>

	<div class="mff-issue-hero__body">
		<h1 class="mff-title mff-title--file"><?php echo esc_html( $view['filename'] ); ?></h1>
		<span class="mff-badge mff-badge--<?php echo esc_attr( $view['tone'] ); ?>">
			<?php $this->icon( 'broken', 'mff-badge__icon' ); ?>
			<?php echo esc_html( $view['issue_label'] ); ?>
		</span>
		<span class="mff-badge mff-badge--<?php echo esc_attr( $view['status_badge']['tone'] ); ?>" data-mff-issue-status><?php echo esc_html( $view['status_badge']['label'] ); ?></span>
		<span class="mff-badge mff-badge--<?php echo esc_attr( $view['severity_badge']['tone'] ); ?>"><?php echo esc_html( $view['severity_badge']['label'] ); ?></span>

		<label class="mff-field-label" for="mff-issue-url"><?php esc_html_e( 'File URL', 'media-file-fixer' ); ?></label>
		<div class="mff-copy-field">
			<input class="mff-input" id="mff-issue-url" type="text" readonly value="<?php echo esc_attr( $view['url'] ); ?>">
			<button type="button" class="mff-icon-btn" data-mff-copy="mff-issue-url">
				<?php $this->icon( 'copy' ); ?>
				<span class="screen-reader-text"><?php esc_html_e( 'Copy file URL', 'media-file-fixer' ); ?></span>
			</button>
		</div>
	</div>

	<div class="mff-issue-hero__actions" data-mff-issue="<?php echo esc_attr( (string) $view['issue_id'] ); ?>">
		<button type="button" class="mff-btn mff-btn--primary" data-mff-issue-action="recheck"<?php echo empty( $view['issue_actions']['recheck'] ) ? ' hidden' : ''; ?>>
			<?php $this->icon( 'refresh' ); ?>
			<span><?php esc_html_e( 'Recheck', 'media-file-fixer' ); ?></span>
		</button>
		<button type="button" class="mff-btn mff-btn--secondary" data-mff-issue-action="ignore"<?php echo empty( $view['issue_actions']['ignore'] ) ? ' hidden' : ''; ?>>
			<?php $this->icon( 'x' ); ?>
			<span><?php esc_html_e( 'Ignore', 'media-file-fixer' ); ?></span>
		</button>
		<button type="button" class="mff-btn mff-btn--secondary" data-mff-issue-action="restore"<?php echo empty( $view['issue_actions']['restore'] ) ? ' hidden' : ''; ?>>
			<?php $this->icon( 'refresh' ); ?>
			<span><?php esc_html_e( 'Restore', 'media-file-fixer' ); ?></span>
		</button>
		<p class="mff-inline-notice mff-issue-hero__notice" data-mff-issue-notice role="status" aria-live="polite" hidden></p>
		<p class="mff-issue-hero__hint"><?php esc_html_e( 'Rechecking looks at the file again. It never changes your content or files.', 'media-file-fixer' ); ?></p>
	</div>
</section>

<div class="mff-card mff-issue-meta">
	<dl class="mff-details">
		<?php foreach ( $view['meta'] as $mff_meta ) : ?>
			<div class="mff-details__row">
				<dt><?php echo esc_html( $mff_meta['label'] ); ?></dt>
				<dd><?php echo esc_html( $mff_meta['value'] ); ?></dd>
			</div>
		<?php endforeach; ?>
	</dl>
</div>

<div class="mff-meta-cards">
	<div class="mff-card mff-meta">
		<span class="mff-icon-tile mff-icon-tile--info mff-meta__number" aria-hidden="true" data-mff-usage-count><?php echo esc_html( $view['usage_count'] ); ?></span>
		<span class="mff-meta__text">
			<span class="mff-meta__value" data-mff-usage-count><?php echo esc_html( $view['usage_count'] ); ?></span>
			<span class="mff-meta__label"><?php esc_html_e( 'Total Locations', 'media-file-fixer' ); ?></span>
		</span>
	</div>
	<div class="mff-card mff-meta">
		<span class="mff-icon-tile mff-icon-tile--info"><?php $this->icon( $view['icon'] ); ?></span>
		<span class="mff-meta__text">
			<span class="mff-meta__value"><?php echo esc_html( $view['type_label'] ); ?></span>
			<span class="mff-meta__label"><?php esc_html_e( 'File Type', 'media-file-fixer' ); ?></span>
		</span>
	</div>
	<div class="mff-card mff-meta">
		<span class="mff-icon-tile mff-icon-tile--info"><?php $this->icon( 'calendar' ); ?></span>
		<span class="mff-meta__text">
			<span class="mff-meta__value"><?php echo esc_html( '' === $view['detected'] ? '—' : $view['detected'] ); ?></span>
			<span class="mff-meta__label"><?php esc_html_e( 'Detected', 'media-file-fixer' ); ?></span>
		</span>
	</div>
</div>

<div class="mff-insights">
	<section class="mff-card mff-insight" aria-labelledby="mff-root-cause-title">
		<span class="mff-icon-tile mff-icon-tile--danger"><?php $this->icon( 'alert-triangle' ); ?></span>
		<div class="mff-insight__body">
			<h2 class="mff-insight__title" id="mff-root-cause-title"><?php esc_html_e( 'Root Cause', 'media-file-fixer' ); ?></h2>
			<p class="mff-insight__text"><?php echo esc_html( $view['root_cause'] ); ?></p>
			<?php if ( '' !== $view['cause_text'] ) : ?>
				<p class="mff-insight__text mff-insight__evidence"><?php echo esc_html( $view['cause_text'] ); ?></p>
			<?php endif; ?>
		</div>
	</section>

	<section class="mff-card mff-insight" aria-labelledby="mff-suggested-fix-title">
		<span class="mff-icon-tile mff-icon-tile--success"><?php $this->icon( 'lightbulb' ); ?></span>
		<div class="mff-insight__body">
			<h2 class="mff-insight__title" id="mff-suggested-fix-title"><?php esc_html_e( 'Suggested Fix', 'media-file-fixer' ); ?></h2>
			<p class="mff-insight__text"><?php echo esc_html( $view['suggestion_text'] ); ?></p>

		</div>
	</section>
</div>

<?php if ( $view['repair']['show'] ) : ?>
	<section class="mff-card mff-repair" data-mff-repair="<?php echo esc_attr( (string) $view['issue_id'] ); ?>" aria-labelledby="mff-repair-title">
		<div class="mff-repair__head">
			<span class="mff-icon-tile mff-icon-tile--info"><?php $this->icon( 'wrench' ); ?></span>
			<div>
				<h2 class="mff-insight__title" id="mff-repair-title"><?php echo esc_html( $view['repair']['title'] ); ?></h2>
				<p class="mff-muted"><?php echo esc_html( $view['repair']['intro'] ); ?></p>
			</div>
		</div>

		<div class="mff-repair__choices" data-mff-repair-choices>
			<?php
			$mff_groups = array(
				array(
					'title'   => $view['repair']['recommended_title'],
					'actions' => $view['repair']['recommended'],
				),
				array(
					'title'   => $view['repair']['alternatives_title'],
					'actions' => $view['repair']['alternatives'],
				),
			);
			?>
			<?php foreach ( $mff_groups as $mff_group ) : ?>
				<?php if ( empty( $mff_group['actions'] ) ) : ?>
					<?php continue; ?>
				<?php endif; ?>
				<fieldset class="mff-repair__group">
					<legend class="mff-repair__group-title"><?php echo esc_html( $mff_group['title'] ); ?></legend>
					<?php foreach ( $mff_group['actions'] as $mff_action ) : ?>
						<label class="mff-repair__choice<?php echo $mff_action['recommended'] ? ' mff-repair__choice--recommended' : ''; ?>">
							<input
								type="radio"
								name="mff-repair-action"
								value="<?php echo esc_attr( $mff_action['action'] ); ?>"
								data-mff-repair-needs="<?php echo esc_attr( $mff_action['needs'] ); ?>"
								data-mff-repair-needs-location="<?php echo $mff_action['location'] ? '1' : '0'; ?>"
								<?php checked( $mff_action['recommended'] ); ?>
							>
							<span class="mff-repair__choice-text">
								<span class="mff-repair__choice-title">
									<span class="mff-strong"><?php echo esc_html( $mff_action['title'] ); ?></span>
									<?php if ( $mff_action['recommended'] ) : ?>
										<span class="mff-badge mff-badge--info"><?php echo esc_html( $view['repair']['recommended_badge'] ); ?></span>
									<?php endif; ?>
								</span>
								<span class="mff-muted"><?php echo esc_html( $mff_action['description'] ); ?></span>
							</span>
						</label>
					<?php endforeach; ?>
				</fieldset>
			<?php endforeach; ?>
		</div>

		<?php
		// The repair selected on load is the recommended one, so the fields it needs (and only those)
		// are already open before any JavaScript runs.
		$mff_first          = $view['repair']['recommended'][0] ?? array();
		$mff_needs          = (string) ( $mff_first['needs'] ?? 'none' );
		$mff_needs_location = ! empty( $mff_first['location'] );
		$mff_locations      = $view['repair']['locations'];
		$mff_many           = count( $mff_locations ) > 1;
		?>
		<div class="mff-repair__form" data-mff-repair-form>
			<?php if ( ! empty( $mff_locations ) ) : ?>
				<?php
				// Rebuilt by JavaScript after every repair: the place that was just repaired is no longer
				// one of the places this file is used, so it must stop being offered.
				?>
				<div
					class="mff-repair__field"
					data-mff-repair-location-field
					data-mff-location-label="<?php echo esc_attr( $view['repair']['location_label'] ); ?>"
					data-mff-location-single="<?php echo esc_attr( $view['repair']['location_single'] ); ?>"
					<?php echo $mff_needs_location ? '' : 'hidden'; ?>
				>
					<?php
					// Repair All Locations: only offered when the file really is used in more than one
					// place. Choosing "one location only" reveals the picker below.
					?>
					<div class="mff-repair__scope" data-mff-repair-scope<?php echo $mff_many ? '' : ' hidden'; ?>>
						<span class="mff-field-label"><?php echo esc_html( $view['repair']['all']['title'] ); ?></span>
						<p class="mff-muted" data-mff-repair-scope-summary><?php echo esc_html( $view['repair']['all']['summary'] ); ?></p>
						<label class="mff-repair__scope-choice">
							<input type="radio" name="mff-repair-scope" value="all" data-mff-repair-scope-all checked>
							<span class="mff-strong" data-mff-repair-scope-all-label><?php echo esc_html( $view['repair']['all']['label'] ); ?></span>
						</label>
						<label class="mff-repair__scope-choice">
							<input type="radio" name="mff-repair-scope" value="one">
							<span data-mff-repair-scope-one-label><?php echo esc_html( $view['repair']['all']['one'] ); ?></span>
						</label>
					</div>

					<span class="mff-field-label" id="mff-repair-location-label" data-mff-repair-location-label<?php echo $mff_many ? ' hidden' : ''; ?>>
						<?php echo esc_html( $mff_many ? $view['repair']['location_label'] : $view['repair']['location_single'] ); ?>
					</span>
					<div data-mff-repair-location-control<?php echo $mff_many ? ' hidden' : ''; ?>>
						<?php if ( $mff_many ) : ?>
							<select class="mff-select" aria-labelledby="mff-repair-location-label" data-mff-repair-location>
								<?php foreach ( $mff_locations as $mff_location ) : ?>
									<option value="<?php echo esc_attr( (string) $mff_location['id'] ); ?>"><?php echo esc_html( $mff_location['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php else : ?>
							<p class="mff-repair__location"><?php echo esc_html( $mff_locations[0]['label'] ); ?></p>
							<input type="hidden" data-mff-repair-location value="<?php echo esc_attr( (string) $mff_locations[0]['id'] ); ?>">
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>

			<div class="mff-repair__field" data-mff-repair-input="library" <?php echo 'library' === $mff_needs ? '' : 'hidden'; ?>>
				<?php if ( $view['repair']['suggestions_shown'] ) : ?>
					<?php
					// Suggestions only ever pre-fill the choice. Using one goes to the same preview a
					// hand-picked file goes to, and nothing changes until the repair is confirmed.
					?>
					<div class="mff-candidates" data-mff-candidates>
						<span class="mff-field-label" id="mff-candidates-title"><?php echo esc_html( $view['repair']['suggestions_title'] ); ?></span>
						<?php if ( empty( $view['repair']['suggestions'] ) ) : ?>
							<p class="mff-candidates__empty" data-mff-candidates-empty>
								<span class="mff-strong"><?php echo esc_html( $view['repair']['suggestions_empty'] ); ?></span>
								<span class="mff-muted"><?php echo esc_html( $view['repair']['suggestions_help'] ); ?></span>
							</p>
						<?php else : ?>
							<p class="mff-muted mff-candidates__intro"><?php echo esc_html( $view['repair']['suggestions_intro'] ); ?></p>
							<ul class="mff-candidates__list" aria-labelledby="mff-candidates-title">
								<?php foreach ( $view['repair']['suggestions'] as $mff_suggestion ) : ?>
									<li class="mff-candidate" data-mff-candidate="<?php echo esc_attr( (string) $mff_suggestion['attachment_id'] ); ?>">
										<span class="mff-candidate__thumb">
											<?php if ( '' !== $mff_suggestion['thumbnail'] ) : ?>
												<img src="<?php echo esc_url( $mff_suggestion['thumbnail'] ); ?>" alt="" width="56" height="56" loading="lazy">
											<?php else : ?>
												<?php $this->icon( $mff_suggestion['icon'] ); ?>
											<?php endif; ?>
										</span>
										<span class="mff-candidate__body">
											<span class="mff-candidate__name">
												<span class="mff-strong"><?php echo esc_html( $mff_suggestion['file_name'] ); ?></span>
												<span class="mff-badge mff-badge--<?php echo esc_attr( $mff_suggestion['tone'] ); ?>"><?php echo esc_html( $mff_suggestion['label'] ); ?></span>
											</span>
											<?php if ( '' !== $mff_suggestion['facts'] ) : ?>
												<span class="mff-candidate__facts"><?php echo esc_html( $mff_suggestion['facts'] ); ?></span>
											<?php endif; ?>
											<span class="mff-candidate__why"><?php echo esc_html( $mff_suggestion['reasons'] ); ?></span>
										</span>
										<button
											type="button"
											class="mff-btn mff-btn--secondary mff-btn--sm mff-candidate__use"
											data-mff-candidate-use
											data-mff-attachment="<?php echo esc_attr( (string) $mff_suggestion['attachment_id'] ); ?>"
											data-mff-file-name="<?php echo esc_attr( $mff_suggestion['file_name'] ); ?>"
											aria-label="<?php echo esc_attr( $mff_suggestion['use_aria'] ); ?>"
											aria-pressed="false"
										><?php echo esc_html( $view['repair']['use_label'] ); ?></button>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<span class="mff-field-label"><?php echo esc_html( $view['repair']['media_label'] ); ?></span>
				<div class="mff-repair__pick">
					<button type="button" class="mff-btn mff-btn--secondary" data-mff-repair-pick data-mff-media-title="<?php echo esc_attr( $view['repair']['media_title'] ); ?>" data-mff-media-button="<?php echo esc_attr( $view['repair']['media_button'] ); ?>">
						<?php $this->icon( 'image' ); ?>
						<span><?php echo esc_html( $view['repair']['picker_label'] ); ?></span>
					</button>
					<span class="mff-muted" data-mff-repair-chosen></span>
				</div>
			</div>

			<label class="mff-repair__field" data-mff-repair-input="url" <?php echo 'url' === $mff_needs ? '' : 'hidden'; ?>>
				<span class="mff-field-label"><?php echo esc_html( $view['repair']['url_label'] ); ?></span>
				<input class="mff-input" type="url" inputmode="url" data-mff-repair-url placeholder="<?php echo esc_attr( $view['url'] ); ?>">
			</label>

			<div class="mff-repair__actions">
				<button type="button" class="mff-btn mff-btn--primary" data-mff-repair-preview>
					<?php $this->icon( 'search' ); ?>
					<span><?php echo esc_html( $view['repair']['preview_label'] ); ?></span>
				</button>
			</div>
		</div>

		<div class="mff-repair__plan" data-mff-repair-plan hidden>
			<h3 class="mff-repair__subtitle"><?php esc_html_e( 'What this repair does', 'media-file-fixer' ); ?></h3>
			<ol class="mff-repair__list" data-mff-repair-steps></ol>

			<h3 class="mff-repair__subtitle"><?php esc_html_e( 'What it never touches', 'media-file-fixer' ); ?></h3>
			<ul class="mff-repair__list mff-repair__list--safe" data-mff-repair-safeguards></ul>

			<div class="mff-repair__confirm" data-mff-repair-confirm>
				<p class="mff-strong"><?php echo esc_html( $view['repair']['confirm'] ); ?></p>
				<div class="mff-repair__actions">
					<button type="button" class="mff-btn mff-btn--primary" data-mff-repair-run><?php echo esc_html( $view['repair']['run_label'] ); ?></button>
					<button type="button" class="mff-btn mff-btn--secondary" data-mff-repair-cancel><?php echo esc_html( $view['repair']['cancel'] ); ?></button>
				</div>
			</div>
		</div>

		<p class="mff-inline-notice" data-mff-repair-notice role="status" aria-live="polite" hidden></p>
	</section>
<?php endif; ?>

<section class="mff-card mff-repair-history" data-mff-repair-history<?php echo empty( $view['repair_history'] ) ? ' hidden' : ''; ?> aria-labelledby="mff-repair-history-title">
	<h2 class="mff-card__title" id="mff-repair-history-title"><?php esc_html_e( 'Repair history', 'media-file-fixer' ); ?></h2>
	<div class="mff-table-card mff-table-card--wide">
		<table class="mff-table mff-table--compact">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'When', 'media-file-fixer' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Repair', 'media-file-fixer' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Result', 'media-file-fixer' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Check', 'media-file-fixer' ); ?></th>
					<th scope="col"><?php esc_html_e( 'By', 'media-file-fixer' ); ?></th>
				</tr>
			</thead>
			<tbody data-mff-repair-history-rows>
				<?php foreach ( $view['repair_history'] as $mff_repair ) : ?>
					<tr>
						<td data-label="<?php esc_attr_e( 'When', 'media-file-fixer' ); ?>" class="mff-muted"><?php echo esc_html( $mff_repair['date'] ); ?></td>
						<td data-label="<?php esc_attr_e( 'Repair', 'media-file-fixer' ); ?>"><?php echo esc_html( $mff_repair['action'] ); ?></td>
						<td data-label="<?php esc_attr_e( 'Result', 'media-file-fixer' ); ?>">
							<span class="mff-badge mff-badge--<?php echo esc_attr( $mff_repair['tone'] ); ?>"><?php echo esc_html( $mff_repair['status'] ); ?></span>
							<?php if ( '' !== $mff_repair['error'] ) : ?>
								<span class="mff-usage__source"><?php echo esc_html( $mff_repair['error'] ); ?></span>
							<?php endif; ?>
						</td>
						<td data-label="<?php esc_attr_e( 'Check', 'media-file-fixer' ); ?>" class="mff-muted"><?php echo esc_html( $mff_repair['verification'] ); ?></td>
						<td data-label="<?php esc_attr_e( 'By', 'media-file-fixer' ); ?>" class="mff-muted"><?php echo esc_html( $mff_repair['user'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<p class="mff-muted">
		<a href="<?php echo esc_url( \MediaFileFixer\Admin\Pages::url( \MediaFileFixer\Admin\Pages::REPAIRS ) ); ?>">
			<?php esc_html_e( 'See the full repair history, including how to undo a repair', 'media-file-fixer' ); ?>
		</a>
	</p>
</section>

<div class="mff-tabs" data-mff-tabs>
	<div class="mff-tabs__list" role="tablist" aria-label="<?php esc_attr_e( 'Issue details', 'media-file-fixer' ); ?>">
		<button type="button" class="mff-tabs__tab" role="tab" id="mff-tab-usage" aria-controls="mff-panel-usage" aria-selected="true"><?php echo esc_html( $view['usage_tab_label'] ); ?></button>
		<button type="button" class="mff-tabs__tab" role="tab" id="mff-tab-details" aria-controls="mff-panel-details" aria-selected="false" tabindex="-1"><?php esc_html_e( 'File Details', 'media-file-fixer' ); ?></button>
	</div>

	<div class="mff-tabs__panel" role="tabpanel" id="mff-panel-usage" aria-labelledby="mff-tab-usage" tabindex="0">
		<?php
		// Shown after a repair: the table below was built before the change, so rather than leaving a
		// repaired location silently listed as still using the file, the list says it is out of date.
		?>
		<p class="mff-inline-notice is-info" data-mff-usage-stale role="status" hidden>
			<?php esc_html_e( 'This list was loaded before the repair. Reload the page to see the locations that use this file now.', 'media-file-fixer' ); ?>
		</p>
		<?php if ( empty( $view['usage']['groups'] ) ) : ?>
			<p class="mff-muted"><?php echo esc_html( $view['usage']['empty_text'] ); ?></p>
		<?php else : ?>
			<p class="mff-muted"><?php echo esc_html( $view['usage']['summary'] ); ?></p>

			<div class="mff-card mff-table-card">
				<table class="mff-table mff-table--compact mff-usage-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Used in', 'media-file-fixer' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Content type', 'media-file-fixer' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Where', 'media-file-fixer' ); ?></th>
							<th scope="col" class="mff-table__actions"><?php esc_html_e( 'Actions', 'media-file-fixer' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $view['usage']['groups'] as $mff_group ) : ?>
							<tr>
								<td data-label="<?php esc_attr_e( 'Used in', 'media-file-fixer' ); ?>">
									<span class="mff-strong"><?php echo esc_html( $mff_group['title'] ); ?></span>
									<?php if ( '' !== $mff_group['status_label'] ) : ?>
										<span class="mff-badge mff-badge--neutral"><?php echo esc_html( $mff_group['status_label'] ); ?></span>
									<?php endif; ?>
									<?php if ( '' !== $mff_group['count_label'] ) : ?>
										<span class="mff-usage__count"><?php echo esc_html( $mff_group['count_label'] ); ?></span>
									<?php endif; ?>
								</td>
								<td data-label="<?php esc_attr_e( 'Content type', 'media-file-fixer' ); ?>" class="mff-muted">
									<?php echo esc_html( $mff_group['type_label'] ); ?>
									<span class="mff-usage__source"><?php echo esc_html( $mff_group['sources'] ); ?></span>
								</td>
								<td data-label="<?php esc_attr_e( 'Where', 'media-file-fixer' ); ?>">
									<ul class="mff-usage__list">
										<?php foreach ( $mff_group['occurrences'] as $mff_occurrence ) : ?>
											<li>
												<span class="mff-usage__place"><?php echo esc_html( $mff_occurrence['label'] ); ?></span>
												<?php if ( '' !== $mff_occurrence['reference'] ) : ?>
													<span class="mff-usage__reference mff-truncate"><?php echo esc_html( $mff_occurrence['reference'] ); ?></span>
												<?php endif; ?>
											</li>
										<?php endforeach; ?>
									</ul>
								</td>
								<td class="mff-table__actions">
									<?php if ( '' !== $mff_group['edit_url'] ) : ?>
										<a class="mff-icon-btn" href="<?php echo esc_url( $mff_group['edit_url'] ); ?>">
											<?php $this->icon( 'pencil' ); ?>
											<span class="screen-reader-text">
												<?php
												/* translators: %s: Content title. */
												echo esc_html( sprintf( __( 'Edit %s', 'media-file-fixer' ), $mff_group['title'] ) );
												?>
											</span>
										</a>
									<?php endif; ?>
									<?php if ( '' !== $mff_group['view_url'] ) : ?>
										<a class="mff-icon-btn" href="<?php echo esc_url( $mff_group['view_url'] ); ?>" target="_blank" rel="noopener noreferrer">
											<?php $this->icon( 'external-link' ); ?>
											<span class="screen-reader-text">
												<?php
												/* translators: %s: Content title. */
												echo esc_html( sprintf( __( 'View %s (opens in a new tab)', 'media-file-fixer' ), $mff_group['title'] ) );
												?>
											</span>
										</a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<?php if ( $view['usage']['pagination']['show'] ) : ?>
				<nav class="mff-pagination" aria-label="<?php esc_attr_e( 'Usage locations pages', 'media-file-fixer' ); ?>">
					<?php if ( '' !== $view['usage']['pagination']['prev_url'] ) : ?>
						<a class="mff-btn mff-btn--secondary mff-btn--sm" rel="prev" href="<?php echo esc_url( $view['usage']['pagination']['prev_url'] ); ?>"><?php esc_html_e( 'Previous', 'media-file-fixer' ); ?></a>
					<?php endif; ?>
					<span class="mff-pagination__label"><?php echo esc_html( $view['usage']['pagination']['label'] ); ?></span>
					<?php if ( '' !== $view['usage']['pagination']['next_url'] ) : ?>
						<a class="mff-btn mff-btn--secondary mff-btn--sm" rel="next" href="<?php echo esc_url( $view['usage']['pagination']['next_url'] ); ?>"><?php esc_html_e( 'Next', 'media-file-fixer' ); ?></a>
					<?php endif; ?>
				</nav>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( '' !== $view['usage']['stale_note'] ) : ?>
			<p class="mff-muted mff-usage__stale"><?php echo esc_html( $view['usage']['stale_note'] ); ?></p>
		<?php endif; ?>
	</div>

	<div class="mff-tabs__panel" role="tabpanel" id="mff-panel-details" aria-labelledby="mff-tab-details" tabindex="0" hidden>
		<div class="mff-card">
			<dl class="mff-details">
				<?php foreach ( $view['details'] as $mff_detail ) : ?>
					<div class="mff-details__row">
						<dt><?php echo esc_html( $mff_detail['label'] ); ?></dt>
						<dd><?php echo esc_html( $mff_detail['value'] ); ?></dd>
					</div>
				<?php endforeach; ?>
			</dl>
		</div>
	</div>
</div>
