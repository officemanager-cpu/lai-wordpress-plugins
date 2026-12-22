<?php
/**
 * Front-end event submission: the [cec_submit_event] shortcode, the friendly form,
 * the preview/confirm step, and secure server-side handling.
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Submission.
 */
class CEC_Submission {

	/**
	 * Singleton instance.
	 *
	 * @var CEC_Submission
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return CEC_Submission
	 */
	/**
	 * Make sure there is a "Submit an Event" page holding the form, so nobody has
	 * to build it by hand on each site. A new page is created as a DRAFT: the
	 * public form only appears once someone publishes it.
	 *
	 * @return int Page ID (0 if it could not be created).
	 */
	public static function ensure_submit_page() {
		$id = (int) cec_get_setting( 'submit_page_id', 0 );
		if ( $id && get_post( $id ) && 'trash' !== get_post_status( $id ) ) {
			return $id;
		}

		// Reuse a page already at /submit-an-event/ that has the form on it.
		$page = get_page_by_path( 'submit-an-event' );
		if ( $page && 'trash' !== $page->post_status && has_shortcode( $page->post_content, 'cec_submit_event' ) ) {
			$id = (int) $page->ID;
		} else {
			$id = (int) wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => __( 'Submit an Event', 'lai-events-calendar' ),
					'post_name'    => 'submit-an-event',
					'post_content' => "<!-- wp:paragraph -->\n<p>" . esc_html__( 'Is your group holding an A.A. event? Share it here. Someone at the LAI office looks over each one before it goes on the calendar.', 'lai-events-calendar' ) . "</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:shortcode -->\n[cec_submit_event]\n<!-- /wp:shortcode -->",
				)
			);
		}

		if ( $id ) {
			$settings                   = get_option( 'cec_settings', array() );
			$settings['submit_page_id'] = $id;
			update_option( 'cec_settings', $settings );
		}
		return $id;
	}

	/**
	 * Address of the submit page, only once it is published.
	 *
	 * @return string URL or ''.
	 */
	public static function submit_page_url() {
		$id = (int) cec_get_setting( 'submit_page_id', 0 );
		return ( $id && 'publish' === get_post_status( $id ) ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Why the submit button is hidden, for editors only ('' if it isn't).
	 *
	 * @return string
	 */
	public static function hidden_reason() {
		if ( ! current_user_can( 'edit_pages' ) || self::submit_page_url() ) {
			return '';
		}
		$id = (int) cec_get_setting( 'submit_page_id', 0 );
		if ( ! $id || ! get_post( $id ) ) {
			return __( 'Editors only: the “Submit an event” button is hidden because no submit page is chosen in LAI Events → Settings → Submit page.', 'lai-events-calendar' );
		}
		/* translators: %s: page title. */
		return sprintf( __( 'Editors only: the “Submit an event” button is hidden because the submit page “%s” is not published yet (LAI Events → Settings → Submit page).', 'lai-events-calendar' ), get_the_title( $id ) );
	}

	/**
	 * Editor-only note explaining a hidden button.
	 *
	 * @return string HTML or ''.
	 */
	public static function hidden_note() {
		$why = self::hidden_reason();
		return $why ? '<p class="cec-editor-note" style="font-size:0.875rem;padding:0.5rem 0.75rem;border:1px dashed currentColor;border-radius:6px;">' . esc_html( $why ) . '</p>' : '';
	}

	/**
	 * [cec_submit_button] — a "Submit an event" button for any page.
	 *
	 * Attributes: label (default "Submit an event"), url (overrides the Settings
	 * page), align (left | center | right).
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function render_button( $atts ) {
		$atts = shortcode_atts(
			array(
				'label' => __( 'Submit an event', 'lai-events-calendar' ),
				'url'   => '',
				'align' => 'left',
			),
			$atts,
			'cec_submit_button'
		);
		wp_enqueue_style( 'cec-frontend' );
		$url = CEC_Display::clean_shortcode_url( $atts['url'] );
		if ( '' === $url ) {
			$url = self::submit_page_url();
		}
		if ( '' === $url ) {
			return self::hidden_note();
		}
		$align = in_array( $atts['align'], array( 'left', 'center', 'right' ), true ) ? $atts['align'] : 'left';
		return '<p class="cec-submit-button-wrap cec-frontend" style="text-align:' . esc_attr( $align ) . '"><a class="cec-submit-button wp-element-button" href="' . esc_url( $url ) . '">' . esc_html( $atts['label'] ) . '</a></p>';
	}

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
		add_shortcode( 'cec_submit_event', array( $this, 'render_form' ) );
		add_shortcode( 'cec_submit_button', array( __CLASS__, 'render_button' ) );

		// Handle the POST for both logged-in and anonymous submitters.
		add_action( 'admin_post_cec_submit_event', array( $this, 'handle_submission' ) );
		add_action( 'admin_post_nopriv_cec_submit_event', array( $this, 'handle_submission' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'template_redirect', array( $this, 'keep_form_fresh' ) );
	}

	/**
	 * Ask the host not to keep a stored copy of the page with the form: a stored copy would carry
	 * an old security code (so sending would fail) or someone else's thank-you message.
	 */
	public function keep_form_fresh() {
		$post = is_singular() ? get_queried_object() : null;
		if ( $post instanceof WP_Post && has_shortcode( $post->post_content, 'cec_submit_event' ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
		}
	}

	/** Most events one connection can send in an hour. Signed-in office staff aren't limited. */
	const HOURLY_LIMIT = 5;

	/**
	 * Count this submission, and say whether the sender is over the hourly limit.
	 * Uses the same scrambled address as hashed_ip(); it is forgotten after an hour.
	 *
	 * @return bool
	 */
	private static function over_limit() {
		if ( current_user_can( 'edit_posts' ) ) {
			return false;
		}
		$key   = 'cec_rate_' . md5( self::hashed_ip() . gmdate( 'YmdH' ) );
		$count = (int) get_transient( $key );
		if ( $count >= (int) apply_filters( 'cec_hourly_limit', self::HOURLY_LIMIT ) ) {
			return true;
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return false;
	}

	/**
	 * Register (but don't force-load) front-end assets.
	 */
	public function register_assets() {
		wp_register_style( 'cec-frontend', CEC_PLUGIN_URL . 'assets/css/frontend.css', array(), CEC_VERSION );
		wp_register_script( 'cec-submission', CEC_PLUGIN_URL . 'assets/js/submission.js', array(), CEC_VERSION, true );
	}

	/**
	 * Render the submission form (shortcode callback).
	 *
	 * @return string
	 */
	public function render_form() {
		wp_enqueue_style( 'cec-frontend' );
		wp_enqueue_script( 'cec-submission' );
		wp_enqueue_script( 'cec-attendance' );

		// Optionally require login.
		if ( cec_get_setting( 'require_login', 0 ) && ! is_user_logged_in() ) {
			return '<div class="cec-notice cec-notice-info" role="status"><span class="cec-notice-icon" aria-hidden="true">&#9432;</span> '
				. esc_html__( 'Please log in to submit an event.', 'lai-events-calendar' ) . '</div>';
		}

		$out = '';

		// Success message after a redirect.
		if ( isset( $_GET['cec_submitted'] ) && '1' === $_GET['cec_submitted'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$msg = cec_get_setting( 'success_message', __( 'Thank you! Your event has been submitted for review.', 'lai-events-calendar' ) );
			return '<div class="cec-notice cec-notice-success" role="status"><span class="cec-notice-icon" aria-hidden="true">&#10004;</span> '
				. esc_html( $msg ) . '</div>';
		}

		// Recover errors / previous input after a failed submit.
		$errors = array();
		$old    = array();
		if ( isset( $_GET['cec_form'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$token = sanitize_key( wp_unslash( $_GET['cec_form'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$data  = get_transient( 'cec_form_' . $token );
			if ( is_array( $data ) ) {
				$errors = isset( $data['errors'] ) ? $data['errors'] : array();
				$old    = isset( $data['input'] ) ? $data['input'] : array();
				delete_transient( 'cec_form_' . $token );
			}
		}

		if ( ! empty( $errors ) ) {
			$out .= '<div class="cec-notice cec-notice-error" role="alert"><span class="cec-notice-icon" aria-hidden="true">&#9888;</span> ';
			$out .= '<strong>' . esc_html__( 'Please fix the following:', 'lai-events-calendar' ) . '</strong>';
			$out .= '<ul>';
			foreach ( $errors as $e ) {
				$out .= '<li>' . esc_html( $e ) . '</li>';
			}
			$out .= '</ul></div>';
		}

		$val = function ( $key ) use ( $old ) {
			return isset( $old[ $key ] ) ? esc_attr( $old[ $key ] ) : '';
		};
		$textval = function ( $key ) use ( $old ) {
			return isset( $old[ $key ] ) ? esc_textarea( $old[ $key ] ) : '';
		};

		$terms_text = cec_get_setting( 'terms_text', __( 'I confirm the information above is accurate.', 'lai-events-calendar' ) );
		$categories = get_terms(
			array(
				'taxonomy'   => CEC_TAXONOMY,
				'hide_empty' => false,
			)
		);

		ob_start();
		?>
		<?php // The action is also in the URL so an oversized upload (which empties the form) still reaches our handler. ?>
		<form class="cec-form" id="cec-event-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=cec_submit_event' ) ); ?>" enctype="multipart/form-data" novalidate>
			<?php wp_nonce_field( 'cec_submit_event', 'cec_nonce' ); ?>
			<input type="hidden" name="action" value="cec_submit_event">
			<input type="hidden" name="cec_redirect" value="<?php echo esc_url( cec_current_url() ); ?>">

			<!-- Honeypot: hidden from humans, tempting to bots. -->
			<div class="cec-hp" aria-hidden="true">
				<label>Leave this field empty
					<input type="text" name="cec_website_url" tabindex="-1" autocomplete="off" value="">
				</label>
			</div>

			<!-- ===================== STEP 1: EDIT ===================== -->
			<div class="cec-step" id="cec-step-edit">
				<h3 class="cec-form-heading"><?php esc_html_e( 'Submit an event', 'lai-events-calendar' ); ?></h3>
				<p class="cec-form-intro"><?php esc_html_e( 'This calendar is for A.A. events: LAI, our groups, nearby districts and Area 53. Fill in the details, look over the preview, then send it to the office for approval. Please use first names and last initials only.', 'lai-events-calendar' ); ?></p>

				<div class="cec-field cec-required">
					<label for="cec_title"><?php esc_html_e( 'Event name', 'lai-events-calendar' ); ?> <span class="cec-req" aria-hidden="true">*</span></label>
					<input type="text" id="cec_title" name="cec_title" value="<?php echo $val( 'cec_title' ); // phpcs:ignore ?>" required maxlength="200">
				</div>

				<div class="cec-field">
					<label for="cec_category"><?php esc_html_e( 'Category', 'lai-events-calendar' ); ?></label>
					<select id="cec_category" name="cec_category">
						<option value=""><?php esc_html_e( '— Select a category —', 'lai-events-calendar' ); ?></option>
						<?php
						if ( ! is_wp_error( $categories ) ) {
							foreach ( $categories as $cat ) {
								$sel = ( isset( $old['cec_category'] ) && (int) $old['cec_category'] === (int) $cat->term_id ) ? ' selected' : '';
								printf(
									'<option value="%d"%s>%s</option>',
									(int) $cat->term_id,
									esc_attr( $sel ),
									esc_html( $cat->name )
								);
							}
						}
						?>
					</select>
				</div>

				<div class="cec-row">
					<div class="cec-field cec-required">
						<label for="cec_start_date"><?php esc_html_e( 'Start date', 'lai-events-calendar' ); ?> <span class="cec-req" aria-hidden="true">*</span></label>
						<input type="date" id="cec_start_date" name="cec_start_date" value="<?php echo $val( 'cec_start_date' ); // phpcs:ignore ?>" required>
					</div>
					<div class="cec-field cec-time-field">
						<label for="cec_start_time"><?php esc_html_e( 'Start time', 'lai-events-calendar' ); ?></label>
						<input type="time" id="cec_start_time" name="cec_start_time" value="<?php echo $val( 'cec_start_time' ); // phpcs:ignore ?>">
					</div>
				</div>

				<div class="cec-row">
					<div class="cec-field">
						<label for="cec_end_date"><?php esc_html_e( 'End date', 'lai-events-calendar' ); ?></label>
						<input type="date" id="cec_end_date" name="cec_end_date" value="<?php echo $val( 'cec_end_date' ); // phpcs:ignore ?>">
					</div>
					<div class="cec-field cec-time-field">
						<label for="cec_end_time"><?php esc_html_e( 'End time', 'lai-events-calendar' ); ?></label>
						<input type="time" id="cec_end_time" name="cec_end_time" value="<?php echo $val( 'cec_end_time' ); // phpcs:ignore ?>">
					</div>
				</div>

				<div class="cec-field cec-checkbox">
					<label>
						<input type="checkbox" id="cec_all_day" name="cec_all_day" value="1" <?php checked( ! empty( $old['cec_all_day'] ) ); ?>>
						<?php esc_html_e( 'This is an all-day event', 'lai-events-calendar' ); ?>
					</label>
				</div>

				<?php
				CEC_Recurrence::render_fields(
					array(
						'repeat' => isset( $old['cec_repeat'] ) ? $old['cec_repeat'] : '',
						'ends'   => isset( $old['cec_repeat_ends'] ) ? $old['cec_repeat_ends'] : 'never',
						'until'  => isset( $old['cec_repeat_until'] ) ? $old['cec_repeat_until'] : '',
						'count'  => isset( $old['cec_repeat_count'] ) ? $old['cec_repeat_count'] : '',
					),
					isset( $old['cec_start_date'] ) ? $old['cec_start_date'] : ''
				);
				?>

				<?php
				// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- CEC_Attendance::fields() escapes every value it prints.
				echo CEC_Attendance::fields(
					isset( $old['cec_attendance'] ) ? $old['cec_attendance'] : '',
					isset( $old['cec_join_url'] ) ? $old['cec_join_url'] : '',
					'cec_'
				);
				// phpcs:enable
				?>

				<div class="cec-field">
					<label for="cec_location_name"><?php esc_html_e( 'Location name', 'lai-events-calendar' ); ?></label>
					<input type="text" id="cec_location_name" name="cec_location_name" value="<?php echo $val( 'cec_location_name' ); // phpcs:ignore ?>" placeholder="<?php esc_attr_e( 'e.g. Fellowship hall, church name', 'lai-events-calendar' ); ?>">
				</div>

				<div class="cec-field">
					<label for="cec_address"><?php esc_html_e( 'Address', 'lai-events-calendar' ); ?></label>
					<textarea id="cec_address" name="cec_address" rows="2" placeholder="<?php esc_attr_e( 'Street, city, state', 'lai-events-calendar' ); ?>"><?php echo $textval( 'cec_address' ); // phpcs:ignore ?></textarea>
				</div>

				<div class="cec-field cec-required">
					<label for="cec_description"><?php esc_html_e( 'Description', 'lai-events-calendar' ); ?> <span class="cec-req" aria-hidden="true">*</span></label>
					<textarea id="cec_description" name="cec_description" rows="5" required placeholder="<?php esc_attr_e( 'What is this event about? Who is it for?', 'lai-events-calendar' ); ?>"><?php echo $textval( 'cec_description' ); // phpcs:ignore ?></textarea>
				</div>

				<div class="cec-field">
					<label for="cec_event_url"><?php esc_html_e( 'Website / more info link', 'lai-events-calendar' ); ?></label>
					<input type="url" id="cec_event_url" name="cec_event_url" value="<?php echo $val( 'cec_event_url' ); // phpcs:ignore ?>" placeholder="https://">
				</div>

				<?php if ( CEC_Flyers::uploads_enabled() ) : ?>
					<div class="cec-field cec-flyer-field">
						<label for="cec_flyer"><?php esc_html_e( 'Flyer (optional)', 'lai-events-calendar' ); ?></label>
						<input type="file" id="cec_flyer" name="cec_flyer" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" aria-describedby="cec_flyer_help" data-max-bytes="<?php echo (int) CEC_Flyers::MAX_BYTES; ?>">
						<p class="cec-help" id="cec_flyer_help"><?php esc_html_e( 'A JPG, PNG, WebP or PDF file, up to 5 MB. A picture (JPG or PNG) works best and can appear in the flyer slideshow. Flyers are checked before they go up. Please use first names only, and service phone numbers or email addresses rather than personal ones.', 'lai-events-calendar' ); ?></p>
						<div class="cec-flyer-preview" id="cec-flyer-preview" hidden></div>
					</div>
					<div class="cec-field">
						<label for="cec_flyer_alt"><?php esc_html_e( 'Describe the flyer in a sentence (optional)', 'lai-events-calendar' ); ?></label>
						<input type="text" id="cec_flyer_alt" name="cec_flyer_alt" maxlength="250" value="<?php echo $val( 'cec_flyer_alt' ); // phpcs:ignore ?>" aria-describedby="cec_flyer_alt_help">
						<p class="cec-help" id="cec_flyer_alt_help"><?php esc_html_e( 'Read aloud for visitors who use screen readers. For example: “Blue flyer for the fall workshop with the date, time and address.”', 'lai-events-calendar' ); ?></p>
					</div>
				<?php endif; ?>

				<hr class="cec-divider">
				<h4 class="cec-subheading"><?php esc_html_e( 'Your contact info', 'lai-events-calendar' ); ?></h4>
				<p class="cec-help"><?php esc_html_e( 'Only the office sees this, and only uses it to reach you about this event. First name and last initial is fine.', 'lai-events-calendar' ); ?></p>

				<div class="cec-row">
					<div class="cec-field cec-required">
						<label for="cec_organizer_name"><?php esc_html_e( 'Your name', 'lai-events-calendar' ); ?> <span class="cec-req" aria-hidden="true">*</span></label>
						<input type="text" id="cec_organizer_name" name="cec_organizer_name" value="<?php echo $val( 'cec_organizer_name' ); // phpcs:ignore ?>" required>
					</div>
					<div class="cec-field cec-required">
						<label for="cec_organizer_email"><?php esc_html_e( 'Your email', 'lai-events-calendar' ); ?> <span class="cec-req" aria-hidden="true">*</span></label>
						<input type="email" id="cec_organizer_email" name="cec_organizer_email" value="<?php echo $val( 'cec_organizer_email' ); // phpcs:ignore ?>" required>
					</div>
				</div>

				<div class="cec-actions">
					<button type="button" class="cec-btn cec-btn-primary wp-element-button" id="cec-preview-btn"><?php esc_html_e( 'Preview my event &rarr;', 'lai-events-calendar' ); ?></button>
				</div>
			</div><!-- /#cec-step-edit -->

			<!-- ===================== STEP 2: PREVIEW & CONFIRM ===================== -->
			<div class="cec-step" id="cec-step-preview" hidden>
				<h3 class="cec-form-heading"><?php esc_html_e( 'Review your event', 'lai-events-calendar' ); ?></h3>
				<p class="cec-form-intro"><?php esc_html_e( 'Please check that everything is correct. You can go back and edit if needed.', 'lai-events-calendar' ); ?></p>

				<div class="cec-preview-card" id="cec-preview-card" aria-live="polite">
					<!-- Filled in by JavaScript from the fields above. -->
				</div>

				<div class="cec-field cec-confirm cec-required">
					<label>
						<input type="checkbox" id="cec_confirm" name="cec_confirm" value="1" required>
						<span><?php echo esc_html( $terms_text ); ?> <span class="cec-req" aria-hidden="true">*</span></span>
					</label>
				</div>

				<div class="cec-actions cec-actions-split">
					<button type="button" class="cec-btn cec-btn-secondary" id="cec-back-btn"><?php esc_html_e( '&larr; Go back and edit', 'lai-events-calendar' ); ?></button>
					<button type="submit" class="cec-btn cec-btn-primary wp-element-button" id="cec-submit-btn"><?php esc_html_e( 'Confirm & submit for review', 'lai-events-calendar' ); ?></button>
				</div>
			</div><!-- /#cec-step-preview -->

			<!-- No-JS fallback: show confirm + submit inline so the form still works. -->
			<noscript>
				<div class="cec-field cec-confirm cec-required">
					<label>
						<input type="checkbox" name="cec_confirm" value="1" required>
						<span><?php echo esc_html( $terms_text ); ?> *</span>
					</label>
				</div>
				<div class="cec-actions">
					<button type="submit" class="cec-btn cec-btn-primary wp-element-button"><?php esc_html_e( 'Submit for review', 'lai-events-calendar' ); ?></button>
				</div>
			</noscript>
		</form>
		<?php
		return $out . ob_get_clean();
	}

	/**
	 * Handle the submitted form. Validates, creates a pending event, redirects (PRG).
	 */
	public function handle_submission() {
		// 0. A file bigger than the server allows empties the whole form. Send the
		//    visitor back with a clear message instead of a "security check" error.
		if ( empty( $_POST ) && ! empty( $_SERVER['CONTENT_LENGTH'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$back  = wp_get_referer() ? wp_get_referer() : home_url();
			$token = wp_generate_password( 12, false );
			set_transient(
				'cec_form_' . $token,
				array(
					'errors' => array( CEC_Flyers::too_big_message() . ' ' . __( 'Your other details could not be kept, sorry. Please fill in the form again.', 'lai-events-calendar' ) ),
					'input'  => array(),
				),
				15 * MINUTE_IN_SECONDS
			);
			wp_safe_redirect( add_query_arg( 'cec_form', $token, $back ) );
			exit;
		}

		// 1. Nonce.
		if ( ! isset( $_POST['cec_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cec_nonce'] ) ), 'cec_submit_event' ) ) {
			wp_die( esc_html__( 'Security check failed. Please go back and try again.', 'lai-events-calendar' ), 403 );
		}

		$redirect = isset( $_POST['cec_redirect'] ) ? esc_url_raw( wp_unslash( $_POST['cec_redirect'] ) ) : home_url();

		// 2. Honeypot. A filled hidden field means a bot — silently "succeed".
		if ( ! empty( $_POST['cec_website_url'] ) ) {
			wp_safe_redirect( add_query_arg( 'cec_submitted', '1', $redirect ) );
			exit;
		}

		// 3. Optional login gate.
		if ( cec_get_setting( 'require_login', 0 ) && ! is_user_logged_in() ) {
			wp_die( esc_html__( 'You must be logged in to submit an event.', 'lai-events-calendar' ), 403 );
		}

		// 4. Collect + sanitize input.
		$input = array(
			'cec_title'           => isset( $_POST['cec_title'] ) ? sanitize_text_field( wp_unslash( $_POST['cec_title'] ) ) : '',
			'cec_category'        => isset( $_POST['cec_category'] ) ? absint( $_POST['cec_category'] ) : 0,
			'cec_start_date'      => isset( $_POST['cec_start_date'] ) ? CEC_Post_Type::sanitize_date( wp_unslash( $_POST['cec_start_date'] ) ) : '',
			'cec_start_time'      => isset( $_POST['cec_start_time'] ) ? CEC_Post_Type::sanitize_time( wp_unslash( $_POST['cec_start_time'] ) ) : '',
			'cec_end_date'        => isset( $_POST['cec_end_date'] ) ? CEC_Post_Type::sanitize_date( wp_unslash( $_POST['cec_end_date'] ) ) : '',
			'cec_end_time'        => isset( $_POST['cec_end_time'] ) ? CEC_Post_Type::sanitize_time( wp_unslash( $_POST['cec_end_time'] ) ) : '',
			'cec_all_day'         => ! empty( $_POST['cec_all_day'] ) ? '1' : '',
			'cec_location_name'   => isset( $_POST['cec_location_name'] ) ? sanitize_text_field( wp_unslash( $_POST['cec_location_name'] ) ) : '',
			'cec_address'         => isset( $_POST['cec_address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['cec_address'] ) ) : '',
			'cec_description'     => isset( $_POST['cec_description'] ) ? wp_kses_post( wp_unslash( $_POST['cec_description'] ) ) : '',
			'cec_event_url'       => isset( $_POST['cec_event_url'] ) ? esc_url_raw( wp_unslash( $_POST['cec_event_url'] ) ) : '',
			'cec_attendance'      => isset( $_POST['cec_attendance'] ) ? CEC_Attendance::sanitize_mode( wp_unslash( $_POST['cec_attendance'] ) ) : '', // 1.10.0.
			'cec_join_url'        => isset( $_POST['cec_join_url'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['cec_join_url'] ) ) ) : '',
			'cec_organizer_name'  => isset( $_POST['cec_organizer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['cec_organizer_name'] ) ) : '',
			'cec_organizer_email' => isset( $_POST['cec_organizer_email'] ) ? sanitize_email( wp_unslash( $_POST['cec_organizer_email'] ) ) : '',
			'cec_confirm'         => ! empty( $_POST['cec_confirm'] ) ? '1' : '',
			'cec_repeat'          => isset( $_POST['cec_repeat'] ) ? sanitize_key( wp_unslash( $_POST['cec_repeat'] ) ) : '',
			'cec_repeat_ends'     => isset( $_POST['cec_repeat_ends'] ) ? sanitize_key( wp_unslash( $_POST['cec_repeat_ends'] ) ) : 'never',
			'cec_repeat_until'    => isset( $_POST['cec_repeat_until'] ) ? CEC_Post_Type::sanitize_date( wp_unslash( $_POST['cec_repeat_until'] ) ) : '',
			'cec_repeat_count'    => isset( $_POST['cec_repeat_count'] ) ? absint( $_POST['cec_repeat_count'] ) : '',
			'cec_flyer_alt'       => isset( $_POST['cec_flyer_alt'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['cec_flyer_alt'] ) ), 0, 250 ) : '',
		);

		// 5. Validate.
		$errors = array();
		if ( '' === $input['cec_title'] ) {
			$errors[] = __( 'Please enter an event name.', 'lai-events-calendar' );
		}
		if ( '' === $input['cec_description'] ) {
			$errors[] = __( 'Please enter a description.', 'lai-events-calendar' );
		}
		if ( '' === $input['cec_start_date'] ) {
			$errors[] = __( 'Please enter a valid start date.', 'lai-events-calendar' );
		}
		// End must not be before start.
		if ( '' !== $input['cec_start_date'] && '' !== $input['cec_end_date'] ) {
			$start = $input['cec_start_date'] . ' ' . ( $input['cec_start_time'] ?: '00:00' );
			$end   = $input['cec_end_date'] . ' ' . ( $input['cec_end_time'] ?: '00:00' );
			if ( strtotime( $end ) < strtotime( $start ) ) {
				$errors[] = __( 'The end date and time cannot be before the start.', 'lai-events-calendar' );
			}
		}
		if ( '' === $input['cec_organizer_name'] ) {
			$errors[] = __( 'Please enter your name.', 'lai-events-calendar' );
		}
		if ( '' === $input['cec_organizer_email'] || ! is_email( $input['cec_organizer_email'] ) ) {
			$errors[] = __( 'Please enter a valid email address.', 'lai-events-calendar' );
		}
		// Join link (online/hybrid): must be a full web address if given.
		if ( in_array( $input['cec_attendance'], array( 'online', 'hybrid' ), true ) && '' !== $input['cec_join_url'] ) {
			$clean = CEC_Attendance::sanitize_url( $input['cec_join_url'] );
			if ( '' === $clean ) {
				$errors[] = __( 'Please enter the full join link, starting with https://', 'lai-events-calendar' );
			} else {
				$input['cec_join_url'] = $clean;
			}
		}
		if ( '1' !== $input['cec_confirm'] ) {
			$errors[] = __( 'Please check the confirmation box before submitting.', 'lai-events-calendar' );
		}

		// Repeat (optional).
		list( $repeat_rule, $repeat_errors ) = CEC_Recurrence::sanitize_rule(
			array(
				'repeat' => $input['cec_repeat'],
				'ends'   => $input['cec_repeat_ends'],
				'until'  => $input['cec_repeat_until'],
				'count'    => $input['cec_repeat_count'],
				'interval' => isset( $_POST['cec_repeat_interval'] ) ? absint( $_POST['cec_repeat_interval'] ) : 1, // phpcs:ignore WordPress.Security.NonceVerification.Missing
			),
			$input['cec_start_date']
		);
		$errors = array_merge( $errors, $repeat_errors );

		// Flyer (optional). Only handled when uploads are turned on in Settings.
		$flyer = null;
		if ( CEC_Flyers::uploads_enabled() && CEC_Flyers::file_was_sent() ) {
			if ( ! empty( $errors ) ) {
				// Browsers can't keep a chosen file across a reload, so say so.
				$errors[] = __( 'Please choose your flyer again before resubmitting.', 'lai-events-calendar' );
			} else {
				$flyer = CEC_Flyers::prepare_upload();
				if ( ! empty( $flyer['error'] ) ) {
					$errors[] = $flyer['error'];
					$flyer    = null;
				}
			}
		}

		if ( empty( $errors ) && self::over_limit() ) {
			if ( $flyer ) {
				CEC_Flyers::discard_prepared( $flyer );
				$flyer = null;
			}
			/* translators: %s: the office phone number. */
			$errors[] = sprintf( __( 'Several events have come from this connection in the last hour. Please try again in an hour, or call the LAI office at %s.', 'lai-events-calendar' ), '(740) 653-4869' );
		}

		if ( ! empty( $errors ) ) {
			$token = wp_generate_password( 12, false );
			set_transient(
				'cec_form_' . $token,
				array(
					'errors' => $errors,
					'input'  => $input,
				),
				15 * MINUTE_IN_SECONDS
			);
			wp_safe_redirect( add_query_arg( 'cec_form', $token, $redirect ) );
			exit;
		}

		// 6. Create the pending event.
		$post_id = wp_insert_post(
			array(
				'post_type'    => CEC_POST_TYPE,
				'post_title'   => $input['cec_title'],
				'post_content' => $input['cec_description'],
				'post_status'  => CEC_STATUS_PENDING,
				'post_author'  => is_user_logged_in() ? get_current_user_id() : 0,
			),
			true
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			if ( $flyer ) {
				CEC_Flyers::discard_prepared( $flyer );
			}
			wp_die( esc_html__( 'Sorry, something went wrong saving your event. Please try again.', 'lai-events-calendar' ) );
		}

		if ( $flyer ) {
			CEC_Flyers::attach_pending( $post_id, $flyer, $input['cec_flyer_alt'] );
		}
		CEC_Recurrence::save_rule( $post_id, $repeat_rule );

		// 7. Save meta.
		update_post_meta( $post_id, '_cec_start_date', $input['cec_start_date'] );
		update_post_meta( $post_id, '_cec_start_time', $input['cec_start_time'] );
		update_post_meta( $post_id, '_cec_end_date', $input['cec_end_date'] );
		update_post_meta( $post_id, '_cec_end_time', $input['cec_end_time'] );
		update_post_meta( $post_id, '_cec_all_day', $input['cec_all_day'] );
		update_post_meta( $post_id, '_cec_location_name', $input['cec_location_name'] );
		update_post_meta( $post_id, '_cec_address', $input['cec_address'] );
		update_post_meta( $post_id, '_cec_event_url', $input['cec_event_url'] );
		CEC_Attendance::save( $post_id, $input['cec_attendance'], $input['cec_join_url'] );
		update_post_meta( $post_id, '_cec_organizer_name', $input['cec_organizer_name'] );
		update_post_meta( $post_id, '_cec_organizer_email', $input['cec_organizer_email'] );
		update_post_meta( $post_id, '_cec_submitter_confirmed', current_time( 'mysql' ) );
		update_post_meta( $post_id, '_cec_submitter_ip', self::hashed_ip() );

		if ( $input['cec_category'] > 0 ) {
			wp_set_object_terms( $post_id, array( $input['cec_category'] ), CEC_TAXONOMY );
		}

		// 8. Notify the review contact.
		CEC_Emails::notify_admin_new_submission( $post_id );

		// 9. Redirect back with success.
		wp_safe_redirect( add_query_arg( 'cec_submitted', '1', remove_query_arg( array( 'cec_form', 'cec_error' ), $redirect ) ) );
		exit;
	}

	/**
	 * A privacy-friendly hashed IP for light abuse tracing (no raw IP stored).
	 *
	 * @return string
	 */
	private static function hashed_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return $ip ? substr( wp_hash( $ip ), 0, 12 ) : '';
	}
}

/**
 * Best-effort current URL for the redirect-back target.
 *
 * @return string
 */
function cec_current_url() {
	global $wp;
	if ( isset( $wp->request ) ) {
		return home_url( add_query_arg( array(), $wp->request ) );
	}
	return home_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
}
