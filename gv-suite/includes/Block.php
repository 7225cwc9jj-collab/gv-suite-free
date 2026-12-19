<?php
/**
 * Dynamic form selector for the WordPress block editor.
 *
 * @package GVSuite
 * @license GPL-2.0-or-later
 */

namespace GVSuite;

defined( 'ABSPATH' ) || exit;

final class Block {
	private const SCRIPT = 'gv-suite-form-editor';

	/** Register even when Forms is paused so the editor retains the saved selection. */
	public static function boot(): void {
		wp_register_script(
			self::SCRIPT,
			plugins_url( 'assets/block.js', GV_SUITE_FILE ),
			[ 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element' ],
			GV_SUITE_VERSION,
			true
		);
		register_block_type(
			'gv-suite/form',
			[
				'api_version'           => 3,
				'title'                 => __( 'GV Suite Form', 'gv-suite' ),
				'description'           => __( 'Show a contact or quote form on a page or post.', 'gv-suite' ),
				'category'              => 'widgets',
				'icon'                  => 'feedback',
				'attributes'            => [ 'type' => [ 'type' => 'string', 'default' => '' ] ],
				'supports'              => [ 'html' => false, 'customClassName' => false, 'className' => false ],
				'editor_script_handles' => [ self::SCRIPT ],
				'render_callback'       => [ self::class, 'render' ],
			]
		);
		add_action( 'enqueue_block_editor_assets', [ self::class, 'editor' ] );
	}

	/** Only expose public labels and identifiers, never notification addresses. */
	public static function editor(): void {
		$options = [];
		if ( class_exists( Forms::class, false ) && Core::enabled( 'forms' ) ) {
			foreach ( Forms::choices() as $slug => $label ) {
				$options[] = [ 'value' => (string) $slug, 'label' => $label ];
			}
		}
		$settings = [
			'options'     => $options,
			'title'       => __( 'GV Suite Form', 'gv-suite' ),
			'description' => __( 'Show a contact or quote form on a page or post.', 'gv-suite' ),
			'field'       => __( 'Form', 'gv-suite' ),
			'choose'      => __( 'Choose a form', 'gv-suite' ),
			'paused'      => __( 'Forms are unavailable. Your selection is saved and the page will hide the form.', 'gv-suite' ),
			'missing'     => __( 'The selected form is unavailable. Restore it or choose another form.', 'gv-suite' ),
			'help'        => __( 'Test the form on the published page. Sending is disabled in the editor.', 'gv-suite' ),
		];
		wp_add_inline_script(
			self::SCRIPT,
			'window.gvSuiteFormEditor = ' . wp_json_encode( $settings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
	}

	/** Reuse the shortcode submission checks and per-page instance numbering. */
	public static function render( array $attributes ): string {
		$slug = $attributes['type'] ?? '';
		if ( ! is_string( $slug ) || '' === $slug || sanitize_key( $slug ) !== $slug
			|| ! class_exists( Forms::class, false ) || ! Core::enabled( 'forms' )
			|| ! isset( Forms::choices()[ $slug ] ) ) {
			return '';
		}
		return Forms::shortcode( [ 'type' => $slug ] );
	}
}
