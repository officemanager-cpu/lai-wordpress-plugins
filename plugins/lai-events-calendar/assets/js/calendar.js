/**
 * Calendar: open an accessible details dialog when an event chip is clicked.
 * No dependencies.
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var cal = document.getElementById( 'cec-calendar' );
		if ( ! cal ) {
			return;
		}
		// 1.11.1: looked up when needed, because a phone may swap the calendar's
		// contents (and the dialog inside it) for the List view after loading.
		var modal   = null;
		var content = null;
		function findModal() {
			modal   = document.getElementById( 'cec-modal' );
			content = document.getElementById( 'cec-modal-content' );
			return !! ( modal ? content : null );
		}

		var lastFocused = null;

		// 1.11.8: the pop-up is built from elements and text nodes, not an HTML
		// string, so an event's words are always shown as text (Aikido scan, 12/11/2026).
		function str( value ) {
			return value == null ? '' : String( value );
		}

		// An element with attributes and, optionally, some text and child nodes.
		function el( tag, attrs, children ) {
			var node = document.createElement( tag );
			var name;
			for ( name in attrs || {} ) {
				if ( Object.prototype.hasOwnProperty.call( attrs, name ) ) {
					node.setAttribute( name, attrs[ name ] );
				}
			}
			add( node, children );
			return node;
		}

		// Append text (a string) or nodes (or a list of either) to a node.
		function add( node, children ) {
			if ( children == null ) {
				return;
			}
			if ( Object.prototype.toString.call( children ) !== '[object Array]' ) {
				children = [ children ];
			}
			for ( var i = 0; i < children.length; i++ ) {
				if ( children[ i ] == null ) {
					continue;
				}
				node.appendChild( 'object' === typeof children[ i ] ? children[ i ] : document.createTextNode( str( children[ i ] ) ) );
			}
		}

		function clear( node ) {
			while ( node.firstChild ) {
				node.removeChild( node.firstChild );
			}
		}

		function srText( text ) {
			return el( 'span', { 'class': 'screen-reader-text' }, text );
		}

		// The description is HTML the server already cleaned with wp_kses_post.
		// It is parsed in a separate, inert document (nothing loads or runs there)
		// and its nodes are brought into the page.
		function descNodes( html ) {
			var out = [];
			if ( ! window.DOMParser ) {
				return out;
			}
			var body = new DOMParser().parseFromString( str( html ), 'text/html' ).body;
			if ( ! body ) {
				return out;
			}
			for ( var i = 0; i < body.childNodes.length; i++ ) {
				out.push( document.importNode( body.childNodes[ i ], true ) );
			}
			return out;
		}

		function openModal( data ) {
			if ( ! findModal() ) {
				return;
			}
			var parts = [];
			parts.push( el( 'h3', { id: 'cec-modal-title', 'class': 'cec-modal-title' }, data.title ) );
			var dl = el( 'dl', { 'class': 'cec-modal-dl' } );
			if ( data.when ) {
				add( dl, [ el( 'dt', null, 'When' ), el( 'dd', null, data.when ) ] );
			}
			if ( data.category ) {
				add( dl, [ el( 'dt', null, 'Category' ), el( 'dd', null, el( 'span', { 'class': 'cec-tag' }, data.category ) ) ] );
			}
			if ( data.attend ) {
				add( dl, [ el( 'dt', null, 'How to attend' ), el( 'dd', null, data.attend ) ] );
			}
			if ( data.location ) {
				add( dl, [ el( 'dt', null, 'Location' ), el( 'dd', null, data.location ) ] );
			}
			if ( data.address ) {
				var lines = str( data.address ).split( '\n' );
				var addr  = el( 'dd' );
				for ( var i = 0; i < lines.length; i++ ) {
					if ( i > 0 ) {
						addr.appendChild( el( 'br' ) );
					}
					add( addr, lines[ i ] );
				}
				add( dl, [ el( 'dt', null, 'Address' ), addr ] );
			}
			parts.push( dl );
			// 1.11.0: Add to calendar (this date).
			var addIcs  = data.ics && /^https?:\/\//i.test( data.ics );
			var addGcal = data.gcal && /^https:\/\/calendar\.google\.com\//i.test( data.gcal );
			if ( addIcs || addGcal ) {
				var addCal = el( 'div', { 'class': 'cec-add-cal-links' } );
				if ( addIcs ) {
					add( addCal, [ el( 'a', { href: data.ics, rel: 'nofollow', download: '' }, 'Apple / Outlook (.ics)' ), ' ' ] );
				}
				if ( addGcal ) {
					add( addCal, el( 'a', { href: data.gcal, target: '_blank', rel: 'noopener nofollow' }, [ 'Google Calendar', srText( ' (opens in a new tab)' ) ] ) );
				}
				parts.push( el( 'details', { 'class': 'cec-add-cal cec-modal-addcal' }, [ el( 'summary', { 'class': 'cec-btn cec-btn-secondary' }, 'Add to calendar' ), addCal ] ) );
			}
			if ( data.register && /^(https?:\/\/|\/(?!\/))/i.test( data.register ) ) {
				var regAttrs = { 'class': 'cec-btn cec-btn-primary wp-element-button cec-register-btn', href: data.register };
				if ( data.registerExternal ) {
					regAttrs.target = '_blank';
					regAttrs.rel    = 'noopener';
				}
				parts.push( el( 'p', { 'class': 'cec-modal-register' }, el( 'a', regAttrs, [ 'Register ', srText( 'for ' + str( data.title ) + ( data.registerExternal ? ' (opens in a new tab)' : '' ) ) ] ) ) );
			}
			if ( data.join && /^https?:\/\//i.test( data.join ) ) {
				parts.push( el( 'p', { 'class': 'cec-modal-join' }, el( 'a', { 'class': 'cec-btn cec-btn-primary wp-element-button cec-join-btn', href: data.join, target: '_blank', rel: 'noopener' }, [ 'Join virtual meeting \u2192', srText( ' for ' + str( data.title ) + ' (opens in a new tab)' ) ] ) ) );
			}
			if ( data.desc ) {
				parts.push( el( 'div', { 'class': 'cec-modal-desc' }, descNodes( data.desc ) ) );
			}
			// 1.11.4: only an http(s) address or a path on this site, like the other links here.
			if ( data.url && /^(https?:\/\/|\/(?!\/))/i.test( data.url ) ) {
				parts.push( el( 'p', null, el( 'a', { 'class': 'cec-btn cec-btn-secondary', href: data.url, target: '_blank', rel: 'noopener' }, 'Visit event website \u2192' ) ) );
			}
			if ( data.flyer && /^https?:\/\//i.test( data.flyer ) ) {
				var flyer = el( 'div', { 'class': 'cec-modal-flyer' } );
				if ( data.flyerImg && /^https?:\/\//i.test( data.flyerImg ) ) {
					add( flyer, el( 'a', { href: data.flyer, target: '_blank', rel: 'noopener' }, el( 'img', { src: data.flyerImg, alt: str( data.flyerAlt || ( 'Flyer for ' + data.title ) ), loading: 'lazy' } ) ) );
				}
				add( flyer, el( 'p', null, el( 'a', { 'class': 'cec-btn cec-btn-secondary', href: data.flyer, target: '_blank', rel: 'noopener' }, 'View flyer \u2192' ) ) );
				parts.push( flyer );
			}
			clear( content );
			add( content, parts );
			modal.hidden = false;
			document.body.classList.add( 'cec-modal-open' );

			var closeBtn = modal.querySelector( '.cec-modal-close' );
			if ( closeBtn ) {
				closeBtn.focus();
			}
		}

		function closeModal() {
			if ( ! findModal() ) {
				return;
			}
			modal.hidden = true;
			document.body.classList.remove( 'cec-modal-open' );
			clear( content );
			if ( lastFocused && typeof lastFocused.focus === 'function' ) {
				lastFocused.focus();
			}
		}

		// Delegate chip clicks.
		cal.addEventListener( 'click', function ( e ) {
			var chip = e.target.closest ? e.target.closest( '.cec-event-chip' ) : null;
			if ( ! chip ) {
				return;
			}
			var raw = chip.getAttribute( 'data-cec-event' );
			if ( ! raw ) {
				return;
			}
			var data;
			try {
				data = JSON.parse( raw );
			} catch ( err ) {
				return;
			}
			lastFocused = chip;
			openModal( data );
		} );

		// Close handlers (delegated, so they survive a swap of the calendar's contents).
		cal.addEventListener( 'click', function ( e ) {
			if ( e.target.hasAttribute && e.target.hasAttribute( 'data-cec-close' ) ) {
				closeModal();
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key ) {
				if ( findModal() ) {
					if ( ! modal.hidden ) {
						closeModal();
					}
				}
			}
		} );
	} );
} )();

/* "+N more" on busy days (v1.7). Without JavaScript every event shows. */
( function () {
	'use strict';
	document.addEventListener( 'DOMContentLoaded', function () {
		Array.prototype.forEach.call( document.querySelectorAll( '.cec-calendar' ), function ( cal ) {
			cal.classList.add( 'cec-js' );
		} );
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest ? e.target.closest( '.cec-day-more' ) : null;
			if ( ! btn ) {
				return;
			}
			var cell = btn.closest( 'td' );
			var open = cell.classList.toggle( 'cec-day--expanded' );
			btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			btn.textContent = open ? btn.getAttribute( 'data-less' ) : btn.getAttribute( 'data-more' );
		} );
	} );
} )();

/*
 * 1.11.1: phones open the calendar in the List view.
 * On a narrow screen (under 640px, where the calendar switches to its phone
 * layout) a plain visit to the calendar page swaps in the phone view (List).
 * The address stays the same and nothing else on the page changes. A view
 * picked on a phone (for example Month) is remembered in this browser only
 * (localStorage) and used next time instead. Computers and tablets, links
 * that already name a view, date or search, and visitors without JavaScript
 * see the calendar exactly as the server sent it.
 */
( function () {
	'use strict';
	var STORE_KEY = 'cec_phone_view';
	var PHONE     = '(max-width: 639.98px)';
	var KEYS      = [ 'cec_view', 'cec_month', 'cec_date', 'cec_q', 'cec_cat' ];

	function isPhone() {
		return !! ( window.matchMedia ? window.matchMedia( PHONE ).matches : false );
	}
	function remembered() {
		try {
			return window.localStorage.getItem( STORE_KEY ) || '';
		} catch ( err ) {
			return '';
		}
	}
	function remember( view ) {
		try {
			window.localStorage.setItem( STORE_KEY, view );
		} catch ( err ) {
			// Private browsing or storage turned off: nothing to remember.
		}
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var cal = document.getElementById( 'cec-calendar' );
		if ( ! cal ) {
			return;
		}
		var phoneView = cal.getAttribute( 'data-cec-phone-view' ) || '';
		if ( ! phoneView ) {
			return;
		}
		var views = ( cal.getAttribute( 'data-cec-views' ) || '' ).split( ',' );

		// Remember the view a visitor picks on a phone.
		cal.addEventListener( 'click', function ( e ) {
			var link = e.target.closest ? e.target.closest( '.cec-view-link' ) : null;
			if ( ! link ) {
				return;
			}
			var picked = link.getAttribute( 'data-cec-view' ) || '';
			if ( isPhone() ) {
				if ( views.indexOf( picked ) !== -1 ) {
					remember( picked );
				}
			}
		} );

		if ( ! isPhone() || ! window.fetch || ! window.DOMParser || ! window.URLSearchParams ) {
			return;
		}
		var params = new URLSearchParams( window.location.search );
		for ( var i = 0; i < KEYS.length; i++ ) {
			if ( params.has( KEYS[ i ] ) ) {
				return; // The address already asks for something: show it as sent.
			}
		}
		var want = remembered();
		if ( views.indexOf( want ) === -1 ) {
			want = phoneView;
		}
		if ( want === cal.getAttribute( 'data-cec-view' ) ) {
			return;
		}

		params.set( 'cec_view', want );
		cal.setAttribute( 'aria-busy', 'true' );
		window.fetch( window.location.pathname + '?' + params.toString(), { credentials: 'same-origin' } )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'HTTP ' + response.status );
				}
				return response.text();
			} )
			.then( function ( html ) {
				var fresh = new DOMParser().parseFromString( html, 'text/html' ).getElementById( 'cec-calendar' );
				if ( ! fresh ) {
					return;
				}
				if ( fresh.getAttribute( 'data-cec-view' ) !== want ) {
					return;
				}
				cal.className = fresh.className + ' cec-js';
				cal.setAttribute( 'data-cec-view', want );
				// 1.11.8: bring the fresh calendar's nodes into this page instead of
				// copying its HTML as text (Aikido scan, 12/11/2026). Scripts parsed
				// by DOMParser stay unrunnable when imported, as with innerHTML.
				var copy = document.importNode( fresh, true );
				while ( cal.firstChild ) {
					cal.removeChild( cal.firstChild );
				}
				while ( copy.firstChild ) {
					cal.appendChild( copy.firstChild );
				}
			} )
			.catch( function () {
				// Keep the calendar the server sent.
			} )
			.then( function () {
				cal.removeAttribute( 'aria-busy' );
			} );
	} );
} )();
