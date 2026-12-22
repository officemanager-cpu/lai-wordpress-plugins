<?php
/**
 * Files search engines and AI assistants read: the sitemap and llms.txt. Both
 * are written fresh on each request, so they always match the site. (Rank
 * Math's saved sitemap once went stale for weeks.)
 *
 * @package LAI_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Hook everything up (only when Rank Math is off). */
function lai_seo_files_start() {
	add_action( 'init', 'lai_seo_old_sitemap', 0 );
	add_action( 'parse_request', 'lai_seo_serve_file', 1 );
	add_filter( 'wp_sitemaps_enabled', '__return_false' );
	add_filter( 'robots_txt', 'lai_seo_robots_txt', 20 );
}

/** The path asked for, without the site's own folder: "llms.txt". */
function lai_seo_path() {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared with known names only.
	$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH );
	$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	return ltrim( 0 === strpos( $path, $base ) ? substr( $path, strlen( $base ) ) : $path, '/' );
}

/** The other sitemap addresses lead to ours, so there is only one. */
function lai_seo_old_sitemap() {
	if ( in_array( lai_seo_path(), array( 'sitemap.xml', 'wp-sitemap.xml' ), true ) ) {
		wp_safe_redirect( home_url( '/sitemap_index.xml' ), 301, 'LAI SEO' );
		exit;
	}
}

/** Name the sitemap in robots.txt. */
function lai_seo_robots_txt( $text ) {
	$line = 'Sitemap: ' . home_url( '/sitemap_index.xml' );
	return false === strpos( $text, $line ) && get_option( 'blog_public' ) ? rtrim( $text ) . "\n\n" . $line . "\n" : $text;
}

/** Send one of our files, if that is what was asked for. */
function lai_seo_serve_file() {
	$path = lai_seo_path();
	if ( 'llms.txt' === $path ) {
		$type = 'text/plain';
		$body = lai_seo_llms();
	} elseif ( 'sitemap_index.xml' === $path ) {
		$type = 'application/xml';
		$body = lai_seo_sitemap_index();
	} elseif ( preg_match( '/^([a-z_]+)-sitemap\.xml$/', $path, $m ) && array_key_exists( $m[1], lai_seo_sitemaps() ) ) {
		$type = 'application/xml';
		$body = lai_seo_sitemap( $m[1] );
	} elseif ( lai_seo_indexnow_key() . '.txt' === $path ) {
		$type = 'text/plain';
		$body = lai_seo_indexnow_key();
	} else {
		return;
	}
	status_header( 200 );
	header( "Content-Type: $type; charset=UTF-8" );
	header( 'Cache-Control: public, max-age=600' );
	header( 'X-Content-Type-Options: nosniff' );
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped as XML, or plain text.
	exit;
}

/**
 * What goes in each sitemap: name => [ [url, last change (GMT), picture], ... ].
 *
 * @return array
 */
function lai_seo_sitemaps() {
	static $maps = null;
	if ( null !== $maps ) {
		return $maps;
	}
	$maps     = array();
	$meetings = lai_seo_meetings_changed();
	$finder   = lai_seo_finder_url();
	$newest   = (string) get_lastpostmodified( 'gmt', 'post' );
	foreach ( lai_seo_types() as $type ) {
		$rows = array();
		if ( 'page' === $type ) {
			$rows[] = array( home_url( '/' ), max( $newest, (string) get_lastpostmodified( 'gmt', 'page' ) ), '' );
		} elseif ( 'tsml_meeting' === $type && get_post_type_archive_link( $type ) ) {
			$rows[] = array( get_post_type_archive_link( $type ), $meetings, '' );
		}
		foreach ( lai_seo_post_ids( array( 'post_type' => $type, 'fields' => '' ) ) as $post ) {
			if ( lai_seo_hidden( $post ) || ( 'page' === $type && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID ) ) {
				continue;
			}
			$url    = get_permalink( $post );
			$pic    = has_post_thumbnail( $post ) ? (string) wp_get_attachment_url( get_post_thumbnail_id( $post ) ) : '';
			$rows[] = array( $url, $url === $finder ? max( $meetings, $post->post_modified_gmt ) : $post->post_modified_gmt, $pic );
		}
		if ( $rows ) {
			$maps[ $type ] = $rows;
		}
	}
	$rows = array();
	foreach ( get_categories() as $cat ) {
		$last = get_posts( array( 'category' => $cat->term_id, 'numberposts' => 1, 'orderby' => 'modified' ) );
		if ( $last ) {
			$rows[] = array( get_category_link( $cat ), $last[0]->post_modified_gmt, '' );
		}
	}
	if ( $rows ) {
		$maps['category'] = $rows;
	}
	return $maps;
}

/** A GMT database time as sitemaps want it. */
function lai_seo_lastmod( $gmt ) {
	return $gmt && 0 !== strpos( $gmt, '0000' ) ? '<lastmod>' . esc_xml( str_replace( ' ', 'T', substr( $gmt, 0, 19 ) ) . '+00:00' ) . '</lastmod>' : '';
}

/** The list of sitemaps. */
function lai_seo_sitemap_index() {
	$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
	foreach ( lai_seo_sitemaps() as $name => $rows ) {
		$xml .= '<sitemap><loc>' . esc_xml( esc_url_raw( home_url( "/$name-sitemap.xml" ) ) ) . '</loc>' . lai_seo_lastmod( max( array_column( $rows, 1 ) ) ) . "</sitemap>\n";
	}
	return $xml . "</sitemapindex>\n";
}

/** One sitemap. */
function lai_seo_sitemap( $name ) {
	$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
	foreach ( lai_seo_sitemaps()[ $name ] as $row ) {
		$xml .= '<url><loc>' . esc_xml( esc_url_raw( $row[0] ) ) . '</loc>' . lai_seo_lastmod( $row[1] )
			. ( $row[2] ? '<image:image><image:loc>' . esc_xml( esc_url_raw( $row[2] ) ) . '</image:loc></image:image>' : '' ) . "</url>\n";
	}
	return $xml . "</urlset>\n";
}

/**
 * The llms.txt file: a short, current summary for AI assistants. Facts, every
 * meeting by day, the main pages and recent news titles; no post text, so
 * nothing copyrighted or personal is copied out.
 *
 * @return string
 */
function lai_seo_llms() {
	$f    = lai_seo_facts();
	$line = function ( $title, $url, $text = '' ) {
		return '- [' . str_replace( array( '[', ']' ), array( '(', ')' ), $title ) . '](' . $url . ')' . ( $text ? ': ' . $text : '' );
	};
	$out  = array( '# ' . $f['name'], '' );
	if ( $f['description'] ) {
		$out[] = '> ' . $f['description'];
		$out[] = '';
	}
	$out[]   = 'Updated: ' . wp_date( 'F j, Y' ) . '. This file is written from the live website. Meetings can change, so please link people to the meeting finder or give them the phone number.';
	$out[]   = '';
	$out[]   = '## Reach a person or find a meeting';
	$out[]   = '';
	$address = implode( ', ', array_filter( array( $f['street'], $f['city'], trim( $f['region'] . ' ' . $f['zip'] ) ) ) );
	foreach ( array(
		'Phone'          => $f['phone'] ? $f['phone'] . ( $f['phone_note'] ? ' (' . lcfirst( $f['phone_note'] ) . ')' : '' ) : '',
		'Meeting finder' => lai_seo_finder_url(),
		'Office'         => $address,
		'Email'          => $f['email'],
	) as $label => $value ) {
		if ( $value ) {
			$out[] = "- $label: $value";
		}
	}
	$hours = array();
	foreach ( $f['hours'] as $day => $text ) {
		$pairs = array_map(
			function ( $p ) {
				return lai_seo_clock( $p[0] ) . ' to ' . lai_seo_clock( $p[1] );
			},
			lai_seo_hour_pairs( $text )
		);
		$hours[] = $day . ' ' . ( $pairs ? implode( ' and ', $pairs ) : 'closed' );
	}
	if ( array_filter( $f['hours'] ) ) {
		$out[] = '- Office hours: ' . implode( '; ', $hours );
	}

	$day = -1;
	foreach ( lai_seo_meetings() as $m ) {
		if ( 'inactive' === $m['attend'] ) {
			continue;
		}
		if ( -1 === $day ) {
			array_push( $out, '', '## A.A. meetings every week' );
		}
		if ( $m['day'] !== $day ) {
			$day = $m['day'];
			array_push( $out, '', '### ' . LAI_SEO_DAYS[ $day ], '' );
		}
		$where = 'online' === $m['attend'] ? 'online' : implode( ', ', array_filter( array( $m['location'], $m['address'] ) ) );
		$out[] = $line( lai_seo_clock( $m['time'] ) . ' ' . $m['name'], $m['url'], $where . ( $m['kind'] ? '. ' . $m['kind'] . ' meeting' : '' ) . ( 'hybrid' === $m['attend'] ? ', also online' : '' ) );
	}

	array_push( $out, '', '## Main pages', '' );
	foreach ( lai_seo_post_ids( array( 'post_type' => 'page', 'orderby' => 'title', 'order' => 'ASC', 'fields' => '' ) ) as $post ) {
		if ( ! lai_seo_hidden( $post ) ) {
			$out[] = $line( lai_seo_name( $post ), get_permalink( $post ), lai_seo_page( $post )['description'] );
		}
	}
	array_push( $out, '', '## Recent news', '' );
	foreach ( get_posts( array( 'numberposts' => 15 ) ) as $post ) {
		if ( ! lai_seo_hidden( $post ) ) {
			$out[] = $line( lai_seo_name( $post ), get_permalink( $post ), get_the_date( 'F j, Y', $post ) );
		}
	}
	return implode( "\n", $out ) . "\n";
}
