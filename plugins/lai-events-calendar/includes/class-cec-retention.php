<?php
/**
 * Privacy cleanup (data retention).
 *
 * Organizer contact details are only needed while a submission is being
 * reviewed and for the approve/decline email. After a period the
 * office chooses, this removes them, and can
 * permanently delete declined submissions. Both are OFF until set in
 * LAI Events > Settings (Tradition Twelve).
 *
 * Never touched: events still waiting for review, and the public event
 * details (title, date, place, description, flyer).
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Retention.
 */
class CEC_Retention {

	const CRON_HOOK = 'cec_retention_daily';
	const LAST_RUN  = 'cec_retention_last';
	const BATCH     = 200;

	/** Private fields removed after the contact period. */
	const CONTACT_KEYS = array( '_cec_organizer_name', '_cec_organizer_email', '_cec_submitter_ip' );

	/**
	 * Singleton instance.
	 *
	 * @var CEC_Retention
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return CEC_Retention
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	private function __construct() {
		add_action( 'transition_post_status', array( $this, 'record_decision' ), 10, 3 );
		add_action( self::CRON_HOOK, array( $this, 'run_from_cron' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'admin_post_cec_retention_run', array( $this, 'handle_run_now' ) );
	}

	/**
	 * Choices offered in Settings, in days. 0 = keep (off).
	 *
	 * @return int[]
	 */
	public static function contact_choices() {
		return array( 0, 30, 90, 180, 365, 730 );
	}

	/**
	 * Choices for deleting declined submissions, in days. 0 = keep (off).
	 *
	 * @return int[]
	 */
	public static function declined_choices() {
		return array( 0, 30, 90, 180, 365 );
	}

	/**
	 * Human label for a number of days.
	 *
	 * @param int $days Days.
	 * @return string
	 */
	public static function days_label( $days ) {
		if ( ! $days ) {
			return __( 'Keep (no automatic cleanup)', 'lai-events-calendar' );
		}
		if ( 730 === $days ) {
			return __( '24 months', 'lai-events-calendar' );
		}
		if ( 365 === $days ) {
			return __( '12 months', 'lai-events-calendar' );
		}
		/* translators: %d: number of days. */
		return sprintf( _n( '%d day', '%d days', $days, 'lai-events-calendar' ), $days );
	}

	/**
	 * Configured contact period in days (0 = off).
	 *
	 * @return int
	 */
	public static function contact_days() {
		$d = (int) cec_get_setting( 'retention_contact_days', 0 );
		return in_array( $d, self::contact_choices(), true ) ? $d : 0;
	}

	/**
	 * Configured declined period in days (0 = off).
	 *
	 * @return int
	 */
	public static function declined_days() {
		$d = (int) cec_get_setting( 'retention_declined_days', 0 );
		return in_array( $d, self::declined_choices(), true ) ? $d : 0;
	}

	/**
	 * Keep the daily cleanup scheduled while the plugin is active.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Stop the daily cleanup (plugin deactivation).
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Remember when a submission was approved or declined.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public function record_decision( $new_status, $old_status, $post ) {
		if ( ! isset( $post->post_type ) || CEC_POST_TYPE !== $post->post_type || $new_status === $old_status ) {
			return;
		}
		if ( in_array( $new_status, array( 'publish', CEC_STATUS_REJECTED ), true ) && ! get_post_meta( $post->ID, '_cec_decided_at', true ) ) {
			update_post_meta( $post->ID, '_cec_decided_at', time() );
		}
	}

	/**
	 * When a decision was made (falls back to the last change for older events).
	 *
	 * @param WP_Post $post Event.
	 * @return int Unix time.
	 */
	private static function decided_at( $post ) {
		$t = (int) get_post_meta( $post->ID, '_cec_decided_at', true );
		return $t ? $t : (int) strtotime( $post->post_modified_gmt . ' UTC' );
	}

	/**
	 * Events whose contact details are due for removal.
	 *
	 * @param int $days Contact period.
	 * @return WP_Post[]
	 */
	private static function due_contacts( $days ) {
		if ( ! $days ) {
			return array();
		}
		$posts  = get_posts(
			array(
				'post_type'      => CEC_POST_TYPE,
				'post_status'    => array( 'publish', CEC_STATUS_REJECTED, 'draft', 'private' ),
				'posts_per_page' => self::BATCH * 5,
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array(
						'key'     => '_cec_organizer_email',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_cec_organizer_name',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_cec_submitter_ip',
						'compare' => 'EXISTS',
					),
				),
			)
		);
		$cutoff = time() - $days * DAY_IN_SECONDS;
		$due    = array();
		foreach ( $posts as $p ) {
			// Drafts never had a decision; only clean them if they came from a submission that was decided.
			if ( 'draft' === $p->post_status && ! get_post_meta( $p->ID, '_cec_decided_at', true ) ) {
				continue;
			}
			if ( self::decided_at( $p ) <= $cutoff ) {
				$due[] = $p;
			}
			if ( count( $due ) >= self::BATCH ) {
				break;
			}
		}
		return $due;
	}

	/**
	 * Declined submissions due for permanent deletion.
	 *
	 * @param int $days Declined period.
	 * @return WP_Post[]
	 */
	private static function due_declined( $days ) {
		if ( ! $days ) {
			return array();
		}
		$posts  = get_posts(
			array(
				'post_type'      => CEC_POST_TYPE,
				'post_status'    => CEC_STATUS_REJECTED,
				'posts_per_page' => self::BATCH * 5,
				'no_found_rows'  => true,
			)
		);
		$cutoff = time() - $days * DAY_IN_SECONDS;
		$due    = array();
		foreach ( $posts as $p ) {
			if ( self::decided_at( $p ) <= $cutoff ) {
				$due[] = $p;
			}
			if ( count( $due ) >= self::BATCH ) {
				break;
			}
		}
		return $due;
	}

	/**
	 * What a cleanup would do now (no changes).
	 *
	 * @return array contacts, declined (counts), enabled (bool).
	 */
	public static function preview() {
		$c = self::contact_days();
		$d = self::declined_days();
		return array(
			'enabled'  => (bool) ( $c || $d ),
			'contacts' => count( self::due_contacts( $c ) ),
			'declined' => count( self::due_declined( $d ) ),
		);
	}

	/**
	 * Run the cleanup.
	 *
	 * @param string $by      Who started it: cron, manual or cli.
	 * @param bool   $dry_run Report only.
	 * @return array contacts, declined (counts).
	 */
	public static function run( $by = 'cron', $dry_run = false ) {
		$contacts = self::due_contacts( self::contact_days() );
		$declined = self::due_declined( self::declined_days() );

		if ( ! $dry_run ) {
			$declined_ids = wp_list_pluck( $declined, 'ID' );
			foreach ( $contacts as $p ) {
				if ( in_array( $p->ID, $declined_ids, true ) ) {
					continue; // Being deleted anyway.
				}
				foreach ( self::CONTACT_KEYS as $key ) {
					delete_post_meta( $p->ID, $key );
				}
				update_post_meta( $p->ID, '_cec_contact_removed', time() );
			}
			foreach ( $declined as $p ) {
				wp_delete_post( $p->ID, true ); // Any pending flyer goes too (CEC_Flyers::on_delete).
			}
			// Counts only: never names or emails (Tradition Twelve).
			update_option(
				self::LAST_RUN,
				array(
					'time'     => time(),
					'by'       => $by,
					'contacts' => count( $contacts ) - count( array_intersect( wp_list_pluck( $contacts, 'ID' ), $declined_ids ) ),
					'declined' => count( $declined ),
				),
				false
			);
		}

		return array(
			'contacts' => count( $contacts ),
			'declined' => count( $declined ),
		);
	}

	/**
	 * Daily scheduled run (does nothing while both settings are off).
	 */
	public function run_from_cron() {
		if ( self::contact_days() || self::declined_days() ) {
			self::run( 'cron' );
		}
	}

	/**
	 * "Run cleanup now" button.
	 */
	public function handle_run_now() {
		check_admin_referer( 'cec_retention_run', 'cec_retention_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'lai-events-calendar' ), 403 );
		}
		$r    = self::run( 'manual' );
		$back = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=cec-settings' );
		wp_safe_redirect( add_query_arg( array( 'cec_cleaned' => $r['contacts'] . '-' . $r['declined'] ), $back ) );
		exit;
	}

	/**
	 * Settings rows (inside the main settings table).
	 *
	 * @param array $s Current settings.
	 */
	public static function render_settings_rows( $s ) {
		$c = isset( $s['retention_contact_days'] ) ? (int) $s['retention_contact_days'] : 0;
		$d = isset( $s['retention_declined_days'] ) ? (int) $s['retention_declined_days'] : 0;
		?>
		<tr>
			<th scope="row"><label for="cec_retention_contact_days"><?php esc_html_e( 'Remove organizer contact details', 'lai-events-calendar' ); ?></label></th>
			<td>
				<select id="cec_retention_contact_days" name="cec_settings[retention_contact_days]">
					<?php foreach ( self::contact_choices() as $n ) : ?>
						<option value="<?php echo (int) $n; ?>" <?php selected( $c, $n ); ?>><?php echo esc_html( $n ? sprintf( /* translators: %s: period. */ __( '%s after the event is approved or declined', 'lai-events-calendar' ), self::days_label( $n ) ) : self::days_label( 0 ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Removes the organizer’s name, email address and spam-check code from the event. The public event details stay. Events waiting for review are never touched.', 'lai-events-calendar' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="cec_retention_declined_days"><?php esc_html_e( 'Delete declined submissions', 'lai-events-calendar' ); ?></label></th>
			<td>
				<select id="cec_retention_declined_days" name="cec_settings[retention_declined_days]">
					<?php foreach ( self::declined_choices() as $n ) : ?>
						<option value="<?php echo (int) $n; ?>" <?php selected( $d, $n ); ?>><?php echo esc_html( $n ? sprintf( /* translators: %s: period. */ __( '%s after they are declined', 'lai-events-calendar' ), self::days_label( $n ) ) : self::days_label( 0 ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Permanently deletes declined submissions, including any flyer.', 'lai-events-calendar' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Status panel with preview and "Run cleanup now" (below the settings form).
	 */
	public static function render_panel() {
		$p    = self::preview();
		$last = get_option( self::LAST_RUN );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$done = isset( $_GET['cec_cleaned'] ) ? array_map( 'absint', explode( '-', sanitize_text_field( wp_unslash( $_GET['cec_cleaned'] ) ) ) ) : null;
		?>
		<div class="cec-retention-panel">
			<h2><?php esc_html_e( 'Privacy cleanup', 'lai-events-calendar' ); ?></h2>
			<?php if ( $done && 2 === count( $done ) ) : ?>
				<div class="notice notice-success inline"><p>
					<?php
					/* translators: 1: events cleaned, 2: declined deleted. */
					echo esc_html( sprintf( __( 'Cleanup finished: contact details removed from %1$d events; %2$d declined submissions deleted.', 'lai-events-calendar' ), $done[0], $done[1] ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php if ( ! $p['enabled'] ) : ?>
				<p><?php esc_html_e( 'Off. Choose time periods above to turn it on; it then runs once a day.', 'lai-events-calendar' ); ?></p>
			<?php else : ?>
				<p>
					<?php
					/* translators: 1: events, 2: declined submissions. */
					echo esc_html( sprintf( __( 'Due now: contact details on %1$d events, and %2$d declined submissions to delete.', 'lai-events-calendar' ), $p['contacts'], $p['declined'] ) );
					?>
				</p>
				<?php if ( $p['contacts'] || $p['declined'] ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'cec_retention_run', 'cec_retention_nonce' ); ?>
						<input type="hidden" name="action" value="cec_retention_run">
						<button type="submit" class="button"><?php esc_html_e( 'Run cleanup now', 'lai-events-calendar' ); ?></button>
					</form>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( is_array( $last ) && ! empty( $last['time'] ) ) : ?>
				<p class="description">
					<?php
					/* translators: 1: date/time, 2: events, 3: declined. */
					echo esc_html( sprintf( __( 'Last run %1$s: contact details removed from %2$d events; %3$d declined submissions deleted.', 'lai-events-calendar' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last['time'] ), $last['contacts'], $last['declined'] ) );
					?>
				</p>
			<?php endif; ?>
			<?php if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) : ?>
				<p class="description"><?php esc_html_e( 'Note: WordPress’s built-in scheduler is turned off on this site, so the daily cleanup only runs if the host runs WordPress cron (or use “Run cleanup now”).', 'lai-events-calendar' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
