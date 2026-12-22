<?php
/**
 * Office facts: one place for the details search engines and AI assistants
 * repeat (address, phone, hours). Starting values come from Rank Math.
 *
 * @package LAI_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const LAI_SEO_DAYS = array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' );

/** Blank settings. */
function lai_seo_blank_facts() {
	return array(
		'name'             => get_bloginfo( 'name' ),
		'alt_name'         => 'LAI',
		'description'      => '',
		'street'           => '',
		'city'             => '',
		'region'           => '',
		'zip'              => '',
		'phone'            => '',
		'phone_note'       => 'Answered 24 hours a day, 7 days a week',
		'email'            => '',
		'logo_id'          => 0,
		'hours'            => array_fill_keys( LAI_SEO_DAYS, '' ),
		'home_title'       => get_bloginfo( 'name' ),
		'home_description' => get_bloginfo( 'description' ),
		'google_verify'    => '',
		'new_window'       => 1,
		'confirmed'        => 0,
	);
}

/** The same facts as Rank Math has them now. */
function lai_seo_rank_math_facts() {
	$t    = get_option( 'rank-math-options-titles' );
	$g    = get_option( 'rank-math-options-general' );
	$t    = is_array( $t ) ? $t : array();
	$g    = is_array( $g ) ? $g : array();
	$addr = isset( $t['local_address'] ) && is_array( $t['local_address'] ) ? $t['local_address'] : array();
	$out  = array(
		'name'             => isset( $t['knowledgegraph_name'] ) ? $t['knowledgegraph_name'] : '',
		'alt_name'         => isset( $t['website_alternate_name'] ) ? $t['website_alternate_name'] : '',
		'description'      => isset( $t['organization_description'] ) ? $t['organization_description'] : '',
		'street'           => isset( $addr['streetAddress'] ) ? $addr['streetAddress'] : '',
		'city'             => isset( $addr['addressLocality'] ) ? $addr['addressLocality'] : '',
		'region'           => isset( $addr['addressRegion'] ) ? $addr['addressRegion'] : '',
		'zip'              => isset( $addr['postalCode'] ) ? $addr['postalCode'] : '',
		'phone'            => isset( $t['phone_numbers'][0]['number'] ) ? $t['phone_numbers'][0]['number'] : '',
		'email'            => isset( $t['email'] ) ? $t['email'] : '',
		'logo_id'          => isset( $t['knowledgegraph_logo_id'] ) ? (int) $t['knowledgegraph_logo_id'] : 0,
		'home_title'       => isset( $t['homepage_title'] ) ? lai_seo_expand( $t['homepage_title'] ) : '',
		'home_description' => isset( $t['homepage_description'] ) ? lai_seo_expand( $t['homepage_description'] ) : '',
		'google_verify'    => isset( $g['google_verify'] ) ? $g['google_verify'] : '',
	);
	$out  = array_filter( array_map( function ( $v ) {
		return is_scalar( $v ) ? $v : '';
	}, $out ) );
	if ( isset( $g['new_window_external_links'] ) ) {
		$out['new_window'] = in_array( $g['new_window_external_links'], array( true, 1, '1', 'on' ), true ) ? 1 : 0;
	}
	if ( ! empty( $t['opening_hours'] ) && is_array( $t['opening_hours'] ) ) {
		$out['hours'] = array_fill_keys( LAI_SEO_DAYS, '' );
		foreach ( $t['opening_hours'] as $row ) {
			if ( isset( $row['day'], $row['time'], $out['hours'][ $row['day'] ] ) ) {
				$out['hours'][ $row['day'] ] = trim( $out['hours'][ $row['day'] ] . ', ' . $row['time'], ', ' );
			}
		}
	}
	return $out;
}

/**
 * The facts in use: saved ones, else Rank Math's, else blanks.
 *
 * @return array
 */
function lai_seo_facts() {
	$saved = get_option( 'lai_seo_facts' );
	return array_merge( lai_seo_blank_facts(), is_array( $saved ) ? $saved : lai_seo_rank_math_facts() );
}

/**
 * Fill in the few Rank Math %variables% LAI's titles use; drop any others.
 *
 * @param string $text    Template.
 * @param int    $post_id Post, if any.
 * @return string
 */
function lai_seo_expand( $text, $post_id = 0 ) {
	$text = strtr(
		(string) $text,
		array(
			'%title%'    => $post_id ? get_post_field( 'post_title', $post_id, 'raw' ) : '',
			'%sep%'      => '-',
			'%sitename%' => get_bloginfo( 'name' ),
			'%sitedesc%' => get_bloginfo( 'description' ),
			'%excerpt%'  => $post_id ? get_post_field( 'post_excerpt', $post_id, 'raw' ) : '',
		)
	);
	return lai_seo_plain( preg_replace( '/%[a-z_]+(\([^)]*\))?%/i', '', $text ) );
}

/** Plain text on one line, with real characters instead of entities. */
function lai_seo_plain( $html ) {
	$text = preg_replace( '#<(script|style)\b.*?</\1>#is', ' ', (string) $html );
	$text = preg_replace( '/<!--.*?-->/s', ' ', $text );
	$text = preg_replace( '/<[^>]+>/', ' ', $text );
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = preg_replace( '/[\s\x{00A0}]+/u', ' ', $text );
	return trim( preg_replace( '/ ([,.;:!?])(?=\s|$)/u', '$1', (string) $text ) );
}

/** Cut to about $max characters at a word. */
function lai_seo_trim( $text, $max = 155 ) {
	if ( mb_strlen( $text ) <= $max ) {
		return $text;
	}
	$cut   = mb_substr( $text, 0, $max );
	$space = mb_strrpos( $cut, ' ' );
	return rtrim( $space ? mb_substr( $cut, 0, $space ) : $cut, " ,.;:-–—" ) . '…';
}

/**
 * Hours such as "17:00-19:00" or "9:00-12:00, 13:00-16:00" as pairs.
 *
 * @param string $text Hours for a day.
 * @return array[] [ [open, close], ... ] in 24-hour time.
 */
function lai_seo_hour_pairs( $text ) {
	preg_match_all( '/(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})/', (string) $text, $m, PREG_SET_ORDER );
	$pairs = array();
	foreach ( $m as $x ) {
		$pairs[] = array( sprintf( '%02d:%s', $x[1], $x[2] ), sprintf( '%02d:%s', $x[3], $x[4] ) );
	}
	return $pairs;
}

/** "17:00" as "5:00 pm". */
function lai_seo_clock( $time ) {
	$d = date_create_immutable_from_format( '!H:i', $time );
	return $d ? $d->format( 'g:i a' ) : '';
}

/**
 * Copy Rank Math's settings and each page's title, description and "keep out
 * of search" choice, once, the first time the site runs without Rank Math.
 * Rank Math's own data is left alone, so it can be switched back on.
 */
function lai_seo_import_once() {
	if ( get_option( 'lai_seo_live_since' ) ) {
		return;
	}
	update_option( 'lai_seo_live_since', time() );
	if ( ! is_array( get_option( 'lai_seo_facts' ) ) ) {
		update_option( 'lai_seo_facts', array_merge( lai_seo_blank_facts(), lai_seo_rank_math_facts() ) );
	}
	foreach ( lai_seo_post_ids( array( 'post_status' => array( 'publish', 'draft', 'private', 'future', 'pending' ) ) ) as $id ) {
		foreach ( array( 'title', 'description', 'noindex' ) as $field ) {
			$old = lai_seo_rank_math_field( $id, $field );
			if ( $old && ! metadata_exists( 'post', $id, 'lai_seo_' . $field ) ) {
				update_post_meta( $id, 'lai_seo_' . $field, wp_slash( $old ) );
			}
		}
	}
}
