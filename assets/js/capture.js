/**
 * Lifecycle Automation: remembers the email a guest types at checkout so a cart reminder can be sent later.
 * Classic checkout: admin-ajax with a nonce. Block checkout: Store API cart/extensions (nonce added by WooCommerce).
 */
( function () {
	'use strict';

	var cfg = window.fltdCapture || {};
	var last = '';
	var timer = null;
	var valid = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

	function sendClassic( email ) {
		var body = new window.FormData();
		body.append( 'action', 'fltd_capture' );
		body.append( 'nonce', cfg.nonce || '' );
		body.append( 'email', email );
		window.fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).catch( function () {} );
	}

	/*
	 * Only stores the email. extensionCartUpdate() is not used on purpose: it writes the whole answer back into the
	 * checkout, and on a slow server that older address replaces what the shopper typed in the meantime.
	 */
	function sendBlock( email ) {
		if ( window.wp && window.wp.apiFetch ) {
			window.wp.apiFetch( { path: '/wc/store/v1/cart/extensions', method: 'POST', data: { namespace: 'edevrun-customer-lifecycle-automation', data: { email: email } } } ).catch( function () {} );
		}
	}

	function queue( email, send ) {
		email = String( email || '' ).trim().toLowerCase();
		if ( ! valid.test( email ) || email === last ) {
			return;
		}
		window.clearTimeout( timer );
		timer = window.setTimeout( function () {
			last = email;
			send( email );
		}, 900 );
	}

	function classic() {
		var field = document.getElementById( 'billing_email' );
		if ( ! field ) {
			return false;
		}
		[ 'change', 'blur' ].forEach( function ( ev ) {
			field.addEventListener( ev, function () {
				queue( field.value, sendClassic );
			} );
		} );
		if ( field.value ) {
			queue( field.value, sendClassic );
		}
		return true;
	}

	function blocks() {
		var data = window.wp && window.wp.data;
		if ( ! data || ! document.querySelector( '.wp-block-woocommerce-checkout' ) ) {
			return false;
		}
		var store = data.select( 'wc/store/cart' );
		if ( ! store || typeof store.getCustomerData !== 'function' ) {
			return false;
		}
		data.subscribe( function () {
			var c = data.select( 'wc/store/cart' ).getCustomerData();
			if ( c && c.billingAddress && c.billingAddress.email ) {
				queue( c.billingAddress.email, sendBlock );
			}
		} );
		return true;
	}

	function start() {
		if ( ! blocks() ) {
			classic();
		}
	}

	if ( document.readyState === 'complete' ) {
		start();
	} else {
		window.addEventListener( 'load', start );
	}
}() );
