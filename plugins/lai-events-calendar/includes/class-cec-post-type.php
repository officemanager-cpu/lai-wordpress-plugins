<?php
/**
 * Registers the event post type, taxonomy, custom statuses, and meta fields.
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Post_Type.
 */
class CEC_Post_Type {

	/**
	 * Singleton instance.
	 *
	 * @var CEC_Post_Type
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return CEC_Post_Type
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
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'init', array( __CLASS__, 'register_taxonomy' ) );
		add_action( 'init', array( __CLASS__, 'register_tags' ), 20 );
		add_action( 'init', array( __CLASS__, 'register_statuses' ) );
		add_action( 'init', array( __CLASS__, 'register_meta' ) );
	}

	/**
	 * Register the event custom post type.
	 */
	public static function register_post_type() {
		$labels = array(
			'name'               => __( 'Events', 'lai-events-calendar' ),
			'singular_name'      => __( 'Event', 'lai-events-calendar' ),
			'menu_name'          => __( 'Events Calendar', 'lai-events-calendar' ),
			'add_new'            => __( 'Add Event', 'lai-events-calendar' ),
			'add_new_item'       => __( 'Add New Event', 'lai-events-calendar' ),
			'edit_item'          => __( 'Edit Event', 'lai-events-calendar' ),
			'new_item'           => __( 'New Event', 'lai-events-calendar' ),
			'view_item'          => __( 'View Event', 'lai-events-calendar' ),
			'search_items'       => __( 'Search Events', 'lai-events-calendar' ),
			'not_found'          => __( 'No events found', 'lai-events-calendar' ),
			'not_found_in_trash' => __( 'No events found in Trash', 'lai-events-calendar' ),
			'all_items'          => __( 'All Events', 'lai-events-calendar' ),
		);

		$args = array(
			'labels'             => $labels,
			'public'             => true,
			'show_ui'            => true,
			'show_in_menu'       => 'cec-events', // Nested under our own top-level menu.
			'show_in_rest'       => true,
			// /events/ belongs to the Events page (and news posts in the "events" category
			// live under /events/...), so single events use /event/..., the address The
			// Events Calendar used, which keeps old event links working.
			'has_archive'        => false,
			'rewrite'            => array( 'slug' => 'event', 'with_front' => false ),
			'menu_icon'          => 'dashicons-calendar-alt',
			'supports'           => array( 'title', 'editor', 'thumbnail', 'author' ),
			'capability_type'    => 'post',
			'map_meta_cap'       => true,
		);

		register_post_type( CEC_POST_TYPE, $args );
	}

	/**
	 * Register the event category taxonomy.
	 */
	/**
	 * Let events use ordinary tags too (e.g. "district-13"), as The Events Calendar did.
	 */
	public static function register_tags() {
		register_taxonomy_for_object_type( 'post_tag', CEC_POST_TYPE );
	}

	public static function register_taxonomy() {
		$labels = array(
			'name'          => __( 'Event Categories', 'lai-events-calendar' ),
			'singular_name' => __( 'Event Category', 'lai-events-calendar' ),
			'search_items'  => __( 'Search Categories', 'lai-events-calendar' ),
			'all_items'     => __( 'All Categories', 'lai-events-calendar' ),
			'edit_item'     => __( 'Edit Category', 'lai-events-calendar' ),
			'update_item'   => __( 'Update Category', 'lai-events-calendar' ),
			'add_new_item'  => __( 'Add New Category', 'lai-events-calendar' ),
			'new_item_name' => __( 'New Category Name', 'lai-events-calendar' ),
			'menu_name'     => __( 'Categories', 'lai-events-calendar' ),
		);

		register_taxonomy(
			CEC_TAXONOMY,
			CEC_POST_TYPE,
			array(
				'labels'            => $labels,
				'hierarchical'      => true,
				'public'            => true,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rewrite'           => array( 'slug' => 'event-category' ),
			)
		);
	}

	/**
	 * Register the custom moderation statuses.
	 */
	public static function register_statuses() {
		register_post_status(
			CEC_STATUS_PENDING,
			array(
				'label'                     => _x( 'Pending Review', 'event status', 'lai-events-calendar' ),
				'public'                    => false,
				'internal'                  => false,
				'protected'                 => true,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of pending events. */
				'label_count'               => _n_noop( 'Pending Review <span class="count">(%s)</span>', 'Pending Review <span class="count">(%s)</span>', 'lai-events-calendar' ),
			)
		);

		register_post_status(
			CEC_STATUS_REJECTED,
			array(
				'label'                     => _x( 'Declined', 'event status', 'lai-events-calendar' ),
				'public'                    => false,
				'internal'                  => false,
				'protected'                 => true,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of declined events. */
				'label_count'               => _n_noop( 'Declined <span class="count">(%s)</span>', 'Declined <span class="count">(%s)</span>', 'lai-events-calendar' ),
			)
		);
	}

	/**
	 * Register event meta fields (single, sanitized, exposed to REST).
	 */
	public static function register_meta() {
		$meta_fields = self::meta_definitions();

		foreach ( $meta_fields as $key => $args ) {
			register_post_meta(
				CEC_POST_TYPE,
				$key,
				array(
					'type'              => $args['type'],
					'single'            => true,
					// Organizer contact details never go in the public data feed (Tradition Twelve).
					'show_in_rest'      => ! in_array( $key, array( '_cec_organizer_name', '_cec_organizer_email' ), true ),
					'sanitize_callback' => $args['sanitize'],
					'auth_callback'     => function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
	}

	/**
	 * Central definition of the event meta fields.
	 *
	 * @return array
	 */
	public static function meta_definitions() {
		return array(
			'_cec_start_date'      => array(
				'type'     => 'string',
				'sanitize' => array( __CLASS__, 'sanitize_date' ),
				'label'    => __( 'Start date', 'lai-events-calendar' ),
			),
			'_cec_start_time'      => array(
				'type'     => 'string',
				'sanitize' => array( __CLASS__, 'sanitize_time' ),
				'label'    => __( 'Start time', 'lai-events-calendar' ),
			),
			'_cec_end_date'        => array(
				'type'     => 'string',
				'sanitize' => array( __CLASS__, 'sanitize_date' ),
				'label'    => __( 'End date', 'lai-events-calendar' ),
			),
			'_cec_end_time'        => array(
				'type'     => 'string',
				'sanitize' => array( __CLASS__, 'sanitize_time' ),
				'label'    => __( 'End time', 'lai-events-calendar' ),
			),
			'_cec_all_day'         => array(
				'type'     => 'string',
				'sanitize' => 'sanitize_text_field',
				'label'    => __( 'All day', 'lai-events-calendar' ),
			),
			'_cec_location_name'   => array(
				'type'     => 'string',
				'sanitize' => 'sanitize_text_field',
				'label'    => __( 'Location name', 'lai-events-calendar' ),
			),
			'_cec_address'         => array(
				'type'     => 'string',
				'sanitize' => 'sanitize_textarea_field',
				'label'    => __( 'Address', 'lai-events-calendar' ),
			),
			'_cec_organizer_name'  => array(
				'type'     => 'string',
				'sanitize' => 'sanitize_text_field',
				'label'    => __( 'Organizer name', 'lai-events-calendar' ),
			),
			'_cec_organizer_email' => array(
				'type'     => 'string',
				'sanitize' => 'sanitize_email',
				'label'    => __( 'Organizer email', 'lai-events-calendar' ),
			),
			'_cec_event_url'       => array(
				'type'     => 'string',
				'sanitize' => 'esc_url_raw',
				'label'    => __( 'Website / more info', 'lai-events-calendar' ),
			),
		);
	}

	/**
	 * Sanitize a Y-m-d date string. Returns '' if invalid.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function sanitize_date( $value ) {
		$value = sanitize_text_field( $value );
		$d     = DateTime::createFromFormat( 'Y-m-d', $value );
		if ( $d && $d->format( 'Y-m-d' ) === $value ) {
			return $value;
		}
		return '';
	}

	/**
	 * Sanitize an H:i time string. Returns '' if invalid.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function sanitize_time( $value ) {
		$value = sanitize_text_field( $value );
		if ( '' === $value ) {
			return '';
		}
		$d = DateTime::createFromFormat( 'H:i', $value );
		if ( $d && $d->format( 'H:i' ) === $value ) {
			return $value;
		}
		return '';
	}
}
