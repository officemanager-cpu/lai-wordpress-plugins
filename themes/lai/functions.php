<?php
/**
 * LAI theme setup.
 *
 * Almost everything about how the site looks lives in theme.json.
 * This file only loads the stylesheets, adds the Donate and Get Involved
 * button styles, and groups LAI's own patterns together.
 *
 * @package LAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LAI_THEME_VERSION', wp_get_theme()->get( 'Version' ) );

/**
 * Stylesheets for visitors.
 */
function lai_enqueue_styles() {
	wp_enqueue_style( 'lai-style', get_stylesheet_uri(), array(), LAI_THEME_VERSION );
	// Dark mode follows the visitor's device setting. Public site only.
	wp_enqueue_style( 'lai-dark-mode', get_theme_file_uri( 'assets/css/dark-mode.css' ), array( 'lai-style' ), LAI_THEME_VERSION );
}
add_action( 'wp_enqueue_scripts', 'lai_enqueue_styles' );

/**
 * Same look inside the editor (light only).
 */
function lai_editor_setup() {
	add_editor_style( 'style.css' );
}
add_action( 'after_setup_theme', 'lai_editor_setup' );

/**
 * Tell browsers the site offers both light and dark colors.
 */
function lai_color_scheme_meta() {
	echo '<meta name="color-scheme" content="light dark">' . "\n";
}
add_action( 'wp_head', 'lai_color_scheme_meta', 1 );

/**
 * Button styles you can pick in the editor (Styles panel of a Button block).
 */
function lai_register_block_styles() {
	register_block_style(
		'core/button',
		array(
			'name'  => 'donate',
			'label' => __( 'Donate (red)', 'lai' ),
		)
	);
	register_block_style(
		'core/button',
		array(
			'name'  => 'get-involved',
			'label' => __( 'Get Involved (green)', 'lai' ),
		)
	);
}
add_action( 'init', 'lai_register_block_styles' );

/**
 * A pattern category so LAI's own patterns are easy to find.
 */
function lai_register_pattern_category() {
	register_block_pattern_category(
		'lai',
		array( 'label' => __( 'LAI', 'lai' ) )
	);
}
add_action( 'init', 'lai_register_pattern_category' );

/**
 * Category ID by slug, for the homepage news list. Returns 0 if not found.
 *
 * @param string $slug Category slug.
 * @return int
 */
function lai_category_id( $slug ) {
	$term = get_term_by( 'slug', $slug, 'category' );
	return $term ? (int) $term->term_id : 0;
}
