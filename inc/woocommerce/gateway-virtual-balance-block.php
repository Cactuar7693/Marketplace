<?php
/**
 * WooCommerce Blocks integration for RMC Virtual Balance Gateway.
 *
 * Registers our gateway with the Block checkout's JS payment registry.
 * Without this, the Block checkout ignores woocommerce_available_payment_gateways
 * entirely and falls back to its own list (showing COD, etc.).
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

class RMC_Virtual_Balance_Block_Integration extends AbstractPaymentMethodType {

	protected $name = 'rmc_virtual_balance';

	public function initialize() : void {
		$this->settings = get_option( 'woocommerce_rmc_virtual_balance_settings', [] );
	}

	public function is_active() : bool {
		// Always active — visibility controlled by our filter
		return true;
	}

	public function get_payment_method_script_handles() : array {
		$handle = 'rmc-virtual-balance-block';

		wp_register_script(
			$handle,
			plugins_url( 'gateway-virtual-balance-block.js', __FILE__ ),
			[ 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ],
			RM_VERSION,
			true
		);

		return [ $handle ];
	}

	public function get_payment_method_data() : array {
		$label   = trim( (string) get_option( 'rm_currency_symbol', '' ) );
		$label   = $label !== '' ? $label : __( 'Points', 'rm-plugin' );
		$balance = is_user_logged_in() ? rmc_get_balance() : 0.0;

		return [
			'title'       => $this->get_setting( 'title', __( 'Virtual Balance', 'rm-plugin' ) ),
			'description' => $this->get_setting( 'description', '' ),
			'label'       => $label,
			'balance'     => number_format( $balance, 2 ),
			'topup_url'   => wc_get_endpoint_url( 'add_balance', '', wc_get_page_permalink( 'myaccount' ) ),
		];
	}
}
