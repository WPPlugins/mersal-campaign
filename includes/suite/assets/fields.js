/* Mersal Suite: shared list/field editors. */
(function () {
	if (window.__mersalSuiteFields) return;
	window.__mersalSuiteFields = true;

	var LAST = null; // last textarea touched, so a chip knows where to insert

	function box(list) { return list.querySelector('[data-ms-rows-box]'); }
	function rows(list) { return Array.prototype.slice.call(list.querySelectorAll('[data-ms-row]')); }

	function label(list, i) {
		var tpl = list.getAttribute('data-ms-nth') || '';
		return tpl ? tpl.replace('%d', i + 1) : '';
	}

	function sync(list) {
		var rs = rows(list);
		var pinOffset = parseInt(list.getAttribute('data-ms-pin-offset') || '0', 10);

		rs.forEach(function (row, i) {
			var n = row.querySelector('[data-ms-n]');
			if (n) {
				// Keep whatever wording the server used for "Wording N";
				// only the number changes as rows move.
				n.textContent = n.textContent.replace(/\d+/, String(i + 1));
			}
			var pin = row.querySelector('[data-ms-pin-wrap] input');
			if (pin) pin.value = String(pinOffset + i);

			var up = row.querySelector('[data-ms-up]');
			var dn = row.querySelector('[data-ms-down]');
			if (up) up.disabled = (i === 0);
			if (dn) dn.disabled = (i === rs.length - 1);
		});

		var count = list.querySelector('[data-ms-count]');
		if (count) count.textContent = count.textContent.replace(/\d+/, String(rs.length));

		var empty = list.querySelector('[data-ms-empty]');
		if (empty) empty.hidden = rs.length > 0;

		var max = parseInt(list.getAttribute('data-ms-max') || '20', 10);
		var add = list.querySelector('[data-ms-add]');
		if (add) add.disabled = rs.length >= max;
	}

	function makeRow(list, value) {
		var tpl = rows(list)[0];
		var row;
		if (tpl) {
			row = tpl.cloneNode(true);
		} else {
			// The list was emptied, so there is no row to copy: rebuild the
			// minimum shape from what the container already knows.
			row = document.createElement('div');
			row.setAttribute('data-ms-row', '');
			row.className = 'ms-row';
			row.innerHTML =
				'<div class="ms-row-top"><span class="ms-row-n" data-ms-n>1</span>' +
				'<div class="ms-row-tools">' +
				'<button type="button" class="ms-icon" data-ms-up><span class="mi msym">arrow_upward</span></button>' +
				'<button type="button" class="ms-icon" data-ms-down><span class="mi msym">arrow_downward</span></button>' +
				'<button type="button" class="ms-icon danger" data-ms-del><span class="mi msym">delete</span></button>' +
				'</div></div>' +
				'<textarea class="ms-row-ta" rows="' + (list.getAttribute('data-ms-rows') || 3) + '" name="' +
				list.getAttribute('data-ms-name') + '[]"></textarea>';
		}
		var ta = row.querySelector('textarea');
		if (ta) ta.value = value || '';
		var pin = row.querySelector('[data-ms-pin-wrap] input');
		if (pin) pin.checked = false;
		return row;
	}

	document.addEventListener('click', function (e) {
		var t = e.target;

		var add = t.closest && t.closest('[data-ms-add]');
		if (add) {
			var l = add.closest('[data-ms-list]');
			var r = makeRow(l, '');
			box(l).appendChild(r);
			sync(l);
			var ta = r.querySelector('textarea');
			if (ta) ta.focus();
			return;
		}

		var del = t.closest && t.closest('[data-ms-del]');
		if (del) {
			var l2 = del.closest('[data-ms-list]');
			var row = del.closest('[data-ms-row]');
			if (row) row.remove();
			sync(l2);
			return;
		}

		var up = t.closest && t.closest('[data-ms-up]');
		if (up && !up.disabled) {
			var l3 = up.closest('[data-ms-list]');
			var r3 = up.closest('[data-ms-row]');
			if (r3 && r3.previousElementSibling) r3.parentNode.insertBefore(r3, r3.previousElementSibling);
			sync(l3);
			return;
		}

		var dn = t.closest && t.closest('[data-ms-down]');
		if (dn && !dn.disabled) {
			var l4 = dn.closest('[data-ms-list]');
			var r4 = dn.closest('[data-ms-row]');
			if (r4 && r4.nextElementSibling) r4.parentNode.insertBefore(r4.nextElementSibling, r4);
			sync(l4);
			return;
		}

		var rst = t.closest && t.closest('[data-ms-restore]');
		if (rst) {
			var l5 = rst.closest('[data-ms-list]');
			var defs = [];
			try { defs = JSON.parse(rst.getAttribute('data-ms-defaults') || '[]'); } catch (err) { defs = []; }
			if (!defs.length) return;
			if (!window.confirm(l5.getAttribute('data-ms-confirm') || 'Replace every wording with the ready-made set?')) return;
			var b = box(l5);
			// Build the new rows from a surviving template before emptying,
			// or cloneNode has nothing to copy the markup from.
			var built = defs.map(function (v) { return makeRow(l5, v); });
			b.innerHTML = '';
			built.forEach(function (r) { b.appendChild(r); });
			sync(l5);
			return;
		}

		var chip = t.closest && t.closest('[data-ms-chip]');
		if (chip) {
			var code = chip.getAttribute('data-ms-chip');
			var target = LAST && LAST.closest('[data-ms-list]') === chip.closest('[data-ms-list]')
				? LAST
				: chip.closest('[data-ms-list]').querySelector('textarea');
			if (!target) return;
			var start = target.selectionStart || 0;
			var end = target.selectionEnd || 0;
			target.value = target.value.slice(0, start) + code + target.value.slice(end);
			target.focus();
			target.selectionStart = target.selectionEnd = start + code.length;
			return;
		}
	});

	document.addEventListener('focusin', function (e) {
		if (e.target && e.target.matches && e.target.matches('.ms-row-ta')) LAST = e.target;
	});

	document.querySelectorAll('[data-ms-list]').forEach(sync);
})();
