<?php
/**
 * Redirects for moved pages, and a short list of addresses people asked for
 * that don't exist. The list keeps only the address, a count and a date:
 * nothing about the visitor.
 *
 * @package LAI_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Hook everything up (only when Rank Math is off). */
function lai_seo_redirects_start() {
	add_action( 'template_redirect', 'lai_seo_redirect', 0 );
	add_action( 'template_redirect', 'lai_seo_log_404', 999 );
}

/** "/Old-Page/?x=1" as "/old-page". */
function lai_seo_norm_path( $path ) {
	$path = (string) wp_parse_url( trim( (string) $path ), PHP_URL_PATH );
	return '/' . strtolower( trim( rawurldecode( $path ), '/' ) );
}

/**
 * Read "old new" lines. Lines that don't make sense, or loop, are dropped.
 *
 * @param string $text From the settings box.
 * @return array old path => new address
 */
function lai_seo_parse_redirects( $text ) {
	$list = array();
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	foreach ( preg_split( '/\R/', (string) $text ) as $line ) {
		$parts = preg_split( '/\s+/', trim( $line ) );
		if ( 2 !== count( $parts ) || ! preg_match( '#^(/(?!/)|https?://)#', $parts[1] ) ) {
			continue;
		}
		$from = lai_seo_norm_path( $parts[0] );
		$to   = esc_url_raw( $parts[1] );
		$same = '/' === $to[0] || wp_parse_url( $to, PHP_URL_HOST ) === $host;
		if ( '/' === $from || ! $to || ( $same && lai_seo_norm_path( $to ) === $from ) || 0 === strpos( $from, '/wp-' ) ) {
			continue;
		}
		$list[ $from ] = $to;
	}
	return $list;
}

/** Send a moved page's visitors to its new address. */
function lai_seo_redirect() {
	$list = get_option( 'lai_seo_redirects' );
	$from = lai_seo_norm_path( '/' . lai_seo_path() );
	if ( is_array( $list ) && isset( $list[ $from ] ) ) {
		$to = $list[ $from ];
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- set by an administrator.
		wp_redirect( '/' === $to[0] ? home_url( $to ) : $to, 301, 'LAI SEO' );
		exit;
	}
}

/** Note an address that wasn't found, leaving out scanners and file requests. */
function lai_seo_log_404() {
	if ( ! is_404() || is_user_logged_in() ) {
		return;
	}
	$path = lai_seo_norm_path( '/' . lai_seo_path() );
	if ( strlen( $path ) > 150 || preg_match( '#\.[a-z0-9]{2,5}$|^/(\.|wp-|wp/|cgi|author|feed|api|admin|login)|//|[<>"\'@{}\\\\]#', $path ) ) {
		return;
	}
	$log  = get_option( 'lai_seo_404' );
	$log  = is_array( $log ) ? $log : array();
	$hits = isset( $log[ $path ] ) ? $log[ $path ][0] + 1 : 1;
	unset( $log[ $path ] );
	$log[ $path ] = array( $hits, time() );
	update_option( 'lai_seo_404', array_slice( $log, -200, null, true ), false );
}

/** The list, most asked-for first. */
function lai_seo_404s() {
	$out = array();
	foreach ( (array) get_option( 'lai_seo_404', array() ) as $path => $row ) {
		$out[] = array( 'path' => (string) $path, 'hits' => (int) $row[0], 'last' => wp_date( 'Y-m-d', $row[1] ) );
	}
	usort( $out, function ( $a, $b ) {
		return array( $b['hits'], $b['last'] ) <=> array( $a['hits'], $a['last'] );
	} );
	return $out;
}
