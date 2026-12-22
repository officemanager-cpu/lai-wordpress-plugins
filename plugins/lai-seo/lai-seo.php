<?php
/**
 * Plugin Name: LAI SEO
 * Description: Helps people looking for an A.A. meeting find LAI in search engines and AI assistants. Page titles and descriptions, office facts, meeting details, sitemap, llms.txt, redirects, a "page not found" log, and a freshness check. Waits quietly while Rank Math is on.
 * Version: 1.0.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Lancaster Area Intergroup
 * License: GPL-2.0-or-later
 *
 * @package LAI_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LAI_SEO_VERSION', '1.0.0' );

/**
 * True while Rank Math is on. The plugin then prints nothing for visitors, so
 * the two never double up; its dashboard page still previews what it would do.
 *
 * @return bool
 */
function lai_seo_standby() {
	return defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath', false );
}

foreach ( array( 'facts', 'meetings', 'pages', 'schema', 'head', 'files', 'redirects', 'indexnow', 'check', 'admin', 'abilities' ) as $lai_seo_file ) {
	require_once __DIR__ . '/inc/' . $lai_seo_file . '.php';
}
unset( $lai_seo_file );

/** Start the public side once every plugin has loaded, unless Rank Math is on. */
function lai_seo_start() {
	if ( lai_seo_standby() ) {
		return;
	}
	add_action( 'init', 'lai_seo_import_once', 99 );
	lai_seo_head_start();
	lai_seo_files_start();
	lai_seo_redirects_start();
	lai_seo_indexnow_start();
}
add_action( 'plugins_loaded', 'lai_seo_start', 20 );

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'lai_seo_indexnow_send' );
	}
);
