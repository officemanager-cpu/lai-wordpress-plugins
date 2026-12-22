<?php
/**
 * Meeting details from 12 Step Meeting List (read-only). Only the meeting
 * itself is used here: never a contact's name, phone or email.
 *
 * @package LAI_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every published meeting that has a day and time, in weekly order.
 *
 * @return array[]
 */
function lai_seo_meetings() {
	static $list = null;
	if ( null !== $list ) {
		return $list;
	}
	$list = array();
	if ( ! function_exists( 'tsml_get_meetings' ) ) {
		return $list;
	}
	foreach ( (array) tsml_get_meetings() as $m ) {
		if ( ! isset( $m['day'], $m['time'], $m['id'] ) || ! is_numeric( $m['day'] ) || ! isset( LAI_SEO_DAYS[ (int) $m['day'] ] ) || ! preg_match( '/^\d{2}:\d{2}$/', $m['time'] ) ) {
			continue;
		}
		$address = isset( $m['formatted_address'] ) ? $m['formatted_address'] : '';
		$parts   = array_map( 'trim', explode( ',', $address ) );
		$n       = count( $parts );
		$types   = isset( $m['types'] ) ? (array) $m['types'] : array();
		$list[]  = array(
			'id'          => (int) $m['id'],
			'name'        => lai_seo_plain( isset( $m['name'] ) ? $m['name'] : '' ),
			'url'         => isset( $m['url'] ) ? $m['url'] : '',
			'day'         => (int) $m['day'],
			'time'        => $m['time'],
			'end'         => isset( $m['end_time'] ) && preg_match( '/^\d{2}:\d{2}$/', $m['end_time'] ) ? $m['end_time'] : '',
			'location_id' => isset( $m['location_id'] ) ? (int) $m['location_id'] : 0,
			'location'    => rtrim( lai_seo_plain( isset( $m['location'] ) ? $m['location'] : '' ), ' .' ),
			'address'     => preg_replace( '/, USA$/', '', $address ),
			'street'      => $n >= 4 ? implode( ', ', array_slice( $parts, 0, $n - 3 ) ) : '',
			'town'        => $n >= 3 ? $parts[ $n - 3 ] : '',
			'state'       => $n >= 3 ? preg_replace( '/[^A-Z].*$/', '', $parts[ $n - 2 ] ) : '',
			'zip'         => $n >= 3 && preg_match( '/\d{5}/', $parts[ $n - 2 ], $z ) ? $z[0] : '',
			'kind'        => in_array( 'C', $types, true ) ? 'Closed' : ( in_array( 'O', $types, true ) ? 'Open' : '' ),
			'attend'      => isset( $m['attendance_option'] ) ? $m['attendance_option'] : 'in_person',
			'online_url'  => isset( $m['conference_url'] ) ? $m['conference_url'] : '',
		);
	}
	usort(
		$list,
		function ( $a, $b ) {
			return array( $a['day'], $a['time'], $a['name'] ) <=> array( $b['day'], $b['time'], $b['name'] );
		}
	);
	return $list;
}

/** One meeting by post ID, or null. */
function lai_seo_meeting( $id ) {
	foreach ( lai_seo_meetings() as $m ) {
		if ( $m['id'] === (int) $id ) {
			return $m;
		}
	}
	return null;
}

/** "Lancaster, Ohio". */
function lai_seo_meeting_town( $m ) {
	return $m['town'] ? $m['town'] . ( 'OH' === $m['state'] ? ', Ohio' : ( $m['state'] ? ', ' . $m['state'] : '' ) ) : '';
}

/** Description for one meeting's page. */
function lai_seo_meeting_description( $id ) {
	$m = lai_seo_meeting( $id );
	if ( ! $m ) {
		return '';
	}
	$town = lai_seo_meeting_town( $m );
	if ( 'inactive' === $m['attend'] ) {
		return lai_seo_trim( $m['name'] . ': this A.A. meeting' . ( $town ? ' in ' . $town : '' ) . ' is not meeting right now. See the meeting finder for others nearby.' );
	}
	$text = $m['name'] . ': ' . ( 'online' === $m['attend'] ? 'online A.A. meeting' : 'A.A. meeting' . ( $town ? ' in ' . $town : '' ) )
		. ', ' . LAI_SEO_DAYS[ $m['day'] ] . 's at ' . lai_seo_clock( $m['time'] );
	if ( 'online' !== $m['attend'] && $m['location'] ) {
		$text .= ', ' . $m['location'] . ( $m['street'] ? ', ' . $m['street'] : '' );
	}
	return lai_seo_trim( $text . '.' . ( $m['kind'] ? ' ' . $m['kind'] . ' meeting.' : '' ), 170 );
}

/** Description for a location's page. */
function lai_seo_location_description( $id ) {
	$times = array();
	$first = null;
	foreach ( lai_seo_meetings() as $m ) {
		if ( $m['location_id'] === (int) $id && 'inactive' !== $m['attend'] ) {
			$first   = $first ? $first : $m;
			$times[] = LAI_SEO_DAYS[ $m['day'] ] . ' ' . lai_seo_clock( $m['time'] );
		}
	}
	if ( ! $first ) {
		return '';
	}
	return lai_seo_trim( 'A.A. meetings at ' . $first['location'] . ( $first['address'] ? ', ' . $first['address'] : '' ) . ': ' . implode( '; ', $times ) . '.', 170 );
}

/**
 * The next time a weekly meeting starts, and when it ends if known.
 *
 * @param array                  $m   Meeting.
 * @param DateTimeImmutable|null $now For tests.
 * @return DateTimeImmutable[] [ start, end or null ]
 */
function lai_seo_next_meeting( $m, $now = null ) {
	$now   = $now ? $now : current_datetime();
	$ahead = ( $m['day'] - (int) $now->format( 'w' ) + 7 ) % 7;
	list( $h, $i ) = array_map( 'intval', explode( ':', $m['time'] ) );
	$start = $now->modify( "+$ahead days" )->setTime( $h, $i );
	if ( $start <= $now ) {
		$start = $start->modify( '+7 days' )->setTime( $h, $i );
	}
	$end = null;
	if ( $m['end'] ) {
		list( $h, $i ) = array_map( 'intval', explode( ':', $m['end'] ) );
		$end = $start->setTime( $h, $i );
		if ( $end <= $start ) {
			$end = $end->modify( '+1 day' );
		}
	}
	return array( $start, $end );
}

/** When any meeting, location or group last changed (GMT), or ''. */
function lai_seo_meetings_changed() {
	$changed = '';
	foreach ( array( 'tsml_meeting', 'tsml_location', 'tsml_group' ) as $type ) {
		if ( post_type_exists( $type ) ) {
			$changed = max( $changed, (string) get_lastpostmodified( 'gmt', $type ) );
		}
	}
	return $changed;
}

/** The page people use to find a meeting. */
function lai_seo_finder_url() {
	$page = get_page_by_path( 'meeting-finder' );
	if ( $page && 'publish' === $page->post_status ) {
		return get_permalink( $page );
	}
	return post_type_exists( 'tsml_meeting' ) ? (string) get_post_type_archive_link( 'tsml_meeting' ) : home_url( '/' );
}
