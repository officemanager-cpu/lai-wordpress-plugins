/**
 * How people attend (1.10.0): show the join link box only for online/hybrid
 * events, hide the address for online-only ones, and add both to the
 * submission preview. No dependencies; without JavaScript every field shows.
 */
( function () {
	'use strict';

	// 1.11.8: a <dt>/<dd> pair built from text nodes, not an HTML string (Aikido scan, 12/11/2026).
	function row( label, value ) {
		var dt = document.createElement( 'dt' );
		var dd = document.createElement( 'dd' );
		dt.textContent = label;
		dd.textContent = value == null ? '' : value;
		return [ dt, dd ];
	}

	function current( set ) {
		var on = set.querySelector( 'input[type="radio"]:checked' );
		return on ? on.value : 'in_person';
	}

	function addressBox( form ) {
		var a = form.querySelector( '#cec_address, #_cec_address' );
		return a ? ( a.closest( '.cec-field, p' ) || a ) : null;
	}

	function apply( set ) {
		var form = set.closest( 'form' ) || document;
		var mode = current( set );
		var join = form.querySelector( '[data-cec-join]' );
		var addr = addressBox( form );
		if ( join ) {
			join.hidden = 'in_person' === mode;
		}
		if ( addr ) {
			addr.hidden = 'online' === mode;
		}
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var sets = document.querySelectorAll( '[data-cec-attendance]' );
		Array.prototype.forEach.call( sets, function ( set ) {
			apply( set );
			set.addEventListener( 'change', function () {
				apply( set );
			} );
		} );

		// Submission preview: add "How to attend" and the join link after
		// submission.js has built the card.
		var btn  = document.getElementById( 'cec-preview-btn' );
		var card = document.getElementById( 'cec-preview-card' );
		var step = document.getElementById( 'cec-step-preview' );
		if ( ! btn || ! card || ! sets.length ) {
			return;
		}
		btn.addEventListener( 'click', function () {
			if ( step && step.hidden ) {
				return; // Something was missing; no preview this time.
			}
			var dl = card.querySelector( 'dl' );
			if ( ! dl ) {
				return;
			}
			var mode   = current( sets[ 0 ] );
			var labels = { online: 'Online', hybrid: 'In person and online' };
			var rows   = [];
			if ( labels[ mode ] ) {
				rows = rows.concat( row( 'How to attend', labels[ mode ] ) );
				var link = document.getElementById( 'cec_join_url' );
				if ( link && link.value.trim() ) {
					rows = rows.concat( row( 'Join link', link.value.trim() ) );
				}
			}
			if ( 'online' === mode ) {
				// The address isn't shown for online-only events.
				Array.prototype.forEach.call( dl.querySelectorAll( 'dt' ), function ( dt ) {
					if ( 'Address' === dt.textContent && dt.nextElementSibling ) {
						dl.removeChild( dt.nextElementSibling );
						dl.removeChild( dt );
					}
				} );
			}
			if ( rows.length ) {
				var after = null;
				Array.prototype.forEach.call( dl.querySelectorAll( 'dt' ), function ( dt ) {
					if ( 'Description' === dt.textContent ) {
						after = dt;
					}
				} );
				for ( var i = 0; i < rows.length; i++ ) {
					dl.insertBefore( rows[ i ], after );
				}
			}
		} );
	} );
} )();
