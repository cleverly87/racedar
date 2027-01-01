/*
 * finalap search box: type a few letters, choose from a list fetched from the server.
 * Keyboard: up/down to move, Enter to choose, Escape to close. Screen readers get combobox roles.
 *
 *   finalapLookup(input, {
 *     source: function (q) { return Promise of [items] },
 *     label:  function (item) { return 'text shown in the box and list' },
 *     sub:    function (item) { return 'optional second line' },
 *     hidden: <input type=hidden>  (optional: gets value(item) when chosen, cleared when the box is emptied)
 *     value:  function (item) { return item.id },
 *     onPick: function (item or null) {},
 *     keep:   false to empty the box after choosing (for "add to a list" pickers),
 *     empty:  'No matches' text
 *   });
 */
(function () {
	'use strict';
	var uid = 0;

	window.finalapLookup = function (input, opts) {
		opts = opts || {};
		var label = opts.label || function (it) { return it.label; };
		var sub = opts.sub || function (it) { return it.sub; };
		var value = opts.value || function (it) { return it.id; };
		var list = document.createElement('ul');
		var items = [], active = -1, timer = null, seq = 0;
		var chosen = input.value; // text of the current choice, restored if the box is left half-typed

		if (!input.id) { input.id = 'rd-lookup-' + (++uid); }
		list.id = input.id + '-list';
		list.className = 'rd-lookup__list';
		list.setAttribute('role', 'listbox');
		list.hidden = true;
		input.parentNode.insertBefore(list, input.nextSibling);
		input.setAttribute('role', 'combobox');
		input.setAttribute('aria-autocomplete', 'list');
		input.setAttribute('aria-expanded', 'false');
		input.setAttribute('aria-controls', list.id);
		input.setAttribute('autocomplete', 'off');

		function close() {
			list.hidden = true;
			active = -1;
			input.setAttribute('aria-expanded', 'false');
			input.removeAttribute('aria-activedescendant');
		}
		function highlight(i) {
			var lis = list.querySelectorAll('[role=option]');
			active = i;
			Array.prototype.forEach.call(lis, function (li, n) { li.setAttribute('aria-selected', n === i ? 'true' : 'false'); });
			if (lis[i]) {
				input.setAttribute('aria-activedescendant', lis[i].id);
				lis[i].scrollIntoView({ block: 'nearest' });
			}
		}
		function show(results) {
			items = results;
			list.textContent = '';
			active = -1;
			if (!results.length) {
				var none = document.createElement('li');
				none.className = 'rd-lookup__none';
				none.textContent = opts.empty || 'No matches';
				list.appendChild(none);
			}
			results.forEach(function (it, i) {
				var li = document.createElement('li');
				li.id = list.id + '-' + i;
				li.setAttribute('role', 'option');
				li.setAttribute('aria-selected', 'false');
				li.appendChild(document.createTextNode(label(it)));
				var s = sub(it);
				if (s) {
					var small = document.createElement('small');
					small.textContent = s;
					li.appendChild(small);
				}
				// mousedown, not click: fires before the box loses focus.
				li.addEventListener('mousedown', function (e) { e.preventDefault(); pick(i); });
				list.appendChild(li);
			});
			list.hidden = false;
			input.setAttribute('aria-expanded', 'true');
		}
		function pick(i) {
			var it = items[i];
			if (!it) { return; }
			if (opts.hidden) { opts.hidden.value = value(it); }
			if (opts.keep === false) {
				input.value = '';
				chosen = '';
			} else {
				input.value = label(it);
				chosen = input.value;
			}
			close();
			if (opts.onPick) { opts.onPick(it); }
		}

		input.addEventListener('input', function () {
			var q = input.value.trim();
			clearTimeout(timer);
			if (q.length < 2) { close(); return; }
			timer = setTimeout(function () {
				var mine = ++seq;
				opts.source(q).then(function (results) {
					if (mine === seq && document.activeElement === input) { show(results || []); }
				}).catch(close);
			}, 200);
		});
		input.addEventListener('keydown', function (e) {
			if (list.hidden) { return; }
			if (e.key === 'ArrowDown') { e.preventDefault(); highlight(Math.min(items.length - 1, active + 1)); }
			else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(Math.max(0, active - 1)); }
			else if (e.key === 'Enter' && active >= 0) { e.preventDefault(); pick(active); }
			else if (e.key === 'Escape') { close(); }
		});
		input.addEventListener('blur', function () {
			setTimeout(close, 150);
			if (!opts.hidden) { return; }
			if (!input.value.trim()) {
				// Box emptied: remove the choice.
				if (opts.hidden.value) {
					opts.hidden.value = '';
					chosen = '';
					if (opts.onPick) { opts.onPick(null); }
				}
			} else if (opts.hidden.value && input.value !== chosen) {
				// Half-typed over an existing choice: put the choice back rather than lose it silently.
				input.value = chosen;
			}
		});
		return { close: close, input: input };
	};

	/* GET a finalap API URL as JSON. */
	window.finalapGet = function (url, headers) {
		return fetch(url, { headers: Object.assign({ 'Accept': 'application/json' }, headers || {}), credentials: 'same-origin' })
			.then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); });
	};
})();
