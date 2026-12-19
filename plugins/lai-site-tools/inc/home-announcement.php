<?php
/**
 * Home page announcement.
 *
 * Right under the homepage welcome (the part with the logo and "Find a
 * Meeting"), the plugin shows the synced pattern "Home page announcement"
 * (Appearance > Editor > Patterns). Change it or take it down in the block
 * editor, with no theme or plugin update:
 * - change it: edit the pattern's words or button link;
 * - show it: publish the pattern;
 * - take it down: set the pattern to Draft (or move it to the Trash).
 *
 * The pattern is created once, as a Draft (so nothing shows until someone
 * publishes it), the first time someone opens wp-admin after the plugin is
 * turned on. After that it belongs to the site: plugin updates never change
 * or re-create it.
 *
 * The LAI theme marks its welcome section with the class "lai-home-welcome";
 * the announcement goes right after it, on the homepage only.
 *
 * Adapted from the Area 53 Block theme 0.2.33.
 *
 * @package LAI_Site_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Pattern address (post_name). */
const LAI_ST_ANNOUNCEMENT_SLUG = 'lai-home-announcement';

/**
 * Starting wording: a sample office notice, built from core blocks only.
 *
 * @return string Block markup.
 */
function lai_st_announcement_default() {
	return '<!-- wp:group {"className":"lai-text-links","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50","left":"var:preset|spacing|50","right":"var:preset|spacing|50"},"blockGap":"var:preset|spacing|30"}},"backgroundColor":"surface","layout":{"type":"constrained"}} -->' . "\n"
		. '<div class="wp-block-group lai-text-links has-surface-background-color has-background" style="padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50);padding-left:var(--wp--preset--spacing--50)"><!-- wp:paragraph {"align":"center","className":"lai-eyebrow"} -->' . "\n"
		. '<p class="has-text-align-center lai-eyebrow">Office notice</p>' . "\n"
		. '<!-- /wp:paragraph -->' . "\n\n"
		. '<!-- wp:heading {"textAlign":"center"} -->' . "\n"
		. '<h2 class="wp-block-heading has-text-align-center">Holiday hours at the LAI office</h2>' . "\n"
		. '<!-- /wp:heading -->' . "\n\n"
		. '<!-- wp:paragraph {"align":"center"} -->' . "\n"
		. '<p class="has-text-align-center">Replace this with your notice. Meetings at the office go on as usual, and the phone line is answered 24/7 at <a href="tel:7406534869">(740) 653-4869</a>.</p>' . "\n"
		. '<!-- /wp:paragraph --></div>' . "\n"
		. '<!-- /wp:group -->';
}

/**
 * The "Home page announcement" pattern, or null.
 *
 * @param string $status 'publish' for the one that shows, 'any' for any state.
 * @return WP_Post|null
 */
function lai_st_announcement_post( $status = 'publish' ) {
	$posts = get_posts(
		array(
			'post_type'        => 'wp_block',
			'name'             => LAI_ST_ANNOUNCEMENT_SLUG,
			'post_status'      => $status,
			'numberposts'      => 1,
			'suppress_filters' => true,
		)
	);
	return $posts ? $posts[0] : null;
}

/**
 * Create the pattern once, as a Draft. Runs in wp-admin.
 */
function lai_st_announcement_install() {
	if ( get_option( 'lai_st_announcement_pattern' ) || ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	if ( ! lai_st_announcement_post( 'any' ) ) {
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'wp_block',
					'post_status'  => 'draft',
					'post_name'    => LAI_ST_ANNOUNCEMENT_SLUG,
					'post_title'   => 'Home page announcement',
					'post_content' => lai_st_announcement_default(),
				)
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return;
		}
		if ( taxonomy_exists( 'wp_pattern_category' ) ) {
			wp_set_object_terms( $id, 'Home page', 'wp_pattern_category' );
		}
	}
	update_option( 'lai_st_announcement_pattern', 1, false );
}
add_action( 'admin_init', 'lai_st_announcement_install' );

/**
 * Show the published pattern right after the homepage welcome section.
 *
 * @param string $block_content Rendered block HTML.
 * @param array  $block         Parsed block.
 * @return string
 */
function lai_st_announcement_after_welcome( $block_content, $block ) {
	static $done = false;
	if ( $done || 'core/group' !== $block['blockName'] || ! is_front_page() ) {
		return $block_content;
	}
	$class = isset( $block['attrs']['className'] ) ? $block['attrs']['className'] : '';
	if ( false === strpos( $class, 'lai-home-welcome' ) ) {
		return $block_content;
	}
	$done    = true;
	$pattern = lai_st_announcement_post();
	if ( ! $pattern ) {
		return $block_content;
	}
	$html = do_blocks( '<!-- wp:block {"ref":' . (int) $pattern->ID . '} /-->' );
	if ( '' === trim( $html ) ) {
		return $block_content;
	}
	return $block_content . "\n" . '<div class="lai-home-announcement">' . $html . '</div>';
}
add_filter( 'render_block', 'lai_st_announcement_after_welcome', 10, 2 );

/**
 * Space around the announcement, so it sits as its own band.
 */
function lai_st_announcement_css() {
	if ( ! is_front_page() ) {
		return;
	}
	wp_register_style( 'lai-st-announcement', false, array(), LAI_ST_VERSION );
	wp_enqueue_style( 'lai-st-announcement' );
	wp_add_inline_style(
		'lai-st-announcement',
		'.lai-home-announcement{max-width:760px;margin:0 auto;padding:0 clamp(1rem,4vw,3rem) var(--wp--preset--spacing--60,3rem);box-sizing:content-box}'
	);
}
add_action( 'wp_enqueue_scripts', 'lai_st_announcement_css' );
