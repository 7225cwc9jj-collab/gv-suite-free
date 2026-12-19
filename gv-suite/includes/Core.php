<?php
namespace GVSuite;

defined( 'ABSPATH' ) || exit;

final class Core {
	private const SCHEMA = '2';

	public static function activate( bool $network_wide = false ): void {
		if ( $network_wide ) {
			wp_die( esc_html__( 'Activate GV Suite on each site separately so each site can manage its own enquiries.', 'gv-suite' ) );
		}
		if ( ! self::install() ) {
			wp_die( esc_html__( 'WordPress could not create the enquiry table. Check database permissions and try again.', 'gv-suite' ) );
		}
	}

	private static function install(): bool {
		if ( ! Entries::install() ) {
			return false;
		}
		update_option( 'gv_suite_schema', self::SCHEMA, false );
		return true;
	}

	public static function modules(): array {
		$modules = [
			'forms' => [
				'label' => __( 'Forms', 'gv-suite' ),
				'text'  => __( 'Collect contact requests and quotes in your local inbox.', 'gv-suite' ),
				'icon'  => 'feedback',
			],
			'mail' => [
				'label' => __( 'Mail', 'gv-suite' ),
				'text'  => __( 'Test notifications or choose a dedicated SMTP connection. When off, forms use WordPress mail.', 'gv-suite' ),
				'icon'  => 'email-alt',
			],
		];
		// Extensions run as separately installed plugins and own their settings screens.
		foreach ( (array) apply_filters( 'gv_suite_modules', [] ) as $slug => $module ) {
			if ( is_string( $slug ) && preg_match( '/^[a-z][a-z0-9_-]{1,39}$/D', $slug )
				&& ! isset( $modules[ $slug ] ) && is_array( $module )
				&& is_string( $module['label'] ?? null ) && is_string( $module['text'] ?? null ) ) {
				$modules[ $slug ] = [ 'label' => $module['label'], 'text' => $module['text'], 'icon' => 'admin-plugins' ];
			}
		}
		return $modules;
	}

	public static function enabled( string $slug ): bool {
		$state = (array) get_option( 'gv_suite_modules', [] );
		return (bool) ( $state[ $slug ] ?? in_array( $slug, [ 'forms', 'mail' ], true ) );
	}

	public static function boot(): void {
		require_once GV_SUITE_PATH . 'includes/Block.php';
		Block::boot();
		load_plugin_textdomain( 'gv-suite', false, dirname( plugin_basename( GV_SUITE_FILE ) ) . '/languages' );
		if ( get_option( 'gv_suite_schema' ) !== self::SCHEMA && ! self::install() ) {
			add_action( 'admin_notices', [ self::class, 'database_notice' ] );
			add_shortcode( 'gv_form', '__return_empty_string' );
			return;
		}
		Entries::boot();
		if ( self::enabled( 'forms' ) ) {
			require_once GV_SUITE_PATH . 'includes/Forms.php';
			Forms::boot();
		} else {
			// Do not print raw embed codes on pages while the module is paused.
			add_shortcode( 'gv_form', '__return_empty_string' );
		}
		if ( self::enabled( 'mail' ) ) {
			Mail::boot();
		}
		if ( is_admin() ) {
			require_once GV_SUITE_PATH . 'includes/Admin.php';
			Admin::boot();
		}
		do_action( 'gv_suite_ready', GV_SUITE_VERSION );
	}

	public static function database_notice(): void {
		if ( current_user_can( 'manage_options' ) ) {
			wp_admin_notice(
				esc_html__( 'GV Suite has paused forms. Check database permissions and reactivate the plugin to finish setting up storage.', 'gv-suite' ),
				[ 'type' => 'error' ]
			);
		}
	}

	public static function url( string $tab = 'overview', array $args = [] ): string {
		return add_query_arg( [ 'page' => 'gv-suite', 'tab' => $tab ] + $args, admin_url( 'admin.php' ) );
	}

	public static function back( string $tab, string $notice = '', array $args = [] ): void {
		if ( $notice ) {
			$args['gv_notice'] = $notice;
		}
		wp_safe_redirect( self::url( $tab, $args ), 303 );
		exit;
	}
}
