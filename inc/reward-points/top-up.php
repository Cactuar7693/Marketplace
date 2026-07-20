<?php
/**
 * Top-up balance page — My Account endpoint.
 *
 * Logic:
 *   - User picks how many POINTS they want (e.g. 50 pts)
 *   - 1 pt = 1 shop base currency (EUR)
 *   - Cost preview = pts × exchange_rate(selected_currency)
 *   - e.g. 50 pts in GBP = 50 × 0.86 = £43.00
 *   - Currency switcher only changes the payment currency, not the amount
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'top_up_add_endpoint' );
function top_up_add_endpoint() {
	add_rewrite_endpoint( 'add_balance', EP_PAGES );
}

add_action( 'woocommerce_account_add_balance_endpoint', 'top_up_balance' );
function top_up_balance() {

	if ( ! get_option( 'rm_topup_enabled', true ) ) {
		echo '<p>' . esc_html__( 'Top-up is currently unavailable.', 'rm-plugin' ) . '</p>';
		return;
	}

	$min     = (float) get_option( 'rm_min_amount', 1 );
	$max     = (float) get_option( 'rm_max_amount', 1000 );
	$balance = rmc_get_balance();
	$label   = trim( (string) get_option( 'rm_currency_symbol', '' ) );
	$label   = $label !== '' ? $label : __( 'Points', 'rm-plugin' );

	// Payment currency
	$base_currency    = rmc_get_base_currency();          // e.g. EUR
	$current_currency = rmc_get_current_currency();        // e.g. GBP

	// Rate: units of $current_currency per 1 base unit = cost per 1 point
	$rate = rmc_get_exchange_rate( $current_currency );    // float, e.g. 0.86

	// Raw symbol without HTML entities, for JS
	$currency_symbol_raw = html_entity_decode( get_woocommerce_currency_symbol( $current_currency ) );

	$nonce = wp_create_nonce( 'rmc_topup_nonce' );
	?>

	<div class="top-up-balance">

		<h2 class="top-up-balance__title">
			<?php esc_html_e( 'My Balance', 'rm-plugin' ); ?>
		</h2>

		<span class="user-balance">
			<?php echo esc_html( number_format( $balance, 2 ) . ' ' . $label ); ?>
		</span>

		<h6><?php esc_html_e( 'Top up balance', 'rm-plugin' ); ?></h6>

		<?php echo rmc_currency_switcher_html(); ?>

		<div id="rmc-topup-messages" style="display:none;"></div>

		<div class="top-up-balance__form">

			<!-- Points to purchase -->
			<div class="rmc-field">
				<label for="top-up-amount">
					<?php echo esc_html( sprintf( __( 'Amount (%s)', 'rm-plugin' ), $label ) ); ?>
				</label>
				<input
					type="number"
					id="top-up-amount"
					inputmode="numeric"
					value="10"
					min="<?php echo esc_attr( $min ); ?>"
					max="<?php echo esc_attr( $max ); ?>"
					step="1"
					class="qty"
				/>
			</div>

			<!-- Quick-amount buttons (points) -->
			<div class="top-up-balance__buttons">
				<button type="button" class="top-up-btn" data-value="10">10</button>
				<button type="button" class="top-up-btn" data-value="25">25</button>
				<button type="button" class="top-up-btn" data-value="50">50</button>
				<button type="button" class="top-up-btn" data-value="100">100</button>
			</div>

			<!-- Cost preview -->
			<div class="rmc-field rmc-topup-preview">
				<p id="rmc-rate-line" class="rmc-rate-line" data-pts-label="<?php echo esc_attr( $label ); ?>" style="color:#888;font-size:.9em;margin:4px 0;">
					<!-- filled by JS: "1 pts = £0.86 GBP" -->
				</p>
				<p id="rmc-cost-line">
					<?php esc_html_e( 'Cost:', 'rm-plugin' ); ?>
					<strong id="rmc-preview-cost">—</strong>
				</p>
			</div>

			<button type="button" class="button alt" id="rmc-topup-submit">
				<?php esc_html_e( 'Top up balance', 'rm-plugin' ); ?>
			</button>

		</div>
	</div>

	<?php if ( get_option( 'rm_withdraw_enabled', false ) ) : ?>
	<div class="rmp-withdraw-block">

		<?php
		// ── KYC block ────────────────────────────────────────────────────────
		$kyc_required = (bool) get_option( 'rm_kyc_enabled', false );
		$is_verified  = $kyc_required && rmc_user_is_verified();
		$is_guest     = ! is_user_logged_in();

		if ( $kyc_required ) :
			echo do_shortcode( '[kyc]' );
		endif;

		// Block the withdraw form if KYC is required but user is not verified
		if ( $kyc_required && ! $is_verified ) :
		?>
		<p class="woocommerce-info" style="margin-top:16px;">
			<?php esc_html_e( 'You must complete identity verification before submitting a withdrawal request.', 'rm-plugin' ); ?>
		</p>
		<?php else : // KYC not required OR user is verified — show the form ?>
		<h6><?php esc_html_e( 'Withdraw Balance', 'rm-plugin' ); ?></h6>
		<p><?php esc_html_e( 'Request a withdrawal from your balance to your bank account.', 'rm-plugin' ); ?></p>

		<div id="rmp-withdraw-messages" style="display:none;"></div>

		<form id="rmp-withdraw-form">
			<div class="rmp-withdraw-field">
				<label for="rmp-withdraw-amount">
					<?php esc_html_e( 'Amount to Withdraw', 'rm-plugin' ); ?> <abbr title="required">*</abbr>
				</label>
				<input type="number" id="rmp-withdraw-amount" name="amount"
					min="<?php echo esc_attr( get_option( 'rm_withdraw_min', 10 ) ); ?>"
					step="0.01" class="input-text" required />
				<small id="rmp-withdraw-balance-hint"></small>
			</div>
			<div class="rmp-withdraw-field">
				<label for="rmp-withdraw-bank"><?php esc_html_e( 'Bank Name', 'rm-plugin' ); ?> <abbr title="required">*</abbr></label>
				<input type="text" id="rmp-withdraw-bank" name="bank_name" class="input-text" required />
			</div>
			<div class="rmp-withdraw-field">
				<label for="rmp-withdraw-account-name"><?php esc_html_e( 'Account Holder Name', 'rm-plugin' ); ?> <abbr title="required">*</abbr></label>
				<input type="text" id="rmp-withdraw-account-name" name="account_name" class="input-text" required />
			</div>
			<div class="rmp-withdraw-field">
				<label for="rmp-withdraw-card"><?php esc_html_e( 'Card / Account Number', 'rm-plugin' ); ?> <abbr title="required">*</abbr></label>
				<input type="text" id="rmp-withdraw-card" name="card_number" class="input-text" required autocomplete="off" />
			</div>

			<div class="rmp-withdraw-field">
				<label for="rmp-withdraw-extra"><?php esc_html_e( 'Additional Information (optional)', 'rm-plugin' ); ?></label>
				<textarea id="rmp-withdraw-extra" name="extra_info" class="input-text" rows="3"
					placeholder="<?php esc_attr_e( 'SWIFT/BIC, IBAN, routing number, etc.', 'rm-plugin' ); ?>"></textarea>
			</div>
			<button type="submit" class="button alt" id="rmp-withdraw-submit">
				<?php esc_html_e( 'Request Withdrawal', 'rm-plugin' ); ?>
			</button>
		</form>
		<?php endif; // end KYC check ?>
	</div>
	<?php endif; ?>

	<script>
	jQuery( function( $ ) {

		// ── State ──────────────────────────────────────────────────────────────
		// rate  = units of payment currency per 1 point (= per 1 base EUR)
		// e.g.  EUR: rate=1.00, symbol="€"
		//       GBP: rate=0.86, symbol="£"
		//       UAH: rate=42.3, symbol="₴"
		var rate       = <?php echo wp_json_encode( $rate ); ?>;
		var currSymbol = <?php echo wp_json_encode( $currency_symbol_raw ); ?>;
		var currCode   = <?php echo wp_json_encode( $current_currency ); ?>;
		var ptsLabel   = <?php echo wp_json_encode( $label ); ?>;
		var nonce      = <?php echo wp_json_encode( $nonce ); ?>;
		var ajaxUrl    = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;

		// ── Preview ────────────────────────────────────────────────────────────
		function updatePreview() {
			var pts = parseFloat( $( '#top-up-amount' ).val() );

			// Rate line: "1 pts = £0.86 GBP"
			$( '#rmc-rate-line' ).text(
				'1 ' + ptsLabel + ' = ' + currSymbol + ' ' + rate.toFixed( 4 ).replace( /\.?0+$/, '' ) + ' ' + currCode
			);

			if ( isNaN( pts ) || pts <= 0 ) {
				$( '#rmc-preview-cost' ).text( '—' );
				return;
			}

			// Cost: pts × rate
			var cost = pts * rate;
			$( '#rmc-preview-cost' ).text( currSymbol + ' ' + cost.toFixed( 2 ) + ' ' + currCode );
		}

		// ── Shared helper: apply a currency update to this page's preview ──────
		function applyRateUpdate( newRate, newSymbol, newCode ) {
			rate       = parseFloat( newRate ) || 1;
			currSymbol = newSymbol;
			currCode   = newCode;
			updatePreview();
		}

		// ── React to any currency change on the page ───────────────────────────
		// The currency-switcher broadcasts 'rmc:currency_changed' on document
		// whenever the AJAX call succeeds — whether the switcher is in the header,
		// a widget, or this page itself.
		$( document ).on( 'rmc:currency_changed', function( e, data ) {
			applyRateUpdate( data.rate, data.symbol, data.code );
		} );

		// Legacy direct-call path — kept for back-compat.
		// Does NOT re-trigger the event (that would cause infinite recursion).
		window.rmcTopupUpdateRate = function( newRate, newSymbol, newCode ) {
			applyRateUpdate( newRate, newSymbol, newCode );
		};

		// ── Bindings ───────────────────────────────────────────────────────────
		updatePreview();

		$( '#top-up-amount' ).on( 'input change', updatePreview );

		// Quick-amount buttons — delegated so they work regardless of DOM timing
		$( document ).on( 'click', '.top-up-btn', function( e ) {
			e.preventDefault();
			$( '#top-up-amount' ).val( $( this ).data( 'value' ) ).trigger( 'change' );
		} );

		// ── Submit ─────────────────────────────────────────────────────────────
		$( '#rmc-topup-submit' ).on( 'click', function() {
			var $btn  = $( this );
			var pts   = parseFloat( $( '#top-up-amount' ).val() );
			var $msgs = $( '#rmc-topup-messages' );

			$msgs.hide().empty();

			if ( isNaN( pts ) || pts <= 0 ) {
				$msgs.html( '<p class="woocommerce-error"><?php echo esc_js( __( 'Please enter a valid amount.', 'rm-plugin' ) ); ?></p>' ).show();
				return;
			}

			$btn.prop( 'disabled', true ).text( '<?php echo esc_js( __( 'Processing…', 'rm-plugin' ) ); ?>' );

			// amount = points to credit; currency = what to charge in
			$.post( ajaxUrl, {
				action:   'rmc_topup_create_order',
				nonce:    nonce,
				amount:   pts,
				currency: currCode,
			} )
			.done( function( res ) {
				if ( res.success ) {
					window.location.href = res.data.checkout_url;
				} else {
					var msg = ( res.data && res.data.message )
						? res.data.message
						: '<?php echo esc_js( __( 'An error occurred. Please try again.', 'rm-plugin' ) ); ?>';
					$msgs.html( '<p class="woocommerce-error">' + msg + '</p>' ).show();
					$btn.prop( 'disabled', false ).text( '<?php echo esc_js( __( 'Top up balance', 'rm-plugin' ) ); ?>' );
				}
			} )
			.fail( function() {
				$msgs.html( '<p class="woocommerce-error"><?php echo esc_js( __( 'Network error. Please try again.', 'rm-plugin' ) ); ?></p>' ).show();
				$btn.prop( 'disabled', false ).text( '<?php echo esc_js( __( 'Top up balance', 'rm-plugin' ) ); ?>' );
			} );
		} );

	} );
	</script>

	<?php
}

// ── Product-level helpers (only when rm_top_up_product_id is set) ─────────────

add_filter( 'woocommerce_is_sold_individually', 'rm_top_up_allow_decimal_qty', 10, 2 );
function rm_top_up_allow_decimal_qty( $sold_individually, $product ) {
	$top_up_id = (int) get_option( 'rm_top_up_product_id' );
	return ( $top_up_id && $product->get_id() === $top_up_id ) ? false : $sold_individually;
}

add_filter( 'woocommerce_quantity_input_args', 'rm_top_up_quantity_input_args', 10, 2 );
function rm_top_up_quantity_input_args( $args, $product ) {
	$top_up_id = (int) get_option( 'rm_top_up_product_id' );
	if ( $top_up_id && $product->get_id() === $top_up_id ) {
		$args['step']      = 0.01;
		$args['min_value'] = 0.01;
	}
	return $args;
}

add_filter( 'wc_add_to_cart_message_html', 'rm_disable_top_up_notice', 10, 3 );
function rm_disable_top_up_notice( $message, $products, $show_qty ) {
	$top_up_id = (int) get_option( 'rm_top_up_product_id' );
	if ( $top_up_id ) {
		foreach ( $products as $product_id => $qty ) {
			if ( $product_id === $top_up_id ) return '';
		}
	}
	return $message;
}
