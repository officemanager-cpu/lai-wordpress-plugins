<?php
/**
 * Front-end display: [cec_calendar] (Month, Week, Day, List and Photo views since
 * 1.11.0) and [cec_events_list] upcoming list.
 * Only approved (published) events are shown. Colorblind-friendly throughout.
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Display.
 */
class CEC_Display {

	/**
	 * Singleton instance.
	 *
	 * @var CEC_Display
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return CEC_Display
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hook everything up.
	 */
	private function __construct() {
		add_shortcode( 'cec_calendar', array( $this, 'render_calendar' ) );
		add_shortcode( 'cec_events_list', array( $this, 'render_list' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );

		// Show the event details on the single event page, whatever the theme.
		add_filter( 'the_content', array( $this, 'single_event_content' ) );

		// 1.10.3: optional text for the website button ("Draft agenda", "Flyer and details" ...).
		add_action( 'add_meta_boxes', array( $this, 'add_website_label_box' ) );
		add_action( 'save_post_' . CEC_POST_TYPE, array( $this, 'save_website_label_box' ), 10, 2 );

		// 1.11.0: other views, other dates and searches of the calendar page are
		// copies of the same page; ask search engines not to list them.
		add_filter( 'wp_robots', array( $this, 'robots_for_calendar_views' ) );

		// 1.11.11: calendar dates outside the window answer "not found" (stops endless crawling).
		add_action( 'template_redirect', array( $this, 'not_found_outside_window' ), 5 );
	}

	/** Days back from today the calendar will show (1.11.11). Filter: cec_calendar_window. */
	const WINDOW_BACK = 366;

	/** Days ahead of today the calendar will show (1.11.11). */
	const WINDOW_AHEAD = 731;

	/**
	 * First and last day the calendar pages will show (1.11.11).
	 *
	 * Before 1.11.11 any date from 1970 to 2100 had its own page, each with a
	 * "Next" and "Previous" link, so a crawler that follows every link never ran
	 * out of pages (week of 12/09/2026: over 500,000 nameless requests).
	 *
	 * @return array array( 'min' => Y-m-d, 'max' => Y-m-d )
	 */
	public static function date_window() {
		$today  = current_time( 'Y-m-d' );
		$window = array(
			'min' => self::add_days( $today, -self::WINDOW_BACK ),
			'max' => self::add_days( $today, self::WINDOW_AHEAD ),
		);
		$window = (array) apply_filters( 'cec_calendar_window', $window, $today );
		return array(
			'min' => isset( $window['min'] ) && self::valid_date( $window['min'] ) ? $window['min'] : self::add_days( $today, -self::WINDOW_BACK ),
			'max' => isset( $window['max'] ) && self::valid_date( $window['max'] ) ? $window['max'] : self::add_days( $today, self::WINDOW_AHEAD ),
		);
	}

	/**
	 * Is a calendar link's date inside the window? For Month view the whole month
	 * counts: it is inside if any of its days are.
	 *
	 * @param string $date  Y-m-d.
	 * @param bool   $month True for a month (cec_month).
	 * @return bool
	 */
	public static function in_window( $date, $month = false ) {
		$w = self::date_window();
		if ( $month ) {
			$first = substr( $date, 0, 7 ) . '-01';
			$last  = substr( $date, 0, 7 ) . '-' . gmdate( 't', strtotime( $first . ' 12:00:00 UTC' ) );
			return $last >= $w['min'] && $first <= $w['max'];
		}
		return $date >= $w['min'] && $date <= $w['max'];
	}

	/**
	 * 1.11.11: a calendar address with a date outside the window, or a date that
	 * isn't a real date, answers "not found" (404) instead of a full page.
	 * Addresses without cec_date / cec_month are not touched.
	 */
	public function not_found_outside_window() {
		// Calendar-file (.ics) links carry their own cec_date; that file is served separately.
		if ( is_admin() || ( class_exists( 'CEC_Ics' ) && isset( $_GET[ CEC_Ics::QUERY ] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only display choice.
		$date  = isset( $_GET['cec_date'] ) ? ( is_string( $_GET['cec_date'] ) ? sanitize_text_field( wp_unslash( $_GET['cec_date'] ) ) : 'x' ) : null;
		$month = isset( $_GET['cec_month'] ) ? ( is_string( $_GET['cec_month'] ) ? sanitize_text_field( wp_unslash( $_GET['cec_month'] ) ) : 'x' ) : null;
		// phpcs:enable
		$bad = false;
		if ( null !== $date && '' !== $date ) {
			$bad = ! self::valid_date( $date ) || ! self::in_window( $date );
		}
		if ( ! $bad && null !== $month && '' !== $month ) {
			$bad = ! preg_match( '/^\d{4}-\d{2}$/', $month ) || ! self::valid_date( $month . '-01' ) || ! self::in_window( $month . '-01', true );
		}
		if ( ! $bad ) {
			return;
		}
		global $wp_query;
		if ( $wp_query instanceof WP_Query ) {
			$wp_query->set_404();
		}
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Add "noindex, follow" when the calendar page shows another view, date or search.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public function robots_for_calendar_views( $robots ) {
		foreach ( array( 'cec_view', 'cec_date', 'cec_q', 'cec_cat' ) as $key ) {
			if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$robots['noindex'] = true;
				if ( empty( $robots['nofollow'] ) ) {
					$robots['follow'] = true;
				}
				break;
			}
		}
		return $robots;
	}

	/** Post meta key for the website button text (1.10.3). */
	const WEBSITE_LABEL = '_cec_event_url_label';

	/** Longest button text kept. */
	const WEBSITE_LABEL_MAX = 40;

	/**
	 * Text for the event's website button: the text typed in the editor, or $default.
	 *
	 * @param int    $id      Event ID.
	 * @param string $default Text when none was typed.
	 * @return string
	 */
	public static function website_label( $id, $default ) {
		$label = trim( (string) get_post_meta( $id, self::WEBSITE_LABEL, true ) );
		return '' !== $label ? $label : $default;
	}

	/**
	 * Does a link go to another site? (Links on this site open in the same tab.)
	 *
	 * @param string $url Link.
	 * @return bool
	 */
	public static function is_external_url( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' === $host ) {
			return false; // A relative link such as /assembly-dec-2026/.
		}
		return preg_replace( '/^www\./', '', $host ) !== preg_replace( '/^www\./', '', $home );
	}

	/**
	 * "Website button" box in the event editor (1.10.3).
	 */
	public function add_website_label_box() {
		add_meta_box(
			'cec-website-label',
			__( 'Website button', 'lai-events-calendar' ),
			array( $this, 'render_website_label_box' ),
			CEC_POST_TYPE,
			'side',
			'default'
		);
	}

	/**
	 * Render the box.
	 *
	 * @param WP_Post $post Event.
	 */
	public function render_website_label_box( $post ) {
		wp_nonce_field( 'cec_website_label_save', 'cec_website_label_nonce' );
		echo '<p><label for="cec_event_url_label">' . esc_html__( 'Button text (optional)', 'lai-events-calendar' ) . '</label><br>'
			. '<input type="text" id="cec_event_url_label" name="cec_event_url_label" class="widefat" maxlength="' . (int) self::WEBSITE_LABEL_MAX . '" placeholder="' . esc_attr__( 'Visit event website', 'lai-events-calendar' ) . '" value="' . esc_attr( get_post_meta( $post->ID, self::WEBSITE_LABEL, true ) ) . '"></p>';
		echo '<p class="description">' . esc_html__( 'For the "Website / more info" link, e.g. "Draft agenda". Shown on the event page and on the home page\'s Featured events card. Leave blank for "Visit event website" (event page) and "More info" (home page).', 'lai-events-calendar' ) . '</p>';
	}

	/**
	 * Save the box.
	 *
	 * @param int     $post_id Event ID.
	 * @param WP_Post $post    Event.
	 */
	public function save_website_label_box( $post_id, $post ) {
		if ( ! isset( $_POST['cec_website_label_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cec_website_label_nonce'] ) ), 'cec_website_label_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$label = isset( $_POST['cec_event_url_label'] ) ? sanitize_text_field( wp_unslash( $_POST['cec_event_url_label'] ) ) : '';
		$label = function_exists( 'mb_substr' ) ? mb_substr( $label, 0, self::WEBSITE_LABEL_MAX ) : substr( $label, 0, self::WEBSITE_LABEL_MAX );
		if ( '' === $label ) {
			delete_post_meta( $post_id, self::WEBSITE_LABEL );
		} else {
			update_post_meta( $post_id, self::WEBSITE_LABEL, $label );
		}
	}

	/**
	 * Register front-end assets. Also load the stylesheet on single event pages.
	 */
	public function register_assets() {
		wp_register_style( 'cec-frontend', CEC_PLUGIN_URL . 'assets/css/frontend.css', array(), CEC_VERSION );
		wp_register_script( 'cec-calendar', CEC_PLUGIN_URL . 'assets/js/calendar.js', array(), CEC_VERSION, true );

		if ( is_singular( CEC_POST_TYPE ) ) {
			wp_enqueue_style( 'cec-frontend' );
		}
	}

	/**
	 * Prepend a formatted details panel to the content on a single event page.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function single_event_content( $content ) {
		if ( ! is_singular( CEC_POST_TYPE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$id = get_the_ID();
		wp_enqueue_style( 'cec-frontend' );
		// Wrap the description so images, flyers, videos and PDFs always fit the
		// screen (descriptions imported from the old calendar have fixed-size images).
		return $this->event_details_panel( $id ) . '<div class="cec-event-body">' . $content . '</div>';
	}

	/**
	 * Build the event details panel markup for a single event.
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	public function event_details_panel( $id ) {
		$when     = self::format_event_datetime( $id );
		$cats     = wp_get_object_terms( $id, CEC_TAXONOMY, array( 'fields' => 'names' ) );
		$loc      = get_post_meta( $id, '_cec_location_name', true );
		$addr     = get_post_meta( $id, '_cec_address', true );
		$url      = get_post_meta( $id, '_cec_event_url', true );
		$mode     = CEC_Attendance::mode( $id );
		$join     = CEC_Attendance::join_url( $id );
		if ( 'online' === $mode ) {
			$addr = ''; // Online only: no address or "View map".
		}

		$rows = array();
		if ( CEC_Recurrence::is_repeating( $id ) ) {
			$next = CEC_Recurrence::next_occurrence( $id, current_time( 'Y-m-d' ) );
			if ( $next ) {
				$when = self::format_event_datetime( $id, $next['start'], $next['end'] );
				$rows[] = array( 'dashicons-calendar-alt', __( 'Next', 'lai-events-calendar' ), esc_html( $when ) );
			} else {
				$rows[] = array( 'dashicons-calendar-alt', __( 'When', 'lai-events-calendar' ), esc_html__( 'This series has ended.', 'lai-events-calendar' ) );
			}
			$rows[] = array( 'dashicons-update', __( 'Repeats', 'lai-events-calendar' ), esc_html( CEC_Recurrence::describe( $id ) ) );
		} elseif ( $when ) {
			$rows[] = array( 'dashicons-calendar-alt', __( 'When', 'lai-events-calendar' ), esc_html( $when ) );
		}
		if ( ! empty( $cats ) ) {
			$rows[] = array( 'dashicons-category', __( 'Category', 'lai-events-calendar' ), '<span class="cec-tag">' . esc_html( $cats[0] ) . '</span>' );
		}
		if ( '' !== CEC_Attendance::label( $mode ) ) {
			$rows[] = array( 'dashicons-video-alt2', __( 'How to attend', 'lai-events-calendar' ), esc_html( CEC_Attendance::label( $mode ) ) );
		}
		if ( $loc ) {
			$rows[] = array( 'dashicons-location', __( 'Location', 'lai-events-calendar' ), esc_html( $loc ) );
		}
		if ( $addr ) {
			$maps = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $addr );
			$rows[] = array(
				'dashicons-location-alt',
				__( 'Address', 'lai-events-calendar' ),
				nl2br( esc_html( $addr ) ) . '<br><a class="cec-map-link" href="' . esc_url( $maps ) . '" target="_blank" rel="noopener">' . esc_html__( 'View map', 'lai-events-calendar' ) . ' &rarr;</a>',
			);
		}
		if ( $url ) {
			$rows[] = array( 'dashicons-admin-links', __( 'More info', 'lai-events-calendar' ), '<a href="' . esc_url( $url ) . '"' . ( self::is_external_url( $url ) ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $url ) . '</a>' );
		}

		$flyer = CEC_Flyers::get_flyer( $id );
		$reg   = CEC_Registration::for_event_page( $id );

		if ( empty( $rows ) && ! $flyer && ! $reg ) {
			return '';
		}

		$out  = '<div class="cec-single cec-frontend">';
		if ( $flyer ) {
			$out .= '<figure class="cec-single-flyer">';
			if ( $flyer['image_id'] ) {
				$out .= '<a href="' . esc_url( $flyer['url'] ) . '" target="_blank" rel="noopener">'
					. wp_get_attachment_image( $flyer['image_id'], 'large', false, array( 'alt' => $flyer['alt'] ) )
					. '<span class="screen-reader-text">' . esc_html__( '(opens the full flyer in a new tab)', 'lai-events-calendar' ) . '</span></a>';
			}
			$out .= '<figcaption><a class="cec-btn cec-btn-secondary" href="' . esc_url( $flyer['url'] ) . '" target="_blank" rel="noopener">'
				. ( $flyer['is_pdf'] ? esc_html__( 'View flyer (PDF)', 'lai-events-calendar' ) : esc_html__( 'View full flyer', 'lai-events-calendar' ) )
				. '</a></figcaption></figure>';
		}
		$out .= '<div class="cec-single-details">';
		$out .= '<h2 class="cec-single-heading">' . esc_html__( 'Event details', 'lai-events-calendar' ) . '</h2>';
		if ( $reg ) {
			$out .= '<p class="cec-single-register">' . CEC_Registration::button( $reg, get_the_title( $id ), 'single' ) . '</p>';
		}
		$out .= '<dl class="cec-single-dl">';
		foreach ( $rows as $row ) {
			$out .= '<dt><span class="dashicons ' . esc_attr( $row[0] ) . '" aria-hidden="true"></span> ' . esc_html( $row[1] ) . '</dt>';
			$out .= '<dd>' . $row[2] . '</dd>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- values escaped above.
		}
		$out .= '</dl>';

		if ( $join || $url || $addr ) {
			$out .= '<p class="cec-single-cta">';
			if ( $join ) {
				$out .= CEC_Attendance::button( $join, get_the_title( $id ) );
			}
			if ( $url ) {
				// 1.10.3: the button text can be set per event; links on this site open in the same tab.
				$ext   = self::is_external_url( $url );
				$out  .= '<a class="cec-btn ' . ( $join ? 'cec-btn-secondary' : 'cec-btn-primary wp-element-button' ) . '" href="' . esc_url( $url ) . '"' . ( $ext ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( self::website_label( $id, __( 'Visit event website', 'lai-events-calendar' ) ) ) . ' &rarr;'
					. ( $ext ? '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'lai-events-calendar' ) . '</span>' : '' ) . '</a>';
			}
			if ( $addr ) {
				// Area 53: Get directions button for events with a street address (hidden for online-only events).
				$dirs = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $addr );
				$out .= '<a class="cec-btn ' . ( $join || $url ? 'cec-btn-secondary' : 'cec-btn-primary wp-element-button' ) . ' cec-directions-btn" href="' . esc_url( $dirs ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get directions', 'lai-events-calendar' ) . ' &rarr;<span class="screen-reader-text"> ' . esc_html__( '(opens Google Maps in a new tab)', 'lai-events-calendar' ) . '</span></a>';
			}
			$out .= '</p>';
		}

		// 1.11.0: Add to calendar (the next date of a repeating event, or the event itself).
		$cal_date = CEC_Recurrence::is_repeating( $id ) ? ( isset( $next['start'] ) ? $next['start'] : '' ) : get_post_meta( $id, '_cec_start_date', true );
		if ( $cal_date ) {
			$out .= CEC_Ics::links_html( $id, $cal_date, CEC_Recurrence::is_repeating( $id ) );
		}
		$out .= '</div></div>';

		return $out;
	}

	// -------------------------------------------------------------------------
	// Date/time formatting (shared).
	// -------------------------------------------------------------------------

	/**
	 * Human-friendly date/time (or range) string for an event, using site formats.
	 *
	 * @param int $post_id Event ID.
	 * @return string
	 */
	/**
	 * Tidy a URL typed into a shortcode: decode entities, strip stray quotes,
	 * and accept a bare page slug ("submit-an-event") as a site path.
	 *
	 * @param string $url Raw attribute value.
	 * @return string Usable URL or ''.
	 */
	public static function clean_shortcode_url( $url ) {
		$url = html_entity_decode( (string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$url = trim( $url, " \t\n\r\0\x0B\"'\u{201C}\u{201D}\u{2018}\u{2019}\u{00AB}\u{00BB}\u{2032}\u{2033}" );
		if ( '' === $url ) {
			return '';
		}
		if ( ! preg_match( '#^(https?:)?//|^/|^\#|^mailto:#i', $url ) ) {
			$url = '/' . ltrim( $url, '/' ); // "submit-an-event" -> "/submit-an-event"
		}
		return $url;
	}

	public static function format_event_datetime( $post_id, $start_override = '', $end_override = '' ) {
		$start_date = $start_override ? $start_override : get_post_meta( $post_id, '_cec_start_date', true );
		if ( ! $start_date ) {
			return '';
		}
		$start_time = get_post_meta( $post_id, '_cec_start_time', true );
		$end_date   = $start_override ? ( $end_override ? $end_override : $start_override ) : get_post_meta( $post_id, '_cec_end_date', true );
		$end_time   = get_post_meta( $post_id, '_cec_end_time', true );
		$all_day    = '1' === get_post_meta( $post_id, '_cec_all_day', true );

		$date_fmt = get_option( 'date_format', 'F j, Y' );
		$time_fmt = get_option( 'time_format', 'g:i a' );

		$start_ts = strtotime( $start_date . ' ' . ( $start_time ?: '00:00' ) );
		// date_i18n() (not wp_date) formats the stored wall-clock date/time as-is,
		// without re-applying the site's UTC offset — correct for stored local times.
		$out = date_i18n( $date_fmt, $start_ts );

		if ( ! $all_day && $start_time ) {
			$out .= ', ' . date_i18n( $time_fmt, $start_ts );
		}

		// End portion.
		if ( $end_date && $end_date !== $start_date ) {
			$end_ts = strtotime( $end_date . ' ' . ( $end_time ?: '00:00' ) );
			$out   .= ' – ' . date_i18n( $date_fmt, $end_ts );
			if ( ! $all_day && $end_time ) {
				$out .= ', ' . date_i18n( $time_fmt, $end_ts );
			}
		} elseif ( ! $all_day && $end_time && $end_time !== $start_time ) {
			$out .= ' – ' . date_i18n( $time_fmt, strtotime( $start_date . ' ' . $end_time ) );
		}

		if ( $all_day ) {
			$out .= ' (' . __( 'all day', 'lai-events-calendar' ) . ')';
		}

		return $out;
	}

	// -------------------------------------------------------------------------
	// Event query.
	// -------------------------------------------------------------------------

	/**
	 * Fetch published events intersecting a date range, keyed by Y-m-d day.
	 *
	 * @param string     $grid_start Y-m-d.
	 * @param string     $grid_end   Y-m-d.
	 * @param array|null $rows       1.11.0: rows already fetched (and filtered); null = fetch.
	 * @return array  Map of 'Y-m-d' => array of event data arrays.
	 */
	private function events_by_day( $grid_start, $grid_end, $rows = null ) {
		if ( null === $rows ) {
			$rows = $this->wp_rows_for_range( $grid_start, $grid_end );
		}

		$map = array();
		foreach ( $rows as $data ) {
			$sd = $data['start_date'];
			if ( ! $sd ) {
				continue;
			}
			$ed = ! empty( $data['end_date'] ) ? $data['end_date'] : $sd;

			// Clamp iteration to the visible grid.
			$cursor = strtotime( max( $sd, $grid_start ) );
			$stop   = strtotime( min( $ed, $grid_end ) );
			if ( $stop < $cursor ) {
				continue;
			}

			$guard = 0;
			while ( $cursor <= $stop && $guard < 400 ) {
				$key = date( 'Y-m-d', $cursor ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- pure calendar-date key, no timezone.
				if ( ! isset( $map[ $key ] ) ) {
					$map[ $key ] = array();
				}
				$map[ $key ][] = $data;
				$cursor = strtotime( '+1 day', $cursor );
				$guard++;
			}
		}
		// Each day in time order: all-day events first, then by start time (1.9.8).
		// Before this, one-time events came first and repeating ones after them.
		foreach ( $map as $key => $day ) {
			usort( $day, array( __CLASS__, 'compare_by_time' ) );
			$map[ $key ] = $day;
		}
		return $map;
	}

	/**
	 * Sort two event rows of the same day: all-day (or no time) first, then by
	 * start time, then by title. (1.9.8)
	 *
	 * @param array $a Row.
	 * @param array $b Row.
	 * @return int
	 */
	public static function compare_by_time( $a, $b ) {
		$ka = ( ! empty( $a['all_day'] ) || empty( $a['time'] ) ) ? '' : (string) $a['time'];
		$kb = ( ! empty( $b['all_day'] ) || empty( $b['time'] ) ) ? '' : (string) $b['time'];
		if ( $ka !== $kb ) {
			return strcmp( $ka, $kb );
		}
		return strcasecmp( wp_strip_all_tags( (string) $a['title'] ), wp_strip_all_tags( (string) $b['title'] ) );
	}

	/**
	 * Category and tag filter for [cec_events_list] (1.9.8). Comma-separated slugs;
	 * an event must match one of the categories (or their sub-categories) AND one
	 * of the tags when both are given.
	 *
	 * @param string $category Category slug(s).
	 * @param string $tag      Tag slug(s).
	 * @return array tax_query, or array() for no filter.
	 */
	public static function list_tax_query( $category, $tag ) {
		$split = static function ( $value ) {
			return array_values( array_filter( array_map( 'sanitize_title', explode( ',', (string) $value ) ) ) );
		};
		$tax   = array();
		$cats  = $split( $category );
		if ( $cats ) {
			$tax[] = array(
				'taxonomy'         => CEC_TAXONOMY,
				'field'            => 'slug',
				'terms'            => $cats,
				'include_children' => true,
			);
		}
		$tags = $split( $tag );
		if ( $tags ) {
			$tax[] = array(
				'taxonomy' => 'post_tag',
				'field'    => 'slug',
				'terms'    => $tags,
			);
		}
		return $tax ? array_merge( array( 'relation' => 'AND' ), $tax ) : array();
	}

	/**
	 * WordPress-sourced event rows intersecting a date range (fallback when
	 * Google Calendar sync is off).
	 *
	 * @param string $grid_start Y-m-d.
	 * @param string $grid_end   Y-m-d.
	 * @return array[]
	 */
	private function wp_rows_for_range( $grid_start, $grid_end ) {
		$lower = date( 'Y-m-d', strtotime( $grid_start . ' -366 days' ) ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- pure calendar-date math, no timezone.

		$events = get_posts(
			array(
				'post_type'      => CEC_POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'meta_key'       => '_cec_start_date',
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_cec_start_date',
						'value'   => array( $lower, $grid_end ),
						'compare' => 'BETWEEN',
						'type'    => 'DATE',
					),
				),
			)
		);

		$rows = array();
		foreach ( $events as $event ) {
			if ( ! CEC_Recurrence::is_repeating( $event->ID ) ) {
				$rows[] = $this->event_display_data( $event->ID, $event );
			}
		}
		foreach ( $this->repeating_events( $grid_end ) as $event ) {
			foreach ( CEC_Recurrence::occurrences( $event->ID, $grid_start, $grid_end ) as $occ ) {
				$rows[] = $this->occurrence_row( $event, $occ );
			}
		}
		return $rows;
	}

	/**
	 * Published repeating events that start on or before a date (any start, however old).
	 *
	 * @param string $before Y-m-d.
	 * @return WP_Post[]
	 */
	private function repeating_events( $before ) {
		return get_posts(
			array(
				'post_type'      => CEC_POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 300,
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'     => '_cec_repeat',
						'compare' => 'EXISTS',
					),
					// Dates are stored as YYYY-MM-DD, so text comparison is correct.
					array(
						'key'     => '_cec_start_date',
						'value'   => $before,
						'compare' => '<=',
					),
				),
			)
		);
	}

	/**
	 * Display row for one date of a repeating event.
	 *
	 * @param WP_Post $event Event.
	 * @param array   $occ   ['start','end'].
	 * @return array
	 */
	private function occurrence_row( $event, $occ ) {
		$row               = $this->event_display_data( $event->ID, $event );
		$row['start_date'] = $occ['start'];
		$row['end_date']   = $occ['end'];
		$row['when']       = self::format_event_datetime( $event->ID, $occ['start'], $occ['end'] );
		$row['repeats']    = CEC_Recurrence::describe( $event->ID );
		$row['register']   = CEC_Registration::for_date( $event->ID, ! empty( $occ['end'] ) ? $occ['end'] : $occ['start'], $event->post_content );
		return $row;
	}

	/**
	 * Assemble the display data for a single event.
	 *
	 * @param int     $id    Event ID.
	 * @param WP_Post $event Event post.
	 * @return array
	 */
	private function event_display_data( $id, $event ) {
		$cats = wp_get_object_terms( $id, CEC_TAXONOMY, array( 'fields' => 'names' ) );
		$sd   = get_post_meta( $id, '_cec_start_date', true );
		$ed   = get_post_meta( $id, '_cec_end_date', true );
		$fl   = CEC_Flyers::get_flyer( $id );
		$tids = get_the_terms( $id, CEC_TAXONOMY ); // 1.11.0: for the category filter (cached).
		return array(
			'end_time'   => get_post_meta( $id, '_cec_end_time', true ), // 1.11.0: List and Day views show "6:30 pm – 8:00 pm".
			'cat_ids'    => is_array( $tids ) ? array_map( 'intval', wp_list_pluck( $tids, 'term_id' ) ) : array(),
			'flyer'      => $fl ? $fl['url'] : '',
			'flyer_img'  => $fl ? $fl['image'] : '',
			'flyer_alt'  => $fl ? $fl['alt'] : '',
			'id'         => $id,
			'title'      => get_the_title( $id ),
			'when'       => self::format_event_datetime( $id ),
			'time'       => get_post_meta( $id, '_cec_start_time', true ),
			'all_day'    => '1' === get_post_meta( $id, '_cec_all_day', true ),
			'category'   => ! empty( $cats ) ? $cats[0] : '',
			'location'   => get_post_meta( $id, '_cec_location_name', true ),
			'address'    => 'online' === CEC_Attendance::mode( $id ) ? '' : get_post_meta( $id, '_cec_address', true ),
			'url'        => get_post_meta( $id, '_cec_event_url', true ),
			'attend'     => CEC_Attendance::mode( $id ),
			'join'       => CEC_Attendance::join_url( $id ),
			'desc'       => self::popup_description( $event->post_content ), // 1.11.5: no shortcodes (see popup_description()).
			'permalink'  => get_permalink( $id ),
			'start_date' => $sd,
			'end_date'   => $ed ? $ed : $sd,
			'register'   => CEC_Registration::for_date( $id, $ed ? $ed : $sd, $event->post_content ),
		);
	}

	// -------------------------------------------------------------------------
	// Calendar shortcode.
	// 1.11.0: Month, Week, Day, List and Photo views, a search box and a
	// category filter. Everything is plain links and a plain form, so it works
	// without JavaScript and every view has its own address to share.
	// -------------------------------------------------------------------------

	/** Query keys the calendar reads. Links it builds start from the address without them. */
	const QUERY_KEYS = array( 'cec_view', 'cec_month', 'cec_date', 'cec_q', 'cec_cat' );

	/** Longest search text kept. */
	const SEARCH_MAX = 80;

	/**
	 * Views the calendar can show, in toolbar order.
	 *
	 * @return array slug => label
	 */
	public static function calendar_views() {
		return array(
			'month' => __( 'Month', 'lai-events-calendar' ),
			'week'  => __( 'Week', 'lai-events-calendar' ),
			'day'   => __( 'Day', 'lai-events-calendar' ),
			'list'  => __( 'List', 'lai-events-calendar' ),
			'photo' => __( 'Photo', 'lai-events-calendar' ),
		);
	}

	/**
	 * Is this a real Y-m-d date (years 1970-2100)?
	 *
	 * @param string $date Date.
	 * @return bool
	 */
	public static function valid_date( $date ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $m ) ) {
			return false;
		}
		return (int) $m[1] >= 1970 && (int) $m[1] <= 2100 && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * A date plus (or minus) some days. Pure calendar math, no time zone.
	 *
	 * @param string $date Y-m-d.
	 * @param int    $days Days to add (negative to go back).
	 * @return string Y-m-d
	 */
	public static function add_days( $date, $days ) {
		return gmdate( 'Y-m-d', strtotime( $date . ' 12:00:00 UTC' ) + (int) $days * DAY_IN_SECONDS );
	}

	/**
	 * Format a Y-m-d date with a PHP date format, in the site's language.
	 *
	 * @param string $format Format.
	 * @param string $date   Y-m-d.
	 * @return string
	 */
	private static function fmt( $format, $date ) {
		return date_i18n( $format, strtotime( $date . ' 12:00:00' ) );
	}

	/**
	 * "Dec 7 – Jan 5, 2027" style label for a range of dates.
	 *
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @return string
	 */
	private static function range_label( $start, $end ) {
		if ( $start === $end ) {
			return self::fmt( 'F j, Y', $start );
		}
		if ( substr( $start, 0, 4 ) !== substr( $end, 0, 4 ) ) {
			return self::fmt( 'M j, Y', $start ) . ' – ' . self::fmt( 'M j, Y', $end );
		}
		if ( substr( $start, 0, 7 ) !== substr( $end, 0, 7 ) ) {
			return self::fmt( 'M j', $start ) . ' – ' . self::fmt( 'M j, Y', $end );
		}
		return self::fmt( 'F j', $start ) . ' – ' . self::fmt( 'j, Y', $end );
	}

	/**
	 * 1.11.6: "Get Area 53 events on your phone or computer": links that subscribe
	 * a calendar app to the feed (CEC_Feed, /?cec_feed=ics), so new and changed
	 * events show up there by themselves. Plain links, no JavaScript.
	 * - Apple / Outlook: the same address with webcal:// opens the app's own
	 *   "subscribe" screen.
	 * - Google Calendar: Google's "add by address" page.
	 * - The address itself, for any other app.
	 * Returns '' when the feed is turned off (filter cec_ics_feed_enabled).
	 *
	 * @return string HTML.
	 */
	public static function render_subscribe() {
		if ( ! class_exists( 'CEC_Feed' ) || ! apply_filters( 'cec_ics_feed_enabled', true ) ) {
			return '';
		}
		$feed   = CEC_Feed::url();
		$webcal = preg_replace( '#^https?://#i', 'webcal://', $feed );
		$google = 'https://calendar.google.com/calendar/render?cid=' . rawurlencode( $webcal );

		$out  = '<section class="cec-subscribe" aria-labelledby="cec-subscribe-title">';
		$out .= '<h3 class="cec-subscribe-title" id="cec-subscribe-title">' . esc_html__( 'Get these events on your phone or computer', 'lai-events-calendar' ) . '</h3>';
		$out .= '<p class="cec-subscribe-intro">' . esc_html__( 'Add this calendar to your calendar app once, and new or changed events will show up there by themselves.', 'lai-events-calendar' ) . '</p>';
		$out .= '<p class="cec-subscribe-links">';
		$out .= '<a class="cec-btn cec-btn-secondary cec-subscribe-apple" href="' . esc_url( $webcal, array( 'webcal' ) ) . '" rel="nofollow">' . esc_html__( 'Apple / Outlook', 'lai-events-calendar' ) . '</a>';
		$out .= '<a class="cec-btn cec-btn-secondary cec-subscribe-google" href="' . esc_url( $google ) . '" target="_blank" rel="noopener nofollow">' . esc_html__( 'Google Calendar', 'lai-events-calendar' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'lai-events-calendar' ) . '</span></a>';
		$out .= '</p>';
		$out .= '<p class="cec-subscribe-note">' . esc_html__( 'Other calendar apps: subscribe to this address:', 'lai-events-calendar' ) . ' <code class="cec-subscribe-url">' . esc_html( $feed ) . '</code></p>';
		$out .= '<p class="cec-subscribe-note">' . esc_html__( 'Google Calendar can take several hours to show changes. Online meeting links stay on each event\'s page.', 'lai-events-calendar' ) . '</p>';
		$out .= '</section>';
		return $out;
	}

	/**
	 * 1.11.5: an event's text for the calendar pop-up, the search box and the
	 * List view, without shortcodes.
	 *
	 * The pop-up keeps this text inside an HTML attribute. On the calendar page
	 * WordPress can run shortcodes there a second time, after their quote marks
	 * have been turned into &quot;, so a registration form ([a53mc_form id="..."])
	 * showed "this form is missing or not published yet". A whole form doesn't
	 * belong in a pop-up anyway: the Register button opens it on the event page.
	 * Returns '' when nothing but empty block markers is left.
	 *
	 * @param string $content Event post content.
	 * @return string Sanitized HTML (wp_kses_post).
	 */
	public static function popup_description( $content ) {
		$desc = wp_kses_post( strip_shortcodes( (string) $content ) );
		$left = trim( preg_replace( '/<!--.*?-->/s', '', $desc ) );
		return '' === $left ? '' : $desc;
	}

	/**
	 * Work out what the calendar shows: view, dates, search, and the links around them.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return array
	 */
	private function calendar_state( $atts ) {
		$all    = self::calendar_views();
		$wanted = array_filter( array_map( 'sanitize_key', explode( ',', strtolower( (string) $atts['views'] ) ) ) );
		$views  = array_values( array_intersect( array_keys( $all ), $wanted ) );
		if ( ! $views ) {
			$views = array( 'month' );
		}
		$default = sanitize_key( $atts['view'] );
		if ( ! in_array( $default, $views, true ) ) {
			$default = $views[0];
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only display choices.
		$get = static function ( $key ) {
			return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		};
		// phpcs:enable

		$view = sanitize_key( $get( 'cec_view' ) );
		if ( ! in_array( $view, $views, true ) ) {
			$view = $default;
		}

		$today      = current_time( 'Y-m-d' );
		$date_param = $get( 'cec_date' );
		$date_param = self::valid_date( $date_param ) ? $date_param : '';
		$month_date = '';
		if ( preg_match( '/^(\d{4})-(\d{2})$/', $get( 'cec_month' ), $m ) && self::valid_date( $m[1] . '-' . $m[2] . '-01' ) ) {
			$month_date = ( $m[1] . '-' . $m[2] === substr( $today, 0, 7 ) ) ? $today : $m[1] . '-' . $m[2] . '-01';
		}
		if ( 'month' === $view ) {
			$date = $month_date ? $month_date : ( $date_param ? $date_param : $today );
		} else {
			$date = $date_param ? $date_param : ( $month_date ? $month_date : $today );
		}

		$q = $get( 'cec_q' );
		$q = trim( function_exists( 'mb_substr' ) ? mb_substr( $q, 0, self::SEARCH_MAX ) : substr( $q, 0, self::SEARCH_MAX ) );

		$cat      = sanitize_title( $get( 'cec_cat' ) );
		$cat_term = '' !== $cat ? get_term_by( 'slug', $cat, CEC_TAXONOMY ) : false;
		if ( ! $cat_term || is_wp_error( $cat_term ) ) {
			$cat      = '';
			$cat_term = null;
		}

		$days = max( 1, min( 90, (int) $atts['days'] ) );

		// 1.11.1: the view a phone opens on (calendar.js switches to it on narrow screens).
		$phone_view = sanitize_key( isset( $atts['phone_view'] ) ? $atts['phone_view'] : '' );
		if ( ! in_array( $phone_view, $views, true ) || $phone_view === $default ) {
			$phone_view = '';
		}

		$cal = array(
			'views'    => $views,
			'default'  => $default,
			'phone'    => $phone_view,
			'view'     => $view,
			'today'    => $today,
			'date'     => $date,
			'days'     => $days,
			'q'        => $q,
			'cat'      => $cat,
			'cat_name' => $cat_term ? $cat_term->name : '',
		);

		switch ( $view ) {
			case 'week':
				$week_start  = (int) get_option( 'start_of_week', 0 );
				$dow         = (int) gmdate( 'w', strtotime( $date . ' 12:00:00 UTC' ) );
				$start       = self::add_days( $date, -( ( $dow - $week_start + 7 ) % 7 ) );
				$end         = self::add_days( $start, 6 );
				$cal['prev'] = self::add_days( $start, -7 );
				$cal['next'] = self::add_days( $start, 7 );
				$cal['title'] = self::range_label( $start, $end );
				$cal['nav']   = array(
					'group'   => __( 'Change week', 'lai-events-calendar' ),
					'prev'    => __( 'Previous week', 'lai-events-calendar' ),
					'next'    => __( 'Next week', 'lai-events-calendar' ),
					'current' => __( 'This week', 'lai-events-calendar' ),
				);
				break;

			case 'day':
				$start        = $date;
				$end          = $date;
				$cal['prev']  = self::add_days( $date, -1 );
				$cal['next']  = self::add_days( $date, 1 );
				$cal['title'] = self::fmt( 'l, F j, Y', $date );
				$cal['nav']   = array(
					'group'   => __( 'Change day', 'lai-events-calendar' ),
					'prev'    => __( 'Previous day', 'lai-events-calendar' ),
					'next'    => __( 'Next day', 'lai-events-calendar' ),
					'current' => __( 'Today', 'lai-events-calendar' ),
				);
				break;

			case 'list':
			case 'photo':
				$start        = $date;
				$end          = self::add_days( $date, $days - 1 );
				$cal['prev']  = self::add_days( $date, -$days );
				$cal['next']  = self::add_days( $date, $days );
				$cal['title'] = self::range_label( $start, $end );
				$cal['nav']   = array(
					'group'   => __( 'Change dates', 'lai-events-calendar' ),
					/* translators: %d: number of days. */
					'prev'    => sprintf( _n( 'Previous %d day', 'Previous %d days', $days, 'lai-events-calendar' ), $days ),
					/* translators: %d: number of days. */
					'next'    => sprintf( _n( 'Next %d day', 'Next %d days', $days, 'lai-events-calendar' ), $days ),
					'current' => __( 'Today', 'lai-events-calendar' ),
				);
				break;

			default: // month
				$start        = substr( $date, 0, 7 ) . '-01';
				$end          = substr( $date, 0, 7 ) . '-' . gmdate( 't', strtotime( $start . ' 12:00:00 UTC' ) );
				$cal['prev']  = substr( self::add_days( $start, -1 ), 0, 7 ) . '-01';
				$cal['next']  = self::add_days( $end, 1 );
				$cal['title'] = self::fmt( 'F Y', $start );
				$cal['nav']   = array(
					'group'   => __( 'Change month', 'lai-events-calendar' ),
					'prev'    => __( 'Previous month', 'lai-events-calendar' ),
					'next'    => __( 'Next month', 'lai-events-calendar' ),
					'current' => __( 'This month', 'lai-events-calendar' ),
				);
		}

		$cal['start'] = $start;
		$cal['end']   = $end;
		// 1.11.11: no Previous / Next link past the window's edge.
		$cal['has_prev'] = self::in_window( $cal['prev'], 'month' === $view );
		$cal['has_next'] = self::in_window( $cal['next'], 'month' === $view );
		return $cal;
	}

	/**
	 * Address of the calendar for a view and date, keeping the search unless told not to.
	 *
	 * @param array  $cal          State from calendar_state().
	 * @param string $view         View slug.
	 * @param string $date         Y-m-d the view should show.
	 * @param bool   $keep_search  Keep the search text and category.
	 * @param bool   $name_view    Always put the view in the address (1.11.1: the view
	 *                             buttons, so picking Month on a phone isn't switched back).
	 * @return string Unescaped URL (escape when printing).
	 */
	private function calendar_url( $cal, $view, $date, $keep_search = true, $name_view = false ) {
		$args = array();
		if ( $name_view || $view !== $cal['default'] ) {
			$args['cec_view'] = $view;
		}
		if ( 'month' === $view ) {
			if ( substr( $date, 0, 7 ) !== substr( $cal['today'], 0, 7 ) ) {
				$args['cec_month'] = substr( $date, 0, 7 );
			}
		} elseif ( $date !== $cal['today'] ) {
			$args['cec_date'] = $date;
		}
		if ( $keep_search && '' !== $cal['q'] ) {
			$args['cec_q'] = $cal['q'];
		}
		if ( $keep_search && '' !== $cal['cat'] ) {
			$args['cec_cat'] = $cal['cat'];
		}
		return add_query_arg( array_map( 'rawurlencode', $args ), remove_query_arg( self::QUERY_KEYS ) ) . '#cec-calendar';
	}

	/**
	 * Event rows touching a date range, with the search and category filter applied.
	 *
	 * @param array  $cal   State.
	 * @param string $start Y-m-d.
	 * @param string $end   Y-m-d.
	 * @return array[]
	 */
	private function calendar_rows( $cal, $start, $end ) {
		$rows = $this->wp_rows_for_range( $start, $end );

		$cat_ids = array();
		if ( '' !== $cal['cat'] ) {
			$term = get_term_by( 'slug', $cal['cat'], CEC_TAXONOMY );
			if ( $term && ! is_wp_error( $term ) ) {
				$children = get_term_children( $term->term_id, CEC_TAXONOMY );
				$cat_ids  = array_map( 'intval', array_merge( array( $term->term_id ), is_array( $children ) ? $children : array() ) );
			}
		}
		$words = '' !== $cal['q'] ? preg_split( '/\s+/u', $cal['q'], -1, PREG_SPLIT_NO_EMPTY ) : array();

		$out = array();
		foreach ( $rows as $row ) {
			$sd = isset( $row['start_date'] ) ? $row['start_date'] : '';
			$ed = ! empty( $row['end_date'] ) ? $row['end_date'] : $sd;
			if ( ! $sd || $ed < $start || $sd > $end ) {
				continue; // Outside these dates.
			}
			if ( $cat_ids && ! array_intersect( $cat_ids, isset( $row['cat_ids'] ) ? (array) $row['cat_ids'] : array() ) ) {
				continue;
			}
			if ( $words ) {
				$hay = html_entity_decode(
					implode( ' ', array( $row['title'], $row['location'], $row['address'], $row['category'], wp_strip_all_tags( (string) $row['desc'] ) ) ),
					ENT_QUOTES,
					'UTF-8'
				);
				foreach ( $words as $word ) {
					$found = function_exists( 'mb_stripos' ) ? mb_stripos( $hay, $word ) : stripos( $hay, $word );
					if ( false === $found ) {
						continue 2;
					}
				}
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Render the calendar.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_calendar( $atts ) {
		wp_enqueue_style( 'cec-frontend' );
		wp_enqueue_script( 'cec-calendar' );

		$atts = shortcode_atts(
			array(
				'submit_url'   => '',
				'submit_label' => __( 'Submit an event', 'lai-events-calendar' ),
				'per_day'      => 3,
				'show_submit'  => 'yes',
				'view'         => 'month',                     // 1.11.0: the view shown first.
				'views'        => 'month,week,day,list,photo', // 1.11.0: views offered, in any order.
				'days'         => 30,                          // 1.11.0: days in the List and Photo views (1-90).
				'show_search'  => 'yes',                       // 1.11.0: search box and category filter.
				'phone_view'   => 'list',                      // 1.11.1: view a phone opens on ('' = same as view).
				'show_subscribe' => 'yes',                     // 1.11.6: "Get Area 53 events on your phone or computer" box.
			),
			$atts,
			'cec_calendar'
		);
		$per_day = max( 1, min( 10, (int) $atts['per_day'] ) );

		// Editors and copy-paste often turn the shortcode's quotes into curly or
		// encoded ones (“ ” &quot; &#8221;), which would break the button's link.
		$atts['submit_url'] = self::clean_shortcode_url( $atts['submit_url'] );
		// No address given: use the plugin's own submit page, once it's published.
		if ( '' === $atts['submit_url'] && 'no' !== strtolower( trim( (string) $atts['show_submit'] ) ) ) {
			$atts['submit_url'] = CEC_Submission::submit_page_url();
		}

		$cal       = $this->calendar_state( $atts );
		$view      = $cal['view'];
		$rows      = $this->calendar_rows( $cal, $cal['start'], $cal['end'] );
		$events    = $this->events_by_day( $cal['start'], $cal['end'], $rows );
		$searching = '' !== $cal['q'] || '' !== $cal['cat'];
		$all_views = self::calendar_views();

		ob_start();
		?>
		<div class="cec-calendar cec-view-<?php echo esc_attr( $view ); ?>" id="cec-calendar" data-cec-view="<?php echo esc_attr( $view ); ?>"<?php echo '' !== $cal['phone'] ? ' data-cec-phone-view="' . esc_attr( $cal['phone'] ) . '" data-cec-views="' . esc_attr( implode( ',', $cal['views'] ) ) . '"' : ''; ?>>
			<div class="cec-cal-toolbar">
				<h2 class="cec-cal-title" aria-live="polite"><?php echo esc_html( $cal['title'] ); ?></h2>
				<div class="cec-cal-controls">
					<?php if ( count( $cal['views'] ) > 1 ) : ?>
						<nav class="cec-view-switch" aria-label="<?php esc_attr_e( 'Calendar view', 'lai-events-calendar' ); ?>">
							<?php foreach ( $cal['views'] as $v ) : ?>
								<a class="cec-view-link cec-view-link--<?php echo esc_attr( $v ); ?>" data-cec-view="<?php echo esc_attr( $v ); ?>" href="<?php echo esc_url( $this->calendar_url( $cal, $v, $cal['date'], true, true ) ); ?>" rel="nofollow"<?php echo $v === $view ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $all_views[ $v ] ); ?></a>
							<?php endforeach; ?>
						</nav>
					<?php endif; ?>
					<nav class="cec-cal-navgroup" aria-label="<?php echo esc_attr( $cal['nav']['group'] ); ?>">
						<?php if ( $cal['has_prev'] ) : ?>
						<a class="cec-cal-nav cec-cal-prev" href="<?php echo esc_url( $this->calendar_url( $cal, $view, $cal['prev'] ) ); ?>" rel="nofollow" aria-label="<?php echo esc_attr( $cal['nav']['prev'] ); ?>">
							<span aria-hidden="true">&larr;</span> <span class="cec-nav-text"><?php esc_html_e( 'Previous', 'lai-events-calendar' ); ?></span>
						</a>
						<?php else : ?>
						<span class="cec-cal-nav cec-cal-prev is-disabled" aria-disabled="true">
							<span aria-hidden="true">&larr;</span> <span class="cec-nav-text"><?php esc_html_e( 'Previous', 'lai-events-calendar' ); ?></span>
						</span>
						<?php endif; ?>
						<a class="cec-cal-nav cec-cal-current<?php echo 'month' === $view ? ' cec-cal-thismonth' : ''; ?>" href="<?php echo esc_url( $this->calendar_url( $cal, $view, $cal['today'], true, true ) ); ?>" rel="nofollow"><?php echo esc_html( $cal['nav']['current'] ); ?></a>
						<?php if ( $cal['has_next'] ) : ?>
						<a class="cec-cal-nav cec-cal-next" href="<?php echo esc_url( $this->calendar_url( $cal, $view, $cal['next'] ) ); ?>" rel="nofollow" aria-label="<?php echo esc_attr( $cal['nav']['next'] ); ?>">
							<span class="cec-nav-text"><?php esc_html_e( 'Next', 'lai-events-calendar' ); ?></span> <span aria-hidden="true">&rarr;</span>
						</a>
						<?php else : ?>
						<span class="cec-cal-nav cec-cal-next is-disabled" aria-disabled="true">
							<span class="cec-nav-text"><?php esc_html_e( 'Next', 'lai-events-calendar' ); ?></span> <span aria-hidden="true">&rarr;</span>
						</span>
						<?php endif; ?>
					</nav>
					<?php
					if ( ! $atts['submit_url'] && 'no' !== strtolower( trim( (string) $atts['show_submit'] ) ) ) {
						echo CEC_Submission::hidden_note(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in hidden_note().
					}
					?>
					<?php if ( $atts['submit_url'] ) : ?>
						<a class="cec-cal-submit wp-element-button" href="<?php echo esc_url( $atts['submit_url'] ); ?>"><?php echo esc_html( $atts['submit_label'] ); ?></a>
					<?php endif; ?>
				</div>
			</div>

			<?php
			if ( 'no' !== strtolower( trim( (string) $atts['show_search'] ) ) ) {
				echo $this->render_search_form( $cal ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			if ( $searching ) {
				echo $this->render_search_note( $cal, $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}

			switch ( $view ) {
				case 'week':
					echo $this->render_week( $cal, $events ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
					break;
				case 'day':
					echo $this->render_agenda( $cal, $events, __( 'No events on this day.', 'lai-events-calendar' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
					break;
				case 'list':
					echo $this->render_agenda( $cal, $events, __( 'No events on these dates.', 'lai-events-calendar' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
					break;
				case 'photo':
					echo $this->render_photo( $cal, $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
					break;
				default:
					echo $this->render_month( $cal, $events, $per_day ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}

			if ( 'no' !== strtolower( trim( (string) $atts['show_subscribe'] ) ) ) {
				echo self::render_subscribe(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			?>

			<!-- Accessible event details dialog (populated by JS). -->
			<div class="cec-modal" id="cec-modal" role="dialog" aria-modal="true" aria-labelledby="cec-modal-title" hidden>
				<div class="cec-modal-overlay" data-cec-close></div>
				<div class="cec-modal-box" role="document">
					<button type="button" class="cec-modal-close" data-cec-close aria-label="<?php esc_attr_e( 'Close', 'lai-events-calendar' ); ?>">&times;</button>
					<div class="cec-modal-content" id="cec-modal-content"></div>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Search box and category filter (a plain GET form).
	 *
	 * @param array $cal State.
	 * @return string
	 */
	private function render_search_form( $cal ) {
		$base   = remove_query_arg( self::QUERY_KEYS );
		$action = strtok( $base, '?' );
		$query  = (string) wp_parse_url( $base, PHP_URL_QUERY );
		$keep   = array();
		if ( '' !== $query ) {
			parse_str( $query, $keep );
		}
		// Stay on the same view and dates.
		if ( $cal['view'] !== $cal['default'] ) {
			$keep['cec_view'] = $cal['view'];
		}
		if ( 'month' === $cal['view'] ) {
			if ( substr( $cal['date'], 0, 7 ) !== substr( $cal['today'], 0, 7 ) ) {
				$keep['cec_month'] = substr( $cal['date'], 0, 7 );
			}
		} elseif ( $cal['date'] !== $cal['today'] ) {
			$keep['cec_date'] = $cal['date'];
		}

		$terms = get_terms(
			array(
				'taxonomy'   => CEC_TAXONOMY,
				'hide_empty' => true,
				'orderby'    => 'name',
			)
		);
		$terms = is_array( $terms ) ? $terms : array();

		$out  = '<form class="cec-cal-search" role="search" method="get" action="' . esc_url( $action ) . '#cec-calendar">';
		foreach ( $keep as $name => $value ) {
			if ( is_scalar( $value ) ) {
				$out .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
			}
		}
		$out .= '<div class="cec-search-field cec-search-field--q"><label for="cec-q">' . esc_html__( 'Search events', 'lai-events-calendar' ) . '</label>'
			. '<input type="search" id="cec-q" name="cec_q" value="' . esc_attr( $cal['q'] ) . '" maxlength="' . (int) self::SEARCH_MAX . '" placeholder="' . esc_attr__( 'e.g. Lancaster, workshop, potluck', 'lai-events-calendar' ) . '"></div>';
		if ( $terms ) {
			$out .= '<div class="cec-search-field cec-search-field--cat"><label for="cec-cat">' . esc_html__( 'Category', 'lai-events-calendar' ) . '</label>'
				. '<select id="cec-cat" name="cec_cat"><option value="">' . esc_html__( 'All categories', 'lai-events-calendar' ) . '</option>'
				. $this->category_options( $terms, 0, 0, $cal['cat'] )
				. '</select></div>';
		}
		$out .= '<div class="cec-search-actions"><button type="submit" class="cec-search-btn">' . esc_html__( 'Search', 'lai-events-calendar' ) . '</button>';
		if ( '' !== $cal['q'] || '' !== $cal['cat'] ) {
			$out .= ' <a class="cec-search-clear" href="' . esc_url( $this->calendar_url( $cal, $cal['view'], $cal['date'], false ) ) . '" rel="nofollow">' . esc_html__( 'Clear search', 'lai-events-calendar' ) . '</a>';
		}
		$out .= '</div></form>';
		return $out;
	}

	/**
	 * Category <option>s, children indented under their parent.
	 *
	 * @param WP_Term[] $terms    All terms.
	 * @param int       $parent   Parent ID.
	 * @param int       $depth    Depth.
	 * @param string    $selected Selected slug.
	 * @return string
	 */
	private function category_options( $terms, $parent, $depth, $selected ) {
		$out = '';
		foreach ( $terms as $term ) {
			if ( (int) $term->parent !== (int) $parent ) {
				continue;
			}
			$out .= '<option value="' . esc_attr( $term->slug ) . '"' . selected( $selected, $term->slug, false ) . '>'
				. str_repeat( '&nbsp;&nbsp;&nbsp;', $depth ) . esc_html( $term->name ) . '</option>';
			if ( $depth < 3 ) {
				$out .= $this->category_options( $terms, $term->term_id, $depth + 1, $selected );
			}
		}
		// Terms whose parent has no events of its own still show (at the top level).
		if ( 0 === $parent ) {
			$ids = wp_list_pluck( $terms, 'term_id' );
			foreach ( $terms as $term ) {
				if ( (int) $term->parent && ! in_array( (int) $term->parent, array_map( 'intval', $ids ), true ) ) {
					$out .= '<option value="' . esc_attr( $term->slug ) . '"' . selected( $selected, $term->slug, false ) . '>' . esc_html( $term->name ) . '</option>';
					$out .= $this->category_options( $terms, $term->term_id, 1, $selected );
				}
			}
		}
		return $out;
	}

	/**
	 * "3 events match ..." line under the search form.
	 *
	 * @param array   $cal  State.
	 * @param array[] $rows Matching rows.
	 * @return string
	 */
	private function render_search_note( $cal, $rows ) {
		$parts = array();
		if ( '' !== $cal['q'] ) {
			/* translators: %s: search text. */
			$parts[] = sprintf( __( 'matching “%s”', 'lai-events-calendar' ), $cal['q'] );
		}
		if ( '' !== $cal['cat_name'] ) {
			/* translators: %s: category name. */
			$parts[] = sprintf( __( 'in %s', 'lai-events-calendar' ), $cal['cat_name'] );
		}
		$what  = implode( ' ', $parts );
		$count = 'photo' === $cal['view'] ? count( array_unique( wp_list_pluck( $rows, 'id' ) ) ) : count( $rows );
		if ( $count ) {
			/* translators: 1: number of events, 2: "matching “district” in District Events". */
			$text = sprintf( _n( '%1$d event %2$s on these dates.', '%1$d events %2$s on these dates.', $count, 'lai-events-calendar' ), $count, $what );
		} else {
			/* translators: %s: "matching “district” in District Events". */
			$text = sprintf( __( 'No events %s on these dates. Try other dates, or clear the search.', 'lai-events-calendar' ), $what );
		}
		return '<p class="cec-search-note" role="status">' . esc_html( $text ) . '</p>';
	}

	/**
	 * One day's cell in the Month or Week grid.
	 *
	 * @param array  $cal        State.
	 * @param string $date_key   Y-m-d.
	 * @param array  $day_events Events that day.
	 * @param int    $per_day    Events shown before "+N more" (0 = all).
	 * @param string $label      Visible date text.
	 * @return string
	 */
	private function render_day_cell( $cal, $date_key, $day_events, $per_day, $label ) {
		$is_today = ( $date_key === $cal['today'] );
		$classes  = 'cec-cal-day';
		if ( $is_today ) {
			$classes .= ' cec-is-today';
		}
		if ( ! empty( $day_events ) ) {
			$classes .= ' cec-has-events';
		}

		$out  = '<td class="' . esc_attr( $classes ) . '">';
		$out .= '<span class="cec-day-num">';
		// Weekday shows on phones, where the grid becomes a list and the header row is hidden.
		$num  = '<span class="cec-day-wd">' . esc_html( self::fmt( 'D', $date_key ) ) . ' </span>' . esc_html( $label );
		if ( in_array( 'day', $cal['views'], true ) ) {
			/* translators: %s: date. */
			$aria = sprintf( __( 'Events on %s', 'lai-events-calendar' ), self::fmt( 'l, F j, Y', $date_key ) );
			$out .= '<a class="cec-day-link" href="' . esc_url( $this->calendar_url( $cal, 'day', $date_key ) ) . '" rel="nofollow" aria-label="' . esc_attr( $aria ) . '">' . $num . '</a>';
		} else {
			$out .= $num;
		}
		if ( $is_today ) {
			$out .= ' <span class="cec-today-tag">' . esc_html__( 'Today', 'lai-events-calendar' ) . '</span>';
		}
		$out .= '</span>';

		if ( ! empty( $day_events ) ) {
			$out .= '<ul class="cec-day-events">';
			foreach ( array_values( $day_events ) as $n => $ev ) {
				ob_start();
				$this->render_day_event_button( $ev, $per_day > 0 && $n >= $per_day );
				$out .= ob_get_clean();
			}
			$out  .= '</ul>';
			$extra = $per_day > 0 ? count( $day_events ) - $per_day : 0;
			if ( $extra > 0 ) {
				$out .= sprintf(
					'<button type="button" class="cec-day-more" aria-expanded="false" data-more="%1$s" data-less="%2$s">%1$s</button>',
					/* translators: %d: number of hidden events. */
					esc_attr( sprintf( _n( '+%d more', '+%d more', $extra, 'lai-events-calendar' ), $extra ) ),
					esc_attr__( 'Show fewer', 'lai-events-calendar' )
				);
			}
		}
		$out .= '</td>';
		return $out;
	}

	/**
	 * Weekday header row for the grids.
	 *
	 * @return string
	 */
	private function weekday_header() {
		$full  = array( __( 'Sunday', 'lai-events-calendar' ), __( 'Monday', 'lai-events-calendar' ), __( 'Tuesday', 'lai-events-calendar' ), __( 'Wednesday', 'lai-events-calendar' ), __( 'Thursday', 'lai-events-calendar' ), __( 'Friday', 'lai-events-calendar' ), __( 'Saturday', 'lai-events-calendar' ) );
		$short = array( __( 'Sun', 'lai-events-calendar' ), __( 'Mon', 'lai-events-calendar' ), __( 'Tue', 'lai-events-calendar' ), __( 'Wed', 'lai-events-calendar' ), __( 'Thu', 'lai-events-calendar' ), __( 'Fri', 'lai-events-calendar' ), __( 'Sat', 'lai-events-calendar' ) );
		$start = (int) get_option( 'start_of_week', 0 );
		$out   = '<thead><tr>';
		for ( $i = 0; $i < 7; $i++ ) {
			$dow  = ( $start + $i ) % 7;
			$out .= '<th scope="col" abbr="' . esc_attr( $full[ $dow ] ) . '"><span aria-hidden="true">' . esc_html( $short[ $dow ] ) . '</span><span class="screen-reader-text">' . esc_html( $full[ $dow ] ) . '</span></th>';
		}
		return $out . '</tr></thead>';
	}

	/**
	 * Month view: the grid (as before 1.11.0, plus day links).
	 *
	 * @param array $cal     State.
	 * @param array $events  Events by day.
	 * @param int   $per_day Events per day before "+N more".
	 * @return string
	 */
	private function render_month( $cal, $events, $per_day ) {
		$start       = $cal['start'];
		$days        = (int) substr( $cal['end'], 8, 2 );
		$week_start  = (int) get_option( 'start_of_week', 0 );
		$first_dow   = (int) gmdate( 'w', strtotime( $start . ' 12:00:00 UTC' ) );
		$lead_blanks = ( $first_dow - $week_start + 7 ) % 7;

		$out  = '<table class="cec-cal-table cec-cal-table--month">';
		/* translators: %s: month and year. */
		$out .= '<caption class="screen-reader-text">' . esc_html( sprintf( __( 'Events for %s', 'lai-events-calendar' ), $cal['title'] ) ) . '</caption>';
		$out .= $this->weekday_header() . '<tbody><tr>';
		$out .= str_repeat( '<td class="cec-cal-empty" aria-hidden="true"></td>', $lead_blanks );
		$col  = $lead_blanks;
		for ( $d = 1; $d <= $days; $d++ ) {
			$key  = substr( $start, 0, 8 ) . sprintf( '%02d', $d );
			$out .= $this->render_day_cell( $cal, $key, isset( $events[ $key ] ) ? $events[ $key ] : array(), $per_day, (string) $d );
			$col++;
			if ( 0 === $col % 7 && $d < $days ) {
				$out .= '</tr><tr>';
			}
		}
		while ( 0 !== $col % 7 ) {
			$out .= '<td class="cec-cal-empty" aria-hidden="true"></td>';
			$col++;
		}
		return $out . '</tr></tbody></table>';
	}

	/**
	 * Week view: seven days side by side (stacked on phones), every event shown.
	 *
	 * @param array $cal    State.
	 * @param array $events Events by day.
	 * @return string
	 */
	private function render_week( $cal, $events ) {
		$out  = '<table class="cec-cal-table cec-cal-table--week">';
		/* translators: %s: dates of the week. */
		$out .= '<caption class="screen-reader-text">' . esc_html( sprintf( __( 'Events for %s', 'lai-events-calendar' ), $cal['title'] ) ) . '</caption>';
		$out .= $this->weekday_header() . '<tbody><tr>';
		for ( $i = 0; $i < 7; $i++ ) {
			$key  = self::add_days( $cal['start'], $i );
			$out .= $this->render_day_cell( $cal, $key, isset( $events[ $key ] ) ? $events[ $key ] : array(), 0, self::fmt( 'M j', $key ) );
		}
		return $out . '</tr></tbody></table>';
	}

	/**
	 * "6:30 pm – 8:00 pm", "All day", or "Continues" for the later days of a long event.
	 *
	 * @param array  $ev   Row.
	 * @param string $date Y-m-d the row is shown on.
	 * @return string
	 */
	private static function time_range_label( $ev, $date ) {
		if ( ! empty( $ev['all_day'] ) ) {
			return __( 'All day', 'lai-events-calendar' );
		}
		if ( ! empty( $ev['start_date'] ) && $date !== $ev['start_date'] ) {
			return __( 'Continues', 'lai-events-calendar' );
		}
		if ( empty( $ev['time'] ) ) {
			return '';
		}
		$fmt = get_option( 'time_format', 'g:i a' );
		$out = date_i18n( $fmt, strtotime( '2000-01-01 ' . $ev['time'] ) );
		$same_day = empty( $ev['end_date'] ) || $ev['end_date'] === $ev['start_date'];
		if ( ! empty( $ev['end_time'] ) && $ev['end_time'] !== $ev['time'] && $same_day ) {
			$out .= ' – ' . date_i18n( $fmt, strtotime( '2000-01-01 ' . $ev['end_time'] ) );
		}
		return $out;
	}

	/**
	 * Day and List views: events grouped by day, each with time, name, place and buttons.
	 *
	 * @param array  $cal        State.
	 * @param array  $events     Events by day.
	 * @param string $empty_text Text when there are none.
	 * @return string
	 */
	private function render_agenda( $cal, $events, $empty_text ) {
		$one_day = $cal['start'] === $cal['end'];
		$out     = '<div class="cec-agenda">';
		$any     = false;
		for ( $date = $cal['start']; $date <= $cal['end']; $date = self::add_days( $date, 1 ) ) {
			if ( empty( $events[ $date ] ) ) {
				continue;
			}
			$any = true;
			if ( ! $one_day ) {
				$heading = esc_html( self::fmt( 'l, F j', $date ) );
				if ( in_array( 'day', $cal['views'], true ) ) {
					$heading = '<a href="' . esc_url( $this->calendar_url( $cal, 'day', $date ) ) . '" rel="nofollow">' . $heading . '</a>';
				}
				if ( $date === $cal['today'] ) {
					$heading .= ' <span class="cec-today-tag">' . esc_html__( 'Today', 'lai-events-calendar' ) . '</span>';
				}
				$out .= '<h3 class="cec-agenda-day">' . $heading . '</h3>';
			}
			$out .= '<ul class="cec-agenda-items">';
			foreach ( $events[ $date ] as $ev ) {
				$out .= $this->render_agenda_item( $ev, $date );
			}
			$out .= '</ul>';
		}
		if ( ! $any ) {
			$out .= '<p class="cec-list-empty">' . esc_html( $empty_text ) . '</p>';
		}
		return $out . '</div>';
	}

	/**
	 * One event in the Day or List view.
	 *
	 * @param array  $ev   Row.
	 * @param string $date Y-m-d.
	 * @return string
	 */
	private function render_agenda_item( $ev, $date ) {
		$time  = self::time_range_label( $ev, $date );
		$title = esc_html( $ev['title'] );
		$out   = '<li class="cec-agenda-item">';
		$out  .= '<div class="cec-agenda-time">' . ( '' !== $time ? esc_html( $time ) : '&nbsp;' ) . '</div>';
		$out  .= '<div class="cec-agenda-body">';
		$out  .= ! empty( $ev['permalink'] )
			? '<a class="cec-agenda-title" href="' . esc_url( $ev['permalink'] ) . '">' . $title . '</a>'
			: '<span class="cec-agenda-title">' . $title . '</span>';

		$meta = '';
		if ( ! empty( $ev['category'] ) ) {
			$meta .= '<span class="cec-tag">' . esc_html( $ev['category'] ) . '</span>';
		}
		$attend = ! empty( $ev['attend'] ) ? CEC_Attendance::label( $ev['attend'] ) : '';
		if ( '' !== $attend ) {
			$meta .= '<span class="cec-tag cec-tag-attend">' . esc_html( $attend ) . '</span>';
		}
		if ( '' !== $meta ) {
			$out .= '<div class="cec-agenda-meta">' . $meta . '</div>';
		}
		if ( ! empty( $ev['location'] ) ) {
			$out .= '<div class="cec-agenda-loc">' . esc_html( $ev['location'] ) . '</div>';
		}

		$actions = '';
		if ( ! empty( $ev['join'] ) ) {
			$actions .= CEC_Attendance::button( $ev['join'], $ev['title'] );
		}
		if ( ! empty( $ev['register'] ) ) {
			$actions .= CEC_Registration::button( $ev['register'], $ev['title'], 'list' );
		}
		if ( '' !== $actions ) {
			$out .= '<div class="cec-agenda-actions">' . $actions . '</div>';
		}
		return $out . '</div></li>';
	}

	/**
	 * Photo view: one card per event (its first date on these dates), flyer first.
	 *
	 * @param array   $cal  State.
	 * @param array[] $rows Rows on these dates.
	 * @return string
	 */
	private function render_photo( $cal, $rows ) {
		usort(
			$rows,
			static function ( $a, $b ) {
				$c = strcmp( $a['start_date'], $b['start_date'] );
				return 0 !== $c ? $c : self::compare_by_time( $a, $b );
			}
		);
		$seen  = array();
		$cards = '';
		foreach ( $rows as $ev ) {
			$key = (string) $ev['id'];
			if ( isset( $seen[ $key ] ) ) {
				continue; // A repeating event shows once, at its first date here.
			}
			$seen[ $key ] = true;

			$link  = ! empty( $ev['permalink'] ) ? $ev['permalink'] : '';
			$shown = max( $ev['start_date'], $cal['start'] );
			if ( ! empty( $ev['flyer_img'] ) ) {
				$media = '<img src="' . esc_url( $ev['flyer_img'] ) . '" alt="" loading="lazy" decoding="async">';
			} else {
				$media = '<span class="cec-photo-date"><span class="cec-photo-date-mon">' . esc_html( self::fmt( 'M', $shown ) ) . '</span><span class="cec-photo-date-day">' . esc_html( self::fmt( 'j', $shown ) ) . '</span></span>';
			}

			$card  = '<li class="cec-photo-card' . ( ! empty( $ev['flyer_img'] ) ? ' cec-photo-card--flyer' : '' ) . '">';
			// The picture repeats the title link, so screen readers and keyboards skip it.
			$card .= $link
				? '<a class="cec-photo-media" href="' . esc_url( $link ) . '" tabindex="-1" aria-hidden="true">' . $media . '</a>'
				: '<span class="cec-photo-media" aria-hidden="true">' . $media . '</span>';
			$card .= '<div class="cec-photo-body"><h3 class="cec-photo-title">';
			$card .= $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $ev['title'] ) . '</a>' : esc_html( $ev['title'] );
			$card .= '</h3>';
			$card .= '<p class="cec-photo-when">' . esc_html( $ev['when'] ) . '</p>';
			if ( ! empty( $ev['repeats'] ) ) {
				$card .= '<p class="cec-photo-repeats">' . esc_html( $ev['repeats'] ) . '</p>';
			}
			if ( ! empty( $ev['location'] ) ) {
				$card .= '<p class="cec-photo-loc">' . esc_html( $ev['location'] ) . '</p>';
			}
			$attend = ! empty( $ev['attend'] ) ? CEC_Attendance::label( $ev['attend'] ) : '';
			if ( ! empty( $ev['category'] ) || '' !== $attend ) {
				$card .= '<div class="cec-agenda-meta">'
					. ( ! empty( $ev['category'] ) ? '<span class="cec-tag">' . esc_html( $ev['category'] ) . '</span>' : '' )
					. ( '' !== $attend ? '<span class="cec-tag cec-tag-attend">' . esc_html( $attend ) . '</span>' : '' )
					. '</div>';
			}
			$cards .= $card . '</div></li>';
		}
		if ( '' === $cards ) {
			return '<p class="cec-list-empty">' . esc_html__( 'No events on these dates.', 'lai-events-calendar' ) . '</p>';
		}
		return '<ul class="cec-photo-grid">' . $cards . '</ul>';
	}

	/**
	 * Render a single event chip inside a calendar day (a button that opens the modal).
	 *
	 * @param array $ev Event display data.
	 */
	private function render_day_event_button( $ev, $extra = false ) {
		// Colorblind-safe: the category is shown as a text label plus a shape marker,
		// not by color alone. Also expose a time label.
		$time_label = '';
		if ( $ev['all_day'] ) {
			$time_label = __( 'All day', 'lai-events-calendar' );
		} elseif ( ! empty( $ev['time'] ) ) {
			$time_label = date_i18n( get_option( 'time_format', 'g:i a' ), strtotime( '2000-01-01 ' . $ev['time'] ) );
		}

		// 1.11.0: Add to calendar links for this date (events stored on this site only).
		$ics  = '';
		$gcal = '';
		if ( is_int( $ev['id'] ) && ! empty( $ev['start_date'] ) ) {
			$ics  = CEC_Ics::url( $ev['id'], $ev['start_date'] );
			$gcal = CEC_Ics::google_url( $ev['id'], $ev['start_date'] );
		}

		$payload = wp_json_encode(
			array(
				'ics'      => $ics,
				'gcal'     => $gcal,
				'title'    => $ev['title'],
				'when'     => $ev['when'],
				'category' => $ev['category'],
				'location' => $ev['location'],
				'address'  => $ev['address'],
				'url'      => $ev['url'],
				'attend'   => isset( $ev['attend'] ) ? CEC_Attendance::label( $ev['attend'] ) : '',
				'join'     => isset( $ev['join'] ) ? $ev['join'] : '',
				'desc'     => $ev['desc'],
				'permalink'=> $ev['permalink'],
				'flyer'    => isset( $ev['flyer'] ) ? $ev['flyer'] : '',
				'flyerImg' => isset( $ev['flyer_img'] ) ? $ev['flyer_img'] : '',
				'flyerAlt' => isset( $ev['flyer_alt'] ) ? $ev['flyer_alt'] : '',
				'register' => ! empty( $ev['register']['url'] ) ? $ev['register']['url'] : '',
				'registerExternal' => ! empty( $ev['register']['external'] ),
			)
		);

		$marker = $this->category_marker( $ev['category'] );

		printf(
			'<li class="cec-day-event%5$s"><button type="button" class="cec-event-chip" data-cec-event="%1$s"><span class="cec-chip-marker" aria-hidden="true">%2$s</span>%3$s<span class="cec-chip-title">%4$s</span></button></li>',
			esc_attr( $payload ),
			esc_html( $marker ),
			$time_label ? '<span class="cec-chip-time">' . esc_html( $time_label ) . '</span>' : '',
			esc_html( $ev['title'] ),
			$extra ? ' cec-day-event--extra' : ''
		);
	}

	/**
	 * A shape/letter marker for a category, so categories are distinguishable
	 * without relying on color. Deterministic per category name.
	 *
	 * @param string $category Category name.
	 * @return string HTML-safe marker glyph.
	 */
	private function category_marker( $category ) {
		if ( '' === $category ) {
			return '&#9679;'; // filled circle
		}
		// A small rotating set of distinct shapes.
		$shapes = array( '&#9679;', '&#9632;', '&#9650;', '&#9670;', '&#9733;', '&#10006;', '&#9635;', '&#9651;' );
		$idx    = abs( crc32( $category ) ) % count( $shapes );
		return $shapes[ $idx ];
	}

	// -------------------------------------------------------------------------
	// Upcoming list shortcode.
	// -------------------------------------------------------------------------

	/**
	 * Render an upcoming-events list.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_list( $atts ) {
		wp_enqueue_style( 'cec-frontend' );

		$atts = shortcode_atts(
			array(
				'limit'    => 10,
				'category' => '', // 1.9.8: category slug(s), e.g. "monthly-district-meetings".
				'tag'      => '', // 1.9.8: tag slug(s), e.g. "district-13".
				'empty'    => '', // 1.9.8: text when nothing is coming up.
			),
			$atts,
			'cec_events_list'
		);

		$limit     = max( 1, (int) $atts['limit'] );
		$today     = current_time( 'Y-m-d' );
		$tax_query = self::list_tax_query( $atts['category'], $atts['tag'] );

		$rows  = array();
		$query = array(
			'post_type'      => CEC_POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'meta_key'       => '_cec_start_date',
			'orderby'        => 'meta_value',
			'order'          => 'ASC',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => '_cec_start_date',
					'value'   => $today,
					'compare' => '>=',
					'type'    => 'DATE',
				),
			),
		);
		$allowed = null;
		if ( $tax_query ) {
			$query['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			$ids                = get_posts(
				array(
					'post_type'      => CEC_POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'tax_query'      => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				)
			);
			$allowed            = array_flip( array_map( 'intval', $ids ) );
		}
		$events = get_posts( $query );
		foreach ( $events as $event ) {
			if ( ! CEC_Recurrence::is_repeating( $event->ID ) ) {
				$rows[] = $this->event_display_data( $event->ID, $event );
			}
		}
		$far = gmdate( 'Y-m-d', strtotime( $today . ' +1 year' ) );
		foreach ( $this->repeating_events( $far ) as $event ) {
			if ( null !== $allowed && ! isset( $allowed[ (int) $event->ID ] ) ) {
				continue;
			}
			$shown = 0;
			foreach ( CEC_Recurrence::occurrences( $event->ID, $today, $far ) as $occ ) {
				$rows[] = $this->occurrence_row( $event, $occ );
				if ( ++$shown >= $limit ) {
					break;
				}
			}
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return strcmp( $a['start_date'] . ' ' . $a['time'], $b['start_date'] . ' ' . $b['time'] );
			}
		);
		$rows = array_slice( $rows, 0, $limit );

		ob_start();
		echo '<div class="cec-list">';
		if ( empty( $rows ) ) {
			$empty = '' !== trim( (string) $atts['empty'] ) ? (string) $atts['empty'] : __( 'No upcoming events are scheduled right now.', 'lai-events-calendar' );
			echo '<p class="cec-list-empty">' . esc_html( $empty ) . '</p>';
		} else {
			echo '<ul class="cec-list-items">';
			foreach ( $rows as $row ) {
				echo '<li class="cec-list-item">';
				echo '<div class="cec-list-when">' . esc_html( $row['when'] ) . '</div>';
				echo '<div class="cec-list-body">';
				$title = esc_html( $row['title'] );
				if ( ! empty( $row['permalink'] ) ) {
					echo '<a class="cec-list-title" href="' . esc_url( $row['permalink'] ) . '">' . $title . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- title escaped above.
				} else {
					echo '<span class="cec-list-title">' . $title . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				if ( ! empty( $row['category'] ) ) {
					echo ' <span class="cec-tag">' . esc_html( $row['category'] ) . '</span>';
				}
				if ( ! empty( $row['attend'] ) && '' !== CEC_Attendance::label( $row['attend'] ) ) {
					echo ' <span class="cec-tag cec-tag-attend">' . esc_html( CEC_Attendance::label( $row['attend'] ) ) . '</span>';
				}
				if ( ! empty( $row['location'] ) ) {
					echo '<div class="cec-list-loc"><span class="dashicons dashicons-location" aria-hidden="true"></span> ' . esc_html( $row['location'] ) . '</div>';
				}
				if ( ! empty( $row['join'] ) ) {
					echo '<div class="cec-list-join">' . CEC_Attendance::button( $row['join'], $row['title'] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
				}
				if ( ! empty( $row['flyer'] ) ) {
					echo '<div class="cec-list-flyer"><span class="dashicons dashicons-format-image" aria-hidden="true"></span> <a href="' . esc_url( $row['flyer'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'View flyer', 'lai-events-calendar' ) . '</a></div>';
				}
				if ( ! empty( $row['register'] ) ) {
					echo '<div class="cec-list-register">' . CEC_Registration::button( $row['register'], $row['title'], 'list' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
				}
				echo '</div>';
				echo '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
		return ob_get_clean();
	}
}
