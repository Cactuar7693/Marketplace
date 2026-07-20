<?php

/**
 * My Account Navigation Modifications
 */


/**
 * Vendor endpoint slugs — only relevant if marketplace is active
 */
function plugin_vendor_endpoint_slugs(): array {
    return [
        'vendor-dashboard',
        'vendor-products',
        'vendor-add-product',
        'vendor-edit-product',
        'vendor-orders',
        'vendor-transactions',
        'vendor-profile',
        'vendor-notifications',
        'vendor-shop-followers',
        'vendor-asktoadmin',
        'vendor-store',
        'vendor-feedbacks',
        'add-feedback',
        'favorite-vendors',
        'vendor-withdrawal',
        'my-wishlist',
        'balance',
        'sales',
        'inventory',
        'admin-news',
    ];
}

/**
 * "Become a Vendor" endpoint — only register if marketplace active
 */
if ( is_plugin_active( 'wk-woocommerce-marketplace/wk-woocommerce-marketplace.php' ) )  {

    add_filter( 'woocommerce_account_menu_items', 'add_vendor_form_my_account_menu_item' );
    function add_vendor_form_my_account_menu_item( $items ) {
        $items['vendor-form'] = 'Become a Vendor';
        return $items;
    }

    add_filter( 'woocommerce_get_endpoint_url', function ( $url, $endpoint, $value, $permalink ) {
        if ( $endpoint === 'vendor-form' ) {
            return home_url( '/sellercentral/become-vendor/' );
        }
        return $url;
    }, 10, 4 );

    add_filter( 'woocommerce_get_endpoint_url', function ( $url, $endpoint, $value, $permalink ) {
        if ( $endpoint === 'withdrawal' ) {
            return wc_get_account_endpoint_url( 'vendor-withdrawal' );
        }
        return $url;
    }, 10, 4 );

}

/**
 * Modify My Account menu items
 */
add_filter( 'woocommerce_account_menu_items', function ( $items ) {

    $user    = wp_get_current_user();
    $roles   = (array) $user->roles;

    $marketplace_plugin_active = ( is_plugin_active( 'wk-woocommerce-marketplace/wk-woocommerce-marketplace.php' ) );
    $rm_marketplace_enabled    = (bool) get_option( 'rm_marketplace_enabled', true );

    // Treat marketplace as "active" only when both the plugin is active and the feature is enabled
    $marketplace_active = $marketplace_plugin_active && $rm_marketplace_enabled;
    $vendor_slugs       = $marketplace_plugin_active ? plugin_vendor_endpoint_slugs() : [];

    $is_vendor   = $marketplace_active && in_array( 'wk_marketplace_seller', $roles, true );
    $is_customer = in_array( 'customer', $roles, true );
    $is_admin    = in_array( 'administrator', $roles, true );

    /**
     * CUSTOMER (not vendor)
     */
    if ( $is_customer && ! $is_vendor ) {

        // Remove vendor endpoints if marketplace active
        if ( $marketplace_active ) {
            foreach ( $items as $key => $label ) {
                if ( in_array( $key, $vendor_slugs, true ) ) {
                    unset( $items[ $key ] );
                }
            }

            // Insert Become Vendor before Logout
            $new_items = [];
            foreach ( $items as $key => $label ) {
                if ( $key === 'logout' ) {
                    $new_items['vendor-form'] = __( 'Become a Vendor', 'plugin' );
                }
                $new_items[ $key ] = $label;
            }
            $items = $new_items;
        }
    }

    /**
     * VENDOR / ADMIN
     */
    if ( $marketplace_active && ( $is_vendor || $is_admin ) ) {

        $allowed_vendor = [
            'vendor-products',
            'vendor-orders',
            'add_balance',
        ];

        foreach ( $items as $key => $label ) {
            if (
                in_array( $key, $vendor_slugs, true ) &&
                ! in_array( $key, $allowed_vendor, true )
            ) {
                unset( $items[ $key ] );
            }
        }

        unset( $items['vendor-form'] );
    }

    /**
     * GLOBAL — Add Balance (only when Top-Up is enabled)
     */
    if ( get_option( 'rm_topup_enabled', true ) ) {
        if ( ! isset( $items['add_balance'] ) ) {
            $items = array_slice( $items, 0, -1, true )
                + [ 'add_balance' => __( 'Add Balance', 'plugin' ) ]
                + array_slice( $items, -1, null, true );
        }
    } else {
        unset( $items['add_balance'] );
    }

    /**
     * VENDORS only — Withdrawal (respects rm_withdraw_enabled option)
     */
    if ( $marketplace_active && $is_vendor && get_option( 'rm_withdraw_enabled', false ) ) {
        $items = array_slice( $items, 0, -1, true )
            + [ 'withdrawal' => __( 'Withdrawal', 'plugin' ) ]
            + array_slice( $items, -1, null, true );
    } else {
        unset( $items['withdrawal'] );
    }

    return $items;

}, 30 );