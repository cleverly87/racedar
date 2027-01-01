/* finalap front-end: menu, race finder + map, race page tools, filter forms, races near you, form search boxes. */
(function () {
	'use strict';

	var DATA = window.finalapData || {};
	var MONTHS = ['', 'JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
	var TYPE_COLOURS = { 'Road': '#2457D6', 'Track': '#0F8A82', 'Cross country': '#A0661A', 'Trail': '#C98A00', 'Mountain': '#1F7A3E', 'Relay': '#6D3BD6' };

	function $(sel, root) { return (root || document).querySelector(sel); }
	function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) { n.className = cls; }
		if (text !== undefined && text !== null) { n.textContent = text; }
		return n;
	}
	function press(group, btn) {
		group.forEach(function (b) { b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'); });
	}

	/* ---------- Mobile menu ---------- */
	var toggle = $('.menu-toggle');
	if (toggle) {
		toggle.addEventListener('click', function () {
			var nav = document.getElementById(toggle.getAttribute('aria-controls'));
			var open = toggle.getAttribute('aria-expanded') === 'true';
			toggle.setAttribute('aria-expanded', open ? 'false' : 'true');
			nav.classList.toggle('is-open', !open);
		});
	}


	/* ---------- Find a race: filters, list and map ----------
	 * The server does the searching and paging (the filters are a GET form). This script submits the
	 * form as soon as a filter changes, adds "Use my location", and draws every matching race on the map.
	 */
	var finder = document.getElementById('rd-finder');
	if (finder) {
		var form = document.getElementById('rd-filters');
		var rows = $$('.race-row', finder);
		var map = null, markers = {};
		var racesJson = document.getElementById('rd-races-data');
		var races = racesJson ? JSON.parse(racesJson.textContent) : [];

		// Submit on change. Dates wait until a whole date is entered (change fires then).
		form.addEventListener('change', function (e) {
			if (e.target.name === 'near' && !e.target.value && form.sort.value === 'distance') { form.sort.value = ''; }
			if (e.target.name === 'sort' && e.target.value === 'distance' && !form.near.value) { return; } // wait for a place
			form.submit();
		});
		// Leave empty filters out of the address, so links stay short and tidy.
		form.addEventListener('formdata', function (e) {
			var drop = [];
			e.formData.forEach(function (v, k) { if (v === '') { drop.push(k); } });
			drop.forEach(function (k) { e.formData.delete(k); });
		});

		var locate = document.getElementById('rd-locate');
		if (locate && navigator.geolocation) {
			locate.hidden = false;
			locate.addEventListener('click', function () {
				locate.textContent = 'Finding you…';
				navigator.geolocation.getCurrentPosition(function (pos) {
					// Rounded to about 1km before it leaves the browser.
					var v = pos.coords.latitude.toFixed(2) + ',' + pos.coords.longitude.toFixed(2);
					var o = el('option', null, 'Your location'); o.value = v;
					form.near.insertBefore(o, form.near.options[1] || null);
					form.near.value = v;
					form.submit();
				}, function () { locate.textContent = 'Location not available'; }, { maximumAge: 600000, timeout: 10000 });
			});
		}

		if (window.L && document.getElementById('rd-map')) {
			// Canvas drawing keeps the map quick with thousands of pins.
			map = L.map('rd-map', { scrollWheelZoom: false, preferCanvas: true }).setView([51.75, -3.6], 8);
			L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
				maxZoom: 18,
				attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
			}).addTo(map);
			var bounds = [];
			races.forEach(function (r) {
				var m = L.circleMarker([r.lat, r.lng], { radius: 7, weight: 2, color: '#fff', fillColor: TYPE_COLOURS[r.type] || '#14213D', fillOpacity: 1 });
				var pop = el('div');
				var a = el('a', null, r.title); a.href = r.url; a.style.fontWeight = '700';
				pop.appendChild(a);
				if (r.place) { pop.appendChild(el('div', null, r.place)); }
				m.bindPopup(pop);
				m.on('click', function () { select(r.id, false); });
				m.addTo(map);
				markers[r.id] = m;
				bounds.push([r.lat, r.lng]);
			});
			if (bounds.length) { map.fitBounds(bounds, { padding: [30, 30], maxZoom: 11 }); }
		}

		function select(id, fly) {
			rows.forEach(function (row) { row.classList.toggle('is-selected', row.dataset.id === String(id)); });
			var m = markers[id];
			if (m && map) {
				Object.keys(markers).forEach(function (k) { markers[k].setRadius(k === String(id) ? 11 : 7); });
				if (fly) { map.setView(m.getLatLng(), Math.max(map.getZoom(), 11)); m.openPopup(); }
			}
		}

		var viewBtns = $$('.view-toggle button');
		function setView(v) {
			finder.classList.toggle('show-map', v === 'map');
			form.view.value = v === 'map' ? 'map' : ''; // kept when the filters change
			viewBtns.forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.view === v ? 'true' : 'false'); });
			if (map) { setTimeout(function () { map.invalidateSize(); }, 50); }
		}
		viewBtns.forEach(function (b) { b.addEventListener('click', function () { setView(b.dataset.view); }); });

		$$('[data-show]', finder).forEach(function (b) {
			b.addEventListener('click', function () {
				if (window.matchMedia('(max-width: 860px)').matches) { setView('map'); }
				select(b.dataset.show, true);
				if (!window.matchMedia('(max-width: 860px)').matches) { document.getElementById('rd-map').scrollIntoView({ block: 'nearest' }); }
			});
		});
		if (location.hash === '#map') { setView('map'); }
	}

	/* ---------- Race page: top 5 tabs ---------- */
	var top5 = document.getElementById('rd-top5');
	if (top5) {
		var yearBtns = $$('[data-year]', top5).filter(function (n) { return n.tagName === 'BUTTON'; });
		var catBtns = $$('button[data-cat]', top5);
		var sel = { year: yearBtns[0] ? yearBtns[0].dataset.year : '', cat: 'W' };
		function showPanel() {
			$$('.top5-panel', top5).forEach(function (p) { p.hidden = !(p.dataset.year === sel.year && p.dataset.cat === sel.cat); });
		}
		yearBtns.forEach(function (b) { b.addEventListener('click', function () { sel.year = b.dataset.year; press(yearBtns, b); showPanel(); }); });
		catBtns.forEach(function (b) { b.addEventListener('click', function () { sel.cat = b.dataset.cat; press(catBtns, b); showPanel(); }); });
	}

	/* ---------- Race page: where would you finish? ---------- */
	var est = document.getElementById('rd-estimate');
	if (est) {
		var field = JSON.parse(est.dataset.field);
		function parseTime(v) {
			var p = String(v || '').trim().split(/[:.]/).map(Number);
			if (p.some(isNaN)) { return null; }
			if (p.length === 2) { return p[0] * 60 + p[1]; }
			if (p.length === 3) { return p[0] * 3600 + p[1] * 60 + p[2]; }
			return null;
		}
		function percentile(secs) {
			var pc = [0, 10, 25, 50, 75, 90, 100];
			var ts = field.t.concat([Math.round(field.t[5] * 1.35)]);
			if (secs <= ts[0]) { return 0; }
			for (var i = 1; i < ts.length; i++) {
				if (secs <= ts[i]) { return pc[i - 1] + (pc[i] - pc[i - 1]) * (secs - ts[i - 1]) / (ts[i] - ts[i - 1]); }
			}
			return 100;
		}
		function ord(n) { var v = n % 100; if (v >= 11 && v <= 13) { return 'th'; } return ({ 1: 'st', 2: 'nd', 3: 'rd' })[n % 10] || 'th'; }
		est.addEventListener('submit', function (e) {
			e.preventDefault();
			var secs = parseTime(document.getElementById('rd-time').value);
			var out = document.getElementById('rd-estimate-out');
			var err = document.getElementById('rd-estimate-err');
			var mark = document.getElementById('rd-mark');
			if (secs === null || secs < 60) { out.hidden = true; err.hidden = false; mark.hidden = true; return; }
			var pct = percentile(secs);
			var pos = Math.max(1, Math.round(pct / 100 * field.n));
			out.querySelector('b').textContent = 'About ' + pos.toLocaleString('en-GB') + ord(pos) + ' of ' + field.n.toLocaleString('en-GB');
			out.querySelector('span').textContent = 'Top ' + Math.max(1, Math.round(pct)) + '% of the field';
			out.hidden = false; err.hidden = true;
			mark.style.left = Math.min(99, Math.max(1, pct)) + '%';
			mark.hidden = false;
		});
	}


	/* ---------- Local legends and other GET filter forms: submit as soon as a choice changes ---------- */
	$$('form[data-autosubmit]').forEach(function (f) {
		f.addEventListener('change', function (e) {
			if (e.target.type !== 'search' && e.target.type !== 'text') { f.submit(); }
		});
	});

	/* ---------- Home: races near you and big races ---------- */
	function raceMini(r) {
		var a = el('a', 'race-mini'); a.href = r.url;
		var d = el('span', 'race-mini__date');
		d.appendChild(el('small', null, MONTHS[r.month] || ''));
		d.appendChild(el('b', null, r.day ? String(r.day) : 'TBC'));
		a.appendChild(d);
		var t = el('span');
		var type = el('span', null, r.type || ''); type.style.fontWeight = '700'; type.style.fontSize = '12px';
		t.appendChild(type);
		t.appendChild(el('strong', null, r.title));
		var meta = [r.place];
		if (typeof r.distance_km === 'number') { meta.push('about ' + Math.round(r.distance_km * 0.621) + ' miles away'); } else if (r.date_note) { meta.push(r.date_note); }
		t.appendChild(el('span', null, meta.filter(Boolean).join(' · ')));
		a.appendChild(t);
		return a;
	}
	function fill(box, list, emptyText) {
		box.textContent = '';
		if (!list.length) { box.appendChild(el('p', 'empty', emptyText)); return; }
		list.forEach(function (r) { box.appendChild(raceMini(r)); });
	}
	function getJSON(url) { return fetch(url, { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }); }

	var fastBox = document.getElementById('rd-fast');
	if (fastBox && DATA.api) {
		getJSON(DATA.api + 'races?fast=1&limit=3').then(function (list) {
			fill(fastBox, list, 'Fast-field races will appear here once last year\'s winning times are added.');
		}).catch(function () { fastBox.textContent = ''; });
	}

	var nearBox = document.getElementById('rd-near');
	if (nearBox && DATA.api) {
		var label = document.getElementById('rd-area-label');
		var areaSel = document.getElementById('rd-area-select');
		(DATA.towns || []).forEach(function (t) {
			var o = el('option', null, t[0]); o.value = t[0] + '|' + t[1] + '|' + t[2]; areaSel.appendChild(o);
		});
		// The chosen area is kept in a cookie in the visitor's own browser, rounded to about 1km.
		function saveArea(v) { document.cookie = 'finalap_area=' + encodeURIComponent(v) + '; max-age=31536000; path=/; SameSite=Lax'; }
		function readArea() { var m = document.cookie.match(/(?:^|; )finalap_area=([^;]*)/); return m ? decodeURIComponent(m[1]) : ''; }
		function load(v) {
			var p = v.split('|'); if (p.length !== 3) { return; }
			label.textContent = 'Near ' + p[0] + ' · within 30 miles';
			nearBox.textContent = ''; nearBox.appendChild(el('p', null, 'Loading…'));
			getJSON(DATA.api + 'races?near=' + p[1] + ',' + p[2] + '&radius=48&limit=3').then(function (list) {
				fill(nearBox, list, 'No races within 30 miles yet. Try another area.');
			}).catch(function () { nearBox.textContent = ''; });
		}
		areaSel.addEventListener('change', function () { if (areaSel.value) { saveArea(areaSel.value); load(areaSel.value); } });
		document.getElementById('rd-use-location').addEventListener('click', function () {
			if (!navigator.geolocation) { return; }
			navigator.geolocation.getCurrentPosition(function (pos) {
				var lat = pos.coords.latitude.toFixed(2), lng = pos.coords.longitude.toFixed(2);
				var v = 'your location|' + lat + '|' + lng;
				saveArea(v); load(v);
			});
		});
		var saved = readArea();
		if (saved) { load(saved); }
	}


	/* ---------- Search boxes on the public forms ---------- */
	var lookup = window.finalapLookup;
	function api(path, params) {
		var q = Object.keys(params).filter(function (k) { return params[k] !== '' && params[k] !== null && params[k] !== undefined; })
			.map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }).join('&');
		return window.finalapGet(DATA.api + path + (q ? '?' + q : ''));
	}

	// Corrections: which profile?
	var profile = document.getElementById('rd-profile');
	if (profile && lookup && DATA.api) {
		lookup(profile, {
			hidden: document.getElementById('rd-profile-id'),
			source: function (q) { return api('athletes', { q: q, per_page: 10 }); },
			label: function (a) { return a.name; },
			sub: function (a) { return a.club; },
			value: function (a) { return a.id; },
			empty: 'No profile with that name'
		});
		// Typing over a choice means a different profile: forget the old one.
		profile.addEventListener('input', function () { document.getElementById('rd-profile-id').value = ''; });
	}

	/* ---------- Invitation form: find the race, then pick athletes nearest first ---------- */
	var picker = document.querySelector('.rd-picker');
	if (picker && lookup && DATA.api) {
		var max = parseInt(picker.dataset.max, 10) || 10;
		var raceBox = document.getElementById('rd-iv-race-q');
		var raceId = document.getElementById('rd-iv-race');
		var isNew = document.getElementById('rd-iv-new');
		var newRace = document.getElementById('rd-newrace');
		var townBox = document.getElementById('rd-nr-town');
		var search = document.getElementById('rd-iv-search');
		var radius = document.getElementById('rd-iv-radius');
		var near = picker.querySelector('.rd-picker__near');
		var results = picker.querySelector('.rd-picker__list');
		var chosenList = picker.querySelector('.rd-picker__chosen');
		var more = picker.querySelector('.rd-picker__more');
		var countEl = picker.querySelector('.rd-picker__count span');
		var raceOrigin = raceId.dataset.lat ? [raceId.dataset.lat, raceId.dataset.lng] : null;
		var townOrigin = null;
		var page = 1, seq = 0, timer = null;

		function origin() { return isNew.checked ? townOrigin : raceOrigin; }
		function chosenIds() { return $$('input[name="athletes[]"]', chosenList).map(function (i) { return i.value; }); }
		function updateCount() {
			var n = chosenIds().length;
			countEl.textContent = n;
			$$('input[type=checkbox]', results).forEach(function (b) { b.disabled = !b.checked && n >= max; });
		}
		function addChosen(a) {
			if (chosenIds().indexOf(String(a.id)) !== -1 || chosenIds().length >= max) { return; }
			var li = el('li'); li.dataset.id = a.id;
			li.appendChild(document.createTextNode(a.name + ' '));
			var x = el('button', null, '×'); x.type = 'button'; x.setAttribute('aria-label', 'Remove ' + a.name);
			li.appendChild(x);
			var h = el('input'); h.type = 'hidden'; h.name = 'athletes[]'; h.value = a.id;
			li.appendChild(h);
			chosenList.appendChild(li);
		}
		function removeChosen(id) {
			$$('li', chosenList).forEach(function (li) { if (li.dataset.id === String(id)) { li.remove(); } });
			$$('input[type=checkbox]', results).forEach(function (b) { if (b.value === String(id)) { b.checked = false; } });
			updateCount();
		}
		chosenList.addEventListener('click', function (e) {
			if (e.target.tagName === 'BUTTON') { removeChosen(e.target.parentNode.dataset.id); }
		});

		function athleteRow(a) {
			var label = el('label');
			var box = el('input'); box.type = 'checkbox'; box.value = a.id;
			box.checked = chosenIds().indexOf(String(a.id)) !== -1;
			box.addEventListener('change', function () {
				if (box.checked) { addChosen(a); } else { removeChosen(a.id); }
				updateCount();
			});
			label.appendChild(box);
			var text = el('span', null, a.name + ' ');
			var meta = [a.club, a.events].filter(Boolean).join(' · ');
			var small = el('small', null, meta);
			if (origin()) {
				small.appendChild(el('b', 'rd-picker__miles', typeof a.club_km === 'number' ? ' · club about ' + Math.max(1, Math.round(a.club_km * 0.621)) + ' miles away' : ' · club location not known'));
			}
			text.appendChild(small);
			label.appendChild(text);
			return label;
		}

		// Load a page of athletes: nearest to the race first when we know where it is, otherwise A–Z.
		function load(append) {
			var o = origin(), q = search.value.trim();
			near.hidden = !o;
			if (!append) { page = 1; }
			var mine = ++seq;
			api('athletes', {
				q: q.length >= 2 ? q : '',
				near: o ? o[0] + ',' + o[1] : '',
				radius: o ? Math.round(parseInt(radius.value, 10) * 1.609) : '',
				sort: o ? 'distance' : '',
				per_page: 20,
				page: page
			}).then(function (list) {
				if (mine !== seq) { return; }
				if (!append) { results.textContent = ''; }
				if (!list.length && !append) {
					results.appendChild(el('p', 'muted', q ? 'No athletes match that search.' : 'No athletes within that distance. Try a wider distance or search by name.'));
				}
				list.forEach(function (a) { results.appendChild(athleteRow(a)); });
				more.hidden = list.length < 20;
				updateCount();
			}).catch(function () {
				if (mine === seq) { results.textContent = ''; results.appendChild(el('p', 'muted', 'Athletes could not be loaded. Please try again.')); }
			});
		}
		more.querySelector('button').addEventListener('click', function () { page++; load(true); });
		search.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { load(false); }, 250); });
		radius.addEventListener('change', function () { load(false); });

		lookup(raceBox, {
			hidden: raceId,
			source: function (q) { return api('races/search', { q: q }); },
			empty: 'No upcoming race with that name. Tick "My race isn\'t listed" below to add it.',
			onPick: function (r) {
				raceOrigin = r && r.lat !== null ? [r.lat, r.lng] : null;
				if (r) { isNew.checked = false; isNew.dispatchEvent(new Event('change')); }
				load(false);
			}
		});
		lookup(townBox, {
			source: function (q) { return api('towns', { q: q }); },
			label: function (t) { return t.name; },
			sub: function () { return ''; },
			empty: 'Not in our list: just type the town',
			onPick: function (t) { townOrigin = [t.lat, t.lng]; load(false); }
		});
		townBox.addEventListener('input', function () { if (townOrigin) { townOrigin = null; load(false); } });

		isNew.addEventListener('change', function () {
			newRace.hidden = !isNew.checked;
			document.getElementById('rd-nr-name').required = isNew.checked;
			raceBox.disabled = isNew.checked;
			load(false);
		});
		picker.closest('form').addEventListener('submit', function (e) {
			if (!isNew.checked && !raceId.value) {
				e.preventDefault();
				raceBox.focus();
				raceBox.setCustomValidity('Choose your race from the list, or tick "My race isn\'t listed".');
				raceBox.reportValidity();
			}
		});
		raceBox.addEventListener('input', function () { raceBox.setCustomValidity(''); });

		updateCount();
		load(false);
	}
})();
