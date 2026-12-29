(function () {
	'use strict';

	var cfg = window.wdSeoAudit || {};
	if (!cfg.root) {
		return;
	}

	var root = document.querySelector('.wd-seo-index-panel');
	if (!root) {
		return;
	}

	var btn = root.querySelector('.wd-seo-index-rebuild');
	var bar = root.querySelector('.wd-seo-progress');
	var fill = root.querySelector('.wd-seo-progress-fill');
	var text = root.querySelector('.wd-seo-progress-text');
	var running = false;

	function request(path, method) {
		return fetch(cfg.root + path, {
			method: method || 'GET',
			credentials: 'same-origin',
			headers: {
				'X-WP-Nonce': cfg.nonce,
				'Content-Type': 'application/json'
			}
		}).then(function (res) {
			return res.json().then(function (body) {
				if (!res.ok) {
					throw new Error((body && body.message) || cfg.i18n.failed);
				}
				return body;
			});
		});
	}

	function formatNum(n) {
		try {
			return Number(n).toLocaleString();
		} catch (e) {
			return String(n);
		}
	}

	function renderState(state) {
		var total = Number(state.total || 0);
		var indexed = Math.min(Number(state.indexed || 0), total || Number(state.indexed || 0));
		var pct = total > 0 ? Math.min(100, Math.round((indexed / total) * 100)) : 100;

		if (bar) {
			bar.setAttribute('aria-valuemax', String(total));
			bar.setAttribute('aria-valuenow', String(indexed));
			bar.hidden = state.status !== 'running';
		}
		if (fill) {
			fill.style.width = pct + '%';
		}
		if (text) {
			if (state.status === 'running') {
				text.textContent = cfg.i18n.indexedOf
					.replace('%1$s', formatNum(indexed))
					.replace('%2$s', formatNum(total)) + ' (' + pct + '%)';
			} else if (state.status === 'complete') {
				text.textContent = cfg.i18n.complete.replace('%s', formatNum(total));
			}
		}
		if (btn) {
			btn.disabled = state.status === 'running';
			btn.textContent = state.status === 'running' ? cfg.i18n.rebuilding : cfg.i18n.rebuild;
		}
	}

	function stepBatch() {
		if (running) {
			return;
		}
		running = true;
		request('/batch', 'POST').then(function (state) {
			running = false;
			renderState(state);
			if (state.status === 'running') {
				window.setTimeout(stepBatch, 60);
			} else if (state.status === 'complete') {
				window.location.reload();
			}
		}).catch(function (err) {
			running = false;
			if (btn) {
				btn.disabled = false;
				btn.textContent = cfg.i18n.rebuild;
			}
			if (text) {
				text.textContent = err.message || cfg.i18n.failed;
			}
		});
	}

	if (btn) {
		btn.addEventListener('click', function () {
			btn.disabled = true;
			btn.textContent = cfg.i18n.rebuilding;
			request('/rebuild', 'POST').then(function (state) {
				renderState(state);
				if (state.status === 'running') {
					stepBatch();
				} else {
					window.location.reload();
				}
			}).catch(function (err) {
				btn.disabled = false;
				btn.textContent = cfg.i18n.rebuild;
				if (text) {
					text.textContent = err.message || cfg.i18n.failed;
				}
			});
		});
	}

	if (root.getAttribute('data-status') === 'running') {
		stepBatch();
	}
})();
