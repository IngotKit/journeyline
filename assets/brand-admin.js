/* Journeyline: the Brand screen. Colour pickers, logo picker, and a preview that follows your changes. */
( function ( $ ) {
	'use strict';
	var cfg = window.JOURNEYLINE_BRAND || {};
	var sample = document.querySelector( '.jl-brand-sample' );
	var varName = function ( key ) {
		return '--jl-brand-' + key.replace( '_font', '-font' ).replace( '_', '-' );
	};
	var show = function ( key, value ) {
		if ( ! sample ) {
			return;
		}
		if ( value ) {
			sample.style.setProperty( varName( key ), value );
		} else {
			sample.style.removeProperty( varName( key ) );
		}
	};

	$( '.jl-colour' ).each( function () {
		var input = $( this );
		var key = input.data( 'key' );
		input.wpColorPicker( {
			change: function ( e, ui ) {
				show( key, ui.color.toString() );
			},
			clear: function () {
				show( key, '' );
			},
		} );
	} );

	$( 'select[data-key]' ).on( 'change', function () {
		var key = $( this ).data( 'key' );
		var v = this.value;
		if ( 'corners' === key ) {
			var px = $( this ).find( 'option:selected' ).data( 'px' );
			show( 'radius', v ? px + 'px' : '' );
			return;
		}
		show( key, v && cfg.fonts && cfg.fonts[ v ] ? cfg.fonts[ v ] : '' );
	} );

	$( '.jl-logo-pick' ).on( 'click', function () {
		var id = $( this ).data( 'for' );
		var frame = wp.media( { title: cfg.choose, button: { text: cfg.use }, library: { type: 'image' }, multiple: false } );
		frame.on( 'select', function () {
			var a = frame.state().get( 'selection' ).first().toJSON();
			var url = ( a.sizes && a.sizes.medium ? a.sizes.medium : a ).url;
			$( '#' + id ).val( a.id );
			$( '.jl-logo-box[data-for="' + id + '"]' ).empty().append( $( '<img alt="">' ).attr( 'src', url ) );
			$( '.jl-logo-clear[data-for="' + id + '"]' ).prop( 'hidden', false );
			if ( 'jl-brand-logo' === id && sample ) {
				var mark = sample.querySelector( '.jl-brand-logo' );
				if ( mark ) {
					$( mark ).replaceWith( $( '<img class="jl-brand-logo" alt="">' ).attr( 'src', url ) );
				}
			}
		} );
		frame.open();
	} );

	$( '.jl-logo-clear' ).on( 'click', function () {
		var id = $( this ).data( 'for' );
		$( '#' + id ).val( '0' );
		$( '.jl-logo-box[data-for="' + id + '"]' ).empty();
		$( this ).prop( 'hidden', true );
	} );
} )( jQuery );
