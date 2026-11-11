<?php
/**
 * Issues list screen.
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

<?php if ( ! $view['has_issues'] ) : ?>
	<section class="mff-card">
		<?php $this->render( 'partials/empty-state', $view['empty'] ); ?>
	</section>
<?php else : ?>
	<nav class="mff-pills" aria-label="<?php esc_attr_e( 'Issue groups', 'media-file-fixer' ); ?>">
		<?php foreach ( $view['pills'] as $mff_pill ) : ?>
			<a
				class="mff-pill<?php echo $mff_pill['active'] ? ' is-active' : ''; ?>"
				href="<?php echo esc_url( $mff_pill['url'] ); ?>"
				<?php echo $mff_pill['active'] ? 'aria-current="page"' : ''; ?>
			>
				<?php
				/* translators: 1: Name of a filter (a status, a result or a group of issues), 2: How many items match it. */
				echo esc_html( sprintf( __( '%1$s (%2$s)', 'media-file-fixer' ), $mff_pill['label'], number_format_i18n( $mff_pill['count'] ) ) );
				?>
			</a>
		<?php endforeach; ?>
	</nav>

	<form class="mff-toolbar" method="get" action="<?php echo esc_url( $view['form_action'] ); ?>" role="search">
		<input type="hidden" name="page" value="<?php echo esc_attr( $view['page_slug'] ); ?>">
		<?php if ( '' !== $view['filters']['group'] ) : ?>
			<input type="hidden" name="group" value="<?php echo esc_attr( $view['filters']['group'] ); ?>">
		<?php endif; ?>

		<label class="mff-search">
			<span class="screen-reader-text"><?php esc_html_e( 'Search issues', 'media-file-fixer' ); ?></span>
			<?php $this->icon( 'search', 'mff-search__icon' ); ?>
			<input class="mff-input mff-search__input" type="search" name="s" value="<?php echo esc_attr( $view['filters']['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search by file name or URL…', 'media-file-fixer' ); ?>">
		</label>

		<label class="mff-toolbar__select">
			<span class="screen-reader-text"><?php esc_html_e( 'Filter by status', 'media-file-fixer' ); ?></span>
			<select class="mff-select" name="status" data-mff-autosubmit>
				<?php foreach ( $view['status_options'] as $mff_value => $mff_label ) : ?>
					<option value="<?php echo esc_attr( $mff_value ); ?>" <?php selected( $view['filters']['status'], $mff_value ); ?>><?php echo esc_html( $mff_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>

		<label class="mff-toolbar__select">
			<span class="screen-reader-text"><?php esc_html_e( 'Filter by issue type', 'media-file-fixer' ); ?></span>
			<select class="mff-select" name="issue_type" data-mff-autosubmit>
				<option value=""><?php esc_html_e( 'All issue types', 'media-file-fixer' ); ?></option>
				<?php foreach ( $view['issue_type_options'] as $mff_value => $mff_label ) : ?>
					<option value="<?php echo esc_attr( $mff_value ); ?>" <?php selected( $view['filters']['issue_type'], $mff_value ); ?>><?php echo esc_html( $mff_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>

		<label class="mff-toolbar__select">
			<span class="screen-reader-text"><?php esc_html_e( 'Filter by severity', 'media-file-fixer' ); ?></span>
			<select class="mff-select" name="severity" data-mff-autosubmit>
				<option value=""><?php esc_html_e( 'Any severity', 'media-file-fixer' ); ?></option>
				<?php foreach ( $view['severity_options'] as $mff_value => $mff_label ) : ?>
					<option value="<?php echo esc_attr( $mff_value ); ?>" <?php selected( $view['filters']['severity'], $mff_value ); ?>><?php echo esc_html( $mff_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>

		<label class="mff-toolbar__select">
			<span class="screen-reader-text"><?php esc_html_e( 'Filter by where the file is hosted', 'media-file-fixer' ); ?></span>
			<select class="mff-select" name="location" data-mff-autosubmit>
				<option value=""><?php esc_html_e( 'Local and external', 'media-file-fixer' ); ?></option>
				<?php foreach ( $view['location_options'] as $mff_value => $mff_label ) : ?>
					<option value="<?php echo esc_attr( $mff_value ); ?>" <?php selected( $view['filters']['location'], $mff_value ); ?>><?php echo esc_html( $mff_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>

		<label class="mff-toolbar__select">
			<span class="screen-reader-text"><?php esc_html_e( 'Sort issues', 'media-file-fixer' ); ?></span>
			<select class="mff-select" name="orderby" data-mff-autosubmit>
				<?php foreach ( $view['order_options'] as $mff_value => $mff_label ) : ?>
					<option value="<?php echo esc_attr( $mff_value ); ?>" <?php selected( $view['filters']['orderby'], $mff_value ); ?>><?php echo esc_html( $mff_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>

		<button type="submit" class="mff-btn mff-btn--secondary"><?php esc_html_e( 'Filter', 'media-file-fixer' ); ?></button>
		<?php if ( $view['narrowed'] ) : ?>
			<a class="mff-link mff-toolbar__reset" href="<?php echo esc_url( $view['reset_url'] ); ?>"><?php esc_html_e( 'Clear filters', 'media-file-fixer' ); ?></a>
		<?php endif; ?>
	</form>

	<p class="mff-muted" data-mff-result-summary><?php echo esc_html( $view['result_summary'] ); ?></p>

	<?php if ( $view['filtered_empty'] ) : ?>
		<section class="mff-card">
			<?php
			$mff_empty = $view['empty_filtered'];

			if ( ! $view['narrowed'] && isset( $view['empty_status'][ $view['filters']['status'] ] ) ) {
				$mff_empty['title'] = $view['status_options'][ $view['filters']['status'] ];
				$mff_empty['text']  = $view['empty_status'][ $view['filters']['status'] ];
				$mff_empty['icon']  = 'check-circle';
			}

			$this->render( 'partials/empty-state', $mff_empty );
			?>
		</section>
	<?php else : ?>
	<div
		class="mff-card mff-table-card mff-table-card--wide"
		role="region"
		aria-label="<?php esc_attr_e( 'Issues', 'media-file-fixer' ); ?>"
		tabindex="0"
	>
		<table class="mff-table mff-table--issues">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'File', 'media-file-fixer' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Issue', 'media-file-fixer' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'media-file-fixer' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Used In', 'media-file-fixer' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Type', 'media-file-fixer' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Detected', 'media-file-fixer' ); ?></th>
					<th scope="col" class="mff-table__actions"><?php esc_html_e( 'Actions', 'media-file-fixer' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $view['rows'] as $mff_row ) : ?>
					<tr>
						<td data-label="<?php esc_attr_e( 'File', 'media-file-fixer' ); ?>">
							<div class="mff-file">
								<span class="mff-thumb mff-thumb--<?php echo esc_attr( $mff_row['media_type'] ); ?>"><?php $this->icon( $mff_row['icon'] ); ?></span>
								<a class="mff-file__name" href="<?php echo esc_url( $mff_row['detail_url'] ); ?>"><?php echo esc_html( $mff_row['filename'] ); ?></a>
							</div>
						</td>
						<td data-label="<?php esc_attr_e( 'Issue', 'media-file-fixer' ); ?>">
							<span class="mff-badge mff-badge--<?php echo esc_attr( $mff_row['tone'] ); ?>"><?php echo esc_html( $mff_row['issue_label'] ); ?></span>
							<span class="mff-usage__source"><?php echo esc_html( $mff_row['severity']['label'] ); ?></span>
						</td>
						<td data-label="<?php esc_attr_e( 'Status', 'media-file-fixer' ); ?>">
							<span class="mff-badge mff-badge--<?php echo esc_attr( $mff_row['status']['tone'] ); ?>" data-mff-issue-status><?php echo esc_html( $mff_row['status']['label'] ); ?></span>
						</td>
						<td data-label="<?php esc_attr_e( 'Used In', 'media-file-fixer' ); ?>">
							<span class="mff-usage__count-strong"><?php echo esc_html( $mff_row['usage'] ); ?></span>
							<?php if ( '' !== $mff_row['usage_where'] ) : ?>
								<span class="mff-usage__source"><?php echo esc_html( $mff_row['usage_where'] ); ?></span>
							<?php endif; ?>
						</td>
						<td data-label="<?php esc_attr_e( 'Type', 'media-file-fixer' ); ?>" class="mff-muted"><?php echo esc_html( $mff_row['type_label'] ); ?></td>
						<td data-label="<?php esc_attr_e( 'Detected', 'media-file-fixer' ); ?>" class="mff-muted"><?php echo esc_html( $mff_row['detected'] ); ?></td>
						<td class="mff-table__actions">
							<div class="mff-row-actions" data-mff-issue="<?php echo esc_attr( (string) $mff_row['id'] ); ?>">
								<a class="mff-btn mff-btn--secondary mff-btn--sm" href="<?php echo esc_url( $mff_row['detail_url'] ); ?>">
									<?php esc_html_e( 'Details', 'media-file-fixer' ); ?>
									<span class="screen-reader-text"><?php echo esc_html( $mff_row['filename'] ); ?></span>
								</a>
								<?php
								$mff_row_actions = array(
									/* translators: %s: File name. */
									'recheck' => array( 'refresh', __( 'Recheck', 'media-file-fixer' ), __( 'Recheck %s', 'media-file-fixer' ) ),
									/* translators: %s: File name. */
									'ignore'  => array( 'x', __( 'Ignore', 'media-file-fixer' ), __( 'Ignore the issue on %s', 'media-file-fixer' ) ),
									/* translators: %s: File name. */
									'restore' => array( 'check', __( 'Restore', 'media-file-fixer' ), __( 'Restore the issue on %s to open', 'media-file-fixer' ) ),
								);

								foreach ( $mff_row_actions as $mff_action => $mff_labels ) :
									?>
									<button
										type="button"
										class="mff-icon-btn"
										data-mff-issue-action="<?php echo esc_attr( $mff_action ); ?>"
										title="<?php echo esc_attr( $mff_labels[1] ); ?>"
										<?php echo $mff_row['actions'][ $mff_action ] ? '' : ' hidden'; ?>
									>
										<?php $this->icon( $mff_labels[0] ); ?>
										<span class="screen-reader-text"><?php echo esc_html( sprintf( $mff_labels[2], $mff_row['filename'] ) ); ?></span>
									</button>
									<?php
								endforeach;
								?>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

		<?php if ( $view['pagination']['show'] ) : ?>
			<nav class="mff-pagination" aria-label="<?php esc_attr_e( 'Issues pages', 'media-file-fixer' ); ?>">
				<?php if ( '' !== $view['pagination']['prev_url'] ) : ?>
					<a class="mff-btn mff-btn--secondary mff-btn--sm" href="<?php echo esc_url( $view['pagination']['prev_url'] ); ?>" rel="prev"><?php esc_html_e( 'Previous', 'media-file-fixer' ); ?></a>
				<?php endif; ?>
				<span class="mff-pagination__label"><?php echo esc_html( $view['pagination']['label'] ); ?></span>
				<?php if ( '' !== $view['pagination']['next_url'] ) : ?>
					<a class="mff-btn mff-btn--secondary mff-btn--sm" href="<?php echo esc_url( $view['pagination']['next_url'] ); ?>" rel="next"><?php esc_html_e( 'Next', 'media-file-fixer' ); ?></a>
				<?php endif; ?>
			</nav>
		<?php endif; ?>
	<?php endif; ?>
<?php endif; ?>
