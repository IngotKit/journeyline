/* Journeyline visitor events: passes enquiries, WhatsApp clicks, searches and itinerary downloads to
   the analytics tool the site already uses (Google Analytics or Tag Manager, Plausible, Fathom,
   Matomo, Umami). Adds no tracking of its own and stores nothing: with no analytics tool on the
   site, nothing is sent anywhere. No libraries. */
(function () {
	'use strict';
	function send(name, props) {
		props = props || {};
		var w = window;
		try {
			if (typeof w.gtag === 'function') w.gtag('event', name, props);
			else if (Array.isArray(w.dataLayer)) w.dataLayer.push(Object.assign({ event: name }, props));
			if (typeof w.plausible === 'function') w.plausible(name, { props: props });
			if (w.fathom && typeof w.fathom.trackEvent === 'function') w.fathom.trackEvent(name);
			if (Array.isArray(w._paq)) w._paq.push(['trackEvent', 'Journeyline', name, props.label || props.form || '']);
			if (w.umami && typeof w.umami.track === 'function') w.umami.track(name, props);
		} catch (e) { /* An analytics tool's error never stops the page. */ }
		document.dispatchEvent(new CustomEvent('journeyline:event', { detail: { name: name, props: props } }));
	}
	window.JourneylineEvents = { send: send };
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
