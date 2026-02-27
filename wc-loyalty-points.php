<?php
/**
 * Plugin Name: WC Loyalty Points
 * Plugin URI:  https://yourstore.com
 * Description: Full-featured loyalty program: tiered rewards, point expiry, refund handling, birthday discounts, referrals, reports.
 * Version:     1.3.1
 * Author:      Justin Jordan
 * Text Domain: wc-loyalty-points
 * Requires at least: 5.0
 * Requires PHP: 7.2
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'WCLP_VERSION', '1.3.1' );
define( 'WCLP_FILE',    __FILE__ );
define( 'WCLP_URL',     plugin_dir_url( __FILE__ ) );
define( 'WCLP_DIR',     plugin_dir_path( __FILE__ ) );

require_once WCLP_DIR . 'includes/core.php';
require_once WCLP_DIR . 'includes/account.php';
require_once WCLP_DIR . 'includes/admin-settings.php';
require_once WCLP_DIR . 'includes/admin-members.php';
require_once WCLP_DIR . 'includes/admin-reports.php';

/* =============================================================
   ADMIN MENU
   ============================================================= */

add_action( 'admin_menu', 'wclp_admin_menu' );
function wclp_admin_menu() {
    add_menu_page( 'Loyalty Points', 'Loyalty Points', 'manage_woocommerce', 'wclp', 'wclp_page_settings', 'dashicons-star-filled', 56 );
    add_submenu_page( 'wclp', 'Settings',    'Settings',    'manage_woocommerce', 'wclp',         'wclp_page_settings' );
    add_submenu_page( 'wclp', 'All Members', 'All Members', 'manage_woocommerce', 'wclp-members', 'wclp_page_members'  );
    add_submenu_page( 'wclp', 'Reports',     'Reports',     'manage_woocommerce', 'wclp-reports', 'wclp_page_reports'  );
}

add_action( 'admin_enqueue_scripts', 'wclp_admin_enqueue' );
function wclp_admin_enqueue( $hook ) {
    if ( strpos( $hook, 'wclp' ) === false ) { return; }
    wp_enqueue_style(  'wclp-admin-css', WCLP_URL . 'assets/wclp-admin.css', array(), WCLP_VERSION );
    wp_enqueue_script( 'wclp-admin-js',  WCLP_URL . 'assets/wclp-admin.js',  array( 'jquery' ), WCLP_VERSION, true );
    wp_enqueue_script( 'chartjs', 'https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js', array(), '4.4.1', true );
}
