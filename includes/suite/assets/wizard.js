/* Mersal Suite: setup wizard. */
(function () {
	var CFG   = window.MERSAL_SUITE_WIZARD || {};
	var modal = document.querySelector('[data-msw-modal]');
	if (!modal) return;
	var body  = modal.querySelector('[data-msw-body]');

	function leave() { window.location.href = modal.getAttribute('data-msw-exit'); }

	// Which button was pressed decides the move, so it has to be read
	// before the form is serialised — a plain FormData does not include it.
	var pressed = null;
	modal.addEventListener('click', function (e) {
		var b = e.target.closest('button[name="move"]');
                if (b) pressed = b.value;
		if (e.target.closest('[data-msw-close]')) { e.preventDefault(); leave(); }
	});

	modal.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') leave();
	});

	modal.addEventListener('submit', function (e) {
		var form = e.target.closest('[data-msw-form]');
		if (!form) return;
		e.preventDefault();

		var data = new FormData(form);
		var move = (e.submitter && e.submitter.value) || pressed || 'next';
		data.set('move', move);
		data.set('action', 'mersal_suite_wizard_step');
		pressed = null;

		body.classList.add('is-busy');

		fetch(CFG.ajax, { method: 'POST', credentials: 'same-origin', body: data })
			.then(function (r) { return r.json(); })
			.then(function (j) {
				if (!j || !j.success) { throw new Error('bad response'); }
				if (j.data && j.data.redirect) { window.location.href = j.data.redirect; return; }
				body.innerHTML = j.data.html;
				body.classList.remove('is-busy');
				body.scrollTop = 0;
				// Keep the address bar honest so a refresh lands on the
				// step the admin is actually looking at.
				if (j.data.url && window.history && window.history.replaceState) {
					window.history.replaceState({}, '', j.data.url);
				}
				// Freshly-injected .mi spans still hold their icon NAME as
				// text; each plugin exposes the same swap under its own
				// global, so re-run whichever one is present.
				['MOTPicons', 'MNOTIFicons', 'MCAMPicons', 'MSMTPicons'].forEach(function (g) {
					if (window[g] && typeof window[g].swap === 'function') { window[g].swap(body); }
				});
				document.dispatchEvent(new CustomEvent('mersal-wizard-step', { detail: j.data }));
			})
			.catch(function () {
				// Fall back to the ordinary post rather than stranding them.
				body.classList.remove('is-busy');
				var hidden = document.createElement('input');
				hidden.type = 'hidden'; hidden.name = 'move'; hidden.value = move;
				form.appendChild(hidden);
				form.submit();
			});
	});
})();
