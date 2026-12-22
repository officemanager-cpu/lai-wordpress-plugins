<?php
/**
 * The dashboard: a "LAI SEO" page, and a small box on each page and post.
 *
 * @package LAI_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	function () {
		add_menu_page( 'LAI SEO', 'LAI SEO', 'manage_options', 'lai-seo', 'lai_seo_admin_page', 'dashicons-search', 81 );
	}
);

/** Save the LAI SEO page. */
function lai_seo_admin_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Sorry, only an administrator can change these.' );
	}
	check_admin_referer( 'lai_seo_save' );
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is cleaned below.
	$in = isset( $_POST['f'] ) ? (array) wp_unslash( $_POST['f'] ) : array();
	$f  = lai_seo_facts();
	foreach ( array( 'name', 'alt_name', 'description', 'street', 'city', 'region', 'zip', 'phone', 'phone_note', 'home_title', 'home_description', 'google_verify' ) as $key ) {
		$f[ $key ] = isset( $in[ $key ] ) && is_string( $in[ $key ] ) ? sanitize_text_field( $in[ $key ] ) : $f[ $key ];
	}
	$f['email'] = isset( $in['email'] ) && is_string( $in['email'] ) ? sanitize_email( $in['email'] ) : $f['email'];
	foreach ( LAI_SEO_DAYS as $day ) {
		$pairs              = lai_seo_hour_pairs( isset( $in['hours'][ $day ] ) && is_string( $in['hours'][ $day ] ) ? $in['hours'][ $day ] : '' );
		$f['hours'][ $day ] = implode( ', ', array_map( function ( $p ) {
			return implode( '-', $p );
		}, $pairs ) );
	}
	$f['new_window'] = empty( $in['new_window'] ) ? 0 : 1;
	$f['confirmed']  = time();
	update_option( 'lai_seo_facts', $f );
	update_option( 'lai_seo_redirects', lai_seo_parse_redirects( isset( $_POST['redirects'] ) && is_string( $_POST['redirects'] ) ? wp_unslash( $_POST['redirects'] ) : '' ) );
	// phpcs:enable
	if ( ! empty( $_POST['clear_404'] ) ) {
		delete_option( 'lai_seo_404' );
	}
	wp_safe_redirect( admin_url( 'admin.php?page=lai-seo&saved=1' ) );
	exit;
}
add_action( 'admin_post_lai_seo_save', 'lai_seo_admin_save' );

/** The LAI SEO page. */
function lai_seo_admin_page() {
	$f     = lai_seo_facts();
	$check = lai_seo_check();
	$moved = '';
	foreach ( (array) get_option( 'lai_seo_redirects', array() ) as $from => $to ) {
		$moved .= "$from $to\n";
	}
	$field = function ( $key, $label, $help = '' ) use ( $f ) {
		printf(
			'<tr><th scope="row"><label for="lai-seo-%1$s">%2$s</label></th><td><input class="large-text" type="text" id="lai-seo-%1$s" name="f[%1$s]" value="%3$s">%4$s</td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( $f[ $key ] ),
			$help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
		);
	};
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
	$saved = isset( $_GET['saved'] );
	?>
	<div class="wrap">
		<h1>LAI SEO</h1>
		<?php if ( $saved ) : ?>
			<div class="notice notice-success"><p>Saved, and the office facts are marked as confirmed today.</p></div>
		<?php endif; ?>
		<?php if ( lai_seo_standby() ) : ?>
			<div class="notice notice-info inline"><p><strong>Waiting.</strong> Rank Math is on, so LAI SEO isn't showing visitors anything yet. The details below come from Rank Math. When Rank Math is turned off, LAI SEO copies its page settings and takes over.</p></div>
		<?php else : ?>
			<p><strong>On.</strong> See the <a href="<?php echo esc_url( home_url( '/sitemap_index.xml' ) ); ?>">sitemap</a> and the <a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>">summary for AI assistants</a>. Both are written fresh from the site, so meetings and pages stay current on their own.</p>
		<?php endif; ?>

		<h2>Worth a look</h2>
		<?php if ( ! $check ) : ?>
			<p>Nothing needs attention.</p>
		<?php else : ?>
			<table class="widefat striped" style="max-width:900px"><tbody>
			<?php foreach ( $check as $row ) : ?>
				<tr><td style="width:6em"><strong><?php echo 'fix' === $row['level'] ? 'Fix' : 'Look'; ?></strong></td><td><?php echo esc_html( $row['what'] ); ?></td><td style="width:4em"><?php echo $row['link'] ? '<a href="' . esc_url( $row['link'] ) . '">Open</a>' : ''; ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="lai_seo_save">
			<?php wp_nonce_field( 'lai_seo_save' ); ?>
			<h2>Office facts</h2>
			<p>Search engines and AI assistants repeat these. Saving marks them as confirmed; you'll get a reminder here every 90 days. The words on the website's own pages are changed separately.</p>
			<table class="form-table" role="presentation" style="max-width:900px">
				<?php
				$field( 'name', 'Name' );
				$field( 'alt_name', 'Short name' );
				$field( 'description', 'About the office' );
				$field( 'phone', 'Phone' );
				$field( 'phone_note', 'When it is answered' );
				$field( 'email', 'Email' );
				$field( 'street', 'Street' );
				$field( 'city', 'City' );
				$field( 'region', 'State' );
				$field( 'zip', 'ZIP' );
				?>
				<tr><th scope="row">Office hours</th><td>
					<?php foreach ( LAI_SEO_DAYS as $day ) : ?>
						<p><label><span style="display:inline-block;width:7em"><?php echo esc_html( $day ); ?></span><input type="text" name="f[hours][<?php echo esc_attr( $day ); ?>]" value="<?php echo esc_attr( $f['hours'][ $day ] ); ?>" placeholder="closed"></label></p>
					<?php endforeach; ?>
					<p class="description">24-hour time, such as 11:00-16:00. Leave blank if closed.</p>
				</td></tr>
			</table>
			<h2>Homepage in search results</h2>
			<table class="form-table" role="presentation" style="max-width:900px">
				<?php
				$field( 'home_title', 'Title' );
				$field( 'home_description', 'Description' );
				$field( 'google_verify', 'Google verification code', 'Proves to Google Search Console that this site is LAI\'s. Leave it as it is.' );
				?>
				<tr><th scope="row">Links</th><td><label><input type="checkbox" name="f[new_window]" value="1" <?php checked( $f['new_window'] ); ?>> Open links to other websites in a new tab</label></td></tr>
			</table>
			<h2>Moved pages</h2>
			<p><label for="lai-seo-moved">One per line: the old address, a space, then the new one. For example <code>/news /lai-and-aa-community-news/</code></label></p>
			<textarea id="lai-seo-moved" name="redirects" rows="5" class="large-text code" style="max-width:900px"><?php echo esc_textarea( $moved ); ?></textarea>
			<h2>Pages people asked for that don't exist</h2>
			<?php $missing = array_slice( lai_seo_404s(), 0, 40 ); ?>
			<?php if ( ! $missing ) : ?>
				<p>None so far.</p>
			<?php else : ?>
				<p>Many of these are automated guesses. Look for real pages that moved, and add them above.</p>
				<table class="widefat striped" style="max-width:900px"><thead><tr><th>Address</th><th>Times</th><th>Last</th></tr></thead><tbody>
				<?php foreach ( $missing as $row ) : ?>
					<tr><td><?php echo esc_html( $row['path'] ); ?></td><td><?php echo (int) $row['hits']; ?></td><td><?php echo esc_html( $row['last'] ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
				<p><label><input type="checkbox" name="clear_404" value="1"> Clear this list when saving</label></p>
			<?php endif; ?>
			<?php submit_button( 'Save and confirm the facts' ); ?>
		</form>
	</div>
	<?php
}

/** The box on each page and post (hidden while Rank Math is on, which has its own). */
add_action(
	'add_meta_boxes',
	function ( $type ) {
		if ( ! lai_seo_standby() && in_array( $type, array( 'post', 'page' ), true ) ) {
			add_meta_box( 'lai-seo', 'Search results', 'lai_seo_box', $type, 'normal', 'default' );
		}
	}
);

/** The box's fields. */
function lai_seo_box( $post ) {
	wp_nonce_field( 'lai_seo_box', 'lai_seo_box_nonce' );
	?>
	<p><label for="lai-seo-title"><strong>Title</strong></label><br><input class="large-text" type="text" id="lai-seo-title" name="lai_seo[title]" value="<?php echo esc_attr( get_post_meta( $post->ID, 'lai_seo_title', true ) ); ?>" placeholder="<?php echo esc_attr( lai_seo_name( $post ) . ' - ' . get_bloginfo( 'name' ) ); ?>"></p>
	<p><label for="lai-seo-description"><strong>Description</strong></label><br><textarea class="large-text" rows="2" id="lai-seo-description" name="lai_seo[description]" placeholder="<?php echo esc_attr( lai_seo_auto_description( $post ) ); ?>"><?php echo esc_textarea( get_post_meta( $post->ID, 'lai_seo_description', true ) ); ?></textarea>
	<span class="description">One or two plain sentences that answer what the person is looking for, about 150 characters. If blank, the gray text is used.</span></p>
	<p><label><input type="checkbox" name="lai_seo[noindex]" value="1" <?php checked( get_post_meta( $post->ID, 'lai_seo_noindex', true ) ); ?>> Keep this page out of search engines</label></p>
	<?php
}

/** Save the box. */
function lai_seo_box_save( $id ) {
	if ( ! isset( $_POST['lai_seo_box_nonce'], $_POST['lai_seo'] ) || ! wp_verify_nonce( sanitize_key( $_POST['lai_seo_box_nonce'] ), 'lai_seo_box' )
		|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $id ) || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned below.
	$in = (array) wp_unslash( $_POST['lai_seo'] );
	foreach ( array( 'title', 'description', 'noindex' ) as $key ) {
		$value = isset( $in[ $key ] ) && is_string( $in[ $key ] ) ? sanitize_text_field( $in[ $key ] ) : '';
		if ( '' === $value ) {
			delete_post_meta( $id, 'lai_seo_' . $key );
		} else {
			update_post_meta( $id, 'lai_seo_' . $key, wp_slash( $value ) );
		}
	}
}
add_action( 'save_post_post', 'lai_seo_box_save' );
add_action( 'save_post_page', 'lai_seo_box_save' );
