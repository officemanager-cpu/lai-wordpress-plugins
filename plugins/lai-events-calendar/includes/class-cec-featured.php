<?php
/**
 * Featured events (1.9.8).
 *
 * An event can be marked "Featured". The person submitting an event can tick
 * "Feature this event on the home page" on the public form; a trusted servant
 * still reviews every event before it is published, and can untick it in the
 * event editor ("Home page" box).
 *
 * Featured events show, soonest first, in:
 *  - the "Featured events" block (lai-events/featured-events), for the home page,
 *  - the [cec_featured_events] shortcode,
 *  - the "A53 Featured Events" widget (classic sidebars).
 * Each card has the date, title, time and place, the flyer picture when there is
 * one, the Register button while registration is open, and (1.10.3) the event's
 * website link with its own button text.
 *
 * An event leaves the featured list by itself at 11:59 PM (site time zone) on its
 * last day; a repeating event shows its next date. When nothing is featured the
 * block prints nothing, so the home page simply has no featured section.
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Featured.
 */
class CEC_Featured {

	/** Post meta key: '1' when the event is featured. */
	const META = '_cec_featured';

	/** Block name. */
	const BLOCK = 'lai-events/featured-events';

	/** Most cards one block may show. */
	const MAX_COUNT = 6;

	/**
	 * Singleton instance.
	 *
	 * @var CEC_Featured
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return CEC_Featured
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
		add_action( 'init', array( $this, 'register_meta' ) );
		add_action( 'init', array( $this, 'register_assets' ), 5 );
		add_action( 'init', array( $this, 'register_block' ) );
		add_shortcode( 'cec_featured_events', array( $this, 'shortcode' ) );
		add_action( 'widgets_init', array( $this, 'register_widget' ) );

		// Editor box and the events list column.
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . CEC_POST_TYPE, array( $this, 'save_meta_box' ), 10, 2 );
		add_filter( 'manage_' . CEC_POST_TYPE . '_posts_columns', array( $this, 'columns' ), 20 );
		add_action( 'manage_' . CEC_POST_TYPE . '_posts_custom_column', array( $this, 'column_content' ), 10, 2 );
	}

	// -------------------------------------------------------------------------
	// Data.
	// -------------------------------------------------------------------------

	/**
	 * Register the meta field (shown in the REST data so the editor and themes can read it).
	 */
	public function register_meta() {
		register_post_meta(
			CEC_POST_TYPE,
			self::META,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_flag' ),
				'auth_callback'     => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}

	/**
	 * '1' or ''.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_flag( $value ) {
		return ( '1' === (string) $value || true === $value ) ? '1' : '';
	}

	/**
	 * Is an event featured?
	 *
	 * @param int $id Event ID.
	 * @return bool
	 */
	public static function is_featured( $id ) {
		return '1' === (string) get_post_meta( $id, self::META, true );
	}

	/**
	 * Featured events still to come, soonest first: one row per event (its next
	 * date), the same rows as cec_get_upcoming_events() plus flyer details.
	 *
	 * An event counts until 11:59 PM on its last day (each date of a repeating event).
	 *
	 * @param array $args { @type int $count How many (default 3, max 6). @type string $from Y-m-d (default today). }
	 * @return array[]
	 */
	public static function get_events( $args = array() ) {
		$args  = wp_parse_args(
			$args,
			array(
				'count' => 3,
				'from'  => '',
			)
		);
		$count = max( 1, min( self::MAX_COUNT, (int) $args['count'] ) );
		$from  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $args['from'] ) ? $args['from'] : current_time( 'Y-m-d' );

		$ids = get_posts(
			array(
				'post_type'      => CEC_POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'no_found_rows'  => true,
				'fields'         => 'ids',
				'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		$tz   = wp_timezone();
		$rows = array();
		foreach ( $ids as $id ) {
			// The first date that hasn't ended before $from (an event running today counts).
			$occ = CEC_Recurrence::next_occurrence( $id, $from );
			if ( ! $occ ) {
				continue;
			}
			$row               = cec_api_row( $id, $occ, $tz );
			$row['start_date'] = $occ['start'];
			$row['end_date']   = ! empty( $occ['end'] ) ? $occ['end'] : $occ['start'];
			$row['featured']   = true;
			$flyer             = CEC_Flyers::get_flyer( $id );
			$row['flyer']      = $flyer ? (string) $flyer['url'] : '';
			$row['flyer_img']  = $flyer ? (string) $flyer['image'] : '';
			$row['flyer_alt']  = $flyer ? (string) $flyer['alt'] : '';
			$rows[]            = $row;
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return $a['start'] <=> $b['start'];
			}
		);
		return array_slice( $rows, 0, $count );
	}

	// -------------------------------------------------------------------------
	// Front end.
	// -------------------------------------------------------------------------

	/**
	 * Stylesheet and the block's editor script.
	 */
	public function register_assets() {
		wp_register_style( 'cec-featured', CEC_PLUGIN_URL . 'assets/css/featured.css', array(), CEC_VERSION );

		wp_register_script(
			'cec-featured-block',
			false,
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			CEC_VERSION,
			true
		);
		wp_add_inline_script( 'cec-featured-block', self::editor_script() );
	}

	/**
	 * Editor side of the block: settings in the sidebar, live preview from the server.
	 *
	 * @return string
	 */
	private static function editor_script() {
		$empty = __( 'Featured events: none right now. When an event is marked "Feature on the home page", it shows here until the end of its last day. Visitors see nothing in this spot until then.', 'lai-events-calendar' );
		return '( function ( blocks, element, blockEditor, components, ServerSideRender, i18n ) {'
			. 'if ( ! blocks || ! ServerSideRender ) { return; }'
			. 'var el = element.createElement, __ = i18n.__;'
			. 'blocks.registerBlockType( ' . wp_json_encode( self::BLOCK ) . ', {'
			. 'edit: function ( props ) {'
			. 'var a = props.attributes;'
			. 'return el( element.Fragment, null,'
			. 'el( blockEditor.InspectorControls, null,'
			. 'el( components.PanelBody, { title: __( "Settings", "lai-events-calendar" ) },'
			. 'el( components.TextControl, { label: __( "Heading", "lai-events-calendar" ), value: a.title, onChange: function ( v ) { props.setAttributes( { title: v } ); } } ),'
			. 'el( components.RangeControl, { label: __( "How many events", "lai-events-calendar" ), min: 1, max: ' . (int) self::MAX_COUNT . ', value: a.count, onChange: function ( v ) { props.setAttributes( { count: v } ); } } )'
			. ') ),'
			. 'el( "div", blockEditor.useBlockProps(),'
			. 'el( ServerSideRender, { block: ' . wp_json_encode( self::BLOCK ) . ', attributes: a, EmptyResponsePlaceholder: function () { return el( "p", { className: "cec-featured-placeholder" }, ' . wp_json_encode( $empty ) . ' ); } } )'
			. ') );'
			. '},'
			. 'save: function () { return null; }'
			. '} );'
			. '} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.serverSideRender, window.wp.i18n );';
	}

	/**
	 * Register the block (rendered on the server).
	 */
	public function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			self::BLOCK,
			array(
				'api_version'     => 3,
				'title'           => __( 'Featured events', 'lai-events-calendar' ),
				'description'     => __( 'Events marked "Feature on the home page", soonest first, with date, place, flyer and Register button. Shows nothing when no event is featured.', 'lai-events-calendar' ),
				'category'        => 'widgets',
				'icon'            => 'star-filled',
				'keywords'        => array( 'events', 'featured', 'home' ),
				'attributes'      => array(
					'title' => array(
						'type'    => 'string',
						'default' => __( 'Featured events', 'lai-events-calendar' ),
					),
					'count' => array(
						'type'    => 'number',
						'default' => 3,
					),
				),
				'supports'        => array(
					'html'  => false,
					'align' => array( 'wide', 'full' ),
				),
				'render_callback' => array( $this, 'render_block' ),
				'editor_script'   => 'cec-featured-block',
				'style'           => 'cec-featured',
			)
		);
	}

	/**
	 * Block output.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_block( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$html       = self::render(
			array(
				'title' => isset( $attributes['title'] ) ? (string) $attributes['title'] : __( 'Featured events', 'lai-events-calendar' ),
				'count' => isset( $attributes['count'] ) ? (int) $attributes['count'] : 3,
			)
		);
		if ( '' === $html ) {
			return '';
		}
		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes( array( 'class' => 'cec-featured-block' ) ) : 'class="cec-featured-block"';
		return '<div ' . $wrapper . '>' . $html . '</div>';
	}

	/**
	 * [cec_featured_events count="3" title="Featured events"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'count' => 3,
				'title' => __( 'Featured events', 'lai-events-calendar' ),
			),
			$atts,
			'cec_featured_events'
		);
		return self::render( $atts );
	}

	/**
	 * The featured cards, or '' when nothing is featured.
	 *
	 * @param array $args title, count.
	 * @return string
	 */
	public static function render( $args ) {
		$events = self::get_events( array( 'count' => isset( $args['count'] ) ? (int) $args['count'] : 3 ) );
		if ( empty( $events ) ) {
			return '';
		}
		wp_enqueue_style( 'cec-featured' );

		$title    = isset( $args['title'] ) ? trim( (string) $args['title'] ) : '';
		$title_id = 'cec-featured-' . wp_unique_id();
		$out      = '<section class="cec-featured"' . ( '' !== $title ? ' aria-labelledby="' . esc_attr( $title_id ) . '"' : ' aria-label="' . esc_attr__( 'Featured events', 'lai-events-calendar' ) . '"' ) . '>';
		if ( '' !== $title ) {
			$out .= '<h2 class="cec-featured-title" id="' . esc_attr( $title_id ) . '">' . esc_html( $title ) . '</h2>';
		}
		$out .= '<ul class="cec-featured-list" role="list">';
		foreach ( $events as $e ) {
			$out .= self::card( $e );
		}
		return $out . '</ul></section>';
	}

	/**
	 * One card.
	 *
	 * @param array $e Row from get_events().
	 * @return string
	 */
	private static function card( $e ) {
		$out = '<li class="cec-featured-card">';

		if ( '' !== $e['flyer_img'] ) {
			$out .= '<a class="cec-featured-flyer" href="' . esc_url( $e['url'] ) . '" tabindex="-1" aria-hidden="true">'
				. '<img src="' . esc_url( $e['flyer_img'] ) . '" alt="" loading="lazy" decoding="async"></a>';
		}

		$out .= '<div class="cec-featured-main">';
		$out .= '<p class="cec-featured-date" aria-hidden="true">'
			. '<span class="cec-featured-mon">' . esc_html( wp_date( 'M', $e['start'] ) ) . '</span>'
			. '<span class="cec-featured-day">' . esc_html( wp_date( 'j', $e['start'] ) ) . '</span>'
			. '<span class="cec-featured-dow">' . esc_html( wp_date( 'D', $e['start'] ) ) . '</span>'
			. '</p>';

		$out .= '<div class="cec-featured-body">';
		$out .= '<h3 class="cec-featured-name"><a href="' . esc_url( $e['url'] ) . '">' . esc_html( $e['title'] ) . '</a></h3>';
		$out .= '<p class="cec-featured-when">' . esc_html( self::when_text( $e ) ) . '</p>';
		$where = trim( $e['venue'] . ( '' !== $e['venue'] && '' !== $e['address'] ? ', ' : '' ) . strtok( (string) $e['address'], "\n" ), ', ' );
		if ( '' !== $where ) {
			$out .= '<p class="cec-featured-where">' . esc_html( $where ) . '</p>';
		}
		if ( '' !== $e['repeats'] ) {
			$out .= '<p class="cec-featured-repeats">' . esc_html( $e['repeats'] ) . '</p>';
		}

		$links = '';
		if ( '' !== $e['registration_url'] ) {
			$links .= CEC_Registration::button(
				array(
					'url'      => $e['registration_url'],
					'external' => ! empty( $e['registration_external'] ),
				),
				$e['title'],
				'list'
			);
		}
		// 1.10.3: the event's "Website / more info" link, with its own button text (e.g. "Draft agenda").
		$site = (string) get_post_meta( $e['id'], '_cec_event_url', true );
		if ( '' !== $site ) {
			$ext    = CEC_Display::is_external_url( $site );
			$links .= '<a class="cec-featured-more cec-featured-website" href="' . esc_url( $site ) . '"' . ( $ext ? ' target="_blank" rel="noopener"' : '' ) . '>'
				. esc_html( CEC_Display::website_label( $e['id'], __( 'More info', 'lai-events-calendar' ) ) )
				. ' <span class="screen-reader-text">' . esc_html(
					/* translators: %s: event title. */
					sprintf( __( 'for %s', 'lai-events-calendar' ), $e['title'] )
				) . ( $ext ? ' ' . esc_html__( '(opens in a new tab)', 'lai-events-calendar' ) : '' ) . '</span></a>';
		}
		$links .= '<a class="cec-featured-more" href="' . esc_url( $e['url'] ) . '">' . esc_html__( 'Details', 'lai-events-calendar' )
			. ' <span class="screen-reader-text">' . esc_html(
				/* translators: %s: event title. */
				sprintf( __( 'about %s', 'lai-events-calendar' ), $e['title'] )
			) . '</span></a>';
		if ( '' !== $e['flyer'] && '' === $e['flyer_img'] ) {
			// A PDF flyer with no picture: link to it.
			$links .= '<a class="cec-featured-more" href="' . esc_url( $e['flyer'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'View flyer', 'lai-events-calendar' )
				. ' <span class="screen-reader-text">' . esc_html__( '(opens in a new tab)', 'lai-events-calendar' ) . '</span></a>';
		}
		$out .= '<p class="cec-featured-links">' . $links . '</p>';

		$out .= '</div></div></li>';
		return $out;
	}

	/**
	 * "Saturday, December 13, 10:00 am – 4:00 pm", or a date range for multi-day events.
	 *
	 * @param array $e Row.
	 * @return string
	 */
	public static function when_text( $e ) {
		$date_fmt = __( 'l, F j', 'lai-events-calendar' );
		$time_fmt = get_option( 'time_format', 'g:i a' );
		$multi    = $e['end_date'] !== $e['start_date'];

		if ( $multi ) {
			$text = wp_date( $date_fmt, $e['start'] ) . ' – ' . wp_date( $date_fmt, $e['end'] ? $e['end'] : $e['start'] );
			if ( ! $e['all_day'] ) {
				/* translators: %s: start time. */
				$text .= ' (' . sprintf( __( 'starts %s', 'lai-events-calendar' ), wp_date( $time_fmt, $e['start'] ) ) . ')';
			}
			return $text;
		}
		$text = wp_date( $date_fmt, $e['start'] );
		if ( $e['all_day'] ) {
			return $text;
		}
		$text .= ', ' . wp_date( $time_fmt, $e['start'] );
		if ( $e['end'] && $e['end'] > $e['start'] ) {
			$text .= ' – ' . wp_date( $time_fmt, $e['end'] );
		}
		return $text;
	}

	/**
	 * Classic widget.
	 */
	public function register_widget() {
		register_widget( 'CEC_Featured_Widget' );
	}

	// -------------------------------------------------------------------------
	// Admin.
	// -------------------------------------------------------------------------

	/**
	 * "Home page" box in the event editor.
	 */
	public function add_meta_box() {
		add_meta_box(
			'cec-featured',
			__( 'Home page', 'lai-events-calendar' ),
			array( $this, 'render_meta_box' ),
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
	public function render_meta_box( $post ) {
		wp_nonce_field( 'cec_featured_save', 'cec_featured_nonce' );
		echo '<p><label><input type="checkbox" name="cec_featured" value="1" ' . checked( self::is_featured( $post->ID ), true, false ) . '> '
			. esc_html__( 'Feature on the home page', 'lai-events-calendar' ) . '</label></p>';
		echo '<p class="description">' . esc_html__( 'Shows this event in "Featured events" on the home page (soonest first), until 11:59 PM on its last day. Repeating events show their next date.', 'lai-events-calendar' ) . '</p>';
	}

	/**
	 * Save the box.
	 *
	 * @param int     $post_id Event ID.
	 * @param WP_Post $post    Event.
	 */
	public function save_meta_box( $post_id, $post ) {
		if ( ! isset( $_POST['cec_featured_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cec_featured_nonce'] ) ), 'cec_featured_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! empty( $_POST['cec_featured'] ) ) {
			update_post_meta( $post_id, self::META, '1' );
		} else {
			delete_post_meta( $post_id, self::META );
		}
	}

	/**
	 * "Home page" column in LAI Events > All Events.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function columns( $columns ) {
		$columns['cec_featured'] = __( 'Home page', 'lai-events-calendar' );
		return $columns;
	}

	/**
	 * Column content: text as well as an icon (never colour or icon alone).
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Event ID.
	 */
	public function column_content( $column, $post_id ) {
		if ( 'cec_featured' !== $column ) {
			return;
		}
		if ( self::is_featured( $post_id ) ) {
			echo '<span class="dashicons dashicons-star-filled" aria-hidden="true"></span> ' . esc_html__( 'Featured', 'lai-events-calendar' );
		} else {
			echo '<span aria-hidden="true">&mdash;</span><span class="screen-reader-text">' . esc_html__( 'Not featured', 'lai-events-calendar' ) . '</span>';
		}
	}
}

/**
 * "A53 Featured Events" widget for classic sidebars.
 */
class CEC_Featured_Widget extends WP_Widget {

	/**
	 * Set up.
	 */
	public function __construct() {
		parent::__construct(
			'cec_featured_events',
			__( 'LAI Featured Events', 'lai-events-calendar' ),
			array( 'description' => __( 'Events marked "Feature on the home page", soonest first. Hidden when none are featured.', 'lai-events-calendar' ) )
		);
	}

	/**
	 * Output.
	 *
	 * @param array $args     Sidebar args.
	 * @param array $instance Settings.
	 */
	public function widget( $args, $instance ) {
		$count = isset( $instance['count'] ) ? (int) $instance['count'] : 3;
		$html  = CEC_Featured::render(
			array(
				'title' => '', // The sidebar prints the widget title.
				'count' => $count,
			)
		);
		if ( '' === $html ) {
			return;
		}
		$args  = wp_parse_args(
			$args,
			array(
				'before_widget' => '<div class="widget cec-widget">',
				'after_widget'  => '</div>',
				'before_title'  => '<h2 class="widget-title">',
				'after_title'   => '</h2>',
			)
		);
		$title = isset( $instance['title'] ) && '' !== $instance['title'] ? $instance['title'] : __( 'Featured events', 'lai-events-calendar' );
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput
		echo $args['before_title'] . esc_html( apply_filters( 'widget_title', $title, $instance, $this->id_base ) ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in CEC_Featured::render().
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/**
	 * Settings form.
	 *
	 * @param array $instance Settings.
	 * @return void
	 */
	public function form( $instance ) {
		$title = isset( $instance['title'] ) ? $instance['title'] : __( 'Featured events', 'lai-events-calendar' );
		$count = isset( $instance['count'] ) ? (int) $instance['count'] : 3;
		?>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title', 'lai-events-calendar' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>"></p>
		<p><label for="<?php echo esc_attr( $this->get_field_id( 'count' ) ); ?>"><?php esc_html_e( 'How many events', 'lai-events-calendar' ); ?></label>
			<input class="tiny-text" id="<?php echo esc_attr( $this->get_field_id( 'count' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'count' ) ); ?>" type="number" min="1" max="<?php echo (int) CEC_Featured::MAX_COUNT; ?>" value="<?php echo (int) $count; ?>"></p>
		<?php
	}

	/**
	 * Save settings.
	 *
	 * @param array $new New settings.
	 * @param array $old Old settings.
	 * @return array
	 */
	public function update( $new, $old ) {
		return array(
			'title' => sanitize_text_field( isset( $new['title'] ) ? $new['title'] : '' ),
			'count' => max( 1, min( CEC_Featured::MAX_COUNT, (int) ( isset( $new['count'] ) ? $new['count'] : 3 ) ) ),
		);
	}
}

if ( ! function_exists( 'cec_get_featured_events' ) ) {
	/**
	 * Featured events still to come, soonest first (one row per event, its next date).
	 * Same row shape as cec_get_upcoming_events(), plus featured, start_date,
	 * end_date, flyer, flyer_img and flyer_alt. For themes. (1.9.8)
	 *
	 * @param array $args { @type int $count How many (default 3, max 6). }
	 * @return array[]
	 */
	function cec_get_featured_events( $args = array() ) {
		return CEC_Featured::get_events( $args );
	}
}
