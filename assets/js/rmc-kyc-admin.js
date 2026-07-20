( function ( $ ) {
	'use strict';

	var cfg = rmcKycAdmin;

	// ── Reject modal ──────────────────────────────────────────────────────────

	var $modal = $( [
		'<div id="rmc-kyc-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);',
		'z-index:99999;align-items:center;justify-content:center">',
		'  <div style="background:#fff;padding:28px;border-radius:6px;width:480px;max-width:94vw;box-shadow:0 8px 32px rgba(0,0,0,.2)">',
		'    <h3 id="rmc-kyc-modal-title" style="margin-top:0;margin-bottom:16px"></h3>',
		'    <label id="rmc-kyc-modal-label" style="display:block;margin-bottom:6px;font-weight:600"></label>',
		'    <textarea id="rmc-kyc-reject-reason" rows="4"',
		'              style="width:100%;box-sizing:border-box;padding:8px;border:1px solid #ddd;border-radius:3px"></textarea>',
		'    <div style="margin-top:18px;display:flex;gap:8px">',
		'      <button type="button" id="rmc-kyc-modal-confirm" class="button button-primary"></button>',
		'      <button type="button" id="rmc-kyc-modal-cancel"  class="button"></button>',
		'    </div>',
		'  </div>',
		'</div>'
	].join( '' ) );

	$( 'body' ).append( $modal );

	var $title   = $modal.find( '#rmc-kyc-modal-title' );
	var $label   = $modal.find( '#rmc-kyc-modal-label' );
	var $reason  = $modal.find( '#rmc-kyc-reject-reason' );
	var $confirm = $modal.find( '#rmc-kyc-modal-confirm' );
	var $cancel  = $modal.find( '#rmc-kyc-modal-cancel' );

	$title.text( cfg.rejectTitle );
	$label.text( cfg.rejectLabel );
	$confirm.text( cfg.rejectBtn );
	$cancel.text( cfg.cancelBtn );

	var pendingId    = 0;
	var isSingleView = cfg.isSingleView === '1';

	function openRejectModal( id ) {
		pendingId = id;
		$reason.val( '' );
		$modal.css( 'display', 'flex' );
		setTimeout( function () { $reason.focus(); }, 60 );
	}

	function closeModal() {
		pendingId = 0;
		$modal.hide();
	}

	$cancel.on( 'click', closeModal );
	$modal.on( 'click', function ( e ) {
		if ( $( e.target ).is( $modal ) ) closeModal();
	} );
	$( document ).on( 'keydown', function ( e ) {
		if ( e.key === 'Escape' && $modal.is( ':visible' ) ) closeModal();
	} );

	// ── Row updater (list view) ───────────────────────────────────────────────

	function updateRow( $row, id, newStatus, rejectReason ) {
		var colors = {
			approved: '#5cb85c',
			rejected: '#d9534f'
		};
		var labels = {
			approved: cfg.labelApproved,
			rejected: cfg.labelRejected
		};
		var color = colors[ newStatus ] || '#999';
		var label = labels[ newStatus ] || newStatus;

		var badgeHtml = '<span style="background:' + color + ';color:#fff;padding:2px 9px;border-radius:3px;font-size:12px;font-weight:600">' + label + '</span>';
		if ( newStatus === 'rejected' && rejectReason ) {
			badgeHtml += '<br><small style="color:#888">' + $( '<div>' ).text( rejectReason ).html() + '</small>';
		}
		$row.find( '.column-rmc_doc_status' ).html( badgeHtml );

		// Rebuild actions cell — only Delete remains after approve/reject
		var viewHref = $row.find( '.column-rmc_doc_actions a.button' ).attr( 'href' ) || '';
		var actHtml  = '';
		if ( viewHref ) {
			actHtml += '<a href="' + viewHref + '" class="button button-small" style="margin-bottom:4px;display:inline-block">View</a><br>';
		}
		actHtml += '<button class="button button-small rmc-kyc-delete-btn" data-id="' + id + '" style="color:#a00">Delete</button>';
		$row.find( '.column-rmc_doc_actions' ).html( actHtml );

		// Flash row
		var flashColor = ( newStatus === 'approved' ) ? '#eaffea' : '#fff3f3';
		$row.css( 'background', flashColor );
		setTimeout( function () { $row.css( 'background', '' ); }, 1200 );
	}

	// ── Shared AJAX helper ────────────────────────────────────────────────────

	function doAction( kycAction, id, extra ) {
		var data = $.extend( {
			action:      'rmc_kyc_action',
			nonce:       cfg.nonce,
			kyc_action:  kycAction,
			document_id: id
		}, extra );

		var $row = $( 'tr#post-' + id );
		$( '[data-id="' + id + '"]' ).prop( 'disabled', true );

		$.post( cfg.ajaxUrl, data )
			.done( function ( resp ) {
				if ( ! resp.success ) {
					alert( ( resp.data && resp.data.message ) ? resp.data.message : 'Error. Please try again.' );
					$( '[data-id="' + id + '"]' ).prop( 'disabled', false );
					return;
				}

				if ( kycAction === 'delete' ) {
					if ( isSingleView ) {
						window.location.href = cfg.listUrl;
					} else {
						$row.fadeOut( 300, function () { $( this ).remove(); } );
					}
					return;
				}

				if ( isSingleView ) {
					setTimeout( function () { location.reload(); }, 400 );
					return;
				}

				var newStatus    = ( kycAction === 'approve' ) ? 'approved' : 'rejected';
				var rejectReason = extra.reason || '';
				updateRow( $row, id, newStatus, rejectReason );
			} )
			.fail( function ( xhr ) {
				$( '[data-id="' + id + '"]' ).prop( 'disabled', false );
				var msg = ( xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message )
					? xhr.responseJSON.data.message
					: 'Request failed. Please try again.';
				alert( msg );
			} );
	}

	// ── Button handlers ───────────────────────────────────────────────────────

	$( document ).on( 'click', '.rmc-kyc-approve-btn', function () {
		var id = $( this ).data( 'id' );
		if ( ! confirm( cfg.confirmApprove ) ) return;
		doAction( 'approve', id, {} );
	} );

	$( document ).on( 'click', '.rmc-kyc-reject-btn', function () {
		openRejectModal( $( this ).data( 'id' ) );
	} );

	$confirm.on( 'click', function ( e ) {
		e.preventDefault();
		if ( ! pendingId ) return;
		var id     = pendingId;
		var reason = $reason.val();
		closeModal();
		setTimeout( function () {
			doAction( 'reject', id, { reason: reason } );
		}, 100 );
	} );

	$( document ).on( 'click', '.rmc-kyc-delete-btn', function () {
		var id = $( this ).data( 'id' );
		if ( ! confirm( cfg.confirmDelete ) ) return;
		doAction( 'delete', id, {} );
	} );

} )( jQuery );
