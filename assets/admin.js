/* Journeyline admin: add, remove and reorder rows in trip lists. No build step, no dependencies. */
( function () {
	'use strict';
	function renumber( list ) {
		if ( ! list.classList.contains( 'jl-days' ) && ! list.classList.contains( 'jl-indexed' ) ) {
			return;
		}
		var name = list.getAttribute( 'data-name' );
		var re = new RegExp( name + '\\[[^\\]]*\\]' );
		list.querySelectorAll( '.jl-rows > .jl-row' ).forEach( function ( row, i ) {
			row.querySelectorAll( '[name]' ).forEach( function ( el ) {
				el.name = el.name.replace( re, name + '[' + i + ']' );
			} );
		} );
	}

	var L = window.JOURNEYLINE_ADMIN || {};

	/* Photos and the map image come from the media library. */
	function photoRow( att ) {
		var li = document.createElement( 'li' );
		li.className = 'jl-row jl-photo';
		var thumb = ( att.sizes && ( att.sizes.thumbnail || att.sizes.medium ) ) || att;
		li.innerHTML = '<input type="hidden" name="jrnl_gallery[]"><img alt=""><span class="jl-tools">' +
			'<button type="button" class="button-link jl-up"></button><button type="button" class="button-link jl-down"></button><button type="button" class="button-link jl-remove"></button></span>';
		li.querySelector( 'input' ).value = att.id;
		li.querySelector( 'img' ).src = thumb.url;
		li.querySelector( 'img' ).alt = att.alt || '';
		[ [ '.jl-up', '↑', L.up ], [ '.jl-down', '↓', L.down ], [ '.jl-remove', '×', L.remove ] ].forEach( function ( b ) {
			var el = li.querySelector( b[ 0 ] );
			el.textContent = b[ 1 ];
			el.setAttribute( 'aria-label', b[ 2 ] || '' );
		} );
		return li;
	}
	var frames = {};
	var onSelect = {};
	function chooser( title, button, multiple, done, own ) {
		if ( ! window.wp || ! wp.media ) {
			return;
		}
		var key = own || ( multiple ? 'photos' : 'map' );
		onSelect[ key ] = done;
		if ( ! frames[ key ] ) { // One window each, opened again and again.
			frames[ key ] = wp.media( { title: title, button: { text: button }, multiple: multiple, library: { type: 'image' } } );
			frames[ key ].on( 'select', function () {
				onSelect[ key ]( frames[ key ].state().get( 'selection' ).toJSON() );
			} );
		}
		frames[ key ].open();
	}
	document.addEventListener( 'click', function ( e ) {
		var pick = e.target.closest( '.jl-choose-photos, .jl-choose-map, .jl-clear-map' );
		if ( ! pick ) {
			return;
		}
		e.preventDefault();
		var field = pick.closest( 'fieldset' );
		if ( pick.classList.contains( 'jl-choose-photos' ) ) {
			chooser( L.photos, L.addPhotos, 'add', function ( items ) {
				var rows = field.querySelector( '.jl-rows' );
				var have = Array.prototype.map.call( rows.querySelectorAll( 'input' ), function ( i ) { return i.value; } );
				items.forEach( function ( att ) {
					if ( have.indexOf( String( att.id ) ) === -1 ) {
						rows.appendChild( photoRow( att ) );
					}
				} );
				pick.focus();
			} );
		} else if ( pick.classList.contains( 'jl-choose-map' ) ) {
			chooser( L.map, L.useMap, false, function ( items ) {
				if ( ! items[ 0 ] ) {
					return;
				}
				var att = items[ 0 ];
				var size = ( att.sizes && ( att.sizes.medium || att.sizes.thumbnail ) ) || att;
				field.querySelector( 'input[name="jrnl_map_image"]' ).value = att.id;
				var prev = field.querySelector( '.jl-map-preview' );
				prev.innerHTML = '<img alt="">';
				prev.querySelector( 'img' ).src = size.url;
				prev.querySelector( 'img' ).alt = att.alt || '';
				field.querySelector( '.jl-clear-map' ).hidden = false;
				pick.focus();
			} );
		} else {
			field.querySelector( 'input[name="jrnl_map_image"]' ).value = '';
			field.querySelector( '.jl-map-preview' ).innerHTML = '';
			pick.hidden = true;
			field.querySelector( '.jl-choose-map' ).focus();
		}
	} );
	/* One small photo in a row (an extra's, for example). */
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '.jl-pick-image, .jl-clear-image' );
		if ( ! b ) {
			return;
		}
		e.preventDefault();
		var box = b.closest( '.jl-image' );
		var put = function ( id, src, alt ) {
			var view = box.querySelector( '.jl-image-preview' );
			box.querySelector( 'input' ).value = id;
			view.innerHTML = '';
			if ( src ) {
				var img = document.createElement( 'img' );
				img.src = src;
				img.alt = alt || '';
				view.appendChild( img );
			}
			box.querySelector( '.jl-clear-image' ).hidden = ! src;
			box.querySelector( '.jl-pick-image' ).focus();
		};
		if ( b.classList.contains( 'jl-clear-image' ) ) {
			put( '', '' );
			return;
		}
		chooser( L.photo, L.usePhoto, false, function ( items ) {
			if ( items[ 0 ] ) {
				put( items[ 0 ].id, ( ( items[ 0 ].sizes && items[ 0 ].sizes.thumbnail ) || items[ 0 ] ).url, items[ 0 ].alt );
			}
		}, 'one' );
	} );
	// More photos for an extra, an experience or a hotel: add several, remove any.
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '.jl-mp-add, .jl-mp-remove' );
		if ( ! b ) {
			return;
		}
		e.preventDefault();
		var box = b.closest( '.jl-more-photos' );
		var list = box.querySelector( '.jl-mp-list' );
		if ( b.classList.contains( 'jl-mp-remove' ) ) {
			var li = b.closest( '.jl-mp' );
			var near = li.nextElementSibling || li.previousElementSibling;
			li.remove();
			( near ? near.querySelector( '.jl-mp-remove' ) : box.querySelector( '.jl-mp-add' ) ).focus();
			return;
		}
		var sent = box.querySelector( '.jl-mp-sent' ).name;
		var name = /_sent\]$/.test( sent ) ? sent.replace( /_sent\]$/, ']' ) + '[]' : sent.replace( /_sent$/, '' ) + '[]';
		chooser( L.morePhotos || L.photos, L.addMore || L.addPhotos, 'add', function ( items ) {
			var have = Array.prototype.map.call( list.querySelectorAll( 'input' ), function ( i ) { return i.value; } );
			var max = 12;
			items.forEach( function ( att ) {
				if ( have.indexOf( String( att.id ) ) !== -1 ) {
					return;
				}
				if ( list.children.length >= max ) {
					if ( L.tooMany ) { window.alert( L.tooMany ); }
					max = -1;
					return;
				}
				var thumb = ( att.sizes && ( att.sizes.thumbnail || att.sizes.medium ) ) || att;
				var item = document.createElement( 'li' );
				item.className = 'jl-mp';
				item.innerHTML = '<input type="hidden"><img alt=""><button type="button" class="button-link jl-mp-remove">×</button>';
				item.querySelector( 'input' ).name = name;
				item.querySelector( 'input' ).value = att.id;
				item.querySelector( 'img' ).src = thumb.url;
				item.querySelector( 'img' ).alt = att.alt || '';
				item.querySelector( 'button' ).setAttribute( 'aria-label', L.removePhoto || '' );
				list.appendChild( item );
			} );
			b.focus();
		}, 'more' );
	} );
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.jl-admin button' );
		if ( ! btn || ! btn.closest( '.jl-list' ) || btn.matches( '.jl-choose-photos, .jl-choose-map, .jl-clear-map, .jl-pick-image, .jl-clear-image, .jl-mp-add, .jl-mp-remove' ) ) {
			return;
		}
		var list = btn.closest( '.jl-list' );
		var rows = list.querySelector( '.jl-rows' );
		var row = btn.closest( '.jl-row' );
		if ( btn.classList.contains( 'jl-add' ) ) {
			var tpl = list.querySelector( 'template' );
			var node = tpl.content.firstElementChild.cloneNode( true );
			rows.appendChild( node );
			renumber( list );
			var first = node.querySelector( 'input, textarea' );
			if ( first ) {
				first.focus();
			}
		} else if ( btn.classList.contains( 'jl-remove' ) && row ) {
			var next = row.nextElementSibling || row.previousElementSibling;
			row.remove();
			renumber( list );
			var to = ( next && next.querySelector( 'input:not([type="hidden"]), textarea, button' ) ) || list.querySelector( '.jl-add, .jl-choose-photos' );
			if ( to ) {
				to.focus();
			}
		} else if ( btn.classList.contains( 'jl-up' ) && row && row.previousElementSibling ) {
			rows.insertBefore( row, row.previousElementSibling );
			renumber( list );
			btn.focus();
		} else if ( btn.classList.contains( 'jl-down' ) && row && row.nextElementSibling ) {
			rows.insertBefore( row.nextElementSibling, row );
			renumber( list );
			btn.focus();
		}
	} );
} )();
