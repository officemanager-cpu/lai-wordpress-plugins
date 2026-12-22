<?php
/**
 * Plugin Name: LAI Site Tools
 * Description: Four small helpers for lancasterareaintergroup.org. Keeps account names off the public site (Tradition Twelve), adds a Home page announcement you edit in the block editor, shows scheduled notice banners above the header, and makes wide tables readable on phones. Works with any theme.
 * Version: 1.1.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Lancaster Area Intergroup
 * License: GPL-2.0-or-later
 *
 * Parts are adapted from the Area 53 Block theme (GPL-2.0-or-later),
 * by the Area 53 Communication Services Committee.
 *
 * @package LAI_Site_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LAI_ST_VERSION', '1.1.0' );
define( 'LAI_ST_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/inc/privacy.php';
require_once __DIR__ . '/inc/home-announcement.php';
require_once __DIR__ . '/inc/tables.php';
require_once __DIR__ . '/inc/banners.php';
