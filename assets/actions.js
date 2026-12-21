/**
 * Journeyline: small page actions, kept out of the HTML. A button or link with
 * data-jl-confirm asks first; one with data-jl-print opens the print dialog.
 */
( function () {
	if ( window.JourneylineActions ) {
		return; // An add-on loaded it already.
	}
	window.JourneylineActions = 1;
	document.addEventListener( 'click', function ( e ) {
		var el = e.target && e.target.closest ? e.target.closest( '[data-jl-confirm],[data-jl-print]' ) : null;
		if ( ! el ) {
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
} )();
