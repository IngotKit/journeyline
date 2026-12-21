/* Journeyline visitor events: passes enquiries, WhatsApp clicks, searches, itinerary downloads and bookings to
   the analytics tool the site already uses (Google Analytics or Tag Manager, Plausible, Fathom,
   Matomo, Umami). Adds no tracking of its own and stores nothing: with no analytics tool on the
   site, nothing is sent anywhere. No libraries. */
(function () {
	'use strict';
	function send(name, props) {
		props = props || {};
		var w = window;
		/* Tools other than Google's take flat details: the list of items stays with Google. */
		var flat = {};
		Object.keys(props).forEach(function (k) { if (k !== 'items') flat[k] = props[k]; });
		var money = props.items && typeof props.value === 'number';
		try {
			if (typeof w.gtag === 'function') w.gtag('event', name, props);
			else if (Array.isArray(w.dataLayer)) {
				if (money) { w.dataLayer.push({ ecommerce: null }); w.dataLayer.push({ event: name, ecommerce: props }); } // Tag Manager's ecommerce form.
				else w.dataLayer.push(Object.assign({ event: name }, props));
			}
			if (typeof w.plausible === 'function') w.plausible(name, name === 'purchase' && money ? { props: flat, revenue: { currency: props.currency, amount: props.value } } : { props: flat });
			if (w.fathom && typeof w.fathom.trackEvent === 'function') w.fathom.trackEvent(name, name === 'purchase' && money ? { _value: Math.round(props.value * 100) } : undefined);
			if (Array.isArray(w._paq)) {
				if (name === 'purchase' && money) w._paq.push(['trackEcommerceOrder', props.transaction_id, props.value]);
				else w._paq.push(['trackEvent', 'Journeyline', name, props.label || props.form || '']);
			}
			if (w.umami && typeof w.umami.track === 'function') w.umami.track(name, flat);
		} catch (e) { /* An analytics tool's error never stops the page. */ }
		document.dispatchEvent(new CustomEvent('journeyline:event', { detail: { name: name, props: props } }));
	}
	window.JourneylineEvents = { send: send };
	/* On a guest's booking page: booking started, and booking paid once money is in (sent once each). */
	(window.JOURNEYLINE_BOOKING_EVENTS || []).forEach(function (ev) { if (ev && ev.name) send(ev.name, ev.props || {}); });
	var named = document.querySelector('[data-jl-trip-name]');
	var trip = named ? named.getAttribute('data-jl-trip-name') : '';
	document.addEventListener('journeyline:sent', function (e) {
		var d = e.detail || {};
		send('generate_lead', { form: d.form || 'enquiry', label: d.form || 'enquiry', trip_name: trip, waitlist: d.departure && e.target.querySelector && e.target.querySelector('option[value="' + d.departure + '"][data-full="1"]') ? 'yes' : 'no' });
	});
	document.addEventListener('journeyline:whatsapp', function (e) { send('whatsapp_click', { label: (e.detail && e.detail.where) || '', trip_name: trip }); });
	document.addEventListener('journeyline:review-sent', function () { send('review_sent', { trip_name: trip }); });
	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('.jl-download-link, [data-jl-event]');
		if (!a) return;
		if (a.classList.contains('jl-download-link')) send('itinerary_download', { label: trip, trip_name: trip });
		else send(a.getAttribute('data-jl-event'), { label: a.getAttribute('data-jl-label') || '', trip_name: trip });
	});
	/* A trip search: the filters chosen arrive in the address. */
	var q = new URLSearchParams(location.search), terms = [];
	['where', 'when', 'length', 'budget'].forEach(function (k) { var v = q.get('journeyline_' + k); if (v) terms.push(k + ': ' + v); });
	if (terms.length) send('search', { search_term: terms.join(', '), label: terms.join(', ') });
})();
