<?php
/**
 * Email notifications: new submission (to admin), approved / declined (to organizer).
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Emails.
 */
class CEC_Emails {

	/**
	 * Common headers (HTML email).
	 *
	 * @return array
	 */
	private static function headers() {
		return array( 'Content-Type: text/html; charset=UTF-8' );
	}

	/**
	 * Event name for a subject line, which is plain text ("&", not "&amp;").
	 *
	 * @param int $post_id Event ID.
	 * @return string
	 */
	private static function plain_title( $post_id ) {
		return html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );
	}

	/** Most addresses accepted in "Review notification email". */
	const MAX_RECIPIENTS = 10;

	/**
	 * Turn a typed list of addresses into clean, unique, valid addresses.
	 * Commas, semicolons, spaces and new lines all separate addresses.
	 *
	 * @param string $raw Typed list.
	 * @return string[]
	 */
	public static function parse_recipients( $raw ) {
		$out = array();
		foreach ( preg_split( '/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY ) as $part ) {
			$email = sanitize_email( $part );
			if ( '' === $email || ! is_email( $email ) ) {
				continue;
			}
			$out[ strtolower( $email ) ] = $email;
			if ( count( $out ) >= self::MAX_RECIPIENTS ) {
				break;
			}
		}
		return array_values( $out );
	}

	/**
	 * Who gets the new-submission alert (1.10.1: one or more addresses).
	 * Falls back to the office email when nothing valid is set.
	 *
	 * @return string[]
	 */
	public static function review_recipients() {
		$list = self::parse_recipients( cec_get_setting( 'notify_email', '' ) );
		if ( empty( $list ) ) {
			$list = self::parse_recipients( CEC_DEFAULT_NOTIFY );
		}
		return $list;
	}

	/**
	 * Is this an LAI service address (same domain as the site, e.g. @lancasterareaintergroup.org)?
	 * Personal addresses are never given to submitters (Tradition Twelve).
	 * Filter: cec_service_email_domains (array of domains).
	 *
	 * @param string $email Address.
	 * @return bool
	 */
	public static function is_service_address( $email ) {
		$host    = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host    = preg_replace( '/^www\./', '', $host );
		$domains = (array) apply_filters( 'cec_service_email_domains', array( $host ) );
		$email   = strtolower( trim( (string) $email ) );
		foreach ( $domains as $domain ) {
			$domain = strtolower( trim( (string) $domain ) );
			if ( '' !== $domain && substr( $email, -strlen( '@' . $domain ) ) === '@' . $domain ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Where an organizer's reply should go (1.10.2), set in LAI Events > Settings:
	 * - "reviewer" (default): the trusted servant who approved or declined the
	 *   event, by their WordPress account email, if it is a service address;
	 * - "custom": the addresses typed in Settings.
	 * Falls back to the review notification addresses.
	 *
	 * @param int $post_id Event ID.
	 * @return string[]
	 */
	public static function organizer_reply_to( $post_id ) {
		if ( 'custom' === cec_get_setting( 'organizer_reply_mode', 'reviewer' ) ) {
			$list = self::parse_recipients( cec_get_setting( 'organizer_reply_to', '' ) );
			if ( ! empty( $list ) ) {
				return $list;
			}
		} else {
			$user_id = get_current_user_id();
			if ( ! $user_id ) {
				$user_id = (int) get_post_meta( $post_id, '_cec_moderated_by', true );
			}
			$user = $user_id ? get_userdata( $user_id ) : false;
			if ( $user && is_email( $user->user_email ) && self::is_service_address( $user->user_email ) ) {
				return array( $user->user_email );
			}
		}
		return self::review_recipients();
	}

	/**
	 * Headers for an email to an organizer, with Reply-To.
	 *
	 * @param int $post_id Event ID.
	 * @return array
	 */
	private static function organizer_headers( $post_id ) {
		$headers  = self::headers();
		$reply_to = self::organizer_reply_to( $post_id );
		if ( ! empty( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . implode( ', ', $reply_to );
		}
		return $headers;
	}

	/**
	 * Wrap body text in a very simple, safe HTML shell.
	 *
	 * @param string $title Heading.
	 * @param string $body  Body HTML (already escaped where needed).
	 * @return string
	 */
	private static function wrap( $title, $body ) {
		$site = esc_html( get_bloginfo( 'name' ) );
		ob_start();
		?>
		<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1a1a1a;max-width:600px;margin:0 auto;">
			<h2 style="font-size:18px;margin:0 0 16px;"><?php echo esc_html( $title ); ?></h2>
			<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- body assembled from escaped parts. ?>
			<hr style="border:none;border-top:1px solid #ccc;margin:24px 0;">
			<p style="font-size:12px;color:#555;">
				<?php
				/* translators: %s: site name. */
				echo esc_html( sprintf( __( 'Sent from the events calendar on %s.', 'lai-events-calendar' ), $site ) );
				?>
			</p>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Build a labeled detail block from an event's stored data.
	 *
	 * @param int $post_id Event ID.
	 * @return string
	 */
	private static function detail_block( $post_id ) {
		// How people attend (1.10.1): "In person", "Online only" or "Hybrid", plus the join link.
		$modes = CEC_Attendance::modes();
		$mode  = CEC_Attendance::mode( $post_id );

		$rows = array(
			__( 'Event', 'lai-events-calendar' )         => get_the_title( $post_id ),
			__( 'When', 'lai-events-calendar' )          => CEC_Display::format_event_datetime( $post_id ),
			__( 'How to attend', 'lai-events-calendar' ) => isset( $modes[ $mode ] ) ? $modes[ $mode ] : '',
			__( 'Location', 'lai-events-calendar' )      => get_post_meta( $post_id, '_cec_location_name', true ),
			__( 'Address', 'lai-events-calendar' )       => get_post_meta( $post_id, '_cec_address', true ),
			__( 'Join link', 'lai-events-calendar' )     => CEC_Attendance::join_url( $post_id ),
			__( 'Organizer', 'lai-events-calendar' )     => get_post_meta( $post_id, '_cec_organizer_name', true ),
			__( 'Website', 'lai-events-calendar' )       => get_post_meta( $post_id, '_cec_event_url', true ),
		);

		$html = '<table style="border-collapse:collapse;width:100%;margin:0 0 16px;">';
		foreach ( $rows as $label => $value ) {
			if ( '' === trim( (string) $value ) ) {
				continue;
			}
			$html .= '<tr>';
			$html .= '<td style="padding:6px 10px;border:1px solid #ddd;background:#f5f5f5;font-weight:bold;vertical-align:top;white-space:nowrap;">' . esc_html( $label ) . '</td>';
			$html .= '<td style="padding:6px 10px;border:1px solid #ddd;">' . esc_html( $value ) . '</td>';
			$html .= '</tr>';
		}
		$html .= '</table>';
		return $html;
	}

	/**
	 * Notify the site's review contacts that a new event was submitted.
	 * One email, addressed to everyone in "Review notification email".
	 *
	 * @param int $post_id Event ID.
	 */
	public static function notify_admin_new_submission( $post_id ) {
		$to = self::review_recipients();
		if ( empty( $to ) ) {
			return;
		}

		$edit_link = admin_url( 'admin.php?page=cec-events' ); // 1.10.2: was page=cec-pending, which does not exist.

		$body  = '<p>' . esc_html__( 'A new event has been submitted and is waiting for review.', 'lai-events-calendar' ) . '</p>';
		$body .= self::detail_block( $post_id );
		$body .= '<p><a href="' . esc_url( $edit_link ) . '" style="display:inline-block;background:#1a4d7a;color:#fff;padding:10px 18px;border-radius:4px;text-decoration:none;">' . esc_html__( 'Review pending events', 'lai-events-calendar' ) . '</a></p>';

		$subject = sprintf(
			/* translators: %s: event title. */
			__( '[Events] New submission awaiting review: %s', 'lai-events-calendar' ),
			self::plain_title( $post_id )
		);

		wp_mail( $to, $subject, self::wrap( __( 'New event submitted', 'lai-events-calendar' ), $body ), self::headers() );
	}

	/**
	 * Notify the organizer that their event was approved and published.
	 *
	 * @param int $post_id Event ID.
	 */
	public static function notify_organizer_approved( $post_id ) {
		$to = get_post_meta( $post_id, '_cec_organizer_email', true );
		if ( empty( $to ) || ! is_email( $to ) ) {
			return;
		}

		$permalink = get_permalink( $post_id );

		// 1.10.2: ask the organizer to check the event and reply with any corrections.
		$body  = '<p>' . esc_html__( 'Thank you for sharing your event. It has been approved and is now on the LAI calendar.', 'lai-events-calendar' ) . '</p>';
		$body .= '<p>' . esc_html__( 'Please take a moment to look it over using the button below. If anything isn’t right (the date, time, place, a link or the description), just reply to this email and let us know what to change. A trusted servant will fix it.', 'lai-events-calendar' ) . '</p>';
		$body .= self::detail_block( $post_id );
		if ( $permalink ) {
			$body .= '<p><a href="' . esc_url( $permalink ) . '" style="display:inline-block;background:#1a7a44;color:#fff;padding:10px 18px;border-radius:4px;text-decoration:none;">' . esc_html__( 'View your event', 'lai-events-calendar' ) . '</a></p>';
		}

		$subject = sprintf(
			/* translators: %s: event title. */
			__( 'Your event is on the calendar — please take a look: %s', 'lai-events-calendar' ),
			self::plain_title( $post_id )
		);

		wp_mail( $to, $subject, self::wrap( __( 'Your event is on the calendar', 'lai-events-calendar' ), $body ), self::organizer_headers( $post_id ) );
	}

	/**
	 * Notify the organizer that their event was declined.
	 *
	 * @param int    $post_id Event ID.
	 * @param string $reason  Optional reason to include.
	 */
	public static function notify_organizer_rejected( $post_id, $reason = '' ) {
		$to = get_post_meta( $post_id, '_cec_organizer_email', true );
		if ( empty( $to ) || ! is_email( $to ) ) {
			return;
		}

		$body  = '<p>' . esc_html__( 'Thank you for your submission. After review, this event was not added to the calendar at this time.', 'lai-events-calendar' ) . '</p>';
		$body .= self::detail_block( $post_id );
		if ( '' !== trim( $reason ) ) {
			$body .= '<p><strong>' . esc_html__( 'Note from the reviewer:', 'lai-events-calendar' ) . '</strong><br>' . nl2br( esc_html( $reason ) ) . '</p>';
		}
		$body .= '<p>' . esc_html__( 'If you have questions or would like to resubmit with changes, please reply to this email.', 'lai-events-calendar' ) . '</p>';

		$subject = sprintf(
			/* translators: %s: event title. */
			__( 'About your event submission: %s', 'lai-events-calendar' ),
			self::plain_title( $post_id )
		);

		wp_mail( $to, $subject, self::wrap( __( 'Event submission update', 'lai-events-calendar' ), $body ), self::organizer_headers( $post_id ) );
	}
}
