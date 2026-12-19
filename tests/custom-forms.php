<?php
/**
 * GV_TEST_DISPOSABLE=yes wp eval-file tests/custom-forms.php
 * Exercises named forms on a disposable local installation. No mail is sent.
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

use GVSuite\Forms;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'yes' !== getenv( 'GV_TEST_DISPOSABLE' )
	|| ! in_array( wp_get_environment_type(), [ 'local', 'development' ], true )
	|| '127.0.0.1' !== wp_parse_url( site_url(), PHP_URL_HOST )
	|| ! in_array( explode( ':', DB_HOST )[0], [ 'localhost', '127.0.0.1' ], true )
	|| is_multisite() || [ 'gv-suite/gv-suite.php' ] !== array_values( get_option( 'active_plugins' ) )
	|| false !== get_option( 'gv_suite_forms' ) || ! class_exists( Forms::class ) ) {
	throw new RuntimeException( 'Requires a clean, local GV Suite installation.' );
}

$checks = 0;
$check  = static function ( $ok, string $message ) use ( &$checks ) {
	++$checks;
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};

// Intercept admin-post redirects before the handler exits, exercising its real nonce checks.
$intercept = static function ( $url ) {
	throw new UnexpectedValueException( $url );
};
$post = static function ( string $action, array $data ) {
	$nonce = 'gv_suite_' . $action . '_form_' . ( 'save' === $action ? $data['type'] . '_' : '' );
	$_POST = $_REQUEST = wp_slash( $data + [ '_wpnonce' => wp_create_nonce( $nonce . get_current_blog_id() ) ] );
	try {
		do_action( 'admin_post_gv_suite_' . $action . '_form' );
	} catch ( UnexpectedValueException $response ) {
		parse_str( wp_parse_url( $response->getMessage(), PHP_URL_QUERY ), $args );
		return $args;
	}
	throw new RuntimeException( 'Missing redirect.' );
};
$revision = static function ( $type ) {
	$_GET = [ 'type' => $type ];
	ob_start();
	Forms::render();
	$html = ob_get_clean();
	if ( ! preg_match( '/name="gv_revision" value="([^"]+)"/', $html, $matches ) ) {
		throw new RuntimeException( 'Missing editor revision.' );
	}
	return $matches[1];
};
$user = get_current_user_id();
$old  = [ $_GET, $_POST, $_REQUEST, $_SERVER['REQUEST_METHOD'] ?? 'GET' ];
wp_set_current_user( get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] )[0] );
$_SERVER['REQUEST_METHOD'] = 'POST';
add_filter( 'wp_redirect', $intercept, PHP_INT_MIN );
try {
	$initial = [
		'quote' => [
			'labels'    => [ 'service' => 'Requested service', 'vehicle' => null ],
			'required'  => [ 'service' => true ],
			'recipient' => 'original@example.test',
		],
	];
	add_option( 'gv_suite_forms', $initial, '', false );
	$start = [ 'form_name' => 'Fleet detail', 'source' => 'quote' ];
	$slug  = 'form-fleet-detail';
	$first = $post( 'create', $start );
	$check( 'forms_created' === $first['gv_notice'] && $slug === $first['type'], 'Unexpected shortcode ID ' . wp_json_encode( $first ) );
	$check( 'Fleet detail' === Forms::choices()[ $slug ], 'Missing form in block choices.' );
	$named = get_option( 'gv_suite_forms' )[ $slug ];
	$check( '' === $named['recipient'] && 'quote' === $named['template'], 'Wrong initial routing or template.' );
	$check( $initial['quote']['labels'] === $named['labels'] && $initial['quote']['required'] === $named['required'], 'Custom fields lost.' );
	$check( 'forms_name' === $post( 'create', $start )['gv_notice'], 'Duplicate name accepted.' );
	$check( 'forms_name' === $post( 'create', [ 'source' => 'unknown' ] + $start )['gv_notice'], 'Invalid source accepted.' );
	$check( 'forms_name' === $post( 'create', [ 'form_name' => [] ] + $start )['gv_notice'], 'Invalid name accepted.' );
	$collision = $post( 'create', [ 'form_name' => 'Fleet-detail' ] + $start );
	$check( 'forms_created' === $collision['gv_notice'] && $slug !== $collision['type'], 'Slug collision.' );
	$other = $post( 'create', [ 'form_name' => 'طلب عرض', 'source' => $slug ] );
	$check( 'forms_created' === $other['gv_notice'] && 'طلب عرض' === Forms::choices()[ $other['type'] ], 'Non-Latin title lost.' );
	$edit = [
		'type'        => $slug,
		'gv_revision' => $revision( $slug ),
		'labels'      => [ 'name' => 'Contact', 'email' => 'Email', 'vehicle' => 'Vehicle', 'service' => 'Work', 'message' => 'Notes' ],
		'order'       => [ 'name' => '1', 'email' => '2', 'vehicle' => '3', 'service' => '4', 'message' => '5' ],
		'recipient'   => 'fleet@example.test',
		'paused'      => '1',
	];
	$check( 'forms_saved' === $post( 'save', $edit )['gv_notice'], 'Edit rejected.' );
	$check( ! isset( Forms::choices()[ $slug ] ) && isset( Forms::choices( true )[ $slug ] ), 'Pause did not hide form.' );
	$check( '' === Forms::shortcode( [ 'type' => $slug ] ), 'Paused shortcode rendered.' );
	$check( 'forms_stale' === $post( 'save', $edit )['gv_notice'], 'Stale editor overwrote a change.' );
	$edit['gv_revision'] = $revision( $slug );
	unset( $edit['paused'] );
	$check( 'forms_saved' === $post( 'save', $edit )['gv_notice'] && isset( Forms::choices()[ $slug ] ), 'Could not resume.' );
	$latest = get_option( 'gv_suite_forms' );
	$check( $initial['quote'] === $latest['quote'] && $edit['recipient'] === $latest[ $slug ]['recipient'], 'Recipient settings leaked across forms.' );
	$check( $named['labels'] === $latest[ $other['type'] ]['labels'], 'Editing one copy changed another.' );
} finally {
	remove_filter( 'wp_redirect', $intercept, PHP_INT_MIN );
	delete_option( 'gv_suite_forms' );
	wp_set_current_user( $user );
	[ $_GET, $_POST, $_REQUEST, $_SERVER['REQUEST_METHOD'] ] = $old;
}
WP_CLI::success( "$checks named form checks" );
