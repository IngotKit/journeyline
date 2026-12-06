/* Journeyline messaging (the WhatsApp button): keeps the WhatsApp message in step with the date a visitor picks. No libraries. */
(function () {
	'use strict';
	var C = window.JOURNEYLINE_MESSAGING;
	if (!C || !C.base) return;
	function url(text) { return C.base + (text ? '?text=' + encodeURIComponent(text) : ''); }
	function follow(text) {
		document.querySelectorAll('[data-jlm="float"], [data-jlm="follow"], [data-jlm="bar"]').forEach(function (a) { a.href = url(text); });
	}
	/* On trip pages, the enquiry form's date choice updates the message. */
	function fromSelect(sel) { var t = sel && C.deps && C.deps[sel.value]; follow(t || C['default']); }
	document.addEventListener('change', function (e) {
		if (e.target.matches && e.target.matches('select[name="departure"]')) fromSelect(e.target);
	});
	var pre = document.querySelector('select[name="departure"]');
	if (pre && pre.value) fromSelect(pre);
	/* Tell analytics tools (if the site has any) that someone chose WhatsApp. */
	document.addEventListener('click', function (e) {
		var a = e.target.closest && e.target.closest('[data-jlm]');
		if (a) a.dispatchEvent(new CustomEvent('journeyline:whatsapp', { bubbles: true, detail: { where: a.getAttribute('data-jlm') } }));
	});
})();
