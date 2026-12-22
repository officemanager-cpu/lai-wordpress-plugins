<?php
/**
 * What each page says about itself: title, description, whether it belongs in
 * search, and its picture.
 *
 * @package LAI_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A post's name in plain text, without a trailing dash. */
function lai_seo_name( $post ) {
	return preg_replace( '/\s*[–—-]+$/u', '', lai_seo_plain( $post->post_title ) );
}

/** Post types that can appear in search. */
function lai_seo_types() {
	return array_values( array_filter( array( 'page', 'post', 'tsml_meeting', 'tsml_location' ), 'post_type_exists' ) );
}

/** IDs of posts in those types, newest change first. */
function lai_seo_post_ids( $args = array() ) {
	return get_posts(
		array_merge(
			array(
				'post_type'        => lai_seo_types(),
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'orderby'          => 'modified',
				'fields'           => 'ids',
				'suppress_filters' => true,
			),
			$args
		)
	);
}

/** Post fields, also open to the block editor and the WordPress.com connector. */
function lai_seo_register_fields() {
	foreach ( array( 'post', 'page' ) as $type ) {
		foreach ( array( 'lai_seo_title', 'lai_seo_description', 'lai_seo_noindex' ) as $key ) {
			register_post_meta(
				$type,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => function ( $allowed, $meta_key, $post_id ) {
						return current_user_can( 'edit_post', $post_id );
					},
				)
			);
		}
	}
}
add_action( 'init', 'lai_seo_register_fields' );

/**
 * A page's setting as Rank Math has it.
 *
 * @param int    $id    Post.
 * @param string $field title, description or noindex.
 * @return string
 */
function lai_seo_rank_math_field( $id, $field ) {
	if ( 'noindex' === $field ) {
		$robots   = get_post_meta( $id, 'rank_math_robots', true );
		$sitemap  = get_option( 'rank-math-options-sitemap' );
		$excluded = is_array( $sitemap ) && ! empty( $sitemap['exclude_posts'] ) ? wp_parse_id_list( $sitemap['exclude_posts'] ) : array();
		return in_array( 'noindex', (array) $robots, true ) || in_array( (int) $id, $excluded, true ) ? '1' : '';
	}
	return lai_seo_expand( get_post_meta( $id, 'rank_math_' . $field, true ), $id );
}

/** A page's setting: ours once live, Rank Math's while waiting. */
function lai_seo_field( $id, $field ) {
	return get_option( 'lai_seo_live_since' ) ? (string) get_post_meta( $id, 'lai_seo_' . $field, true ) : lai_seo_rank_math_field( $id, $field );
}

/** True if this page must stay out of search. */
function lai_seo_hidden( $post ) {
	return '' !== $post->post_password
		|| 'publish' !== $post->post_status
		|| lai_seo_field( $post->ID, 'noindex' )
		|| has_shortcode( $post->post_content, 'lai_group_change_form' );
}

/**
 * A description written from the page itself, for pages without one.
 *
 * @param WP_Post $post Post.
 * @return string
 */
function lai_seo_auto_description( $post ) {
	if ( '' !== $post->post_password ) {
		return '';
	}
	if ( 'tsml_meeting' === $post->post_type ) {
		return lai_seo_meeting_description( $post->ID );
	}
	if ( 'tsml_location' === $post->post_type ) {
		return lai_seo_location_description( $post->ID );
	}
	if ( '' !== trim( $post->post_excerpt ) ) {
		return lai_seo_trim( lai_seo_plain( $post->post_excerpt ), 170 );
	}
	$title = lai_seo_name( $post );
	if ( 'post' === $post->post_type && 0 === stripos( $title, 'LAI Newsletter' ) ) {
		return $title . ': meeting spotlights, office notices, the Step and Tradition of the Month, and area A.A. news.';
	}
	return lai_seo_trim( lai_seo_plain( strip_shortcodes( $post->post_content ) ) );
}

/** The page's picture: featured, else first in the page, else the logo. */
function lai_seo_picture( $post = null ) {
	$id = $post ? (int) get_post_thumbnail_id( $post ) : 0;
	if ( ! $id && $post && '' === $post->post_password && preg_match( '/wp-image-(\d+)/', $post->post_content, $m ) ) {
		$id = (int) $m[1];
	}
	$logo = false;
	if ( ! $id || ! wp_attachment_is_image( $id ) ) {
		$id   = (int) lai_seo_facts()['logo_id'];
		$logo = true;
	}
	$src = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;
	if ( ! $src ) {
		return array();
	}
	return array(
		'url'    => $src[0],
		'width'  => (int) $src[1],
		'height' => (int) $src[2],
		'alt'    => $logo ? lai_seo_facts()['name'] . ' logo' : lai_seo_plain( get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
		'logo'   => $logo,
	);
}

/**
 * Everything the head needs for one post or page.
 *
 * @param int|WP_Post $post Post.
 * @return array
 */
function lai_seo_page( $post ) {
	$post   = get_post( $post );
	$title  = lai_seo_field( $post->ID, 'title' );
	$text   = '' === $post->post_password ? lai_seo_field( $post->ID, 'description' ) : '';
	$hidden = lai_seo_hidden( $post );
	return array(
		'id'          => $post->ID,
		'type'        => $post->post_type,
		'url'         => get_permalink( $post ),
		'title'       => $title ? $title : lai_seo_name( $post ) . ' - ' . get_bloginfo( 'name' ),
		'description' => $text ? $text : lai_seo_auto_description( $post ),
		'written'     => (bool) $text,
		'hidden'      => $hidden,
	);
}

/**
 * The same, for whatever page is being shown.
 *
 * @return array
 */
function lai_seo_current() {
	static $page = null;
	if ( null !== $page ) {
		return $page;
	}
	$site  = get_bloginfo( 'name' );
	$facts = lai_seo_facts();
	$paged = max( (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
	$page  = array( 'id' => 0, 'type' => '', 'url' => '', 'title' => '', 'description' => '', 'hidden' => false );

	if ( is_front_page() ) {
		$page = array_merge( $page, array( 'type' => 'home', 'url' => home_url( '/' ), 'title' => $facts['home_title'], 'description' => $facts['home_description'] ) );
	} elseif ( is_singular() ) {
		$page = lai_seo_page( get_queried_object() );
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		$link = get_term_link( $term );
		$text = lai_seo_plain( $term->description );
		$page = array_merge(
			$page,
			array(
				'type'        => 'list',
				'url'         => is_wp_error( $link ) ? '' : $link,
				'title'       => lai_seo_plain( $term->name ) . ' - ' . $site,
				'description' => $text ? lai_seo_trim( $text ) : lai_seo_plain( $term->name ) . ' posts from ' . $facts['name'] . '.',
				'hidden'      => ! is_category(),
			)
		);
	} elseif ( is_post_type_archive( 'tsml_meeting' ) ) {
		$page = array_merge(
			$page,
			array(
				'type'        => 'list',
				'url'         => get_post_type_archive_link( 'tsml_meeting' ),
				'title'       => 'Find an A.A. Meeting - ' . $site,
				'description' => 'Search A.A. meetings listed by ' . $facts['name'] . ' by day, time, town and type.',
			)
		);
	} elseif ( is_404() ) {
		$page = array_merge( $page, array( 'title' => 'Page Not Found - ' . $site, 'hidden' => true ) );
	} elseif ( is_search() ) {
		$page = array_merge( $page, array( 'title' => 'Search results for “' . lai_seo_plain( get_search_query( false ) ) . '” - ' . $site, 'hidden' => true ) );
	} else {
		$page['hidden'] = true;
	}
	if ( $paged > 1 && $page['url'] && ! is_singular() ) {
		$page['url']    = get_pagenum_link( $paged, false );
		$page['title'] .= ' - Page ' . $paged;
	}
	return $page;
}
