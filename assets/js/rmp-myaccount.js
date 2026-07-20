( function ( $ ) {
	'use strict';

	var api    = rmpData.apiBase;
	var nonce  = rmpData.nonce;
	var i18n   = rmpData.i18n;

	// Utilities

	function escHtml( s ) {
		return $( '<div>' ).text( s || '' ).html();
	}

	function apiFetch( method, url, data ) {
		return $.ajax( {
			url: url,
			method: method,
			contentType: 'application/json',
			data: data ? JSON.stringify( data ) : null,
			beforeSend: function ( xhr ) {
				xhr.setRequestHeader( 'X-WP-Nonce', nonce );
			}
		} );
	}

	function badge( status ) {
		var colors = { rmp_pending: '#f0ad4e', rmp_approved: '#5cb85c', rmp_rejected: '#d9534f' };
		var label  = i18n.statusLabels[ status ] || status;
		return '<span class="rmp-badge" style="background:' + ( colors[ status ] || '#999' ) + '">' + escHtml( label ) + '</span>';
	}

	function showMsg( $el, type, msg ) {
		$el.html( '<div class="woocommerce-' + type + '">' + escHtml( msg ) + '</div>' ).show();
		$( 'html,body' ).animate( { scrollTop: $el.offset().top - 80 }, 250 );
	}

	// My Submissions page
	var $submissions = $( '#rmp-submissions-list' );

	if ( $submissions.length ) {
		apiFetch( 'GET', api ).done( function ( data ) {
			renderList( $submissions, data );
		} ).fail( function ( xhr ) {
			$submissions.html( '<div class="woocommerce-error">' + escHtml( ( xhr.responseJSON && xhr.responseJSON.message ) || i18n.errorGeneric ) + '</div>' );
		} );
	}

	// Submission list renderer

	function renderList( $container, all ) {
		var filter = $container.data( 'filter' );
		var items  = filter ? all.filter( function ( s ) { return s.status === filter; } ) : all;

		if ( ! items.length ) {
			$container.html( '<p class="rmp-empty">' + escHtml( i18n.noItems ) + '</p>' );
			return;
		}

		var html = '<table class="woocommerce-orders-table rmp-table shop_table">'
			+ '<thead><tr><th>Image</th><th>Name</th><th>Category</th><th>Price</th><th>Status</th><th>Date</th><th class="action-row">Actions</th></tr></thead><tbody>';

		items.forEach( function ( s ) {
			var img    = s.image_url ? '<img src="' + escHtml( s.image_url ) + '" width="60" height="60">' : '—';
			var price  = rmpData.currency + parseFloat( s.price || 0 ).toFixed( 2 );
			var date   = s.date ? s.date.substr( 0, 10 ) : '—';
			var reason = ( s.status === 'rmp_rejected' && s.reject_reason )
				? '<br><small class="rmp-reject-reason">' + escHtml( s.reject_reason ) + '</small>' : '';
			var actions = '';

			if ( s.status === 'rmp_pending' || s.status === 'rmp_rejected' ) {
				var editUrl = window.location.href.replace( /my-submissions.*/, 'submit-product/?edit=' + s.id );
				actions = '<a href="' + editUrl + '" class="button small">' + escHtml( 'Edit' ) + '</a> '
					+ '<button class="button small rmp-delete-btn" data-id="' + s.id + '">' + escHtml( 'Delete' ) + '</button>';
			}

			html += '<tr data-id="' + s.id + '"><td>' + img + '</td><td>' + escHtml( s.name )
				+ '</td><td>' + escHtml( s.category_name || '—' )
				+ '</td><td>' + escHtml( price )
				+ '</td><td>' + badge( s.status ) + reason
				+ '</td><td>' + escHtml( date )
				+ '</td><td class="action-row">' + actions + '</td></tr>';
		} );

		html += '</tbody></table>';
		$container.html( html );

		$container.find( '.rmp-delete-btn' ).on( 'click', function () {
			if ( ! confirm( i18n.confirmDelete ) ) return;
			var id  = $( this ).data( 'id' );
			var $tr = $( this ).closest( 'tr' );
			apiFetch( 'DELETE', api + '/' + id )
				.done( function () { $tr.fadeOut( 300, function () { $( this ).remove(); } ); } )
				.fail( function ( xhr ) { alert( ( xhr.responseJSON && xhr.responseJSON.message ) || i18n.errorGeneric ); } );
		} );
	}
	// My Withdrawals & Point History page

if ( $( '#rmp-tab-withdrawals' ).length ) {

    // Tab switching
    $( '.rmp-tab-btn' ).on( 'click', function () {
        $( '.rmp-tab-btn' ).removeClass( 'active' );
        $( this ).addClass( 'active' );
        $( '.rmp-tab-panel' ).hide();
        $( '#rmp-tab-' + $( this ).data( 'tab' ) ).show();
    } );

    // Withdrawals
    var $wdList = $( '#rmp-withdrawals-list' );

    $.ajax( {
        url:  rmpData.withdrawalsAjax,
        type: 'POST',
        data: { action: 'rmp_get_withdrawals', nonce: rmpData.withdrawalsNonce },
    } ).done( function ( resp ) {
        if ( ! resp.success || ! resp.data.length ) {
            $wdList.html( '<p class="rmp-empty">' + escHtml( i18n.noItems ) + '</p>' );
            return;
        }

        var wdStatusMap = {
            rmp_wd_pending:  { label: 'Awaiting', color: '#f0ad4e' },
            rmp_wd_approved: { label: 'Approved',  color: '#5cb85c' },
            rmp_wd_rejected: { label: 'Rejected',  color: '#d9534f' },
        };

        var html = '<table class="woocommerce-orders-table rmp-table shop_table">'
            + '<thead><tr>'
            + '<th>' + escHtml( 'Amount' ) + '</th>'
            + '<th>' + escHtml( 'Date' )   + '</th>'
            + '<th>' + escHtml( 'Status' ) + '</th>'
            + '</tr></thead><tbody>';

        resp.data.forEach( function ( wd ) {
            var s     = wdStatusMap[ wd.status ] || { label: wd.status, color: '#999' };
            var badge = '<span class="rmp-badge" style="background:' + s.color + '">'
                      + escHtml( s.label ) + '</span>';
            html += '<tr>'
                + '<td><strong>' + escHtml( parseFloat( wd.amount ).toFixed( 2 ) + ' pts' ) + '</strong></td>'
                + '<td>' + escHtml( wd.date ) + '</td>'
                + '<td>' + badge + '</td>'
                + '</tr>';
        } );

        $wdList.html( html + '</tbody></table>' );
    } ).fail( function () {
        $wdList.html( '<p>' + escHtml( i18n.errorGeneric ) + '</p>' );
    } );

    // Points history
    var $hiList = $( '#rmp-history-list' );

    $.ajax( {
        url:  rmpData.withdrawalsAjax,
        type: 'POST',
        data: { action: 'rmp_get_point_history', nonce: rmpData.withdrawalsNonce },
    } ).done( function ( resp ) {
        if ( ! resp.success || ! resp.data.length ) {
            $hiList.html( '<p class="rmp-empty">' + escHtml( i18n.noItems ) + '</p>' );
            return;
        }

		var label = ( typeof rmpData !== 'undefined' && rmpData.ptsLabel ) ? rmpData.ptsLabel : 'pts';

		var html = '<table class="woocommerce-orders-table rmp-table shop_table">'
			+ '<thead><tr>'
			+ '<th>' + escHtml( 'Date' ) + '</th>'
			+ '<th class="rmp-col-description">' + escHtml( 'Description' ) + '</th>'
			+ '<th style="text-align:right">' + escHtml( 'Change' ) + '</th>'
			+ '<th style="text-align:right">' + escHtml( 'Balance' ) + '</th>'
			+ '</tr></thead><tbody>';

        resp.data.forEach( function ( row ) {
            var isCredit = row.type === 'credit';
            var sign     = isCredit ? '+' : '−';
            var color    = isCredit ? '#27ae60' : '#e74c3c';
            var change   = '<span style="color:' + color + ';font-weight:700">'
                         + sign + parseFloat( row.points ).toFixed( 2 ) + ' ' + label
                         + '</span>';
            var balance  = typeof row.after !== 'undefined'
                         ? parseFloat( row.after ).toFixed( 2 ) + ' ' + label
                         : '—';

			html += '<tr>'
				+ '<td style="white-space:nowrap;color:#888;font-size:.9em">' + escHtml( row.date ) + '</td>'
				+ '<td class="rmp-col-description">' + escHtml( row.label ) + '</td>'
				+ '<td style="text-align:right">' + change + '</td>'
				+ '<td style="text-align:right">' + escHtml( balance ) + '</td>'
				+ '</tr>';
        } );

        $hiList.html( html + '</tbody></table>' );
    } ).fail( function () {
        $hiList.html( '<p>' + escHtml( i18n.errorGeneric ) + '</p>' );
    } );
}
	// My Products page

	var $approved = $( '#rmp-products-list-approved' );
	var $rejected = $( '#rmp-products-list-rejected' );

	if ( $approved.length || $rejected.length ) {
		apiFetch( 'GET', api ).done( function ( data ) {
			if ( $approved.length ) renderList( $approved, data );
			if ( $rejected.length ) renderList( $rejected, data );
		} );

		$( '.rmp-tab-btn' ).on( 'click', function () {
			$( '.rmp-tab-btn' ).removeClass( 'active' );
			$( this ).addClass( 'active' );
			$( '.rmp-tab-panel' ).hide();
			$( '#rmp-products-list-' + $( this ).data( 'tab' ) ).show();
		} );
	}

	// Submit / Edit form

	var $form = $( '#rmp-submit-form' );
	if ( ! $form.length ) return;

	var $msgs  = $( '#rmp-form-messages' );
	var editId = parseInt( $form.data( 'edit-id' ), 10 ) || 0;
	var $btn   = $( '#rmp-submit-btn' );

	// Image upload 

	$( '#rmp-upload-btn' ).on( 'click', function () {
		$( '#rmp-file-input' ).trigger( 'click' );
	} );

	$( '#rmp-remove-image-btn' ).on( 'click', function () {
		$( '#rmp-image-id' ).val( 0 );
		$( '#rmp-image-preview' ).empty();
		$( this ).hide();
	} );

	$( document ).on( 'change', '#rmp-file-input', function () {
		var file = this.files[0];
		if ( ! file ) return;

		var formData = new FormData();
		formData.append( 'action', 'rmp_upload_image' );
		formData.append( 'nonce',  rmpData.uploadNonce );
		formData.append( 'file',   file );

		$( '#rmp-upload-btn' ).prop( 'disabled', true ).text( '…' );

		$.ajax( {
			url:         rmpData.ajaxUrl,
			type:        'POST',
			data:        formData,
			processData: false,
			contentType: false,
		} ).done( function ( response ) {
			if ( ! response.success ) {
				alert( response.data.message || 'Upload failed.' );
				return;
			}
			$( '#rmp-image-id' ).val( response.data.id );
			$( '#rmp-image-preview' ).html( '<img src="' + response.data.url + '" style="max-width:120px;max-height:120px;">' );
			$( '#rmp-remove-image-btn' ).show();
		} ).fail( function () {
			alert( 'Upload failed. Please try again.' );
		} ).always( function () {
			$( '#rmp-upload-btn' ).prop( 'disabled', false ).text( rmpData.i18n.uploadLabel );
		} );
	} );

	// Product file upload (only if enabled)

	if ( rmpData.filesEnabled ) {

		// Collect current IDs from hidden input
		function getFileIds() {
			var val = $( '#rmp-file-ids' ).val();
			return val ? val.split( ',' ).map( Number ).filter( Boolean ) : [];
		}

		function setFileIds( ids ) {
			$( '#rmp-file-ids' ).val( ids.join( ',' ) );
		}

		function addFileRow( id, filename, url ) {
			var $row = $( '<div class="rmp-file-item" data-id="' + id + '">' +
				'<a href="' + escHtml( url ) + '" target="_blank" class="rmp-file-name">' + escHtml( filename ) + '</a>' +
				'<button type="button" class="rmp-remove-file" data-id="' + id + '">✕</button>' +
			'</div>' );
			$( '#rmp-file-list' ).append( $row );
		}

		$( '#rmp-add-file-btn' ).on( 'click', function () {
			$( '#rmp-product-file-input' ).trigger( 'click' );
		} );

		$( '#rmp-product-file-input' ).on( 'change', function () {
			var files = Array.from( this.files );
			if ( ! files.length ) return;

			var $status = $( '#rmp-file-upload-status' );
			var $addBtn = $( '#rmp-add-file-btn' );
			var done = 0;

			$addBtn.prop( 'disabled', true );
			$status.text( 'Uploading ' + files.length + ' file(s)…' );

			files.forEach( function ( file ) {
				var fd = new FormData();
				fd.append( 'action', 'rmp_upload_file' );
				fd.append( 'nonce',  rmpData.uploadFileNonce );
				fd.append( 'file',   file );

				$.ajax( {
					url: rmpData.ajaxUrl, type: 'POST', data: fd,
					processData: false, contentType: false,
				} ).done( function ( resp ) {
					if ( resp.success ) {
						var ids = getFileIds();
						ids.push( resp.data.id );
						setFileIds( ids );
						addFileRow( resp.data.id, resp.data.filename, resp.data.url );
					} else {
						alert( (resp.data && resp.data.message) || 'Upload failed: ' + file.name );
					}
				} ).fail( function () {
					alert( 'Upload failed: ' + file.name );
				} ).always( function () {
					done++;
					if ( done === files.length ) {
						$addBtn.prop( 'disabled', false );
						$status.text( '' );
					}
				} );
			} );

			// Reset so same file can be re-selected
			this.value = '';
		} );

		$( '#rmp-file-list' ).on( 'click', '.rmp-remove-file', function () {
			var id  = parseInt( $( this ).data( 'id' ), 10 );
			var ids = getFileIds().filter( function ( v ) { return v !== id; } );
			setFileIds( ids );
			$( this ).closest( '.rmp-file-item' ).remove();
		} );
	}

	// Form submit

	$form.on( 'submit', function ( e ) {
		e.preventDefault();

		var payload = {
			name:        $( '#rmp-name' ).val().trim(),
			description: $( '#rmp-description' ).val().trim(),
			category_id: parseInt( $( '#rmp-category' ).val(), 10 ),
			price:       parseFloat( $( '#rmp-price' ).val() ),
			image_id:    parseInt( $( '#rmp-image-id' ).val(), 10 ) || 0,
		};

		// Attach file IDs if the field is present
		if ( rmpData.filesEnabled && $( '#rmp-file-ids' ).length ) {
			var rawIds = $( '#rmp-file-ids' ).val();
			payload.file_ids = rawIds ? rawIds.split( ',' ).map( Number ).filter( Boolean ) : [];
		}

		if ( ! payload.name || ! payload.description || ! payload.category_id || isNaN( payload.price ) ) {
			showMsg( $msgs, 'error', 'Please fill in all required fields.' );
			return;
		}

		$btn.prop( 'disabled', true ).text( editId ? i18n.saving : i18n.submitting );
		$msgs.hide();

		apiFetch( editId ? 'PATCH' : 'POST', editId ? api + '/' + editId : api, payload )
			.done( function () {
				if ( editId ) {
					window.location.href = rmpData.pendingUrl;
				} else {
					$form[0].reset();
					$( '#rmp-image-preview' ).empty();
					$( '#rmp-image-id' ).val( 0 );
					$( '#rmp-remove-image-btn' ).hide();
					$( '#rmp-file-list' ).empty();
					$( '#rmp-file-ids' ).val( '' );
					showMsg( $msgs, 'message', 'Your product has been submitted! We\'ll notify you by email once reviewed.' );
				}
			} )
			.fail( function ( xhr ) {
				showMsg( $msgs, 'error', ( xhr.responseJSON && xhr.responseJSON.message ) || i18n.errorGeneric );
			} )
			.always( function () {
				$btn.prop( 'disabled', false ).text( editId ? 'Save Changes' : 'Submit Product' );
			} );
	} );

	

} )( jQuery );