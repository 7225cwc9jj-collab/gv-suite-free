<?php
namespace GVSuite;

defined( 'ABSPATH' ) || exit;

/**
 * GV Connect. Adapters are trusted WordPress plugins, never user-submitted callbacks.
 * Only a signed-in site administrator can initiate a request through this API.
 */
final class Connect {
	public static function providers(): array {
		$providers = [];
		foreach ( (array) apply_filters( 'gv_suite_providers', [] ) as $id => $provider ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9_-]{1,39}$/D', $id )
				|| ! is_array( $provider ) || ! is_string( $provider['label'] ?? null )
				|| ! is_callable( $provider['available'] ?? null ) || ! is_array( $provider['actions'] ?? null ) ) {
				continue;
			}
			$actions = [];
			foreach ( $provider['actions'] as $action => $handler ) {
				if ( is_string( $action ) && preg_match( '/^[a-z][a-z0-9_-]{1,39}$/D', $action ) && is_callable( $handler ) ) {
					$actions[ $action ] = $handler;
				}
			}
			if ( $actions ) {
				$providers[ $id ] = [ 'label' => $provider['label'], 'actions' => $actions, 'available' => $provider['available'] ];
			}
		}
		return $providers;
	}

	public static function available( array $provider ): bool {
		try {
			return true === $provider['available']();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	public static function allowed( string $module, string $provider, string $action ): bool {
		$grants = get_option( 'gv_suite_grants', [] );
		return ! empty( $grants[ $module ][ $provider ][ $action ] );
	}

	public static function request( string $module, string $provider, string $action, array $input ): mixed {
		if ( ! current_user_can( 'manage_options' ) || ! Core::enabled( $module )
			|| ! self::allowed( $module, $provider, $action ) || ! isset( Core::modules()[ $module ] ) ) {
			return new \WP_Error( 'gv_denied', __( 'Enable the module and allow this action in GV Suite settings.', 'gv-suite' ) );
		}
		$config = self::providers()[ $provider ] ?? [];
		if ( ! isset( $config['actions'][ $action ] ) || ! self::available( $config ) ) {
			return new \WP_Error( 'gv_offline', __( 'Check the provider connection. Local tools still work.', 'gv-suite' ) );
		}
		try {
			$result = $config['actions'][ $action ]( $input, $module );
			if ( ! is_wp_error( $result ) ) {
				return $result;
			}
		} catch ( \Throwable $e ) {
			// A provider exception can contain credentials or a request body.
		}
		return new \WP_Error( 'gv_provider_error', __( 'The provider did not confirm the result. Check its activity before trying again.', 'gv-suite' ) );
	}
}

/** GV AI is optional. This method only returns a preview to the calling extension. */
final class AI {
	public static function draft( string $module, string $provider, string $brief ): string|\WP_Error {
		$brief = sanitize_textarea_field( $brief );
		if ( '' === $brief || strlen( $brief ) > 2000 ) {
			return new \WP_Error( 'gv_brief', __( 'Enter a short description to draft from.', 'gv-suite' ) );
		}
		$text = Connect::request( $module, $provider, 'draft', [ 'description' => $brief ] );
		if ( is_wp_error( $text ) ) {
			return $text;
		}
		if ( ! is_string( $text ) || '' === trim( wp_strip_all_tags( $text ) ) ) {
			return new \WP_Error( 'gv_draft', __( 'No draft was returned. You can continue writing manually.', 'gv-suite' ) );
		}
		return sanitize_textarea_field( $text );
	}
}
