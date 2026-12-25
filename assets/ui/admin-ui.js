/**
 * eDevRun admin UI kit (shared source; tools/sync-ui.sh copies it into each plugin with its own prefix).
 *
 * Markup contracts:
 *  Combobox:  <div class="fltd-combo" data-fltd-combo data-name="field_name" data-value="current"
 *                  data-placeholder="Choose..." data-search="Search..." data-empty="No match.">
 *               <script type="application/json">[{"value":"a","label":"A"}]</script>
 *             </div>
 *             A hidden input named data-name carries the value for normal form posts.
 *  Confirm:   <button class="fltd-btn" data-fltd-confirm="Delete 3 items?" data-fltd-yes="Delete" data-fltd-no="Cancel">
 *             First click shows an inline question next to the button; "yes" submits its form / follows its href.
 *  Toast:     window.fltdUi.toast( 'Saved.' )
 */
( function () {
	'use strict';

	var uid = 0;

	function el( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( text ) {
			n.textContent = text;
		}
		return n;
	}

	function liveRegion() {
		var r = document.querySelector( '.fltd-live' );
		if ( ! r ) {
			r = el( 'div', 'fltd-live' );
			r.setAttribute( 'role', 'status' );
			r.setAttribute( 'aria-live', 'polite' );
			document.body.appendChild( r );
		}
		return r;
	}

	function toast( msg ) {
		var t = el( 'div', 'fltd-toast', msg );
		liveRegion().appendChild( t );
		window.setTimeout( function () {
			t.remove();
		}, 4000 );
	}

	function normalize( s ) {
		return String( s ).toLowerCase().normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' );
	}

	function initCombo( root ) {
		if ( root.dataset.fltdReady ) {
			return;
		}
		root.dataset.fltdReady = '1';
		var json = root.querySelector( 'script[type="application/json"]' );
		var options = [];
		try {
			options = JSON.parse( json ? json.textContent : '[]' );
		} catch ( e ) {
			options = [];
		}
		var id = 'fltd-combo-' + ( ++uid );
		var name = root.dataset.name;
		var value = root.dataset.value || '';
		var placeholder = root.dataset.placeholder || '';
		var labelId = root.dataset.labelledby || '';

		var hidden = el( 'input' );
		hidden.type = 'hidden';
		hidden.name = name;
		hidden.value = value;

		var button = el( 'button', 'fltd-combo__button' );
		button.type = 'button';
		button.id = root.dataset.buttonId || id + '-btn';
		button.setAttribute( 'aria-haspopup', 'listbox' );
		button.setAttribute( 'aria-expanded', 'false' );
		button.setAttribute( 'aria-controls', id + '-pop' );
		if ( labelId ) {
			button.setAttribute( 'aria-labelledby', labelId + ' ' + button.id );
		}
		var valueSpan = el( 'span', 'fltd-combo__value' );
		button.appendChild( valueSpan );
		button.appendChild( el( 'span', 'fltd-combo__chev' ) );

		var pop = el( 'div', 'fltd-pop' );
		pop.id = id + '-pop';
		pop.hidden = true;
		var search = el( 'input', 'fltd-pop__search' );
		search.type = 'search';
		search.setAttribute( 'aria-label', root.dataset.search || 'Search' );
		search.placeholder = root.dataset.search || 'Search';
		var list = el( 'ul', 'fltd-pop__list' );
		list.setAttribute( 'role', 'listbox' );
		list.id = id + '-list';
		pop.appendChild( search );
		pop.appendChild( list );
		if ( options.length < 7 ) {
			search.hidden = true;
		}

		root.appendChild( hidden );
		root.appendChild( button );
		document.body.appendChild( pop );

		var active = -1;
		var shown = [];

		function labelOf( v ) {
			for ( var i = 0; i < options.length; i++ ) {
				if ( String( options[ i ].value ) === String( v ) ) {
					return options[ i ].label;
				}
			}
			return '';
		}

		function paintValue() {
			var l = labelOf( hidden.value );
			valueSpan.textContent = l || placeholder;
			valueSpan.classList.toggle( 'fltd-combo__value--empty', ! l );
		}

		function render() {
			var q = normalize( search.value.trim() );
			list.innerHTML = '';
			shown = options.filter( function ( o ) {
				return ! q || normalize( o.label ).indexOf( q ) !== -1;
			} );
			if ( ! shown.length ) {
				list.appendChild( el( 'li', 'fltd-pop__empty', root.dataset.empty || 'No match.' ) );
				return;
			}
			shown.forEach( function ( o, i ) {
				var li = el( 'li' );
				li.setAttribute( 'role', 'presentation' );
				var b = el( 'button', 'fltd-pop__opt', o.label );
				b.type = 'button';
				b.id = id + '-opt-' + i;
				b.setAttribute( 'role', 'option' );
				b.setAttribute( 'aria-selected', String( String( o.value ) === String( hidden.value ) ) );
				b.addEventListener( 'click', function () {
					choose( o.value );
				} );
				li.appendChild( b );
				list.appendChild( li );
			} );
			setActive( Math.max( 0, shown.findIndex( function ( o ) {
				return String( o.value ) === String( hidden.value );
			} ) ) );
		}

		function setActive( i ) {
			var opts = list.querySelectorAll( '.fltd-pop__opt' );
			if ( ! opts.length ) {
				return;
			}
			active = Math.max( 0, Math.min( i, opts.length - 1 ) );
			opts.forEach( function ( o, j ) {
				o.dataset.active = String( j === active );
			} );
			opts[ active ].scrollIntoView( { block: 'nearest' } );
			search.setAttribute( 'aria-activedescendant', opts[ active ].id );
		}

		function place() {
			var r = button.getBoundingClientRect();
			var vv = window.visualViewport;
			var vh = vv ? vv.height : window.innerHeight;
			var below = vh - r.bottom;
			var h = Math.min( pop.scrollHeight || 340, 340 );
			pop.style.left = r.left + 'px';
			pop.style.width = Math.max( r.width, 240 ) + 'px';
			if ( below < h + 12 && r.top > below ) {
				pop.style.top = Math.max( 8, r.top - h - 6 ) + 'px';
			} else {
				pop.style.top = r.bottom + 6 + 'px';
			}
		}

		function open() {
			pop.hidden = false;
			button.setAttribute( 'aria-expanded', 'true' );
			search.value = '';
			render();
			place();
			if ( ! search.hidden ) {
				search.focus();
			} else {
				var sel = list.querySelector( '[data-active="true"]' );
				if ( sel ) {
					sel.focus();
				}
			}
		}

		function close( refocus ) {
			if ( pop.hidden ) {
				return;
			}
			pop.hidden = true;
			button.setAttribute( 'aria-expanded', 'false' );
			if ( refocus ) {
				button.focus();
			}
		}

		function choose( v ) {
			hidden.value = v;
			paintValue();
			close( true );
			hidden.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			root.dispatchEvent( new CustomEvent( 'fltd:change', { bubbles: true, detail: { value: v } } ) );
		}

		button.addEventListener( 'click', function () {
			if ( pop.hidden ) {
				open();
			} else {
				close( false );
			}
		} );
		button.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) {
				e.preventDefault();
				open();
			}
		} );
		search.addEventListener( 'input', render );
		pop.addEventListener( 'keydown', function ( e ) {
			var count = list.querySelectorAll( '.fltd-pop__opt' ).length;
			if ( e.key === 'ArrowDown' ) {
				e.preventDefault();
				setActive( active + 1 );
			} else if ( e.key === 'ArrowUp' ) {
				e.preventDefault();
				setActive( active - 1 );
			} else if ( e.key === 'PageDown' ) {
				e.preventDefault();
				setActive( active + 6 );
			} else if ( e.key === 'PageUp' ) {
				e.preventDefault();
				setActive( active - 6 );
			} else if ( e.key === 'Home' && e.target !== search ) {
				e.preventDefault();
				setActive( 0 );
			} else if ( e.key === 'End' && e.target !== search ) {
				e.preventDefault();
				setActive( count - 1 );
			} else if ( e.key === 'Enter' ) {
				e.preventDefault();
				if ( shown[ active ] ) {
					choose( shown[ active ].value );
				}
			} else if ( e.key === 'Escape' ) {
				e.preventDefault();
				e.stopPropagation();
				close( true );
			} else if ( e.key === 'Tab' ) {
				close( false );
			}
		} );
		document.addEventListener( 'pointerdown', function ( e ) {
			if ( ! pop.hidden && ! pop.contains( e.target ) && ! button.contains( e.target ) ) {
				close( false );
			}
		} );
		window.addEventListener( 'resize', function () {
			if ( ! pop.hidden ) {
				place();
			}
		} );
		window.addEventListener( 'scroll', function () {
			if ( ! pop.hidden ) {
				place();
			}
		}, true );
		paintValue();
	}

	function initConfirm( btn ) {
		if ( btn.dataset.fltdReady ) {
			return;
		}
		btn.dataset.fltdReady = '1';
		btn.addEventListener( 'click', function ( e ) {
			if ( btn.dataset.fltdConfirmed === '1' ) {
				return;
			}
			e.preventDefault();
			var box = el( 'span', 'fltd-confirm' );
			box.setAttribute( 'role', 'alert' );
			box.appendChild( el( 'span', '', btn.dataset.fltdConfirm ) );
			var yes = el( 'button', 'fltd-btn fltd-btn--danger', btn.dataset.fltdYes || 'Yes' );
			yes.type = 'button';
			var no = el( 'button', 'fltd-btn', btn.dataset.fltdNo || 'Cancel' );
			no.type = 'button';
			box.appendChild( yes );
			box.appendChild( no );
			btn.hidden = true;
			btn.insertAdjacentElement( 'afterend', box );
			no.focus();
			function cancel() {
				box.remove();
				btn.hidden = false;
				btn.focus();
			}
			no.addEventListener( 'click', cancel );
			box.addEventListener( 'keydown', function ( k ) {
				if ( k.key === 'Escape' ) {
					k.stopPropagation();
					cancel();
				}
			} );
			yes.addEventListener( 'click', function () {
				btn.dataset.fltdConfirmed = '1';
				btn.hidden = false;
				box.remove();
				btn.click();
			} );
		} );
	}

	function init( scope ) {
		( scope || document ).querySelectorAll( '[data-fltd-combo]' ).forEach( initCombo );
		( scope || document ).querySelectorAll( '[data-fltd-confirm]' ).forEach( initConfirm );
	}

	window.fltdUi = { init: init, toast: toast };
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			init();
		} );
	} else {
		init();
	}
}() );
