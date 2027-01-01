/* finalap admin: search boxes for linked records (an athlete's club, a race's source). */
(function () {
	'use strict';
	var cfg = window.finalapAdmin || {};
	Array.prototype.forEach.call(document.querySelectorAll('.rd-lookup[data-lookup]'), function (box) {
		var type = box.getAttribute('data-lookup');
		window.finalapLookup(box.querySelector('input[type=search]'), {
			hidden: box.querySelector('input[type=hidden]'),
			source: function (q) {
				return window.finalapGet(cfg.api + 'lookup?type=' + encodeURIComponent(type) + '&q=' + encodeURIComponent(q), { 'X-WP-Nonce': cfg.nonce });
			}
		});
	});
})();
