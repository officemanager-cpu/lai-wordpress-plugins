/**
 * Repeat fields: label the choices from the start date ("Every month on the
 * second Sunday"), hide choices that don't fit that date, and show only the
 * "Ends" fields that apply. Works on the public form and in the editor.
 */
( function () {
	'use strict';

	var L = window.cecRepeat || {};

	function facts( value ) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec( value || '' );
		if ( ! m ) {
			return null;
		}
		var y = +m[ 1 ], mo = +m[ 2 ], d = +m[ 3 ];
		var dow = new Date( Date.UTC( y, mo - 1, d ) ).getUTCDay();
		var dim = new Date( Date.UTC( y, mo, 0 ) ).getUTCDate();
		return { dow: dow, day: d, nth: Math.ceil( d / 7 ), last: d + 7 > dim };
	}

	function fill( tpl, a, b ) {
		return String( tpl || '' ).replace( '%1$s', a ).replace( '%2$s', b ).replace( '%s', a ).replace( '%d', a );
	}

	function setup( box ) {
		var form   = box.closest( 'form' ) || document;
		var start  = form.querySelector( '#cec_start_date, [name="_cec_start_date"]' );
		var repeat = box.querySelector( '#cec_repeat' );
		var ends   = box.querySelector( '#cec_repeat_ends' );
		var endsW  = box.querySelector( '[data-cec-repeat-ends]' );
		var untilW = box.querySelector( '[data-cec-repeat-until]' );
		var countW = box.querySelector( '[data-cec-repeat-count]' );
		var intW   = box.querySelector( '[data-cec-repeat-interval]' );
		if ( ! repeat ) {
			return;
		}

		function relabel() {
			var f = start ? facts( start.value ) : null;
			Array.prototype.forEach.call( repeat.options, function ( opt ) {
				var key = opt.value;
				if ( 'none' === key || ! L.labels ) {
					return;
				}
				if ( ! f ) {
					opt.textContent = L.generic[ key ];
					opt.hidden = opt.disabled = false;
					return;
				}
				var day = L.days[ f.dow ];
				if ( 'weekly' === key || 'biweekly' === key || 'monthly_last' === key ) {
					opt.textContent = fill( L.labels[ key ], day );
				} else if ( 'monthly_date' === key ) {
					opt.textContent = fill( L.labels[ key ], f.day );
				} else if ( 'monthly_nth' === key ) {
					opt.textContent = fill( L.labels[ key ], L.ordinals[ f.nth ] || f.nth, day );
				}
				var hide = ( 'monthly_last' === key && ! f.last ) || ( 'monthly_nth' === key && f.nth > 4 );
				opt.hidden = opt.disabled = hide;
				if ( hide && repeat.value === key ) {
					repeat.value = 'none';
				}
			} );
			toggle();
		}

		function toggle() {
			var on = repeat.value && 'none' !== repeat.value;
			if ( endsW ) {
				endsW.hidden = ! on;
			}
			if ( intW ) {
				intW.hidden = ! on || 0 !== String( repeat.value ).indexOf( 'monthly' );
			}
			if ( untilW ) {
				untilW.hidden = ! on || ! ends || 'until' !== ends.value;
			}
			if ( countW ) {
				countW.hidden = ! on || ! ends || 'count' !== ends.value;
			}
		}

		if ( start ) {
			start.addEventListener( 'change', relabel );
			start.addEventListener( 'input', relabel );
		}
		repeat.addEventListener( 'change', toggle );
		if ( ends ) {
			ends.addEventListener( 'change', toggle );
		}
		relabel();
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-cec-repeat]' ), setup );
	} );
} )();
