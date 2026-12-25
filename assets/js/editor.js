/**
 * Lifecycle Automation workflow editor. Draws the trigger, conditions and steps from the JSON in #fltd-config and writes
 * every change back to it; the form posts that JSON and the server sanitizes each field again.
 */
( function () {
	'use strict';

	var D = window.fltdEditor;
	var input = document.getElementById( 'fltd-config' );
	var root = document.getElementById( 'fltd-builder' );
	if ( ! D || ! input || ! root ) {
		return;
	}
	var T = D.i18n;
	var state;
	try {
		state = JSON.parse( input.value );
	} catch ( e ) {
		state = {};
	}
	state.trigger = state.trigger || { type: 'order_status_changed', from: 'any', to: 'completed', days: 90 };
	state.conditions = state.conditions || [];
	state.actions = state.actions || [];
	state.match = state.match || 'all';

	var uid = 0;
	var lastField = null;
	var previewOrder = '';
	var dirty = false;

	function nid( p ) {
		uid += 1;
		return 'fltd-' + p + '-' + uid;
	}

	function h( tag, attrs, kids ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			var v = attrs[ k ];
			if ( v === null || v === undefined || v === false ) {
				return;
			}
			if ( k === 'class' ) {
				n.className = v;
			} else if ( k === 'text' ) {
				n.textContent = v;
			} else if ( k.indexOf( 'on' ) === 0 ) {
				n.addEventListener( k.slice( 2 ), v );
			} else {
				n.setAttribute( k, v === true ? '' : v );
			}
		} );
		( kids || [] ).forEach( function ( c ) {
			if ( c ) {
				n.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c );
			}
		} );
		return n;
	}

	var ICONS = {
		bolt: '<path d="M11 2.5L4.5 11h5l-1 6.5L15.5 9h-5z"/>',
		filter: '<path d="M3 4.5h14l-5.5 6.5v5l-3-1.5v-3.5z"/>',
		mail: '<rect x="3" y="5" width="14" height="10" rx="2"/><path d="M3.5 6l6.5 5 6.5-5"/>',
		ticket: '<path d="M3 7a2 2 0 0 0 0 4v3h14v-3a2 2 0 0 0 0-4V4H3z"/><path d="M8 4v10" stroke-dasharray="1.5 2"/>',
		note: '<path d="M5 3h7l3 3v11H5z"/><path d="M8 9h5M8 12h5"/>',
		swap: '<path d="M4 7h11l-3-3M16 13H5l3 3"/>',
		tag: '<path d="M3 3h7l7 7-7 7-7-7z"/><circle cx="7" cy="7" r="1.2"/>',
		send: '<path d="M3 10l14-6-5 13-2.5-5.5z"/>',
		phone: '<rect x="6" y="2.5" width="8" height="15" rx="2"/><path d="M9 15h2"/>',
		branch: '<circle cx="5" cy="4.5" r="1.8"/><circle cx="5" cy="15.5" r="1.8"/><circle cx="15" cy="8" r="1.8"/><path d="M5 6.3v7.4M5 11c0-2 2-3 8.2-3"/>',
		clock: '<circle cx="10" cy="10" r="7"/><path d="M10 6v4l2.5 2"/>',
		up: '<path d="M10 15V5M5.5 9.5L10 5l4.5 4.5"/>',
		down: '<path d="M10 5v10M5.5 10.5L10 15l4.5-4.5"/>',
		x: '<path d="M5 5l10 10M15 5L5 15"/>',
		plus: '<path d="M10 4v12M4 10h12"/>',
		eye: '<path d="M2 10s3-5.5 8-5.5S18 10 18 10s-3 5.5-8 5.5S2 10 2 10z"/><circle cx="10" cy="10" r="2.3"/>'
	};
	var ACTION_ICON = { email: 'mail', coupon: 'ticket', order_note: 'note', order_status: 'swap', add_tag: 'tag', remove_tag: 'tag', webhook: 'send', sms: 'phone', branch: 'branch' };

	function icon( name ) {
		var s = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		s.setAttribute( 'viewBox', '0 0 20 20' );
		s.setAttribute( 'width', '20' );
		s.setAttribute( 'height', '20' );
		s.setAttribute( 'fill', 'none' );
		s.setAttribute( 'stroke', 'currentColor' );
		s.setAttribute( 'stroke-width', '1.75' );
		s.setAttribute( 'stroke-linecap', 'round' );
		s.setAttribute( 'stroke-linejoin', 'round' );
		s.setAttribute( 'aria-hidden', 'true' );
		s.setAttribute( 'class', 'fltd-icon' );
		s.innerHTML = ICONS[ name ] || ICONS.bolt;
		return s;
	}

	function save( rerender ) {
		input.value = JSON.stringify( state );
		if ( ! dirty ) {
			dirty = true;
			var d = document.getElementById( 'fltd-dirty' );
			if ( d ) {
				d.hidden = false;
				d.textContent = T.unsaved;
			}
		}
		if ( rerender ) {
			render();
		}
	}

	function triggerDef() {
		return D.triggers.filter( function ( t ) {
			return t.value === state.trigger.type;
		} )[ 0 ] || D.triggers[ 0 ];
	}

	function combo( value, options, onChange, opts ) {
		opts = opts || {};
		var box = h( 'div', {
			class: 'fltd-combo',
			'data-fltd-combo': '',
			'data-name': 'fltd_ui_' + ( ++uid ),
			'data-value': value === undefined ? '' : String( value ),
			'data-placeholder': opts.placeholder || T.choose,
			'data-search': T.search,
			'data-empty': T.noMatch,
			'data-labelledby': opts.labelledby || null
		} );
		var json = h( 'script', { type: 'application/json' } );
		json.textContent = JSON.stringify( options );
		box.appendChild( json );
		box.addEventListener( 'fltd:change', function ( e ) {
			onChange( e.detail.value );
		} );
		return box;
	}

	function field( label, control, hint ) {
		var id = control.id || nid( 'f' );
		if ( control.tagName === 'INPUT' || control.tagName === 'TEXTAREA' ) {
			control.id = id;
		}
		var lab;
		if ( control.classList && control.classList.contains( 'fltd-combo' ) ) {
			lab = h( 'span', { class: 'fltd-field__label', id: id + '-l', text: label } );
			control.setAttribute( 'data-labelledby', id + '-l' );
		} else {
			lab = h( 'label', { for: id, text: label } );
		}
		return h( 'div', { class: 'fltd-field' }, [ lab, control, hint ? h( 'p', { class: 'fltd-field__hint', text: hint } ) : null ] );
	}

	function text( obj, key, attrs ) {
		var n = h( 'input', Object.assign( { type: 'text', value: obj[ key ] === undefined ? '' : String( obj[ key ] ) }, attrs || {} ) );
		n.addEventListener( 'input', function () {
			obj[ key ] = n.value;
			save( false );
		} );
		n.addEventListener( 'focus', function () {
			lastField = n;
		} );
		return n;
	}

	function num( obj, key, attrs ) {
		var n = text( obj, key, Object.assign( { inputmode: 'decimal', class: 'fltd-input fltd-input--num' }, attrs || {} ) );
		return n;
	}

	function area( obj, key, rows ) {
		var n = h( 'textarea', { rows: rows || 6 } );
		n.value = obj[ key ] || '';
		n.addEventListener( 'input', function () {
			obj[ key ] = n.value;
			save( false );
		} );
		n.addEventListener( 'focus', function () {
			lastField = n;
		} );
		return n;
	}

	function pills( name, value, options, onChange ) {
		var fs = h( 'div', { class: 'fltd-choices', role: 'radiogroup' } );
		var group = nid( name );
		options.forEach( function ( o ) {
			var inp = h( 'input', { type: 'radio', name: group, value: o.value } );
			inp.checked = String( value ) === String( o.value );
			inp.addEventListener( 'change', function () {
				onChange( o.value );
			} );
			fs.appendChild( h( 'label', { class: 'fltd-choice' }, [ inp, h( 'span', { text: o.label } ) ] ) );
		} );
		return fs;
	}

	function toggle( obj, key, label, after ) {
		var inp = h( 'input', { type: 'checkbox' } );
		inp.checked = !! obj[ key ];
		inp.addEventListener( 'change', function () {
			obj[ key ] = inp.checked;
			if ( after ) {
				after();
			} else {
				save( false );
			}
		} );
		return h( 'label', { class: 'fltd-switch fltd-switch--compact' }, [ inp, h( 'span', { class: 'fltd-switch__track' } ), h( 'span', { class: 'fltd-switch__text' }, [ h( 'strong', { text: label } ) ] ) ] );
	}

	function iconButton( name, label, onClick, extra ) {
		return h( 'button', { type: 'button', class: 'fltd-iconbtn ' + ( extra || '' ), 'aria-label': label, title: label, onclick: onClick }, [ icon( name ) ] );
	}

	function applies( subjects ) {
		return ! subjects || ! subjects.length || subjects.indexOf( triggerDef().subject ) !== -1;
	}

	/* ---------- Trigger ---------- */

	function renderTrigger() {
		var t = state.trigger;
		var def = triggerDef();
		var body = h( 'div', { class: 'fltd-stage__body' } );
		body.appendChild( field( T.event, combo( t.type, D.triggers.map( function ( x ) {
			return { value: x.value, label: x.label };
		} ), function ( v ) {
			t.type = v;
			save( true );
		} ) ) );
		body.appendChild( h( 'p', { class: 'fltd-stage__help', text: def.help } ) );
		if ( t.type === 'order_status_changed' ) {
			var sts = [ { value: 'any', label: T.any } ].concat( D.statuses );
			body.appendChild( h( 'div', { class: 'fltd-row' }, [
				field( T.from, combo( t.from, sts, function ( v ) {
					t.from = v;
					save( false );
				} ) ),
				field( T.to, combo( t.to, sts, function ( v ) {
					t.to = v;
					save( false );
				} ) )
			] ) );
		}
		if ( t.type === 'customer_inactive' ) {
			body.appendChild( field( T.days, num( t, 'days', { inputmode: 'numeric' } ) ) );
		}
		return stage( 'bolt', T.when, body, 'trigger' );
	}

	function stage( ic, title, body, mod ) {
		return h( 'section', { class: 'fltd-stage fltd-stage--' + mod }, [
			h( 'div', { class: 'fltd-stage__rail', 'aria-hidden': 'true' }, [ h( 'span', { class: 'fltd-stage__dot' }, [ icon( ic ) ] ) ] ),
			h( 'div', { class: 'fltd-stage__card' }, [ h( 'h2', { class: 'fltd-stage__title', text: title } ), body ] )
		] );
	}

	/* ---------- Conditions ---------- */

	function condDef( type ) {
		return D.conditions.filter( function ( c ) {
			return c.value === type;
		} )[ 0 ] || D.conditions[ 0 ];
	}

	function multi( c, source ) {
		c.items = c.items || [];
		var wrap = h( 'div', { class: 'fltd-multi' } );
		var chips = h( 'ul', { class: 'fltd-chips' } );
		c.items.forEach( function ( v, i ) {
			var lbl = ( source.filter( function ( o ) {
				return String( o.value ) === String( v );
			} )[ 0 ] || { label: String( v ) } ).label;
			chips.appendChild( h( 'li', { class: 'fltd-chip' }, [ h( 'span', { text: lbl } ), iconButton( 'x', T.remove + ': ' + lbl, function () {
				c.items.splice( i, 1 );
				save( true );
			}, 'fltd-iconbtn--chip' ) ] ) );
		} );
		if ( c.items.length ) {
			wrap.appendChild( chips );
		}
		var left = source.filter( function ( o ) {
			return c.items.map( String ).indexOf( String( o.value ) ) === -1;
		} );
		wrap.appendChild( combo( '', left, function ( v ) {
			c.items.push( isNaN( Number( v ) ) ? v : Number( v ) );
			save( true );
		}, { placeholder: T.addItem } ) );
		return wrap;
	}

	function conditionValue( c ) {
		var def = condDef( c.type );
		var box = h( 'div', { class: 'fltd-cond__value' } );
		if ( def.kind === 'money' || def.kind === 'number' ) {
			box.appendChild( pills( 'op', c.op || 'gt', [ { value: 'gt', label: T.gt }, { value: 'lt', label: T.lt }, { value: 'between', label: T.between } ], function ( v ) {
				c.op = v;
				save( true );
			} ) );
			var row = h( 'div', { class: 'fltd-inline' } );
			var lead = def.kind === 'money' ? h( 'span', { class: 'fltd-affix', text: D.currency } ) : null;
			row.appendChild( h( 'span', { class: 'fltd-affixed' }, [ lead, num( c, 'value', { 'aria-label': def.label } ) ] ) );
			if ( c.op === 'between' ) {
				row.appendChild( h( 'span', { class: 'fltd-muted', text: T.and } ) );
				row.appendChild( h( 'span', { class: 'fltd-affixed' }, [ def.kind === 'money' ? h( 'span', { class: 'fltd-affix', text: D.currency } ) : null, num( c, 'value2', { 'aria-label': def.label + ' 2' } ) ] ) );
			}
			box.appendChild( row );
		} else if ( def.kind === 'products' ) {
			box.appendChild( multi( c, D.products ) );
		} else if ( def.kind === 'categories' ) {
			box.appendChild( multi( c, D.categories ) );
		} else if ( def.kind === 'countries' ) {
			box.appendChild( multi( c, D.countries ) );
		} else if ( def.kind === 'gateways' ) {
			box.appendChild( multi( c, D.gateways ) );
		} else if ( def.kind === 'text' ) {
			box.appendChild( text( c, 'value', { placeholder: T.anyCoupon, 'aria-label': def.label } ) );
		} else if ( def.kind === 'tag' ) {
			box.appendChild( text( c, 'value', { placeholder: 'vip', 'aria-label': T.tag } ) );
		}
		return box;
	}

	function conditionList( list, holder ) {
		var ul = h( 'ul', { class: 'fltd-conds' } );
		list.forEach( function ( c, i ) {
			var def = condDef( c.type );
			var li = h( 'li', { class: 'fltd-cond' }, [
				h( 'div', { class: 'fltd-cond__type' }, [ combo( c.type, D.conditions.map( function ( x ) {
					return { value: x.value, label: x.label };
				} ), function ( v ) {
					list[ i ] = { type: v, op: 'gt', value: '', value2: '', items: [] };
					save( true );
				} ) ] ),
				conditionValue( c ),
				iconButton( 'x', T.remove, function () {
					list.splice( i, 1 );
					save( true );
				}, 'fltd-iconbtn--danger' )
			] );
			if ( ! applies( def.subjects ) ) {
				li.appendChild( h( 'p', { class: 'fltd-warn-line', text: T.notForTrigger } ) );
			}
			ul.appendChild( li );
		} );
		holder.appendChild( ul );
		holder.appendChild( h( 'button', { type: 'button', class: 'fltd-btn fltd-btn--ghost', onclick: function () {
			list.push( { type: D.conditions[ 0 ].value, op: 'gt', value: '', value2: '', items: [] } );
			save( true );
		} }, [ icon( 'plus' ), T.addCondition ] ) );
	}

	function renderConditions() {
		var body = h( 'div', { class: 'fltd-stage__body' } );
		if ( state.conditions.length > 1 ) {
			body.appendChild( pills( 'match', state.match, [ { value: 'all', label: T.matchAll }, { value: 'any', label: T.matchAny } ], function ( v ) {
				state.match = v;
				save( false );
			} ) );
		}
		if ( ! state.conditions.length ) {
			body.appendChild( h( 'p', { class: 'fltd-muted', text: T.noConditions } ) );
		}
		conditionList( state.conditions, body );
		return stage( 'filter', T.only, body, 'conditions' );
	}

	/* ---------- Steps ---------- */

	function blankStep( type ) {
		var s = { type: type, delay: { value: 0, unit: 'hours' } };
		if ( type === 'email' ) {
			Object.assign( s, { subject: '', heading: '', body: '', button: '', link: '' } );
		} else if ( type === 'coupon' ) {
			Object.assign( s, { discount_type: 'percent', amount: '10', expiry_days: 14, prefix: 'THANKS', min_spend: '', individual_use: true, free_shipping: false, shareable: false, uses: 5 } );
		} else if ( type === 'order_note' ) {
			Object.assign( s, { note: '', customer: false } );
		} else if ( type === 'order_status' ) {
			s.status = 'completed';
		} else if ( type === 'add_tag' || type === 'remove_tag' ) {
			s.tag = '';
		} else if ( type === 'webhook' ) {
			s.url = 'https://';
		} else if ( type === 'sms' ) {
			s.body = '';
		} else if ( type === 'branch' ) {
			Object.assign( s, { match: 'all', conditions: [], then: [], else: [] } );
		}
		return s;
	}

	function delayRow( s ) {
		s.delay = s.delay || { value: 0, unit: 'hours' };
		var row = h( 'div', { class: 'fltd-wait' }, [ icon( 'clock' ) ] );
		var lab = nid( 'wait' );
		row.appendChild( h( 'span', { class: 'fltd-wait__label', id: lab, text: T.wait } ) );
		row.appendChild( num( s.delay, 'value', { inputmode: 'numeric', 'aria-labelledby': lab } ) );
		row.appendChild( pills( 'unit', s.delay.unit, [ { value: 'minutes', label: T.minutes }, { value: 'hours', label: T.hours }, { value: 'days', label: T.daysUnit } ], function ( v ) {
			s.delay.unit = v;
			save( false );
		} ) );
		return row;
	}

	function mergeBar() {
		var bar = h( 'div', { class: 'fltd-tags', role: 'group', 'aria-label': T.insertTag } );
		Object.keys( D.mergeTags ).forEach( function ( tag ) {
			bar.appendChild( h( 'button', { type: 'button', class: 'fltd-tagbtn', title: D.mergeTags[ tag ], onclick: function () {
				var f = lastField;
				if ( ! f || ! document.body.contains( f ) ) {
					return;
				}
				var a = f.selectionStart || f.value.length;
				var b = f.selectionEnd || f.value.length;
				f.value = f.value.slice( 0, a ) + tag + f.value.slice( b );
				f.dispatchEvent( new Event( 'input' ) );
				f.focus();
				f.setSelectionRange( a + tag.length, a + tag.length );
			} }, [ tag ] ) );
		} );
		return bar;
	}

	function post( action, data ) {
		var body = new window.FormData();
		body.append( 'action', action );
		body.append( 'nonce', D.nonce );
		Object.keys( data ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		return window.fetch( D.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.json();
		} );
	}

	function openPreview( html ) {
		var wrap = document.getElementById( 'fltd-preview' );
		var frame = document.getElementById( 'fltd-preview-frame' );
		frame.srcdoc = html;
		wrap.hidden = false;
		document.getElementById( 'fltd-preview-close' ).focus();
	}

	function emailFields( s, box ) {
		box.appendChild( field( T.subject, text( s, 'subject' ) ) );
		box.appendChild( field( T.heading, text( s, 'heading' ) ) );
		box.appendChild( field( T.body, area( s, 'body', 8 ) ) );
		box.appendChild( mergeBar() );
		var two = h( 'div', { class: 'fltd-row' } );
		two.appendChild( field( T.button, text( s, 'button' ) ) );
		two.appendChild( field( T.link, text( s, 'link', { placeholder: '{cart.link}' } ) ) );
		box.appendChild( two );
		var status = h( 'p', { class: 'fltd-inline-status', role: 'status' } );
		var payload = function () {
			return { step: JSON.stringify( s ), order: previewOrder, trigger: state.trigger.type, transactional: state.transactional ? '1' : '' };
		};
		box.appendChild( h( 'div', { class: 'fltd-actions' }, [
			h( 'button', { type: 'button', class: 'fltd-btn', onclick: function ( e ) {
				var b = e.currentTarget;
				b.setAttribute( 'aria-busy', 'true' );
				post( 'fltd_preview', payload() ).then( function ( r ) {
					b.removeAttribute( 'aria-busy' );
					if ( r && r.success ) {
						openPreview( r.data.html );
					} else {
						status.textContent = ( r && r.data && r.data.message ) || T.netError;
					}
				} ).catch( function () {
					b.removeAttribute( 'aria-busy' );
					status.textContent = T.netError;
				} );
			} }, [ icon( 'eye' ), T.preview ] ),
			h( 'button', { type: 'button', class: 'fltd-btn', onclick: function ( e ) {
				var b = e.currentTarget;
				b.setAttribute( 'aria-busy', 'true' );
				status.textContent = T.working;
				post( 'fltd_send_test', payload() ).then( function ( r ) {
					b.removeAttribute( 'aria-busy' );
					status.textContent = r && r.success ? T.sentTest.replace( '%s', r.data.to ) : ( ( r && r.data && r.data.message ) || T.testFailed );
					if ( r && r.success && window.fltdUi ) {
						window.fltdUi.toast( status.textContent );
					}
				} ).catch( function () {
					b.removeAttribute( 'aria-busy' );
					status.textContent = T.netError;
				} );
			} }, [ icon( 'send' ), T.sendTest ] ),
			status
		] ) );
	}

	function stepFields( s, box, depth ) {
		if ( s.type === 'email' ) {
			emailFields( s, box );
		} else if ( s.type === 'coupon' ) {
			box.appendChild( pills( 'dt', s.discount_type, [ { value: 'percent', label: T.percent }, { value: 'fixed_cart', label: T.fixed } ], function ( v ) {
				s.discount_type = v;
				save( true );
			} ) );
			var g = h( 'div', { class: 'fltd-grid3' } );
			g.appendChild( field( T.amount, h( 'span', { class: 'fltd-affixed' }, [ h( 'span', { class: 'fltd-affix', text: s.discount_type === 'percent' ? '%' : D.currency } ), num( s, 'amount' ) ] ) ) );
			g.appendChild( field( T.expiry, num( s, 'expiry_days', { inputmode: 'numeric' } ) ) );
			g.appendChild( field( T.prefix, text( s, 'prefix', { maxlength: 12, class: 'fltd-input fltd-input--code' } ) ) );
			g.appendChild( field( T.minSpend, num( s, 'min_spend' ) ) );
			box.appendChild( g );
			box.appendChild( toggle( s, 'individual_use', T.individual ) );
			box.appendChild( toggle( s, 'free_shipping', T.freeShipping ) );
			box.appendChild( toggle( s, 'shareable', T.shareable, function () {
				save( true );
			} ) );
			if ( s.shareable ) {
				box.appendChild( field( T.uses, num( s, 'uses', { inputmode: 'numeric' } ) ) );
			}
			box.appendChild( h( 'p', { class: 'fltd-field__hint', text: s.shareable ? T.shareHint : T.couponHint } ) );
		} else if ( s.type === 'order_note' ) {
			box.appendChild( field( T.note, area( s, 'note', 3 ) ) );
			box.appendChild( toggle( s, 'customer', T.customerNote ) );
		} else if ( s.type === 'order_status' ) {
			box.appendChild( field( T.newStatus, combo( s.status, D.statuses, function ( v ) {
				s.status = v;
				save( false );
			} ) ) );
		} else if ( s.type === 'add_tag' || s.type === 'remove_tag' ) {
			box.appendChild( field( T.tag, text( s, 'tag', { placeholder: 'vip' } ) ) );
		} else if ( s.type === 'webhook' ) {
			box.appendChild( field( T.webhookUrl, text( s, 'url', { type: 'url', inputmode: 'url', placeholder: 'https://hooks.example.com/edevrun-customer-lifecycle-automation' } ), T.webhookHint ) );
		} else if ( s.type === 'sms' ) {
			box.appendChild( field( T.smsBody, area( s, 'body', 3 ), T.smsHint ) );
			box.appendChild( mergeBar() );
		} else if ( s.type === 'branch' ) {
			s.conditions = s.conditions || [];
			s.then = s.then || [];
			s.else = s.else || [];
			var cond = h( 'div', { class: 'fltd-branch__if' }, [ h( 'h4', { text: T.ifThis } ) ] );
			if ( s.conditions.length > 1 ) {
				cond.appendChild( pills( 'bm', s.match, [ { value: 'all', label: T.matchAll }, { value: 'any', label: T.matchAny } ], function ( v ) {
					s.match = v;
					save( false );
				} ) );
			}
			conditionList( s.conditions, cond );
			box.appendChild( cond );
			[ [ 'then', T.thenSteps ], [ 'else', T.elseSteps ] ].forEach( function ( p ) {
				var col = h( 'div', { class: 'fltd-branch__col fltd-branch__col--' + p[ 0 ] }, [ h( 'h4', { text: p[ 1 ] } ) ] );
				stepList( s[ p[ 0 ] ], col, depth + 1 );
				box.appendChild( col );
			} );
		}
	}

	function stepList( list, holder, depth ) {
		var ol = h( 'ol', { class: 'fltd-steps' + ( depth ? ' fltd-steps--nested' : '' ) } );
		if ( ! list.length ) {
			holder.appendChild( h( 'p', { class: 'fltd-muted', text: T.noSteps } ) );
		}
		var types = D.actions.filter( function ( a ) {
			return depth === 0 || a.value !== 'branch';
		} );
		list.forEach( function ( s, i ) {
			var def = D.actions.filter( function ( a ) {
				return a.value === s.type;
			} )[ 0 ] || { label: s.type, subjects: [] };
			var head = h( 'div', { class: 'fltd-step__head' }, [
				h( 'span', { class: 'fltd-step__num', 'aria-hidden': 'true' }, [ icon( ACTION_ICON[ s.type ] || 'bolt' ) ] ),
				h( 'span', { class: 'fltd-sr', text: T.step.replace( '%d', i + 1 ) } ),
				h( 'div', { class: 'fltd-step__type' }, [ combo( s.type, types.map( function ( a ) {
					return { value: a.value, label: a.label };
				} ), function ( v ) {
					var d = s.delay;
					list[ i ] = blankStep( v );
					list[ i ].delay = d;
					save( true );
				} ) ] ),
				h( 'div', { class: 'fltd-step__tools' }, [
					i > 0 ? iconButton( 'up', T.moveUp, function () {
						list.splice( i - 1, 0, list.splice( i, 1 )[ 0 ] );
						save( true );
					} ) : null,
					i < list.length - 1 ? iconButton( 'down', T.moveDown, function () {
						list.splice( i + 1, 0, list.splice( i, 1 )[ 0 ] );
						save( true );
					} ) : null,
					iconButton( 'x', T.remove, function () {
						list.splice( i, 1 );
						save( true );
					}, 'fltd-iconbtn--danger' )
				] )
			] );
			var body = h( 'div', { class: 'fltd-step__body' } );
			if ( ! applies( def.subjects ) ) {
				body.appendChild( h( 'p', { class: 'fltd-warn-line', text: T.notForTrigger } ) );
			}
			stepFields( s, body, depth );
			ol.appendChild( h( 'li', { class: 'fltd-step fltd-step--' + s.type }, [ delayRow( s ), h( 'div', { class: 'fltd-step__card' }, [ head, body ] ) ] ) );
		} );
		holder.appendChild( ol );
		var add = h( 'div', { class: 'fltd-addstep' }, [ h( 'span', { class: 'fltd-addstep__label', text: T.addStep } ) ] );
		types.forEach( function ( a ) {
			add.appendChild( h( 'button', { type: 'button', class: 'fltd-btn fltd-btn--ghost fltd-btn--sm', onclick: function () {
				list.push( blankStep( a.value ) );
				save( true );
			} }, [ icon( ACTION_ICON[ a.value ] || 'plus' ), a.label ] ) );
		} );
		holder.appendChild( add );
	}

	function renderSteps() {
		var body = h( 'div', { class: 'fltd-stage__body' } );
		stepList( state.actions, body, 0 );
		return stage( 'send', T.then, body, 'steps' );
	}

	/* ---------- Dry run ---------- */

	function renderDryRun() {
		var card = document.getElementById( 'fltd-dryrun' );
		if ( ! card || card.dataset.ready ) {
			return;
		}
		card.dataset.ready = '1';
		card.appendChild( h( 'h2', { text: T.dryRun } ) );
		card.appendChild( h( 'p', { class: 'fltd-muted', text: T.dryRunHint } ) );
		if ( ! D.orders.length ) {
			card.appendChild( h( 'p', { text: T.noOrders } ) );
			return;
		}
		var out = h( 'div', { class: 'fltd-dry-out', role: 'status' } );
		var c = combo( '', D.orders, function ( v ) {
			previewOrder = v;
		}, { placeholder: T.pickOrder } );
		card.appendChild( h( 'div', { class: 'fltd-inline fltd-inline--wide' }, [ c, h( 'button', { type: 'button', class: 'fltd-btn fltd-btn--primary', onclick: function ( e ) {
			if ( ! previewOrder ) {
				out.textContent = T.pickOrder;
				return;
			}
			var b = e.currentTarget;
			b.setAttribute( 'aria-busy', 'true' );
			post( 'fltd_dry_run', { order: previewOrder, config: input.value } ).then( function ( r ) {
				b.removeAttribute( 'aria-busy' );
				out.innerHTML = '';
				if ( ! r || ! r.success ) {
					out.appendChild( h( 'p', { class: 'fltd-note fltd-note--bad', text: ( r && r.data && r.data.message ) || T.netError } ) );
					return;
				}
				var d = r.data;
				out.appendChild( h( 'p', { class: 'fltd-note ' + ( d.pass ? 'fltd-note--ok' : 'fltd-note--warn' ), text: d.pass ? T.pass : T.fail } ) );
				if ( d.conditions.length ) {
					var ul = h( 'ul', { class: 'fltd-checks' } );
					d.conditions.forEach( function ( x ) {
						ul.appendChild( h( 'li', { class: x[ 1 ] ? 'is-met' : 'is-not' }, [ h( 'strong', { text: x[ 0 ] } ), ' ', h( 'span', { text: x[ 1 ] ? T.met : T.notMet } ) ] ) );
					} );
					out.appendChild( ul );
				}
				if ( ! d.marketing ) {
					out.appendChild( h( 'p', { class: 'fltd-warn-line', text: T.optedOut } ) );
				}
				if ( d.preview ) {
					out.appendChild( h( 'button', { type: 'button', class: 'fltd-btn', onclick: function () {
						openPreview( d.preview );
					} }, [ icon( 'eye' ), T.preview ] ) );
				}
			} ).catch( function () {
				b.removeAttribute( 'aria-busy' );
				out.textContent = T.netError;
			} );
		} }, [ T.runTest ] ) ] ) );
		card.appendChild( out );
		if ( window.fltdUi ) {
			window.fltdUi.init( card );
		}
	}

	/* ---------- Render ---------- */

	function render() {
		root.querySelectorAll( '.fltd-combo__button[aria-controls]' ).forEach( function ( b ) {
			var p = document.getElementById( b.getAttribute( 'aria-controls' ) );
			if ( p ) {
				p.remove();
			}
		} );
		var focusId = document.activeElement && root.contains( document.activeElement ) ? document.activeElement.getAttribute( 'aria-label' ) : null;
		root.innerHTML = '';
		root.appendChild( renderTrigger() );
		root.appendChild( renderConditions() );
		root.appendChild( renderSteps() );
		if ( window.fltdUi ) {
			window.fltdUi.init( root );
		}
		if ( focusId ) {
			var again = root.querySelector( '[aria-label="' + focusId.replace( /"/g, '' ) + '"]' );
			if ( again ) {
				again.focus();
			}
		}
	}

	var tx = document.getElementById( 'fltd-transactional' );
	if ( tx ) {
		state.transactional = tx.checked;
		tx.addEventListener( 'change', function () {
			state.transactional = tx.checked;
			save( false );
		} );
	}
	var close = document.getElementById( 'fltd-preview-close' );
	var sheet = document.getElementById( 'fltd-preview' );
	if ( close && sheet ) {
		close.addEventListener( 'click', function () {
			sheet.hidden = true;
		} );
		sheet.addEventListener( 'click', function ( e ) {
			if ( e.target === sheet ) {
				sheet.hidden = true;
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && ! sheet.hidden ) {
				sheet.hidden = true;
			}
		} );
	}
	document.getElementById( 'fltd-editor' ).addEventListener( 'submit', function () {
		input.value = JSON.stringify( state );
	} );
	input.value = JSON.stringify( state );
	render();
	renderDryRun();
}() );
