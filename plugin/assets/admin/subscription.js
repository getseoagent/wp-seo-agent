(function () {
	var cfg = window.seoAgentSub || {};

	// --- Cancel subscription (admin-ajax) ------------------------------------
	var cancelBtn = document.getElementById('seoagent-cancel-sub');
	if (cancelBtn) {
		cancelBtn.addEventListener('click', async function () {
			if (!confirm(cfg.confirmMsg)) return;
			cancelBtn.disabled = true;
			try {
				var res = await fetch(cfg.ajaxUrl, {
					method: 'POST',
					headers: { 'content-type': 'application/x-www-form-urlencoded' },
					body: new URLSearchParams({
						action: 'seoagent_cancel_subscription',
						_wpnonce: cfg.nonce,
					}).toString(),
					credentials: 'same-origin',
				});
				if (res.ok) {
					location.reload();
				} else {
					alert(cfg.failGenericMsg);
					cancelBtn.disabled = false;
				}
			} catch (e) {
				alert(cfg.failPrefixMsg + ' ' + e.message);
				cancelBtn.disabled = false;
			}
		});
	}

	// --- GSC actions (REST proxy) --------------------------------------------
	// select/recheck/disconnect POST to seoagent/v1/gsc/* then reload so the
	// server re-renders the freshly-derived connection state. Connect/Reconnect
	// are plain <a> links rendered server-side, so they need no JS here.
	function gscRequest(action, property) {
		var base = cfg.restUrl || '';
		var headers = { 'X-WP-Nonce': cfg.restNonce || '' };
		var url, opts;
		if (action === 'disconnect') {
			url = base + '/gsc/disconnect';
			opts = { method: 'POST', headers: headers, credentials: 'same-origin' };
		} else if (action === 'select') {
			url = base + '/gsc/select-property';
			headers['content-type'] = 'application/json';
			opts = { method: 'POST', headers: headers, credentials: 'same-origin', body: JSON.stringify({ property: property }) };
		} else { // recheck
			url = base + '/gsc/select-property';
			headers['content-type'] = 'application/json';
			opts = { method: 'POST', headers: headers, credentials: 'same-origin', body: '{}' };
		}
		return fetch(url, opts);
	}

	document.querySelectorAll('[data-gsc-action]').forEach(function (el) {
		el.addEventListener('click', async function () {
			var action = el.getAttribute('data-gsc-action');
			var property = el.getAttribute('data-gsc-property') || '';
			if (action === 'disconnect' && !confirm(cfg.gscDisconnectMsg)) return;
			el.disabled = true;
			try {
				var res = await gscRequest(action, property);
				if (res.ok) {
					location.reload();
				} else {
					alert(cfg.gscFailMsg);
					el.disabled = false;
				}
			} catch (e) {
				alert(cfg.gscFailMsg + ' ' + e.message);
				el.disabled = false;
			}
		});
	});
})();
