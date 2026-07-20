<?php
/**
 * RMC Virtual Balance Payment Gateway
 *
 * Works with both Classic and Block checkout.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'woocommerce_payment_gateways', 'rmc_add_virtual_balance_gateway' );

function rmc_add_virtual_balance_gateway( array $gateways ) : array {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return $gateways;
	}

	if ( ! class_exists( 'RMC_Virtual_Balance_Gateway' ) ) {

		class RMC_Virtual_Balance_Gateway extends WC_Payment_Gateway {

			public function __construct() {
				$this->id                 = 'rmc_virtual_balance';
				$this->method_title       = __( 'Virtual Balance', 'rm-plugin' );
				$this->method_description = __( 'Pay using the customer\'s Points balance.', 'rm-plugin' );
				$this->has_fields         = true;
				$this->supports           = [ 'products' ];

				$this->init_form_fields();
				$this->init_settings();

				$this->enabled     = $this->get_option( 'enabled', 'yes' );
				$this->title       = $this->get_option( 'title', __( 'Virtual Balance', 'rm-plugin' ) );
				$this->description = $this->get_option( 'description', '' );

				add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, [ $this, 'process_admin_options' ] );

				// Store PTS total when order is created (classic + block checkout)
				add_action( 'woocommerce_checkout_create_order', [ $this, 'store_pts_total_on_order' ], 10, 2 );

				// Block checkout: validate balance before order is processed
				add_action( 'woocommerce_store_api_checkout_update_order_from_request', [ $this, 'block_validate_balance' ], 10, 2 );
			}

			public function init_form_fields() : void {
				$this->form_fields = [
					'enabled'     => [
						'title'   => __( 'Enable/Disable', 'rm-plugin' ),
						'type'    => 'checkbox',
						'label'   => __( 'Enable Virtual Balance gateway', 'rm-plugin' ),
						'default' => 'yes',
					],
					'title'       => [
						'title'    => __( 'Title', 'rm-plugin' ),
						'type'     => 'text',
						'default'  => __( 'Virtual Balance', 'rm-plugin' ),
						'desc_tip' => true,
					],
					'description' => [
						'title'   => __( 'Description', 'rm-plugin' ),
						'type'    => 'textarea',
						'default' => '',
					],
				];
			}

			/** Always available — visibility controlled by payment-methods.php filter */
			public function is_available() : bool {
				return true;
			}

			/** Classic checkout: payment fields display */
			public function payment_fields() : void {
				$label   = rmc_get_pts_label();
				$balance = is_user_logged_in() ? rmc_get_balance() : 0.0;
				$pts     = $this->get_cart_pts_total();

				printf(
					'<p class="rmc-balance-checkout">%s <strong>%s</strong></p>',
					esc_html__( 'Your balance:', 'rm-plugin' ),
					esc_html( number_format( $balance, 2 ) . ' ' . $label )
				);

				if ( $pts > 0 ) {
					printf(
						'<p class="rmc-balance-checkout">%s <strong>%s</strong></p>',
						esc_html__( 'Order cost:', 'rm-plugin' ),
						esc_html( number_format( $pts, 2 ) . ' ' . $label )
					);
				}

				if ( $pts > 0 && $balance < $pts ) {
					printf(
						'<p class="rmc-balance-notice" style="color:#c0392b;">'
						. esc_html__( 'Insufficient balance. You need %1$s more %2$s.', 'rm-plugin' )
						. ' <a href="%3$s">' . esc_html__( 'Top up now →', 'rm-plugin' ) . '</a></p>',
						esc_html( number_format( $pts - $balance, 2 ) ),
						esc_html( $label ),
						esc_url( wc_get_endpoint_url( 'add_balance', '', wc_get_page_permalink( 'myaccount' ) ) )
					);
				}

				if ( $this->description ) {
					echo '<p>' . wp_kses_post( $this->description ) . '</p>';
				}
			}

			/** Classic checkout: validate before order creation */
			public function validate_fields() : bool {
				if ( ! is_user_logged_in() ) {
					return true;
				}

				$pts     = $this->get_cart_pts_total();
				$balance = rmc_get_balance();
				$label   = rmc_get_pts_label();

				if ( $pts > 0 && $balance < $pts ) {
					wc_add_notice(
						sprintf(
							__( 'Insufficient balance. You have %1$s %3$s but need %2$s %3$s. <a href="%4$s">Top up now</a>.', 'rm-plugin' ),
							number_format( $balance, 2 ),
							number_format( $pts, 2 ),
							$label,
							esc_url( wc_get_endpoint_url( 'add_balance', '', wc_get_page_permalink( 'myaccount' ) ) )
						),
						'error'
					);
					return false;
				}

				return true;
			}

			/**
			 * Block checkout: validate balance.
			 * Fires before payment is processed. Throw an exception to block the order.
			 */
			public function block_validate_balance( $order, $request ) : void {
				if ( $order->get_payment_method() !== $this->id ) {
					return;
				}

				$user_id = (int) $order->get_user_id();
				$balance = rmc_get_balance( $user_id );
				$pts     = (float) $order->get_meta( '_rmc_pts_total' );
				if ( $pts <= 0 ) {
					$pts = (float) $order->get_total();
				}
				$label = rmc_get_pts_label();

				if ( $balance < $pts ) {
					throw new \Exception(
						sprintf(
							__( 'Insufficient balance. You have %1$s %3$s but need %2$s %3$s.', 'rm-plugin' ),
							number_format( $balance, 2 ),
							number_format( $pts, 2 ),
							$label
						)
					);
				}
			}

			/**
			 * Store PTS cart total on the order.
			 * Runs for every order but the value is only used by our gateway.
			 * We store it for all orders so it's available even if the payment
			 * method hasn't been resolved yet on the order object.
			 */
			public function store_pts_total_on_order( $order, $data ) : void {
				if ( ! WC()->cart ) return;

				$pts_total = 0.0;
				foreach ( WC()->cart->get_cart() as $item ) {
					$pts_total += (float) $item['line_total'];
				}
				$order->update_meta_data( '_rmc_pts_total', round( $pts_total, 2 ) );
			}

			/**
			 * Deduct PTS balance and complete the order.
			 */
			public function process_payment( $order_id ) : array {
				$order   = wc_get_order( $order_id );
				$user_id = (int) $order->get_user_id();
				$label   = rmc_get_pts_label();

				// Use WC's payment_complete() which properly transitions the order
				// and fires all necessary hooks (stock reduction, emails, etc.).
				// Balance is deducted by rmc_deduct_on_status_change when the order
				// reaches the admin-configured target status.
				$order->payment_complete();

				// If target is "completed", move there now; otherwise leave at "processing".
				if ( get_option( 'rmc_vb_order_status', 'completed' ) === 'completed' ) {
					$order->update_status( 'completed' );
				}

				if ( WC()->cart ) {
					WC()->cart->empty_cart();
				}

				return [
					'result'   => 'success',
					'redirect' => $this->get_return_url( $order ),
				];
			}

			private function get_cart_pts_total() : float {
				if ( ! WC()->cart ) return 0.0;
				$total = 0.0;
				foreach ( WC()->cart->get_cart() as $item ) {
					$total += (float) $item['line_total'];
				}
				return round( $total, 2 );
			}
		}
	}

	$gateways[] = 'RMC_Virtual_Balance_Gateway';
	return $gateways;
}

// ── Blocks integration ────────────────────────────────────────────────────────

add_action( 'woocommerce_blocks_loaded', 'rmc_register_virtual_balance_block_support' );
function rmc_register_virtual_balance_block_support() : void {
	if ( ! class_exists( 'Automattic\\WooCommerce\\Blocks\\Payments\\Integrations\\AbstractPaymentMethodType' ) ) {
		return;
	}

	require_once plugin_dir_path( __FILE__ ) . 'gateway-virtual-balance-block.php';

	add_action(
		'woocommerce_blocks_payment_method_type_registration',
		function( $registry ) {
			$registry->register( new RMC_Virtual_Balance_Block_Integration() );
		}
	);
}

// ── Shared helper ─────────────────────────────────────────────────────────────

function rmc_get_pts_label() : string {
	$label = trim( (string) get_option( 'rm_currency_symbol', '' ) );
	return $label !== '' ? $label : __( 'Points', 'rm-plugin' );
}

// ── Force PTS as order currency for Virtual Balance orders ──────────────────────
// The woocommerce_currency filter returns EUR during REST/AJAX (needed for gateway
// availability), but the order itself must be stored with PTS currency so all
// order screens, emails, and admin show Points.
add_action( 'woocommerce_checkout_create_order', 'rmc_force_order_currency_pts', 20, 2 );
function rmc_force_order_currency_pts( $order, $data ) : void {
	$method = is_array( $data ) ? ( $data['payment_method'] ?? '' ) : ( is_object( $data ) && method_exists( $data, 'get_param' ) ? $data->get_param( 'payment_method' ) : '' );
	if ( $method !== 'rmc_virtual_balance' ) return;
	$order->set_currency( 'PTS' );
}

// Also handle Block checkout which may set order currency separately
add_filter( 'woocommerce_order_get_currency', 'rmc_filter_order_currency_pts', 10, 2 );
function rmc_filter_order_currency_pts( string $currency, WC_Order $order ) : string {
	if ( $order->get_payment_method() === 'rmc_virtual_balance' ) {
		return 'PTS';
	}
	return $currency;
}

// ── Balance deduction on order status change ──────────────────────────────────
//
// Deducts rmc_user_balance when the order reaches the admin-configured status.
// Default: "processing". Also triggers on "completed" if that's the setting.
// Idempotency: _rmc_balance_deducted meta prevents double-deduction.

add_action( 'woocommerce_order_status_completed', 'rmc_deduct_on_order_completed' );
/**
 * Deduct balance when order is completed.
 * This is the ONLY trigger — regardless of what status is set after payment.
 * The "order status after payment" setting controls whether the order goes to
 * processing (admin reviews, then manually completes) or completed instantly.
 * Either way, balance is only taken when the order actually reaches "completed".
 */
function rmc_deduct_on_order_completed( int $order_id ) : void {
	$order = wc_get_order( $order_id );
	if ( ! $order ) return;

	if ( $order->get_payment_method() !== 'rmc_virtual_balance' ) return;
	if ( $order->get_meta( '_rmc_balance_deducted' ) ) return;

	$user_id = (int) $order->get_user_id();
	$label   = rmc_get_pts_label();

	$pts = (float) $order->get_meta( '_rmc_pts_total' );
	if ( $pts <= 0 ) {
		$pts = 0.0;
		foreach ( $order->get_items() as $item ) {
			$pts += (float) $item->get_total();
		}
		$pts = round( $pts, 2 );
	}

	if ( $pts <= 0 || ! $user_id ) return;

	if ( ! rmc_deduct_balance( $user_id, $pts, 'order #' . $order_id ) ) {
		$order->add_order_note( sprintf(
			__( 'RMC: Balance deduction FAILED — %.2f %s required, user #%d has insufficient balance.', 'rm-plugin' ),
			$pts, $label, $user_id
		) );
		return;
	}

	$order->update_meta_data( '_rmc_balance_deducted', true );
	$order->save();
	$order->add_order_note( sprintf(
		__( 'RMC: %.2f %s deducted from user #%d. Remaining balance: %.2f.', 'rm-plugin' ),
		$pts, $label, $user_id, rmc_get_balance( $user_id )
	) );
}

// ── Checkout: replace currency symbol with PTS label via CSS/JS ───────────────
// The checkout page keeps base currency (EUR) for WC internals to work correctly.
// We visually replace the symbol so the customer sees Points, not €.
// Targets both Classic and Block checkout.

add_action( 'wp_footer', 'rmc_checkout_symbol_replace' );
function rmc_checkout_symbol_replace() : void {
	if ( ! is_checkout() ) return;
	if ( is_wc_endpoint_url( 'order-received' ) ) return;

	$label       = rmc_get_pts_label();
	$base_symbol = html_entity_decode( get_woocommerce_currency_symbol( get_option( 'woocommerce_currency' ) ) );
	?>
	<script>
	( function() {
		var label      = <?php echo wp_json_encode( $label ); ?>;
		var baseSymbol = <?php echo wp_json_encode( $base_symbol ); ?>;

		// Build a regex that matches the base symbol wherever it appears in a price string.
		// Escape any regex-special characters in the symbol (e.g. $, £, ¥).
		function escapeRegex( s ) {
			return s.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
		}
		var symRegex = new RegExp( escapeRegex( baseSymbol ), 'g' );

		function replaceSymbols() {

			// ── Classic checkout: symbol is in its own <span> ─────────────────
			document.querySelectorAll( '.woocommerce-Price-currencySymbol' ).forEach( function( el ) {
				if ( el.dataset.rmcDone ) return;
				el.dataset.rmcDone = '1';
				el.textContent = label;
			} );

			// ── Block checkout: full price string with no symbol span ─────────
			// Selector covers totals, order summary, cart lines in the block.
			var blockSelectors = [
				'.wc-block-formatted-money-amount',
				'.wc-block-components-formatted-money-amount',
				'.wc-block-components-totals-item__value',
				'.wc-block-cart-item__total .wc-block-formatted-money-amount',
			].join( ',' );

			document.querySelectorAll( blockSelectors ).forEach( function( el ) {
				// Only touch text nodes — don't break child elements
				if ( el.dataset.rmcDone ) return;
				var original = el.innerHTML;
				var replaced = original.replace( symRegex, label );
				if ( replaced !== original ) {
					el.innerHTML = replaced;
					el.dataset.rmcDone = '1';
				}
			} );
		}

		// Run immediately and on DOM ready
		replaceSymbols();
		document.addEventListener( 'DOMContentLoaded', replaceSymbols );

		// Watch for Block checkout re-renders (address change, coupon, etc.)
		var observer = new MutationObserver( function( mutations ) {
			// Clear done flags on mutated nodes so they get re-processed
			mutations.forEach( function( m ) {
				m.addedNodes.forEach( function( node ) {
					if ( node.querySelectorAll ) {
						node.querySelectorAll( '[data-rmc-done]' ).forEach( function( el ) {
							delete el.dataset.rmcDone;
						} );
					}
				} );
			} );
			replaceSymbols();
		} );

		document.addEventListener( 'DOMContentLoaded', function() {
			observer.observe( document.body, { childList: true, subtree: true } );
		} );
	} )();
	</script>
	<?php
}
