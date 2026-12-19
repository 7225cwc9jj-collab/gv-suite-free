<?php
/**
 * Site notifications and an optional isolated SMTP connection.
 *
 * @package GVSuite
 * @license GPL-2.0-or-later
 */

namespace GVSuite;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

defined( 'ABSPATH' ) || exit;

final class Mail {
	private const OPTION = 'gv_suite_mail';

	public static function boot(): void {
		add_action( 'admin_post_gv_suite_mail_save', [ self::class, 'save' ] );
		add_action( 'admin_post_gv_suite_mail_test', [ self::class, 'test' ] );
	}

	private static function transport(): string {
		if ( ! Core::enabled( 'mail' ) ) {
			return 'wp';
		}
		$settings = get_option( self::OPTION, [ 'transport' => 'wp' ] );
		$value    = $settings['transport'] ?? null;
		return in_array( $value, [ 'wp', 'smtp' ], true ) ? $value : 'invalid';
	}

	public static function route(): string {
		return match ( self::transport() ) {
			'wp'    => __( 'WordPress', 'gv-suite' ),
			'smtp'  => self::smtp_ready() ? __( 'Custom SMTP', 'gv-suite' ) : __( 'SMTP needs setup', 'gv-suite' ),
			default => __( 'Choose an email service', 'gv-suite' ),
		};
	}

	private static function valid_address( string $email ): bool {
		return strlen( $email ) <= 254 && ! preg_match( '/[\s,;<>]/', $email ) && is_email( $email );
	}

	private static function port(): int {
		$port = defined( 'GV_SUITE_SMTP_PORT' ) ? GV_SUITE_SMTP_PORT : 587;
		return in_array( $port, [ 465, '465', 587, '587' ], true ) ? (int) $port : 0;
	}

	/** Configuration is supplied by the site operator, never a form or option. */
	private static function smtp_ready(): bool {
		if ( is_multisite() && ( ! defined( 'GV_SUITE_SMTP_BLOG_ID' )
			|| ! in_array( GV_SUITE_SMTP_BLOG_ID, [ get_current_blog_id(), (string) get_current_blog_id() ], true ) ) ) {
			return false;
		}
		foreach ( [ 'GV_SUITE_SMTP_HOST', 'GV_SUITE_SMTP_USERNAME', 'GV_SUITE_SMTP_PASSWORD', 'GV_SUITE_SMTP_FROM' ] as $key ) {
			if ( ! defined( $key ) || ! is_string( constant( $key ) ) || '' === trim( constant( $key ) )
				|| preg_match( '/[\r\n\x00]/', constant( $key ) ) ) {
				return false;
			}
		}
		return defined( 'OPENSSL_ALGO_SHA256' ) && self::port()
			&& filter_var( GV_SUITE_SMTP_HOST, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME )
			&& preg_match( '/\.[a-z][a-z0-9-]*\z/i', GV_SUITE_SMTP_HOST )
			&& self::valid_address( GV_SUITE_SMTP_FROM );
	}

	/** The visitor's fields stay in the local inbox. Never add them to the notification. */
	public static function send( int $id, string $type, array $fields, string $recipient ): string {
		if ( $id < 1 || ! in_array( $type, [ 'contact', 'quote' ], true ) ) {
			return 'failed';
		}
		try {
			$subject = 'quote' === $type ? __( 'New quote enquiry', 'gv-suite' ) : __( 'New contact enquiry', 'gv-suite' );
			$message = __( 'Sign in to WordPress to read the enquiry in your GV Suite inbox.', 'gv-suite' )
				. "\n\n" . Core::url( 'inbox', [ 'entry' => $id ] );
			return self::deliver( $recipient, $subject, $message );
		} catch ( \Throwable $e ) {
			// An exception may occur after handoff. Never log its contents or assume a retry is safe.
			return 'unknown';
		}
	}

	private static function deliver( string $recipient, string $subject, string $message ): string {
		if ( ! self::valid_address( $recipient ) ) {
			return 'failed';
		}
		$route = self::transport();
		if ( 'wp' !== $route ) {
			return 'smtp' === $route && self::smtp_ready()
				? self::smtp( $recipient, $subject, $message )
				: 'failed';
		}

		// Core can turn a transport exception into false. It can include a lost acknowledgement.
		$failures = did_action( 'wp_mail_failed' );
		$result   = wp_mail( $recipient, $subject, $message );
		if ( true === $result ) {
			return 'handed';
		}
		return false === $result && $failures === did_action( 'wp_mail_failed' ) ? 'failed' : 'unknown';
	}

	private static function smtp( string $recipient, string $subject, string $message ): string {
		require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
		require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';

		// Before DATA, a failure cannot have delivered this message. After DATA require
		// a definite rejection before offering a retry, even if the connection drops.
		$smtp = new class() extends SMTP {
			public string $outcome = 'failed';

			public function data( $msg_data ): bool {
				$this->outcome = 'unknown';
				$accepted      = parent::data( $msg_data );
				$code          = (int) ( $this->getError()['smtp_code'] ?? 0 );
				if ( $accepted ) {
					$this->outcome = 'handed';
				} elseif ( $code >= 400 && $code < 600 ) {
					$this->outcome = 'failed';
				}
				return $accepted;
			}
		};
		$smtp->Timelimit = 10;
		$mail            = new PHPMailer( false );
		$mail->isSMTP();
		$mail->setSMTPInstance( $smtp );
		$mail->Timeout     = 10;
		$mail->Host        = GV_SUITE_SMTP_HOST;
		$mail->Port        = self::port();
		$mail->SMTPSecure  = 465 === $mail->Port ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
		$mail->SMTPOptions = [
			'ssl' => [
				'verify_peer'       => true,
				'verify_peer_name'  => true,
				'peer_name'         => GV_SUITE_SMTP_HOST,
				'allow_self_signed' => false,
			],
		];
		$mail->SMTPAuth    = true;
		$mail->Username    = GV_SUITE_SMTP_USERNAME;
		$mail->Password    = GV_SUITE_SMTP_PASSWORD;
		$mail->CharSet     = 'UTF-8';
		if ( ! $mail->setFrom( GV_SUITE_SMTP_FROM, 'GV Suite' ) || ! $mail->addAddress( $recipient ) ) {
			return 'failed';
		}
		$mail->Subject = $subject;
		$mail->Body    = $message;
		return $mail->send() ? 'handed' : $smtp->outcome;
	}

	private static function authorise(): void {
		if ( ! current_user_can( 'manage_options' ) || ! Core::enabled( 'mail' )
			|| 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) || ! is_string( $_POST['_wpnonce'] ?? null ) ) {
			wp_die( esc_html__( 'You cannot perform this email action.', 'gv-suite' ), '', [ 'response' => 403 ] );
		}
	}

	public static function save(): void {
		self::authorise();
		check_admin_referer( 'gv_suite_mail_save_' . get_current_blog_id() );
		$value = is_string( $_POST['transport'] ?? null ) ? sanitize_key( wp_unslash( $_POST['transport'] ) ) : '';
		if ( ! in_array( $value, [ 'wp', 'smtp' ], true ) || ( 'smtp' === $value && ! self::smtp_ready() ) ) {
			Core::back( 'mail', 'mail_invalid' );
		}
		update_option( self::OPTION, [ 'transport' => $value ], false );
		Core::back( 'mail', $value === self::transport() ? 'mail_saved' : 'mail_save_error' );
	}

	public static function test(): void {
		self::authorise();
		check_admin_referer( 'gv_suite_mail_test_' . get_current_blog_id() );
		try {
			$outcome = self::deliver(
				wp_get_current_user()->user_email,
				__( 'GV Suite email test', 'gv-suite' ),
				__( 'You requested this email to test enquiry notifications in GV Suite.', 'gv-suite' )
			);
		} catch ( \Throwable $e ) {
			$outcome = 'unknown';
		}
		Core::back( 'mail', 'mail_' . $outcome );
	}

	public static function notices(): array {
		return [
			'mail_saved'      => [ 'success', __( 'Email service saved. Send a test to check it.', 'gv-suite' ) ],
			'mail_save_error' => [ 'error', __( 'WordPress could not save your email service. Try again.', 'gv-suite' ) ],
			'mail_invalid'    => [ 'error', __( 'Choose WordPress mail or finish setting up SMTP first.', 'gv-suite' ) ],
			'mail_handed'     => [ 'success', __( 'The mail service accepted the test. Check your inbox and spam folder to confirm delivery.', 'gv-suite' ) ],
			'mail_failed'     => [ 'error', __( 'The test failed. Check your WordPress account email and mail service settings.', 'gv-suite' ) ],
			'mail_unknown'    => [ 'warning', __( 'The mail service did not confirm the result. Check your inbox and your provider’s activity before testing again.', 'gv-suite' ) ],
		];
	}

	public static function render(): void {
		$route = self::transport();
		$ready = self::smtp_ready();
		$valid = 'wp' === $route || ( 'smtp' === $route && $ready );
		?>
		<div class="gvs-grid">
			<section class="gvs-card">
				<h2><?php esc_html_e( 'Enquiry notifications', 'gv-suite' ); ?></h2>
				<p><?php esc_html_e( 'Each notification includes the enquiry type and a link to the inbox. Visitor details stay in WordPress.', 'gv-suite' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="gv_suite_mail_save">
					<?php wp_nonce_field( 'gv_suite_mail_save_' . get_current_blog_id() ); ?>
					<fieldset class="gvs-stack">
						<legend class="screen-reader-text"><?php esc_html_e( 'Choose an email service', 'gv-suite' ); ?></legend>
						<label>
							<input type="radio" name="transport" value="wp" <?php checked( $route, 'wp' ); ?>>
							<strong><?php esc_html_e( 'Use WordPress mail', 'gv-suite' ); ?></strong><br>
							<span class="gvs-muted"><?php esc_html_e( 'Use the same mail service as the rest of this site.', 'gv-suite' ); ?></span>
						</label>
						<label>
							<input type="radio" name="transport" value="smtp" <?php checked( $route, 'smtp' ); ?> <?php disabled( ! $ready ); ?>>
							<strong><?php esc_html_e( 'Use custom SMTP', 'gv-suite' ); ?></strong><br>
							<span class="gvs-muted"><?php esc_html_e( 'Send only GV Suite notifications through a separate encrypted connection.', 'gv-suite' ); ?></span>
						</label>
						<?php if ( ! $valid ) : ?>
							<strong><?php esc_html_e( 'Notifications cannot be sent. Choose WordPress mail or check the SMTP setup.', 'gv-suite' ); ?></strong>
						<?php endif; ?>
						<details>
							<summary><?php esc_html_e( 'How to set up SMTP', 'gv-suite' ); ?></summary>
							<p><?php esc_html_e( 'Ask your site operator to enable OpenSSL and define these settings in wp-config.php.', 'gv-suite' ); ?></p>
							<ul>
								<li><code>GV_SUITE_SMTP_HOST</code> &mdash; <?php esc_html_e( 'one fully qualified server name', 'gv-suite' ); ?></li>
								<li><code>GV_SUITE_SMTP_USERNAME</code></li>
								<li><code>GV_SUITE_SMTP_PASSWORD</code></li>
								<li><code>GV_SUITE_SMTP_FROM</code> &mdash; <?php esc_html_e( 'authorised sender email', 'gv-suite' ); ?></li>
								<li><code>GV_SUITE_SMTP_PORT</code> &mdash; <?php esc_html_e( '587 for STARTTLS by default or 465 for implicit TLS', 'gv-suite' ); ?></li>
								<?php if ( is_multisite() ) : ?>
									<li><code>GV_SUITE_SMTP_BLOG_ID</code> &mdash; <?php esc_html_e( 'required site ID', 'gv-suite' ); ?> <?php echo (int) get_current_blog_id(); ?></li>
								<?php endif; ?>
							</ul>
							<p><?php esc_html_e( 'Save the service here after setup. GV Suite never stores SMTP credentials in the database.', 'gv-suite' ); ?></p>
						</details>
					</fieldset>
					<div class="gvs-actions"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save email service', 'gv-suite' ); ?></button></div>
				</form>
			</section>
			<section class="gvs-card">
				<div class="gvs-between">
					<h2><?php esc_html_e( 'Test email', 'gv-suite' ); ?></h2>
					<span class="gvs-badge <?php echo $valid ? '' : 'is-warn'; ?>"><?php echo esc_html( self::route() ); ?></span>
				</div>
				<p><?php esc_html_e( 'Send one test to your WordPress account email using the saved service. Save any changes first.', 'gv-suite' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="gv_suite_mail_test">
					<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'gv_suite_mail_test_' . get_current_blog_id() ) ); ?>">
					<button type="submit" class="button" <?php disabled( ! $valid ); ?>><?php esc_html_e( 'Send me a test', 'gv-suite' ); ?></button>
				</form>
				<p class="gvs-muted"><?php esc_html_e( 'The service can accept a message even if it never arrives. Check your inbox and spam folder.', 'gv-suite' ); ?></p>
				<a href="<?php echo esc_url( Core::url( 'inbox' ) ); ?>"><?php esc_html_e( 'View enquiry status', 'gv-suite' ); ?></a>
			</section>
		</div>
		<?php
	}
}
