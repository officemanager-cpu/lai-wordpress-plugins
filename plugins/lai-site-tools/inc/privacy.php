<?php
/**
 * Account names stay off the public site (Tradition Twelve).
 *
 * Visitors can't see which accounts exist or the names on them:
 * - no users list in the site map (wp-sitemap-users-1.xml);
 * - author pages (/author/<name>/ and ?author=N) answer "Page not found"
 *   and never redirect to an account name;
 * - the REST API's user list (/wp-json/wp/v2/users) is for signed-in
 *   accounts only, so the block editor and the WordPress.com connector
 *   still work;
 * - link previews (oEmbed) leave out the author's name;
 * - feeds show "LAI" as the author.
 *
 * Adapted from the Area 53 Block theme 0.2.24.
 *
 * @package LAI_Site_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * No users list in the core site map.
 *
 * @param WP_Sitemaps_Provider|false $provider Provider.
 * @param string                     $name     Provider name.
 * @return WP_Sitemaps_Provider|false
 */
function lai_st_sitemap_no_users( $provider, $name ) {
	return ( 'users' === $name ) ? false : $provider;
}
add_filter( 'wp_sitemaps_add_provider', 'lai_st_sitemap_no_users', 10, 2 );

/**
 * Rank Math's own site map: leave out author pages too.
 */
add_filter( 'rank_math/sitemap/author/enabled', '__return_false' );

/**
 * Author pages answer "Page not found". Runs before WordPress's own redirect
 * (priority 10), so ?author=N never redirects to /author/<name>/.
 */
function lai_st_no_author_pages() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of the address.
	if ( is_author() || isset( $_GET['author'] ) ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
}
add_action( 'template_redirect', 'lai_st_no_author_pages', 1 );

/**
 * The REST API's user list is for signed-in accounts only.
 *
 * @param array $endpoints REST routes.
 * @return array
 */
function lai_st_rest_users_signed_in_only( $endpoints ) {
	if ( ! is_user_logged_in() ) {
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
	}
	return $endpoints;
}
add_filter( 'rest_endpoints', 'lai_st_rest_users_signed_in_only' );

/**
 * Link previews (oEmbed) leave out the author's name and author page.
 *
 * @param array $data oEmbed response data.
 * @return array
 */
function lai_st_oembed_no_author( $data ) {
	unset( $data['author_name'], $data['author_url'] );
	return $data;
}
add_filter( 'oembed_response_data', 'lai_st_oembed_no_author' );

/**
 * Feeds show "LAI" as the author instead of an account's name.
 *
 * @param string|null $name Author display name.
 * @return string|null
 */
function lai_st_feed_author( $name ) {
	return is_feed() ? 'LAI' : $name;
}
add_filter( 'the_author', 'lai_st_feed_author' );
