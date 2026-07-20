<?php
///// Marketplace

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>'
			     . esc_html__( 'Ragnarock Marketplace requires WooCommerce to be active.', 'rm-plugin' )
			     . '</p></div>';
		} );
		return;
	}

	// Always load post-type so rewrite endpoints remain registered
	require_once RM_PATH . 'inc/marketplace/post-type.php';
	RMP_Post_Type::init();

	// Marketplace features — can be disabled via Settings → General
	if ( get_option( 'rm_marketplace_enabled', true ) ) {
		require_once RM_PATH . 'inc/marketplace/api.php';
		require_once RM_PATH . 'inc/marketplace/endpoints.php';
		require_once RM_PATH . 'inc/marketplace/notifications.php';
		require_once RM_PATH . 'inc/marketplace/admin.php';
		require_once RM_PATH . 'inc/marketplace/withdraw.php';
		require_once RM_PATH . 'inc/marketplace/admin-withdraw.php';
require_once RM_PATH . 'inc/marketplace/admin-balance-manager.php';
require_once RM_PATH . 'inc/marketplace/kyc.php';
		RMP_API::init();
		RMP_Endpoints::init();
		RMP_Notifications::init();
		RMP_Admin::init();
		RMP_Withdraw::init();
		RMP_Withdraw_Admin::init();
	}
} );

//// My-acccount

require_once RM_PATH . 'inc/my-account/navigation.php';

//// Reward points / RMC balance

// Load currency switcher before balance.php — balance.php uses rmc_get_exchange_rate()
require_once RM_PATH . 'inc/reward-points/currency-switcher.php';

// Must load before other reward-points files
require_once RM_PATH . 'inc/reward-points/balance.php';

require_once RM_PATH . 'inc/reward-points/top-up.php';
require_once RM_PATH . 'inc/reward-points/add-balance.php';
require_once RM_PATH . 'inc/reward-points/currency.php';

//// WooCommerce

// Our own Virtual Balance gateway (no SUMO dependency)
require_once RM_PATH . 'inc/woocommerce/gateway-virtual-balance.php';
require_once RM_PATH . 'inc/woocommerce/payment-methods.php';
require_once RM_PATH . 'inc/woocommerce/add-to-cart.php';