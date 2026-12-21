/**
 * Journeyline: small page actions, kept out of the HTML.
 * - data-jl-confirm: asks first.
 * - data-jl-print: opens the print dialog.
 * - data-jl-copy="id" (a field or element) or data-jl-copy-text="...": copies it, and says so.
 * - data-jl-select: a read-only field selects all its text when clicked.
 */
( function () {
	if ( window.JourneylineActions ) {
		return; // An add-on loaded it already.
	}
	window.JourneylineActions = 1;

	function copied( btn, ok ) {
		var status = btn.nextElementSibling && btn.nextElementSibling.hasAttribute( 'data-jl-copy-status' ) ? btn.nextElementSibling : null;
		if ( undefined === btn.jlWas ) {
			btn.jlWas = btn.innerHTML; // Keep the hidden words for screen readers.
		}
		var was = btn.jlWas;
		btn.textContent = ok ? ( btn.getAttribute( 'data-jl-done' ) || 'Copied' ) : ( btn.getAttribute( 'data-jl-fail' ) || 'Select and copy it' );
		if ( status ) {
			status.textContent = btn.textContent;
		}
		clearTimeout( btn.jlTimer );
		btn.jlTimer = setTimeout( function () {
			btn.innerHTML = was;
			if ( status ) {
				status.textContent = '';
			}
		}, 2000 );
	}

	function copy( btn ) {
		var text = btn.getAttribute( 'data-jl-copy-text' );
		var field = null;
		if ( null === text ) {
			field = document.getElementById( btn.getAttribute( 'data-jl-copy' ) );
			if ( ! field ) {
				return;
			}
			text = 'value' in field && ( 'INPUT' === field.tagName || 'TEXTAREA' === field.tagName ) ? field.value : field.textContent;
		}
		var fallback = function () {
			var t = document.createElement( 'textarea' );
			t.value = text;
			t.setAttribute( 'readonly', '' );
			t.style.position = 'fixed';
			t.style.opacity = '0';
			document.body.appendChild( t );
			t.select();
			var ok = false;
			try {
				ok = document.execCommand( 'copy' );
			} catch ( err ) {
				ok = false;
			}
			document.body.removeChild( t );
			if ( ! ok && field && field.select ) {
				field.select(); // At least have it ready to copy by hand.
			}
			copied( btn, ok );
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( text ).then( function () {
				copied( btn, true );
			}, fallback );
		} else {
			fallback();
		}
	}

	document.addEventListener( 'click', function ( e ) {
		var el = e.target && e.target.closest ? e.target.closest( '[data-jl-confirm],[data-jl-print],[data-jl-copy],[data-jl-copy-text],[data-jl-select]' ) : null;
		if ( ! el ) {
			return;
		}
		if ( el.hasAttribute( 'data-jl-select' ) ) {
			if ( el.select ) {
				el.select();
			}
			return;
		}
		if ( el.hasAttribute( 'data-jl-copy' ) || el.hasAttribute( 'data-jl-copy-text' ) ) {
			e.preventDefault();
			copy( el );
			return;
		}
		if ( el.hasAttribute( 'data-jl-print' ) ) {
			e.preventDefault();
			window.print();
			return;
		}
		if ( ! window.confirm( el.getAttribute( 'data-jl-confirm' ) ) ) {
			e.preventDefault();
		}
	} );
	document.addEventListener( 'focusin', function ( e ) {
		if ( e.target && e.target.hasAttribute && e.target.hasAttribute( 'data-jl-select' ) && e.target.select ) {
			e.target.select();
		}
	} );
} )();
