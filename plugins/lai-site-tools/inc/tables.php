<?php
/**
 * Wide tables.
 *
 * Every table in page content gets a box that scrolls sideways, so nothing is
 * cut off at the right. Tables with five or more columns also stack as one
 * card per row on phones, with each cell labelled by its column heading.
 * The meeting finder, the meeting update form and admin screens are left alone.
 *
 * Adapted from the Area 53 Block theme (assets/js/tables.js).
 *
 * @package LAI_Site_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load the script and styles on pages and posts that have a table.
 */
function lai_st_tables_enqueue() {
	if ( ! is_singular() ) {
		return;
	}
	$post = get_post();
	if ( ! $post || false === stripos( $post->post_content, '<table' ) ) {
		return;
	}
	wp_enqueue_style( 'lai-st-tables', LAI_ST_URL . 'assets/tables.css', array(), LAI_ST_VERSION );
	wp_enqueue_script( 'lai-st-tables', LAI_ST_URL . 'assets/tables.js', array(), LAI_ST_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
}
add_action( 'wp_enqueue_scripts', 'lai_st_tables_enqueue' );
