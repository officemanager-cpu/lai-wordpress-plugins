<?php
/**
 * Registration button (1.9.7).
 *
 * An event can have a "Registration link" (a Google form, an A53 Registrations
 * page, any web address). If it has none but its description already holds a
 * registration form (the Area 53 Assembly Apps Script form, a Google form, or
 * an [a53mc_form] from the A53 Registrations plugin), the Register button
 * jumps down to that form instead.
 *
 * The button shows on the single event page, in upcoming-events lists and in
 * the calendar pop-up, and disappears at 11:59 PM (site time zone) on the
 * event's last day. For repeating events each date is judged on its own.
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Registration.
 */
class CEC_Registration {

	/** Post meta key for the typed-in registration link. */
	const META = '_cec_registration_url';

	/** HTML id placed just before a registration form in the description. */
	const ANCHOR = 'cec-register';

	/**
	 * Singleton instance.
	 *
	 * @var CEC_Registration
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return CEC_Registration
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
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . CEC_POST_TYPE, array( $this, 'save_meta_box' ), 10, 2 );
		// Before blocks and shortcodes are rendered (do_blocks runs at 9).
		add_filter( 'the_content', array( $this, 'insert_anchor' ), 8 );
		// Styles ride along with the plugin's front-end stylesheet (registered at 10).
		add_action( 'wp_enqueue_scripts', array( $this, 'add_styles' ), 20 );
	}

	/**
	 * Button styles, printed with the cec-frontend stylesheet wherever it loads
	 * (event pages, lists, calendar).
	 */
	public function add_styles() {
		$css = '.cec-single-register{margin:0 0 var(--cec-gap,1rem)}'
			. '.cec-list-register{margin-top:.5rem}'
			. '.cec-btn.cec-register-btn--list{min-height:40px;padding:.35em 1em;font-size:.95em}'
			. '.cec-modal-register{margin:0 0 var(--cec-gap,1rem)}'
			. '.cec-register-anchor{display:block;scroll-margin-top:6rem}'
			. '.cec-list .screen-reader-text,.cec-calendar .screen-reader-text{position:absolute!important;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}';
		wp_add_inline_style( 'cec-frontend', $css );
	}

	// -------------------------------------------------------------------------
	// Logic.
	// -------------------------------------------------------------------------

	/**
	 * Clean a registration link: http(s) web addresses and site paths ("/register/") only.
	 *
	 * @param string $url Raw value.
	 * @return string Clean URL or ''.
	 */
	public static function clean_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( preg_match( '#^/(?!/)#', $url ) ) {
			return esc_url_raw( $url );
		}
		// Any other scheme (javascript:, mailto:, data: ...) is refused.
		if ( preg_match( '#^[a-z][a-z0-9+.\-]*:(?!//)#i', $url ) || ( preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $url ) && ! preg_match( '#^https?://#i', $url ) ) ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * The typed-in registration link for an event, or ''.
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	public static function link( $id ) {
		return self::clean_url( get_post_meta( $id, self::META, true ) );
	}

	/**
	 * Regex for a registration form inside an event description.
	 *
	 * @return string
	 */
	private static function form_pattern() {
		return '~<iframe\b[^>]*(?:\bid\s*=\s*["\']a53-register["\']|\bsrc\s*=\s*["\'][^"\']*(?:script\.google\.com/macros/|docs\.google\.com/forms/|forms\.gle/))[^>]*>|\[a53mc_form\b~i';
	}

	/**
	 * Does an event description hold a registration form?
	 *
	 * @param string $content Raw post content.
	 * @return bool
	 */
	public static function form_in_content( $content ) {
		return (bool) preg_match( self::form_pattern(), (string) $content );
	}

	/**
	 * Where the Register button should go, ignoring dates.
	 *
	 * @param int         $id      Event ID.
	 * @param string|null $content Raw post content (fetched if null).
	 * @return array|null ['url' => string, 'external' => bool] or null.
	 */
	public static function target( $id, $content = null ) {
		$link = self::link( $id );
		if ( '' !== $link ) {
			$host     = wp_parse_url( home_url(), PHP_URL_HOST );
			$link_host = wp_parse_url( $link, PHP_URL_HOST );
			return array(
				'url'      => $link,
				'external' => $link_host && strtolower( $link_host ) !== strtolower( (string) $host ),
			);
		}
		if ( null === $content ) {
			$content = get_post_field( 'post_content', $id );
		}
		if ( self::form_in_content( $content ) ) {
			return array(
				'url'      => get_permalink( $id ) . '#' . self::ANCHOR,
				'external' => false,
			);
		}
		return null;
	}

	/**
	 * Is registration still open for a date? Open until 11:59:59 PM on that
	 * date in the site's time zone.
	 *
	 * @param string   $end_date Y-m-d (the event's or this date's last day).
	 * @param int|null $now      Unix time (for tests); default now.
	 * @return bool
	 */
	public static function is_open( $end_date, $now = null ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $end_date ) ) {
			return false;
		}
		$cutoff = ( new DateTime( $end_date . ' 23:59:59', wp_timezone() ) )->getTimestamp();
		return ( null === $now ? time() : (int) $now ) <= $cutoff;
	}

	/**
	 * Register target for one date of an event, or null when closed or none.
	 *
	 * @param int         $id       Event ID.
	 * @param string      $end_date Y-m-d last day of this date.
	 * @param string|null $content  Raw post content (fetched if null).
	 * @return array|null
	 */
	public static function for_date( $id, $end_date, $content = null ) {
		if ( ! self::is_open( $end_date ) ) {
			return null;
		}
		return self::target( $id, $content );
	}

	/**
	 * Register target for the single event page: the event's last day, or for
	 * a repeating event its next date.
	 *
	 * @param int $id Event ID.
	 * @return array|null
	 */
	public static function for_event_page( $id ) {
		if ( CEC_Recurrence::is_repeating( $id ) ) {
			$next = CEC_Recurrence::next_occurrence( $id, current_time( 'Y-m-d' ) );
			if ( ! $next ) {
				return null;
			}
			$end = ! empty( $next['end'] ) ? $next['end'] : $next['start'];
		} else {
			$end = get_post_meta( $id, '_cec_end_date', true );
			if ( ! $end ) {
				$end = get_post_meta( $id, '_cec_start_date', true );
			}
		}
		return self::for_date( $id, $end );
	}

	/**
	 * Button markup.
	 *
	 * @param array  $target  From target()/for_date().
	 * @param string $title   Event title (for screen readers).
	 * @param string $context single | list.
	 * @return string
	 */
	public static function button( $target, $title, $context = 'single' ) {
		if ( empty( $target['url'] ) ) {
			return '';
		}
		$attrs = ! empty( $target['external'] ) ? ' target="_blank" rel="noopener"' : '';
		$sr    = ! empty( $target['external'] )
			/* translators: %s: event title. */
			? sprintf( __( 'for %s (opens in a new tab)', 'lai-events-calendar' ), wp_strip_all_tags( $title ) )
			/* translators: %s: event title. */
			: sprintf( __( 'for %s', 'lai-events-calendar' ), wp_strip_all_tags( $title ) );
		return '<a class="cec-btn cec-btn-primary wp-element-button cec-register-btn cec-register-btn--' . esc_attr( $context ) . '" href="' . esc_url( $target['url'] ) . '"' . $attrs . '>'
			. esc_html__( 'Register', 'lai-events-calendar' )
			. ' <span class="screen-reader-text">' . esc_html( $sr ) . '</span></a>';
	}

	// -------------------------------------------------------------------------
	// Single event page: anchor before the form in the description.
	// -------------------------------------------------------------------------

	/**
	 * Put an anchor just before the first registration form in the description,
	 * so "Register" buttons can jump to it.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function insert_anchor( $content ) {
		if ( ! is_singular( CEC_POST_TYPE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		if ( false !== strpos( $content, 'id="' . self::ANCHOR . '"' ) ) {
			return $content;
		}
		return (string) preg_replace(
			self::form_pattern(),
			'<span id="' . self::ANCHOR . '" class="cec-register-anchor"></span>$0',
			$content,
			1
		);
	}

	// -------------------------------------------------------------------------
	// Editor box.
	// -------------------------------------------------------------------------

	/**
	 * Add the "Registration" box to the event editor.
	 */
	public function add_meta_box() {
		add_meta_box(
			'cec-registration',
			__( 'Registration', 'lai-events-calendar' ),
			array( $this, 'render_meta_box' ),
			CEC_POST_TYPE,
			'side',
			'default'
		);
	}

	/**
	 * Render the "Registration" box.
	 *
	 * @param WP_Post $post Event.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'cec_registration_save', 'cec_registration_nonce' );
		$value = get_post_meta( $post->ID, self::META, true );
		echo '<p><label for="cec_registration_url"><strong>' . esc_html__( 'Registration link', 'lai-events-calendar' ) . '</strong></label></p>';
		echo '<input type="text" inputmode="url" class="widefat" id="cec_registration_url" name="cec_registration_url" value="' . esc_attr( $value ) . '" placeholder="https://" />';
		echo '<p class="description">' . esc_html__( 'Paste the address of the registration page (a Google form, or a page on this site). A "Register" button then shows on the event page, in event lists and in the calendar.', 'lai-events-calendar' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Leave it blank if the registration form is already in the event description: the button will jump down to it.', 'lai-events-calendar' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'The button disappears at 11:59 PM on the last day of the event.', 'lai-events-calendar' ) . '</p>';
		if ( '' === trim( (string) $value ) && self::form_in_content( $post->post_content ) ) {
			echo '<p><span class="dashicons dashicons-yes" aria-hidden="true"></span> ' . esc_html__( 'A registration form was found in this event\'s description, so the button will jump to it.', 'lai-events-calendar' ) . '</p>';
		}
	}

	/**
	 * Save the "Registration" box.
	 *
	 * @param int     $post_id Event ID.
	 * @param WP_Post $post    Event.
	 */
	public function save_meta_box( $post_id, $post ) {
		if ( ! isset( $_POST['cec_registration_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cec_registration_nonce'] ) ), 'cec_registration_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$raw = isset( $_POST['cec_registration_url'] ) ? sanitize_text_field( wp_unslash( $_POST['cec_registration_url'] ) ) : '';
		$url = self::clean_url( $raw );
		if ( '' === $url ) {
			delete_post_meta( $post_id, self::META );
		} else {
			update_post_meta( $post_id, self::META, $url );
		}
	}
}
