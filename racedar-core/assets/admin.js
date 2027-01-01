/* racedar admin: search boxes for linked records (an athlete's club, a race's source). */
(function () {
	'use strict';
	var cfg = window.racedarAdmin || {};
	Array.prototype.forEach.call(document.querySelectorAll('.rd-lookup[data-lookup]'), function (box) {
		var type = box.getAttribute('data-lookup');
		window.racedarLookup(box.querySelector('input[type=search]'), {
			hidden: box.querySelector('input[type=hidden]'),
			source: function (q) {
				return window.racedarGet(cfg.api + 'lookup?type=' + encodeURIComponent(type) + '&q=' + encodeURIComponent(q), { 'X-WP-Nonce': cfg.nonce });
			}
		});
	});
})();
