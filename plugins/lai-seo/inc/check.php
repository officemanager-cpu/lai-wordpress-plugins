<?php
/**
 * The freshness check: what a person should look at so the facts search
 * engines and AI assistants repeat stay right.
 *
 * @package LAI_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dates in the past year that have already gone by, such as "December 13, 2026".
 *
 * @param string $text Plain text.
 * @return string[]
 */
function lai_seo_past_dates( $text ) {
	$months = 'January|February|March|April|May|June|July|August|September|October|November|December';
	preg_match_all( "/\b($months) (\d{1,2})(?:st|nd|rd|th)?, (20\d\d)\b/", $text, $m, PREG_SET_ORDER );
	$past  = array();
	$today = current_datetime()->setTime( 0, 0 );
	foreach ( $m as $x ) {
		$date = date_create_immutable_from_format( '!F j Y', "$x[1] $x[2] $x[3]", wp_timezone() );
		if ( $date && $date < $today && $date > $today->modify( '-1 year' ) ) {
			$past[] = $x[0];
		}
	}
	return array_values( array_unique( $past ) );
}

/**
 * Run the check.
 *
 * @return array[] [ level (fix or look), what, link ]
 */
function lai_seo_check() {
	$found = array();
	$add   = function ( $level, $what, $link = '' ) use ( &$found ) {
		$found[] = array( 'level' => $level, 'what' => $what, 'link' => $link );
	};
	$f     = lai_seo_facts();
	if ( ! get_option( 'blog_public' ) ) {
		$add( 'fix', 'The site is asking search engines to stay away (Settings > Reading).', admin_url( 'options-reading.php' ) );
	}
	foreach ( array( 'phone' => 'phone number', 'street' => 'street address', 'email' => 'email', 'description' => 'description of the office' ) as $key => $label ) {
		if ( ! $f[ $key ] ) {
			$add( 'fix', "The office's $label is missing below." );
		}
	}
	if ( ! array_filter( $f['hours'] ) ) {
		$add( 'fix', 'The office hours are missing below.' );
	}
	if ( ! $f['confirmed'] ) {
		$add( 'look', 'Nobody has confirmed the office facts here yet. Please check them and save.' );
	} elseif ( $f['confirmed'] < time() - 90 * DAY_IN_SECONDS ) {
		$add( 'look', 'The office facts were last confirmed ' . wp_date( 'F j, Y', $f['confirmed'] ) . '. Please check them and save.' );
	}
	if ( ! lai_seo_meetings() ) {
		$add( 'fix', 'No meetings were found. Is 12 Step Meeting List turned on?' );
	}
	// House number and street name only: maps differ on "St." or "Ave" for the office, and that's fine.
	$street = function ( $text ) {
		return implode( ' ', array_slice( preg_split( '/[\s.,]+/', strtolower( trim( $text ) ) ), 0, 2 ) );
	};
	$office = $street( $f['street'] );
	$odd    = array();
	foreach ( lai_seo_meetings() as $m ) {
		if ( $office && $m['town'] === $f['city'] && strtok( $street( $m['street'] ), ' ' ) === strtok( $office, ' ' ) && $street( $m['street'] ) !== $office ) {
			$odd[ $m['street'] ] = true;
		}
	}
	if ( $odd ) {
		$add( 'look', 'The meeting list gives the office address as "' . implode( '" and "', array_keys( $odd ) ) . '", but the office facts say "' . $f['street'] . '". They should match.', admin_url( 'edit.php?post_type=tsml_meeting' ) );
	}
	$titles = array();
	foreach ( lai_seo_post_ids( array( 'post_type' => array( 'page', 'post' ), 'fields' => '' ) ) as $post ) {
		if ( lai_seo_hidden( $post ) ) {
			continue;
		}
		$page = lai_seo_page( $post );
		$name = '"' . lai_seo_name( $post ) . '"';
		$edit = admin_url( 'post.php?action=edit&post=' . $post->ID );
		if ( ! $page['description'] ) {
			$add( 'fix', "$name has no description, and there is no text to make one from.", $edit );
		} elseif ( 'page' === $post->post_type && ! $page['written'] && '' === trim( $post->post_excerpt ) ) {
			$add( 'look', "$name has no written description, so its first lines are used.", $edit );
		}
		$titles[ $page['title'] ][] = $name;
		if ( 'page' === $post->post_type ) {
			$past = lai_seo_past_dates( lai_seo_plain( $post->post_content ) );
			if ( $past ) {
				$add( 'look', "$name mentions dates that have passed: " . implode( ', ', array_slice( $past, 0, 4 ) ) . '.', $edit );
			}
			if ( strtotime( $post->post_modified_gmt . ' UTC' ) < time() - YEAR_IN_SECONDS ) {
				$add( 'look', "$name hasn't been updated since " . get_the_modified_date( 'F j, Y', $post ) . '. Is it still right?', $edit );
			}
		}
	}
	foreach ( $titles as $title => $names ) {
		if ( count( $names ) > 1 ) {
			$add( 'look', count( $names ) . " pages share the title \"$title\"." );
		}
	}
	$last = get_option( 'lai_seo_indexnow_last' );
	if ( is_array( $last ) && ! in_array( $last[1], array( 200, 202 ), true ) ) {
		$add( 'look', 'The last notice to Bing about changed pages did not go through. It will be sent again with the next change.' );
	}
	usort( $found, function ( $a, $b ) {
		return strcmp( $a['level'], $b['level'] );
	} );
	return $found;
}
