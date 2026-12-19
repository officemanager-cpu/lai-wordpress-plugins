<?php
/**
 * LAI theme setup.
 *
 * Almost everything about how the site looks lives in theme.json.
 * This file only loads the stylesheets, adds the Donate and Get Involved
 * button styles, and groups LAI's own patterns together.
 *
 * @package LAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LAI_THEME_VERSION', wp_get_theme()->get( 'Version' ) );

require_once get_theme_file_path( 'inc/accessibility-panel.php' );

/**
 * Stylesheets for visitors.
 */
function lai_enqueue_styles() {
	wp_enqueue_style( 'lai-style', get_stylesheet_uri(), array(), LAI_THEME_VERSION );
	// Dark mode and high contrast. Public site only.
	wp_enqueue_style( 'lai-color-modes', get_theme_file_uri( 'assets/css/color-modes.css' ), array( 'lai-style' ), LAI_THEME_VERSION );
	// Accessibility panel in the top bar.
	wp_enqueue_style( 'lai-a11y', get_theme_file_uri( 'assets/css/a11y.css' ), array( 'lai-style' ), LAI_THEME_VERSION );
	wp_enqueue_script( 'lai-a11y', get_theme_file_uri( 'assets/js/a11y.js' ), array(), LAI_THEME_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
}
add_action( 'wp_enqueue_scripts', 'lai_enqueue_styles' );

/**
 * Same look inside the editor (light only).
 */
function lai_editor_setup() {
	add_editor_style( 'style.css' );
}
add_action( 'after_setup_theme', 'lai_editor_setup' );

/**
 * Tell browsers the site offers both light and dark colors, and apply the
 * visitor's Accessibility choices before the page draws (so there is no flash
 * of the wrong colors). Choices live in this browser only (localStorage).
 */
function lai_color_scheme_meta() {
	echo '<meta name="color-scheme" content="light dark">' . "\n";
	$js = <<<'JS'
(function () {
  var d = document.documentElement, key = 'lai-a11y';
  var mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
  var api = {
    read: function () {
      try { var v = JSON.parse(localStorage.getItem(key) || '{}'); return v && typeof v === 'object' ? v : {}; } catch (e) { return {}; }
    },
    write: function (p) {
      try {
        var c = {}, n = 0;
        for (var k in p) { if (Object.prototype.hasOwnProperty.call(p, k) && p[k] && p[k] !== 'auto') { c[k] = p[k]; n++; } }
        if (n) localStorage.setItem(key, JSON.stringify(c)); else localStorage.removeItem(key);
      } catch (e) {}
    },
    apply: function (p) {
      var opts = ['text', 'contrast', 'underline', 'calm'];
      for (var i = 0; i < opts.length; i++) d.classList.toggle('lai-' + opts[i], !!p[opts[i]]);
      var s = (p.scheme === 'light' || p.scheme === 'dark') ? p.scheme : 'auto';
      d.classList.toggle('lai-is-dark', s === 'dark' || (s === 'auto' && !!(mq && mq.matches)));
    }
  };
  window.laiA11y = api;
  d.classList.add('lai-js');
  api.apply(api.read());
  if (mq) {
    var again = function () { api.apply(api.read()); };
    if (mq.addEventListener) mq.addEventListener('change', again); else if (mq.addListener) mq.addListener(again);
  }
})();
JS;
	wp_print_inline_script_tag( $js, array( 'id' => 'lai-a11y-early' ) );
}
add_action( 'wp_head', 'lai_color_scheme_meta', 1 );

/**
 * Button styles you can pick in the editor (Styles panel of a Button block).
 */
function lai_register_block_styles() {
	register_block_style(
		'core/button',
		array(
			'name'  => 'donate',
			'label' => __( 'Donate (red)', 'lai' ),
		)
	);
	register_block_style(
		'core/button',
		array(
			'name'  => 'get-involved',
			'label' => __( 'Get Involved (green)', 'lai' ),
		)
	);
}
add_action( 'init', 'lai_register_block_styles' );

/**
 * A pattern category so LAI's own patterns are easy to find.
 */
function lai_register_pattern_category() {
	register_block_pattern_category(
		'lai',
		array( 'label' => __( 'LAI', 'lai' ) )
	);
}
add_action( 'init', 'lai_register_pattern_category' );

/**
 * Category ID by slug, for the homepage news list. Returns 0 if not found.
 *
 * @param string $slug Category slug.
 * @return int
 */
function lai_category_id( $slug ) {
	$term = get_term_by( 'slug', $slug, 'category' );
	return $term ? (int) $term->term_id : 0;
}
