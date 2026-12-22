<?php
/**
 * "Add to calendar" (1.11.0): an .ics file for one date of an event (or every
 * date of a repeating one), and a Google Calendar link.
 *
 * No outside service is used: the .ics file comes from this site, and the
 * Google link only opens Google Calendar with the event filled in for the
 * visitor to save. Only published events are served. The file holds the
 * event's name, time, place and a link to its page; join links and the
 * description are left on the event page.
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Ics.
 */
class CEC_Ics {

	/** Query key: event ID. */
	const QUERY = 'cec_ics';

	/** Hook up the download. */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve' ), 1 );
	}

	/**
	 * Address of the .ics file.
	 *
	 * @param int    $id   Event ID.
	 * @param string $date Y-m-d of the date to add ('' = the event's own date).
	 * @param bool   $all  Every date of a repeating event.
	 * @return string
	 */
	public static function url( $id, $date = '', $all = false ) {
		$args = array( self::QUERY => (int) $id );
		if ( $all ) {
			$args['cec_all'] = 1;
		} elseif ( $date ) {
			$args['cec_date'] = $date;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Is this a published event anyone may see?
	 *
	 * @param int $id Event ID.
	 * @return bool
	 */
	private static function is_public_event( $id ) {
		$post = get_post( $id );
		return $post && CEC_POST_TYPE === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password;
	}

	/**
	 * Start and end of one date of an event, in the site's time zone.
	 *
	 * @param int    $id   Event ID.
	 * @param string $date Y-m-d ('' = the event's own date; for a repeating event the next date).
	 * @return array|null ['all_day' => bool, 'start' => DateTime, 'end' => DateTime] (all-day end is exclusive)
	 */
	public static function times( $id, $date = '' ) {
		$own_start = get_post_meta( $id, '_cec_start_date', true );
		$own_end   = get_post_meta( $id, '_cec_end_date', true );
		if ( ! $own_start ) {
			return null;
		}

		if ( CEC_Recurrence::is_repeating( $id ) ) {
			$occ = null;
			if ( $date && CEC_Display::valid_date( $date ) ) {
				foreach ( CEC_Recurrence::occurrences( $id, $date, $date ) as $o ) {
					if ( $o['start'] === $date ) {
						$occ = $o;
						break;
					}
				}
			} else {
				$occ = CEC_Recurrence::next_occurrence( $id, current_time( 'Y-m-d' ) );
			}
			if ( ! $occ ) {
				return null; // Not one of this event's dates.
			}
			$start_date = $occ['start'];
			$end_date   = ! empty( $occ['end'] ) ? $occ['end'] : $occ['start'];
		} else {
			if ( $date && $date !== $own_start ) {
				return null;
			}
			$start_date = $own_start;
			$end_date   = $own_end && $own_end >= $own_start ? $own_end : $own_start;
		}

		$tz         = wp_timezone();
		$start_time = get_post_meta( $id, '_cec_start_time', true );
		$end_time   = get_post_meta( $id, '_cec_end_time', true );
		$all_day    = '1' === get_post_meta( $id, '_cec_all_day', true ) || ! $start_time;

		if ( $all_day ) {
			return array(
				'all_day' => true,
				'start'   => new DateTime( $start_date . ' 00:00:00', $tz ),
				'end'     => new DateTime( CEC_Display::add_days( $end_date, 1 ) . ' 00:00:00', $tz ),
			);
		}

		// Same rules as the Google Calendar sync: no end time, or an end before the start, means one hour.
		$start = new DateTime( $start_date . ' ' . $start_time, $tz );
		$end   = new DateTime( $end_date . ' ' . ( $end_time ? $end_time : $start_time ), $tz );
		if ( $end <= $start ) {
			$end = clone $start;
			$end->modify( '+1 hour' );
		}
		return array(
			'all_day' => false,
			'start'   => $start,
			'end'     => $end,
		);
	}

	/**
	 * Place text: location name and address, or "Online".
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	private static function place( $id ) {
		if ( 'online' === CEC_Attendance::mode( $id ) ) {
			return __( 'Online', 'lai-events-calendar' );
		}
		$parts = array_filter(
			array(
				trim( (string) get_post_meta( $id, '_cec_location_name', true ) ),
				trim( preg_replace( '/\s*\R\s*/', ', ', (string) get_post_meta( $id, '_cec_address', true ) ) ),
			)
		);
		return implode( ', ', $parts );
	}

	/**
	 * Short description: where to find the details (and how to join, for online events).
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	private static function details( $id ) {
		/* translators: %s: event page address. */
		$text = sprintf( __( 'Details: %s', 'lai-events-calendar' ), get_permalink( $id ) );
		if ( CEC_Attendance::is_online( $id ) ) {
			$text .= "\n" . __( 'How to join online: see the event page.', 'lai-events-calendar' );
		}
		return $text;
	}

	/**
	 * Event name as plain text.
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	private static function title( $id ) {
		return html_entity_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Google Calendar "add event" link for one date.
	 *
	 * @param int    $id   Event ID.
	 * @param string $date Y-m-d ('' = own/next date).
	 * @return string '' if the date isn't one of the event's dates.
	 */
	public static function google_url( $id, $date = '' ) {
		$t = self::times( $id, $date );
		if ( ! $t ) {
			return '';
		}
		$fmt  = $t['all_day'] ? 'Ymd' : 'Ymd\THis';
		$args = array(
			'action'   => 'TEMPLATE',
			'text'     => self::title( $id ),
			'dates'    => $t['start']->format( $fmt ) . '/' . $t['end']->format( $fmt ),
			'details'  => self::details( $id ),
			'location' => self::place( $id ),
		);
		$tz = wp_timezone_string();
		if ( ! $t['all_day'] && preg_match( '#^[A-Za-z_]+/[A-Za-z_/\-]+$#', $tz ) ) {
			$args['ctz'] = $tz; // Times above are the site's local times.
		} elseif ( ! $t['all_day'] ) {
			// The site uses a plain UTC offset: send UTC times instead.
			$s = clone $t['start'];
			$e = clone $t['end'];
			$s->setTimezone( new DateTimeZone( 'UTC' ) );
			$e->setTimezone( new DateTimeZone( 'UTC' ) );
			$args['dates'] = $s->format( 'Ymd\THis\Z' ) . '/' . $e->format( 'Ymd\THis\Z' );
		}
		return 'https://calendar.google.com/calendar/render?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * "Add to my calendar" links for the event page.
	 *
	 * @param int    $id        Event ID.
	 * @param string $date      Y-m-d shown on the page.
	 * @param bool   $repeating Offer "Every date" too.
	 * @return string
	 */
	public static function links_html( $id, $date, $repeating = false ) {
		$gcal = self::google_url( $id, $date );
		if ( '' === $gcal ) {
			return '';
		}
		// LAI 1.0.1: one clear button that opens the choices (works without JavaScript).
		$out  = '<details class="cec-add-cal"><summary class="cec-btn cec-btn-secondary">' . esc_html__( 'Add to calendar', 'lai-events-calendar' ) . '</summary><div class="cec-add-cal-links">';
		$out .= '<a href="' . esc_url( self::url( $id, $date ) ) . '" rel="nofollow" download>' . esc_html__( 'Apple / Outlook (.ics)', 'lai-events-calendar' ) . '</a> ';
		$out .= '<a href="' . esc_url( $gcal ) . '" target="_blank" rel="noopener nofollow">' . esc_html__( 'Google Calendar', 'lai-events-calendar' )
			. '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'lai-events-calendar' ) . '</span></a>';
		if ( $repeating ) {
			$out .= ' <a href="' . esc_url( self::url( $id, '', true ) ) . '" rel="nofollow" download>' . esc_html__( 'Every date (.ics)', 'lai-events-calendar' ) . '</a>';
		}
		return $out . '</div></details>';
	}

	/**
	 * Send the .ics file when asked for one.
	 */
	public static function maybe_serve() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public, read-only download.
		if ( ! isset( $_GET[ self::QUERY ] ) ) {
			return;
		}
		$id   = absint( $_GET[ self::QUERY ] );
		$all  = ! empty( $_GET['cec_all'] );
		$date = isset( $_GET['cec_date'] ) ? sanitize_text_field( wp_unslash( $_GET['cec_date'] ) ) : '';
		// phpcs:enable
		if ( '' !== $date && ! CEC_Display::valid_date( $date ) ) {
			$date = '';
		}

		$body = ( $id && self::is_public_event( $id ) ) ? self::build( $id, $date, $all ) : '';
		if ( '' === $body ) {
			status_header( 404 );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo esc_html__( 'This event or date was not found.', 'lai-events-calendar' );
			exit;
		}

		$name = sanitize_file_name( get_post_field( 'post_name', $id ) . ( ! $all && $date ? '-' . $date : '' ) . '.ics' );
		status_header( 200 );
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Cache-Control: public, max-age=600' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar text, escaped by esc_text().
		exit;
	}

	/**
	 * Build the iCalendar text.
	 *
	 * @param int    $id   Event ID.
	 * @param string $date Y-m-d ('' = own/next date).
	 * @param bool   $all  Every date of a repeating event.
	 * @return string '' when there's nothing to send.
	 */
	public static function build( $id, $date = '', $all = false ) {
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Lancaster Area Intergroup//Events Calendar ' . CEC_VERSION . '//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
		);

		$common = array(
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			'SUMMARY:' . self::esc_text( self::title( $id ) ),
			'DESCRIPTION:' . self::esc_text( self::details( $id ) ),
			'URL:' . get_permalink( $id ),
		);
		$place = self::place( $id );
		if ( '' !== $place ) {
			$common[] = 'LOCATION:' . self::esc_text( $place );
		}

		if ( $all && CEC_Recurrence::is_repeating( $id ) ) {
			$event = self::series_lines( $id );
			if ( ! $event ) {
				return '';
			}
			if ( ! empty( $event['vtimezone'] ) ) {
				$lines = array_merge( $lines, $event['vtimezone'] );
			}
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:cec-' . (int) $id . '-series@' . $host;
			$lines   = array_merge( $lines, $common, $event['lines'] );
			$lines[] = 'END:VEVENT';
		} else {
			$t = self::times( $id, $date );
			if ( ! $t ) {
				return '';
			}
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:cec-' . (int) $id . '-' . $t['start']->format( 'Ymd' ) . '@' . $host;
			$lines   = array_merge( $lines, $common );
			if ( $t['all_day'] ) {
				$lines[] = 'DTSTART;VALUE=DATE:' . $t['start']->format( 'Ymd' );
				$lines[] = 'DTEND;VALUE=DATE:' . $t['end']->format( 'Ymd' );
			} else {
				// One date: UTC times work in every calendar app.
				$s = clone $t['start'];
				$e = clone $t['end'];
				$s->setTimezone( new DateTimeZone( 'UTC' ) );
				$e->setTimezone( new DateTimeZone( 'UTC' ) );
				$lines[] = 'DTSTART:' . $s->format( 'Ymd\THis\Z' );
				$lines[] = 'DTEND:' . $e->format( 'Ymd\THis\Z' );
			}
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", array_map( array( __CLASS__, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * DTSTART/DTEND/RRULE/EXDATE lines for every date of a repeating event.
	 * Timed events use the site's local time zone, so a 7 pm meeting stays at
	 * 7 pm across daylight saving changes.
	 *
	 * @param int $id Event ID.
	 * @return array|null ['lines' => string[], 'vtimezone' => string[]]
	 */
	private static function series_lines( $id ) {
		$rule_lines = CEC_Recurrence::google_recurrence( $id );
		$rule       = CEC_Recurrence::get_rule( $id );
		$first      = get_post_meta( $id, '_cec_start_date', true );
		if ( ! $rule_lines || ! $rule || ! $first ) {
			return null;
		}
		$own   = get_post_meta( $id, '_cec_end_date', true );
		$t     = self::times( $id, $first );
		if ( ! $t ) {
			// The first date was skipped: build the times from the stored values anyway.
			$t = self::times_for_first_date( $id, $first, $own );
		}
		$rrule = $rule_lines[0]; // "RRULE:..." (UNTIL already in UTC for timed events).

		if ( $t['all_day'] ) {
			// Google's lines are already date-based for all-day events.
			return array(
				'lines'     => array_merge(
					array(
						'DTSTART;VALUE=DATE:' . $t['start']->format( 'Ymd' ),
						'DTEND;VALUE=DATE:' . $t['end']->format( 'Ymd' ),
					),
					$rule_lines
				),
				'vtimezone' => array(),
			);
		}

		$tz_name = wp_timezone_string();
		if ( ! preg_match( '#^[A-Za-z_]+/[A-Za-z_/\-]+$#', $tz_name ) ) {
			// Plain UTC offset (no daylight saving): UTC times are exact.
			$s = clone $t['start'];
			$e = clone $t['end'];
			$s->setTimezone( new DateTimeZone( 'UTC' ) );
			$e->setTimezone( new DateTimeZone( 'UTC' ) );
			return array(
				'lines'     => array_merge( array( 'DTSTART:' . $s->format( 'Ymd\THis\Z' ), 'DTEND:' . $e->format( 'Ymd\THis\Z' ) ), $rule_lines ),
				'vtimezone' => array(),
			);
		}

		$lines = array(
			'DTSTART;TZID=' . $tz_name . ':' . $t['start']->format( 'Ymd\THis' ),
			'DTEND;TZID=' . $tz_name . ':' . $t['end']->format( 'Ymd\THis' ),
			$rrule,
		);
		if ( ! empty( $rule['skip'] ) ) {
			$time = $t['start']->format( 'His' );
			$skip = array();
			foreach ( $rule['skip'] as $d ) {
				if ( CEC_Display::valid_date( $d ) ) {
					$skip[] = str_replace( '-', '', $d ) . 'T' . $time;
				}
			}
			if ( $skip ) {
				$lines[] = 'EXDATE;TZID=' . $tz_name . ':' . implode( ',', $skip );
			}
		}
		return array(
			'lines'     => $lines,
			// Rules from the year before the first date, so that date is covered.
			'vtimezone' => self::vtimezone( wp_timezone(), (int) substr( $first, 0, 4 ) - 1 ),
		);
	}

	/**
	 * Times of the series' first date even when that date is skipped.
	 *
	 * @param int    $id    Event ID.
	 * @param string $first Y-m-d.
	 * @param string $own   Stored end date.
	 * @return array
	 */
	private static function times_for_first_date( $id, $first, $own ) {
		$tz         = wp_timezone();
		$start_time = get_post_meta( $id, '_cec_start_time', true );
		$end_time   = get_post_meta( $id, '_cec_end_time', true );
		$end_date   = $own && $own >= $first ? $own : $first;
		if ( '1' === get_post_meta( $id, '_cec_all_day', true ) || ! $start_time ) {
			return array(
				'all_day' => true,
				'start'   => new DateTime( $first . ' 00:00:00', $tz ),
				'end'     => new DateTime( CEC_Display::add_days( $end_date, 1 ) . ' 00:00:00', $tz ),
			);
		}
		$start = new DateTime( $first . ' ' . $start_time, $tz );
		$end   = new DateTime( $end_date . ' ' . ( $end_time ? $end_time : $start_time ), $tz );
		if ( $end <= $start ) {
			$end = clone $start;
			$end->modify( '+1 hour' );
		}
		return array(
			'all_day' => false,
			'start'   => $start,
			'end'     => $end,
		);
	}

	/**
	 * VTIMEZONE for a named time zone, with yearly daylight saving rules worked
	 * out from that zone's changes in one year (for example the 2nd Sunday of
	 * March and the 1st Sunday of November for America/New_York).
	 *
	 * @param DateTimeZone $tz   Zone.
	 * @param int          $year Year to read the rules from.
	 * @return string[]
	 */
	public static function vtimezone( DateTimeZone $tz, $year ) {
		$year  = max( 2008, min( 2100, (int) $year ) ); // US rules changed in 2007.
		$from  = gmmktime( 0, 0, 0, 1, 1, $year );
		$to    = gmmktime( 0, 0, 0, 1, 1, $year + 1 );
		$trans = $tz->getTransitions( $from, $to );
		$name  = $tz->getName();
		$out   = array( 'BEGIN:VTIMEZONE', 'TZID:' . $name );
		$days  = array( 'SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA' );

		$changes = array_slice( (array) $trans, 1 ); // The first entry is the state on Jan 1, not a change.
		if ( ! $changes ) {
			$offset = isset( $trans[0]['offset'] ) ? (int) $trans[0]['offset'] : 0;
			$abbr   = isset( $trans[0]['abbr'] ) ? $trans[0]['abbr'] : 'STD';
			return array_merge(
				$out,
				array(
					'BEGIN:STANDARD',
					'DTSTART:19700101T000000',
					'TZOFFSETFROM:' . self::offset( $offset ),
					'TZOFFSETTO:' . self::offset( $offset ),
					'TZNAME:' . $abbr,
					'END:STANDARD',
					'END:VTIMEZONE',
				)
			);
		}

		$prev = (int) $trans[0]['offset'];
		foreach ( $changes as $c ) {
			$local = gmdate( 'Y-m-d H:i:s', (int) $c['ts'] + $prev ); // Wall-clock time just before the change.
			$ts    = strtotime( $local . ' UTC' );
			$day   = (int) gmdate( 'j', $ts );
			$dim   = (int) gmdate( 't', $ts );
			$dow   = $days[ (int) gmdate( 'w', $ts ) ];
			$nth   = ( $day + 7 > $dim && $day > 21 ) ? '-1' : (string) (int) ceil( $day / 7 );
			$type  = ! empty( $c['isdst'] ) ? 'DAYLIGHT' : 'STANDARD';
			$out   = array_merge(
				$out,
				array(
					'BEGIN:' . $type,
					'DTSTART:' . gmdate( 'Ymd\THis', $ts ),
					'RRULE:FREQ=YEARLY;BYMONTH=' . (int) gmdate( 'n', $ts ) . ';BYDAY=' . $nth . $dow,
					'TZOFFSETFROM:' . self::offset( $prev ),
					'TZOFFSETTO:' . self::offset( (int) $c['offset'] ),
					'TZNAME:' . $c['abbr'],
					'END:' . $type,
				)
			);
			$prev = (int) $c['offset'];
		}
		$out[] = 'END:VTIMEZONE';
		return $out;
	}

	/**
	 * "-0500" style offset.
	 *
	 * @param int $seconds Offset.
	 * @return string
	 */
	private static function offset( $seconds ) {
		$sign = $seconds < 0 ? '-' : '+';
		$abs  = abs( $seconds );
		return $sign . sprintf( '%02d%02d', intdiv( $abs, 3600 ), intdiv( $abs % 3600, 60 ) );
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
		if ( strlen( $line ) <= 75 ) {
			return $line;
		}
		$parts = array();
		$first = true;
		while ( '' !== $line ) {
			$max   = $first ? 75 : 74; // Continuation lines start with a space.
			$chunk = function_exists( 'mb_strcut' ) ? mb_strcut( $line, 0, $max, 'UTF-8' ) : substr( $line, 0, $max );
			if ( '' === $chunk ) {
				$chunk = substr( $line, 0, $max );
			}
			$parts[] = $chunk;
			$line    = (string) substr( $line, strlen( $chunk ) );
			$first   = false;
		}
		return implode( "\r\n ", $parts );
	}
}
