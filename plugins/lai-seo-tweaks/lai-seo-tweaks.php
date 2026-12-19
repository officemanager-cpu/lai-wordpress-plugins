<?php
/**
 * Plugin Name: LAI SEO Tweaks
 * Description: Small search-engine fixes for the LAI website. Turns off Rank Math's sitemap caching so the sitemap always lists current pages. Changes nothing on screen.
 * Version: 1.0.0
 * Author: Lancaster Area Intergroup
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LAI_SEO_TWEAKS_VERSION', '1.0.0' );

/*
 * Build Rank Math sitemaps fresh on every request.
 *
 * In December 2026 the page sitemap stayed stuck on a saved copy from late
 * November: new pages (such as /help-line/) were missing, and clearing Rank
 * Math transients, re-saving sitemap settings, toggling the Sitemap module and
 * clearing the WordPress.com caches did not refresh it. The site is small, so
 * building the sitemap on each request costs very little.
 */
add_filter( 'rank_math/sitemap/enable_caching', '__return_false' );
