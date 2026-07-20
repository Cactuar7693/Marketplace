<?php
/**
 * Plugin Name: Marketplace Platform
 * Description: Custom platform-marketplace plugin — reward points, top-up balance, user product submissions, withdrawals, mail customisation, KYC verification. Madeo for Codelibry
 * Version:     3.1.0
 * Author:      Codelibry & Cactuar7693
 * Text Domain: rm-plugin
 * Requires Plugins: woocommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'RM_PATH',    plugin_dir_path( __FILE__ ) );
define( 'RM_URL',     plugin_dir_url( __FILE__ ) );
define( 'RM_VERSION', '2.0.0' );

//// Existing includes — always safe to load (no WC dependency at file level)
require_once RM_PATH . 'inc/plugin-hooks.php';
require_once RM_PATH . 'admin/settings.php';

//// Hooks
add_action( 'admin_menu', 'rm_settings_page' );

function rm_settings_page() {
	add_menu_page(
		__( 'Marketplace Platform', 'rm-plugin' ),
		__( 'Marketplace Platform', 'rm-plugin' ),
		'manage_options',
		'rm-settings',
		'rm_render_settings_page',
		'dashicons-admin-generic',
		58
	);
}


//// Activation — must reference classes safely
register_activation_hook( __FILE__, function () {
	// Manually add rewrite endpoints without needing the class
	add_rewrite_endpoint( 'submit-product', EP_ROOT | EP_PAGES );
	add_rewrite_endpoint( 'my-submissions', EP_ROOT | EP_PAGES );
	add_rewrite_endpoint( 'my-products',    EP_ROOT | EP_PAGES );
	add_rewrite_endpoint( 'add_balance', EP_ROOT | EP_PAGES );
	add_rewrite_endpoint( 'my-withdrawals', EP_ROOT | EP_PAGES );
	flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, function () {
	flush_rewrite_rules();
} );

//// JS & CSS — existing top-up scripts

add_action( 'wp_enqueue_scripts', 'top_up_enqueue_script' );
function top_up_enqueue_script() {

	if ( ! get_option( 'rm_topup_enabled', true ) ) {
		return;
	}

	if ( ! is_account_page() ) {
		return;
	}

	global $wp_query;

	if ( ! isset( $wp_query->query_vars['add_balance'] ) ) {
		return;
	}

	wp_enqueue_style(
		'rm-top-up-style',
		RM_URL . 'assets/css/reward.css',
		[],
		RM_VERSION
	);

	wp_enqueue_script(
		'top-up-balance',
		RM_URL . 'assets/js/top-up.js',
		[],
		RM_VERSION,
		true
	);
}

add_action( 'wp_enqueue_scripts', 'rm_enqueue_top_up_assets' );
function rm_enqueue_top_up_assets() {
	wp_enqueue_style(
		'rm-top-up-style',
		RM_URL . 'assets/css/reward.css',
		[],
		RM_VERSION
	);
}

add_action( 'wp_enqueue_scripts', 'rm_top_up_enqueue_scripts' );
function rm_top_up_enqueue_scripts() {
	if ( ! get_option( 'rm_topup_enabled', true ) ) {
		return;
	}

	if ( ! is_account_page() ) {
		return;
	}

	global $wp_query;

	if ( ! isset( $wp_query->query_vars['add_balance'] ) ) {
		return;
	}

	// TomSelect
    wp_enqueue_style(
        'tom-select',
        'https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.default.min.css',
        [],
        '2.3.1'
    );

    wp_enqueue_script(
        'tom-select',
        'https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js',
        [],
        '2.3.1',
        true
    );

	wp_enqueue_style(
		'rm-top-up-checkout-style',
		RM_URL . 'assets/css/top-up-checkout.css',
		[],
		RM_VERSION
	);

	wp_enqueue_script(
		'rm-top-up-checkout',
		RM_URL . 'assets/js/top-up-checkout.js',
		[ 'jquery' ],
		RM_VERSION,
		true
	);

	wp_localize_script( 'rm-top-up-checkout', 'rmTopUp', [
		'ajax_url'       => admin_url( 'admin-ajax.php' ),
		'nonce'          => wp_create_nonce( 'rm_top_up_nonce' ),
		'withdrawNonce'  => wp_create_nonce( 'rmp_withdraw_nonce' ),
		'withdrawEnabled'=> (bool) get_option( 'rm_withdraw_enabled', false ),
	] );
}

add_action( 'wp_enqueue_scripts', 'rm_enqueue_withdraw_script' );
function rm_enqueue_withdraw_script() {
    if ( ! is_account_page() ) return;

    global $wp_query;
    if ( ! isset( $wp_query->query_vars['add_balance'] ) ) return;
    if ( ! get_option( 'rm_withdraw_enabled', false ) ) return;

    wp_enqueue_script(
        'rmp-withdraw',
        RM_URL . 'assets/js/withdraw.js',
        [ 'jquery' ],
        RM_VERSION,
        true
    );
}

///// Woo Template support

add_filter( 'woocommerce_locate_template', function( $template, $template_name, $template_path ) {
    $plugin_template = plugin_dir_path( __FILE__ ) . 'woocommerce/' . $template_name;
    if ( file_exists( $plugin_template ) ) {
        return $plugin_template;
    }
    return $template;
}, 10, 3 );