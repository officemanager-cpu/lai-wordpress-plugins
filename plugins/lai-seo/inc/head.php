<?php
/**
 * The page's head: title, description, robots, address and sharing tags.
 *
 * @package LAI_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Hook everything up (only when Rank Math is off). */
function lai_seo_head_start() {
	add_filter( 'pre_get_document_title', 'lai_seo_title', 20 );
	add_filter( 'wp_robots', 'lai_seo_robots', 5 );
	add_action( 'wp_head', 'lai_seo_head_print', 1 );
	remove_action( 'wp_head', 'rel_canonical' );
	add_filter( 'the_content', 'lai_seo_new_window', 99 );
	add_action( 'template_redirect', 'lai_seo_tidy_redirects', 5 );
	// Jetpack would otherwise print its own copies. This is its official way for another SEO plugin to say so.
	add_filter(
		'jetpack_seo_conflicting_plugin',
		function ( $plugin ) {
			return $plugin ? $plugin : 'LAI SEO';
		}
	);
	add_filter( 'jetpack_disable_seo_tools', '__return_true', 99 );
	add_filter( 'jetpack_enable_open_graph', '__return_false', 99 );
	add_filter( 'jetpack_disable_twitter_cards', '__return_true', 99 );
	add_filter( 'jetpack_sitemap_include_in_robotstxt', '__return_false', 99 );
	add_filter( 'jetpack_news_sitemap_include_in_robotstxt', '__return_false', 99 );
}

/** Page title. */
function lai_seo_title( $title ) {
	$page = lai_seo_current();
	return $page['title'] ? esc_html( $page['title'] ) : $title;
}

/** Robots rules, through WordPress's own tag so other LAI plugins can add to it. */
function lai_seo_robots( $robots ) {
	if ( lai_seo_current()['hidden'] ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
		return $robots;
	}
	$robots['max-snippet']       = '-1';
	$robots['max-video-preview'] = '-1';
	$robots['max-image-preview'] = 'large';
	return $robots;
}

/** Print the tags. */
function lai_seo_head_print() {
	$page  = lai_seo_current();
	$facts = lai_seo_facts();
	echo "\n<!-- LAI SEO -->\n";
	if ( $page['description'] ) {
		echo '<meta name="description" content="' . esc_attr( $page['description'] ) . "\">\n";
	}
	if ( 'home' === $page['type'] && $facts['google_verify'] ) {
		echo '<meta name="google-site-verification" content="' . esc_attr( $facts['google_verify'] ) . "\">\n";
	}
	if ( $page['url'] ) {
		echo '<link rel="canonical" href="' . esc_url( $page['url'] ) . "\">\n";
		$post = $page['id'] ? get_post( $page['id'] ) : null;
		$pic  = lai_seo_picture( $post );
		$tags = array(
			'og:locale'      => 'en_US',
			'og:type'        => 'post' === $page['type'] ? 'article' : 'website',
			'og:site_name'   => $facts['name'],
			'og:title'       => $page['title'],
			'og:description' => $page['description'],
			'og:url'         => $page['url'],
		);
		if ( 'post' === $page['type'] ) {
			$tags['article:published_time'] = get_the_date( 'c', $post );
			$tags['article:modified_time']  = get_the_modified_date( 'c', $post );
		}
		if ( $pic ) {
			$tags['og:image']        = $pic['url'];
			$tags['og:image:width']  = $pic['width'];
			$tags['og:image:height'] = $pic['height'];
			$tags['og:image:alt']    = $pic['alt'];
		}
		foreach ( $tags as $name => $value ) {
			if ( $value ) {
				echo '<meta property="' . esc_attr( $name ) . '" content="' . esc_attr( $value ) . "\">\n";
			}
		}
		// Other sharing cards fall back to the og: tags above.
		echo '<meta name="twitter:card" content="' . ( $pic && ! $pic['logo'] ? 'summary_large_image' : 'summary' ) . "\">\n";
	}
	lai_seo_schema_print();
	echo "<!-- /LAI SEO -->\n";
}

/** Links to other websites open in a new tab, as they did with Rank Math. */
function lai_seo_new_window( $html ) {
	if ( ! lai_seo_facts()['new_window'] || is_feed() || false === stripos( $html, '<a ' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $html;
	}
	$home = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( 'a' ) ) {
		$href = (string) $tags->get_attribute( 'href' );
		$host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) ) );
		if ( ! preg_match( '#^(https?:)?//#i', $href ) || ! $host || $host === $home || $tags->get_attribute( 'target' ) ) {
			continue;
		}
		$rel = array_filter( explode( ' ', (string) $tags->get_attribute( 'rel' ) ) );
		$tags->set_attribute( 'target', '_blank' );
		$tags->set_attribute( 'rel', implode( ' ', array_unique( array_merge( $rel, array( 'noopener' ) ) ) ) );
	}
	return $tags->get_updated_html();
}

/** Date lists go to the homepage and picture pages to their page, as before. */
function lai_seo_tidy_redirects() {
	if ( is_date() ) {
		wp_safe_redirect( home_url( '/' ), 301, 'LAI SEO' );
		exit;
	}
	if ( is_attachment() ) {
		$parent = (int) get_queried_object()->post_parent;
		wp_safe_redirect( $parent && 'publish' === get_post_status( $parent ) ? get_permalink( $parent ) : home_url( '/' ), 301, 'LAI SEO' );
		exit;
	}
}
