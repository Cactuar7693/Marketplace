<?php
/**
 * Add-to-cart helpers.
 *
 * Uses rmc_user_balance instead of SUMO shortcodes.
 * Balance functions live in inc/reward-points/balance.php.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return the current user's balance as a plain float.
 * Wrapper kept for backward-compat if anything calls the old name.
 */
function rm_get_user_points_balance() : float {
	return rmc_get_balance();
}

/**
 * Check whether the current user can afford a product.
 *
 * @param WC_Product $product
 * @return bool
 */
function rm_user_can_afford_product( $product ) : bool {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	$price = (float) $product->get_price();
	return rmc_has_sufficient_balance( $price );
}
