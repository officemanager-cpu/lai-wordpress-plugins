<?php
/**
 * Admin side: moderation queue, approve/decline, editable meta box, settings,
 * and colorblind-safe status indicators (text + icon, never color alone).
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Admin.
 */
class CEC_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var CEC_Admin
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return CEC_Admin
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
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		// Keep the LAI Events menu open while editing categories.
		add_filter(
			'parent_file',
			function ( $parent ) {
				$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
				return ( $screen && CEC_TAXONOMY === $screen->taxonomy ) ? 'cec-events' : $parent;
			}
		);
		add_action( 'admin_init', array( $this, 'register_settings' ) );

		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_' . CEC_POST_TYPE, array( $this, 'save_meta_box' ), 10, 2 );

		// Moderation actions (approve / decline).
		add_action( 'admin_post_cec_moderate', array( $this, 'handle_moderate' ) );

		// Admin list table columns.
		add_filter( 'manage_' . CEC_POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . CEC_POST_TYPE . '_posts_custom_column', array( $this, 'column_content' ), 10, 2 );
		add_filter( 'manage_edit-' . CEC_POST_TYPE . '_sortable_columns', array( $this, 'sortable_columns' ) );
		add_action( 'pre_get_posts', array( $this, 'sort_by_event_date' ) );

		// Row actions: quick approve / decline from the All Events list.
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );

		add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
	}

	/**
	 * Register admin menu items. Top-level "Events Calendar" with a pending badge.
	 */
	public function register_menu() {
		$pending = self::pending_count();
		$badge   = $pending ? ' <span class="update-plugins count-' . (int) $pending . '"><span class="plugin-count">' . (int) $pending . '</span></span>' : '';

		add_menu_page(
			__( 'LAI Events', 'lai-events-calendar' ),
			__( 'LAI Events', 'lai-events-calendar' ) . $badge,
			'edit_posts',
			'cec-events',
			array( $this, 'render_pending_page' ),
			'dashicons-calendar-alt',
			26
		);

		// Rename the auto-created first submenu to "Pending Review".
		add_submenu_page(
			'cec-events',
			__( 'Pending Review', 'lai-events-calendar' ),
			__( 'Pending Review', 'lai-events-calendar' ) . $badge,
			'edit_posts',
			'cec-events',
			array( $this, 'render_pending_page' )
		);

		// Add, rename, merge or remove event categories.
		add_submenu_page(
			'cec-events',
			__( 'Event Categories', 'lai-events-calendar' ),
			__( 'Categories', 'lai-events-calendar' ),
			'manage_categories',
			'edit-tags.php?taxonomy=' . CEC_TAXONOMY . '&post_type=' . CEC_POST_TYPE
		);

		add_submenu_page(
			'cec-events',
			__( 'Events Calendar Settings', 'lai-events-calendar' ),
			__( 'Settings', 'lai-events-calendar' ),
			'manage_options',
			'cec-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Count events awaiting review.
	 *
	 * @return int
	 */
	public static function pending_count() {
		$counts = wp_count_posts( CEC_POST_TYPE );
		return isset( $counts->{CEC_STATUS_PENDING} ) ? (int) $counts->{CEC_STATUS_PENDING} : 0;
	}

	// -------------------------------------------------------------------------
	// Pending review page.
	// -------------------------------------------------------------------------

	/**
	 * Render the pending-review queue.
	 */
	public function render_pending_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'lai-events-calendar' ) );
		}

		$pending = get_posts(
			array(
				'post_type'      => CEC_POST_TYPE,
				'post_status'    => CEC_STATUS_PENDING,
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'ASC',
			)
		);
		?>
		<div class="wrap cec-admin">
			<h1><?php esc_html_e( 'Events Awaiting Review', 'lai-events-calendar' ); ?></h1>
			<p class="cec-admin-intro">
				<?php esc_html_e( 'Each event below was submitted through the front-end form and the submitter confirmed the details. Review and approve to publish it to the calendar, or decline to keep it off the site.', 'lai-events-calendar' ); ?>
			</p>

			<?php if ( empty( $pending ) ) : ?>
				<div class="cec-empty">
					<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
					<p><?php esc_html_e( 'You are all caught up. No events are waiting for review.', 'lai-events-calendar' ); ?></p>
					<p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . CEC_POST_TYPE ) ); ?>"><?php esc_html_e( 'View all events', 'lai-events-calendar' ); ?> &rarr;</a></p>
				</div>
			<?php else : ?>
				<div class="cec-queue">
					<?php foreach ( $pending as $event ) : ?>
						<?php $this->render_queue_card( $event ); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * A single review card in the pending queue.
	 *
	 * @param WP_Post $event Event post.
	 */
	private function render_queue_card( $event ) {
		$id        = $event->ID;
		$cats      = wp_get_object_terms( $id, CEC_TAXONOMY, array( 'fields' => 'names' ) );
		$confirmed = get_post_meta( $id, '_cec_submitter_confirmed', true );
		$org_name  = get_post_meta( $id, '_cec_organizer_name', true );
		$org_email = get_post_meta( $id, '_cec_organizer_email', true );
		$loc       = get_post_meta( $id, '_cec_location_name', true );
		$addr      = get_post_meta( $id, '_cec_address', true );
		$url       = get_post_meta( $id, '_cec_event_url', true );
		?>
		<div class="cec-card">
			<div class="cec-card-head">
				<h2><?php echo esc_html( get_the_title( $id ) ); ?></h2>
				<?php echo self::status_badge( CEC_STATUS_PENDING ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from safe markup. ?>
			</div>

			<div class="cec-card-grid">
				<div><span class="cec-lbl"><?php esc_html_e( 'When', 'lai-events-calendar' ); ?></span><?php echo esc_html( CEC_Display::format_event_datetime( $id ) ); ?></div>
				<?php if ( CEC_Recurrence::is_repeating( $id ) ) : ?>
					<div><span class="cec-lbl"><?php esc_html_e( 'Repeats', 'lai-events-calendar' ); ?></span><span class="dashicons dashicons-update" aria-hidden="true"></span> <?php echo esc_html( CEC_Recurrence::describe( $id ) ); ?></div>
				<?php endif; ?>
				<?php if ( ! empty( $cats ) ) : ?>
					<div><span class="cec-lbl"><?php esc_html_e( 'Category', 'lai-events-calendar' ); ?></span><?php echo esc_html( implode( ', ', $cats ) ); ?></div>
				<?php endif; ?>
				<?php if ( $loc ) : ?>
					<div><span class="cec-lbl"><?php esc_html_e( 'Location', 'lai-events-calendar' ); ?></span><?php echo esc_html( $loc ); ?></div>
				<?php endif; ?>
				<?php if ( $addr ) : ?>
					<div><span class="cec-lbl"><?php esc_html_e( 'Address', 'lai-events-calendar' ); ?></span><?php echo nl2br( esc_html( $addr ) ); ?></div>
				<?php endif; ?>
				<?php if ( CEC_Attendance::is_online( $id ) ) : ?>
					<div><span class="cec-lbl"><?php esc_html_e( 'How to attend', 'lai-events-calendar' ); ?></span><?php echo esc_html( CEC_Attendance::label( CEC_Attendance::mode( $id ) ) ); ?>
						<?php if ( CEC_Attendance::join_url( $id ) ) : ?>
							<br><?php esc_html_e( 'Join link:', 'lai-events-calendar' ); ?> <a href="<?php echo esc_url( CEC_Attendance::join_url( $id ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( CEC_Attendance::join_url( $id ) ); ?></a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php if ( $url ) : ?>
					<div><span class="cec-lbl"><?php esc_html_e( 'Website', 'lai-events-calendar' ); ?></span><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?></a></div>
				<?php endif; ?>
				<?php if ( CEC_Featured::is_featured( $id ) ) : ?>
					<div><span class="cec-lbl"><?php esc_html_e( 'Home page', 'lai-events-calendar' ); ?></span><span class="dashicons dashicons-star-filled" aria-hidden="true"></span> <?php esc_html_e( 'Featured: the submitter asked for this event to show in "Featured events" on the home page. To leave it off, choose "Edit first" and untick "Feature on the home page".', 'lai-events-calendar' ); ?></div>
				<?php endif; ?>
				<div><span class="cec-lbl"><?php esc_html_e( 'Submitted by', 'lai-events-calendar' ); ?></span><?php echo esc_html( $org_name ); ?> &lt;<?php echo esc_html( $org_email ); ?>&gt;</div>
			</div>

			<div class="cec-card-desc">
				<span class="cec-lbl"><?php esc_html_e( 'Description', 'lai-events-calendar' ); ?></span>
				<?php echo wp_kses_post( wpautop( $event->post_content ) ); ?>
			</div>

			<?php CEC_Flyers::render_queue_flyer( $id ); ?>

			<?php if ( $confirmed ) : ?>
				<p class="cec-confirmed-note">
					<span class="dashicons dashicons-yes" aria-hidden="true"></span>
					<?php
					printf(
						/* translators: %s: date/time confirmation. */
						esc_html__( 'Submitter confirmed the details on %s.', 'lai-events-calendar' ),
						esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $confirmed ) )
					);
					?>
				</p>
			<?php endif; ?>

			<div class="cec-card-actions">
				<!-- Approve -->
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cec-inline-form">
					<?php wp_nonce_field( 'cec_moderate_' . $id, 'cec_moderate_nonce' ); ?>
					<input type="hidden" name="action" value="cec_moderate">
					<input type="hidden" name="cec_decision" value="approve">
					<input type="hidden" name="post_id" value="<?php echo (int) $id; ?>">
					<button type="submit" class="button button-primary cec-approve">
						<span class="dashicons dashicons-yes" aria-hidden="true"></span> <?php esc_html_e( 'Approve &amp; publish', 'lai-events-calendar' ); ?>
					</button>
				</form>

				<a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>" class="button cec-edit">
					<span class="dashicons dashicons-edit" aria-hidden="true"></span> <?php esc_html_e( 'Edit first', 'lai-events-calendar' ); ?>
				</a>

				<!-- Decline (with optional reason) -->
				<details class="cec-decline-wrap">
					<summary class="button cec-decline-toggle">
						<span class="dashicons dashicons-no-alt" aria-hidden="true"></span> <?php esc_html_e( 'Decline', 'lai-events-calendar' ); ?>
					</summary>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cec-decline-form">
						<?php wp_nonce_field( 'cec_moderate_' . $id, 'cec_moderate_nonce' ); ?>
						<input type="hidden" name="action" value="cec_moderate">
						<input type="hidden" name="cec_decision" value="reject">
						<input type="hidden" name="post_id" value="<?php echo (int) $id; ?>">
						<label for="cec_reason_<?php echo (int) $id; ?>"><?php esc_html_e( 'Reason (optional, emailed to the submitter):', 'lai-events-calendar' ); ?></label>
						<textarea id="cec_reason_<?php echo (int) $id; ?>" name="cec_reason" rows="2"></textarea>
						<button type="submit" class="button cec-decline-confirm"><?php esc_html_e( 'Confirm decline', 'lai-events-calendar' ); ?></button>
					</form>
				</details>
			</div>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Moderation handler.
	// -------------------------------------------------------------------------

	/**
	 * Handle approve / decline actions.
	 */
	public function handle_moderate() {
		// Accept both the POST forms (queue cards) and the nonce-protected GET
		// row-action link ("Approve") from the All Events list.
		$post_id = isset( $_REQUEST['post_id'] ) ? absint( $_REQUEST['post_id'] ) : 0;

		if ( ! $post_id || ! isset( $_REQUEST['cec_moderate_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['cec_moderate_nonce'] ) ), 'cec_moderate_' . $post_id ) ) {
			wp_die( esc_html__( 'Security check failed.', 'lai-events-calendar' ), 403 );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'lai-events-calendar' ), 403 );
		}

		$decision = isset( $_REQUEST['cec_decision'] ) ? sanitize_key( wp_unslash( $_REQUEST['cec_decision'] ) ) : '';
		$notice   = 'error';

		if ( 'approve' === $decision ) {
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'publish',
				)
			);
			update_post_meta( $post_id, '_cec_moderated_by', get_current_user_id() );
			update_post_meta( $post_id, '_cec_moderated_at', current_time( 'mysql' ) );
			CEC_Emails::notify_organizer_approved( $post_id );
			$notice = 'approved';
		} elseif ( 'reject' === $decision ) {
			$reason = isset( $_REQUEST['cec_reason'] ) ? sanitize_textarea_field( wp_unslash( $_REQUEST['cec_reason'] ) ) : '';
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => CEC_STATUS_REJECTED,
				)
			);
			update_post_meta( $post_id, '_cec_moderated_by', get_current_user_id() );
			update_post_meta( $post_id, '_cec_moderated_at', current_time( 'mysql' ) );
			if ( '' !== $reason ) {
				update_post_meta( $post_id, '_cec_reject_reason', $reason );
			}
			CEC_Emails::notify_organizer_rejected( $post_id, $reason );
			$notice = 'declined';
		}

		$back = wp_get_referer();
		if ( ! $back ) {
			$back = admin_url( 'admin.php?page=cec-events' );
		}
		wp_safe_redirect( add_query_arg( 'cec_notice', $notice, $back ) );
		exit;
	}

	/**
	 * Show an admin notice after a moderation action.
	 */
	public function admin_notices() {
		if ( ! isset( $_GET['cec_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$notice = sanitize_key( wp_unslash( $_GET['cec_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map    = array(
			'approved' => array( 'success', __( 'Event approved and published. The organizer has been notified.', 'lai-events-calendar' ) ),
			'declined' => array( 'warning', __( 'Event declined. The organizer has been notified.', 'lai-events-calendar' ) ),
			'flyer_removed' => array( 'success', __( 'Flyer removed. The event itself is unchanged. If you removed it for a privacy or Tradition concern, consider letting the organizer know so they can send a new one.', 'lai-events-calendar' ) ),
		);
		if ( isset( $map[ $notice ] ) ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $map[ $notice ][0] ),
				esc_html( $map[ $notice ][1] )
			);
		}
	}

	// -------------------------------------------------------------------------
	// Editable meta box.
	// -------------------------------------------------------------------------

	/**
	 * Register the event details meta box.
	 */
	public function add_meta_boxes() {
		add_meta_box(
			'cec_event_details',
			__( 'Event Details', 'lai-events-calendar' ),
			array( $this, 'render_meta_box' ),
			CEC_POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render the event details meta box (editable fields).
	 *
	 * @param WP_Post $post Event post.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'cec_save_meta_' . $post->ID, 'cec_meta_nonce' );

		$fields = array(
			'_cec_start_date'      => array( __( 'Start date', 'lai-events-calendar' ), 'date' ),
			'_cec_start_time'      => array( __( 'Start time', 'lai-events-calendar' ), 'time' ),
			'_cec_end_date'        => array( __( 'End date', 'lai-events-calendar' ), 'date' ),
			'_cec_end_time'        => array( __( 'End time', 'lai-events-calendar' ), 'time' ),
			'_cec_location_name'   => array( __( 'Location name', 'lai-events-calendar' ), 'text' ),
			'_cec_event_url'       => array( __( 'Website / more info', 'lai-events-calendar' ), 'url' ),
			'_cec_organizer_name'  => array( __( 'Organizer name', 'lai-events-calendar' ), 'text' ),
			'_cec_organizer_email' => array( __( 'Organizer email', 'lai-events-calendar' ), 'email' ),
		);
		$all_day = get_post_meta( $post->ID, '_cec_all_day', true );
		$addr    = get_post_meta( $post->ID, '_cec_address', true );
		?>
		<div class="cec-metabox">
			<p class="cec-metabox-status">
				<strong><?php esc_html_e( 'Status:', 'lai-events-calendar' ); ?></strong>
				<?php echo self::status_badge( $post->post_status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</p>
			<div class="cec-metabox-grid">
				<?php foreach ( $fields as $key => $conf ) : ?>
					<p>
						<label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $conf[0] ); ?></label>
						<input type="<?php echo esc_attr( $conf[1] ); ?>"
							id="<?php echo esc_attr( $key ); ?>"
							name="<?php echo esc_attr( $key ); ?>"
							value="<?php echo esc_attr( get_post_meta( $post->ID, $key, true ) ); ?>">
					</p>
				<?php endforeach; ?>
				<p class="cec-metabox-full">
					<label><input type="checkbox" name="_cec_all_day" value="1" <?php checked( $all_day, '1' ); ?>> <?php esc_html_e( 'All-day event', 'lai-events-calendar' ); ?></label>
				</p>
				<div class="cec-metabox-full">
					<?php echo CEC_Attendance::fields( get_post_meta( $post->ID, CEC_Attendance::MODE, true ), get_post_meta( $post->ID, CEC_Attendance::JOIN, true ), '_cec_' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
				</div>
				<p class="cec-metabox-full">
					<label for="_cec_address"><?php esc_html_e( 'Address', 'lai-events-calendar' ); ?></label>
					<textarea id="_cec_address" name="_cec_address" rows="2"><?php echo esc_textarea( $addr ); ?></textarea>
				</p>
			</div>

			<?php if ( CEC_STATUS_PENDING === $post->post_status ) : ?>
				<p class="cec-metabox-hint">
					<span class="dashicons dashicons-info" aria-hidden="true"></span>
					<?php esc_html_e( 'This event is awaiting review. Use “Publish” to approve it, or set the status to Declined. Approving here also emails the organizer.', 'lai-events-calendar' ); ?>
				</p>
			<?php endif; ?>

		</div>
		<?php
	}

	/**
	 * Save the meta box fields.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_meta_box( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['cec_meta_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cec_meta_nonce'] ) ), 'cec_save_meta_' . $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$prev_status = get_post_meta( $post_id, '_cec_last_status', true );

		$text_fields = array(
			'_cec_start_date'    => array( 'CEC_Post_Type', 'sanitize_date' ),
			'_cec_start_time'    => array( 'CEC_Post_Type', 'sanitize_time' ),
			'_cec_end_date'      => array( 'CEC_Post_Type', 'sanitize_date' ),
			'_cec_end_time'      => array( 'CEC_Post_Type', 'sanitize_time' ),
			'_cec_location_name' => 'sanitize_text_field',
			'_cec_event_url'     => 'esc_url_raw',
			'_cec_organizer_name'=> 'sanitize_text_field',
			'_cec_organizer_email' => 'sanitize_email',
		);
		foreach ( $text_fields as $key => $cb ) {
			if ( isset( $_POST[ $key ] ) ) {
				$value = call_user_func( $cb, wp_unslash( $_POST[ $key ] ) );
				update_post_meta( $post_id, $key, $value );
			}
		}
		update_post_meta( $post_id, '_cec_all_day', ! empty( $_POST['_cec_all_day'] ) ? '1' : '' );
		if ( isset( $_POST['_cec_address'] ) ) {
			update_post_meta( $post_id, '_cec_address', sanitize_textarea_field( wp_unslash( $_POST['_cec_address'] ) ) );
		}
		if ( isset( $_POST['_cec_attendance'] ) ) {
			CEC_Attendance::save(
				$post_id,
				wp_unslash( $_POST['_cec_attendance'] ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized in save().
				isset( $_POST['_cec_join_url'] ) ? wp_unslash( $_POST['_cec_join_url'] ) : '' // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized in save().
			);
		}

		// If an admin moved a pending event straight to Published via the editor,
		// treat it as an approval and notify the organizer once.
		if ( 'publish' === $post->post_status && CEC_STATUS_PENDING === $prev_status ) {
			CEC_Emails::notify_organizer_approved( $post_id );
			update_post_meta( $post_id, '_cec_moderated_by', get_current_user_id() );
			update_post_meta( $post_id, '_cec_moderated_at', current_time( 'mysql' ) );
		}
		update_post_meta( $post_id, '_cec_last_status', $post->post_status );
	}

	// -------------------------------------------------------------------------
	// List table columns.
	// -------------------------------------------------------------------------

	/**
	 * Define custom columns for the events list table.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key ) {
				$new['cec_event_date'] = __( 'Event Date', 'lai-events-calendar' );
				$new['cec_status']     = __( 'Review Status', 'lai-events-calendar' );
			}
			$new[ $key ] = $label;
		}
		return $new;
	}

	/**
	 * Render custom column content.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public function column_content( $column, $post_id ) {
		if ( 'cec_event_date' === $column ) {
			echo esc_html( CEC_Display::format_event_datetime( $post_id ) );
			if ( CEC_Recurrence::is_repeating( $post_id ) ) {
				echo '<br><span class="dashicons dashicons-update" aria-hidden="true"></span> ' . esc_html( CEC_Recurrence::describe( $post_id ) );
			}
		} elseif ( 'cec_status' === $column ) {
			echo self::status_badge( get_post_status( $post_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Make the event date column sortable.
	 *
	 * @param array $columns Sortable columns.
	 * @return array
	 */
	public function sortable_columns( $columns ) {
		$columns['cec_event_date'] = 'cec_event_date';
		return $columns;
	}

	/**
	 * Order the admin list by the event start date when requested.
	 *
	 * @param WP_Query $query Query.
	 */
	public function sort_by_event_date( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( 'cec_event_date' === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', '_cec_start_date' );
			$query->set( 'orderby', 'meta_value' );
		}
	}

	/**
	 * Add quick approve / decline links to the All Events row actions.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public function row_actions( $actions, $post ) {
		if ( CEC_POST_TYPE !== $post->post_type || CEC_STATUS_PENDING !== $post->post_status ) {
			return $actions;
		}
		$approve_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=cec_moderate&cec_decision=approve&post_id=' . $post->ID ),
			'cec_moderate_' . $post->ID,
			'cec_moderate_nonce'
		);
		$actions['cec_approve'] = '<a href="' . esc_url( $approve_url ) . '">' . esc_html__( 'Approve', 'lai-events-calendar' ) . '</a>';
		return $actions;
	}

	// -------------------------------------------------------------------------
	// Settings.
	// -------------------------------------------------------------------------

	/**
	 * Register the settings.
	 */
	public function register_settings() {
		register_setting(
			'cec_settings_group',
			'cec_settings',
			array( $this, 'sanitize_settings' )
		);
	}

	/**
	 * Sanitize the settings on save.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
				// Review notification email (1.10.1): one or more addresses, separated by commas.
		// Anything that isn't a valid address is dropped (with a note); if none is left,
		// the site admin email is used, as before.
		$typed      = isset( $input['notify_email'] ) ? (string) $input['notify_email'] : '';
		$recipients = CEC_Emails::parse_recipients( $typed );
		$typed_n    = count( preg_split( '/[\s,;]+/', $typed, -1, PREG_SPLIT_NO_EMPTY ) );
		if ( $typed_n > count( $recipients ) && function_exists( 'add_settings_error' ) ) {
			add_settings_error(
				'cec_settings',
				'cec_notify_email',
				empty( $recipients )
					? __( 'Review notification email: no valid address was entered, so alerts go to the office.', 'lai-events-calendar' )
					: __( 'Review notification email: one or more entries were not valid email addresses and were left out. Please check the list.', 'lai-events-calendar' ),
				'warning'
			);
		}
		$notify = empty( $recipients ) ? CEC_DEFAULT_NOTIFY : implode( ', ', $recipients );

		// Replies from organizers (1.10.2): the reviewer who decided, or fixed addresses.
		$reply_mode  = ( isset( $input['organizer_reply_mode'] ) && 'custom' === $input['organizer_reply_mode'] ) ? 'custom' : 'reviewer';
		$reply_typed = isset( $input['organizer_reply_to'] ) ? (string) $input['organizer_reply_to'] : '';
		$reply_list  = CEC_Emails::parse_recipients( $reply_typed );
		if ( 'custom' === $reply_mode && empty( $reply_list ) && function_exists( 'add_settings_error' ) ) {
			add_settings_error(
				'cec_settings',
				'cec_organizer_reply_to',
				__( 'Replies from organizers: no valid address was entered, so replies go to the review notification addresses.', 'lai-events-calendar' ),
				'warning'
			);
		}

		return array(
			'notify_email'      => $notify,
			'organizer_reply_mode' => $reply_mode,
			'organizer_reply_to'   => implode( ', ', $reply_list ),
			'require_login'     => ! empty( $input['require_login'] ) ? 1 : 0,
			'terms_text'        => isset( $input['terms_text'] ) ? sanitize_text_field( $input['terms_text'] ) : '',
			'success_message'   => isset( $input['success_message'] ) ? sanitize_textarea_field( $input['success_message'] ) : '',
			'flyer_uploads'     => ! empty( $input['flyer_uploads'] ) ? 1 : 0,
			'submit_page_id'    => isset( $input['submit_page_id'] ) ? absint( $input['submit_page_id'] ) : 0,
			'events_page_id'    => isset( $input['events_page_id'] ) ? absint( $input['events_page_id'] ) : 0,
			'retention_contact_days'  => isset( $input['retention_contact_days'] ) && in_array( (int) $input['retention_contact_days'], CEC_Retention::contact_choices(), true ) ? (int) $input['retention_contact_days'] : 0,
			'retention_declined_days' => isset( $input['retention_declined_days'] ) && in_array( (int) $input['retention_declined_days'], CEC_Retention::declined_choices(), true ) ? (int) $input['retention_declined_days'] : 0,
		);
	}

	/**
	 * Render the settings page.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'lai-events-calendar' ) );
		}
		$s = get_option( 'cec_settings', array() );
		?>
		<div class="wrap cec-admin">
			<h1><?php esc_html_e( 'Events Calendar Settings', 'lai-events-calendar' ); ?></h1>

			<form method="post" action="options.php">
				<?php settings_fields( 'cec_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="cec_notify_email"><?php esc_html_e( 'Review notification email', 'lai-events-calendar' ); ?></label></th>
						<td>
							<input type="text" id="cec_notify_email" name="cec_settings[notify_email]" class="large-text" autocomplete="off" spellcheck="false" aria-describedby="cec_notify_email_help" value="<?php echo esc_attr( isset( $s['notify_email'] ) ? $s['notify_email'] : get_option( 'admin_email' ) ); ?>">
							<p class="description" id="cec_notify_email_help"><?php esc_html_e( 'Where new-submission alerts are sent. To send them to more than one trusted servant, separate the addresses with commas (up to 10). Please use service addresses (for example, ending in @lancasterareaintergroup.org) rather than personal ones.', 'lai-events-calendar' ); ?></p>
						</td>
					</tr>
					<?php
					$reply_mode = ( isset( $s['organizer_reply_mode'] ) && 'custom' === $s['organizer_reply_mode'] ) ? 'custom' : 'reviewer';
					$reply_to   = isset( $s['organizer_reply_to'] ) ? $s['organizer_reply_to'] : '';
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Replies from organizers', 'lai-events-calendar' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Replies from organizers', 'lai-events-calendar' ); ?></legend>
								<label><input type="radio" name="cec_settings[organizer_reply_mode]" value="reviewer" <?php checked( $reply_mode, 'reviewer' ); ?>> <?php esc_html_e( 'The trusted servant who approved or declined the event (their WordPress account email)', 'lai-events-calendar' ); ?></label><br>
								<label><input type="radio" name="cec_settings[organizer_reply_mode]" value="custom" <?php checked( $reply_mode, 'custom' ); ?>> <?php esc_html_e( 'These addresses:', 'lai-events-calendar' ); ?></label>
								<input type="text" id="cec_organizer_reply_to" name="cec_settings[organizer_reply_to]" class="regular-text" autocomplete="off" spellcheck="false" aria-label="<?php esc_attr_e( 'Reply-to addresses', 'lai-events-calendar' ); ?>" value="<?php echo esc_attr( $reply_to ); ?>">
							</fieldset>
							<p class="description"><?php esc_html_e( 'When an organizer replies to their "approved" or "declined" email, the reply goes here. A reviewer’s account email is only used if it is an Area service address (same domain as this site); otherwise replies go to the review notification addresses above. Separate several addresses with commas.', 'lai-events-calendar' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Require login to submit', 'lai-events-calendar' ); ?></th>
						<td>
							<label><input type="checkbox" name="cec_settings[require_login]" value="1" <?php checked( ! empty( $s['require_login'] ) ); ?>> <?php esc_html_e( 'Only logged-in users can submit events', 'lai-events-calendar' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cec_terms_text"><?php esc_html_e( 'Confirmation checkbox text', 'lai-events-calendar' ); ?></label></th>
						<td>
							<input type="text" id="cec_terms_text" name="cec_settings[terms_text]" class="large-text" value="<?php echo esc_attr( isset( $s['terms_text'] ) ? $s['terms_text'] : '' ); ?>">
							<p class="description"><?php esc_html_e( 'Shown next to the confirm box on the preview step.', 'lai-events-calendar' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cec_success_message"><?php esc_html_e( 'Success message', 'lai-events-calendar' ); ?></label></th>
						<td>
							<textarea id="cec_success_message" name="cec_settings[success_message]" class="large-text" rows="3"><?php echo esc_textarea( isset( $s['success_message'] ) ? $s['success_message'] : '' ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Shown after someone successfully submits an event.', 'lai-events-calendar' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Flyer uploads', 'lai-events-calendar' ); ?></th>
						<td>
							<label><input type="checkbox" name="cec_settings[flyer_uploads]" value="1" <?php checked( ! empty( $s['flyer_uploads'] ) ); ?>> <?php esc_html_e( 'Let people attach a flyer (JPG, PNG, WebP or PDF, up to 5 MB) when they submit an event', 'lai-events-calendar' ); ?></label>
							<p class="description"><?php esc_html_e( 'Flyers wait out of sight until the event is approved, and are deleted if it is declined.', 'lai-events-calendar' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cec_submit_page_id"><?php esc_html_e( 'Submit page', 'lai-events-calendar' ); ?></label></th>
						<td>
							<?php
							$sp = isset( $s['submit_page_id'] ) ? (int) $s['submit_page_id'] : 0;
							wp_dropdown_pages(
								array(
									'name'              => 'cec_settings[submit_page_id]',
									'id'                => 'cec_submit_page_id',
									'selected'          => $sp, // phpcs:ignore WordPress.Security.EscapeOutput
									'show_option_none'  => esc_html__( '— None (no button) —', 'lai-events-calendar' ),
									'option_none_value' => 0,
									'post_status'       => array( 'publish', 'draft', 'private' ),
								)
							);
							?>
							<p class="description">
								<?php esc_html_e( 'The page holding the [cec_submit_event] form. The calendar’s “Submit an event” button links here automatically, but only once this page is published.', 'lai-events-calendar' ); ?>
								<?php if ( $sp && 'publish' !== get_post_status( $sp ) ) : ?>
									<strong><?php esc_html_e( 'This page is not published yet, so the button is hidden.', 'lai-events-calendar' ); ?></strong>
									<a href="<?php echo esc_url( get_edit_post_link( $sp ) ); ?>"><?php esc_html_e( 'Edit the page', 'lai-events-calendar' ); ?></a>
								<?php endif; ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cec_events_page_id"><?php esc_html_e( 'Events page', 'lai-events-calendar' ); ?></label></th>
						<td>
							<?php
							$ep = isset( $s['events_page_id'] ) ? (int) $s['events_page_id'] : 0;
							wp_dropdown_pages( array( 'name' => 'cec_settings[events_page_id]', 'id' => 'cec_events_page_id', 'selected' => $ep, 'show_option_none' => esc_html__( '— None —', 'lai-events-calendar' ), 'option_none_value' => 0, 'post_status' => array( 'publish', 'draft', 'private' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput
							?>
							<p class="description">
								<?php esc_html_e( 'The main calendar page (normally /events/). The “See the full calendar” links go here.', 'lai-events-calendar' ); ?>
								<?php if ( $ep && 'publish' !== get_post_status( $ep ) ) : ?>
									<strong><?php esc_html_e( 'Not published yet.', 'lai-events-calendar' ); ?></strong> <a href="<?php echo esc_url( get_edit_post_link( $ep ) ); ?>"><?php esc_html_e( 'Edit the page', 'lai-events-calendar' ); ?></a>
								<?php endif; ?>
							</p>
						</td>
					</tr>
					<?php CEC_Retention::render_settings_rows( $s ); ?>
				</table>

				<p>
					<?php submit_button( __( 'Save Settings', 'lai-events-calendar' ), 'primary', 'submit', false ); ?>
				</p>
			</form>

			<hr>
			<?php CEC_Retention::render_panel(); ?>

			<hr>
			<h2><?php esc_html_e( 'How to place the calendar and form', 'lai-events-calendar' ); ?></h2>
			<p><?php esc_html_e( 'Add these shortcodes to any page:', 'lai-events-calendar' ); ?></p>
			<table class="widefat striped" style="max-width:760px;">
				<tbody>
					<tr><td><code>[cec_calendar]</code></td><td><?php esc_html_e( 'Month calendar of approved events.', 'lai-events-calendar' ); ?></td></tr>
					<tr><td><code>[cec_events_list]</code></td><td><?php esc_html_e( 'A simple list of upcoming approved events. Optional: [cec_events_list limit="10"].', 'lai-events-calendar' ); ?></td></tr>
					<tr><td><code>[cec_submit_event]</code></td><td><?php esc_html_e( 'The submit-an-event form with preview and confirmation.', 'lai-events-calendar' ); ?></td></tr>
					<tr><td><code>[cec_flyer_carousel]</code></td><td><?php esc_html_e( 'A slideshow of flyers for upcoming approved events. Optional: limit="12" columns="3" autoplay="yes" interval="7" title="Upcoming events".', 'lai-events-calendar' ); ?></td></tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Shared helpers.
	// -------------------------------------------------------------------------

	/**
	 * Return a colorblind-safe status badge: icon + text label, not color alone.
	 *
	 * @param string $status Post status.
	 * @return string HTML.
	 */
	public static function status_badge( $status ) {
		$map = array(
			CEC_STATUS_PENDING  => array( 'pending', 'dashicons-clock', __( 'Pending Review', 'lai-events-calendar' ) ),
			'publish'           => array( 'published', 'dashicons-yes-alt', __( 'Published / Live', 'lai-events-calendar' ) ),
			CEC_STATUS_REJECTED => array( 'declined', 'dashicons-dismiss', __( 'Declined', 'lai-events-calendar' ) ),
			'draft'             => array( 'draft', 'dashicons-edit', __( 'Draft', 'lai-events-calendar' ) ),
			'trash'             => array( 'trash', 'dashicons-trash', __( 'Trashed', 'lai-events-calendar' ) ),
		);
		$conf = isset( $map[ $status ] ) ? $map[ $status ] : array( 'other', 'dashicons-marker', ucfirst( $status ) );

		return sprintf(
			'<span class="cec-badge cec-badge-%1$s"><span class="dashicons %2$s" aria-hidden="true"></span> %3$s</span>',
			esc_attr( $conf[0] ),
			esc_attr( $conf[1] ),
			esc_html( $conf[2] )
		);
	}

	/**
	 * Enqueue admin styles on our screens.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function admin_assets( $hook ) {
		$screen = get_current_screen();
		$is_ours = ( $screen && CEC_POST_TYPE === $screen->post_type )
			|| ( false !== strpos( (string) $hook, 'cec-events' ) )
			|| ( false !== strpos( (string) $hook, 'cec-settings' ) );

		if ( $is_ours ) {
			wp_enqueue_style( 'cec-admin', CEC_PLUGIN_URL . 'assets/css/admin.css', array(), CEC_VERSION );
		}
		if ( $screen && CEC_POST_TYPE === $screen->post_type && 'post' === $screen->base ) {
			// 1.10.0: show/hide the join link and address by "How do people attend?".
			wp_enqueue_script( 'cec-attendance', CEC_PLUGIN_URL . 'assets/js/attendance.js', array(), CEC_VERSION, true );
			wp_add_inline_style( 'cec-admin', CEC_Attendance::css() );
		}
	}
}
