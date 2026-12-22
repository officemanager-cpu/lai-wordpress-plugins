<?php
/**
 * Tell Bing and the other IndexNow search engines when a page or meeting
 * changes, so they don't keep giving out the old details. Google doesn't take
 * part; it uses the sitemap. Only the changed addresses are sent.
 *
 * @package LAI_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Hook everything up (only when Rank Math is off). */
function lai_seo_indexnow_start() {
	add_action( 'transition_post_status', 'lai_seo_indexnow_watch', 10, 3 );
	add_action( 'lai_seo_indexnow_send', 'lai_seo_indexnow_send' );
}

/** The site's key. It is public by design: engines read it at /<key>.txt. */
function lai_seo_indexnow_key() {
	$key = get_option( 'lai_seo_indexnow_key' );
	if ( ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
		$key = bin2hex( random_bytes( 16 ) );
		update_option( 'lai_seo_indexnow_key', $key );
	}
	return $key;
}

/** Queue a page that was published, changed or taken down. */
function lai_seo_indexnow_watch( $new, $old, $post ) {
	if ( ( 'publish' !== $new && 'publish' !== $old ) || ! in_array( $post->post_type, lai_seo_types(), true ) || '' !== $post->post_password || lai_seo_field( $post->ID, 'noindex' ) ) {
		return;
	}
	$queue = (array) get_option( 'lai_seo_indexnow_queue', array() );
	$link  = $post;
	if ( 'publish' !== $new ) {
		$link              = clone $post;
		$link->post_status = 'publish';
		$link->post_name   = preg_replace( '/__trashed$/', '', $post->post_name );
	}
	$queue[] = get_permalink( $link );
	if ( 0 === strpos( $post->post_type, 'tsml_' ) ) {
		$queue[] = lai_seo_finder_url();
	}
	update_option( 'lai_seo_indexnow_queue', array_slice( array_values( array_unique( array_filter( $queue ) ) ), -500 ), false );
	if ( ! wp_next_scheduled( 'lai_seo_indexnow_send' ) ) {
		wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, 'lai_seo_indexnow_send' );
	}
}

/** Send the queue. */
function lai_seo_indexnow_send() {
	$urls = (array) get_option( 'lai_seo_indexnow_queue', array() );
	if ( ! $urls || ! get_option( 'blog_public' ) ) {
		return;
	}
	$key    = lai_seo_indexnow_key();
	$answer = wp_remote_post(
		'https://api.indexnow.org/indexnow',
		array(
			'timeout' => 15,
			'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'    => wp_json_encode(
				array(
					'host'        => wp_parse_url( home_url(), PHP_URL_HOST ),
					'key'         => $key,
					'keyLocation' => home_url( "/$key.txt" ),
					'urlList'     => array_values( $urls ),
				)
			),
		)
	);
	$code   = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
	update_option( 'lai_seo_indexnow_last', array( time(), $code, count( $urls ) ), false );
	if ( 200 === $code || 202 === $code ) {
		$left = array_values( array_diff( (array) get_option( 'lai_seo_indexnow_queue', array() ), $urls ) );
		update_option( 'lai_seo_indexnow_queue', $left, false );
	}
}
