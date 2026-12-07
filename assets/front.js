/* Journeyline on the page: enquiry form sending and inline errors, trip and departure filters.
   Plain JavaScript, no dependencies. Everything still reads correctly without it. */
( function () {
	'use strict';
	var cfg = window.JOURNEYLINE || {};
	var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

	function setError( form, name, msg ) {
		var input = form.querySelector( '[name="' + name + '"]' );
		if ( ! input ) {
			return;
		}
		var box = document.getElementById( input.id + '-e' );
		if ( box ) {
			box.textContent = msg || '';
		}
		if ( msg ) {
			input.setAttribute( 'aria-invalid', 'true' );
			input.setAttribute( 'aria-describedby', input.id + '-e' );
		} else {
			input.removeAttribute( 'aria-invalid' );
		}
	}

	function initForm( form ) {
		var wrap = form.parentNode;
		var status = form.querySelector( '.jl-status' );
		var button = form.querySelector( '.jl-submit' );
		var dep = form.querySelector( 'select[name="departure"]' );
		var waitNote = form.querySelector( '.jl-waitnote' );
		var hold = form.querySelector( '.jl-hold' );
		function showWait() {
			var o = dep ? dep.options[ dep.selectedIndex ] : null;
			if ( waitNote ) {
				waitNote.hidden = ! ( o && o.getAttribute( 'data-full' ) );
			}
			if ( hold ) {
				hold.hidden = ! ( o && o.getAttribute( 'data-hold' ) );
				if ( hold.hidden ) {
					hold.querySelector( 'input[name="hold"]' ).checked = false;
					setError( form, 'hold', '' );
				}
			}
		}
		if ( dep ) {
			dep.addEventListener( 'change', showWait );
			showWait();
		}
		form.addEventListener( 'input', function ( e ) {
			if ( e.target.name ) {
				setError( form, e.target.name, '' );
			}
		} );
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var data = {};
			new FormData( form ).forEach( function ( v, k ) {
				data[ k ] = v;
			} );
			data.page = window.location.href;
			data.source = typeof window.JourneylineSource === 'function' ? window.JourneylineSource() : {};
			var errs = {};
			if ( form.querySelector( '[name="name"]' ) && ! ( data.name || '' ).trim() ) {
				errs.name = cfg.errName;
			}
			if ( ! EMAIL.test( ( data.email || '' ).trim() ) ) {
				errs.email = cfg.errEmail;
			}
			if ( ! data.consent ) {
				errs.consent = form.getAttribute( 'data-err-consent' ) || cfg.errConsent;
			}
			[ 'name', 'email', 'consent' ].forEach( function ( k ) {
				setError( form, k, errs[ k ] );
			} );
			var first = Object.keys( errs )[ 0 ];
			if ( first ) {
				form.querySelector( '[name="' + first + '"]' ).focus();
				return;
			}
			button.disabled = true;
			status.textContent = cfg.sending || 'Sending…';
			fetch( form.hasAttribute( 'data-jl-own-action' ) ? form.action : ( cfg.endpoint || form.action ), {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( data ),
			} )
				.then( function ( r ) {
					return r.json().then( function ( j ) {
						return { ok: r.ok, body: j };
					} );
				} )
				.then( function ( res ) {
					button.disabled = false;
					if ( res.ok ) {
						form.hidden = true;
						var sent = wrap.querySelector( '.jl-sent' );
						if ( res.body && res.body.note ) {
							var note = document.createElement( 'p' );
							note.className = 'jl-sent-note';
							note.textContent = res.body.note;
							sent.appendChild( note );
						}
						sent.hidden = false;
						sent.focus();
						wrap.dispatchEvent( new CustomEvent( 'journeyline:sent', { bubbles: true, detail: data } ) );
						return;
					}
					var fields = res.body && res.body.data && res.body.data.fields;
					if ( fields ) {
						Object.keys( fields ).forEach( function ( k ) {
							setError( form, k, fields[ k ] );
						} );
						status.textContent = '';
					} else {
						status.textContent = ( res.body && res.body.message ) || cfg.failed;
					}
				} )
				.catch( function () {
					button.disabled = false;
					status.textContent = cfg.failed || 'Sorry, that did not send.';
				} );
		} );
	}

	// Departure calendar: one month at a time, with Previous and Next.
	function initCalendar( cal ) {
		var months = cal.querySelectorAll( '.jl-cal-month' );
		var nav = cal.querySelector( '.jl-cal-nav' );
		if ( ! nav || months.length < 1 ) {
			return;
		}
		var prev = nav.querySelector( '.jl-cal-prev' );
		var next = nav.querySelector( '.jl-cal-next' );
		var now = nav.querySelector( '.jl-cal-now' );
		var at = 0;
		function show( i ) {
			at = Math.max( 0, Math.min( months.length - 1, i ) );
			months.forEach( function ( m, j ) {
				m.hidden = j !== at;
			} );
			now.textContent = months[ at ].getAttribute( 'data-month' );
			prev.disabled = at === 0;
			next.disabled = at === months.length - 1;
		}
		prev.addEventListener( 'click', function () {
			show( at - 1 );
		} );
		next.addEventListener( 'click', function () {
			show( at + 1 );
		} );
		nav.hidden = false;
		cal.classList.add( 'is-paged' );
		show( 0 );
	}

	/* Trip cards (Trips and Trip search blocks): filters that combine across groups (one choice
	   per group), sorting and "Show more", all on the page. Without this script the sort menu and
	   Show more work through the address, and the filters stay hidden. */
	function initCards( list ) {
		var scope = list.closest( '[data-jl-filter-scope]' );
		var buttons = scope ? Array.prototype.slice.call( scope.querySelectorAll( '.jl-filter' ) ) : [];
		var bar = scope ? scope.querySelector( '.jl-filters' ) : null;
		var count = scope ? scope.querySelector( '.jl-count' ) : null;
		var cards = Array.prototype.slice.call( list.children );
		var per = parseInt( list.getAttribute( 'data-jl-per' ), 10 ) || 0;
		var quota = per || Infinity;
		var more = document.querySelector( '[data-jl-more="' + list.id + '"]' );
		var form = list.previousElementSibling && list.previousElementSibling.classList.contains( 'jl-sort' ) ? list.previousElementSibling : null;
		var select = form ? form.querySelector( '[data-jl-sort]' ) : null;
		var state = {};
		var num = function ( c, k ) {
			return parseFloat( c.getAttribute( 'data-jl-' + k ) ) || 0;
		};
		var pos = function ( c ) {
			return num( c, 'pos' );
		};
		var lastOf = function ( a, b ) {
			return ( a ? 0 : 1 ) - ( b ? 0 : 1 );
		};
		var compare = {
			recommended: function ( a, b ) {
				return num( b, 'featured' ) - num( a, 'featured' );
			},
			soonest: function ( a, b ) {
				return a.getAttribute( 'data-jl-next' ).localeCompare( b.getAttribute( 'data-jl-next' ) );
			},
			price: function ( a, b ) {
				return lastOf( num( a, 'price' ), num( b, 'price' ) ) || num( a, 'price' ) - num( b, 'price' );
			},
			'price-desc': function ( a, b ) {
				return lastOf( num( a, 'price' ), num( b, 'price' ) ) || num( b, 'price' ) - num( a, 'price' );
			},
			length: function ( a, b ) {
				return lastOf( num( a, 'days' ), num( b, 'days' ) ) || num( a, 'days' ) - num( b, 'days' );
			},
			'length-desc': function ( a, b ) {
				return lastOf( num( a, 'days' ), num( b, 'days' ) ) || num( b, 'days' ) - num( a, 'days' );
			},
			rating: function ( a, b ) {
				return num( b, 'rating' ) - num( a, 'rating' );
			},
			name: function ( a, b ) {
				return a.getAttribute( 'data-jl-name' ).localeCompare( b.getAttribute( 'data-jl-name' ), undefined, { numeric: true } );
			},
		};
		function matches( c ) {
			var keys = ' ' + c.getAttribute( 'data-jl-keys' ) + ' ';
			return Object.keys( state ).every( function ( g ) {
				return keys.indexOf( ' ' + state[ g ] + ' ' ) > -1;
			} );
		}
		function apply() {
			var hits = cards.filter( matches );
			cards.forEach( function ( c ) {
				c.hidden = true;
			} );
			hits.forEach( function ( c, i ) {
				c.hidden = i >= quota;
			} );
			if ( more ) {
				more.parentNode.hidden = hits.length <= quota;
			}
			if ( count ) {
				count.textContent = Object.keys( state ).length ? ( cfg.showing || '%1$s of %2$s' ).replace( '%1$s', hits.length ).replace( '%2$s', cards.length ) : '';
			}
		}
		if ( bar ) {
			bar.hidden = false;
		}
		buttons.forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				var group = b.getAttribute( 'data-jl-group' );
				var key = b.getAttribute( 'data-jl-key' );
				if ( ! key ) {
					state = {};
				} else if ( state[ group ] === key ) {
					delete state[ group ];
				} else {
					state[ group ] = key;
				}
				buttons.forEach( function ( x ) {
					var g = x.getAttribute( 'data-jl-group' );
					var k = x.getAttribute( 'data-jl-key' );
					x.setAttribute( 'aria-pressed', k ? state[ g ] === k : ! Object.keys( state ).length );
				} );
				quota = per || Infinity;
				apply();
			} );
		} );
		if ( more ) {
			more.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var before = cards.filter( function ( c ) {
					return ! c.hidden;
				} ).length;
				quota += per;
				apply();
				var next = cards.filter( function ( c ) {
					return ! c.hidden;
				} )[ before ];
				if ( next && next.querySelector( 'a' ) ) {
					next.querySelector( 'a' ).focus();
				}
			} );
		}
		if ( select ) {
			var go = form.querySelector( '.jl-sort-go' );
			if ( go ) {
				go.hidden = true;
			}
			select.addEventListener( 'change', function () {
				var how = compare[ select.value ] ? select.value : 'recommended';
				cards.sort( function ( a, b ) {
					return compare[ how ]( a, b ) || pos( a ) - pos( b );
				} );
				cards.forEach( function ( c ) {
					list.appendChild( c );
				} );
				apply();
				if ( window.history && window.history.replaceState && window.URL ) {
					var url = new window.URL( window.location.href );
					url.searchParams.set( 'journeyline_sort', how );
					window.history.replaceState( null, '', url.toString() );
				}
			} );
		}
		apply();
	}

	function initDeps( scope ) {
		var selects = scope.querySelectorAll( '[data-jl-dep-filter]' );
		if ( ! selects.length ) {
			return;
		}
		var rows = scope.querySelectorAll( '.jl-dep' );
		var months = scope.querySelectorAll( '.jl-month' );
		var count = scope.querySelector( '.jl-count' );
		var empty = scope.querySelector( '.jl-empty' );
		function apply() {
			var f = {};
			selects.forEach( function ( s ) {
				f[ s.getAttribute( 'data-jl-dep-filter' ) ] = s.type === 'checkbox' ? s.checked : s.value;
			} );
			var shown = 0;
			rows.forEach( function ( r ) {
				var ok = ( ! f.month || r.dataset.month === f.month ) && ( ! f.country || r.dataset.country === f.country ) && ( ! f.style || r.dataset.style === f.style ) && ( ! f.seats || r.dataset.open === '1' );
				r.hidden = ! ok;
				shown += ok ? 1 : 0;
			} );
			months.forEach( function ( m ) {
				m.hidden = ! m.querySelector( '.jl-dep:not([hidden])' );
			} );
			if ( count ) {
				count.textContent = ( cfg.showing || '%1$s of %2$s' ).replace( '%1$s', shown ).replace( '%2$s', rows.length );
			}
			if ( empty ) {
				empty.hidden = shown !== 0;
			}
		}
		selects.forEach( function ( s ) {
			s.addEventListener( 'change', apply );
		} );
	}

	/* Gallery: each photo opens in a viewer (a native dialog) with previous, next and close; arrows and Escape work. */
	function initGallery( list ) {
		var links = Array.prototype.slice.call( list.querySelectorAll( 'a.jl-photo-link' ) );
		if ( ! links.length || typeof HTMLDialogElement !== 'function' ) {
			return; // Without dialog support each link simply opens the photo.
		}
		var labels = ( window.JOURNEYLINE && window.JOURNEYLINE.gallery ) || {};
		var dlg = document.createElement( 'dialog' );
		dlg.className = 'jl-viewer';
		dlg.setAttribute( 'aria-label', labels.title || 'Photo' );
		dlg.innerHTML = '<figure class="jl-viewer-fig"><img class="jl-viewer-img" alt=""><figcaption class="jl-viewer-cap"></figcaption></figure>' +
			'<p class="jl-viewer-count" aria-live="polite"></p>' +
			'<button type="button" class="jl-viewer-btn jl-viewer-prev"></button>' +
			'<button type="button" class="jl-viewer-btn jl-viewer-next"></button>' +
			'<button type="button" class="jl-viewer-btn jl-viewer-close"></button>';
		document.body.appendChild( dlg );
		var img = dlg.querySelector( '.jl-viewer-img' );
		var cap = dlg.querySelector( '.jl-viewer-cap' );
		var count = dlg.querySelector( '.jl-viewer-count' );
		var prev = dlg.querySelector( '.jl-viewer-prev' );
		var next = dlg.querySelector( '.jl-viewer-next' );
		var close = dlg.querySelector( '.jl-viewer-close' );
		prev.textContent = labels.prev || 'Previous';
		next.textContent = labels.next || 'Next';
		close.textContent = labels.close || 'Close';
		prev.hidden = next.hidden = links.length < 2;
		var at = 0;
		var opener = null;
		function show( i ) {
			at = ( i + links.length ) % links.length;
			var a = links[ at ];
			var thumb = a.querySelector( 'img' );
			img.src = a.href;
			img.alt = thumb ? thumb.alt : '';
			cap.textContent = a.getAttribute( 'data-caption' ) || '';
			cap.hidden = ! cap.textContent;
			count.textContent = ( labels.of || '%1$s of %2$s' ).replace( '%1$s', at + 1 ).replace( '%2$s', links.length );
		}
		links.forEach( function ( a, i ) {
			a.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				opener = a;
				show( i );
				dlg.showModal();
				close.focus();
			} );
		} );
		prev.addEventListener( 'click', function () { show( at - 1 ); } );
		next.addEventListener( 'click', function () { show( at + 1 ); } );
		close.addEventListener( 'click', function () { dlg.close(); } );
		dlg.addEventListener( 'click', function ( e ) {
			if ( e.target === dlg ) {
				dlg.close(); // A click on the dark area around the photo.
			}
		} );
		dlg.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowLeft' === e.key ) {
				show( at - 1 );
			} else if ( 'ArrowRight' === e.key ) {
				show( at + 1 );
			}
		} );
		dlg.addEventListener( 'close', function () {
			img.removeAttribute( 'src' );
			if ( opener ) {
				opener.focus();
			}
		} );
	}

	/* Map: the interactive map loads only when the visitor asks for it. */
	function initMap( box ) {
		var btn = box.querySelector( '.jl-map-show' );
		if ( ! btn ) {
			return;
		}
		btn.addEventListener( 'click', function () {
			var frame = document.createElement( 'iframe' );
			frame.src = box.getAttribute( 'data-jl-map' );
			frame.title = box.getAttribute( 'data-title' ) || '';
			frame.loading = 'lazy';
			frame.referrerPolicy = 'no-referrer-when-downgrade';
			frame.setAttribute( 'allowfullscreen', '' );
			frame.className = 'jl-map-frame';
			box.innerHTML = '';
			box.appendChild( frame );
			box.classList.add( 'is-loaded' );
			frame.focus();
		} );
	}

	function boot() {
		document.querySelectorAll( 'form[data-jl-enquiry]' ).forEach( initForm );
		document.querySelectorAll( '[data-jl-cal]' ).forEach( initCalendar );
		document.querySelectorAll( '.jl-cards[data-jl-per]' ).forEach( initCards );
		document.querySelectorAll( '[data-jl-deps]' ).forEach( initDeps );
		document.querySelectorAll( '[data-jl-gallery]' ).forEach( initGallery );
		document.querySelectorAll( '[data-jl-map]' ).forEach( initMap );
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}

	/* The "Talk to us" bar: shown once the visitor has scrolled a little, out of the way while the
	   enquiry form is on screen. Without this script it simply stays visible. */
	function bar() {
		var b = document.querySelector( '[data-jl-bar]' );
		if ( ! b ) {
			return;
		}
		b.classList.add( 'is-js' );
		document.body.classList.add( 'has-jl-bar' );
		var form = document.getElementById( 'enquire' );
		var update = function () {
			var r = form ? form.getBoundingClientRect() : null;
			var atForm = r && r.top < window.innerHeight && r.bottom > 0;
			var show = window.scrollY > Math.min( 400, window.innerHeight * 0.5 ) && ! atForm;
			b.classList.toggle( 'is-shown', show );
			document.body.classList.toggle( 'has-jl-bar-shown', show );
		};
		window.addEventListener( 'scroll', function () { window.requestAnimationFrame( update ); }, { passive: true } );
		window.addEventListener( 'resize', update );
		update();
	}
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', bar );
	} else {
		bar();
	}
} )();
