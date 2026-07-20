<?php
/**
 * RMC Currency Switcher
 */

defined( 'ABSPATH' ) || exit;

// ─────────────────────────────────────────────────────────────────────────────
// Constants
// ─────────────────────────────────────────────────────────────────────────────

define( 'RMC_CS_COOKIE',      'rmc_currency' );
define( 'RMC_CS_TRANSIENT',   'rmc_exchange_rates' );
define( 'RMC_CS_CACHE_HOURS', 6 );           // refresh rates every 6 h
define( 'RMC_CS_API',         'https://api.frankfurter.app/latest' );

// ─────────────────────────────────────────────────────────────────────────────
// 1. Base currency
// ─────────────────────────────────────────────────────────────────────────────

function rmc_get_base_currency() : string {
	// Always the WC option — never PTS (that's our virtual currency).
	$base = get_option( 'woocommerce_currency', 'EUR' );
	return $base === 'PTS' ? 'EUR' : $base;
}

// ─────────────────────────────────────────────────────────────────────────────
// 2. Available currencies (admin-configured)
//
//    Stored as option 'rmc_topup_currencies' — a comma-separated list of
//    ISO codes, e.g. "EUR,USD,UAH,PLN".
//    Base currency is always included.
// ─────────────────────────────────────────────────────────────────────────────

function rmc_get_available_currencies() : array {
	$base      = rmc_get_base_currency();
	$raw       = get_option( 'rmc_topup_currencies', $base );
	$codes     = array_filter( array_map( 'trim', explode( ',', strtoupper( $raw ) ) ) );
	$codes[]   = $base;
	$codes     = array_unique( $codes );

	$all_names = rmc_all_currency_names();
	$result    = [];
	foreach ( $codes as $code ) {
		$result[ $code ] = $all_names[ $code ] ?? $code;
	}
	ksort( $result );
	return $result;
}

// ─────────────────────────────────────────────────────────────────────────────
// 3. Current currency (cookie-based, frontend only)
// ─────────────────────────────────────────────────────────────────────────────

function rmc_get_current_currency() : string {
	$available = array_keys( rmc_get_available_currencies() );
	$base      = rmc_get_base_currency();

	// 1. Cookie (most reliable — persists across requests)
	if ( ! empty( $_COOKIE[ RMC_CS_COOKIE ] ) ) {
		$code = strtoupper( sanitize_text_field( $_COOKIE[ RMC_CS_COOKIE ] ) );
		if ( in_array( $code, $available, true ) ) {
			return $code;
		}
	}

	// 2. WC session fallback (catches the case where cookie was set this request)
	if ( function_exists( 'WC' ) && WC()->session ) {
		$code = strtoupper( (string) WC()->session->get( 'rmc_currency', '' ) );
		if ( $code && in_array( $code, $available, true ) ) {
			// Write it back to cookie so future requests use the fast path
			$_COOKIE[ RMC_CS_COOKIE ] = $code;
			return $code;
		}
	}

	return $base;
}

function rmc_set_current_currency( string $code ) : void {
	$code = strtoupper( sanitize_text_field( $code ) );
	if ( ! in_array( $code, array_keys( rmc_get_available_currencies() ), true ) ) {
		return;
	}

	$expire   = time() + 30 * DAY_IN_SECONDS;
	$path     = COOKIEPATH ?: '/';
	$domain   = ''; // Empty = current domain; avoids cross-subdomain issues
	$secure   = is_ssl();

	if ( PHP_VERSION_ID >= 70300 ) {
		setcookie( RMC_CS_COOKIE, $code, [
			'expires'  => $expire,
			'path'     => $path,
			'domain'   => $domain,
			'samesite' => 'Lax',
			'secure'   => $secure,
			'httponly' => false,
		] );
	} else {
		setcookie( RMC_CS_COOKIE, $code, $expire, $path, $domain, $secure );
	}

	// Update superglobal so the same request reads the new value immediately
	$_COOKIE[ RMC_CS_COOKIE ] = $code;

	// Also persist in WC session so server-side reads it on the very next page load
	// even if the browser doesn't send the new cookie in time (rare but possible).
	if ( function_exists( 'WC' ) && WC()->session ) {
		WC()->session->set( 'rmc_currency', $code );
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// 4. AJAX: set currency from dropdown change
// ─────────────────────────────────────────────────────────────────────────────

add_action( 'wp_ajax_rmc_set_currency',        'rmc_ajax_set_currency' );
add_action( 'wp_ajax_nopriv_rmc_set_currency', 'rmc_ajax_set_currency' );

function rmc_ajax_set_currency() : void {
	check_ajax_referer( 'rmc_cs_nonce', 'nonce' );

	$code = isset( $_POST['currency'] ) ? strtoupper( sanitize_text_field( $_POST['currency'] ) ) : '';
	rmc_set_current_currency( $code );

	$rate   = rmc_get_exchange_rate( $code );
	$symbol = rmc_get_currency_symbol( $code );

	wp_send_json_success( [
		'currency' => $code,
		'rate'     => $rate,
		'symbol'   => html_entity_decode( $symbol ),
	] );
}

// ─────────────────────────────────────────────────────────────────────────────
// 5. Exchange rates — fetched from Frankfurter, cached 6 h
// ─────────────────────────────────────────────────────────────────────────────

function rmc_fetch_exchange_rates( bool $force = false ) : array {
	if ( ! $force ) {
		$cached = get_transient( RMC_CS_TRANSIENT );
		if ( is_array( $cached ) && ! empty( $cached ) ) {
			return $cached;
		}
	}

	$base = rmc_get_base_currency();
	$url  = add_query_arg( 'from', $base, RMC_CS_API );

	$response = wp_remote_get( $url, [
		'timeout'    => 10,
		'user-agent' => 'RMC-Plugin/1.0 (WordPress; ' . home_url() . ')',
	] );

	if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
		// On failure return last cached value if any, else empty
		$stale = get_option( 'rmc_exchange_rates_backup', [] );
		return is_array( $stale ) ? $stale : [];
	}

	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	$rates = isset( $body['rates'] ) && is_array( $body['rates'] ) ? $body['rates'] : [];

	// Base currency always 1:1
	$rates[ $base ] = 1.0;

	if ( ! empty( $rates ) ) {
		set_transient( RMC_CS_TRANSIENT, $rates, RMC_CS_CACHE_HOURS * HOUR_IN_SECONDS );
		// Persist a backup in case future fetches fail
		update_option( 'rmc_exchange_rates_backup', $rates, false );
		update_option( 'rmc_exchange_rates_updated', time(), false );
	}

	return $rates;
}

/**
 * Get the exchange rate for one currency.
 */
function rmc_get_exchange_rate( string $code ) : float {
	$code  = strtoupper( $code );
	$base  = rmc_get_base_currency();
	if ( $code === $base ) return 1.0;

	$rates = rmc_fetch_exchange_rates();
	return isset( $rates[ $code ] ) ? (float) $rates[ $code ] : 1.0;
}

// Scheduled refresh via WP-Cron
add_action( 'rmc_refresh_exchange_rates', function() {
	rmc_fetch_exchange_rates( true );
} );

add_action( 'init', function() {
	if ( ! wp_next_scheduled( 'rmc_refresh_exchange_rates' ) ) {
		wp_schedule_event( time(), 'sixhours', 'rmc_refresh_exchange_rates' );
	}
} );

add_filter( 'cron_schedules', function( $schedules ) {
	$schedules['sixhours'] = [
		'interval' => 6 * HOUR_IN_SECONDS,
		'display'  => __( 'Every 6 Hours', 'rm-plugin' ),
	];
	return $schedules;
} );

// ─────────────────────────────────────────────────────────────────────────────
// 6. Currency symbol helper
//    Uses WooCommerce's own symbol list — no duplication needed.
// ─────────────────────────────────────────────────────────────────────────────

function rmc_get_currency_symbol( string $code ) : string {
	return get_woocommerce_currency_symbol( $code );
}

// ─────────────────────────────────────────────────────────────────────────────
// 7. Dropdown UI — rendered on the top-up page
// ─────────────────────────────────────────────────────────────────────────────

function rmc_currency_switcher_html() : string {
	$currencies = rmc_get_available_currencies();
	$current    = rmc_get_current_currency();
	$nonce      = wp_create_nonce( 'rmc_cs_nonce' );

	if ( count( $currencies ) <= 1 ) {
		return ''; // Only one currency configured — no switcher needed
	}

	$options = '';
	foreach ( $currencies as $code => $name ) {
		$symbol   = html_entity_decode( rmc_get_currency_symbol( $code ) );
		$rate     = rmc_get_exchange_rate( $code );
		$selected = selected( $current, $code, false );
		$options .= sprintf(
			'<option value="%s" data-symbol="%s" data-rate="%s" %s>%s (%s)</option>',
			esc_attr( $code ),
			esc_attr( $symbol ),
			esc_attr( $rate ),
			$selected,
			esc_html( $code ),
			esc_html( $name )
		);
	}

	// Enqueue the external JS + pass PHP data once per page load.
	// wp_enqueue_script is idempotent — safe to call from a shortcode or
	// from rmc_currency_switcher_html() no matter how many times it runs.
	rmc_enqueue_currency_switcher_script( $nonce );

	ob_start();
	?>
	<div class="rmc-currency-switcher" style="margin-bottom:12px;">
		<label style="font-weight:600;margin-right:8px;">
			<?php esc_html_e( 'Pay in:', 'rm-plugin' ); ?>
		</label>
		<select class="rmc-currency-select" name="rmc_currency">
			<?php echo $options; // phpcs:ignore ?>
		</select>
		<span class="rmc-cs-status" style="margin-left:8px;font-size:.85em;color:#888;"></span>
	</div>
	<?php
	return ob_get_clean();
}


// ─────────────────────────────────────────────────────────────────────────────
// 8. Admin settings: currencies to offer + manual rate refresh
// ─────────────────────────────────────────────────────────────────────────────

// rmc_topup_currencies registered in admin/settings.php under rm_top_up_tab

// Handle manual refresh via admin POST
add_action( 'admin_post_rmc_refresh_rates', 'rmc_admin_refresh_rates' );
function rmc_admin_refresh_rates() : void {
	if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Forbidden' );
	check_admin_referer( 'rmc_refresh_rates' );
	rmc_fetch_exchange_rates( true );
	wp_safe_redirect( add_query_arg( 'rmc_rates_refreshed', '1', wp_get_referer() ) );
	exit;
}

add_action( 'admin_notices', function() {
	if ( isset( $_GET['rmc_rates_refreshed'] ) ) {
		$updated = get_option( 'rmc_exchange_rates_updated' );
		echo '<div class="notice notice-success is-dismissible"><p>'
			. sprintf(
				esc_html__( 'Exchange rates refreshed successfully. Last update: %s', 'rm-plugin' ),
				$updated ? esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $updated ) ) : '—'
			)
			. '</p></div>';
	}
} );

// ─────────────────────────────────────────────────────────────────────────────
// 9. Backward-compat shims for alg_* functions
//    These let the rest of the plugin call alg_* and get our data.
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'alg_get_current_currency_code' ) ) {
	function alg_get_current_currency_code() : string {
		return rmc_get_current_currency();
	}
}

if ( ! function_exists( 'alg_wc_cs_get_currency_exchange_rate' ) ) {
	/**
	 * @param string $currency_code  ISO code
	 * @return float  Units of $currency_code per 1 base currency unit.
	 */
	function alg_wc_cs_get_currency_exchange_rate( string $currency_code ) : float {
		return rmc_get_exchange_rate( $currency_code );
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// 10. Full currency name lookup (subset — WC doesn't expose this in a flat list)
// ─────────────────────────────────────────────────────────────────────────────

function rmc_all_currency_names() : array {
	// WooCommerce exposes all its currency names via wc_get_currencies()
	if ( function_exists( 'get_woocommerce_currencies' ) ) {
		return get_woocommerce_currencies();
	}
	// Minimal fallback
	return [
		'EUR' => 'Euro', 'USD' => 'US Dollar', 'GBP' => 'British Pound',
		'UAH' => 'Ukrainian Hryvnia', 'PLN' => 'Polish Złoty',
		'CZK' => 'Czech Koruna', 'HUF' => 'Hungarian Forint',
	];
}

// ─────────────────────────────────────────────────────────────────────────────
// 11. Enqueue the external currency-switcher JS + pass data via wp_localize
//     Called by rmc_currency_switcher_html() so the script is only registered
//     on pages that actually render a switcher.
// ─────────────────────────────────────────────────────────────────────────────

function rmc_enqueue_currency_switcher_script( string $nonce ) : void {
	if ( ! wp_script_is( 'rmc-currency-switcher', 'registered' ) ) {
		wp_register_script(
			'rmc-currency-switcher',
			RM_URL . 'assets/js/currency-switcher.js',
			[ 'jquery' ],
			RM_VERSION,
			true  // footer
		);

		wp_localize_script( 'rmc-currency-switcher', 'rmcSwitcher', [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => $nonce,
			'i18n'    => [
				'updating' => __( 'Updating…', 'rm-plugin' ),
				'done'     => '✓',
				'error'    => __( 'Error', 'rm-plugin' ),
			],
		] );
	}

	wp_enqueue_script( 'rmc-currency-switcher' );
}
