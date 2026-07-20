<?php
/**
 * Top-up balance — product-free implementation.
 *
 * Creates a WooCommerce order with a fee line item directly.
 * No product required. rm_top_up_product_id is completely optional.
 */

defined( 'ABSPATH' ) || exit;

// ─────────────────────────────────────────────────────────────────────────────
// Hide the qty column from order-pay and order detail pages for top-up orders.
// Fee items have no meaningful quantity; showing "1" is confusing.
// ─────────────────────────────────────────────────────────────────────────────

// Checkout order-review table (order-pay page)
add_filter( 'woocommerce_checkout_item_quantity', 'rmc_hide_topup_item_qty', 10, 3 );
function rmc_hide_topup_item_qty( $qty_html, $cart_item, $cart_item_key ) {
	// Only relevant when there's a top-up order in session
	if ( ! WC()->session || ! WC()->session->get( 'rmc_topup_checkout' ) ) {
		return $qty_html;
	}
	return '';
}

// Order detail / thank-you / email item quantity
add_filter( 'woocommerce_order_item_quantity', 'rmc_hide_topup_order_item_qty', 10, 3 );
function rmc_hide_topup_order_item_qty( $qty, $order, $item ) {
	if ( ! $order instanceof WC_Order ) return $qty;
	if ( ! $order->get_meta( '_rmc_topup_order' ) ) return $qty;
	return ''; // return empty string — WC skips rendering if falsy
}

// Also suppress the " x N" text in order-review line items on the pay page
add_filter( 'woocommerce_order_item_name', 'rmc_topup_strip_qty_from_name', 10, 3 );
function rmc_topup_strip_qty_from_name( $name, $item, $is_visible ) {
	// Fee items already don't show qty in the name; this is a safety guard
	if ( $item instanceof WC_Order_Item_Fee ) {
		$order_id = $item->get_order_id();
		if ( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order && $order->get_meta( '_rmc_topup_order' ) ) {
				return $item->get_name(); // plain name, no qty wrapper
			}
		}
	}
	return $name;
}


// ─────────────────────────────────────────────────────────────────────────────
// AJAX: Create a top-up order and return the pay URL
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'wp_ajax_rmc_topup_create_order', 'rmc_ajax_topup_create_order' );
function rmc_ajax_topup_create_order() : void {

	// Nonce action must match exactly what wp_nonce_field / wp_create_nonce uses
	check_ajax_referer( 'rmc_topup_nonce', 'nonce' );

	if ( ! get_option( 'rm_topup_enabled', true ) ) {
		// Use 200 so the browser treats it as a normal JSON response, not a network error
		wp_send_json_error( [ 'message' => __( 'Top-up is currently unavailable.', 'rm-plugin' ) ] );
	}

	$amount = isset( $_POST['amount'] ) ? round( (float) $_POST['amount'], 2 ) : 0;
	$min    = (float) get_option( 'rm_min_amount', 1 );
	$max    = (float) get_option( 'rm_max_amount', 1000 );

	if ( $amount <= 0 || $amount < $min || $amount > $max ) {
		wp_send_json_error( [
			'message' => sprintf(
				__( 'Amount must be between %s and %s.', 'rm-plugin' ),
				number_format( $min, 2 ),
				number_format( $max, 2 )
			),
		] );
	}

	// Accept the currency code from JS (the dropdown value), falling back to the
	// server-side cookie read.  JS sends the currently-selected value directly so
	// the order is always created in the currency the user sees on screen.
	$posted_currency = isset( $_POST['currency'] )
		? strtoupper( sanitize_text_field( $_POST['currency'] ) )
		: '';

	$available_currencies = array_keys( rmc_get_available_currencies() );

	if ( $posted_currency && in_array( $posted_currency, $available_currencies, true ) ) {
		$pay_currency = $posted_currency;
		// Also update the cookie so the server state stays in sync
		rmc_set_current_currency( $posted_currency );
	} else {
		$pay_currency = rmc_get_current_currency();
	}

	// Amount to charge in the payment currency
	$pay_amount = $amount;
	if ( $pay_currency !== get_option( 'woocommerce_currency' ) && function_exists( 'alg_wc_cs_get_currency_exchange_rate' ) ) {
		$rate = (float) alg_wc_cs_get_currency_exchange_rate( $pay_currency );
		if ( $rate > 0 ) {
			$pay_amount = round( $amount * $rate, 2 );
		}
	}

	$order = rmc_create_topup_order( get_current_user_id(), $pay_amount, $pay_currency, $amount );

	if ( is_wp_error( $order ) ) {
		wp_send_json_error( [ 'message' => $order->get_error_message() ] );
	}

	// Session flag: tells payment-methods.php to show real gateways
	WC()->session->set( 'rmc_topup_checkout', true );
	WC()->session->set( 'rmc_topup_order_id', $order->get_id() );

	wp_send_json_success( [
		'checkout_url' => $order->get_checkout_payment_url(),
		'order_id'     => $order->get_id(),
	] );
}

/**
 * Create a pending WooCommerce order for a balance top-up (no product needed).
 */
function rmc_create_topup_order( int $user_id, float $pay_amount, string $pay_currency, float $pts_amount ) {
	$user = $user_id ? get_userdata( $user_id ) : false;

	$args = [];
	if ( $user_id ) {
		$args['customer_id'] = $user_id;
	}

	$order = wc_create_order( $args );
	if ( is_wp_error( $order ) ) {
		return $order;
	}

	$label = trim( (string) get_option( 'rm_currency_symbol', '' ) );
	$label = $label !== '' ? $label : __( 'Points', 'rm-plugin' );

	$item = new WC_Order_Item_Fee();
	// Name is plain "Balance top-up" — pts and cost are shown in the custom
	// order table rendered by rm_topup_replace_order_table() in currency.php.
	$item->set_name( __( 'Balance top-up', 'rm-plugin' ) );
	$item->set_amount( $pay_amount );
	$item->set_total( $pay_amount );
	$item->set_tax_class( '' );
	$item->set_tax_status( 'none' );
	$order->add_item( $item );

	if ( $user ) {
		$order->set_address( [
			'first_name' => $user->first_name,
			'last_name'  => $user->last_name,
			'email'      => $user->user_email,
		], 'billing' );
	}

	$order->update_meta_data( '_rmc_topup_order',        true );
	$order->update_meta_data( '_rmc_topup_pts_amount',   $pts_amount );
	$order->update_meta_data( '_rmc_topup_pay_currency', $pay_currency );

	$order->set_currency( $pay_currency );
	$order->set_prices_include_tax( false );
	$order->calculate_totals();
	$order->set_status( 'pending' );
	$order->save();

	return $order;
}

// ─────────────────────────────────────────────────────────────────────────────
// Credit balance when a product-free top-up order completes
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'woocommerce_order_status_completed', 'rmc_credit_balance_on_topup_order', 5 );
function rmc_credit_balance_on_topup_order( int $order_id ) : void {
	$order = wc_get_order( $order_id );
	if ( ! $order ) return;
	if ( ! $order->get_meta( '_rmc_topup_order' ) ) return;
	if ( $order->get_meta( '_rmc_balance_credited' ) ) return;

	$pts_amount = (float) $order->get_meta( '_rmc_topup_pts_amount' );
	$user_id    = (int) $order->get_user_id();

	if ( $pts_amount <= 0 || ! $user_id ) return;

	$note = sprintf(
		'Top-up order #%d (%s %s → %.2f pts)',
		$order_id,
		$order->get_currency(),
		number_format( $order->get_total(), 2 ),
		$pts_amount
	);

	if ( rmc_add_balance( $user_id, $pts_amount, $note ) ) {
		$order->update_meta_data( '_rmc_balance_credited', true );
		$order->save();
		$order->add_order_note( sprintf(
			__( 'RMC: %.2f points credited to user #%d.', 'rm-plugin' ),
			$pts_amount,
			$user_id
		) );
		if ( WC()->session ) {
			WC()->session->__unset( 'rmc_topup_checkout' );
			WC()->session->__unset( 'rmc_topup_order_id' );
		}
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// Clear the top-up session flag when user leaves checkout
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'template_redirect', 'rmc_maybe_clear_topup_session' );
function rmc_maybe_clear_topup_session() : void {
	if ( ! WC()->session || ! WC()->session->get( 'rmc_topup_checkout' ) ) return;

	$topup_order_id = (int) WC()->session->get( 'rmc_topup_order_id' );
	if ( $topup_order_id && is_wc_endpoint_url( 'order-pay' ) ) {
		if ( absint( get_query_var( 'order-pay' ) ) === $topup_order_id ) return;
	}

	if ( ! is_checkout() ) {
		WC()->session->__unset( 'rmc_topup_checkout' );
		WC()->session->__unset( 'rmc_topup_order_id' );
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// Legacy: product-based cart isolation helpers (kept if rm_top_up_product_id set)
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'woocommerce_add_to_cart', 'rm_isolate_top_up_in_cart', 10, 6 );
function rm_isolate_top_up_in_cart( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ) {
	$top_up_id = (int) get_option( 'rm_top_up_product_id' );
	if ( ! $top_up_id ) return;
	if ( (int) $product_id === $top_up_id ) {
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( $key !== $cart_item_key ) WC()->cart->remove_cart_item( $key );
		}
	} else {
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( (int) $item['product_id'] === $top_up_id ) WC()->cart->remove_cart_item( $key );
		}
	}
}

add_filter( 'woocommerce_cart_contents_count', 'rm_top_up_cart_count', 20 );
function rm_top_up_cart_count( $count ) {
	$top_up_id = (int) get_option( 'rm_top_up_product_id' );
	if ( ! $top_up_id ) return $count;
	foreach ( WC()->cart->get_cart() as $item ) {
		if ( $item['product_id'] === $top_up_id ) {
			$count -= $item['quantity'];
			$count += 1;
		}
	}
	return max( 0, $count );
}

add_filter( 'woocommerce_cart_item_quantity', 'rm_top_up_display_decimal_quantity', 10, 3 );
function rm_top_up_display_decimal_quantity( $product_quantity, $cart_item_key, $cart_item ) {
	$top_up_id = (int) get_option( 'rm_top_up_product_id' );
	if ( $top_up_id && $cart_item['product_id'] === $top_up_id ) {
		return number_format( (float) $cart_item['quantity'], 2, '.', '' );
	}
	return $product_quantity;
}
