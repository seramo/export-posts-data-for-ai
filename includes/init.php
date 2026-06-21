<?php

defined( 'ABSPATH' ) || exit;

/**
 * Include plugin files.
 */
$include_files = [
	'admin',
	'functions',
];

foreach ( $include_files as $file ) {
	require_once EPD_INCLUDES . "{$file}.php";
}