<?php
/**
 * The Events page (/events/) that "See the full calendar" links go to.
 * The page itself is made and edited by hand; this only finds it.
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Pages.
 */
class CEC_Pages {

	/**
	 * Remember the page at /events/ if none is chosen in Settings. Never creates or changes a page.
	 *
	 * @return int Page ID, or 0.
	 */
	public static function find_events_page() {
		$id = (int) cec_get_setting( 'events_page_id', 0 );
		if ( $id && get_post( $id ) && 'trash' !== get_post_status( $id ) ) {
			return $id;
		}
		$page = get_page_by_path( 'events' );
		if ( ! $page || 'trash' === $page->post_status ) {
			return 0;
		}
		$settings                   = get_option( 'cec_settings', array() );
		$settings['events_page_id'] = (int) $page->ID;
		update_option( 'cec_settings', $settings );
		return (int) $page->ID;
	}

	/**
	 * Address of the Events page, once published.
	 *
	 * @return string
	 */
	public static function events_page_url() {
		$id = (int) cec_get_setting( 'events_page_id', 0 );
		return ( $id && 'publish' === get_post_status( $id ) ) ? (string) get_permalink( $id ) : '';
	}
}
