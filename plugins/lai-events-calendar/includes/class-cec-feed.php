<?php
/**
 * Calendar subscription feed (1.11.3): every published event in one .ics
 * file that calendar apps (Apple Calendar, Google Calendar, Outlook) can
 * subscribe to and refresh by themselves.
 *
 * Address: /?cec_feed=ics
 *
 * Why: members' calendar apps were still subscribed to The Events Calendar's
 * old feed (?ical=1), which stopped working when that plugin was removed in
 * November 2026. The server sends those old feed addresses here.
 *
 * Each event is built by CEC_Ics, the same code as the "Add to my calendar"
 * links, so the feed holds exactly what those files hold: name, time, place
 * and a link to the event page. Join links and descriptions stay on the event
 * page. Repeating events are one entry with their repeat rule. Events that
 * ended more than 90 days ago are left out.
 *
 * The finished file is kept for an hour (and rebuilt as soon as an event
 * changes), so apps checking often don't load the site.
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Feed.
 */
class CEC_Feed {

	/** Query key and value: /?cec_feed=ics. */
	const QUERY = 'cec_feed';

	/** Stored copy of the finished file. */
	const CACHE_KEY = 'cec_ics_feed';

	/** Hook up. */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve' ), 1 );
		// Rebuild after any change to an event.
		add_action( 'save_post_' . CEC_POST_TYPE, array( __CLASS__, 'flush' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'flush_on_status' ), 10, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'flush' ) );
	}

	/**
	 * Address of the feed.
	 *
	 * @return string
	 */
	public static function url() {
		return add_query_arg( self::QUERY, 'ics', home_url( '/' ) );
	}

	/** Forget the stored copy. */
	public static function flush() {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Forget the stored copy when an event is published, unpublished or trashed.
	 *
	 * @param string  $new  New status.
	 * @param string  $old  Old status.
	 * @param WP_Post $post Post.
	 */
	public static function flush_on_status( $new, $old, $post ) {
		if ( $post && CEC_POST_TYPE === $post->post_type && $new !== $old ) {
			self::flush();
		}
	}

	/**
	 * IDs of the events in the feed: published, no password, not over more
	 * than $days_back days ago.
	 *
	 * @return int[]
	 */
	public static function event_ids() {
		$days_back = max( 0, (int) apply_filters( 'cec_ics_feed_days_back', 90 ) );
		$today     = current_time( 'Y-m-d' );
		$from      = gmdate( 'Y-m-d', strtotime( $today . ' -' . $days_back . ' days 12:00:00 UTC' ) );
		$far       = gmdate( 'Y-m-d', strtotime( $today . ' +' . ( CEC_Recurrence::MAX_YEARS + 1 ) . ' years 12:00:00 UTC' ) );

		$ids = get_posts(
			array(
				'post_type'        => CEC_POST_TYPE,
				'post_status'      => 'publish',
				'has_password'     => false,
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
			)
		);

		$keep = array();
		foreach ( (array) $ids as $id ) {
			$id = (int) $id;
			if ( CEC_Recurrence::is_repeating( $id ) ) {
				if ( CEC_Recurrence::occurrences( $id, $from, $far ) ) {
					$keep[] = $id;
				}
				continue;
			}
			$start = (string) get_post_meta( $id, '_cec_start_date', true );
			$end   = (string) get_post_meta( $id, '_cec_end_date', true );
			$last  = $end && $end >= $start ? $end : $start;
			if ( $start && $last >= $from ) {
				$keep[] = $id;
			}
		}
		return $keep;
	}

	/**
	 * The VEVENT lines of one CEC_Ics file (folded lines stay as they are).
	 *
	 * @param string $ics iCalendar text.
	 * @return string[]
	 */
	private static function vevent_lines( $ics ) {
		$out = array();
		$in  = false;
		foreach ( explode( "\r\n", (string) $ics ) as $line ) {
			if ( 'BEGIN:VEVENT' === $line ) {
				$in = true;
			}
			if ( $in ) {
				$out[] = $line;
			}
			if ( 'END:VEVENT' === $line ) {
				$in = false;
			}
		}
		return $in ? array() : $out; // An unfinished event is left out.
	}

	/**
	 * Build the whole feed.
	 *
	 * @return string
	 */
	public static function build() {
		$tz_name = wp_timezone_string();
		$named   = (bool) preg_match( '#^[A-Za-z_]+/[A-Za-z_/\-]+$#', $tz_name );
		$events  = array();
		$first   = 0;
		$tzid    = false;

		foreach ( self::event_ids() as $id ) {
			$repeating = CEC_Recurrence::is_repeating( $id );
			$lines     = self::vevent_lines( CEC_Ics::build( $id, '', $repeating ) );
			if ( ! $lines ) {
				continue;
			}
			$events = array_merge( $events, $lines );
			if ( $named && $repeating ) {
				foreach ( $lines as $l ) {
					if ( 0 === strpos( $l, 'DTSTART;TZID=' ) ) {
						$tzid = true;
						$year = (int) substr( (string) get_post_meta( $id, '_cec_start_date', true ), 0, 4 );
						if ( $year && ( ! $first || $year < $first ) ) {
							$first = $year;
						}
					}
				}
			}
		}

		$name  = (string) apply_filters( 'cec_ics_feed_name', __( 'LAI events', 'lai-events-calendar' ) );
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Lancaster Area Intergroup//Events Calendar ' . CEC_VERSION . '//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			self::fold( 'X-WR-CALNAME:' . self::esc_text( $name ) ),
			self::fold( 'X-WR-CALDESC:' . self::esc_text( __( 'Events from the calendar at', 'lai-events-calendar' ) . ' ' . home_url( '/events/' ) ) ),
			'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
			'X-PUBLISHED-TTL:PT1H',
		);
		if ( $named ) {
			$lines[] = 'X-WR-TIMEZONE:' . $tz_name;
		}
		if ( $tzid ) {
			// One time zone block for every repeating event (rules from the year before the earliest series).
			$lines = array_merge( $lines, CEC_Ics::vtimezone( wp_timezone(), $first - 1 ) );
		}
		$lines   = array_merge( $lines, $events );
		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", $lines ) . "\r\n";
	}

	/**
	 * The feed, from the stored copy when there is one.
	 *
	 * @return string
	 */
	public static function body() {
		$body = get_transient( self::CACHE_KEY );
		if ( ! is_string( $body ) || '' === $body ) {
			$body = self::build();
			set_transient( self::CACHE_KEY, $body, HOUR_IN_SECONDS );
		}
		return $body;
	}

	/**
	 * Send the feed when asked for it.
	 */
	public static function maybe_serve() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only feed.
		if ( ! isset( $_GET[ self::QUERY ] ) || 'ics' !== $_GET[ self::QUERY ] ) {
			return;
		}
		if ( ! apply_filters( 'cec_ics_feed_enabled', true ) ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}

		$body = self::body();
		$etag = '"' . md5( $body ) . '"';

		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="lai-events.ics"' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Cache-Control: public, max-age=900' );
		header( 'ETag: ' . $etag );

		$match = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? trim( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '' !== $match && $match === $etag ) {
			status_header( 304 );
			exit;
		}

		status_header( 200 );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar text, escaped by CEC_Ics and esc_text().
		exit;
	}

	/**
	 * Escape a TEXT value (RFC 5545 3.3.11).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function esc_text( $text ) {
		$text = str_replace( array( '\\', ';', ',' ), array( '\\\\', '\\;', '\\,' ), (string) $text );
		return str_replace( array( "\r\n", "\r", "\n" ), '\\n', $text );
	}

	/**
	 * Fold a line at 75 bytes without splitting a character (RFC 5545 3.1).
	 *
	 * @param string $line Line.
	 * @return string
	 */
	private static function fold( $line ) {
		$parts = array();
		$max   = 75;
		while ( strlen( $line ) > $max ) {
			$chunk = function_exists( 'mb_strcut' ) ? mb_strcut( $line, 0, $max, 'UTF-8' ) : substr( $line, 0, $max );
			if ( '' === $chunk ) {
				$chunk = substr( $line, 0, $max );
			}
			$parts[] = $chunk;
			$line    = (string) substr( $line, strlen( $chunk ) );
			$max     = 74; // Continuation lines start with a space.
		}
		$parts[] = $line;
		return implode( "\r\n ", $parts );
	}
}
