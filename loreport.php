<?php
/**
 * Plugin Name:       LorePort
 * Plugin URI:        https://loreport.ca
 * Description:       Newsletter signup forms for LorePort authors: a signup block and shortcode, opt-in checkboxes on comments and WooCommerce checkout, and moving over from MailPoet.
 * Version:           0.12.2
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            LorePort
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       loreport
 */

defined( 'ABSPATH' ) || exit;

define( 'LOREPORT_VERSION', '0.12.2' );
define( 'LOREPORT_FILE', __FILE__ );
define( 'LOREPORT_DIR', plugin_dir_path( __FILE__ ) );
define( 'LOREPORT_URL', plugin_dir_url( __FILE__ ) );

require_once LOREPORT_DIR . 'includes/class-loreport-client.php';
require_once LOREPORT_DIR . 'includes/class-loreport-settings.php';
require_once LOREPORT_DIR . 'includes/class-loreport-signups.php';
require_once LOREPORT_DIR . 'includes/class-loreport-form.php';
require_once LOREPORT_DIR . 'includes/class-loreport-popup.php';
require_once LOREPORT_DIR . 'includes/class-loreport-admin.php';
require_once LOREPORT_DIR . 'includes/class-loreport-comments.php';
require_once LOREPORT_DIR . 'includes/class-loreport-woocommerce.php';
require_once LOREPORT_DIR . 'includes/class-loreport-privacy.php';
require_once LOREPORT_DIR . 'includes/class-loreport-mailpoet.php';
require_once LOREPORT_DIR . 'includes/class-loreport-import.php';
require_once LOREPORT_DIR . 'includes/class-loreport-books.php';
require_once LOREPORT_DIR . 'includes/class-loreport-books-display.php';
require_once LOREPORT_DIR . 'includes/class-loreport-books-admin.php';
require_once LOREPORT_DIR . 'includes/functions-loreport-books.php';
require_once LOREPORT_DIR . 'includes/class-loreport-progress.php';
require_once LOREPORT_DIR . 'includes/class-loreport-press-kit.php';

add_action( 'plugins_loaded', array( 'LorePort_Settings', 'init' ) );
add_action( 'plugins_loaded', array( 'LorePort_Signups', 'init' ) );
add_action( 'plugins_loaded', array( 'LorePort_Form', 'init' ) );
add_action( 'plugins_loaded', array( 'LorePort_Popup', 'init' ) );
add_action( 'plugins_loaded', array( 'LorePort_Admin', 'init' ) );
add_action( 'plugins_loaded', array( 'LorePort_Comments', 'init' ) );
add_action( 'plugins_loaded', array( 'LorePort_WooCommerce', 'init' ) );
add_action( 'plugins_loaded', array( 'LorePort_Privacy', 'init' ) );
add_action( 'plugins_loaded', array( 'LorePort_Import', 'init' ) );
add_action( 'plugins_loaded', array( 'LorePort_Books', 'init' ) );
add_action( 'plugins_loaded', array( 'LorePort_Books_Display', 'init' ) );
add_action( 'plugins_loaded', array( 'LorePort_Books_Admin', 'init' ) );
add_action( 'plugins_loaded', array( 'LorePort_Progress', 'init' ) );
add_action( 'plugins_loaded', array( 'LorePort_Press_Kit', 'init' ) );

register_activation_hook( __FILE__, array( 'LorePort_Signups', 'schedule_retries' ) );
register_deactivation_hook( __FILE__, array( 'LorePort_Signups', 'unschedule_retries' ) );
register_deactivation_hook( __FILE__, array( 'LorePort_Books', 'deactivate' ) );
register_activation_hook( __FILE__, array( 'LorePort_Books', 'activate' ) );
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'loreport_refresh_progress' );
		wp_clear_scheduled_hook( 'loreport_refresh_press_kit' );
	}
);
