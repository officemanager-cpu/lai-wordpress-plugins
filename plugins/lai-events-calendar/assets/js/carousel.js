/**
 * Flyer carousel: progressive enhancement over a swipeable, scroll-snapping row.
 * Without JavaScript the flyers still scroll sideways. With it, visitors also get
 * Previous/Next buttons, dots, arrow keys and (if turned on) autoplay with a
 * Pause button. Autoplay never runs for visitors who ask for reduced motion.
 * No dependencies.
 */
( function () {
	'use strict';

	var reduceMotion = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	function setup( root ) {
		var track  = root.querySelector( '.cec-carousel-track' );
		var slides = track ? Array.prototype.slice.call( track.querySelectorAll( '.cec-slide' ) ) : [];
		if ( ! track || slides.length < 2 ) {
			return;
		}

		var controls = root.querySelector( '.cec-carousel-controls' );
		var dotsWrap = root.querySelector( '.cec-carousel-dots' );
		var prev     = root.querySelector( '.cec-carousel-prev' );
		var next     = root.querySelector( '.cec-carousel-next' );
		var pause    = root.querySelector( '.cec-carousel-pause' );
		var dots     = dotsWrap ? Array.prototype.slice.call( dotsWrap.querySelectorAll( '.cec-carousel-dot' ) ) : [];

		if ( controls ) {
			controls.hidden = false;
		}
		if ( dotsWrap ) {
			dotsWrap.hidden = false;
		}
		root.classList.add( 'cec-carousel--js' );

		var behavior = reduceMotion ? 'auto' : 'smooth';

		function slideWidth() {
			return slides[ 0 ].getBoundingClientRect().width || track.clientWidth;
		}

		function maxScroll() {
			return track.scrollWidth - track.clientWidth;
		}

		function currentIndex() {
			var w = slideWidth();
			return w ? Math.round( track.scrollLeft / w ) : 0;
		}

		function goTo( i ) {
			var target = slides[ Math.max( 0, Math.min( slides.length - 1, i ) ) ];
			track.scrollTo( { left: Math.min( target.offsetLeft - slides[ 0 ].offsetLeft, maxScroll() ), behavior: behavior } );
		}

		function atEnd() {
			return track.scrollLeft >= maxScroll() - 2;
		}

		function update() {
			var idx = currentIndex();
			if ( prev ) {
				prev.disabled = track.scrollLeft <= 2;
			}
			if ( next ) {
				next.disabled = atEnd();
			}
			// When several flyers fit on screen, the last dot is current at the end.
			var active = atEnd() ? dots.length - 1 : idx;
			dots.forEach( function ( d, n ) {
				if ( n === active ) {
					d.setAttribute( 'aria-current', 'true' );
				} else {
					d.removeAttribute( 'aria-current' );
				}
			} );
		}

		var ticking = false;
		track.addEventListener( 'scroll', function () {
			if ( ! ticking ) {
				ticking = true;
				window.requestAnimationFrame( function () {
					update();
					ticking = false;
				} );
			}
		}, { passive: true } );
		window.addEventListener( 'resize', update );

		if ( prev ) {
			prev.addEventListener( 'click', function () {
				goTo( currentIndex() - 1 );
			} );
		}
		if ( next ) {
			next.addEventListener( 'click', function () {
				goTo( currentIndex() + 1 );
			} );
		}
		dots.forEach( function ( d ) {
			d.addEventListener( 'click', function () {
				goTo( parseInt( d.getAttribute( 'data-index' ), 10 ) || 0 );
			} );
		} );

		track.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowRight' === e.key ) {
				e.preventDefault();
				goTo( currentIndex() + 1 );
			} else if ( 'ArrowLeft' === e.key ) {
				e.preventDefault();
				goTo( currentIndex() - 1 );
			} else if ( 'Home' === e.key ) {
				e.preventDefault();
				goTo( 0 );
			} else if ( 'End' === e.key ) {
				e.preventDefault();
				goTo( slides.length - 1 );
			}
		} );

		// ---- Autoplay (opt-in) ----
		var wantsAutoplay = '1' === root.getAttribute( 'data-autoplay' ) && ! reduceMotion;
		var seconds       = Math.max( 4, parseInt( root.getAttribute( 'data-interval' ), 10 ) || 7 );
		var timer         = null;
		var userPaused    = false;
		var hoverPaused   = false;

		if ( pause && ! wantsAutoplay ) {
			// Reduced motion: no autoplay, so no Pause button either.
			pause.parentNode.removeChild( pause );
			pause = null;
		}

		function tick() {
			if ( atEnd() ) {
				goTo( 0 );
			} else {
				goTo( currentIndex() + 1 );
			}
		}

		function start() {
			if ( ! wantsAutoplay || userPaused || hoverPaused || timer ) {
				return;
			}
			timer = window.setInterval( tick, seconds * 1000 );
			track.setAttribute( 'aria-live', 'off' );
		}

		function stop() {
			if ( timer ) {
				window.clearInterval( timer );
				timer = null;
			}
			track.setAttribute( 'aria-live', 'polite' );
		}

		function setPausedLabel() {
			if ( ! pause ) {
				return;
			}
			var text = pause.querySelector( '.cec-carousel-btn-text' );
			var icon = pause.querySelector( '.cec-carousel-icon' );
			pause.setAttribute( 'aria-pressed', userPaused ? 'true' : 'false' );
			if ( text ) {
				text.textContent = userPaused ? pause.getAttribute( 'data-label-play' ) : pause.getAttribute( 'data-label-pause' );
			}
			if ( icon ) {
				icon.textContent = userPaused ? '\u25B6' : '\u2759\u2759'; // 1.11.8: same characters as &#9654; and &#10073;&#10073;.
			}
		}

		if ( wantsAutoplay ) {
			if ( pause ) {
				pause.addEventListener( 'click', function () {
					userPaused = ! userPaused;
					setPausedLabel();
					if ( userPaused ) {
						stop();
					} else {
						start();
					}
				} );
			}
			// Hold still while someone is reading or using the carousel.
			root.addEventListener( 'mouseenter', function () {
				hoverPaused = true;
				stop();
			} );
			root.addEventListener( 'mouseleave', function () {
				hoverPaused = false;
				start();
			} );
			root.addEventListener( 'focusin', function () {
				hoverPaused = true;
				stop();
			} );
			root.addEventListener( 'focusout', function ( e ) {
				if ( ! root.contains( e.relatedTarget ) ) {
					hoverPaused = false;
					start();
				}
			} );
			document.addEventListener( 'visibilitychange', function () {
				if ( document.hidden ) {
					stop();
				} else {
					start();
				}
			} );
			start();
		} else {
			track.setAttribute( 'aria-live', 'polite' );
		}

		update();
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		Array.prototype.forEach.call( document.querySelectorAll( '.cec-carousel' ), setup );
	} );
} )();
