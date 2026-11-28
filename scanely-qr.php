<?php
/**
 * Plugin Name: Scanely QR
 * Plugin URI: https://scanely.io
 * Description: Create QR codes, print product labels and PDF cards, and connect dynamic QR codes with schedules and purchase attribution.
 * Version: 1.0.0
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * Author: Scanely
 * Author URI: https://scanely.io/
 * License: GPL-2.0-or-later
 * Text Domain: scanely-qr
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
define( 'SCANELY_QR_VERSION', '1.0.0' );
define( 'SCANELY_QR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SCANELY_QR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
if ( ! defined( 'SCANELY_QR_API_URL' ) ) { define( 'SCANELY_QR_API_URL', 'https://scanely.io/api' ); }
register_activation_hook( __FILE__, function () {
    if ( ! extension_loaded( 'mbstring' ) ) { wp_die( 'Scanely requires the PHP mbstring extension. Enable it in your hosting settings, then activate the plugin.' ); }
} );
if ( ! extension_loaded( 'mbstring' ) ) {
    add_action( 'admin_notices', function () { echo '<div class="notice notice-error"><p>Scanely requires PHP mbstring. Enable the extension to restore QR rendering.</p></div>'; } );
    return;
}
require_once __DIR__ . '/vendor/autoload.php';
foreach ( array( 'model', 'api', 'connection', 'library', 'render', 'admin', 'commerce', 'order-access', 'order-analytics', 'order-documents', 'order-native', 'order-actions', 'onboarding' ) as $scanely_qr_file ) {
    require_once __DIR__ . '/includes/' . $scanely_qr_file . '.php';
}
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) { \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true ); }
} );
add_action( 'init', array( 'Scanely_Library', 'register' ) );
add_action( 'init', array( 'Scanely_Render', 'register' ) );
add_action( 'plugins_loaded', function () {
    // Translations load on their own since WordPress 4.6 (the plugin requires 6.3), so no load_plugin_textdomain().
    Scanely_Admin::boot();
    if ( class_exists( 'WooCommerce' ) ) { Scanely_Commerce::boot(); Scanely_Order_Analytics::boot(); Scanely_Order_Access::boot(); Scanely_Order_Documents::boot(); Scanely_Order_Native::boot(); Scanely_Order_Actions::boot(); }
} );
register_activation_hook( __FILE__, function () {
    add_option( 'scanely_qr_site_id', wp_generate_uuid4(), '', false );
    add_option( 'scanely_qr_show_branding', '0' );
} );
register_deactivation_hook( __FILE__, function () { wp_unschedule_hook( 'scanely_qr_retry_purchase' ); wp_unschedule_hook( 'scanely_qr_commerce_sync' ); } );
