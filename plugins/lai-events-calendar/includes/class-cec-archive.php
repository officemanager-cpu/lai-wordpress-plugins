<?php
/**
 * Event category pages (1.9.8), e.g. /event-category/monthly-standing-committee-meetings/.
 *
 * These pages used the theme's ordinary post list, which shows each event's
 * *publish* date (for imported events, the import day) and lists old events
 * first by publish order. Here the list on an event category page is replaced
 * with the plugin's own upcoming-events list for that category: only events
 * still to come, soonest first, with each event's real date and time, and
 * repeating events at their next dates. When nothing is coming up it says so
 * and links to the full calendar.
 *
 * The page heading and description still come from the theme. Works with any
 * block theme whose archive template uses a Query Loop that follows the page
 * (Area 53 Block's archive.html does). Nothing is stored or changed.
 *
 * Also (1.9.9):
 *  - A single event page no longer shows the post's publish date under the
 *    title (for imported events that was the import day, "October 25, 2026").
 *    The event's real dates are in the Event details box. Only the date of the
 *    event being viewed is hidden; dates in other lists on the page stay.
 *  - Retired post categories (by default the old "Events" category, slug
 *    events-2, at /events-2/) send visitors to the Events page with a
 *    permanent redirect. The posts and the category are not touched, and the
 *    posts keep their own addresses. Filter: cec_retired_post_categories.
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Archive.
 */
class CEC_Archive {

	/** How many dates a category page lists. */
	const LIMIT = 30;

	/**
	 * Singleton instance.
	 *
	 * @var CEC_Archive
	 */
	private static $instance = null;

	/**
	 * Whether the list has been printed on this page.
	 *
	 * @var bool
	 */
	private $done = false;

	/**
	 * Get the singleton instance.
	 *
	 * @return CEC_Archive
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
		add_filter( 'render_block_core/query', array( $this, 'replace_query_block' ), 10, 2 );
		add_filter( 'render_block_core/post-date', array( $this, 'hide_event_post_date' ), 10, 3 );
		// The event page shows the whole flyer itself, so the theme's cropped copy isn't needed.
		add_filter( 'render_block_core/post-featured-image', array( $this, 'hide_event_post_date' ), 10, 3 );
		add_action( 'template_redirect', array( $this, 'redirect_retired_categories' ), 2 );
		add_shortcode( 'cec_category_events', array( $this, 'shortcode' ) );
	}

	/**
	 * On a single event page, drop the theme's post date for that event
	 * (the publish date, not the event date). Other posts' dates on the same
	 * page, e.g. a news list in the footer, are left alone.
	 *
	 * @param string        $content  Rendered block.
	 * @param array         $block    Parsed block.
	 * @param WP_Block|null $instance Block instance (WordPress 5.9+).
	 * @return string
	 */
	public function hide_event_post_date( $content, $block, $instance = null ) {
		if ( is_admin() || ! is_singular( CEC_POST_TYPE ) ) {
			return $content;
		}
		$post_id = ( $instance instanceof WP_Block && isset( $instance->context['postId'] ) ) ? (int) $instance->context['postId'] : 0;
		if ( $post_id && (int) get_queried_object_id() !== $post_id ) {
			return $content;
		}
		return '';
	}

	/**
	 * Slugs of post categories that are no longer used as listings.
	 *
	 * @return string[]
	 */
	public static function retired_categories() {
		$slugs = apply_filters( 'cec_retired_post_categories', array() );
		return array_values( array_filter( array_map( 'sanitize_title', (array) $slugs ) ) );
	}

	/**
	 * /events-2/ (and /category/events-2/, its later pages) -> the Events page.
	 * Feeds are left alone. Does nothing until the Events page is published.
	 */
	public function redirect_retired_categories() {
		$slugs = self::retired_categories();
		if ( ! $slugs || is_feed() || ! is_category( $slugs ) ) {
			return;
		}
		$target = CEC_Pages::events_page_url();
		if ( ! $target ) {
			return;
		}
		wp_safe_redirect( $target, 301 );
		exit;
	}

	/**
	 * The current event category, or null when this isn't an event category page.
	 *
	 * @return WP_Term|null
	 */
	public static function current_term() {
		if ( is_admin() || ! is_tax( CEC_TAXONOMY ) ) {
			return null;
		}
		$term = get_queried_object();
		return ( $term instanceof WP_Term && CEC_TAXONOMY === $term->taxonomy ) ? $term : null;
	}

	/**
	 * On an event category page, swap the template's page-following Query Loop
	 * (titles, publish dates, excerpts) for the upcoming list.
	 *
	 * @param string $content Rendered block.
	 * @param array  $block   Parsed block.
	 * @return string
	 */
	public function replace_query_block( $content, $block ) {
		if ( empty( $block['attrs']['query']['inherit'] ) ) {
			return $content; // A Query Loop with its own settings: leave it alone.
		}
		$term = self::current_term();
		if ( ! $term ) {
			return $content;
		}
		if ( $this->done ) {
			return ''; // Only one list per page.
		}
		$this->done = true;
		return '<div class="wp-block-query cec-category-events">' . self::render_term( $term ) . '</div>';
	}

	/**
	 * [cec_category_events category="slug" limit="30"]: the same list on any page.
	 * Without category, uses the event category page being viewed.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'category' => '',
				'limit'    => self::LIMIT,
			),
			$atts,
			'cec_category_events'
		);
		$term = '' !== $atts['category'] ? get_term_by( 'slug', sanitize_title( $atts['category'] ), CEC_TAXONOMY ) : self::current_term();
		if ( ! $term instanceof WP_Term ) {
			return '';
		}
		return self::render_term( $term, (int) $atts['limit'] );
	}

	/**
	 * Upcoming events in one category (and its sub-categories), plus a calendar link.
	 *
	 * @param WP_Term $term  Category.
	 * @param int     $limit How many dates.
	 * @return string
	 */
	public static function render_term( $term, $limit = self::LIMIT ) {
		$limit = max( 1, min( 100, (int) $limit ) );
		$list  = CEC_Display::instance()->render_list(
			array(
				'limit'    => $limit,
				'category' => $term->slug,
				'empty'    => __( 'Nothing in this category is on the calendar right now.', 'lai-events-calendar' ),
			)
		);
		$out = '<h2 class="cec-category-heading">' . esc_html__( 'Coming up', 'lai-events-calendar' ) . '</h2>' . $list;

		$calendar = CEC_Pages::events_page_url();
		if ( $calendar ) {
			$out .= '<p class="cec-category-more"><a href="' . esc_url( $calendar ) . '">' . esc_html__( 'See the full calendar', 'lai-events-calendar' ) . '</a></p>';
		}
		return $out;
	}
}
