<?php

defined( 'ABSPATH' ) || exit;

/**
 * Render frontend content for exports.
 */
add_action( 'template_redirect', 'epd_render_export_content', 0 );

function epd_render_export_content()
{
	if ( empty( $_GET['epd_export_content'] ) ) {
		return;
	}

	$token = sanitize_text_field( wp_unslash( $_GET['epd_export_token'] ?? '' ) );

	if ( ! epd_is_valid_export_token( $token ) ) {
		status_header( 403 );
		exit;
	}

	if ( ! is_singular( 'post' ) ) {
		status_header( 404 );
		exit;
	}

	$export_post = get_post( get_queried_object_id() );

	if ( ! $export_post || $export_post->post_type !== 'post' || $export_post->post_status !== 'publish' ) {
		status_header( 404 );
		exit;
	}

	global $post;

	$post = $export_post;
	setup_postdata( $post );

	$content = apply_filters( 'the_content', $post->post_content );

	wp_reset_postdata();

	while ( ob_get_level() ) {
		ob_end_clean();
	}

	nocache_headers();
	header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
	echo $content;
	exit;
}

/**
 * Sanitize selected ID values.
 */
function epd_sanitize_id_values( $values )
{
	if ( ! is_array( $values ) ) {
		$values = [ $values ];
	}

	$ids = array_filter( array_map( 'absint', $values ) );

	return array_values( array_unique( $ids ) );
}

/**
 * Sanitize date value.
 */
function epd_sanitize_date( $value )
{
	$value = sanitize_text_field( $value );

	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		return '';
	}

	$date   = DateTime::createFromFormat( 'Y-m-d', $value );
	$errors = DateTime::getLastErrors();

	if ( ! $date ) {
		return '';
	}

	if ( is_array( $errors ) && ( ! empty( $errors['warning_count'] ) || ! empty( $errors['error_count'] ) ) ) {
		return '';
	}

	return $date->format( 'Y-m-d' );
}

/**
 * Sanitize format value.
 */
function epd_sanitize_format( $format )
{
	$format = sanitize_key( $format );

	return in_array( $format, [ 'csv', 'jsonl', 'tsv' ], true ) ? $format : 'tsv';
}

/**
 * Sanitize content type value.
 */
function epd_sanitize_content_type( $content_type )
{
	$content_type = sanitize_key( $content_type );

	return in_array( $content_type, [ 'html', 'text' ], true ) ? $content_type : 'text';
}

/**
 * Get query args.
 */
function epd_get_query_args( $category_ids = [], $tag_ids = [], $start_date = '', $end_date = '' )
{
	$query_args = [
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'posts_per_page'      => 200,
		'orderby'             => 'date',
		'order'               => 'DESC',
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
	];

	$tax_query = [];

	if ( ! empty( $category_ids ) ) {
		$tax_query[] = [
			'taxonomy' => 'category',
			'field'    => 'term_id',
			'terms'    => $category_ids,
			'operator' => 'IN',
		];
	}

	if ( ! empty( $tag_ids ) ) {
		$tax_query[] = [
			'taxonomy' => 'post_tag',
			'field'    => 'term_id',
			'terms'    => $tag_ids,
			'operator' => 'IN',
		];
	}

	if ( count( $tax_query ) > 1 ) {
		$tax_query['relation'] = 'AND';
	}

	if ( ! empty( $tax_query ) ) {
		$query_args['tax_query'] = $tax_query;
	}

	$date_query = [ 'inclusive' => true ];

	if ( ! empty( $start_date ) ) {
		$date_query['after'] = $start_date;
	}

	if ( ! empty( $end_date ) ) {
		$date_query['before'] = $end_date;
	}

	if ( count( $date_query ) > 1 ) {
		$query_args['date_query'] = [ $date_query ];
	}

	return $query_args;
}

/**
 * Create temporary export token.
 */
function epd_create_export_token()
{
	$token = wp_generate_password( 32, false );

	set_transient( epd_get_export_token_key( $token ), true, 15 * MINUTE_IN_SECONDS );

	return $token;
}

/**
 * Delete temporary export token.
 */
function epd_delete_export_token( $token )
{
	delete_transient( epd_get_export_token_key( $token ) );
}

/**
 * Check temporary export token.
 */
function epd_is_valid_export_token( $token )
{
	if ( empty( $token ) ) {
		return false;
	}

	return (bool) get_transient( epd_get_export_token_key( $token ) );
}

/**
 * Get export token transient key.
 */
function epd_get_export_token_key( $token )
{
	return 'epd_export_' . md5( $token );
}

/**
 * Send download headers.
 */
function epd_send_download_headers( $format )
{
	$filename = 'export-posts-data-for-ai-' . gmdate( 'Y-m-d-His' ) . '.' . $format;

	while ( ob_get_level() ) {
		ob_end_clean();
	}

	nocache_headers();
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

	if ( $format === 'csv' ) {
		header( 'Content-Type: text/csv; charset=utf-8' );
		return;
	}

	if ( $format === 'tsv' ) {
		header( 'Content-Type: text/tab-separated-values; charset=utf-8' );
		return;
	}

	header( 'Content-Type: application/jsonl; charset=utf-8' );
}

/**
 * Export posts as CSV.
 */
function epd_export_csv( $query_args, $token, $content_type )
{
	$output = fopen( 'php://output', 'w' );

	if ( ! $output ) {
		return;
	}

	fputcsv( $output, [ 'post_id', 'title', 'content', 'url', 'date', 'categories', 'tags' ] );

	epd_export_posts(
		$query_args,
		$token,
		$content_type,
		function ( $post_data ) use ( $output ) {
			fputcsv(
				$output,
				[
					$post_data['post_id'],
					$post_data['title'],
					$post_data['content'],
					$post_data['url'],
					$post_data['date'],
					implode( ', ', $post_data['categories'] ),
					implode( ', ', $post_data['tags'] ),
				]
			);
		}
	);

	fclose( $output );
}

/**
 * Export posts as TSV.
 */
function epd_export_tsv( $query_args, $token, $content_type )
{
	$output = fopen( 'php://output', 'w' );

	if ( ! $output ) {
		return;
	}

	fputcsv( $output, [ 'post_id', 'title', 'content', 'url', 'date', 'categories', 'tags' ], "\t" );

	epd_export_posts(
		$query_args,
		$token,
		$content_type,
		function ( $post_data ) use ( $output ) {
			fputcsv(
				$output,
				[
					$post_data['post_id'],
					$post_data['title'],
					$post_data['content'],
					$post_data['url'],
					$post_data['date'],
					implode( ', ', $post_data['categories'] ),
					implode( ', ', $post_data['tags'] ),
				],
				"\t"
			);
		}
	);

	fclose( $output );
}

/**
 * Export posts as JSONL.
 */
function epd_export_jsonl( $query_args, $token, $content_type )
{
	epd_export_posts(
		$query_args,
		$token,
		$content_type,
		function ( $post_data ) {
			echo wp_json_encode( $post_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n";
		}
	);
}

/**
 * Export posts in batches.
 */
function epd_export_posts( $query_args, $token, $content_type, $callback )
{
	$paged         = 1;
	$per_page      = absint( $query_args['posts_per_page'] ?? 200 );
	$exported_ids  = [];
	$max_page_runs = 1000;

	if ( $per_page < 1 ) {
		$per_page = 200;
	}

	$query_args['posts_per_page'] = $per_page;

	while ( $paged <= $max_page_runs ) {
		$exported_this_page = 0;
		$query_args['paged'] = $paged;
		$query               = new WP_Query( $query_args );

		if ( ! $query->have_posts() ) {
			break;
		}

		while ( $query->have_posts() ) {
			$query->the_post();
			$post_id = get_the_ID();

			if ( isset( $exported_ids[ $post_id ] ) ) {
				continue;
			}

			$exported_ids[ $post_id ] = true;
			$exported_this_page++;
			$callback( epd_format_post( get_post(), $token, $content_type ) );
		}

		wp_reset_postdata();

		if ( ! $exported_this_page || $query->post_count < $per_page ) {
			break;
		}

		$paged++;
	}

	wp_reset_postdata();
}

/**
 * Format post data.
 */
function epd_format_post( $post, $token, $content_type )
{
	$content_html = epd_get_post_content_html( $post, $token );
	$content      = $content_type === 'html' ? $content_html : epd_clean_content( $content_html );

	return [
		'post_id'    => (int) $post->ID,
		'title'      => get_the_title( $post ),
		'content'    => $content,
		'url'        => get_permalink( $post ),
		'date'       => get_post_time( 'Y-m-d H:i:s', false, $post ),
		'categories' => epd_get_term_names( $post->ID, 'category' ),
		'tags'       => epd_get_term_names( $post->ID, 'post_tag' ),
	];
}

/**
 * Get frontend rendered post content HTML.
 */
function epd_get_post_content_html( $post, $token )
{
	$content = epd_fetch_front_content( $post, $token );

	if ( $content !== '' ) {
		return $content;
	}

	return epd_get_local_rendered_content( $post );
}

/**
 * Fetch rendered content from the public post URL.
 */
function epd_fetch_front_content( $post, $token )
{
	$url = add_query_arg(
		[
			'epd_export_content' => 1,
			'epd_export_token'   => $token,
		],
		get_permalink( $post )
	);

	$response = wp_remote_get(
		$url,
		[
			'timeout'     => 20,
			'redirection' => 3,
			'user-agent'  => 'Export Posts Data for AI; ' . home_url( '/' ),
		]
	);

	if ( is_wp_error( $response ) ) {
		return '';
	}

	if ( wp_remote_retrieve_response_code( $response ) !== 200 ) {
		return '';
	}

	return trim( wp_remote_retrieve_body( $response ) );
}

/**
 * Get locally rendered post content as fallback.
 */
function epd_get_local_rendered_content( $export_post )
{
	global $post;

	$previous_post = $post ?? null;
	$post          = $export_post;

	setup_postdata( $post );

	$content = apply_filters( 'the_content', $post->post_content );

	if ( $previous_post instanceof WP_Post ) {
		$post = $previous_post;
		setup_postdata( $post );
	} else {
		wp_reset_postdata();
	}

	return $content;
}

/**
 * Clean rendered content.
 */
function epd_clean_content( $content )
{
	$content = wp_strip_all_tags( $content, true );
	$content = html_entity_decode( $content, ENT_QUOTES, get_bloginfo( 'charset' ) );

	return trim( preg_replace( '/\s+/', ' ', $content ) );
}

/**
 * Get term names.
 */
function epd_get_term_names( $post_id, $taxonomy )
{
	$terms = get_the_terms( $post_id, $taxonomy );

	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return [];
	}

	return wp_list_pluck( $terms, 'name' );
}