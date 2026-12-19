/* Mersal Campaign: Suite campaign screens. Reads window.MCAMP_SUITE. */
(function () {
	var CFG = window.MCAMP_SUITE || {};
	var root = document.querySelector('.mersal-suite-app');
	if (!root) return;
	var en = CFG.lang === 'en';
	var rtl = root.getAttribute('dir') === 'rtl';

	function post(action, data, cb) {
		var body = new URLSearchParams();
		body.append('action', action); body.append('nonce', CFG.nonce);
		for (var k in data) { if (Object.prototype.hasOwnProperty.call(data, k)) { var v = data[k]; if (Array.isArray(v)) { v.forEach(function (x) { body.append(k + '[]', x); }); } else { body.append(k, v); } } }
		fetch(CFG.ajax, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() })
			.then(function (r) { return r.json(); }).then(function (j) { cb && cb(j); }).catch(function () { cb && cb({ success: false }); });
	}
	function toast(msg, ok) {
		var t = document.createElement('div'); t.textContent = msg;
		t.style.cssText = 'position:fixed; inset-inline:0; bottom:30px; z-index:99999; margin:0 auto; width:max-content; max-width:90%; background:' + (ok === false ? 'var(--danger)' : 'var(--fg-1)') + '; color:#fff; padding:10px 18px; border-radius:99px; font-size:13px; font-weight:700; box-shadow:0 10px 30px rgba(0,0,0,.25); font-family:Cairo,Inter,sans-serif;';
		document.body.appendChild(t); setTimeout(function () { t.style.transition = 'opacity .3s'; t.style.opacity = '0'; setTimeout(function () { t.remove(); }, 300); }, 1900);
	}

	var wiz = root.querySelector('[data-cm-wizard]');
	if (!wiz) return;

	// audience -> campaign fields
	function audFields(aud) {
		switch (aud) {
			case 'phone': return { only_with_phone: 1 };
			case 'vip': return { woo_min_spent: 5000 };
			case 'subscribers': return { 'target_roles': ['subscriber'] };
			default: return { 'target_roles': ['customer', 'subscriber', 'administrator'] };
		}
	}
	var state = { step: 1, aud: 'all', audName: '', ch: 'whatsapp', when: 'now' };
	// init audName from first card
	var firstAud = wiz.querySelector('[data-cm-aud]'); if (firstAud) state.audName = firstAud.querySelector('b').textContent;

	function calc(aud, cb) {
		post('mcamp_calc_recipients', audFields(aud), function (j) { cb(j && j.success ? (j.data.count || 0) : 0); });
	}
	// per-card counts
	wiz.querySelectorAll('[data-cm-aud]').forEach(function (card) {
		var aud = card.getAttribute('data-cm-aud');
		calc(aud, function (n) { var el = wiz.querySelector('[data-cm-audcount="' + aud + '"]'); if (el) el.textContent = n; });
		card.addEventListener('click', function () {
			state.aud = aud; state.audName = card.querySelector('b').textContent;
			wiz.querySelectorAll('[data-cm-aud]').forEach(function (o) {
				var sel = o === card;
				o.style.border = '1.5px solid ' + (sel ? 'var(--accent)' : 'var(--border)');
				o.style.background = sel ? 'var(--accent-soft)' : 'var(--surface)';
				o.querySelector('[data-cm-audcheck]').style.display = sel ? 'flex' : 'none';
			});
		});
	});
	// channel
	wiz.querySelectorAll('[data-cm-ch]').forEach(function (b) {
		b.addEventListener('click', function () {
			state.ch = b.getAttribute('data-cm-ch');
			wiz.querySelectorAll('[data-cm-ch]').forEach(function (o) {
				var sel = o === b;
				o.style.border = '1.5px solid ' + (sel ? 'var(--accent)' : 'var(--border)');
				o.style.background = sel ? 'var(--accent)' : 'var(--surface-3)';
				o.style.color = sel ? '#fff' : 'var(--fg-2)';
			});
		});
	});
	// message vars
	var msg = wiz.querySelector('[data-cm-message]');
	wiz.querySelectorAll('[data-cm-var]').forEach(function (v) {
		v.addEventListener('click', function () {
			if (!msg) return; var t = v.getAttribute('data-cm-var'); var s = msg.selectionStart || msg.value.length;
			msg.value = msg.value.slice(0, s) + t + msg.value.slice(msg.selectionEnd || s); msg.focus();
		});
	});
	// when
	wiz.querySelectorAll('[data-cm-when]').forEach(function (c) {
		c.addEventListener('click', function () {
			state.when = c.getAttribute('data-cm-when');
			wiz.querySelectorAll('[data-cm-when]').forEach(function (o) {
				var sel = o === c;
				o.style.border = '1.5px solid ' + (sel ? 'var(--accent)' : 'var(--border)');
				o.style.background = sel ? 'var(--accent-soft)' : 'var(--surface)';
			});
			var f = wiz.querySelector('[data-cm-schedfields]');
			if (f) f.style.display = state.when === 'schedule' ? 'grid' : 'none';
		});
	});

	function showStep(n) {
		state.step = n;
		for (var i = 1; i <= 4; i++) {
			var st = wiz.querySelector('[data-cm-step="' + i + '"]'); if (st) st.style.display = (i === n) ? 'block' : 'none';
			var dot = wiz.querySelector('[data-cm-stepdot="' + i + '"]');
			if (dot) {
				var circle = dot.querySelector('[data-cm-circle]'); var lbl = dot.querySelector('[data-cm-steplabel]');
				var on = i <= n;
				if (circle) { circle.style.background = on ? 'var(--accent)' : 'var(--surface-3)'; circle.style.color = on ? '#fff' : 'var(--fg-3)'; circle.style.border = '2px solid ' + (on ? 'var(--accent)' : 'var(--border-strong)'); }
				if (lbl) lbl.style.color = on ? 'var(--fg-1)' : 'var(--fg-3)';
			}
		}
		var back = wiz.querySelector('[data-cm-back]'); if (back) back.style.visibility = n === 1 ? 'hidden' : 'visible';
		var next = wiz.querySelector('[data-cm-next]');
		if (next) next.textContent = n === 4 ? (en ? 'Launch campaign 🚀' : 'إطلاق الحملة 🚀') : (en ? 'Next' : 'التالي');
		if (n === 4) { fillReview(); }
	}
	function fillReview() {
		var ra = wiz.querySelector('[data-cm-rev-aud]'); if (ra) ra.textContent = state.audName;
		var rm = wiz.querySelector('[data-cm-rev-meta]'); if (rm) rm.textContent = (state.ch.toUpperCase()) + ' · ' + (state.when === 'now' ? (en ? 'Send now' : 'إرسال فوري') : (en ? 'Scheduled' : 'مجدولة'));
		var rmsg = wiz.querySelector('[data-cm-rev-msg]'); if (rmsg && msg) rmsg.textContent = msg.value;
		var reach = wiz.querySelector('[data-cm-rev-reach]');
		if (reach) { calc(state.aud, function (n) { reach.textContent = n + (en ? ' recipients' : ' مستلم'); }); }
	}

	wiz.querySelector('[data-cm-back]').addEventListener('click', function () { if (state.step > 1) showStep(state.step - 1); });
	wiz.querySelector('[data-cm-next]').addEventListener('click', function () {
		if (state.step < 4) { showStep(state.step + 1); return; }
		launch();
	});

	function launch() {
		var fields = Object.assign({
			name: (en ? 'Campaign ' : 'حملة ') + new Date().toLocaleDateString(),
			channel: state.ch,
			message: msg ? msg.value : '',
			save_draft: 0
		}, audFields(state.aud));
		if (state.when === 'schedule') {
			var d = wiz.querySelector('[data-cm-date]'), t = wiz.querySelector('[data-cm-time]');
			if (d && d.value) fields.start_at = d.value + ' ' + ((t && t.value) ? t.value : '09:00');
		}
		var btn = wiz.querySelector('[data-cm-next]'); btn.disabled = true;
		post('mcamp_save_campaign', fields, function (j) {
			btn.disabled = false;
			if (j && j.success) {
				toast(en ? 'Campaign launched 🚀' : 'تم إطلاق الحملة 🚀');
				setTimeout(function () { location.href = (window.location.href.split('&route=')[0]) + '&route=cm.dash'; }, 900);
			} else {
				toast((j && j.data && j.data.message) || (en ? 'Could not launch' : 'تعذّر الإطلاق'), false);
			}
		});
	}
	showStep(1);
})();
