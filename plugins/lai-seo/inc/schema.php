<?php
/**
 * Structured data (schema.org JSON-LD): the office, the page, and for a
 * meeting's page its next date, worked out each time so it never goes stale.
 *
 * @package LAI_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Drop empty values, all the way down. */
function lai_seo_clean( $data ) {
	foreach ( $data as $k => $v ) {
		if ( is_array( $v ) ) {
			$v          = lai_seo_clean( $v );
			$data[ $k ] = $v;
		}
		if ( null === $v || '' === $v || array() === $v ) {
			unset( $data[ $k ] );
		}
	}
	return $data;
}

/** The office and the website. */
function lai_seo_schema_office() {
	$f    = lai_seo_facts();
	$home = home_url( '/' );
	$logo = $f['logo_id'] ? wp_get_attachment_image_src( $f['logo_id'], 'full' ) : false;
	$addr = array(
		'@type'           => 'PostalAddress',
		'streetAddress'   => $f['street'],
		'addressLocality' => $f['city'],
		'addressRegion'   => $f['region'],
		'postalCode'      => $f['zip'],
		'addressCountry'  => 'US',
	);
	$open = array();
	foreach ( $f['hours'] as $day => $text ) {
		foreach ( lai_seo_hour_pairs( $text ) as $pair ) {
			$open[] = array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => 'https://schema.org/' . $day,
				'opens'     => $pair[0],
				'closes'    => $pair[1],
			);
		}
	}
	return array(
		array(
			'@type'         => 'NGO',
			'@id'           => $home . '#organization',
			'name'          => $f['name'],
			'alternateName' => $f['alt_name'],
			'url'           => $home,
			'description'   => $f['description'],
			'email'         => $f['email'],
			'telephone'     => $f['phone'],
			'address'       => $addr,
			'location'      => array( '@id' => $home . '#place' ),
			'logo'          => $logo ? array(
				'@type'  => 'ImageObject',
				'@id'    => $home . '#logo',
				'url'    => $logo[0],
				'width'  => (int) $logo[1],
				'height' => (int) $logo[2],
			) : null,
			'contactPoint'  => $f['phone'] ? array(
				'@type'       => 'ContactPoint',
				'telephone'   => $f['phone'],
				'contactType' => 'customer support',
				'description' => $f['phone_note'],
			) : null,
		),
		array(
			'@type'                     => 'Place',
			'@id'                       => $home . '#place',
			'name'                      => $f['name'] . ' office',
			'address'                   => $addr,
			'telephone'                 => $f['phone'],
			'openingHoursSpecification' => $open,
		),
		array(
			'@type'           => 'WebSite',
			'@id'             => $home . '#website',
			'url'             => $home,
			'name'            => $f['name'],
			'alternateName'   => $f['alt_name'],
			'inLanguage'      => get_bloginfo( 'language' ),
			'publisher'       => array( '@id' => $home . '#organization' ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => $home . '?s={search_term_string}',
				'query-input' => 'required name=search_term_string',
			),
		),
	);
}

/**
 * One meeting as an Event. LAI lists it but doesn't run it, so no organizer
 * is named (Tradition Four).
 *
 * @param array $m Meeting.
 * @return array
 */
function lai_seo_schema_meeting( $m ) {
	if ( 'inactive' === $m['attend'] ) {
		return array();
	}
	list( $start, $end ) = lai_seo_next_meeting( $m );
	$place   = array(
		'@type'   => 'Place',
		'name'    => $m['location'] ? $m['location'] : $m['address'],
		'address' => array(
			'@type'           => 'PostalAddress',
			'streetAddress'   => $m['street'],
			'addressLocality' => $m['town'],
			'addressRegion'   => $m['state'],
			'postalCode'      => $m['zip'],
			'addressCountry'  => 'US',
		),
	);
	$virtual = array( '@type' => 'VirtualLocation', 'url' => $m['online_url'] ? $m['online_url'] : $m['url'] );
	$modes   = array( 'online' => 'OnlineEventAttendanceMode', 'hybrid' => 'MixedEventAttendanceMode' );
	return array(
		'@type'               => 'Event',
		'@id'                 => $m['url'] . '#meeting',
		'name'                => $m['name'] . ' (A.A. meeting)',
		'description'         => lai_seo_meeting_description( $m['id'] ),
		'url'                 => $m['url'],
		'startDate'           => $start->format( 'c' ),
		'endDate'             => $end ? $end->format( 'c' ) : null,
		'eventStatus'         => 'https://schema.org/EventScheduled',
		'eventAttendanceMode' => 'https://schema.org/' . ( isset( $modes[ $m['attend'] ] ) ? $modes[ $m['attend'] ] : 'OfflineEventAttendanceMode' ),
		'isAccessibleForFree' => true,
		'location'            => 'online' === $m['attend'] ? $virtual : ( 'hybrid' === $m['attend'] ? array( $place, $virtual ) : $place ),
		'eventSchedule'       => array(
			'@type'            => 'Schedule',
			'repeatFrequency'  => 'P1W',
			'byDay'            => 'https://schema.org/' . LAI_SEO_DAYS[ $m['day'] ],
			'startTime'        => $m['time'] . ':00',
			'endTime'          => $m['end'] ? $m['end'] . ':00' : null,
			'scheduleTimezone' => wp_timezone_string(),
		),
	);
}

/** Print the structured data for this page. */
function lai_seo_schema_print() {
	$page = lai_seo_current();
	if ( ! $page['url'] || $page['hidden'] ) {
		return;
	}
	$home  = home_url( '/' );
	$url   = $page['url'];
	$graph = lai_seo_schema_office();
	$post  = $page['id'] ? get_post( $page['id'] ) : null;
	$web   = array(
		'@type'       => 'list' === $page['type'] || 'home' === $page['type'] ? 'CollectionPage' : 'WebPage',
		'@id'         => $url . '#webpage',
		'url'         => $url,
		'name'        => $page['title'],
		'description' => $page['description'],
		'inLanguage'  => get_bloginfo( 'language' ),
		'isPartOf'    => array( '@id' => $home . '#website' ),
	);
	if ( 'home' === $page['type'] ) {
		$web['about'] = array( '@id' => $home . '#organization' );
	}
	if ( $post ) {
		$web['datePublished'] = get_the_date( 'c', $post );
		$web['dateModified']  = get_the_modified_date( 'c', $post );
		$trail                = array( array( 'Home', $home ) );
		if ( 'tsml_meeting' === $post->post_type || 'tsml_location' === $post->post_type ) {
			$trail[] = array( 'Meetings', lai_seo_finder_url() );
		} elseif ( 'post' === $post->post_type && get_the_category( $post->ID ) ) {
			$cat     = get_the_category( $post->ID )[0];
			$trail[] = array( lai_seo_plain( $cat->name ), get_category_link( $cat ) );
		}
		$trail[] = array( lai_seo_name( $post ), $url );
		$steps   = array();
		foreach ( $trail as $i => $step ) {
			$steps[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => $step[0], 'item' => $step[1] );
		}
		$web['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
		$graph[]           = array( '@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $steps );
		if ( 'post' === $post->post_type ) {
			$pic     = lai_seo_picture( $post );
			$graph[] = array(
				'@type'            => 'BlogPosting',
				'@id'              => $url . '#article',
				'headline'         => lai_seo_name( $post ),
				'description'      => $page['description'],
				'datePublished'    => $web['datePublished'],
				'dateModified'     => $web['dateModified'],
				'image'            => $pic ? $pic['url'] : null,
				// The office is the author: no member's or account's name (Tradition Twelve).
				'author'           => array( '@id' => $home . '#organization' ),
				'publisher'        => array( '@id' => $home . '#organization' ),
				'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
				'inLanguage'       => get_bloginfo( 'language' ),
			);
		}
		$m = 'tsml_meeting' === $post->post_type ? lai_seo_meeting( $post->ID ) : null;
		if ( $m ) {
			$graph[] = lai_seo_schema_meeting( $m );
		}
	}
	$graph[] = $web;
	$json    = wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => array_values( lai_seo_clean( $graph ) ) ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG );
	echo '<script type="application/ld+json" class="lai-seo-schema">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < and > escaped.
}
