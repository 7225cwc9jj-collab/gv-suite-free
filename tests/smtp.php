<?php
/**
 * Run with php tests/smtp.php. No WordPress, database or network connection.
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace {
	if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
		exit( 1 );
	}

	// Satisfy the mailer's require_once calls with empty, in-memory files.
	final class EmptyLibrary {
		public $context;
		public function stream_open( $path, $mode, $options, &$opened_path ) {
			$opened_path = $path;
			return true;
		}
		public function stream_read( $count ) { return ''; }
		public function stream_eof() { return true; }
		public function stream_stat() { return []; }
		public function stream_set_option( ...$args ) { return false; }
	}
	stream_wrapper_register( 'gvfixture', EmptyLibrary::class );
	define( 'ABSPATH', 'gvfixture://' );
	define( 'WPINC', 'includes' );
}

namespace PHPMailer\PHPMailer {
	// These doubles implement only the calls made by Mail. A zero reply simulates
	// a dropped connection after the message was sent but before acknowledgement.
	class SMTP {
		public static int $reply = 250;
		public $Timelimit;
		public function data( $message ) { return 250 === self::$reply; }
		public function getError() { return [ 'smtp_code' => self::$reply ]; }
	}

	class PHPMailer {
		public const ENCRYPTION_STARTTLS = 'tls';
		public const ENCRYPTION_SMTPS    = 'ssl';
		public static ?self $last = null;
		public static int $attempts = 0;
		public $Host, $Port, $Timeout, $SMTPSecure, $SMTPOptions, $SMTPAuth, $Username, $Password;
		public $CharSet, $Subject, $Body, $sender, $recipient;
		private SMTP $smtp;
		public function isSMTP() {}
		public function setSMTPInstance( SMTP $smtp ) { $this->smtp = $smtp; }
		public function setFrom( $email, $name ) { $this->sender = $email; return true; }
		public function addAddress( $email ) { $this->recipient = $email; return true; }
		public function send() {
			self::$last = $this;
			++self::$attempts;
			return -1 !== SMTP::$reply && $this->smtp->data( $this->Body );
		}
	}
}

namespace GVSuite {
	use PHPMailer\PHPMailer\PHPMailer;
	use PHPMailer\PHPMailer\SMTP;

	function get_option( $name, $default ) { return 'gv_suite_mail' === $name ? [ 'transport' => 'smtp' ] : $default; }
	function __( $text, $domain ) { return $text; }
	function is_email( $email ) { return filter_var( $email, FILTER_VALIDATE_EMAIL ); }
	function is_multisite() { return true; }
	function get_current_blog_id() { return $GLOBALS['site_id']; }
	function admin_url( $path ) { return 'https://site.invalid/' . $path; }
	function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }

	require __DIR__ . '/../gv-suite/includes/Core.php';
	require __DIR__ . '/../gv-suite/includes/Mail.php';

	$checks = 0;
	$check  = static function ( bool $ok, string $failure ) use ( &$checks ) {
		if ( ! $ok ) {
			throw new \RuntimeException( $failure );
		}
		++$checks;
	};
	$send = static fn() => Mail::send( 42, 'quote', [ 'message' => 'visitor text' ], 'owner@example.invalid' );
	$site_id = 3;
	define( 'GV_SUITE_SMTP_HOST', 'smtp.example.invalid' );
	define( 'GV_SUITE_SMTP_FROM', 'sender@example.invalid' );
	define( 'GV_SUITE_SMTP_USERNAME', 'fixture' );
	define( 'GV_SUITE_SMTP_PASSWORD', bin2hex( random_bytes( 12 ) ) );

	$check( 'failed' === $send(), 'Multisite accepted an unscoped connection' );
	define( 'GV_SUITE_SMTP_BLOG_ID', 7 );
	$check( 'failed' === $send(), 'Another site used the connection' );
	$site_id = 7;
	$check( 'failed' === Mail::send( 42, 'quote', [], "bad\r\nBcc:other@example.invalid" ), 'Unsafe recipient' );
	$check( 0 === PHPMailer::$attempts, 'An invalid request reached SMTP' );

	foreach ( [ -1 => 'failed', 250 => 'handed', 451 => 'failed', 550 => 'failed', 0 => 'unknown' ] as $reply => $status ) {
		SMTP::$reply = $reply;
		$check( $status === $send(), "Wrong outcome for simulated SMTP reply $reply" );
	}
	$check( 5 === PHPMailer::$attempts, 'Missing or duplicate attempts' );
	$mail = PHPMailer::$last;
	$check( 587 === $mail->Port && 'tls' === $mail->SMTPSecure && $mail->SMTPAuth, 'Expected authenticated STARTTLS' );
	$ssl = $mail->SMTPOptions['ssl'];
	$check( $ssl['verify_peer'] && $ssl['verify_peer_name'] && ! $ssl['allow_self_signed'], 'Certificate verification disabled' );
	$check( GV_SUITE_SMTP_FROM === $mail->sender && 'owner@example.invalid' === $mail->recipient, 'Wrong addresses' );
	$check( str_contains( $mail->Body, 'entry=42' ) && ! str_contains( $mail->Subject . $mail->Body, 'visitor text' ), 'Incorrect notification content' );

	define( 'GV_SUITE_SMTP_PORT', 25 );
	$check( 'failed' === $send() && 5 === PHPMailer::$attempts, 'Invalid port did not block sending' );
	echo "PASS  $checks isolated SMTP checks\n";
}
