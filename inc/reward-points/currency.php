<?php
/**
 * Currency handling for Ragnarock Platform.
 *
 * 1.  Registers PTS ("Points") as a proper WooCommerce currency.
 * 2.  Custom symbol override — uses `rm_currency_symbol` option so the admin
 *     can set any label (e.g. "Credits", "pts").  Works via a real WooCommerce
 *     filter, NOT a CSS trick.  The override is skipped on:
 *       – the top-up checkout popup / real payment areas (rm-has-topup body class)
 *       – order-received pages for top-up orders
 *     so payment processing always sees the true currency.
 * 3.  Currency switcher restricted to the top-up product only.
 * 4.  Top-up email notifications keep the currency the customer paid in.
 * 5.  Virtual Balance order emails show "Points" as symbol.
 */

defined( 'ABSPATH' ) || exit;

// ─────────────────────────────────────────────────────────────────────────────
// 1. Register PTS currency
// ─────────────────────────────────────────────────────────────────────────────

add_filter( 'woocommerce_currencies', 'rm_add_points_currency' );
function rm_add_points_currency( $currencies ) {
	$currencies['PTS'] = __( 'Points', 'rm-plugin' );
	return $currencies;
}

add_filter( 'woocommerce_currency_symbol', 'rm_points_currency_symbol', 10, 2 );
function rm_points_currency_symbol( $symbol, $currency ) {
	if ( $currency === 'PTS' ) {
		// Respect admin-configured custom label, fall back to "Points"
		$custom = trim( (string) get_option( 'rm_currency_symbol', '' ) );
		return $custom !== '' ? $custom : __( 'Points', 'rm-plugin' );
	}
	return $symbol;
}

// ─────────────────────────────────────────────────────────────────────────────
// 1b. Force PTS as the active currency everywhere EXCEPT top-up context.
//
//     Your WooCommerce base currency stays EUR. On the front-end we override
//     to PTS so all product prices display and process in Points.
//     Top-up orders keep the real currency the customer chose.
// ─────────────────────────────────────────────────────────────────────────────

add_filter( 'woocommerce_currency', 'rm_force_pts_currency', 99 );
function rm_force_pts_currency( $currency ) {
	if ( $currency === 'PTS' ) return $currency;

	// ── Always keep base currency (never PTS) in these contexts ──────────────

	// Admin pages (non-AJAX), cron, CLI
	if ( ( is_admin() && ! wp_doing_ajax() ) || defined( 'DOING_CRON' ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		return $currency;
	}

	// Top-up balance page — currency switcher needs real currency
	if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'add_balance' ) ) {
		return $currency;
	}

	// Top-up checkout (order-pay for a top-up order)
	if ( function_exists( 'rmc_checkout_is_topup' ) && rmc_checkout_is_topup() ) {
		return $currency;
	}

	// Top-up email rendering
	if ( ! empty( $GLOBALS['rm_is_topup_email'] ) ) {
		return $currency;
	}

	// All AJAX and REST: keep base currency so WC gateway/cart calculations work.
	// The currency symbol on checkout is replaced visually via CSS/JS (see below).
	if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return $currency;
	}

	// Checkout page (not order-received/view-order which also return true for is_checkout)
	if ( function_exists( 'is_checkout' ) && is_checkout()
		&& ! is_wc_endpoint_url( 'order-received' )
		&& ! is_wc_endpoint_url( 'view-order' )
	) {
		return $currency;
	}

	// ── Everything else: force PTS ───────────────────────────────────────────

	// Top-up checkout (order-pay) — keep real payment currency
	if ( function_exists( 'rmc_checkout_is_topup' ) && rmc_checkout_is_topup() ) {
		return $currency;
	}

	// order-pay page for a top-up order: keep real currency even if session expired
	if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) {
		$order_id = absint( get_query_var( 'order-pay' ) );
		if ( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order && $order->get_meta( '_rmc_topup_order' ) ) return $currency;
		}
	}

	// Top-up email rendering: keep payment currency
	if ( ! empty( $GLOBALS['rm_is_topup_email'] ) ) return $currency;

	return 'PTS';
}

// ─────────────────────────────────────────────────────────────────────────────
// 2. Custom symbol override for non-PTS currencies
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Helper: is the top-up product currently in the cart?
 */
function rm_cart_has_topup_product() : bool {
	static $cache = null;
	if ( $cache !== null ) return $cache;

	$top_up_id = (int) get_option( 'rm_top_up_product_id', 0 );
	if ( ! $top_up_id || is_null( WC()->cart ) ) {
		return $cache = false;
	}
	foreach ( WC()->cart->get_cart() as $item ) {
		if ( (int) $item['product_id'] === $top_up_id ) {
			return $cache = true;
		}
	}
	return $cache = false;
}

// ─────────────────────────────────────────────────────────────────────────────
// 3. (Product price reversion removed)
//    The built-in RMC currency switcher only affects the top-up form.
//    It never hooks product price filters, so no reversion is needed.
// ─────────────────────────────────────────────────────────────────────────────



// ─────────────────────────────────────────────────────────────────────────────
// 4. Body / table CSS classes for top-up context detection
// ─────────────────────────────────────────────────────────────────────────────

function rm_order_has_topup_product( $order_id ) : bool {
	$product_id = (int) get_option( 'rm_top_up_product_id' );
	if ( ! $product_id || ! $order_id ) return false;
	$order = wc_get_order( $order_id );
	if ( ! $order ) return false;
	foreach ( $order->get_items() as $item ) {
		if ( (int) $item->get_product_id() === $product_id ) return true;
	}
	// Also check the order meta set by the product-free flow
	return (bool) $order->get_meta( '_rmc_topup_order' );
}

add_filter( 'woocommerce_admin_order_list_table_class_name', function( $classes, $order ) {
	if ( rm_order_has_topup_product( $order->get_id() ) ) $classes[] = 'rm-has-topup';
	return $classes;
}, 10, 2 );

add_filter( 'body_class', function( $classes ) {
	if ( ! is_cart() && ! is_checkout() ) return $classes;
	if ( rm_cart_has_topup_product() ) $classes[] = 'rm-has-topup';
	return $classes;
} );

add_filter( 'body_class', function( $classes ) {
	if ( ! is_wc_endpoint_url( 'order-received' ) ) return $classes;
	$order_id = absint( get_query_var( 'order-received' ) );
	if ( $order_id && rm_order_has_topup_product( $order_id ) ) $classes[] = 'rm-has-topup';
	return $classes;
} );

add_filter( 'woocommerce_order_details_table_class', function( $classes, $order ) {
	if ( rm_order_has_topup_product( $order->get_id() ) ) $classes[] = 'rm-has-topup';
	return $classes;
}, 10, 2 );

add_filter( 'body_class', function( $classes ) {
	if ( ! is_wc_endpoint_url( 'view-order' ) ) return $classes;
	$order_id = absint( get_query_var( 'view-order' ) );
	if ( $order_id && rm_order_has_topup_product( $order_id ) ) $classes[] = 'rm-has-topup';
	return $classes;
} );

add_action( 'wp_footer', function() {
	$has_topup = rm_cart_has_topup_product();
	?>
	<script>
	( function() {
		var hasTopup = <?php echo $has_topup ? 'true' : 'false'; ?>;
		function updateCartClass() {
			var el = document.querySelector( '.header-cart-mini' );
			if ( ! el ) return;
			el.classList.toggle( 'rm-has-topup', hasTopup );
		}
		document.addEventListener( 'DOMContentLoaded', updateCartClass );
		jQuery( document ).on( 'wc_fragments_refreshed wc_fragments_loaded', updateCartClass );
	} )();
	</script>
	<?php
} );

// ─────────────────────────────────────────────────────────────────────────────
// 5. Email symbol handling
// ─────────────────────────────────────────────────────────────────────────────

// Virtual Balance orders → show "Points" (or custom label) in email
add_action( 'woocommerce_email_before_order_table', 'rm_email_maybe_add_points_symbol', 1, 4 );
function rm_email_maybe_add_points_symbol( $order, $sent_to_admin, $plain_text, $email ) {
	if ( ! $order instanceof WC_Abstract_Order ) return;
	if ( $order->get_payment_method() !== 'rmc_virtual_balance' ) return;
	add_filter( 'woocommerce_currency_symbol', 'rm_email_points_symbol', PHP_INT_MAX, 2 );
	add_filter( 'wc_price_args',              'rm_email_points_price_args', PHP_INT_MAX );
}

add_action( 'woocommerce_email_after_order_table', 'rm_email_maybe_remove_points_symbol', PHP_INT_MAX, 4 );
function rm_email_maybe_remove_points_symbol( $order, $sent_to_admin, $plain_text, $email ) {
	if ( ! $order instanceof WC_Abstract_Order ) return;
	if ( $order->get_payment_method() !== 'rmc_virtual_balance' ) return;
	remove_filter( 'woocommerce_currency_symbol', 'rm_email_points_symbol', PHP_INT_MAX );
	remove_filter( 'wc_price_args',              'rm_email_points_price_args', PHP_INT_MAX );
}

function rm_email_points_symbol( $symbol, $currency ) {
	$custom = trim( (string) get_option( 'rm_currency_symbol', '' ) );
	return $custom !== '' ? $custom : __( 'Points', 'rm-plugin' );
}

function rm_email_points_price_args( $args ) {
	$custom = trim( (string) get_option( 'rm_currency_symbol', '' ) );
	$args['currency_symbol'] = $custom !== '' ? $custom : __( 'Points', 'rm-plugin' );
	return $args;
}

// Top-up orders: set flag so rm_custom_symbol_override skips them
add_action( 'woocommerce_email_before_order_table', 'rm_email_topup_set_flag', 0, 4 );
function rm_email_topup_set_flag( $order, $sent_to_admin, $plain_text, $email ) {
	if ( ! $order instanceof WC_Abstract_Order ) return;
	if ( ! rm_order_has_topup_product( $order->get_id() ) ) return;
	$GLOBALS['rm_is_topup_email'] = true;
}

add_filter( 'woocommerce_mail_content', 'rm_email_strip_topup_intro' );
function rm_email_strip_topup_intro( $message ) {
	if ( empty( $GLOBALS['rm_is_topup_email'] ) ) return $message;
	$GLOBALS['rm_is_topup_email'] = false;
	$patterns = [
		'/<p[^>]*>.*?just to let you know[^<]*<\/p>/is',
		'/<p[^>]*>.*?order processing takes up to[^<]*<\/p>/is',
		'/<p[^>]*>.*?here[^<]*reminder[^<]*<\/p>/is',
		'/<p[^>]*>.*?we[^<]*received your order[^<]*<\/p>/is',
	];
	return preg_replace( $patterns, '', $message );
}

add_action( 'woocommerce_email_before_order_table', 'rm_email_topup_heading', 0, 4 );
function rm_email_topup_heading( $order, $sent_to_admin, $plain_text, $email ) {
	if ( ! $order instanceof WC_Abstract_Order ) return;
	if ( ! in_array( $email->id, [ 'customer_processing_order', 'customer_on_hold_order' ], true ) ) return;
	if ( ! rm_order_has_topup_product( $order->get_id() ) ) return;
	$email->heading                    = __( 'Thank you for topping up your balance!', 'rm-plugin' );
	$GLOBALS['rm_topup_email_heading'] = $email->heading;
}

add_filter( 'woocommerce_mail_content', 'rm_email_replace_topup_heading' );
function rm_email_replace_topup_heading( $message ) {
	if ( empty( $GLOBALS['rm_topup_email_heading'] ) ) return $message;
	$new_heading = $GLOBALS['rm_topup_email_heading'];
	$GLOBALS['rm_topup_email_heading'] = '';
	return preg_replace(
		'/<h[12][^>]*>.*?<\/h[12]>/is',
		'<h1 style="color:#7f54b3;font-family:\'Helvetica Neue\',Helvetica,Roboto,Arial,sans-serif;font-size:30px;font-weight:300;line-height:150%;margin:0;text-align:left;">'
			. esc_html( $new_heading ) . '</h1>',
		$message,
		1
	);
}

// ─────────────────────────────────────────────────────────────────────────────
// 6. Exchange-rate shortcode (top-up page only)
// ─────────────────────────────────────────────────────────────────────────────

add_shortcode( 'sumo_rate', 'get_sumo_exchange_rate_shortcode' );
function get_sumo_exchange_rate_shortcode() {
	$current_currency = function_exists( 'alg_get_current_currency_code' )
		? alg_get_current_currency_code()
		: get_woocommerce_currency();

	$rate   = function_exists( 'alg_wc_cs_get_currency_exchange_rate' )
		? (float) alg_wc_cs_get_currency_exchange_rate( $current_currency )
		: 1;
	$symbol = get_woocommerce_currency_symbol( $current_currency );

	echo '<div class="points-notice" style="margin-bottom:15px;">'
		. '<strong>'
		. sprintf(
			esc_html__( '1 Point = %1$s%2$s', 'woocommerce' ),
			esc_html( $symbol ),
			esc_html( number_format( $rate, 2 ) )
		)
		. '</strong>'
		. '</div>';
}

// ─────────────────────────────────────────────────────────────────────────────
// 6b. [rmc_rate] shortcode — live rate line, syncs with all currency switchers
//
//     Usage:  [rmc_rate]
//     Output: «1 pts = £ 0.86 GBP»  (updates instantly when switcher changes)
// ─────────────────────────────────────────────────────────────────────────────

add_shortcode( 'rmc_rate', 'rmc_rate_shortcode' );
function rmc_rate_shortcode() : string {
	$code   = rmc_get_current_currency();
	$rate   = rmc_get_exchange_rate( $code );
	$symbol = html_entity_decode( rmc_get_currency_symbol( $code ) );
	$label  = get_option( 'rm_points_label', '' );
	$label  = $label !== '' ? $label : __( 'pts', 'rm-plugin' );

	// Format the initial rate the same way the JS does (strip trailing zeros)
	$rate_formatted = rtrim( rtrim( number_format( $rate, 4, '.', '' ), '0' ), '.' );

	// The element uses class .rmc-rate-line so the shared JS in currency-switcher.php
	// can update every instance on the page without knowing how many there are.
	return sprintf(
		'<p class="rmc-rate-line" data-pts-label="%s" style="color:#888;font-size:.9em;margin:4px 0;">%s</p>',
		esc_attr( $label ),
		esc_html( '1 ' . $label . ' = ' . $symbol . ' ' . $rate_formatted . ' ' . $code )
	);
}

// ─────────────────────────────────────────────────────────────────────────────
// 7. Top-up order-pay page: replace the default WC order table.
//
//    The default table has "Product / Subtotal" columns which are empty for
//    fee-only orders, and shows the total in PTS (wrong for top-up).
//    We suppress the default table and render a clean replacement.
// ─────────────────────────────────────────────────────────────────────────────

/**
 * On the order-pay page for a top-up order, suppress the default WC order
 * review table and inject our own clean one.
 */
// ─────────────────────────────────────────────────────────────────────────────
// 7a. Order-pay page: hide the default WC shop_table and render our own.
//
//     remove_action from within the same hook only works if registered before
//     the target priority fires.  Hooking at priority 1 is correct, but some
//     WC versions call woocommerce_order_review as a plain function from the
//     template (not via do_action).  CSS suppression is the bulletproof way.
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'wp_head', 'rm_topup_order_pay_css' );
function rm_topup_order_pay_css() : void {
	if ( ! is_wc_endpoint_url( 'order-pay' ) ) return;
	$order_id = absint( get_query_var( 'order-pay' ) );
	if ( ! $order_id ) return;
	$order = wc_get_order( $order_id );
	if ( ! $order || ! $order->get_meta( '_rmc_topup_order' ) ) return;

	// Hide the default shop_table that WC always renders on order-pay
	echo '<style>
		#order_review > .shop_table,
		#order_review > table.shop_table { display: none !important; }
	</style>';
}

add_action( 'woocommerce_pay_order_before_payment', 'rm_topup_render_order_pay_table', 1 );
function rm_topup_render_order_pay_table() : void {
	$order_id = absint( get_query_var( 'order-pay' ) );
	if ( ! $order_id ) return;
	$order = wc_get_order( $order_id );
	if ( ! $order || ! $order->get_meta( '_rmc_topup_order' ) ) return;

	$label        = trim( (string) get_option( 'rm_currency_symbol', '' ) );
	$label        = $label !== '' ? $label : __( 'Points', 'rm-plugin' );
	$pts_amount   = (float) $order->get_meta( '_rmc_topup_pts_amount' );
	$pay_currency = (string) ( $order->get_meta( '_rmc_topup_pay_currency' ) ?: $order->get_currency() );
	$pay_amount   = (float) $order->get_total();
	$pay_symbol   = html_entity_decode( get_woocommerce_currency_symbol( $pay_currency ) );
	?>
	<table class="woocommerce-table rmc-topup-order-table" style="width:100%;margin-bottom:20px;border-collapse:collapse;">
		<tbody>
			<tr>
				<th style="text-align:left;padding:8px 0;"><?php esc_html_e( 'Balance top-up', 'rm-plugin' ); ?></th>
				<td style="text-align:right;padding:8px 0;">
					<?php echo esc_html( number_format( $pts_amount, 2 ) . ' ' . $label ); ?>
				</td>
			</tr>
			<tr>
				<th style="text-align:left;padding:8px 0;"><?php esc_html_e( 'Total', 'rm-plugin' ); ?></th>
				<td style="text-align:right;padding:8px 0;font-weight:600;">
					<?php echo esc_html( $pay_symbol . number_format( $pay_amount, 2 ) . ' ' . $pay_currency ); ?>
				</td>
			</tr>
		</tbody>
	</table>
	<?php
}

// ─────────────────────────────────────────────────────────────────────────────
// 7b. Order-detail page (view-order / thank-you):
//     Hide Product+Subtotal rows; show fee as "X pts" not currency amount.
// ─────────────────────────────────────────────────────────────────────────────

// CSS: hide the thead (Product/Total columns) and the empty tbody on topup orders
add_action( 'wp_head', 'rm_topup_order_detail_css' );
function rm_topup_order_detail_css() : void {
	$order_id = 0;
	if ( is_wc_endpoint_url( 'view-order' ) ) {
		$order_id = absint( get_query_var( 'view-order' ) );
	} elseif ( is_wc_endpoint_url( 'order-received' ) ) {
		$order_id = absint( get_query_var( 'order-received' ) );
	}
	if ( ! $order_id ) return;
	$order = wc_get_order( $order_id );
	if ( ! $order || ! $order->get_meta( '_rmc_topup_order' ) ) return;

	echo '<style>
		/* Topup order detail: hide Product header, empty tbody, and Subtotal row */
		.woocommerce-table--order-details thead,
		.woocommerce-table--order-details tbody,
		.woocommerce-table--order-details .woocommerce-table__product-name { display: none !important; }
		/* Keep tfoot visible but hide Subtotal row (has 0,00 value) */
		.woocommerce-table--order-details tfoot tr.order-subtotal { display: none !important; }
	</style>';
}

// Rewrite the fee row label in tfoot to show pts amount instead of currency amount
add_filter( 'woocommerce_get_order_item_totals', 'rm_topup_rewrite_order_totals', 10, 3 );
function rm_topup_rewrite_order_totals( array $totals, WC_Order $order, bool $tax_display ) : array {
	if ( ! $order->get_meta( '_rmc_topup_order' ) ) return $totals;

	$label        = trim( (string) get_option( 'rm_currency_symbol', '' ) );
	$label        = $label !== '' ? $label : __( 'Points', 'rm-plugin' );
	$pts_amount   = (float) $order->get_meta( '_rmc_topup_pts_amount' );
	$pay_currency = (string) ( $order->get_meta( '_rmc_topup_pay_currency' ) ?: $order->get_currency() );
	$pay_amount   = (float) $order->get_total();
	$pay_symbol   = html_entity_decode( get_woocommerce_currency_symbol( $pay_currency ) );

	// Build a clean replacement — remove everything, keep only what matters
	$clean = [];

	// "Balance top-up: 100 pts"
	$clean['rmc_topup'] = [
		'label' => __( 'Balance top-up', 'rm-plugin' ) . ':',
		'value' => esc_html( number_format( $pts_amount, 2 ) . ' ' . $label ),
	];

	// "Total: £86.43 GBP"
	$clean['order_total'] = [
		'label' => __( 'Total', 'rm-plugin' ) . ':',
		'value' => esc_html( $pay_symbol . number_format( $pay_amount, 2 ) . ' ' . $pay_currency ),
	];

	// Keep payment method row if present
	if ( isset( $totals['payment_method'] ) ) {
		$clean['payment_method'] = $totals['payment_method'];
	}

	return $clean;
}

// ─────────────────────────────────────────────────────────────────────────────
// 8. Top-up emails: show pts + real cost, suppress PTS on order total.
//
//    The order stores _rmc_topup_pts_amount and _rmc_topup_pay_currency.
//    We inject a summary before the WC order table, and force the email
//    to display the real payment currency (not PTS) for the order total.
// ─────────────────────────────────────────────────────────────────────────────

// ─────────────────────────────────────────────────────────────────────────────
// 8. Top-up emails: replace the entire WC order table with our own clean one.
//
//    WooCommerce renders three things between email_before_order_table and
//    email_after_order_table:
//      a) woocommerce_email_order_items   → the Product/Qty/Price table
//      b) woocommerce_email_order_details → fee rows / totals
//    We suppress both and output a single table:
//
//      Points to receive  |  50.00 pts
//      Cost               |  £43.22 GBP
//      Payment method     |  Cash on delivery
// ─────────────────────────────────────────────────────────────────────────────

// Step 1: before the WC table renders, suppress the items and totals actions
//         and output our table instead.
add_action( 'woocommerce_email_before_order_table', 'rm_topup_email_replace_table', 5, 4 );
function rm_topup_email_replace_table( $order, $sent_to_admin, $plain_text, $email ) : void {
	if ( ! $order instanceof WC_Order ) return;
	if ( ! $order->get_meta( '_rmc_topup_order' ) ) return;

	$label        = trim( (string) get_option( 'rm_currency_symbol', '' ) );
	$label        = $label !== '' ? $label : __( 'Points', 'rm-plugin' );
	$pts_amount   = (float) $order->get_meta( '_rmc_topup_pts_amount' );
	$pay_currency = (string) ( $order->get_meta( '_rmc_topup_pay_currency' ) ?: $order->get_currency() );
	$pay_amount   = (float) $order->get_total();
	$pay_symbol   = html_entity_decode( get_woocommerce_currency_symbol( $pay_currency ) );
	$pay_method   = $order->get_payment_method_title();

	if ( $pts_amount <= 0 ) return;

	if ( $plain_text ) {
		echo "\n";
		printf( "%-22s %s\n", __( 'Points to receive', 'rm-plugin' ) . ':', number_format( $pts_amount, 2 ) . ' ' . $label );
		printf( "%-22s %s\n", __( 'Cost', 'rm-plugin' ) . ':', $pay_symbol . number_format( $pay_amount, 2 ) . ' ' . $pay_currency );
		if ( $pay_method ) {
			printf( "%-22s %s\n", __( 'Payment method', 'rm-plugin' ) . ':', $pay_method );
		}
		echo "\n";
		return;
	}

	// HTML email — inline-styled to match WC email templates
	$border  = '1px solid #e5e5e5';
	$pad     = 'padding:12px 9px;';
	$label_s = $pad . 'border-bottom:' . $border . ';';
	$value_s = $pad . 'border-bottom:' . $border . ';font-weight:600;text-align:right;';
	$last_l  = $pad;
	$last_v  = $pad . 'font-weight:600;text-align:right;';

	// Build rows — payment method only if set
	$rows = '';

	$rows .= sprintf(
		'<tr><td style="%s">%s</td><td style="%s">%s</td></tr>',
		$label_s, esc_html__( 'Points to receive', 'rm-plugin' ),
		$value_s, esc_html( number_format( $pts_amount, 2 ) . ' ' . $label )
	);

	$rows .= sprintf(
		'<tr><td style="%s">%s</td><td style="%s">%s</td></tr>',
		( $pay_method ? $label_s : $last_l ), esc_html__( 'Cost', 'rm-plugin' ),
		( $pay_method ? $value_s : $last_v ), esc_html( $pay_symbol . number_format( $pay_amount, 2 ) . ' ' . $pay_currency )
	);

	if ( $pay_method ) {
		$rows .= sprintf(
			'<tr><td style="%s">%s</td><td style="%s">%s</td></tr>',
			$last_l, esc_html__( 'Payment method', 'rm-plugin' ),
			$last_v, esc_html( $pay_method )
		);
	}

	printf(
		'<table cellspacing="0" cellpadding="0" border="0"
			style="width:100%%;border:1px solid #e5e5e5;margin-bottom:24px;border-collapse:collapse;">%s</table>',
		$rows
	);
}

// Step 2: start output buffering immediately AFTER our table (priority 6).
//         The WC email template renders the items <table> directly in PHP
//         between these two hooks — there is no action to remove_action on.
//         ob_start() captures that output; ob_end_clean() discards it.
add_action( 'woocommerce_email_before_order_table', 'rm_topup_email_ob_start', 6, 4 );
function rm_topup_email_ob_start( $order, $sent_to_admin, $plain_text, $email ) : void {
	if ( ! $order instanceof WC_Order ) return;
	if ( ! $order->get_meta( '_rmc_topup_order' ) ) return;
	ob_start(); // capture everything the template renders until after_order_table
}

// Step 3: discard the buffered default WC table at the earliest opportunity.
add_action( 'woocommerce_email_after_order_table', 'rm_topup_email_ob_end', 1, 4 );
function rm_topup_email_ob_end( $order, $sent_to_admin, $plain_text, $email ) : void {
	if ( ! $order instanceof WC_Order ) return;
	if ( ! $order->get_meta( '_rmc_topup_order' ) ) return;
	if ( ob_get_level() > 0 ) {
		ob_end_clean(); // throw away the default items table
	}
}
