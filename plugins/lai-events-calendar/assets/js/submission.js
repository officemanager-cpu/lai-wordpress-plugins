/**
 * Front-end submission: preview & confirm flow with light validation.
 * No dependencies. Progressive enhancement over a form that also works without JS.
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var form = document.getElementById( 'cec-event-form' );
		if ( ! form ) {
			return;
		}

		var stepEdit    = document.getElementById( 'cec-step-edit' );
		var stepPreview = document.getElementById( 'cec-step-preview' );
		var previewBtn  = document.getElementById( 'cec-preview-btn' );
		var backBtn     = document.getElementById( 'cec-back-btn' );
		var card        = document.getElementById( 'cec-preview-card' );
		var confirmBox  = document.getElementById( 'cec_confirm' );

		if ( ! stepEdit || ! stepPreview || ! previewBtn || ! card ) {
			return;
		}

		function val( id ) {
			var el = document.getElementById( id );
			return el ? el.value.trim() : '';
		}

		function selText( id ) {
			var el = document.getElementById( id );
			if ( el && el.selectedIndex >= 0 ) {
				var opt = el.options[ el.selectedIndex ];
				return opt && opt.value ? opt.text : '';
			}
			return '';
		}

		// 1.11.8: the previews are built from elements and text nodes, not HTML
		// strings, so what someone types is always shown as text (Aikido scan, 12/11/2026).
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
				node.appendChild( 'object' === typeof children[ i ] ? children[ i ] : document.createTextNode( String( children[ i ] ) ) );
			}
		}

		function clear( node ) {
			while ( node.firstChild ) {
				node.removeChild( node.firstChild );
			}
		}

		// ---- Flyer (only present when uploads are turned on) ----
		var flyerInput   = document.getElementById( 'cec_flyer' );
		var flyerPreview = document.getElementById( 'cec-flyer-preview' );
		var flyerUrl     = '';
		var flyerTypes   = [ 'image/jpeg', 'image/png', 'image/webp', 'application/pdf' ];

		function flyerFile() {
			return flyerInput && flyerInput.files && flyerInput.files.length ? flyerInput.files[ 0 ] : null;
		}

		// Returns a problem message, or '' if the chosen file looks fine.
		function flyerProblem() {
			var f = flyerFile();
			if ( ! f ) {
				return '';
			}
			var max = parseInt( flyerInput.getAttribute( 'data-max-bytes' ), 10 ) || 5242880;
			if ( f.size > max ) {
				return 'The flyer is larger than 5 MB. Please save a smaller copy.';
			}
			if ( f.type && flyerTypes.indexOf( f.type ) === -1 ) {
				return 'The flyer needs to be a JPG, PNG, WebP or PDF file.';
			}
			return '';
		}

		function showFlyerPreview() {
			if ( ! flyerPreview ) {
				return;
			}
			if ( flyerUrl ) {
				URL.revokeObjectURL( flyerUrl );
				flyerUrl = '';
			}
			var f = flyerFile();
			var problem = flyerProblem();
			if ( ! f ) {
				flyerPreview.hidden = true;
				clear( flyerPreview );
				return;
			}
			var shown;
			if ( problem ) {
				shown = el( 'p', { 'class': 'cec-inline-error', role: 'alert' }, problem );
			} else if ( f.type.indexOf( 'image/' ) === 0 && window.URL && URL.createObjectURL ) {
				flyerUrl = URL.createObjectURL( f );
				shown = el( 'img', { src: flyerUrl, alt: 'Preview of your flyer' } );
			} else {
				shown = el( 'p', null, [ el( 'span', { 'aria-hidden': 'true' }, '\uD83D\uDCC4' ), ' ', f.name ] );
			}
			clear( flyerPreview );
			flyerPreview.appendChild( shown );
			flyerPreview.hidden = false;
		}

		if ( flyerInput ) {
			flyerInput.addEventListener( 'change', showFlyerPreview );
		}

		// Format a YYYY-MM-DD (+ optional HH:MM) into a friendly string.
		function friendlyDate( dateStr, timeStr ) {
			if ( ! dateStr ) {
				return '';
			}
			var parts = dateStr.split( '-' );
			var d = new Date( parts[ 0 ], parts[ 1 ] - 1, parts[ 2 ] );
			var opts = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
			var out = d.toLocaleDateString( undefined, opts );
			if ( timeStr ) {
				var tp = timeStr.split( ':' );
				var t = new Date();
				t.setHours( tp[ 0 ], tp[ 1 ] );
				out += ' ' + t.toLocaleTimeString( undefined, { hour: 'numeric', minute: '2-digit' } );
			}
			return out;
		}

		// Simple required-field check for step 1.
		function validateStep1() {
			var missing = [];
			var required = [
				{ id: 'cec_title', label: 'Event name' },
				{ id: 'cec_start_date', label: 'Start date' },
				{ id: 'cec_description', label: 'Description' },
				{ id: 'cec_organizer_name', label: 'Your name' },
				{ id: 'cec_organizer_email', label: 'Your email' }
			];
			required.forEach( function ( f ) {
				var el = document.getElementById( f.id );
				if ( el ) {
					el.classList.remove( 'cec-invalid' );
					if ( ! el.value.trim() ) {
						missing.push( f.label );
						el.classList.add( 'cec-invalid' );
					}
				}
			} );

			// Basic email shape.
			var email = document.getElementById( 'cec_organizer_email' );
			if ( email && email.value.trim() && ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( email.value.trim() ) ) {
				missing.push( 'A valid email address' );
				email.classList.add( 'cec-invalid' );
			}

			if ( flyerInput ) {
				flyerInput.classList.remove( 'cec-invalid' );
				if ( flyerProblem() ) {
					missing.push( 'A flyer that is a JPG, PNG, WebP or PDF under 5 MB (or remove it)' );
					flyerInput.classList.add( 'cec-invalid' );
				}
			}
			return missing;
		}

		function buildPreview() {
			var allDayEl = document.getElementById( 'cec_all_day' );
			var allDay   = allDayEl && allDayEl.checked;

			var rows = [];
			rows.push( { l: 'Event', v: val( 'cec_title' ) } );

			var cat = selText( 'cec_category' );
			if ( cat ) {
				rows.push( { l: 'Category', v: cat } );
			}

			var startTime = allDay ? '' : val( 'cec_start_time' );
			var when = friendlyDate( val( 'cec_start_date' ), startTime );
			var endWhen = friendlyDate( val( 'cec_end_date' ), allDay ? '' : val( 'cec_end_time' ) );
			var whenParts = [ when ];
			if ( endWhen && endWhen !== when ) {
				whenParts.push( ' \u2192 ' + endWhen );
			}
			if ( allDay ) {
				whenParts.push( ' ', el( 'span', { 'class': 'cec-tag' }, 'All day' ) );
			}
			rows.push( { l: 'When', v: whenParts } );

			var rep = document.getElementById( 'cec_repeat' );
			if ( rep && rep.value && 'none' !== rep.value ) {
				var repText = rep.options[ rep.selectedIndex ].textContent;
				var endsSel = val( 'cec_repeat_ends' );
				if ( 'until' === endsSel && val( 'cec_repeat_until' ) ) {
					repText += ', until ' + friendlyDate( val( 'cec_repeat_until' ), '' );
				} else if ( 'count' === endsSel && val( 'cec_repeat_count' ) ) {
					repText += ', ' + val( 'cec_repeat_count' ) + ' times';
				}
				rows.push( { l: 'Repeats', v: repText } );
			}

			var loc = val( 'cec_location_name' );
			if ( loc ) {
				rows.push( { l: 'Location', v: loc } );
			}
			var addr = val( 'cec_address' );
			if ( addr ) {
				rows.push( { l: 'Address', v: addr } );
			}
			rows.push( { l: 'Description', v: val( 'cec_description' ) } );

			var url = val( 'cec_event_url' );
			if ( url ) {
				rows.push( { l: 'Website', v: url } );
			}
			var f = flyerFile();
			if ( f ) {
				if ( flyerUrl ) {
					rows.push( { l: 'Flyer', v: el( 'img', { 'class': 'cec-preview-flyer', src: flyerUrl, alt: 'Preview of your flyer' } ) } );
				} else {
					rows.push( { l: 'Flyer', v: f.name } );
				}
			}
			rows.push( { l: 'Submitted by', v: val( 'cec_organizer_name' ) } );

			var dl = el( 'dl', { 'class': 'cec-preview-dl' } );
			rows.forEach( function ( r ) {
				add( dl, [ el( 'dt', null, r.l ), el( 'dd', null, r.v ) ] );
			} );
			clear( card );
			card.appendChild( dl );
		}

		previewBtn.addEventListener( 'click', function () {
			var missing = validateStep1();
			if ( missing.length ) {
				alertMissing( missing );
				return;
			}
			buildPreview();
			stepEdit.hidden = true;
			stepPreview.hidden = false;
			if ( confirmBox ) {
				confirmBox.checked = false;
			}
			stepPreview.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		} );

		if ( backBtn ) {
			backBtn.addEventListener( 'click', function () {
				stepPreview.hidden = true;
				stepEdit.hidden = false;
				stepEdit.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			} );
		}

		// Belt-and-suspenders: make sure confirm is checked before the real submit.
		form.addEventListener( 'submit', function ( e ) {
			// Only enforce when the JS preview flow is active (confirm box visible).
			if ( confirmBox && ! stepPreview.hidden && ! confirmBox.checked ) {
				e.preventDefault();
				var note = document.getElementById( 'cec-confirm-note' );
				if ( ! note ) {
					note = document.createElement( 'p' );
					note.id = 'cec-confirm-note';
					note.className = 'cec-inline-error';
					note.setAttribute( 'role', 'alert' );
					note.textContent = 'Please check the confirmation box to submit.';
					confirmBox.closest( '.cec-confirm' ).appendChild( note );
				}
				confirmBox.focus();
			}
		} );

		// Show a non-blocking inline message rather than a native alert dialog.
		function alertMissing( missing ) {
			var existing = document.getElementById( 'cec-js-error' );
			if ( existing ) {
				existing.parentNode.removeChild( existing );
			}
			var box = document.createElement( 'div' );
			box.id = 'cec-js-error';
			box.className = 'cec-notice cec-notice-error';
			box.setAttribute( 'role', 'alert' );
			add( box, [ el( 'span', { 'class': 'cec-notice-icon', 'aria-hidden': 'true' }, '\u26A0' ), ' ', el( 'strong', null, 'Please complete:' ), ' ' + missing.join( ', ' ) + '.' ] );
			stepEdit.insertBefore( box, stepEdit.firstChild );
			box.scrollIntoView( { behavior: 'smooth', block: 'center' } );
		}
	} );
} )();
