<?php
/**
 * Event flyers: optional upload on the public form, a private holding area
 * until the event is approved, cleanup on decline or delete, and the
 * [cec_flyer_carousel] shortcode.
 *
 * Privacy (Tradition Twelve):
 * - Photos are re-saved on upload, which removes hidden location/camera data.
 * - Pending flyers are stored under a random name in a private folder and are
 *   only viewable by reviewers until the event is approved.
 * - The published file is renamed after the event, never the uploader's
 *   original file name (which can contain a person's name).
 *
 * @package LAI_Events_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CEC_Flyers.
 */
class CEC_Flyers {

	/** Largest accepted file, in bytes (5 MB). */
	const MAX_BYTES = 5242880;

	/** Largest accepted image, in pixels (about 4000 x 4000). */
	const MAX_PIXELS = 16000000;

	/** Longest side of a re-saved image. Bigger images are scaled down. */
	const MAX_SIDE = 2400;

	/** Private folder (inside uploads) for flyers waiting for review. */
	const PRIVATE_DIR = 'cec-private';

	/** The only names this plugin gives flyers in the private folder (see random_name()). */
	const FLYER_NAME = '/^flyer-[0-9a-f]{32}\.(?:jpg|png|webp|pdf)$/';


	/**
	 * Singleton instance.
	 *
	 * @var CEC_Flyers
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return CEC_Flyers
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
		add_shortcode( 'cec_flyer_carousel', array( $this, 'render_carousel' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );

		// Runs before Google sync (priority 10) so the flyer link goes to Google too.
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 5, 3 );
		add_action( 'before_delete_post', array( $this, 'on_delete' ) );

		// Reviewer tools.
		add_action( 'admin_post_cec_flyer_preview', array( $this, 'handle_preview' ) );
		add_action( 'admin_post_cec_flyer_remove', array( $this, 'handle_remove' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		// Before Google sync on save (priority 20), so a removed flyer leaves Google too.
		add_action( 'save_post_' . CEC_POST_TYPE, array( $this, 'save_meta_box' ), 15, 2 );
	}

	/**
	 * Are public flyer uploads turned on? (Settings.)
	 *
	 * @return bool
	 */
	public static function uploads_enabled() {
		return (bool) cec_get_setting( 'flyer_uploads', 0 );
	}

	/**
	 * File types we accept, keyed the way WordPress expects.
	 *
	 * @return array
	 */
	public static function allowed_mimes() {
		return array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'webp'         => 'image/webp',
			'pdf'          => 'application/pdf',
		);
	}

	/**
	 * Register front-end assets.
	 */
	public function register_assets() {
		wp_register_script( 'cec-carousel', CEC_PLUGIN_URL . 'assets/js/carousel.js', array(), CEC_VERSION, true );
	}

	// -------------------------------------------------------------------------
	// Upload handling (called from CEC_Submission).
	// -------------------------------------------------------------------------

	/**
	 * Was a flyer chosen on the form?
	 *
	 * @return bool
	 */
	public static function file_was_sent() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by the caller.
		return isset( $_FILES['cec_flyer'] ) && isset( $_FILES['cec_flyer']['error'] ) && UPLOAD_ERR_NO_FILE !== (int) $_FILES['cec_flyer']['error'];
	}

	/**
	 * Check the uploaded flyer and, if it's acceptable, clean it and move it into
	 * the private folder. Call this before the event is created.
	 *
	 * @return array{path?:string,mime?:string,error?:string}
	 */
	public static function prepare_upload() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by caller; file data validated below.
		$file = isset( $_FILES['cec_flyer'] ) ? $_FILES['cec_flyer'] : null;
		if ( ! $file ) {
			return array( 'error' => __( 'The flyer did not upload. Please try again.', 'lai-events-calendar' ) );
		}

		$err = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_INI_SIZE === $err || UPLOAD_ERR_FORM_SIZE === $err ) {
			return array( 'error' => self::too_big_message() );
		}
		if ( UPLOAD_ERR_OK !== $err || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return array( 'error' => __( 'The flyer did not upload. Please try again.', 'lai-events-calendar' ) );
		}

		$tmp  = $file['tmp_name'];
		$name = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : 'flyer';
		$size = filesize( $tmp );

		if ( ! $size ) {
			return array( 'error' => __( 'The flyer file looks empty. Please choose it again.', 'lai-events-calendar' ) );
		}
		if ( $size > self::MAX_BYTES ) {
			return array( 'error' => self::too_big_message() );
		}

		// Check the real file contents, not just the name.
		$check = wp_check_filetype_and_ext( $tmp, $name, self::allowed_mimes() );
		$mime  = isset( $check['type'] ) ? $check['type'] : '';
		if ( ! $mime || ! in_array( $mime, self::allowed_mimes(), true ) ) {
			return array( 'error' => self::wrong_type_message() );
		}

		$dir = self::private_dir();
		if ( ! $dir ) {
			return array( 'error' => __( 'Sorry, the flyer could not be saved. Please try again later, or submit without a flyer.', 'lai-events-calendar' ) );
		}

		$save_failed = array( 'error' => __( 'Sorry, the flyer could not be saved. Please try again later, or submit without a flyer.', 'lai-events-calendar' ) );

		if ( 'application/pdf' === $mime ) {
			// A real PDF starts with "%PDF-". $tmp is PHP's own upload file (is_uploaded_file() above).
			$head = (string) file_get_contents( $tmp, false, null, 0, 5 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( '%PDF-' !== $head ) {
				return array( 'error' => self::wrong_type_message() );
			}
			$dest = $dir . '/' . self::random_name( 'pdf' );
			if ( ! self::is_private_path( $dest ) ) {
				return $save_failed;
			}
			if ( ! @move_uploaded_file( $tmp, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return array( 'error' => __( 'Sorry, the flyer could not be saved. Please try again later, or submit without a flyer.', 'lai-events-calendar' ) );
			}
			return array(
				'path' => $dest,
				'mime' => $mime,
			);
		}

		// Images: confirm it really is one, and that it isn't enormous.
		$info = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $info || empty( $info[0] ) || empty( $info[1] ) || $info['mime'] !== $mime ) {
			return array( 'error' => self::wrong_type_message() );
		}
		if ( ( (int) $info[0] * (int) $info[1] ) > self::MAX_PIXELS ) {
			return array( 'error' => __( 'That picture is very large. Please save a smaller copy (under 4000 × 4000 pixels) and try again.', 'lai-events-calendar' ) );
		}

		$ext  = 'image/png' === $mime ? 'png' : ( 'image/webp' === $mime ? 'webp' : 'jpg' );
		$dest = $dir . '/' . self::random_name( $ext );
		if ( ! self::is_private_path( $dest ) ) {
			return $save_failed;
		}

		// Re-save the picture. This drops hidden data such as GPS location.
		$out_mime = self::reencode_image( $tmp, $mime, $dest );
		if ( ! $out_mime ) {
			return array( 'error' => __( 'Sorry, we couldn’t read that picture. Please try saving it as a JPG or PNG.', 'lai-events-calendar' ) );
		}
		if ( $out_mime !== $mime ) {
			// Fallback changed the format (e.g. WebP saved as PNG): fix the extension.
			$new_ext  = 'image/png' === $out_mime ? 'png' : 'jpg';
			$new_dest = preg_replace( '/\.[a-z]+$/', '.' . $new_ext, $dest );
			if ( ! self::is_private_path( $new_dest ) || ! rename( $dest, $new_dest ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
				wp_delete_file( $dest );
				return $save_failed;
			}
			$dest = $new_dest;
		}

		return array(
			'path' => $dest,
			'mime' => $out_mime,
		);
	}

	/**
	 * Link a prepared flyer to a newly created (pending) event.
	 *
	 * @param int    $post_id  Event ID.
	 * @param array  $prepared Result of prepare_upload().
	 * @param string $alt      Optional text description of the flyer.
	 */
	public static function attach_pending( $post_id, $prepared, $alt = '' ) {
		update_post_meta( $post_id, '_cec_flyer_pending', basename( $prepared['path'] ) );
		update_post_meta( $post_id, '_cec_flyer_pending_mime', $prepared['mime'] );
		if ( '' !== $alt ) {
			update_post_meta( $post_id, '_cec_flyer_alt', $alt );
		}
	}

	/**
	 * Delete a prepared file that never got attached (e.g. saving the event failed).
	 *
	 * @param array $prepared Result of prepare_upload().
	 */
	public static function discard_prepared( $prepared ) {
		if ( ! empty( $prepared['path'] ) && self::is_private_path( $prepared['path'] ) && is_file( $prepared['path'] ) ) {
			wp_delete_file( $prepared['path'] );
		}
	}

	/**
	 * Re-encode an image so no hidden metadata survives.
	 *
	 * @param string $src  Source path.
	 * @param string $mime Source MIME type.
	 * @param string $dest Destination path.
	 * @return string|false MIME type actually written, or false on failure.
	 */
	private static function reencode_image( $src, $mime, $dest ) {
		// Preferred: GD. Re-encoding with GD never copies EXIF/XMP/IPTC data.
		$can_write = ( 'image/jpeg' === $mime && function_exists( 'imagejpeg' ) )
			|| ( 'image/png' === $mime && function_exists( 'imagepng' ) )
			|| ( 'image/webp' === $mime && function_exists( 'imagewebp' ) );

		if ( function_exists( 'imagecreatefromstring' ) && $can_write ) {
			// $src is PHP's own upload file, checked with is_uploaded_file() by the caller.
			$data = file_get_contents( $src ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$im   = $data ? @imagecreatefromstring( $data ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( $im ) {
				// Phone photos are often stored sideways with a "rotate me" tag.
				// That tag is about to be removed, so apply it now.
				if ( 'image/jpeg' === $mime && function_exists( 'exif_read_data' ) ) {
					$exif = @exif_read_data( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$o    = isset( $exif['Orientation'] ) ? (int) $exif['Orientation'] : 1;
					if ( 3 === $o ) {
						$im = imagerotate( $im, 180, 0 );
					} elseif ( 6 === $o ) {
						$im = imagerotate( $im, -90, 0 );
					} elseif ( 8 === $o ) {
						$im = imagerotate( $im, 90, 0 );
					}
				}

				$w = imagesx( $im );
				$h = imagesy( $im );
				if ( max( $w, $h ) > self::MAX_SIDE ) {
					$scale  = self::MAX_SIDE / max( $w, $h );
					$scaled = imagescale( $im, (int) round( $w * $scale ), (int) round( $h * $scale ) );
					if ( $scaled ) {
						imagedestroy( $im );
						$im = $scaled;
					}
				}

				$ok = false;
				if ( 'image/jpeg' === $mime ) {
					$ok = imagejpeg( $im, $dest, 85 );
				} elseif ( 'image/png' === $mime ) {
					imagealphablending( $im, false );
					imagesavealpha( $im, true );
					$ok = imagepng( $im, $dest, 6 );
				} else {
					imagealphablending( $im, false );
					imagesavealpha( $im, true );
					$ok = imagewebp( $im, $dest, 85 );
				}
				imagedestroy( $im );
				if ( $ok && filesize( $dest ) ) {
					return $mime;
				}
			}
		}

		// Fallback: WordPress's image editor (Imagick on some hosts). Scaling
		// strips metadata there too; a small image is re-saved as-is.
		$editor = wp_get_image_editor( $src );
		if ( is_wp_error( $editor ) ) {
			return false;
		}
		if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
			$editor->maybe_exif_rotate();
		}
		$editor->resize( self::MAX_SIDE, self::MAX_SIDE, false );
		$out_mime = in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) && $editor->supports_mime_type( $mime ) ? $mime : 'image/png';
		$saved    = $editor->save( $dest, $out_mime );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
			return false;
		}
		if ( $saved['path'] !== $dest ) {
			// The editor may change the extension; both names must stay in the private folder.
			if ( ! self::is_private_path( $saved['path'] ) || ! self::is_private_path( $dest ) ) {
				return false;
			}
			if ( ! rename( $saved['path'], $dest ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
				wp_delete_file( $saved['path'] );
				return false;
			}
		}
		return $out_mime;
	}

	/**
	 * The private holding folder, created on first use.
	 *
	 * @return string|false Absolute path, or false if it can't be created.
	 */
	public static function private_dir() {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return false;
		}
		$dir = trailingslashit( $uploads['basedir'] ) . self::PRIVATE_DIR;
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		// Block direct web access (Apache). File names are also random, so they
		// can't be guessed on servers that ignore .htaccess.
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "# LAI Events Calendar: flyers waiting for review.\nRequire all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $dir;
	}

	/**
	 * A long random file name that can't be guessed.
	 *
	 * @param string $ext Extension.
	 * @return string
	 */
	private static function random_name( $ext ) {
		return 'flyer-' . bin2hex( random_bytes( 16 ) ) . '.' . $ext;
	}

	/**
	 * Is this path a file directly inside the private folder, with a name this
	 * plugin made?
	 *
	 * Every path in the private folder is built from private_dir() and a random
	 * name, never from what a visitor sent. This check makes sure of that before
	 * any file there is read, moved, copied or deleted: the name must match the
	 * pattern (so no "..", no slashes, no ".htaccess" or "index.php"), the real
	 * folder must be the private folder, and an existing entry must be a plain
	 * file, not a link to somewhere else. (Aikido scan, 12/11/2026.)
	 *
	 * @param string $path    Absolute path. The file need not exist yet.
	 * @param string $pattern Allowed file names (regular expression). Default: flyer names.
	 * @return bool
	 */
	public static function is_private_path( $path, $pattern = self::FLYER_NAME ) {
		if ( ! is_string( $path ) || '' === $path || false !== strpos( $path, "\0" ) ) {
			return false;
		}
		$name = substr( $path, strrpos( $path, '/' ) + 1 );
		if ( ! preg_match( $pattern, $name ) ) {
			return false;
		}
		$dir = self::private_dir();
		if ( ! $dir ) {
			return false;
		}
		$real_dir    = realpath( $dir );
		$real_parent = realpath( dirname( $path ) );
		if ( ! $real_dir || $real_parent !== $real_dir ) {
			return false;
		}
		if ( is_link( $path ) || ( file_exists( $path ) && ! is_file( $path ) ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Full path of an event's pending flyer, if it exists.
	 *
	 * @param int $post_id Event ID.
	 * @return string Empty string if none.
	 */
	public static function pending_path( $post_id ) {
		$name = get_post_meta( $post_id, '_cec_flyer_pending', true );
		if ( ! is_string( $name ) || ! preg_match( self::FLYER_NAME, $name ) ) {
			return '';
		}
		$dir = self::private_dir();
		if ( ! $dir ) {
			return '';
		}
		$path = $dir . '/' . $name;
		return ( self::is_private_path( $path ) && is_file( $path ) ) ? $path : '';
	}

	/**
	 * Message for files over the size limit.
	 *
	 * @return string
	 */
	public static function too_big_message() {
		return __( 'The flyer is larger than 5 MB. Please save a smaller copy and try again.', 'lai-events-calendar' );
	}

	/**
	 * Message for unsupported file types.
	 *
	 * @return string
	 */
	private static function wrong_type_message() {
		return __( 'The flyer needs to be a JPG, PNG, WebP or PDF file.', 'lai-events-calendar' );
	}

	// -------------------------------------------------------------------------
	// Approval, decline, delete.
	// -------------------------------------------------------------------------

	/**
	 * Publish the flyer when the event is approved; discard it when declined or trashed.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public function on_transition( $new_status, $old_status, $post ) {
		if ( ! isset( $post->post_type ) || CEC_POST_TYPE !== $post->post_type ) {
			return;
		}
		if ( 'publish' === $new_status ) {
			self::publish_pending( $post->ID );
		} elseif ( in_array( $new_status, array( CEC_STATUS_REJECTED, 'trash' ), true ) ) {
			self::discard_pending( $post->ID );
		}
	}

	/**
	 * Move a pending flyer into the Media Library and link it to the event.
	 *
	 * @param int $post_id Event ID.
	 * @return int Attachment ID, or 0.
	 */
	public static function publish_pending( $post_id ) {
		$path = self::pending_path( $post_id );
		if ( ! $path ) {
			return 0;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Work on a copy so the original stays put if anything goes wrong.
		$tmp = wp_tempnam( basename( $path ) );
		if ( ! $tmp || ! copy( $path, $tmp ) ) {
			return 0;
		}

		$ext   = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$title = get_the_title( $post_id );
		$file  = array(
			// Named after the event, never the uploader's file name.
			'name'     => sanitize_file_name( sanitize_title( $title ) . '-flyer.' . $ext ),
			'tmp_name' => $tmp,
		);

		/* translators: %s: event name. */
		$att_title = sprintf( __( 'Flyer: %s', 'lai-events-calendar' ), $title );
		$att_id    = media_handle_sideload( $file, $post_id, $att_title );

		if ( is_wp_error( $att_id ) ) {
			wp_delete_file( $tmp );
			update_post_meta( $post_id, '_cec_flyer_error', $att_id->get_error_message() );
			return 0;
		}

		$alt = get_post_meta( $post_id, '_cec_flyer_alt', true );
		if ( ! $alt ) {
			/* translators: %s: event name. */
			$alt = sprintf( __( 'Flyer for %s', 'lai-events-calendar' ), $title );
		}
		update_post_meta( $att_id, '_wp_attachment_image_alt', $alt );
		update_post_meta( $post_id, '_cec_flyer_id', $att_id );
		delete_post_meta( $post_id, '_cec_flyer_error' );

		if ( wp_attachment_is_image( $att_id ) && ! has_post_thumbnail( $post_id ) ) {
			set_post_thumbnail( $post_id, $att_id );
		}

		self::discard_pending( $post_id );
		return $att_id;
	}

	/**
	 * Delete a pending flyer and its notes.
	 *
	 * @param int $post_id Event ID.
	 */
	public static function discard_pending( $post_id ) {
		$path = self::pending_path( $post_id );
		if ( $path ) {
			wp_delete_file( $path );
		}
		delete_post_meta( $post_id, '_cec_flyer_pending' );
		delete_post_meta( $post_id, '_cec_flyer_pending_mime' );
	}

	/**
	 * Remove a published flyer from an event (and the Media Library).
	 *
	 * @param int $post_id Event ID.
	 */
	public static function remove_published( $post_id ) {
		$att_id = (int) get_post_meta( $post_id, '_cec_flyer_id', true );
		if ( $att_id ) {
			if ( (int) get_post_thumbnail_id( $post_id ) === $att_id ) {
				delete_post_thumbnail( $post_id );
			}
			// Only delete the file if it belongs to this event.
			if ( (int) wp_get_post_parent_id( $att_id ) === (int) $post_id ) {
				wp_delete_attachment( $att_id, true );
			}
		}
		delete_post_meta( $post_id, '_cec_flyer_id' );
	}

	/**
	 * Clean up when an event is permanently deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public function on_delete( $post_id ) {
		if ( CEC_POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		self::discard_pending( $post_id );
		self::remove_published( $post_id );
	}

	// -------------------------------------------------------------------------
	// Reviewer tools.
	// -------------------------------------------------------------------------

	/**
	 * Admin-only link that shows a pending flyer.
	 *
	 * @param int $post_id Event ID.
	 * @return string
	 */
	public static function preview_url( $post_id ) {
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=cec_flyer_preview&post_id=' . (int) $post_id ),
			'cec_flyer_preview_' . (int) $post_id
		);
	}

	/**
	 * Stream a pending flyer to a reviewer.
	 */
	public function handle_preview() {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		check_admin_referer( 'cec_flyer_preview_' . $post_id );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'lai-events-calendar' ), 403 );
		}
		$path = self::pending_path( $post_id );
		if ( ! $path ) {
			wp_die( esc_html__( 'This flyer is no longer waiting for review.', 'lai-events-calendar' ), 404 );
		}
		$mime = get_post_meta( $post_id, '_cec_flyer_pending_mime', true );
		if ( ! in_array( $mime, self::allowed_mimes(), true ) ) {
			wp_die( esc_html__( 'Unsupported file.', 'lai-events-calendar' ), 415 );
		}
		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Content-Disposition: inline; filename="flyer-preview.' . pathinfo( $path, PATHINFO_EXTENSION ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox" );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * "Remove flyer" button on the review queue.
	 */
	public function handle_remove() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		check_admin_referer( 'cec_flyer_remove_' . $post_id, 'cec_flyer_nonce' );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'lai-events-calendar' ), 403 );
		}
		self::discard_pending( $post_id );
		self::remove_published( $post_id );
		$back = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=cec-events' );
		wp_safe_redirect( add_query_arg( 'cec_notice', 'flyer_removed', $back ) );
		exit;
	}

	/**
	 * The reviewer reminder shown next to every flyer.
	 *
	 * @return string
	 */
	public static function review_reminder() {
		return __( 'Before approving, check the flyer for full last names, personal phone numbers or email addresses, and outside logos, sponsors or anything that reads as promotion (Traditions Six and Twelve). If something needs fixing, remove the flyer and let the organizer know.', 'lai-events-calendar' );
	}

	/**
	 * Flyer block for the review queue card.
	 *
	 * @param int $post_id Event ID.
	 */
	public static function render_queue_flyer( $post_id ) {
		$path = self::pending_path( $post_id );
		if ( ! $path ) {
			return;
		}
		$mime = get_post_meta( $post_id, '_cec_flyer_pending_mime', true );
		$url  = self::preview_url( $post_id );
		$alt  = get_post_meta( $post_id, '_cec_flyer_alt', true );
		?>
		<div class="cec-card-flyer">
			<span class="cec-lbl"><?php esc_html_e( 'Flyer', 'lai-events-calendar' ); ?></span>
			<?php if ( 'application/pdf' === $mime ) : ?>
				<p><a class="button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-media-document" aria-hidden="true"></span> <?php esc_html_e( 'Open PDF flyer', 'lai-events-calendar' ); ?></a></p>
				<p class="description"><?php esc_html_e( 'PDF files can also carry the author’s name in their file details. If that’s a concern, ask the organizer for a picture (JPG or PNG) instead.', 'lai-events-calendar' ); ?></p>
			<?php else : ?>
				<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener">
					<img src="<?php echo esc_url( $url ); ?>" alt="<?php echo esc_attr( $alt ? $alt : __( 'Submitted flyer', 'lai-events-calendar' ) ); ?>" class="cec-card-flyer-img">
				</a>
			<?php endif; ?>
			<?php if ( $alt ) : ?>
				<p class="description"><?php echo esc_html( sprintf( /* translators: %s: alt text. */ __( 'Description for screen readers: %s', 'lai-events-calendar' ), $alt ) ); ?></p>
			<?php endif; ?>
			<p class="cec-flyer-reminder"><span class="dashicons dashicons-visibility" aria-hidden="true"></span> <?php echo esc_html( self::review_reminder() ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cec-inline-form">
				<?php wp_nonce_field( 'cec_flyer_remove_' . $post_id, 'cec_flyer_nonce' ); ?>
				<input type="hidden" name="action" value="cec_flyer_remove">
				<input type="hidden" name="post_id" value="<?php echo (int) $post_id; ?>">
				<button type="submit" class="button-link cec-flyer-remove"><?php esc_html_e( 'Remove flyer (keep the event)', 'lai-events-calendar' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * Flyer box in the event editor sidebar.
	 */
	public function add_meta_box() {
		add_meta_box( 'cec_event_flyer', __( 'Event flyer', 'lai-events-calendar' ), array( $this, 'render_meta_box' ), CEC_POST_TYPE, 'side', 'default' );
	}

	/**
	 * Render the editor flyer box.
	 *
	 * @param WP_Post $post Event.
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'cec_flyer_box_' . $post->ID, 'cec_flyer_box_nonce' );
		$pending = self::pending_path( $post->ID );
		$att_id  = (int) get_post_meta( $post->ID, '_cec_flyer_id', true );
		$error   = get_post_meta( $post->ID, '_cec_flyer_error', true );

		if ( $error ) {
			echo '<p class="cec-flyer-error">' . esc_html( sprintf( /* translators: %s: error. */ __( 'The flyer could not be published: %s', 'lai-events-calendar' ), $error ) ) . '</p>';
		}

		if ( $pending ) {
			$mime = get_post_meta( $post->ID, '_cec_flyer_pending_mime', true );
			$url  = self::preview_url( $post->ID );
			echo '<p><strong>' . esc_html__( 'Waiting for review', 'lai-events-calendar' ) . '</strong> — ' . esc_html__( 'it will be published when the event is approved.', 'lai-events-calendar' ) . '</p>';
			if ( 'application/pdf' === $mime ) {
				echo '<p><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open PDF flyer', 'lai-events-calendar' ) . '</a></p>';
			} else {
				echo '<p><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $url ) . '" alt="' . esc_attr__( 'Submitted flyer', 'lai-events-calendar' ) . '" style="max-width:100%;height:auto;border:1px solid #c3c4c7;"></a></p>';
			}
			echo '<p class="description">' . esc_html( self::review_reminder() ) . '</p>';
		} elseif ( $att_id && get_post( $att_id ) ) {
			$url = wp_get_attachment_url( $att_id );
			if ( wp_attachment_is_image( $att_id ) ) {
				echo '<p>' . wp_get_attachment_image( $att_id, 'medium', false, array( 'style' => 'max-width:100%;height:auto;' ) ) . '</p>';
			}
			echo '<p><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'View published flyer', 'lai-events-calendar' ) . '</a></p>';
		} else {
			echo '<p>' . esc_html__( 'No flyer. To show a picture in the flyer carousel, set a Featured image.', 'lai-events-calendar' ) . '</p>';
			return;
		}

		echo '<p><label><input type="checkbox" name="cec_remove_flyer" value="1"> ' . esc_html__( 'Remove this flyer when I save', 'lai-events-calendar' ) . '</label></p>';
	}

	/**
	 * Handle the "remove flyer" checkbox in the editor.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public function save_meta_box( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['cec_flyer_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cec_flyer_box_nonce'] ) ), 'cec_flyer_box_' . $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || empty( $_POST['cec_remove_flyer'] ) ) {
			return;
		}
		self::discard_pending( $post_id );
		self::remove_published( $post_id );
	}

	// -------------------------------------------------------------------------
	// Display helpers.
	// -------------------------------------------------------------------------

	/**
	 * Public flyer details for a published event.
	 *
	 * @param int $post_id Event ID.
	 * @return array|null { url, image, alt, is_pdf } or null.
	 */
	public static function get_flyer( $post_id ) {
		if ( 'publish' !== get_post_status( $post_id ) ) {
			return null;
		}
		$att_id   = (int) get_post_meta( $post_id, '_cec_flyer_id', true );
		$thumb_id = (int) get_post_thumbnail_id( $post_id );
		if ( $att_id && ! get_post( $att_id ) ) {
			$att_id = 0;
		}
		if ( ! $att_id && ! $thumb_id ) {
			return null;
		}

		$link_id  = $att_id ? $att_id : $thumb_id;
		$image_id = $thumb_id ? $thumb_id : ( wp_attachment_is_image( $att_id ) ? $att_id : 0 );

		$alt = $image_id ? get_post_meta( $image_id, '_wp_attachment_image_alt', true ) : '';
		if ( ! $alt ) {
			/* translators: %s: event name. */
			$alt = sprintf( __( 'Flyer for %s', 'lai-events-calendar' ), get_the_title( $post_id ) );
		}

		return array(
			'url'      => wp_get_attachment_url( $link_id ),
			'image'    => $image_id ? wp_get_attachment_image_url( $image_id, 'large' ) : '',
			'image_id' => $image_id,
			'alt'      => $alt,
			'is_pdf'   => 'application/pdf' === get_post_mime_type( $link_id ),
		);
	}

	// -------------------------------------------------------------------------
	// [cec_flyer_carousel]
	// -------------------------------------------------------------------------

	/**
	 * Render the flyer carousel.
	 *
	 * Attributes:
	 *   limit         Most flyers to show (default 12).
	 *   columns       Flyers visible at once on wide screens, 1–3 (default 3).
	 *   autoplay      "yes" to advance on its own (default "no"). Always pausable,
	 *                 and never moves for visitors who ask for reduced motion.
	 *   interval      Seconds between slides when autoplaying (default 7, min 4).
	 *   title         Heading above the carousel (default "Upcoming events"; blank hides it).
	 *   empty_message Shown when there are no flyers (blank shows nothing).
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_carousel( $atts ) {
		$atts = shortcode_atts(
			array(
				'limit'         => 12,
				'columns'       => 3,
				'autoplay'      => 'no',
				'interval'      => 7,
				'title'         => __( 'Upcoming events', 'lai-events-calendar' ),
				'empty_message' => __( 'There are no upcoming event flyers right now.', 'lai-events-calendar' ),
			),
			$atts,
			'cec_flyer_carousel'
		);

		$limit    = min( 50, max( 1, (int) $atts['limit'] ) );
		$columns  = min( 3, max( 1, (int) $atts['columns'] ) );
		$autoplay = in_array( strtolower( (string) $atts['autoplay'] ), array( 'yes', 'true', '1', 'on' ), true );
		$interval = max( 4, (int) $atts['interval'] );

		$slides = self::carousel_slides( $limit );

		wp_enqueue_style( 'cec-frontend' );

		if ( empty( $slides ) ) {
			if ( '' === trim( $atts['empty_message'] ) ) {
				return '';
			}
			return '<p class="cec-carousel-empty">' . esc_html( $atts['empty_message'] ) . '</p>';
		}

		wp_enqueue_script( 'cec-carousel' );

		static $count = 0;
		++$count;
		$uid   = 'cec-carousel-' . $count;
		$total = count( $slides );
		$label = '' !== trim( $atts['title'] ) ? $atts['title'] : __( 'Event flyers', 'lai-events-calendar' );

		ob_start();
		?>
		<section class="cec-carousel cec-frontend cec-carousel--cols-<?php echo (int) $columns; ?>"
			id="<?php echo esc_attr( $uid ); ?>"
			aria-roledescription="<?php esc_attr_e( 'carousel', 'lai-events-calendar' ); ?>"
			aria-label="<?php echo esc_attr( $label ); ?>"
			data-autoplay="<?php echo $autoplay ? '1' : '0'; ?>"
			data-interval="<?php echo (int) $interval; ?>">

			<?php if ( '' !== trim( $atts['title'] ) ) : ?>
				<h2 class="cec-carousel-heading"><?php echo esc_html( $atts['title'] ); ?></h2>
			<?php endif; ?>

			<?php if ( $total > 1 ) : ?>
				<div class="cec-carousel-controls" hidden>
					<?php if ( $autoplay ) : ?>
						<button type="button" class="cec-carousel-btn cec-carousel-pause" aria-pressed="false"
							data-label-pause="<?php esc_attr_e( 'Pause', 'lai-events-calendar' ); ?>"
							data-label-play="<?php esc_attr_e( 'Play', 'lai-events-calendar' ); ?>">
							<span class="cec-carousel-icon" aria-hidden="true">&#10073;&#10073;</span>
							<span class="cec-carousel-btn-text"><?php esc_html_e( 'Pause', 'lai-events-calendar' ); ?></span>
						</button>
					<?php endif; ?>
					<button type="button" class="cec-carousel-btn cec-carousel-prev" aria-controls="<?php echo esc_attr( $uid ); ?>-track">
						<span class="cec-carousel-icon" aria-hidden="true">&larr;</span>
						<span class="cec-carousel-btn-text"><?php esc_html_e( 'Previous', 'lai-events-calendar' ); ?></span>
					</button>
					<button type="button" class="cec-carousel-btn cec-carousel-next" aria-controls="<?php echo esc_attr( $uid ); ?>-track">
						<span class="cec-carousel-btn-text"><?php esc_html_e( 'Next', 'lai-events-calendar' ); ?></span>
						<span class="cec-carousel-icon" aria-hidden="true">&rarr;</span>
					</button>
				</div>
			<?php endif; ?>

			<div class="cec-carousel-track" id="<?php echo esc_attr( $uid ); ?>-track" tabindex="0"
				aria-label="<?php esc_attr_e( 'Flyers. Swipe or use the arrow keys to see more.', 'lai-events-calendar' ); ?>">
				<?php foreach ( $slides as $i => $s ) : ?>
					<div class="cec-slide" role="group" aria-roledescription="<?php esc_attr_e( 'slide', 'lai-events-calendar' ); ?>"
						aria-label="<?php echo esc_attr( sprintf( /* translators: 1: slide number, 2: total, 3: event name. */ __( '%1$d of %2$d: %3$s', 'lai-events-calendar' ), $i + 1, $total, $s['title'] ) ); ?>">
						<a class="cec-slide-media" href="<?php echo esc_url( $s['flyer']['url'] ); ?>" target="_blank" rel="noopener">
							<?php if ( $s['flyer']['image_id'] ) : ?>
								<?php
								echo wp_get_attachment_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									$s['flyer']['image_id'],
									'large',
									false,
									array(
										'alt'     => $s['flyer']['alt'],
										'loading' => $i < $columns ? 'eager' : 'lazy',
										'sizes'   => '(min-width: 1000px) ' . (int) round( 100 / $columns ) . 'vw, 100vw',
									)
								);
								?>
							<?php else : ?>
								<span class="cec-slide-pdf">
									<span class="dashicons dashicons-media-document" aria-hidden="true"></span>
									<span class="cec-slide-pdf-title"><?php echo esc_html( $s['title'] ); ?></span>
									<span class="cec-slide-pdf-note"><?php esc_html_e( 'PDF flyer', 'lai-events-calendar' ); ?></span>
								</span>
							<?php endif; ?>
							<span class="screen-reader-text"><?php esc_html_e( '(opens the full flyer in a new tab)', 'lai-events-calendar' ); ?></span>
						</a>
						<div class="cec-slide-caption">
							<h3 class="cec-slide-title"><a href="<?php echo esc_url( $s['permalink'] ); ?>"><?php echo esc_html( $s['title'] ); ?></a></h3>
							<p class="cec-slide-when"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span> <?php echo esc_html( $s['when'] ); ?></p>
							<?php if ( $s['location'] ) : ?>
								<p class="cec-slide-loc"><span class="dashicons dashicons-location" aria-hidden="true"></span> <?php echo esc_html( $s['location'] ); ?></p>
							<?php endif; ?>
							<p class="cec-slide-links">
								<a href="<?php echo esc_url( $s['flyer']['url'] ); ?>" target="_blank" rel="noopener"><?php echo $s['flyer']['is_pdf'] ? esc_html__( 'View flyer (PDF)', 'lai-events-calendar' ) : esc_html__( 'View full flyer', 'lai-events-calendar' ); ?></a>
							</p>
						</div>
					</div>
				<?php endforeach; ?>
			</div>

			<?php if ( $total > 1 ) : ?>
				<div class="cec-carousel-dots" hidden>
					<?php foreach ( $slides as $i => $s ) : ?>
						<button type="button" class="cec-carousel-dot" data-index="<?php echo (int) $i; ?>"
							aria-label="<?php echo esc_attr( sprintf( /* translators: 1: number, 2: event name. */ __( 'Show flyer %1$d: %2$s', 'lai-events-calendar' ), $i + 1, $s['title'] ) ); ?>"
							<?php echo 0 === $i ? 'aria-current="true"' : ''; ?>></button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * Upcoming, approved events that have a flyer, soonest first.
	 *
	 * @param int $limit Max slides.
	 * @return array
	 */
	public static function carousel_slides( $limit ) {
		$today = current_time( 'Y-m-d' );
		// Look back a little so multi-day events that started recently still show.
		$from = wp_date( 'Y-m-d', strtotime( $today . ' -60 days' ) );

		$events = get_posts(
			array(
				'post_type'      => CEC_POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'meta_key'       => '_cec_start_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					// Dates are always stored as YYYY-MM-DD, so a plain text
					// comparison is correct and works on every database.
					array(
						'relation' => 'OR',
						array(
							'key'     => '_cec_start_date',
							'value'   => $from,
							'compare' => '>=',
						),
						// Repeating events can have started long ago.
						array(
							'key'     => '_cec_repeat',
							'compare' => 'EXISTS',
						),
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => '_cec_flyer_id',
							'compare' => 'EXISTS',
						),
						array(
							'key'     => '_thumbnail_id',
							'compare' => 'EXISTS',
						),
					),
				),
			)
		);

		$slides = array();
		foreach ( $events as $event ) {
			$when = '';
			if ( class_exists( 'CEC_Recurrence' ) && CEC_Recurrence::is_repeating( $event->ID ) ) {
				$next = CEC_Recurrence::next_occurrence( $event->ID, $today );
				if ( ! $next ) {
					continue; // Series is over.
				}
				/* translators: 1: next date, 2: repeat rule. */
				$when = sprintf( __( 'Next: %1$s (%2$s)', 'lai-events-calendar' ), CEC_Display::format_event_datetime( $event->ID, $next['start'], $next['end'] ), CEC_Recurrence::describe( $event->ID ) );
				$sort = $next['start'];
			} else {
				$start = get_post_meta( $event->ID, '_cec_start_date', true );
				$end   = get_post_meta( $event->ID, '_cec_end_date', true );
				$last  = $end ? $end : $start;
				if ( $last < $today ) {
					continue; // Already over.
				}
				$sort = $start;
			}
			$flyer = self::get_flyer( $event->ID );
			if ( ! $flyer || ! $flyer['url'] ) {
				continue;
			}
			$slides[] = array(
				'title'     => get_the_title( $event->ID ),
				'when'      => $when ? $when : CEC_Display::format_event_datetime( $event->ID ),
				'sort'      => $sort,
				'location'  => get_post_meta( $event->ID, '_cec_location_name', true ),
				'permalink' => get_permalink( $event->ID ),
				'flyer'     => $flyer,
			);
		}
		// Soonest first (a repeating event sorts by its next date).
		usort(
			$slides,
			static function ( $a, $b ) {
				return strcmp( $a['sort'], $b['sort'] );
			}
		);
		return array_slice( $slides, 0, $limit );
	}
}
