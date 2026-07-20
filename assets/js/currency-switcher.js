/* global jQuery, rmcSwitcher */
/**
 * RMC Currency Switcher
 *
 * Handles dropdown changes, AJAX currency updates, and cross-instance sync.
 * Data injected via wp_localize_script as `rmcSwitcher`:
 *   - ajaxUrl  : admin-ajax.php URL
 *   - nonce    : rmc_cs_nonce value
 */
( function ( $ ) {
	'use strict';

	// ── Currency-changed broadcast ──────────────────────────────────────────
	// When ANY switcher dropdown changes, one AJAX call is made.
	// On success we broadcast 'rmc:currency_changed' on document so every
	// other switcher (and the rate-line shortcode) updates without a reload.

	$( document ).on( 'change', '.rmc-currency-select', function () {
		var $sel   = $( this );
		var code   = $sel.val();

		// Optimistic local UI — mark all status spans "updating"
		$( '.rmc-cs-status' ).text( rmcSwitcher.i18n.updating );

		$.post( rmcSwitcher.ajaxUrl, {
			action:   'rmc_set_currency',
			nonce:    rmcSwitcher.nonce,
			currency: code,
		} )
		.done( function ( res ) {
			if ( res.success ) {
				// Broadcast so all dropdowns + rate lines on the page sync up
				$( document ).trigger( 'rmc:currency_changed', {
					code:   res.data.currency,
					rate:   parseFloat( res.data.rate ),
					symbol: res.data.symbol,
				} );

				$( '.rmc-cs-status' ).text( rmcSwitcher.i18n.done );
				setTimeout( function () { $( '.rmc-cs-status' ).text( '' ); }, 1500 );
			}
		} )
		.fail( function () {
			$( '.rmc-cs-status' ).text( rmcSwitcher.i18n.error );
		} );
	} );

	// ── Sync all other dropdowns when currency changes ──────────────────────
	$( document ).on( 'rmc:currency_changed', function ( e, data ) {
		// Update every switcher that isn't already showing the new value
		$( '.rmc-currency-select' ).each( function () {
			if ( $( this ).val() !== data.code ) {
				$( this ).val( data.code );
			}
		} );

		// Update every rate-line element (shortcode instances, top-up block, etc.)
		$( '.rmc-rate-line' ).each( function () {
			var ptsLabel = $( this ).data( 'pts-label' ) || 'pts';
			$( this ).text(
				'1 ' + ptsLabel + ' = ' + data.symbol + ' ' +
				data.rate.toFixed( 4 ).replace( /\.?0+$/, '' ) + ' ' + data.code
			);
		} );

		// Legacy callback for the top-up preview block
		if ( typeof window.rmcTopupUpdateRate === 'function' ) {
			window.rmcTopupUpdateRate( data.rate, data.symbol, data.code );
		}
	} );

} )( jQuery );
