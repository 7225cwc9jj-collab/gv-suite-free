<?php
/**
 * Plugin Name: GV Suite
 * Description: Publish contact and quote forms, keep enquiries in WordPress and track email notifications.
 * Version: 0.2.0
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * Author: GV Web
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: gv-suite
 * Domain Path: /languages
 * Update URI: false
 *
 * @package GVSuite
 */

namespace GVSuite;

defined( 'ABSPATH' ) || exit;

define( 'GV_SUITE_FILE', __FILE__ );
define( 'GV_SUITE_PATH', plugin_dir_path( __FILE__ ) );
define( 'GV_SUITE_VERSION', '0.2.0' );

require_once GV_SUITE_PATH . 'includes/Core.php';
require_once GV_SUITE_PATH . 'includes/Connect.php';
require_once GV_SUITE_PATH . 'includes/Entries.php';
require_once GV_SUITE_PATH . 'includes/Mail.php';

register_activation_hook( __FILE__, [ Core::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ Entries::class, 'deactivate' ] );
add_action( 'init', [ Core::class, 'boot' ], 5 );
