/* racedar front-end: menu, race finder + map, race page tools, legends filter, races near you. */
(function () {
	'use strict';

	var DATA = window.racedarData || {};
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

	/* ---------- Find a race: filters, list and map ---------- */
	var finder = document.getElementById('rd-finder');
	if (finder) {
		var rows = $$('.race-row', finder);
		var regionSel = document.getElementById('rd-region');
		var monthSel = document.getElementById('rd-month');
		var typeBtns = $$('[data-type]', $('.filters'));
		var state = { region: '', month: '', type: '' };
		var map = null, markers = {};

		var racesJson = document.getElementById('rd-races-data');
		var races = racesJson ? JSON.parse(racesJson.textContent) : [];

		if (window.L && document.getElementById('rd-map')) {
			map = L.map('rd-map', { scrollWheelZoom: false }).setView([51.75, -3.6], 8);
			L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
				maxZoom: 18,
				attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
			}).addTo(map);
			var bounds = [];
			races.forEach(function (r) {
				if (r.lat === null || r.lng === null) { return; }
				var m = L.circleMarker([r.lat, r.lng], { radius: 8, weight: 3, color: '#fff', fillColor: TYPE_COLOURS[r.type] || '#14213D', fillOpacity: 1 });
				var pop = el('div');
				var a = el('a', null, r.title); a.href = r.url; a.style.fontWeight = '700';
				pop.appendChild(a);
				pop.appendChild(el('div', null, [r.place, r.distance].filter(Boolean).join(' · ')));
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
				Object.keys(markers).forEach(function (k) { markers[k].setRadius(k === String(id) ? 12 : 8); });
				if (fly) { map.setView(m.getLatLng(), Math.max(map.getZoom(), 11)); m.openPopup(); }
			}
		}

		function apply() {
			var shown = 0;
			rows.forEach(function (row) {
				var ok = (!state.region || row.dataset.region === state.region || row.dataset.nation === state.region) &&
					(!state.month || row.dataset.month === state.month) &&
					(!state.type || row.dataset.type === state.type);
				row.hidden = !ok;
				if (ok) { shown++; }
				var m = markers[row.dataset.id];
				if (m && map) { if (ok) { m.addTo(map); } else { m.remove(); } }
			});
			document.getElementById('rd-count-n').textContent = shown;
			document.getElementById('rd-none').hidden = shown !== 0;
		}

		regionSel.addEventListener('change', function () { state.region = regionSel.value; apply(); });
		monthSel.addEventListener('change', function () { state.month = monthSel.value; apply(); });
		typeBtns.forEach(function (b) {
			b.addEventListener('click', function () { state.type = b.dataset.type; press(typeBtns, b); apply(); });
		});
		document.getElementById('rd-clear').addEventListener('click', function () {
			state = { region: '', month: '', type: '' };
			regionSel.value = ''; monthSel.value = '';
			press(typeBtns, typeBtns[0]);
			apply();
		});

		var viewBtns = $$('.view-toggle button');
		function setView(v) {
			finder.classList.toggle('show-map', v === 'map');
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

	/* ---------- Local legends: club filter ---------- */
	var athletes = document.getElementById('rd-athletes');
	if (athletes) {
		var clubBtns = $$('button[data-club]');
		clubBtns.forEach(function (b) {
			b.addEventListener('click', function () {
				press(clubBtns, b);
				var n = 0;
				$$('.athlete', athletes).forEach(function (card) {
					var ok = !b.dataset.club || card.dataset.club === b.dataset.club;
					card.hidden = !ok;
					if (ok) { n++; }
				});
				document.getElementById('rd-athlete-count').textContent = n;
			});
		});
	}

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
		function saveArea(v) { document.cookie = 'racedar_area=' + encodeURIComponent(v) + '; max-age=31536000; path=/; SameSite=Lax'; }
		function readArea() { var m = document.cookie.match(/(?:^|; )racedar_area=([^;]*)/); return m ? decodeURIComponent(m[1]) : ''; }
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

	/* ---------- Invitation form: race choice, nearby athletes, search and limit ---------- */
	var picker = document.querySelector('.rd-picker');
	if (picker) {
		var max = parseInt(picker.dataset.max, 10) || 10;
		var list = picker.querySelector('.rd-picker__list');
		var search = picker.querySelector('input[type=search]');
		var near = picker.querySelector('.rd-picker__near');
		var radius = document.getElementById('rd-iv-radius');
		var raceSel = document.getElementById('rd-iv-race');
		var townSel = document.getElementById('rd-nr-town');
		var newRace = document.getElementById('rd-newrace');
		var rows = Array.prototype.slice.call(list.querySelectorAll('label'));
		var countEl = picker.querySelector('.rd-picker__count span');
		var origin = null;

		function miles(a, b, c, d) {
			var R = 3959, toRad = Math.PI / 180;
			var dLat = (c - a) * toRad, dLng = (d - b) * toRad;
			var h = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(a * toRad) * Math.cos(c * toRad) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
			return 2 * R * Math.asin(Math.sqrt(h));
		}
		function originFrom(sel) {
			var o = sel && sel.options[sel.selectedIndex];
			return o && o.dataset.lat ? [parseFloat(o.dataset.lat), parseFloat(o.dataset.lng)] : null;
		}
		function render() {
			var q = search.value.trim().toLowerCase();
			var limit = origin ? parseInt(radius.value, 10) : 0;
			near.hidden = !origin;
			rows.forEach(function (r) {
				r._d = origin && r.dataset.lat ? miles(origin[0], origin[1], parseFloat(r.dataset.lat), parseFloat(r.dataset.lng)) : null;
				r.querySelector('.rd-picker__miles').textContent = r._d === null ? (origin ? ' · club location not known' : '') : ' · club about ' + Math.round(r._d) + ' miles away';
				var box = r.querySelector('input');
				var match = !q || r.dataset.search.indexOf(q) !== -1;
				// A search finds anyone, however far; otherwise keep to the distance chosen.
				var inRange = q || !limit || (r._d !== null && r._d <= limit);
				r.hidden = !box.checked && !(match && inRange);
			});
			if (origin) {
				rows.slice().sort(function (a, b) {
					return (a._d === null ? 1e9 : a._d) - (b._d === null ? 1e9 : b._d);
				}).forEach(function (r) { list.appendChild(r); });
			}
			update();
		}
		function update() {
			var n = rows.filter(function (r) { return r.querySelector('input').checked; }).length;
			countEl.textContent = n;
			rows.forEach(function (r) {
				var box = r.querySelector('input');
				box.disabled = !box.checked && n >= max;
			});
		}
		function raceChanged() {
			var isNew = raceSel.value === 'new';
			newRace.hidden = !isNew;
			document.getElementById('rd-nr-name').required = isNew;
			origin = isNew ? originFrom(townSel) : originFrom(raceSel);
			render();
		}
		raceSel.addEventListener('change', raceChanged);
		townSel.addEventListener('change', raceChanged);
		radius.addEventListener('change', render);
		search.addEventListener('input', render);
		list.addEventListener('change', update);
		raceChanged();
	}
})();
