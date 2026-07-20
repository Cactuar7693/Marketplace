( function ( $ ) {
    'use strict';

    var $form     = $( '#rmp-withdraw-form' );
    var $msgs     = $( '#rmp-withdraw-messages' );
    var $amtInput = $( '#rmp-withdraw-amount' );
    var $hint     = $( '#rmp-withdraw-balance-hint' );

    if ( ! $form.length ) return;
    if ( ! rmTopUp.withdrawEnabled ) return;

    var $balanceEl = $( '.user-balance' );
    if ( $balanceEl.length ) {
        $hint.text( 'Available: ' + $balanceEl.text().trim() );
    }

    function showMsg( type, msg ) {
        $msgs
            .html( '<div class="woocommerce-' + type + '">' + $( '<div>' ).text( msg ).html() + '</div>' )
            .show();
        $( 'html,body' ).animate( { scrollTop: $msgs.offset().top - 80 }, 250 );
    }

    $form.on( 'submit', function ( e ) {
        e.preventDefault();

        // --- NEW VALIDATION LOGIC ---
        // 1. Get current balance (strip currency symbols/commas and convert to float)
        var currentBalance = parseFloat( $balanceEl.text().replace(/[^0-9.-]+/g, "") ) || 0;
        
        // 2. Get requested amount
        var requestedAmount = parseFloat( $amtInput.val() ) || 0;

        // 3. Compare
        if ( requestedAmount > currentBalance ) {
            showMsg( 'error', 'Not enough balance' );
            return; // Stop the execution here
        }
        // --- END VALIDATION ---

        var $btn = $( '#rmp-withdraw-submit' );
        $btn.prop( 'disabled', true ).text( 'Sending…' );
        $msgs.hide();

        $.post( rmTopUp.ajax_url, {
            action:       'rmp_submit_withdraw',
            nonce:         rmTopUp.withdrawNonce,
            amount:        $amtInput.val(),
            bank_name:     $( '#rmp-withdraw-bank' ).val().trim(),
            account_name: $( '#rmp-withdraw-account-name' ).val().trim(),
            card_number:   $( '#rmp-withdraw-card' ).val().trim(),
            extra_info:    $( '#rmp-withdraw-extra' ).val() ? $( '#rmp-withdraw-extra' ).val().trim() : '',
        } ).done( function ( resp ) {
            if ( resp.success ) {
                showMsg( 'message', resp.data.message );
                $form[0].reset();
            } else {
                showMsg( 'error', resp.data.message || 'Something went wrong.' );
            }
        } ).fail( function () {
            showMsg( 'error', 'Request failed. Please try again.' );
        } ).always( function () {
            $btn.prop( 'disabled', false ).text( 'Request Withdrawal' );
        } );
    } );

} )( jQuery );