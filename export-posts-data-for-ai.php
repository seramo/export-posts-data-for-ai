<?php
/**
 * Plugin Name: Export Posts Data for AI
 * Plugin URI:  https://github.com/seramo/export-posts-data-for-ai
 * Description: Export published posts data for AI by category, tag and date range.
 * Author:      SeRaMo
 * Author URI:  https://github.com/seramo/
 * Version:     1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Define constants for plugin paths and URLs.
 */
define( 'EPD_NAME', plugin_basename( __FILE__ ) );
define( 'EPD_DIR', plugin_dir_path( __FILE__ ) );
define( 'EPD_URI', plugin_dir_url( __FILE__ ) );
define( 'EPD_INCLUDES', trailingslashit( EPD_DIR . 'includes' ) );

/**
 * Include plugin initialization.
 */
require_once EPD_INCLUDES . 'init.php';