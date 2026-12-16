/* Journeyline Bookings: the price updates as the guest chooses, and only as many name boxes as travellers show. Works without it. */
( function () {
	'use strict';
	var C = window.JOURNEYLINE_BOOKINGS || {};
	function init( box ) {
		var form = box.querySelector( 'form.jlb-form' );
		var sum = box.querySelector( '.jlb-sum-box' );
		if ( ! form || ! sum || ! C.quote ) {
			return;
		}
		var timer = null;
		var asked = 0;
		function names( n ) {
			form.querySelectorAll( '[data-jlb-name]' ).forEach( function ( el ) {
				el.hidden = parseInt( el.getAttribute( 'data-jlb-name' ), 10 ) > n;
			} );
		}
		// Extras and experiences are for as many people as are travelling, at most.
		function people( n ) {
			form.querySelectorAll( 'select[name^="people["]' ).forEach( function ( s ) {
				if ( parseInt( s.value, 10 ) > n ) {
					s.value = String( n );
				}
				Array.prototype.forEach.call( s.options, function ( o ) {
					o.hidden = o.disabled = parseInt( o.value, 10 ) > n;
				} );
			} );
		}
		function update() {
			var guests = parseInt( ( form.querySelector( '[name="guests"]' ) || {} ).value || '1', 10 );
			var singles = form.querySelector( '[name="singles"]' );
			if ( singles && parseInt( singles.value, 10 ) > guests ) {
				singles.value = String( guests );
			}
			names( guests );
			people( guests );
			var q = new URLSearchParams();
			q.set( 'departure', form.querySelector( '[name="departure"]' ).value );
			q.set( 'guests', String( guests ) );
			q.set( 'singles', singles ? singles.value : '0' );
			form.querySelectorAll( '[name="extras[]"]:checked' ).forEach( function ( x ) {
				q.append( 'extras[]', x.value );
			} );
			form.querySelectorAll( 'select[name^="qty["], select[name^="people["]' ).forEach( function ( x ) {
				q.set( x.name, x.value );
			} );
			var promo = form.querySelector( '[name="promo"]' );
			if ( promo && promo.value.trim() ) {
				q.set( 'promo', promo.value.trim() );
			}
			var pay = form.querySelector( '[name="pay"]:checked' );
			if ( pay ) {
				q.set( 'pay', pay.value );
			}
			var mine = ++asked;
			sum.setAttribute( 'aria-busy', 'true' );
			fetch( C.quote + ( C.quote.indexOf( '?' ) > -1 ? '&' : '?' ) + q.toString(), { credentials: 'same-origin' } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( d ) {
					if ( mine === asked && d && d.html ) {
						sum.innerHTML = d.html;
						var err = form.querySelector( '#jlb-promo-e' );
						if ( err && promo ) {
							err.textContent = d.promo || '';
							err.hidden = ! d.promo;
							if ( d.promo ) {
								promo.setAttribute( 'aria-invalid', 'true' );
								promo.setAttribute( 'aria-describedby', 'jlb-promo-e' );
							} else {
								promo.removeAttribute( 'aria-invalid' );
								promo.removeAttribute( 'aria-describedby' );
							}
						}
						var hold = form.querySelector( '.jlb-hold' );
						if ( hold ) {
							hold.hidden = ! d.hold;
							if ( ! d.hold ) {
								var dep = hold.querySelector( '[value="deposit"]' );
								if ( dep ) {
									dep.checked = true;
								}
								label();
							}
						}
					}
				} )
				.catch( function () {} )
				.then( function () { sum.removeAttribute( 'aria-busy' ); } );
		}
		function label() {
			var b = form.querySelector( '.jlb-submit' );
			var pay = form.querySelector( '[name="pay"]:checked' );
			if ( b && b.getAttribute( 'data-hold' ) ) {
				b.textContent = pay && 'hold' === pay.value ? b.getAttribute( 'data-hold' ) : b.getAttribute( 'data-deposit' );
			}
		}
		form.addEventListener( 'change', function ( e ) {
			if ( e.target.matches( '[name="pay"]' ) ) {
				label();
			}
			if ( e.target.matches( '[name="guests"], [name="singles"], [name="extras[]"], select[name^="qty["], select[name^="people["], [name="pay"], [name="promo"]' ) ) {
				clearTimeout( timer );
				timer = setTimeout( update, 150 );
			}
		} );
		var apply = form.querySelector( '.jlb-apply' );
		if ( apply ) {
			apply.hidden = false;
			apply.addEventListener( 'click', update );
			form.querySelector( '[name="promo"]' ).addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Enter' ) {
					e.preventDefault();
					update();
				}
			} );
		}
		form.addEventListener( 'submit', function () {
			var src = form.querySelector( '[data-jlb-source]' );
			if ( src && typeof window.JourneylineSource === 'function' ) {
				try {
					src.value = JSON.stringify( window.JourneylineSource() || {} );
				} catch ( err ) {}
			}
			var b = form.querySelector( '.jlb-submit' );
			if ( b ) {
				b.setAttribute( 'aria-busy', 'true' );
			}
		} );
		names( parseInt( ( form.querySelector( '[name="guests"]' ) || {} ).value || '1', 10 ) );
		people( parseInt( ( form.querySelector( '[name="guests"]' ) || {} ).value || '1', 10 ) );
	}
	function boot() {
		document.querySelectorAll( '[data-jlb]' ).forEach( init );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
