<?php
/**
 * Disposable test fixture only. web_flow.py installs a temporary copy with
 * a private capture directory outside WordPress. Never deploy this file.
 *
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;
if ( ! in_array( wp_get_environment_type(), [ 'local', 'development' ], true ) ) {
	return;
}

$gv_test_directory = '__GV_CAPTURE_PATH__';
if ( ! is_dir( $gv_test_directory ) ) {
	return;
}

// Prove the HTTP server is serving the installation that WP-CLI configured.
add_action( 'send_headers', static function () use ( $gv_test_directory ) {
	header( 'X-GV-Suite-Fixture: ' . basename( $gv_test_directory ) );
} );

add_filter( 'pre_wp_mail', static function ( $result, $args ) use ( $gv_test_directory ) {
	$accept = ! file_exists( $gv_test_directory . '/reject' );
	$record = wp_json_encode( [ 'accepted' => $accept, 'mail' => $args ] );
	$saved  = file_put_contents( $gv_test_directory . '/mail.jsonl', $record . "\n", FILE_APPEND | LOCK_EX );
	return false !== $saved && $accept;
}, PHP_INT_MAX, 2 );
unset( $gv_test_directory );
