<?php
/**
 * Public functions for themes (e.g. the Area 53 Block theme).
 *
 * Themes should use these instead of reading the plugin's data directly, so
 * the theme keeps working if the plugin's internals change.
 *
 *   if ( function_exists( 'cec_get_upcoming_events' ) ) {
 *       $events = cec_get_upcoming_events( array( 'count' => 6 ) );
 *   }
 *
 * Each event is an array:
 *   id        Event post ID (for get_permalink(), get_the_title() etc.)
 *   title     Plain-text title
 *   url       Event page address
 *   start     Unix timestamp of this date's start (site time zone); all-day events start at 00:00
 *   end       Unix timestamp of this date's end (0 if none)
 *   all_day   true / false
 *   venue     Location name ("Fellowship Hall"), may be ''
 *   address   Street address line, may be '' (always '' for online-only events)
 *   online    true if it looks like an online/Zoom event
 *   categories  Array of category slugs
 *   tags      Array of tag slugs (e.g. "district-13")
 *   attendance 'in_person', 'online' or 'hybrid' (1.10.0)
 *   join_url  "Join virtual meeting" link for online/hybrid events, or '' (1.10.0)
 *   repeats   Plain-language repeat rule ("Every month on the third Sunday"), or ''
 *   registration_url  Where the "Register" button goes for this date (a typed-in
 *             registration link, or the event page's registration form), or ''
 *             when there is none or registration has closed (11:59 PM on the
 *             date's last day). (1.9.7)
 *   registration_external  true if registration_url is on another site
 *
 * Repeating events appear once per date, each with that date's start.
 * Format dates with wp_date(), e.g. wp_date( 'M', $event['start'] ).
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'cec_get_upcoming_events' ) ) {
	/**
	 * Upcoming published events, soonest first.
	 *
	 * @param array $args {
	 *     @type int          $count    How many (default 6, max 50).
	 *     @type string|array $category Category slug(s) to include (any of them). Default all.
	 *                                  The Events Calendar's old slugs "district-meetings" and
	 *                                  "standing-committees" are understood too.
	 *     @type string|array $tag      Tag slug(s) to include (any of them), e.g. array( 'district-13', 'district-14' ).
	 *     @type string       $search   Only events whose title contains this text (e.g. "District 13").
	 *     @type string       $from     Start date Y-m-d (default today).
	 *     @type int          $days     How far ahead to look (default 365).
	 * }
	 * @return array[] Events (see file header).
	 */
	function cec_get_upcoming_events( $args = array() ) {
		$args  = wp_parse_args(
			$args,
			array(
				'count'    => 6,
				'category' => '',
				'tag'      => '',
				'search'   => '',
				'from'     => '',
				'days'     => 365,
			)
		);
		$count = max( 1, min( 50, (int) $args['count'] ) );
		$from  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $args['from'] ) ? $args['from'] : current_time( 'Y-m-d' );
		$to    = gmdate( 'Y-m-d', strtotime( $from . ' +' . max( 1, (int) $args['days'] ) . ' days' ) );

		$tax   = array();
		$query = array(
			'post_type'      => CEC_POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'no_found_rows'  => true,
			'fields'         => 'ids',
		);
		$cats = is_array( $args['category'] ) ? $args['category'] : explode( ',', (string) $args['category'] );
		$cats = array_filter( array_map( 'sanitize_title', $cats ) );
		if ( $cats ) {
			$tax[] = array(
				'taxonomy' => CEC_TAXONOMY,
				'field'    => 'slug',
				'terms'    => array_values( array_unique( $cats ) ),
			);
		}
		$tags = is_array( $args['tag'] ) ? $args['tag'] : explode( ',', (string) $args['tag'] );
		$tags = array_filter( array_map( 'sanitize_title', $tags ) );
		if ( $tags ) {
			$tax[] = array(
				'taxonomy' => 'post_tag',
				'field'    => 'slug',
				'terms'    => $tags,
			);
		}
		if ( ! empty( $tax ) ) {
			$query['tax_query'] = array_merge( array( 'relation' => 'AND' ), $tax ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}
		if ( '' !== trim( (string) $args['search'] ) ) {
			$query['s'] = sanitize_text_field( $args['search'] );
		}

		$tz   = wp_timezone();
		$rows = array();
		foreach ( get_posts( $query ) as $id ) {
			if ( '' !== trim( (string) $args['search'] ) && false === stripos( get_the_title( $id ), trim( (string) $args['search'] ) ) ) {
				continue; // Title only, not description.
			}
			foreach ( CEC_Recurrence::occurrences( $id, $from, $to ) as $occ ) {
				$rows[] = cec_api_row( $id, $occ, $tz );
			}
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return $a['start'] <=> $b['start'];
			}
		);
		// Drop dates that have already finished today.
		$now  = time();
		$rows = array_values(
			array_filter(
				$rows,
				static function ( $r ) use ( $now ) {
					return ( $r['end'] ? $r['end'] : $r['start'] + ( $r['all_day'] ? DAY_IN_SECONDS : HOUR_IN_SECONDS ) ) >= $now;
				}
			)
		);
		return array_slice( $rows, 0, $count );
	}
}

if ( ! function_exists( 'cec_get_next_event' ) ) {
	/**
	 * The next upcoming event matching the arguments, or null.
	 *
	 * @param array $args Same as cec_get_upcoming_events() (count is ignored).
	 * @return array|null
	 */
	function cec_get_next_event( $args = array() ) {
		$args['count'] = 1;
		$events        = cec_get_upcoming_events( $args );
		return $events ? $events[0] : null;
	}
}

if ( ! function_exists( 'cec_api_row' ) ) {
	/**
	 * Build one event row (internal helper).
	 *
	 * @param int          $id  Event ID.
	 * @param array        $occ ['start' => Y-m-d, 'end' => Y-m-d].
	 * @param DateTimeZone $tz  Site time zone.
	 * @return array
	 */
	function cec_api_row( $id, $occ, $tz ) {
		$all_day = '1' === get_post_meta( $id, '_cec_all_day', true );
		$stime   = $all_day ? '' : (string) get_post_meta( $id, '_cec_start_time', true );
		$etime   = $all_day ? '' : (string) get_post_meta( $id, '_cec_end_time', true );
		if ( ! $stime ) {
			$all_day = true;
		}
		$start = ( new DateTime( $occ['start'] . ' ' . ( $stime ? $stime : '00:00' ), $tz ) )->getTimestamp();
		$end   = 0;
		if ( $etime ) {
			$end = ( new DateTime( $occ['end'] . ' ' . $etime, $tz ) )->getTimestamp();
		} elseif ( $all_day ) {
			$end = ( new DateTime( $occ['end'] . ' 23:59:59', $tz ) )->getTimestamp();
		}
		$venue = (string) get_post_meta( $id, '_cec_location_name', true );
		$addr  = 'online' === CEC_Attendance::mode( $id ) ? '' : (string) get_post_meta( $id, '_cec_address', true );
		$slugs = wp_get_post_terms( $id, CEC_TAXONOMY, array( 'fields' => 'slugs' ) );
		$slugs = is_wp_error( $slugs ) ? array() : $slugs;
		$tags  = wp_get_post_terms( $id, 'post_tag', array( 'fields' => 'slugs' ) );
		$tags  = is_wp_error( $tags ) ? array() : $tags;
		$text  = strtolower( $venue . ' ' . $addr );
		$reg   = class_exists( 'CEC_Registration' ) ? CEC_Registration::for_date( $id, $occ['end'] ) : null;
		return array(
			'id'         => (int) $id,
			'title'      => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
			'url'        => (string) get_permalink( $id ),
			'start'      => $start,
			'end'        => $end,
			'all_day'    => $all_day,
			'venue'      => $venue,
			'address'    => $addr,
			'online'     => CEC_Attendance::is_online( $id ) || in_array( 'virtual', $slugs, true ) || false !== strpos( $text, 'zoom' ) || false !== strpos( $text, 'online' ),
			'attendance' => CEC_Attendance::mode( $id ),
			'join_url'   => CEC_Attendance::join_url( $id ),
			'categories' => $slugs,
			'tags'       => $tags,
			'repeats'    => CEC_Recurrence::describe( $id ),
			'registration_url'      => $reg ? $reg['url'] : '',
			'registration_external' => $reg ? (bool) $reg['external'] : false,
		);
	}
}
