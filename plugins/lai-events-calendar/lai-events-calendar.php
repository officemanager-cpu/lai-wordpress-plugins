<?php
/**
 * Plugin Name:       LAI Events Calendar
 * Description:       A calendar of A.A. events for Lancaster Area Intergroup. Groups share an event (with a flyer) on a simple form, check it over, and it waits for the office to approve it before it shows on the site.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Lancaster Area Intergroup (adapted from Area 53 Events Calendar 1.11.11)
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lai-events-calendar
 *
 * The cec_ names (shortcodes, settings, classes) are kept from the Area 53 plugin, so its
 * later fixes are easy to bring over.
 *
 * @package LAI_Events_Calendar
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// -----------------------------------------------------------------------------
// Constants
// -----------------------------------------------------------------------------
define( 'CEC_VERSION', '1.0.0' );
define( 'CEC_DEFAULT_NOTIFY', 'officemanager@lancasterareaintergroup.org' ); // Where new events are sent for review.
define( 'CEC_PLUGIN_FILE', __FILE__ );
define( 'CEC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CEC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CEC_POST_TYPE', 'cec_event' );
define( 'CEC_TAXONOMY', 'cec_event_category' );

// Custom post statuses used for the moderation workflow.
define( 'CEC_STATUS_PENDING', 'cec_pending' ); // Waiting for review.
define( 'CEC_STATUS_REJECTED', 'cec_rejected' ); // Reviewed and declined.

// -----------------------------------------------------------------------------
// Includes
// -----------------------------------------------------------------------------
require_once CEC_PLUGIN_DIR . 'includes/class-cec-post-type.php';
require_once CEC_PLUGIN_DIR . 'includes/class-cec-emails.php';
require_once CEC_PLUGIN_DIR . 'includes/class-cec-submission.php';
require_once CEC_PLUGIN_DIR . 'includes/class-cec-admin.php';
require_once CEC_PLUGIN_DIR . 'includes/class-cec-display.php';
require_once CEC_PLUGIN_DIR . 'includes/class-cec-ics.php';
require_once CEC_PLUGIN_DIR . 'includes/class-cec-feed.php';
require_once CEC_PLUGIN_DIR . 'includes/class-cec-flyers.php';
require_once CEC_PLUGIN_DIR . 'includes/class-cec-registration.php';
require_once CEC_PLUGIN_DIR . 'includes/class-cec-featured.php';
require_once CEC_PLUGIN_DIR . 'includes/class-cec-archive.php';
require_once CEC_PLUGIN_DIR . 'includes/class-cec-attendance.php';
require_once CEC_PLUGIN_DIR . 'includes/class-cec-recurrence.php';
require_once CEC_PLUGIN_DIR . 'includes/class-cec-retention.php';
require_once CEC_PLUGIN_DIR . 'includes/class-cec-pages.php';
require_once CEC_PLUGIN_DIR . 'includes/api.php';

/**
 * Boot the plugin once all plugins are loaded.
 */
function cec_init() {
	CEC_Post_Type::instance();
	CEC_Submission::instance();
	CEC_Admin::instance();
	CEC_Display::instance();
	CEC_Ics::init();
	CEC_Feed::init();
	CEC_Flyers::instance();
	CEC_Registration::instance();
	CEC_Featured::instance();
	CEC_Archive::instance();
	CEC_Attendance::init();
	CEC_Recurrence::instance();
	CEC_Retention::instance();

	load_plugin_textdomain( 'lai-events-calendar', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'plugins_loaded', 'cec_init' );

// -----------------------------------------------------------------------------
// Activation / Deactivation
// -----------------------------------------------------------------------------

/**
 * On activation: register the post type & statuses, seed default settings,
 * then flush rewrite rules so event permalinks work immediately.
 */
function cec_activate() {
	// Make sure the CPT + statuses exist before flushing rewrites.
	CEC_Post_Type::register_post_type();
	CEC_Post_Type::register_taxonomy();
	CEC_Post_Type::register_statuses();

	// Seed default settings if none exist.
	$defaults = array(
		'notify_email'    => CEC_DEFAULT_NOTIFY,
		'require_login'   => 0,
		'flyer_uploads'   => 1,
		// Organizers' names and emails are removed 90 days after a decision (Tradition Twelve).
		'retention_contact_days' => 90,
		'terms_text'      => __( 'The information above is correct, this is an A.A. event, and I am free to share it for the group or committee holding it.', 'lai-events-calendar' ),
		'success_message' => __( 'Thank you! Your event is on its way to the LAI office. Someone will look it over, and you will get an email when it is on the calendar.', 'lai-events-calendar' ),
	);
	$existing = get_option( 'cec_settings', array() );
	if ( empty( $existing ) ) {
		add_option( 'cec_settings', $defaults );
	}

	// Seed a few starter categories the first time only.
	if ( ! get_option( 'cec_categories_seeded' ) ) {
		$starter = array(
			__( 'LAI Event', 'lai-events-calendar' ),
			__( 'Group Event', 'lai-events-calendar' ),
			__( 'District Event', 'lai-events-calendar' ),
			__( 'Area 53 Event', 'lai-events-calendar' ),
			__( 'Workshop', 'lai-events-calendar' ),
			__( 'Social / Fellowship', 'lai-events-calendar' ),
			__( 'Service Meeting', 'lai-events-calendar' ),
		);
		foreach ( $starter as $name ) {
			if ( ! term_exists( $name, CEC_TAXONOMY ) ) {
				wp_insert_term( $name, CEC_TAXONOMY );
			}
		}
		update_option( 'cec_categories_seeded', 1 );
	}

	CEC_Submission::ensure_submit_page();
	CEC_Pages::find_events_page();
	update_option( 'cec_version', CEC_VERSION );

	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'cec_activate' );

/**
 * After an update (e.g. "Replace current with uploaded", which does not re-run
 * activation), do the same one-time setup.
 */
add_action(
	'admin_init',
	function () {
		if ( get_option( 'cec_version' ) !== CEC_VERSION && current_user_can( 'manage_options' ) ) {
			CEC_Submission::ensure_submit_page();
			CEC_Pages::find_events_page();
			update_option( 'cec_version', CEC_VERSION );
			flush_rewrite_rules(); // Event addresses changed to /event/ in 1.9.4.
		}
	}
);

/**
 * On deactivation: flush rewrite rules. Data is intentionally preserved.
 */
function cec_deactivate() {
	CEC_Retention::unschedule();
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'cec_deactivate' );

/**
 * Convenience accessor for a single setting.
 *
 * @param string $key     Setting key.
 * @param mixed  $default Fallback value.
 * @return mixed
 */
function cec_get_setting( $key, $default = '' ) {
	$settings = get_option( 'cec_settings', array() );
	return isset( $settings[ $key ] ) && '' !== $settings[ $key ] ? $settings[ $key ] : $default;
}
