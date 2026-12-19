<?php
/**
 * GV_TEST_DISPOSABLE=yes wp eval-file tests/block.php
 * Use only on a disposable single-site local installation.
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

use GVSuite\Block;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'yes' !== getenv( 'GV_TEST_DISPOSABLE' )
	|| ! in_array( wp_get_environment_type(), [ 'local', 'development' ], true )
	|| '127.0.0.1' !== wp_parse_url( site_url(), PHP_URL_HOST )
	|| ! in_array( explode( ':', DB_HOST )[0], [ 'localhost', '127.0.0.1' ], true )
	|| is_multisite() || [ 'gv-suite/gv-suite.php' ] !== array_values( get_option( 'active_plugins' ) ) ) {
	throw new RuntimeException( 'Requires a disposable local GV Suite installation.' );
}

$checks = 0;
$assert = static function ( $ok, $failure ) use ( &$checks ) {
	++$checks;
	if ( ! $ok ) {
		throw new RuntimeException( $failure );
	}
};
$block = WP_Block_Type_Registry::get_instance()->get_registered( 'gv-suite/form' );
$assert( $block && $block->is_dynamic(), 'Block registration' );
$assert( 3 === $block->api_version, 'Block API version' );
$handle = $block->editor_script_handles[0];
$assert( wp_script_is( $handle, 'registered' ) && ! wp_script_is( $handle ), 'Editor script scope' );
$quote = '<!-- wp:gv-suite/form {"type":"quote"} /-->';
$named = '<!-- wp:gv-suite/form {"type":"form-wash"} /-->';
$assert( '' === do_blocks( $quote ), 'Form outside public page context' );

// Scope all fixtures to this CLI process. No saved settings, posts or emails.
add_filter( 'pre_option_gv_suite_forms', static fn() => [
	'form-wash' => [ 'template' => 'quote', 'name' => 'Wash & wax', 'recipient' => 'owner@example.test' ],
	'form-old'  => [ 'template' => 'contact', 'name' => 'Old', 'paused' => true ],
] );
Block::editor();
$data = implode( '', wp_scripts()->get_data( $handle, 'before' ) );
$assert( str_contains( $data, 'form-wash' ) && str_contains( $data, 'contact' ) && str_contains( $data, 'quote' ), 'Choices' );
$assert( ! str_contains( $data, 'form-old' ) && ! str_contains( $data, 'owner@example.test' ), 'Private settings in selector' );

// Simulate the main query without running redirect hooks or rendering a theme.
$GLOBALS['wp_actions']['template_redirect'] = 1;
// WP_Post::filter( 'raw' ) otherwise reloads the synthetic ID from the database.
$fixture = new WP_Post( (object) [ 'filter' => 'raw', 'ID' => 9901, 'post_status' => 'publish', 'post_type' => 'page' ] );
$query = new WP_Query();
$query->is_singular = true;
$query->is_page = true;
$query->queried_object = $fixture;
$query->queried_object_id = $fixture->ID;
$GLOBALS['post'] = $fixture;
$GLOBALS['wp_query'] = $GLOBALS['wp_the_query'] = $query;
$_SERVER['REQUEST_METHOD'] = 'GET';
$assert( str_contains( do_blocks( $quote ), 'id="gvs-quote-1"' ), 'Quote render' );
$assert( str_contains( do_shortcode( '[gv_form type="quote"]' ), 'id="gvs-quote-2"' ), 'Shared instance numbering' );
$rendered = do_blocks( $named );
$assert( str_contains( $rendered, 'name="gv_form" value="form-wash"' ) && str_contains( $rendered, 'gv_fields[vehicle]' ), 'Named form render' );
$assert( ! wp_script_is( $handle ), 'Editor script leaked onto published page' );
foreach ( [ '', 'absent', 'form-old', 'quote!', [ 'quote' ] ] as $invalid ) {
	$assert( '' === $block->render( [ 'type' => $invalid ] ), 'Invalid or paused selection rendered a form' );
}
$query->is_preview = true;
$assert( '' === do_blocks( $named ), 'Unexpected preview submission surface' );
$query->is_preview = false;
add_filter( 'pre_option_gv_suite_modules', static fn() => [ 'forms' => false ] );
$assert( '' === do_blocks( $named ), 'Paused module rendered a form' );
WP_CLI::success( "$checks block assertions passed." );
