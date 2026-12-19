<?php
/**
 * Run with GV_TEST_DISPOSABLE=yes wp eval-file tests/integration.php
 * Use only an empty single-site WordPress fixture on loopback with default settings.
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

use GVSuite\AI;
use GVSuite\Connect;
use GVSuite\Core;
use GVSuite\Entries;
use GVSuite\Mail;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'yes' !== getenv( 'GV_TEST_DISPOSABLE' )
	|| ! in_array( wp_get_environment_type(), [ 'local', 'development' ], true )
	|| '127.0.0.1' !== wp_parse_url( site_url(), PHP_URL_HOST )
	|| ! in_array( explode( ':', DB_HOST )[0], [ 'localhost', '127.0.0.1' ], true )
	|| is_multisite() || [ 'gv-suite/gv-suite.php' ] !== array_values( get_option( 'active_plugins' ) )
	|| get_option( 'gv_suite_mail' ) || defined( 'GV_SUITE_SMTP_HOST' ) || Entries::count() ) {
	throw new RuntimeException( 'Requires an empty disposable local GV Suite installation.' );
}

global $wpdb;
$table = $wpdb->prefix . 'gv_suite_entries';
$checks = 0;
$assert = static function ( $ok, $failure ) use ( &$checks ) {
	++$checks;
	if ( ! $ok ) {
		throw new RuntimeException( $failure );
	}
};
$old = [];
foreach ( [ 'gv_suite_modules', 'gv_suite_grants', 'gv_suite_retention_days', 'gv_suite_mail' ] as $key ) {
	$old[ $key ] = get_option( $key, null );
}
$mail = [];
$mode = 'success';
$persisted = [];
$visitor = 'smoke@example.test';
$recipient = 'notify@example.test';
$fields = [ 'email' => $visitor, 'name' => 'Zoë', 'message' => 'First line' . "\n" . 'فحص تجريبي' ];
$send = static fn() => Entries::submit( 'contact', $fields, wp_generate_uuid4(), $recipient );
add_action( 'gv_suite_entry_saved', static function ( $id ) use ( &$persisted ) {
	$persisted[] = Entries::get( $id )['status'];
} );
add_filter( 'pre_wp_mail', static function ( $result, $args ) use ( &$mode, &$mail ) {
	$mail[] = $args;
	if ( 'exception' === $mode ) {
		throw new RuntimeException( 'Simulated timeout' );
	}
	if ( 'uncertain' === $mode ) {
		do_action( 'wp_mail_failed', new WP_Error( 'timeout' ) );
		return false;
	}
	return 'success' === $mode;
}, PHP_INT_MAX, 2 );

try {
	$assert( (bool) wp_next_scheduled( 'gv_suite_maintenance' ), 'No maintenance event' );
	$assert( is_wp_error( Entries::submit( 'contact', $fields, 'bad-id', $recipient ) ), 'Invalid request was accepted' );
	$assert( is_wp_error( Entries::submit( 'contact', $fields, wp_generate_uuid4(), "invalid\nexample" ) ), 'Invalid destination' );
	$uuid = wp_generate_uuid4();
	$first = Entries::submit( 'contact', $fields, $uuid, $recipient );
	$again = Entries::submit( 'contact', array_reverse( $fields ), $uuid, $recipient );
	$assert( is_int( $first ) && $first === $again && 1 === Entries::count(), 'Duplicate entry' );
	$assert( [ 'pending' ] === $persisted && 1 === count( $mail ), 'Saved event and mail must run once' );
	$assert( 'handed' === Entries::get( $first )['status'], 'Wrong handoff status' );
	$assert( $mail[0]['to'] === $recipient && str_contains( $mail[0]['message'], 'entry=' . $first ), 'Missing inbox link' );
	$assert( ! str_contains( serialize( $mail ), $visitor ) && ! str_contains( serialize( $mail ), 'First line' ), 'PII in notification' );
	$assert( ! Entries::retry( $first, 1 ), 'Successful mail retried' );
	$assert( Entries::submit( 'quote', $fields, $uuid, $recipient ) !== $first, 'Shared request ID merged distinct forms' );
	$assert( Entries::install() && 2 === Entries::count(), 'Schema reinstallation lost data' );
	$assert( 2 === Entries::stage_counts()['new'], 'Missing new enquiries' );
	wp_set_current_user( 0 );
	$assert( ! Entries::change_stage( $first, 0, 'closed' ), 'Guest changed stage' );
	wp_set_current_user( get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] )[0] );
	$assert( ! Entries::change_stage( $first, 0, 'invalid' ), 'Invalid stage accepted' );
	$assert( Entries::change_stage( $first, 0, 'booked' ), 'Booking label rejected' );
	$assert( 1 === Entries::count( 'handed', 'booked', strtoupper( $visitor ) ), 'Combined filter mismatch' );
	$assert( Entries::change_stage( $first, 1, 'closed' ) && Entries::change_stage( $first, 2, 'new' ), 'Reopen failed' );
	$assert( ! Entries::change_stage( $first, 0, 'booked' ), 'Reopen unblocked stale revision' );
	$assert( 2 === count( $mail ) && Entries::get( $first )['stage_updated'], 'Mail or timestamp changed unexpectedly' );
	wp_set_current_user( 0 );


	$mode = 'failure';
	$failed = $send();
	$assert( 'failed' === Entries::get( $failed )['status'], 'Known failure was not retained' );
	$assert( Entries::retry( $failed, 1 ) && ! Entries::retry( $failed, 1 ), 'Stale retry should be refused' );
	$mode = 'success';
	$assert( Entries::retry( $failed, 2 ) && 'handed' === Entries::get( $failed )['status'], 'Recovery failed' );
	foreach ( [ 'exception', 'uncertain' ] as $mode ) {
		$unknown = $send();
		$assert( 'unknown' === Entries::get( $unknown )['status'] && ! Entries::retry( $unknown, 1 ), 'Ambiguous mail retried' );
	}
	$mode = 'success';
	$old_time = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
	$wpdb->update( $table, [ 'attempted_at' => $old_time, 'status' => 'sending' ], [ 'id' => $first ] );
	$wpdb->update( $table, [ 'created_at' => $old_time, 'status' => 'pending', 'attempts' => 0 ], [ 'id' => $failed ] );
	$before = count( $mail );
	Entries::maintenance();
	$assert( 'unknown' === Entries::get( $first )['status'] && 'failed' === Entries::get( $failed )['status'], 'Recovery mismatch' );
	$assert( count( $mail ) === $before, 'Unexpected automatic resend' );

	update_option( 'gv_suite_mail', [ 'transport' => 'smtp' ] );
	$assert( 'failed' === Mail::send( 1, 'contact', [], $recipient ) && count( $mail ) === $before, 'Missing SMTP config must fail closed' );
	update_option( 'gv_suite_modules', [ 'mail' => false ] );
	$assert( 'handed' === Mail::send( 1, 'contact', [], $recipient ) && count( $mail ) === $before + 1, 'Mail off must use WordPress' );
	delete_option( 'gv_suite_mail' );
	delete_option( 'gv_suite_modules' );
	$records = Entries::export( strtoupper( $visitor ) );
	$assert( count( $records['data'] ) === Entries::count() && $records['done'], 'Privacy export mismatch' );
	$assert( ! str_contains( serialize( $records ), $recipient ), 'Owner email in visitor export' );
	$assert( empty( Entries::export( 'nobody@example.test' )['data'] ), 'Wrong email match' );
	$wpdb->update( $table, [ 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 91 * DAY_IN_SECONDS ) ], [ 'id' => $first ] );
	update_option( 'gv_suite_retention_days', 0 );
	Entries::maintenance();
	$assert( Entries::get( $first ), 'Indefinite retention ignored' );
	update_option( 'gv_suite_retention_days', 90 );
	Entries::maintenance();
	$assert( ! Entries::get( $first ) && Entries::get( $failed ), 'Retention removed the wrong record' );
	while ( Entries::count() < 22 ) {
		$assert( is_int( $send() ), 'Failed to create privacy test data' );
	}
	$assert( 20 === count( Entries::export( $visitor )['data'] ) && 2 === count( Entries::export( $visitor, 2 )['data'] ), 'Export pagination' );
	$assert( ! Entries::erase( $visitor )['done'] && Entries::erase( $visitor, 2 )['done'] && ! Entries::count(), 'Erasure pagination' );

	// An installed test provider is local, inert and unavailable to visitors.
	$online = true;
	$calls = [];
	add_filter( 'gv_suite_providers', static function ( $providers ) use ( &$online, &$calls ) {
		$providers['fixture'] = [
			'label'     => 'Local test adapter',
			'available' => static function () use ( &$online ) { return $online; },
			'actions'   => [
				'draft' => static function ( $input, $module ) use ( &$calls ) {
					$calls[] = $module;
					return '<b>' . $input['description'] . '</b>';
				},
				'broken' => static function () { throw new RuntimeException( 'private-error-detail' ); },
			],
		];
		return $providers;
	} );
	$grants = [
		'forms' => [ 'fixture' => [ 'draft' => true ] ],
		'mail'  => [ 'fixture' => [ 'draft' => true, 'broken' => true ] ],
	];
	update_option( 'gv_suite_grants', $grants );
	$draft = static fn( $module ) => AI::draft( $module, 'fixture', 'Manual brief' );
	wp_set_current_user( 0 );
	$assert( is_wp_error( $draft( 'forms' ) ) && ! $calls, 'Guest initiated a provider call' );
	wp_set_current_user( get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] )[0] );
	$assert( 'Manual brief' === $draft( 'forms' ) && 'Manual brief' === $draft( 'mail' ), 'Shared provider unavailable' );
	unset( $grants['forms'] );
	update_option( 'gv_suite_grants', $grants );
	$assert( is_wp_error( $draft( 'forms' ) ) && 'Manual brief' === $draft( 'mail' ), 'Revocation was not scoped' );
	$problem = Connect::request( 'mail', 'fixture', 'broken', [] );
	$assert( is_wp_error( $problem ) && ! str_contains( $problem->get_error_message(), 'private-error-detail' ), 'Provider failure leaked' );
	update_option( 'gv_suite_modules', [ 'mail' => false ] );
	$assert( is_wp_error( $draft( 'mail' ) ), 'Paused module contacted provider' );
	delete_option( 'gv_suite_modules' );
	$online = false;
	$assert( 'gv_offline' === $draft( 'mail' )->get_error_code() && 3 === count( $calls ), 'Disconnected provider' );
	$assert( is_int( $send() ) && 3 === count( $calls ), 'Local enquiry relied on AI' );
	WP_CLI::success( "$checks integration assertions passed." );
} finally {
	while ( ! Entries::erase( $visitor )['done'] ) {
		// Remove remaining batches even after a failed assertion.
	}
	foreach ( $old as $key => $value ) {
		if ( null === $value ) {
			delete_option( $key );
		} else {
			update_option( $key, $value );
		}
	}
}
