<?php
defined( 'ABSPATH' ) || exit;


add_filter( 'woocommerce_available_payment_gateways', 'rmc_filter_payment_gateways', 99999 );

function rmc_filter_payment_gateways( array $gateways ) : array {

	if ( rmc_checkout_is_topup() ) {
		unset( $gateways['rmc_virtual_balance'] );
			return $gateways;
	}

	if ( ! isset( $gateways['rmc_virtual_balance'] ) ) {
			$all = WC()->payment_gateways->payment_gateways();
			if ( isset( $all['rmc_virtual_balance'] ) ) {
					return [ 'rmc_virtual_balance' => $all['rmc_virtual_balance'] ];
		}
			return [];
	}

	return [ 'rmc_virtual_balance' => $gateways['rmc_virtual_balance'] ];
}

function rmc_checkout_is_topup() : bool {
	if ( WC()->session && WC()->session->get( 'rmc_topup_checkout' ) ) return true;
	if ( is_wc_endpoint_url( 'order-pay' ) ) {
		$order_id = absint( get_query_var( 'order-pay' ) );
		if ( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order && $order->get_meta( '_rmc_topup_order' ) ) return true;
		}
	}
	$top_up_id = (int) get_option( 'rm_top_up_product_id', 0 );
	if ( $top_up_id && WC()->cart ) {
		foreach ( WC()->cart->get_cart_contents() as $item ) {
			if ( (int) $item['product_id'] === $top_up_id ) return true;
		}
	}
	return false;
}

add_action( 'woocommerce_checkout_update_order_review', 'rmc_refresh_payment_method_on_review' );
function rmc_refresh_payment_method_on_review( $post_data ) : void {
	if ( WC()->session && rmc_checkout_is_topup() ) {
		WC()->session->set( 'chosen_payment_method', '' );
	}
}

