( function ( $ ) {
	'use strict';

	var cfg = rmpWdAdmin;

	// Approve
	$( document ).on( 'click', '.rmp-wd-approve-btn', function () {
		if ( ! confirm( cfg.confirmApprove ) ) return;

		var $btn = $( this );
		var id   = $btn.data( 'id' );
		$btn.prop( 'disabled', true ).text( '…' );

		$.post( cfg.ajaxUrl, {
			action:        'rmp_withdraw_action',
			nonce:         cfg.nonce,
			rmp_action:    'approve',
			withdrawal_id: id,
		} ).done( function ( resp ) {
			if ( ! resp.success ) {
				alert( resp.data.message || 'Error.' );
				$btn.prop( 'disabled', false ).text( 'Approve' );
				return;
			}
			if ( cfg.isSingleView === '1' ) {
				window.location.href = cfg.listUrl;
			} else {
				$btn.closest( 'tr' ).find( '.rmp_wd_status' ).html(
					'<span style="background:#5cb85c;color:#fff;padding:2px 9px;border-radius:3px;font-size:12px;font-weight:600">Approved</span>'
				);
				$btn.closest( '.rmp_wd_actions' ).html( '—' );
			}
		} ).fail( function () {
			alert( 'Request failed.' );
			$btn.prop( 'disabled', false ).text( 'Approve' );
		} );
	} );

	// Reject — show inline modal
	$( document ).on( 'click', '.rmp-wd-reject-btn', function () {
		var $btn = $( this );
		var id   = $btn.data( 'id' );

		// Simple inline dialog
		var reason = window.prompt( cfg.rejectTitle + '\n' + cfg.rejectLabel );
		if ( reason === null ) return; // cancelled

		$btn.prop( 'disabled', true ).text( '…' );

		$.post( cfg.ajaxUrl, {
			action:        'rmp_withdraw_action',
			nonce:         cfg.nonce,
			rmp_action:    'reject',
			withdrawal_id: id,
			reason:        reason,
		} ).done( function ( resp ) {
			if ( ! resp.success ) {
				alert( resp.data.message || 'Error.' );
				$btn.prop( 'disabled', false ).text( 'Reject' );
				return;
			}
			if ( cfg.isSingleView === '1' ) {
				window.location.href = cfg.listUrl;
			} else {
				$btn.closest( 'tr' ).find( '.rmp_wd_status' ).html(
					'<span style="background:#d9534f;color:#fff;padding:2px 9px;border-radius:3px;font-size:12px;font-weight:600">Rejected</span>'
					+ ( reason ? '<br><small style="color:#888">' + $( '<div>' ).text( reason ).html() + '</small>' : '' )
				);
				$btn.closest( '.rmp_wd_actions' ).html( '—' );
			}
		} ).fail( function () {
			alert( 'Request failed.' );
			$btn.prop( 'disabled', false ).text( 'Reject' );
		} );
	} );

} )( jQuery );

