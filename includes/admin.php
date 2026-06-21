<?php

defined( 'ABSPATH' ) || exit;

/**
 * Register tools page.
 */
add_action( 'admin_menu', 'epd_register_tools_page' );

function epd_register_tools_page()
{
	add_management_page(
		'Export Posts Data for AI',
		'Export Posts Data for AI',
		'export',
		'export-posts-data-for-ai',
		'epd_render_tools_page'
	);
}

/**
 * Render tools page.
 */
function epd_render_tools_page()
{
	if ( ! current_user_can( 'export' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1>Export Posts Data for AI</h1>
		<p>Export published posts by category, tag and date range.</p>
		<p>The content is rendered through the public post URL, so frontend blocks and shortcodes are included when possible.</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="epd_export">
			<?php wp_nonce_field( 'epd_export', 'epd_nonce' ); ?>

			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><label for="epd_category_ids">Categories</label></th>
						<td><?php epd_render_categories_field(); ?></td>
					</tr>

					<tr>
						<th scope="row"><label for="epd_tag_ids">Tags</label></th>
						<td><?php epd_render_tags_field(); ?></td>
					</tr>

					<tr>
						<th scope="row"><label for="epd_start_date">Start Date</label></th>
						<td><input type="date" id="epd_start_date" name="start_date"></td>
					</tr>

					<tr>
						<th scope="row"><label for="epd_end_date">End Date</label></th>
						<td><input type="date" id="epd_end_date" name="end_date"></td>
					</tr>

					<tr>
						<th scope="row"><label for="epd_content_type">Content</label></th>
						<td>
							<select id="epd_content_type" name="content_type">
								<option value="text">Rendered Text</option>
								<option value="html">Rendered HTML</option>
							</select>
							<p class="description">HTML is fetched from the public post URL and uses the same frontend content rendering when possible.</p>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="epd_format">Format</label></th>
						<td>
							<select id="epd_format" name="format">
								<option value="tsv">TSV</option>
								<option value="csv">CSV</option>
								<option value="jsonl">JSONL</option>
							</select>
							<p class="description">TSV is usually smaller for AI prompts. CSV is useful for spreadsheets. JSONL is useful for data tools.</p>
						</td>
					</tr>
				</tbody>
			</table>

			<?php submit_button( 'Export Posts Data for AI' ); ?>
		</form>
	</div>
	<?php
}

/**
 * Render categories field.
 */
function epd_render_categories_field()
{
	$categories = get_categories(
		[
			'hide_empty' => false,
		]
	);

	if ( empty( $categories ) ) {
		echo '<p>No categories found.</p>';
		return;
	}

	echo '<select multiple size="10" id="epd_category_ids" name="category_ids[]">';

	foreach ( $categories as $category ) {
		echo '<option value="' . esc_attr( $category->term_id ) . '">' . esc_html( $category->name ) . '</option>';
	}

	echo '</select>';
	echo '<p class="description">Leave empty to export posts from all categories. Hold Ctrl/Cmd to select more than one.</p>';
}

/**
 * Render tags field.
 */
function epd_render_tags_field()
{
	$tags = get_tags(
		[
			'hide_empty' => false,
		]
	);

	if ( empty( $tags ) ) {
		echo '<p>No tags found.</p>';
		return;
	}

	echo '<select multiple size="10" id="epd_tag_ids" name="tag_ids[]">';

	foreach ( $tags as $tag ) {
		echo '<option value="' . esc_attr( $tag->term_id ) . '">' . esc_html( $tag->name ) . '</option>';
	}

	echo '</select>';
	echo '<p class="description">Leave empty to export posts from all tags. Hold Ctrl/Cmd to select more than one.</p>';
}

/**
 * Handle export request.
 */
add_action( 'admin_post_epd_export', 'epd_handle_export' );

function epd_handle_export()
{
	if ( ! current_user_can( 'export' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to export posts data.', 'export-posts-data-for-ai' ) );
	}

	check_admin_referer( 'epd_export', 'epd_nonce' );

	$category_ids = epd_sanitize_id_values( wp_unslash( $_POST['category_ids'] ?? [] ) );
	$tag_ids      = epd_sanitize_id_values( wp_unslash( $_POST['tag_ids'] ?? [] ) );
	$start_date   = epd_sanitize_date( wp_unslash( $_POST['start_date'] ?? '' ) );
	$end_date     = epd_sanitize_date( wp_unslash( $_POST['end_date'] ?? '' ) );
	$content_type = epd_sanitize_content_type( wp_unslash( $_POST['content_type'] ?? 'text' ) );
	$format       = epd_sanitize_format( wp_unslash( $_POST['format'] ?? 'tsv' ) );
	$query_args   = epd_get_query_args( $category_ids, $tag_ids, $start_date, $end_date );
	$token        = epd_create_export_token();

	epd_send_download_headers( $format );

	if ( $format === 'csv' ) {
		epd_export_csv( $query_args, $token, $content_type );
		epd_delete_export_token( $token );
		exit;
	}

	if ( $format === 'tsv' ) {
		epd_export_tsv( $query_args, $token, $content_type );
		epd_delete_export_token( $token );
		exit;
	}

	epd_export_jsonl( $query_args, $token, $content_type );
	epd_delete_export_token( $token );
	exit;
}