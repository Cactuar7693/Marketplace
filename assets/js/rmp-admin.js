( function ( $ ) {
	'use strict';

	// Reject modal
	var $modal = $( [
		'<div id="rmp-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);',
		'z-index:99999;align-items:center;justify-content:center">',
		'  <div style="background:#fff;padding:28px;border-radius:6px;width:480px;max-width:94vw;box-shadow:0 8px 32px rgba(0,0,0,.2)">',
		'    <h3 id="rmp-modal-title" style="margin-top:0;margin-bottom:16px"></h3>',
		'    <label id="rmp-modal-label" style="display:block;margin-bottom:6px;font-weight:600"></label>',
		'    <textarea id="rmp-reject-reason" rows="4"',
		'              style="width:100%;box-sizing:border-box;padding:8px;border:1px solid #ddd;border-radius:3px"></textarea>',
		'    <div style="margin-top:18px;display:flex;gap:8px">',
		'      <button type="button" id="rmp-modal-confirm" type="button" class="button button-primary"></button>',
		'      <button type="button" id="rmp-modal-cancel"  type="button" class="button"></button>',
		'    </div>',
		'  </div>',
		'</div>'
	].join( '' ) );

	$( 'body' ).append( $modal );

	var $title   = $modal.find( '#rmp-modal-title' );
	var $label   = $modal.find( '#rmp-modal-label' );
	var $reason  = $modal.find( '#rmp-reject-reason' );
	var $confirm = $modal.find( '#rmp-modal-confirm' );
	var $cancel  = $modal.find( '#rmp-modal-cancel' );

	$title.text( rmpAdmin.rejectTitle );
	$label.text( rmpAdmin.rejectLabel );
	$confirm.text( rmpAdmin.rejectBtn );
	$cancel.text( rmpAdmin.cancelBtn );

	var pendingId    = 0;
	var isSingleView = rmpAdmin.isSingleView === '1';

	function openModal( id ) {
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

	// Row DOM updater (list view — no reload needed)

	var statusColors = {
		rmp_pending:  '#f0ad4e',
		rmp_approved: '#5cb85c',
		rmp_rejected: '#d9534f'
	};

	function updateRow( $row, id, newStatus, rejectReason ) {
		// Update status badge
		var label = rmpAdmin.statusLabels[ newStatus ] || newStatus;
		var color = statusColors[ newStatus ] || '#999';
		var badgeHtml = '<span style="background:' + color + ';color:#fff;padding:2px 9px;border-radius:3px;font-size:12px;font-weight:600">' + label + '</span>';
		if ( newStatus === 'rmp_rejected' && rejectReason ) {
			badgeHtml += '<br><small style="color:#888">' + $( '<div>' ).text( rejectReason ).html() + '</small>';
		}
		$row.find( '.column-rmp_status' ).html( badgeHtml );

		// Rebuild action cell
		var viewUrl  = $row.find( '.column-rmp_actions a.button' ).attr( 'href' ) || '#';
		var actionsHtml = '<a href="' + viewUrl + '" class="button small" style="margin-bottom:5px;display:inline-block">' + rmpAdmin.labelView + '</a><br>';

		if ( newStatus === 'rmp_pending' || newStatus === 'rmp_rejected' ) {
			actionsHtml += '<button class="button button-primary small rmp-approve-btn" data-id="' + id + '" style="margin-right:4px">' + rmpAdmin.labelApprove + '</button>';
		}
		if ( newStatus === 'rmp_pending' ) {
			actionsHtml += '<button class="button small rmp-reject-btn" data-id="' + id + '">' + rmpAdmin.labelReject + '</button>';
		}

		$row.find( '.column-rmp_actions' ).html( actionsHtml );

		// Flash the row green/red briefly so admin sees the change
		var flashColor = ( newStatus === 'rmp_approved' ) ? '#eaffea' : '#fff3f3';
		$row.css( 'background', flashColor );
		setTimeout( function () { $row.css( 'background', '' ); }, 1200 );
	}

	// Shared AJAX

	function doAction( rmpAction, id, extra ) {
		var data = $.extend( {
			action:        'rmp_admin_action',
			nonce:         rmpAdmin.nonce,
			rmp_action:    rmpAction,
			submission_id: id
		}, extra );

		var $row = $( 'tr#post-' + id );

		// Disable buttons for this id to prevent double-submit
		$( '[data-id="' + id + '"]' ).prop( 'disabled', true );

		$.post( rmpAdmin.ajaxUrl, data )
			.done( function ( response ) {
				if ( ! response.success ) {
					alert( response.data && response.data.message ? response.data.message : 'Error. Please try again.' );
					$( '[data-id="' + id + '"]' ).prop( 'disabled', false );
					return;
				}

				// Delete
				if ( rmpAction === 'delete' ) {
					if ( isSingleView ) {
						window.location.href = rmpAdmin.listUrl;
					} else {
						$row.fadeOut( 300, function () { $( this ).remove(); } );
					}
					return;
				}

				// Approve / Reject on single view: reload to show full updated UI
				if ( isSingleView ) {
					setTimeout( function () { location.reload(); }, 400 );
					return;
				}

				// Approve / Reject on LIST view: update the row in-place, no reload
				var newStatus   = ( rmpAction === 'approve' ) ? 'rmp_approved' : 'rmp_rejected';
				var rejectReason = extra.reason || '';
				updateRow( $row, id, newStatus, rejectReason );
			} )
			.fail( function ( xhr ) {
				$( '[data-id="' + id + '"]' ).prop( 'disabled', false );
				var msg = ( xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message )
					|| 'Request failed. Please try again.';
				alert( msg );
			} );
	}

	// Approve button
	$( document ).on( 'click', '.rmp-approve-btn', function () {
		var id = $( this ).data( 'id' );
		if ( ! confirm( rmpAdmin.confirmApprove ) ) return;
		doAction( 'approve', id, {} );
	} );

	// Reject button — open modal
	$( document ).on( 'click', '.rmp-reject-btn', function () {
		openModal( $( this ).data( 'id' ) );
	} );

	// Modal confirm
	$confirm.on( 'click', function ( e ) {
		e.preventDefault();
		if ( ! pendingId ) return;
		var id     = pendingId;
		var reason = $reason.val();
		// Close modal FIRST — page reload is delayed so admin sees the modal close cleanly
		closeModal();
		// Small pause to let the modal close animation settle before the reload fires
		setTimeout( function () {
			doAction( 'reject', id, { reason: reason } );
		}, 100 );
	} );

	// Row Delete (list view)
	$( document ).on( 'click', '.rmp-row-delete', function ( e ) {
		e.preventDefault();
		var id = $( this ).data( 'id' );
		if ( ! confirm( rmpAdmin.confirmDelete ) ) return;
		doAction( 'delete', id, {} );
	} );

} )( jQuery );