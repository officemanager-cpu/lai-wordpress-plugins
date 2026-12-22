<?php
/**
 * How people attend an event (1.10.0): in person, online only, or hybrid,
 * with a separate "Join virtual meeting" link.
 *
 * The join link is its own field, apart from "Website / more info", so an
 * event can have both (for example a Google Meet link and a flyer page).
 * Online and hybrid events show a "Join virtual meeting" button on the event
 * page, in the calendar pop-up and in upcoming lists.
 * Online-only events hide the address (no "View map" to nowhere).
 *
 * Meta: _cec_attendance ('in_person', 'online' or 'hybrid'; empty on older
 * events, treated as in person) and _cec_join_url (http/https only).
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Attendance.
 */
class CEC_Attendance {

	const MODE = '_cec_attendance';
	const JOIN = '_cec_join_url';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_meta' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	/**
	 * Register the two meta fields (public: they are shown on the event page).
	 */
	public static function register_meta() {
		register_post_meta(
			CEC_POST_TYPE,
			self::MODE,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_mode' ),
				'auth_callback'     => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
		register_post_meta(
			CEC_POST_TYPE,
			self::JOIN,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_url' ),
				'auth_callback'     => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}

	/**
	 * Small script for the submission form and the event editor: show the join
	 * link box only for online/hybrid, hide the address for online-only, and add
	 * both to the form's preview. Without JavaScript every field shows.
	 */
	public static function register_assets() {
		wp_register_script( 'cec-attendance', CEC_PLUGIN_URL . 'assets/js/attendance.js', array(), CEC_VERSION, true );
		if ( wp_style_is( 'cec-frontend', 'registered' ) ) {
			wp_add_inline_style( 'cec-frontend', self::css() );
		}
	}

	/**
	 * A few layout rules for the choice and the buttons (colours come from the theme).
	 *
	 * @return string
	 */
	public static function css() {
		return '.cec-attendance{border:0;padding:0;margin:0 0 1rem;min-width:0}'
			. '.cec-attendance legend{font-weight:600;padding:0;margin-bottom:.35rem}'
			. '.cec-attendance-choice{display:flex;gap:.5rem;align-items:center;margin:.2rem 0;font-weight:normal}'
			. '.cec-join-field[hidden],.cec-field[hidden],.cec-metabox-full[hidden]{display:none}'
			. '.cec-single-cta .cec-join-btn,.cec-modal-join .cec-join-btn{margin-right:.5rem}'
			. '.cec-list-join{margin-top:.35rem}';
	}

	/**
	 * The three choices, in form order.
	 *
	 * @return array
	 */
	public static function modes() {
		return array(
			'in_person' => __( 'In person', 'lai-events-calendar' ),
			'online'    => __( 'Online only', 'lai-events-calendar' ),
			'hybrid'    => __( 'Hybrid (in person and online)', 'lai-events-calendar' ),
		);
	}

	/**
	 * Sanitize a mode value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_mode( $value ) {
		$value = sanitize_key( (string) $value );
		return array_key_exists( $value, self::modes() ) ? $value : '';
	}

	/**
	 * Sanitize a join link: http or https only.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_url( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || preg_match( '/\s/', $value ) ) {
			return '';
		}
		if ( ! preg_match( '#^[a-z][a-z0-9+.-]*:#i', $value ) ) {
			$value = 'https://' . ltrim( $value, '/' ); // "meet.google.com/abc" -> https://...
		}
		$url = esc_url_raw( $value, array( 'http', 'https' ) );
		return preg_match( '#^https?://[^\s/]+#i', $url ) ? $url : '';
	}

	/**
	 * Mode for an event ('in_person' when not set).
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	public static function mode( $id ) {
		$mode = self::sanitize_mode( get_post_meta( $id, self::MODE, true ) );
		return '' === $mode ? 'in_person' : $mode;
	}

	/**
	 * Is the event online or hybrid?
	 *
	 * @param int $id Event ID.
	 * @return bool
	 */
	public static function is_online( $id ) {
		return in_array( self::mode( $id ), array( 'online', 'hybrid' ), true );
	}

	/**
	 * Join link, only for online/hybrid events.
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	public static function join_url( $id ) {
		return self::is_online( $id ) ? self::sanitize_url( get_post_meta( $id, self::JOIN, true ) ) : '';
	}

	/**
	 * Short label for lists and the details box ('' for in person).
	 *
	 * @param string $mode Mode.
	 * @return string
	 */
	public static function label( $mode ) {
		if ( 'online' === $mode ) {
			return __( 'Online', 'lai-events-calendar' );
		}
		if ( 'hybrid' === $mode ) {
			return __( 'In person and online', 'lai-events-calendar' );
		}
		return '';
	}

	/**
	 * Save both fields.
	 *
	 * @param int    $post_id Event ID.
	 * @param string $mode    Mode.
	 * @param string $url     Join link.
	 */
	public static function save( $post_id, $mode, $url ) {
		$mode = self::sanitize_mode( $mode );
		$url  = self::sanitize_url( $url );
		update_post_meta( $post_id, self::MODE, '' === $mode ? 'in_person' : $mode );
		if ( in_array( $mode, array( 'online', 'hybrid' ), true ) && '' !== $url ) {
			update_post_meta( $post_id, self::JOIN, $url );
		} else {
			delete_post_meta( $post_id, self::JOIN );
		}
	}

	/**
	 * "Join virtual meeting" button.
	 *
	 * @param string $url   Join link.
	 * @param string $title Event title (for screen readers).
	 * @param string $class Extra class.
	 * @return string
	 */
	public static function button( $url, $title, $class = '' ) {
		if ( '' === $url ) {
			return '';
		}
		return '<a class="cec-btn cec-btn-primary wp-element-button cec-join-btn ' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">'
			. esc_html__( 'Join virtual meeting', 'lai-events-calendar' ) . ' &rarr;'
			. '<span class="screen-reader-text"> ' . esc_html(
				/* translators: %s: event title. */
				sprintf( __( 'for %s (opens in a new tab)', 'lai-events-calendar' ), $title )
			) . '</span></a>';
	}

	/**
	 * The fields, shared by the submission form and the event editor.
	 *
	 * @param string $mode   Current mode.
	 * @param string $url    Current join link.
	 * @param string $prefix Field name prefix ('cec_' on the form, '_cec_' in the editor).
	 * @return string
	 */
	public static function fields( $mode, $url, $prefix ) {
		$mode     = self::sanitize_mode( $mode );
		$mode     = '' === $mode ? 'in_person' : $mode;
		$name     = $prefix . 'attendance';
		$join     = $prefix . 'join_url';
		$out      = '<fieldset class="cec-field cec-attendance" data-cec-attendance>';
		$out     .= '<legend>' . esc_html__( 'How do people attend?', 'lai-events-calendar' ) . '</legend>';
		foreach ( self::modes() as $key => $text ) {
			$out .= '<label class="cec-attendance-choice"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $key ) . '"' . checked( $mode, $key, false ) . '> ' . esc_html( $text ) . '</label>';
		}
		$out .= '</fieldset>';
		$out .= '<div class="cec-field cec-join-field" data-cec-join>';
		$out .= '<label for="' . esc_attr( $join ) . '">' . esc_html__( 'Join link (Google Meet, Zoom, etc.)', 'lai-events-calendar' ) . '</label>';
		$out .= '<input type="url" id="' . esc_attr( $join ) . '" name="' . esc_attr( $join ) . '" value="' . esc_attr( $url ) . '" placeholder="https://" aria-describedby="' . esc_attr( $join ) . '_help">';
		$out .= '<p class="cec-help" id="' . esc_attr( $join ) . '_help">' . esc_html__( 'For online or hybrid meetings. Shows as a "Join virtual meeting" button. Leave blank if the link is shared another way. Keep the address below for hybrid meetings.', 'lai-events-calendar' ) . '</p>';
		$out .= '</div>';
		return $out;
	}
}
