<?php
/**
 * Repair history list screen.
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

<?php if ( ! $view['has_repairs'] && ! $view['is_filtered'] ) : ?>
	<section class="mff-card">
		<?php $this->render( 'partials/empty-state', $view['empty'] ); ?>
	</section>
<?php else : ?>
	<form class="mff-toolbar" method="get" action="<?php echo esc_url( $view['form_action'] ); ?>" role="search">
		<input type="hidden" name="page" value="<?php echo esc_attr( $view['page_slug'] ); ?>">

		<label class="screen-reader-text" for="mff-repair-search"><?php esc_html_e( 'Search repairs by file', 'media-file-fixer' ); ?></label>
		<input
			class="mff-input mff-toolbar__search"
			type="search"
			id="mff-repair-search"
			name="s"
			value="<?php echo esc_attr( $view['filters']['search'] ); ?>"
			placeholder="<?php esc_attr_e( 'Search by file name…', 'media-file-fixer' ); ?>"
		>

		<label class="screen-reader-text" for="mff-repair-status"><?php esc_html_e( 'Filter by result', 'media-file-fixer' ); ?></label>
		<select class="mff-select" id="mff-repair-status" name="status" data-mff-autosubmit>
			<?php foreach ( $view['statuses'] as $mff_status ) : ?>
				<option value="<?php echo esc_attr( $mff_status['value'] ); ?>" <?php selected( $mff_status['value'], $view['filters']['status'] ); ?>>
					<?php echo esc_html( $mff_status['label'] ); ?>
				</option>
			<?php endforeach; ?>
		</select>

		<label class="screen-reader-text" for="mff-repair-action"><?php esc_html_e( 'Filter by repair', 'media-file-fixer' ); ?></label>
		<select class="mff-select" id="mff-repair-action" name="repair_action" data-mff-autosubmit>
			<option value=""><?php esc_html_e( 'All repairs', 'media-file-fixer' ); ?></option>
			<?php foreach ( $view['repair_actions'] as $mff_key => $mff_label ) : ?>
				<option value="<?php echo esc_attr( $mff_key ); ?>" <?php selected( $mff_key, $view['filters']['action'] ); ?>>
					<?php echo esc_html( $mff_label ); ?>
				</option>
			<?php endforeach; ?>
		</select>

		<button type="submit" class="mff-btn mff-btn--secondary"><?php esc_html_e( 'Filter', 'media-file-fixer' ); ?></button>
	</form>

	<?php if ( ! $view['has_repairs'] ) : ?>
		<section class="mff-card">
			<?php $this->render( 'partials/empty-state', $view['empty'] ); ?>
			<p class="mff-center">
				<a class="mff-btn mff-btn--secondary" href="<?php echo esc_url( $view['clear_url'] ); ?>"><?php esc_html_e( 'Clear filters', 'media-file-fixer' ); ?></a>
			</p>
		</section>
	<?php else : ?>
		<p class="mff-muted"><?php echo esc_html( $view['count_label'] ); ?></p>

		<div
			class="mff-card mff-table-card mff-table-card--wide"
			role="region"
			aria-label="<?php esc_attr_e( 'Repair history', 'media-file-fixer' ); ?>"
			tabindex="0"
		>
			<table class="mff-table mff-table--compact mff-repairs-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'When', 'media-file-fixer' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Repair', 'media-file-fixer' ); ?></th>
						<th scope="col"><?php esc_html_e( 'File', 'media-file-fixer' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Where', 'media-file-fixer' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Result', 'media-file-fixer' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Check', 'media-file-fixer' ); ?></th>
						<th scope="col"><?php esc_html_e( 'By', 'media-file-fixer' ); ?></th>
						<th scope="col" class="mff-table__actions"><?php esc_html_e( 'Actions', 'media-file-fixer' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $view['rows'] as $mff_row ) : ?>
						<tr>
							<td data-label="<?php esc_attr_e( 'When', 'media-file-fixer' ); ?>" class="mff-muted"><?php echo esc_html( $mff_row['date'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Repair', 'media-file-fixer' ); ?>"><?php echo esc_html( $mff_row['action'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'File', 'media-file-fixer' ); ?>">
								<span class="mff-file__name"><?php echo esc_html( '' === $mff_row['file']['name'] ? '—' : $mff_row['file']['name'] ); ?></span>
							</td>
							<td data-label="<?php esc_attr_e( 'Where', 'media-file-fixer' ); ?>" class="mff-muted"><?php echo esc_html( '' === $mff_row['location'] ? '—' : $mff_row['location'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Result', 'media-file-fixer' ); ?>">
								<span class="mff-badge mff-badge--<?php echo esc_attr( $mff_row['tone'] ); ?>"><?php echo esc_html( $mff_row['status'] ); ?></span>
							</td>
							<td data-label="<?php esc_attr_e( 'Check', 'media-file-fixer' ); ?>" class="mff-muted"><?php echo esc_html( $mff_row['verification'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'By', 'media-file-fixer' ); ?>" class="mff-muted"><?php echo esc_html( '' === $mff_row['user'] ? '—' : $mff_row['user'] ); ?></td>
							<td data-label="<?php esc_attr_e( 'Actions', 'media-file-fixer' ); ?>" class="mff-table__actions">
								<a class="mff-btn mff-btn--secondary mff-btn--sm" href="<?php echo esc_url( $mff_row['detail_url'] ); ?>"><?php esc_html_e( 'Details', 'media-file-fixer' ); ?></a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<?php if ( $view['pagination']['show'] ) : ?>
			<nav class="mff-pagination" aria-label="<?php esc_attr_e( 'Repair history pages', 'media-file-fixer' ); ?>">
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
