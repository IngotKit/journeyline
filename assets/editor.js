/* Journeyline blocks in the editor: a live preview drawn by the server, with simple settings in the sidebar.
   Plain JavaScript using WordPress's own editor packages; no build step. */
( function ( wp ) {
	'use strict';
	if ( ! wp || ! wp.blocks ) {
		return;
	}
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var SSR = wp.serverSideRender;
	var be = wp.blockEditor;
	var c = wp.components;
	var labels = {
		destination: __( 'Destination (web name, for example pakistan)', 'journeyline' ),
		style: __( 'Trip style (web name)', 'journeyline' ),
		limit: __( 'How many', 'journeyline' ),
		showFilters: __( 'Show filters', 'journeyline' ),
		scope: __( 'Which departures', 'journeyline' ),
		groupByMonth: __( 'Group by month', 'journeyline' ),
		openFirst: __( 'Open the first day', 'journeyline' ),
		which: __( 'Which list', 'journeyline' ),
		showTopic: __( 'Ask what it is about', 'journeyline' ),
		showPhone: __( 'Ask for a phone or WhatsApp number', 'journeyline' ),
		showTravellers: __( 'Ask how many are travelling', 'journeyline' ),
		button: __( 'Button text', 'journeyline' ),
		showFacts: __( 'Show the trip facts at the top', 'journeyline' ),
		showForm: __( 'Show the enquiry form at the end', 'journeyline' ),
		showAll: __( 'Show every trip before a search', 'journeyline' ),
		featuredOnly: __( 'Featured trips only', 'journeyline' ),
		offersOnly: __( 'Only trips on offer', 'journeyline' ),
		oneOpen: __( 'Only one question open at a time', 'journeyline' ),
		showHeading: __( 'Show a heading', 'journeyline' ),
		heading: __( 'Heading (optional)', 'journeyline' ),
		showMore: __( 'Show more button (How many is the first batch)', 'journeyline' ),
		sort: __( 'Order', 'journeyline' ),
		showSort: __( 'Let visitors sort', 'journeyline' ),
		layout: __( 'Layout', 'journeyline' ),
		showGroup: __( 'Show the group size', 'journeyline' ),
		allDestinations: __( 'Show every destination', 'journeyline' ),
		nextDates: __( 'Next dates to show (0 to 3)', 'journeyline' ),
		showMonths: __( 'Show the months it runs', 'journeyline' ),
		showKeyword: __( 'Add a search box for words', 'journeyline' ),
	};
	var choices = {
		scope: [ { label: __( 'This trip on trip pages, otherwise all', 'journeyline' ), value: 'auto' }, { label: __( 'All trips', 'journeyline' ), value: 'all' } ],
		sort: [ { label: __( 'Recommended (featured first)', 'journeyline' ), value: 'recommended' }, { label: __( 'Soonest departure', 'journeyline' ), value: 'soonest' }, { label: __( 'Price, low to high', 'journeyline' ), value: 'price' }, { label: __( 'Price, high to low', 'journeyline' ), value: 'price-desc' }, { label: __( 'Shortest first', 'journeyline' ), value: 'length' }, { label: __( 'Longest first', 'journeyline' ), value: 'length-desc' }, { label: __( 'Top rated (with Reviews)', 'journeyline' ), value: 'rating' }, { label: __( 'Name, A to Z', 'journeyline' ), value: 'name' } ],
		layout: [ { label: __( 'Grid', 'journeyline' ), value: 'grid' }, { label: __( 'List', 'journeyline' ), value: 'list' } ],
		which: [ { label: __( 'Highlights', 'journeyline' ), value: 'highlights' }, { label: __( 'Included', 'journeyline' ), value: 'included' }, { label: __( 'Not included', 'journeyline' ), value: 'excluded' } ],
	};

	Object.keys( window.JOURNEYLINE_BLOCKS || {} ).forEach( function ( slug ) {
		var def = window.JOURNEYLINE_BLOCKS[ slug ];
		var lab = function ( key ) {
			return ( def.labels && def.labels[ key ] ) || labels[ key ] || key;
		};
		var opts = function ( key ) {
			return ( def.choices && def.choices[ key ] ) || choices[ key ];
		};
		wp.blocks.registerBlockType( 'journeyline/' + slug, {
			edit: function ( props ) {
				var a = props.attributes;
				var controls = Object.keys( def.attrs ).map( function ( key ) {
					var type = def.attrs[ key ][ 0 ];
					var set = function ( v ) {
						var o = {};
						o[ key ] = v;
						props.setAttributes( o );
					};
					if ( opts( key ) ) {
						return el( c.SelectControl, { key: key, label: lab( key ), value: a[ key ], options: opts( key ), onChange: set, __nextHasNoMarginBottom: true } );
					}
					if ( 'boolean' === type ) {
						return el( c.ToggleControl, { key: key, label: lab( key ), checked: !! a[ key ], onChange: set, __nextHasNoMarginBottom: true } );
					}
					if ( 'number' === type ) {
						return el( c.RangeControl, { key: key, label: lab( key ), value: a[ key ], min: 0, max: 48, onChange: set, __nextHasNoMarginBottom: true } );
					}
					return el( c.TextControl, { key: key, label: lab( key ), value: a[ key ], onChange: set, __nextHasNoMarginBottom: true } );
				} );
				return el(
					'div',
					be.useBlockProps(),
					controls.length ? el( be.InspectorControls, null, el( c.PanelBody, { title: def.title }, controls ) ) : null,
					el( SSR, {
						block: 'journeyline/' + slug,
						attributes: a,
						EmptyResponsePlaceholder: function () {
							return el( c.Placeholder, { label: def.title, instructions: __( 'Shows here on trip pages, or once there is something to show.', 'journeyline' ) } );
						},
					} )
				);
			},
			save: function () {
				return null;
			},
		} );
	} );
} )( window.wp );
