( function( wc, wp ) {
	'use strict';

	var registerPaymentMethod = wc.wcBlocksRegistry.registerPaymentMethod;
	var getSetting            = wc.wcSettings.getSetting;
	var decodeEntities        = wp.htmlEntities.decodeEntities;
	var createElement         = wp.element.createElement;

	var settings = getSetting( 'rmc_virtual_balance_data', {} );
	var label    = decodeEntities( settings.title || 'Virtual Balance' );
	var balance  = settings.balance || '0.00';
	var ptslabel = settings.label  || 'Points';
	var topupUrl = settings.topup_url || '';

	var Content = function( props ) {
		var total   = props.billing && props.billing.cartTotal
			? ( props.billing.cartTotal.value / 100 ).toFixed(2)
			: '?';

		return createElement( 'div', { className: 'rmc-block-payment' },
			createElement( 'p', null,
				'Your balance: ',
				createElement( 'strong', null, balance + ' ' + ptslabel )
			),
			createElement( 'p', null,
				'Order cost: ',
				createElement( 'strong', null, total + ' ' + ptslabel )
			),
			parseFloat( balance ) < parseFloat( total )
				? createElement( 'p', { style: { color: '#c0392b' } },
					'Insufficient balance. ',
					createElement( 'a', { href: topupUrl }, 'Top up now →' )
				  )
				: null
		);
	};

	registerPaymentMethod( {
		name:              'rmc_virtual_balance',
		label:             label,
		content:           createElement( Content, null ),
		edit:              createElement( 'div', null, label ),
		canMakePayment:    function() { return true; },
		ariaLabel:         label,
		supports: {
			features: [ 'products' ],
		},
	} );

} )( window.wc, window.wp );
