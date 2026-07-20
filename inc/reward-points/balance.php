<?php
/**
 * RMC User Balance
 *
 * Manages the custom `rmc_user_balance` user meta that replaces SUMO Reward Points.
 * All balance read/write operations go through this file.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Get the current balance for a user.
 *
 * @param int $user_id  Defaults to the current user.
 * @return float
 */
function rmc_get_balance( int $user_id = 0 ) : float {
	if ( ! $user_id ) {
		$user_id = get_current_user_id();
	}
	if ( ! $user_id ) {
		return 0.0;
	}
	$raw = get_user_meta( $user_id, 'rmc_user_balance', true );
	return $raw !== '' ? (float) $raw : 0.0;
}

/**
 * Set the balance for a user to an exact value.
 *
 * @param int   $user_id
 * @param float $amount  Must be >= 0.
 * @return bool
 */
function rmc_set_balance( int $user_id, float $amount ) : bool {
	if ( ! $user_id || $amount < 0 ) {
		return false;
	}
	$amount = round( $amount, 2 );
	return (bool) update_user_meta( $user_id, 'rmc_user_balance', $amount );
}

/**
 * Add to a user's balance.
 *
 * @param int    $user_id
 * @param float  $amount    Positive value.
 * @param string $note      Optional log note.
 * @return bool
 */
function rmc_add_balance( int $user_id, float $amount, string $note = '' ) : bool {
	if ( ! $user_id || $amount <= 0 ) {
		return false;
	}
	$current = rmc_get_balance( $user_id );
	$new     = round( $current + $amount, 2 );
	$result  = rmc_set_balance( $user_id, $new );

	if ( $result ) {
		rmc_log_balance_change( $user_id, $amount, $current, $new, $note ?: 'credit' );
	}
	return $result;
}

/**
 * Deduct from a user's balance.
 *
 * @param int    $user_id
 * @param float  $amount    Positive value.
 * @param string $note      Optional log note.
 * @return bool  False if insufficient balance or write fails.
 */
function rmc_deduct_balance( int $user_id, float $amount, string $note = '' ) : bool {
	if ( ! $user_id || $amount <= 0 ) {
		return false;
	}
	$current = rmc_get_balance( $user_id );
	if ( $current < $amount ) {
		return false; // Insufficient funds
	}
	$new    = round( $current - $amount, 2 );
	$result = rmc_set_balance( $user_id, $new );

	if ( $result ) {
		rmc_log_balance_change( $user_id, -$amount, $current, $new, $note ?: 'debit' );
	}
	return $result;
}

/**
 * Check whether a user has at least $amount in their balance.
 *
 * @param float $amount
 * @param int   $user_id  Defaults to current user.
 * @return bool
 */
function rmc_has_sufficient_balance( float $amount, int $user_id = 0 ) : bool {
	return rmc_get_balance( $user_id ) >= $amount;
}

/**
 * Lightweight balance change logger stored in user meta as a JSON array.
 * Keeps only the 100 most recent entries to avoid unbounded growth.
 */
function rmc_log_balance_change( int $user_id, float $delta, float $before, float $after, string $note ) : void {
	$log = get_user_meta( $user_id, 'rmc_balance_log', true );
	$log = is_array( $log ) ? $log : [];

	$log[] = [
		'time'   => time(),
		'delta'  => $delta,
		'before' => $before,
		'after'  => $after,
		'note'   => $note,
	];

	// Keep only the last 100 entries
	if ( count( $log ) > 100 ) {
		$log = array_slice( $log, -100 );
	}

	update_user_meta( $user_id, 'rmc_balance_log', $log );
}

/**
 * Credit balance when a top-up order is marked complete.
 * Hooked to woocommerce_order_status_completed.
 */
add_action( 'woocommerce_order_status_completed', 'rmc_credit_balance_on_topup_complete', 10, 1 );

function rmc_credit_balance_on_topup_complete( int $order_id ) : void {
	$order     = wc_get_order( $order_id );
	$top_up_id = (int) get_option( 'rm_top_up_product_id' );

	if ( ! $order || ! $top_up_id ) {
		return;
	}

	// Product-free top-up orders are handled by rmc_credit_balance_on_topup_order()
	// in add-balance.php (priority 5, runs before this at priority 10).
	if ( $order->get_meta( '_rmc_topup_order' ) ) {
		return;
	}

	// Idempotency guard
	if ( $order->get_meta( '_rmc_balance_credited' ) ) {
		return;
	}

	$user_id     = (int) $order->get_user_id();
	$amount_paid = 0.0;

	foreach ( $order->get_items() as $item ) {
		if ( (int) $item->get_product_id() === $top_up_id ) {
			// The "quantity" IS the balance amount entered by the user
			$amount_paid += (float) $item->get_quantity();
		}
	}

	if ( $amount_paid <= 0 || ! $user_id ) {
		return;
	}

	// Currency conversion: if the order was paid in a non-base currency,
	// convert to base Points before crediting.
	$order_currency = $order->get_currency();
	$base_currency  = get_option( 'woocommerce_currency' );
	$credit_amount  = $amount_paid;

	if ( $order_currency !== $base_currency && function_exists( 'alg_wc_cs_get_currency_exchange_rate' ) ) {
		$rate = (float) alg_wc_cs_get_currency_exchange_rate( $order_currency );
		if ( $rate > 0 ) {
			$credit_amount = round( $amount_paid * $rate, 2 );
		}
	}

	$note = sprintf( 'Top-up order #%d (%s %s)', $order_id, $order_currency, number_format( $amount_paid, 2 ) );

	if ( rmc_add_balance( $user_id, $credit_amount, $note ) ) {
		$order->update_meta_data( '_rmc_balance_credited', true );
		$order->update_meta_data( '_rmc_credited_amount', $credit_amount );
		$order->save();
		$order->add_order_note(
			sprintf(
				__( 'RMC: %.2f points credited to user #%d (order currency: %s, base amount: %.2f)', 'rm-plugin' ),
				$credit_amount,
				$user_id,
				$order_currency,
				$amount_paid
			)
		);
	}
}

/**
 * Expose balance to WooCommerce session / AJAX for the add_balance page.
 */
add_action( 'wp_ajax_rmc_get_balance', 'rmc_ajax_get_balance' );
function rmc_ajax_get_balance() : void {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( [ 'message' => 'Not logged in' ], 401 );
	}
	wp_send_json_success( [ 'balance' => rmc_get_balance() ] );
}
