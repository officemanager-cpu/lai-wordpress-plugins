<?php
/**
 * Repeating events.
 *
 * A repeat is stored on the event as one rule (post meta `_cec_repeat`):
 *   freq  weekly | biweekly | monthly_date | monthly_nth | monthly_last
 *   ends  never | until | count
 *   until Y-m-d (last possible date, inclusive) when ends = until
 *   count number of times, including the first, when ends = count
 *   skip  array of Y-m-d dates to leave out (holidays, room closed)
 *
 * The weekday, day of month and "second/last" are always taken from the
 * event's start date, the same way Google Calendar offers its choices.
 * Google stores the rule natively (RRULE), so phones and Google itself see a
 * proper repeating event; when Google sync is off the plugin expands dates itself.
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Recurrence.
 */
class CEC_Recurrence {

	/** Most times a "repeats N times" event may run. */
	const MAX_COUNT = 100;

	/** Furthest an "until" date may be from the start, in years. */
	const MAX_YEARS = 5;

	/** Safety limit on dates generated in one pass. */
	const MAX_STEPS = 3000;

	/**
	 * Singleton instance.
	 *
	 * @var CEC_Recurrence
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return CEC_Recurrence
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hook up the editor box.
	 */
	private function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		// After the main details save (10), before Google sync (20).
		add_action( 'save_post_' . CEC_POST_TYPE, array( $this, 'save_meta_box' ), 15, 2 );
	}

	/**
	 * Allowed repeat frequencies.
	 *
	 * @return string[]
	 */
	public static function frequencies() {
		return array( 'weekly', 'biweekly', 'monthly_date', 'monthly_nth', 'monthly_last' );
	}

	/**
	 * Is this one of the monthly frequencies (which can skip months)?
	 *
	 * @param string $freq Frequency.
	 * @return bool
	 */
	public static function is_monthly( $freq ) {
		return 0 === strpos( (string) $freq, 'monthly' );
	}

	/**
	 * Allowed "every N months" values.
	 *
	 * @return int[]
	 */
	public static function month_intervals() {
		return array( 1, 2, 3, 4, 6, 12 );
	}

	// -------------------------------------------------------------------------
	// Reading and validating a rule.
	// -------------------------------------------------------------------------

	/**
	 * The event's repeat rule, or null if it doesn't repeat.
	 *
	 * @param int $post_id Event ID.
	 * @return array|null
	 */
	public static function get_rule( $post_id ) {
		$rule = get_post_meta( $post_id, '_cec_repeat', true );
		if ( ! is_array( $rule ) || empty( $rule['freq'] ) || ! in_array( $rule['freq'], self::frequencies(), true ) ) {
			return null;
		}
		$rule = wp_parse_args(
			$rule,
			array(
				'ends'  => 'never',
				'until' => '',
				'count'    => 0,
				'skip'     => array(),
				'interval' => 1,
			)
		);
		$rule['skip']     = array_values( array_filter( (array) $rule['skip'] ) );
		$rule['interval'] = self::is_monthly( $rule['freq'] ) ? max( 1, min( 12, (int) $rule['interval'] ) ) : 1;
		return $rule;
	}

	/**
	 * Does this event repeat?
	 *
	 * @param int $post_id Event ID.
	 * @return bool
	 */
	public static function is_repeating( $post_id ) {
		return null !== self::get_rule( $post_id );
	}

	/**
	 * Week-of-month facts about a date: weekday, which occurrence (1-5), is it the last.
	 *
	 * @param string $date Y-m-d.
	 * @return array{dow:int,nth:int,last:bool,day:int}
	 */
	public static function date_facts( $date ) {
		$ts   = strtotime( $date . ' 12:00:00 UTC' );
		$day  = (int) gmdate( 'j', $ts );
		$dim  = (int) gmdate( 't', $ts );
		return array(
			'dow'  => (int) gmdate( 'w', $ts ), // 0 = Sunday.
			'nth'  => (int) ceil( $day / 7 ),
			'last' => ( $day + 7 ) > $dim,
			'day'  => $day,
		);
	}

	/**
	 * Check and clean a rule from form input. Returns [rule|null, errors[]].
	 *
	 * @param array  $in         Raw values: repeat, ends, until, count, skip (string or array).
	 * @param string $start_date Event start date, Y-m-d.
	 * @return array
	 */
	public static function sanitize_rule( $in, $start_date ) {
		$freq = isset( $in['repeat'] ) ? sanitize_key( $in['repeat'] ) : '';
		if ( '' === $freq || 'none' === $freq ) {
			return array( null, array() );
		}

		$errors = array();
		if ( ! in_array( $freq, self::frequencies(), true ) ) {
			return array( null, array( __( 'Please choose how often the event repeats.', 'lai-events-calendar' ) ) );
		}
		if ( ! $start_date ) {
			return array( null, array( __( 'Please choose a start date for the repeating event.', 'lai-events-calendar' ) ) );
		}

		$facts = self::date_facts( $start_date );
		if ( 'monthly_last' === $freq && ! $facts['last'] ) {
			$errors[] = __( '“Last weekday of the month” only works when the start date is in the last week of its month. Please pick a different repeat option.', 'lai-events-calendar' );
		}
		if ( 'monthly_nth' === $freq && $facts['nth'] > 4 ) {
			$errors[] = __( 'Not every month has a fifth week. Please choose “last” instead.', 'lai-events-calendar' );
		}

		$ends  = isset( $in['ends'] ) ? sanitize_key( $in['ends'] ) : 'never';
		$until = '';
		$count = 0;
		if ( 'until' === $ends ) {
			$until = isset( $in['until'] ) ? CEC_Post_Type::sanitize_date( $in['until'] ) : '';
			$max   = gmdate( 'Y-m-d', strtotime( $start_date . ' +' . self::MAX_YEARS . ' years' ) );
			if ( ! $until ) {
				$errors[] = __( 'Please choose the date the repeating event ends.', 'lai-events-calendar' );
			} elseif ( $until <= $start_date ) {
				$errors[] = __( 'The repeat end date needs to be after the start date.', 'lai-events-calendar' );
			} elseif ( $until > $max ) {
				/* translators: %d: number of years. */
				$errors[] = sprintf( __( 'Please choose a repeat end date within %d years of the start.', 'lai-events-calendar' ), self::MAX_YEARS );
			}
		} elseif ( 'count' === $ends ) {
			$count = isset( $in['count'] ) ? absint( $in['count'] ) : 0;
			if ( $count < 2 || $count > self::MAX_COUNT ) {
				/* translators: %d: maximum number of times. */
				$errors[] = sprintf( __( 'Please enter how many times it happens, from 2 to %d.', 'lai-events-calendar' ), self::MAX_COUNT );
			}
		} else {
			$ends = 'never';
		}

		$skip = array();
		if ( isset( $in['skip'] ) ) {
			$raw = is_array( $in['skip'] ) ? $in['skip'] : preg_split( '/[\s,;]+/', (string) $in['skip'] );
			foreach ( $raw as $d ) {
				$d = CEC_Post_Type::sanitize_date( trim( $d ) );
				if ( $d && $d > $start_date ) {
					$skip[ $d ] = $d;
				}
			}
			ksort( $skip );
			$skip = array_values( array_slice( $skip, 0, 100 ) );
		}

		$interval = 1;
		if ( self::is_monthly( $freq ) && isset( $in['interval'] ) ) {
			$interval = (int) $in['interval'];
			if ( ! in_array( $interval, self::month_intervals(), true ) ) {
				$interval = 1;
			}
		}

		if ( $errors ) {
			return array( null, $errors );
		}

		return array(
			array(
				'freq'     => $freq,
				'ends'     => $ends,
				'until'    => $until,
				'count'    => $count,
				'skip'     => $skip,
				'interval' => $interval,
			),
			array(),
		);
	}

	/**
	 * Save (or clear) an event's rule.
	 *
	 * @param int        $post_id Event ID.
	 * @param array|null $rule    Clean rule, or null for "doesn't repeat".
	 */
	public static function save_rule( $post_id, $rule ) {
		if ( $rule ) {
			update_post_meta( $post_id, '_cec_repeat', $rule );
		} else {
			delete_post_meta( $post_id, '_cec_repeat' );
		}
	}

	// -------------------------------------------------------------------------
	// Plain-language description.
	// -------------------------------------------------------------------------

	/**
	 * Ordinal word for 1-4.
	 *
	 * @param int $n Number.
	 * @return string
	 */
	private static function ordinal( $n ) {
		$words = array(
			1 => __( 'first', 'lai-events-calendar' ),
			2 => __( 'second', 'lai-events-calendar' ),
			3 => __( 'third', 'lai-events-calendar' ),
			4 => __( 'fourth', 'lai-events-calendar' ),
			5 => __( 'fifth', 'lai-events-calendar' ),
		);
		return isset( $words[ $n ] ) ? $words[ $n ] : (string) $n;
	}

	/**
	 * Weekday name for 0-6 (Sunday = 0), in the site's language.
	 *
	 * @param int $dow Day of week.
	 * @return string
	 */
	private static function weekday_name( $dow ) {
		global $wp_locale;
		return $wp_locale ? $wp_locale->get_weekday( $dow ) : gmdate( 'l', strtotime( "Sunday +{$dow} days" ) );
	}

	/**
	 * Label for one frequency, based on a start date (used in menus too).
	 *
	 * @param string $freq       Frequency.
	 * @param string $start_date Y-m-d.
	 * @return string
	 */
	public static function freq_label( $freq, $start_date ) {
		if ( ! $start_date ) {
			$generic = array(
				'weekly'       => __( 'Every week, on the same weekday', 'lai-events-calendar' ),
				'biweekly'     => __( 'Every other week, on the same weekday', 'lai-events-calendar' ),
				'monthly_date' => __( 'Every month, on the same date', 'lai-events-calendar' ),
				'monthly_nth'  => __( 'Every month, on the same weekday (e.g. second Sunday)', 'lai-events-calendar' ),
				'monthly_last' => __( 'Every month, on the last weekday (e.g. last Friday)', 'lai-events-calendar' ),
			);
			return isset( $generic[ $freq ] ) ? $generic[ $freq ] : '';
		}
		$f   = self::date_facts( $start_date );
		$day = self::weekday_name( $f['dow'] );
		switch ( $freq ) {
			case 'weekly':
				/* translators: %s: weekday. */
				return sprintf( __( 'Every week on %s', 'lai-events-calendar' ), $day );
			case 'biweekly':
				/* translators: %s: weekday. */
				return sprintf( __( 'Every other week on %s', 'lai-events-calendar' ), $day );
			case 'monthly_date':
				/* translators: %d: day of month. */
				return sprintf( __( 'Every month on day %d', 'lai-events-calendar' ), $f['day'] );
			case 'monthly_nth':
				/* translators: 1: ordinal (second), 2: weekday. */
				return sprintf( __( 'Every month on the %1$s %2$s', 'lai-events-calendar' ), self::ordinal( $f['nth'] ), $day );
			case 'monthly_last':
				/* translators: %s: weekday. */
				return sprintf( __( 'Every month on the last %s', 'lai-events-calendar' ), $day );
		}
		return '';
	}

	/**
	 * Full description, e.g. "Every month on the second Sunday, until June 30, 2027".
	 *
	 * @param int $post_id Event ID.
	 * @return string Empty if it doesn't repeat.
	 */
	public static function describe( $post_id ) {
		$rule = self::get_rule( $post_id );
		if ( ! $rule ) {
			return '';
		}
		$start = get_post_meta( $post_id, '_cec_start_date', true );
		$out   = self::freq_label( $rule['freq'], $start );
		if ( $rule['interval'] > 1 ) {
			/* translators: %d: number of months. */
			$out = preg_replace( '/^' . preg_quote( __( 'Every month', 'lai-events-calendar' ), '/' ) . '/', sprintf( __( 'Every %d months', 'lai-events-calendar' ), $rule['interval'] ), $out );
		}
		if ( 'until' === $rule['ends'] && $rule['until'] ) {
			/* translators: %s: date. */
			$out .= ', ' . sprintf( __( 'until %s', 'lai-events-calendar' ), date_i18n( get_option( 'date_format', 'F j, Y' ), strtotime( $rule['until'] ) ) );
		} elseif ( 'count' === $rule['ends'] && $rule['count'] ) {
			/* translators: %d: number of times. */
			$out .= ', ' . sprintf( _n( '%d time', '%d times', $rule['count'], 'lai-events-calendar' ), $rule['count'] );
		}
		if ( ! empty( $rule['skip'] ) ) {
			/* translators: %d: number of skipped dates. */
			$out .= ' ' . sprintf( _n( '(%d date skipped)', '(%d dates skipped)', count( $rule['skip'] ), 'lai-events-calendar' ), count( $rule['skip'] ) );
		}
		return $out;
	}

	// -------------------------------------------------------------------------
	// Dates.
	// -------------------------------------------------------------------------

	/**
	 * The date a rule produces in a given month, or '' if that month has none.
	 *
	 * @param string $freq  monthly_* frequency.
	 * @param array  $facts date_facts() of the start date.
	 * @param int    $y     Year.
	 * @param int    $m     Month 1-12.
	 * @return string
	 */
	private static function date_in_month( $freq, $facts, $y, $m ) {
		$dim = (int) gmdate( 't', gmmktime( 12, 0, 0, $m, 1, $y ) );
		if ( 'monthly_date' === $freq ) {
			return $facts['day'] <= $dim ? sprintf( '%04d-%02d-%02d', $y, $m, $facts['day'] ) : '';
		}
		if ( 'monthly_nth' === $freq ) {
			$first_dow = (int) gmdate( 'w', gmmktime( 12, 0, 0, $m, 1, $y ) );
			$day       = 1 + ( ( $facts['dow'] - $first_dow + 7 ) % 7 ) + 7 * ( $facts['nth'] - 1 );
			return $day <= $dim ? sprintf( '%04d-%02d-%02d', $y, $m, $day ) : '';
		}
		// monthly_last.
		$last_dow = (int) gmdate( 'w', gmmktime( 12, 0, 0, $m, $dim, $y ) );
		$day      = $dim - ( ( $last_dow - $facts['dow'] + 7 ) % 7 );
		return sprintf( '%04d-%02d-%02d', $y, $m, $day );
	}

	/**
	 * Every start date the rule produces, in order, up to $to (inclusive).
	 * Includes skipped dates' positions in the count, as Google does.
	 *
	 * @param string $start Event start date, Y-m-d.
	 * @param array  $rule  Rule.
	 * @param string $to    Y-m-d upper bound.
	 * @return string[]
	 */
	public static function series_dates( $start, $rule, $to ) {
		$dates = array();
		$limit = 'until' === $rule['ends'] && $rule['until'] ? min( $to, $rule['until'] ) : $to;
		$max_n = 'count' === $rule['ends'] ? (int) $rule['count'] : PHP_INT_MAX;
		$steps = 0;

		if ( in_array( $rule['freq'], array( 'weekly', 'biweekly' ), true ) ) {
			$step = 'weekly' === $rule['freq'] ? 7 : 14;
			$ts   = strtotime( $start . ' 12:00:00 UTC' );
			while ( $steps++ < self::MAX_STEPS && count( $dates ) < $max_n ) {
				$d = gmdate( 'Y-m-d', $ts );
				if ( $d > $limit ) {
					break;
				}
				$dates[] = $d;
				$ts     += $step * DAY_IN_SECONDS;
			}
		} else {
			$facts = self::date_facts( $start );
			$y     = (int) substr( $start, 0, 4 );
			$m     = (int) substr( $start, 5, 2 );
			while ( $steps++ < self::MAX_STEPS && count( $dates ) < $max_n ) {
				if ( sprintf( '%04d-%02d-01', $y, $m ) > $limit ) {
					break;
				}
				$d = self::date_in_month( $rule['freq'], $facts, $y, $m );
				if ( $d && $d >= $start && $d <= $limit ) {
					$dates[] = $d;
				}
				$m += max( 1, (int) $rule['interval'] );
				while ( $m > 12 ) {
					$m -= 12;
					++$y;
				}
			}
		}

		if ( ! empty( $rule['skip'] ) ) {
			$dates = array_values( array_diff( $dates, $rule['skip'] ) );
		}
		return $dates;
	}

	/**
	 * Occurrences touching a date range: [ ['start' => Y-m-d, 'end' => Y-m-d], ... ].
	 *
	 * @param int    $post_id Event ID.
	 * @param string $from    Y-m-d.
	 * @param string $to      Y-m-d.
	 * @return array[]
	 */
	public static function occurrences( $post_id, $from, $to ) {
		$start = get_post_meta( $post_id, '_cec_start_date', true );
		$end   = get_post_meta( $post_id, '_cec_end_date', true );
		$rule  = self::get_rule( $post_id );
		if ( ! $start ) {
			return array();
		}
		$length = $end && $end > $start ? (int) round( ( strtotime( $end ) - strtotime( $start ) ) / DAY_IN_SECONDS ) : 0;
		$dates  = $rule ? self::series_dates( $start, $rule, $to ) : array( $start );
		$out    = array();
		foreach ( $dates as $d ) {
			$e = $length ? gmdate( 'Y-m-d', strtotime( $d . " +{$length} days 12:00:00 UTC" ) ) : $d;
			if ( $e >= $from && $d <= $to ) {
				$out[] = array(
					'start' => $d,
					'end'   => $e,
				);
			}
		}
		return $out;
	}

	/**
	 * The next occurrence on or after a date (an ongoing multi-day one counts).
	 *
	 * @param int    $post_id Event ID.
	 * @param string $from    Y-m-d.
	 * @return array|null ['start','end'] or null if the series is over.
	 */
	public static function next_occurrence( $post_id, $from ) {
		$far  = gmdate( 'Y-m-d', strtotime( $from . ' +' . ( self::MAX_YEARS + 1 ) . ' years' ) );
		$occ  = self::occurrences( $post_id, $from, $far );
		return $occ ? $occ[0] : null;
	}

	// -------------------------------------------------------------------------
	// Google Calendar.
	// -------------------------------------------------------------------------

	/**
	 * Google "recurrence" lines for an event, or an empty array.
	 *
	 * @param int $post_id Event ID.
	 * @return string[]
	 */
	public static function google_recurrence( $post_id ) {
		$rule = self::get_rule( $post_id );
		if ( ! $rule ) {
			return array();
		}
		$start   = get_post_meta( $post_id, '_cec_start_date', true );
		$time    = get_post_meta( $post_id, '_cec_start_time', true );
		$all_day = '1' === get_post_meta( $post_id, '_cec_all_day', true ) || ! $time;
		$f       = self::date_facts( $start );
		$days    = array( 'SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA' );
		$byday   = $days[ $f['dow'] ];

		switch ( $rule['freq'] ) {
			case 'weekly':
				$r = 'FREQ=WEEKLY;BYDAY=' . $byday;
				break;
			case 'biweekly':
				$r = 'FREQ=WEEKLY;INTERVAL=2;BYDAY=' . $byday;
				break;
			case 'monthly_date':
				$r = 'FREQ=MONTHLY;BYMONTHDAY=' . $f['day'];
				break;
			case 'monthly_nth':
				$r = 'FREQ=MONTHLY;BYDAY=' . $f['nth'] . $byday;
				break;
			default:
				$r = 'FREQ=MONTHLY;BYDAY=-1' . $byday;
		}

		if ( self::is_monthly( $rule['freq'] ) && $rule['interval'] > 1 ) {
			$r = str_replace( 'FREQ=MONTHLY;', 'FREQ=MONTHLY;INTERVAL=' . (int) $rule['interval'] . ';', $r );
		}

		if ( 'count' === $rule['ends'] && $rule['count'] ) {
			$r .= ';COUNT=' . (int) $rule['count'];
		} elseif ( 'until' === $rule['ends'] && $rule['until'] ) {
			if ( $all_day ) {
				$r .= ';UNTIL=' . str_replace( '-', '', $rule['until'] );
			} else {
				// Timed events need UNTIL in UTC: the end of that local day.
				$dt = new DateTime( $rule['until'] . ' 23:59:59', wp_timezone() );
				$dt->setTimezone( new DateTimeZone( 'UTC' ) );
				$r .= ';UNTIL=' . $dt->format( 'Ymd\THis\Z' );
			}
		}

		$lines = array( 'RRULE:' . $r );

		if ( ! empty( $rule['skip'] ) ) {
			if ( $all_day ) {
				$lines[] = 'EXDATE;VALUE=DATE:' . implode( ',', array_map( static function ( $d ) {
					return str_replace( '-', '', $d );
				}, $rule['skip'] ) );
			} else {
				$utc = array();
				foreach ( $rule['skip'] as $d ) {
					$dt = new DateTime( $d . ' ' . $time, wp_timezone() );
					$dt->setTimezone( new DateTimeZone( 'UTC' ) );
					$utc[] = $dt->format( 'Ymd\THis\Z' );
				}
				$lines[] = 'EXDATE:' . implode( ',', $utc );
			}
		}
		return $lines;
	}

	// -------------------------------------------------------------------------
	// Fields (shared by the public form and the editor).
	// -------------------------------------------------------------------------

	/**
	 * Render the repeat fields.
	 *
	 * @param array  $v          Current values: repeat, ends, until, count, skip.
	 * @param string $start_date Current start date (for labels), may be ''.
	 * @param bool   $editor     True in the admin editor (adds "skip dates").
	 */
	public static function render_fields( $v, $start_date, $editor = false ) {
		$v = wp_parse_args(
			$v,
			array(
				'repeat' => '',
				'ends'   => 'never',
				'until'  => '',
				'count'    => '',
				'skip'     => '',
				'interval' => 1,
			)
		);
		$facts = $start_date ? self::date_facts( $start_date ) : null;
		self::enqueue_script();
		?>
		<fieldset class="cec-repeat" data-cec-repeat>
			<legend><?php esc_html_e( 'Does it repeat?', 'lai-events-calendar' ); ?></legend>
			<div class="cec-field">
				<label for="cec_repeat"><?php esc_html_e( 'Repeats', 'lai-events-calendar' ); ?></label>
				<select id="cec_repeat" name="cec_repeat">
					<option value="none"><?php esc_html_e( 'Does not repeat', 'lai-events-calendar' ); ?></option>
					<?php foreach ( self::frequencies() as $freq ) : ?>
						<?php
						$hidden = $facts && ( ( 'monthly_last' === $freq && ! $facts['last'] ) || ( 'monthly_nth' === $freq && $facts['nth'] > 4 ) );
						?>
						<option value="<?php echo esc_attr( $freq ); ?>" <?php selected( $v['repeat'], $freq ); ?> <?php echo $hidden ? 'hidden disabled' : ''; ?>><?php echo esc_html( self::freq_label( $freq, $start_date ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="cec-help"><?php esc_html_e( 'For regular meetings, such as a monthly potluck or district meeting. The weekday and date come from the start date above.', 'lai-events-calendar' ); ?></p>
			</div>
			<div class="cec-field" data-cec-repeat-interval <?php echo self::is_monthly( $v['repeat'] ) ? '' : 'hidden'; ?>>
				<label for="cec_repeat_interval"><?php esc_html_e( 'How often', 'lai-events-calendar' ); ?></label>
				<select id="cec_repeat_interval" name="cec_repeat_interval">
					<?php foreach ( self::month_intervals() as $n ) : ?>
						<option value="<?php echo (int) $n; ?>" <?php selected( (int) $v['interval'], $n ); ?>>
							<?php
							echo esc_html( 1 === $n ? __( 'Every month', 'lai-events-calendar' ) : ( 12 === $n ? __( 'Once a year', 'lai-events-calendar' ) : sprintf( /* translators: %d: months. */ __( 'Every %d months', 'lai-events-calendar' ), $n ) ) );
							?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="cec-repeat-ends" data-cec-repeat-ends <?php echo ( '' === $v['repeat'] || 'none' === $v['repeat'] ) ? 'hidden' : ''; ?>>
				<div class="cec-field">
					<label for="cec_repeat_ends"><?php esc_html_e( 'Ends', 'lai-events-calendar' ); ?></label>
					<select id="cec_repeat_ends" name="cec_repeat_ends">
						<option value="never" <?php selected( $v['ends'], 'never' ); ?>><?php esc_html_e( 'No end date', 'lai-events-calendar' ); ?></option>
						<option value="until" <?php selected( $v['ends'], 'until' ); ?>><?php esc_html_e( 'On a date', 'lai-events-calendar' ); ?></option>
						<option value="count" <?php selected( $v['ends'], 'count' ); ?>><?php esc_html_e( 'After a number of times', 'lai-events-calendar' ); ?></option>
					</select>
				</div>
				<div class="cec-field" data-cec-repeat-until <?php echo 'until' === $v['ends'] ? '' : 'hidden'; ?>>
					<label for="cec_repeat_until"><?php esc_html_e( 'Last date it could happen', 'lai-events-calendar' ); ?></label>
					<input type="date" id="cec_repeat_until" name="cec_repeat_until" value="<?php echo esc_attr( $v['until'] ); ?>">
				</div>
				<div class="cec-field" data-cec-repeat-count <?php echo 'count' === $v['ends'] ? '' : 'hidden'; ?>>
					<label for="cec_repeat_count"><?php esc_html_e( 'Number of times (including the first)', 'lai-events-calendar' ); ?></label>
					<input type="number" id="cec_repeat_count" name="cec_repeat_count" min="2" max="<?php echo (int) self::MAX_COUNT; ?>" step="1" value="<?php echo esc_attr( $v['count'] ); ?>">
				</div>
				<?php if ( $editor ) : ?>
					<div class="cec-field">
						<label for="cec_repeat_skip"><?php esc_html_e( 'Skip these dates', 'lai-events-calendar' ); ?></label>
						<textarea id="cec_repeat_skip" name="cec_repeat_skip" rows="3" placeholder="2026-12-27"><?php echo esc_textarea( is_array( $v['skip'] ) ? implode( "\n", $v['skip'] ) : $v['skip'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One date per line (YYYY-MM-DD), for holidays or when the room is closed.', 'lai-events-calendar' ); ?></p>
					</div>
				<?php endif; ?>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Load the small script that labels the choices from the start date.
	 */
	private static function enqueue_script() {
		if ( wp_script_is( 'cec-repeat', 'enqueued' ) ) {
			return;
		}
		global $wp_locale;
		$days = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$days[] = self::weekday_name( $i );
		}
		wp_enqueue_script( 'cec-repeat', CEC_PLUGIN_URL . 'assets/js/repeat.js', array(), CEC_VERSION, true );
		wp_localize_script(
			'cec-repeat',
			'cecRepeat',
			array(
				'days'     => $days,
				'ordinals' => array(
					1 => self::ordinal( 1 ),
					2 => self::ordinal( 2 ),
					3 => self::ordinal( 3 ),
					4 => self::ordinal( 4 ),
				),
				// Used in the repeat menu; the placeholders are filled in by the script.
				'labels'   => array(
					/* translators: %s: day of the week, e.g. Tuesday. */
					'weekly'       => __( 'Every week on %s', 'lai-events-calendar' ),
					/* translators: %s: day of the week, e.g. Tuesday. */
					'biweekly'     => __( 'Every other week on %s', 'lai-events-calendar' ),
					/* translators: %d: day of the month, 1 to 31. */
					'monthly_date' => __( 'Every month on day %d', 'lai-events-calendar' ),
					/* translators: 1: ordinal such as "second", 2: day of the week, e.g. Tuesday. */
					'monthly_nth'  => __( 'Every month on the %1$s %2$s', 'lai-events-calendar' ),
					/* translators: %s: day of the week, e.g. Tuesday. */
					'monthly_last' => __( 'Every month on the last %s', 'lai-events-calendar' ),
				),
				'generic'  => array(
					'weekly'       => self::freq_label( 'weekly', '' ),
					'biweekly'     => self::freq_label( 'biweekly', '' ),
					'monthly_date' => self::freq_label( 'monthly_date', '' ),
					'monthly_nth'  => self::freq_label( 'monthly_nth', '' ),
					'monthly_last' => self::freq_label( 'monthly_last', '' ),
				),
			)
		);
	}

	/**
	 * Read the repeat fields from $_POST into the shape sanitize_rule() expects.
	 *
	 * @return array
	 */
	public static function input_from_post() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- callers verify nonces.
		return array(
			'repeat' => isset( $_POST['cec_repeat'] ) ? sanitize_key( wp_unslash( $_POST['cec_repeat'] ) ) : '',
			'ends'   => isset( $_POST['cec_repeat_ends'] ) ? sanitize_key( wp_unslash( $_POST['cec_repeat_ends'] ) ) : 'never',
			'until'  => isset( $_POST['cec_repeat_until'] ) ? sanitize_text_field( wp_unslash( $_POST['cec_repeat_until'] ) ) : '',
			'count'  => isset( $_POST['cec_repeat_count'] ) ? absint( $_POST['cec_repeat_count'] ) : '',
			'interval' => isset( $_POST['cec_repeat_interval'] ) ? absint( $_POST['cec_repeat_interval'] ) : 1,
			'skip'   => isset( $_POST['cec_repeat_skip'] ) ? sanitize_textarea_field( wp_unslash( $_POST['cec_repeat_skip'] ) ) : '',
		);
		// phpcs:enable
	}

	// -------------------------------------------------------------------------
	// Editor box.
	// -------------------------------------------------------------------------

	/**
	 * Register the "Repeats" box.
	 */
	public function add_meta_box() {
		add_meta_box( 'cec_event_repeat', __( 'Repeats', 'lai-events-calendar' ), array( $this, 'render_meta_box' ), CEC_POST_TYPE, 'normal', 'default' );
	}

	/**
	 * Render the "Repeats" box.
	 *
	 * @param WP_Post $post Event.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'cec_repeat_box_' . $post->ID, 'cec_repeat_box_nonce' );
		$rule  = self::get_rule( $post->ID );
		$start = get_post_meta( $post->ID, '_cec_start_date', true );
		$err   = get_transient( 'cec_repeat_err_' . $post->ID );
		if ( $err ) {
			delete_transient( 'cec_repeat_err_' . $post->ID );
			echo '<div class="notice notice-error inline"><p>' . esc_html( implode( ' ', (array) $err ) ) . '</p></div>';
		}
		if ( $rule ) {
			echo '<p><strong>' . esc_html( self::describe( $post->ID ) ) . '</strong></p>';
		}
		self::render_fields(
			$rule ? array(
				'repeat' => $rule['freq'],
				'ends'   => $rule['ends'],
				'until'  => $rule['until'],
				'count'    => $rule['count'] ? $rule['count'] : '',
				'skip'     => $rule['skip'],
				'interval' => $rule['interval'],
			) : array(),
			$start,
			true
		);
		echo '<p class="description">' . esc_html__( 'The weekday and date are taken from the start date. Labels update after you save if you change the start date. To change a single date in a series, add it to “Skip these dates” and create a separate one-time event.', 'lai-events-calendar' ) . '</p>';
	}

	/**
	 * Save the "Repeats" box.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public function save_meta_box( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['cec_repeat_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cec_repeat_box_nonce'] ) ), 'cec_repeat_box_' . $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$start = get_post_meta( $post_id, '_cec_start_date', true );
		list( $rule, $errors ) = self::sanitize_rule( self::input_from_post(), $start );
		if ( $errors ) {
			// Keep the existing rule and explain on reload.
			set_transient( 'cec_repeat_err_' . $post_id, $errors, 5 * MINUTE_IN_SECONDS );
			return;
		}
		self::save_rule( $post_id, $rule );
	}
}
