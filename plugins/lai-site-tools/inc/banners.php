<?php
/**
 * Site banners.
 *
 * A thin notice bar above the header, on every page or the homepage only.
 * Banners live under "Site Banners" in the dashboard. Each has a message, an
 * optional link, a color, optional start and end times, and an optional close
 * button. Publish shows it; Draft or Trash takes it down.
 *
 * Pages on WordPress.com are cached, so a page saved before a banner's start
 * or end can be served after it. Banners starting within a day are therefore
 * printed hidden, and assets/banners.js shows or hides each one on time.
 *
 * There is deliberately no custom CSS or JavaScript box.
 *
 * @package LAI_Site_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const LAI_ST_BANNER_TYPE = 'lai_banner';

/**
 * Color choices: key => label. The colors themselves are in banners.css.
 *
 * @return array
 */
function lai_st_banner_colors() {
	return array(
		'lavender' => 'Lavender (everyday notice)',
		'yellow'   => 'Yellow (please notice)',
		'red'      => 'Red (urgent, such as a closing)',
	);
}

/** Tags allowed in a banner message. */
function lai_st_banner_tags() {
	return array(
		'a'      => array( 'href' => true ),
		'strong' => array(),
		'em'     => array(),
	);
}

/**
 * Register the private "Site Banners" type. Only accounts that can edit other
 * people's pages (Editor and Administrator) can use it.
 */
function lai_st_banner_register() {
	register_post_type(
		LAI_ST_BANNER_TYPE,
		array(
			'labels'          => array(
				'name'               => 'Site Banners',
				'singular_name'      => 'Site Banner',
				'add_new'            => 'Add Banner',
				'add_new_item'       => 'Add Site Banner',
				'edit_item'          => 'Edit Site Banner',
				'new_item'           => 'New Site Banner',
				'search_items'       => 'Search banners',
				'not_found'          => 'No banners yet.',
				'not_found_in_trash' => 'No banners in the Trash.',
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_rest'    => false,
			'menu_icon'       => 'dashicons-megaphone',
			'menu_position'   => 21,
			'supports'        => array( 'title' ),
			'capability_type' => 'page',
			'capabilities'    => array(
				'edit_posts'   => 'edit_others_pages',
				'create_posts' => 'edit_others_pages',
			),
			'map_meta_cap'    => true,
		)
	);
}
add_action( 'init', 'lai_st_banner_register' );

/**
 * One banner's settings, with defaults.
 *
 * @param int $id Post ID.
 * @return array
 */
function lai_st_banner_data( $id ) {
	$saved = get_post_meta( $id, '_lai_st_banner', true );
	return wp_parse_args(
		is_array( $saved ) ? $saved : array(),
		array(
			'message'   => '',
			'link_text' => '',
			'link_url'  => '',
			'color'     => 'lavender',
			'where'     => 'all',
			'start'     => 0,
			'end'       => 0,
			'close'     => 1,
		)
	);
}

/** Add the settings box. */
function lai_st_banner_box() {
	add_meta_box( 'lai-st-banner', 'Banner', 'lai_st_banner_box_html', LAI_ST_BANNER_TYPE, 'normal', 'high' );
}
add_action( 'add_meta_boxes_' . LAI_ST_BANNER_TYPE, 'lai_st_banner_box' );

/**
 * The settings box.
 *
 * @param WP_Post $post Banner.
 */
function lai_st_banner_box_html( $post ) {
	$b    = lai_st_banner_data( $post->ID );
	$time = function ( $stamp ) {
		return $stamp ? wp_date( 'Y-m-d\TH:i', $stamp ) : '';
	};
	wp_nonce_field( 'lai_st_banner_save', 'lai_st_banner_nonce' );
	?>
	<p>The title above is only for the office. Visitors see the message below.</p>
	<p>
		<label for="lai-b-message"><strong>Message</strong></label><br>
		<textarea id="lai-b-message" name="lai_b[message]" rows="2" class="large-text"><?php echo esc_textarea( $b['message'] ); ?></textarea>
		<span class="description">One or two short sentences work best. For anonymity, use first names and last initials only.</span>
	</p>
	<p>
		<label for="lai-b-link-text"><strong>Link words</strong> (optional)</label><br>
		<input type="text" id="lai-b-link-text" name="lai_b[link_text]" class="regular-text" value="<?php echo esc_attr( $b['link_text'] ); ?>" placeholder="See holiday hours">
	</p>
	<p>
		<label for="lai-b-link-url"><strong>Link address</strong> (optional)</label><br>
		<input type="text" id="lai-b-link-url" name="lai_b[link_url]" class="regular-text" value="<?php echo esc_attr( $b['link_url'] ); ?>" placeholder="/events/">
	</p>
	<p>
		<label for="lai-b-color"><strong>Color</strong></label><br>
		<select id="lai-b-color" name="lai_b[color]">
			<?php foreach ( lai_st_banner_colors() as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $b['color'], $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p>
		<label for="lai-b-where"><strong>Show it on</strong></label><br>
		<select id="lai-b-where" name="lai_b[where]">
			<option value="all" <?php selected( $b['where'], 'all' ); ?>>Every page</option>
			<option value="home" <?php selected( $b['where'], 'home' ); ?>>The homepage only</option>
		</select>
	</p>
	<p>
		<label for="lai-b-start"><strong>Start</strong> (blank means right away)</label><br>
		<input type="datetime-local" id="lai-b-start" name="lai_b[start]" value="<?php echo esc_attr( $time( $b['start'] ) ); ?>">
	</p>
	<p>
		<label for="lai-b-end"><strong>End</strong> (blank means until you take it down)</label><br>
		<input type="datetime-local" id="lai-b-end" name="lai_b[end]" value="<?php echo esc_attr( $time( $b['end'] ) ); ?>">
		<br><span class="description">Times are <?php echo esc_html( wp_timezone_string() ); ?> time.</span>
	</p>
	<p>
		<label><input type="checkbox" name="lai_b[close]" value="1" <?php checked( $b['close'] ); ?>> Visitors can close it</label>
	</p>
	<?php
}

/**
 * A date and time typed in the site's time zone, as a timestamp (0 if blank).
 *
 * @param string $value From the form.
 * @return int
 */
function lai_st_banner_time( $value ) {
	$date = date_create_immutable_from_format( '!Y-m-d\TH:i', substr( (string) $value, 0, 16 ), wp_timezone() );
	return $date ? $date->getTimestamp() : 0;
}

/**
 * Save the settings box.
 *
 * @param int $id Post ID.
 */
function lai_st_banner_save( $id ) {
	if ( ! isset( $_POST['lai_st_banner_nonce'], $_POST['lai_b'] )
		|| ! wp_verify_nonce( sanitize_key( $_POST['lai_st_banner_nonce'] ), 'lai_st_banner_save' )
		|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
		|| ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is cleaned below.
	$in   = array_map( 'strval', array_filter( (array) wp_unslash( $_POST['lai_b'] ), 'is_scalar' ) );
	$in  += array_fill_keys( array( 'message', 'link_text', 'link_url', 'color', 'where', 'start', 'end' ), '' );
	$data = array(
		'message'   => trim( wp_kses( $in['message'], lai_st_banner_tags() ) ),
		'link_text' => sanitize_text_field( $in['link_text'] ),
		'link_url'  => esc_url_raw( trim( $in['link_url'] ) ),
		'color'     => array_key_exists( $in['color'], lai_st_banner_colors() ) ? $in['color'] : 'lavender',
		'where'     => 'home' === $in['where'] ? 'home' : 'all',
		'start'     => lai_st_banner_time( $in['start'] ),
		'end'       => lai_st_banner_time( $in['end'] ),
		'close'     => empty( $in['close'] ) ? 0 : 1,
	);
	update_post_meta( $id, '_lai_st_banner', wp_slash( $data ) );
}
add_action( 'save_post_' . LAI_ST_BANNER_TYPE, 'lai_st_banner_save' );

/**
 * A banner's state in plain words, for the list.
 *
 * @param int $id Post ID.
 * @return string
 */
function lai_st_banner_state( $id ) {
	$b   = lai_st_banner_data( $id );
	$now = time();
	if ( 'publish' !== get_post_status( $id ) ) {
		return 'Off (not published)';
	}
	if ( '' === $b['message'] ) {
		return 'Off (no message)';
	}
	if ( $b['end'] && $b['end'] <= max( $now, $b['start'] ) ) {
		return $b['end'] <= $now ? 'Ended ' . wp_date( 'M j, g:i a', $b['end'] ) : 'Off (ends before it starts)';
	}
	if ( $b['start'] > $now ) {
		return 'Starts ' . wp_date( 'M j, g:i a', $b['start'] );
	}
	return $b['end'] ? 'Showing until ' . wp_date( 'M j, g:i a', $b['end'] ) : 'Showing';
}

add_filter(
	'manage_' . LAI_ST_BANNER_TYPE . '_posts_columns',
	function ( $columns ) {
		return array(
			'cb'            => $columns['cb'],
			'title'         => 'Title',
			'lai_b_message' => 'Message',
			'lai_b_state'   => 'Status',
		);
	}
);
add_action(
	'manage_' . LAI_ST_BANNER_TYPE . '_posts_custom_column',
	function ( $column, $id ) {
		if ( 'lai_b_message' === $column ) {
			echo esc_html( wp_strip_all_tags( lai_st_banner_data( $id )['message'] ) );
		} elseif ( 'lai_b_state' === $column ) {
			echo esc_html( lai_st_banner_state( $id ) );
		}
	},
	10,
	2
);

/**
 * Banners this page needs: showing now, or starting within a day.
 *
 * @return array[]
 */
function lai_st_banners_for_page() {
	static $list = null;
	if ( null !== $list ) {
		return $list;
	}
	$list  = array();
	$now   = time();
	$posts = get_posts(
		array(
			'post_type'   => LAI_ST_BANNER_TYPE,
			'post_status' => 'publish',
			'numberposts' => 20,
		)
	);
	foreach ( $posts as $post ) {
		$b = lai_st_banner_data( $post->ID );
		if ( '' === $b['message']
			|| ( $b['end'] && $b['end'] <= max( $now, $b['start'] ) )
			|| $b['start'] > $now + DAY_IN_SECONDS
			|| ( 'home' === $b['where'] && ! is_front_page() ) ) {
			continue;
		}
		$b['id']     = $post->ID;
		$b['hidden'] = $b['start'] > $now;
		// Changing a banner gives it a new key, so people who closed the old wording see the new one.
		$b['key'] = $post->ID . '-' . substr( md5( $b['message'] . $b['link_text'] . $b['link_url'] ), 0, 8 );
		$list[]   = $b;
	}
	return $list;
}

/** Load the styles and script only when there is a banner. */
function lai_st_banner_assets() {
	if ( ! lai_st_banners_for_page() ) {
		return;
	}
	wp_enqueue_style( 'lai-st-banners', LAI_ST_URL . 'assets/banners.css', array(), LAI_ST_VERSION );
	wp_enqueue_script( 'lai-st-banners', LAI_ST_URL . 'assets/banners.js', array(), LAI_ST_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
}
add_action( 'wp_enqueue_scripts', 'lai_st_banner_assets' );

/** Print the banners above the header. */
function lai_st_banner_print() {
	$banners = lai_st_banners_for_page();
	if ( ! $banners ) {
		return;
	}
	echo '<div class="lai-banners" role="region" aria-label="Site notices">';
	foreach ( $banners as $b ) {
		printf(
			'<div class="lai-banner lai-banner--%s" data-key="%s" data-start="%d" data-end="%d"%s><p>%s%s</p>%s</div>',
			esc_attr( $b['color'] ),
			esc_attr( $b['key'] ),
			(int) $b['start'],
			(int) $b['end'],
			$b['hidden'] ? ' hidden' : '',
			wp_kses( $b['message'], lai_st_banner_tags() ),
			$b['link_text'] && $b['link_url'] ? ' <a href="' . esc_url( $b['link_url'] ) . '">' . esc_html( $b['link_text'] ) . '</a>' : '',
			$b['close'] ? '<button type="button" class="lai-banner-close" aria-label="Close this notice" hidden>&times;</button>' : ''
		);
	}
	echo '</div>';
}
add_action( 'wp_body_open', 'lai_st_banner_print', 5 );
