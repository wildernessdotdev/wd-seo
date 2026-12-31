(function () {
	'use strict';

	var cfg = window.wdSeoSpeed || {};
	if (!cfg.root) {
		return;
	}

	function setStatus(block, message, isError) {
		var el = block.querySelector('.wd-seo-speed-live-status');
		if (!el) {
			el = document.createElement('p');
			el.className = 'wd-seo-speed-live-status';
			el.setAttribute('role', 'status');
			el.setAttribute('aria-live', 'polite');
			var head = block.querySelector('.wd-seo-speed-head');
			if (head && head.parentNode) {
				head.parentNode.insertBefore(el, head.nextSibling);
			} else {
				block.appendChild(el);
			}
		}
		el.textContent = message || '';
		el.classList.toggle('is-error', !!isError);
		el.hidden = !message;
	}

	/**
	 * Call the WD SEO PageSpeed REST endpoint and classify handoff errors clearly.
	 */
	function request(path, options) {
		options = options || {};
		options.credentials = 'same-origin';
		options.headers = Object.assign({ 'X-WP-Nonce': cfg.nonce }, options.headers || {});
		return fetch(cfg.root + path, options)
			.catch(function (netErr) {
				throw new Error((cfg.i18n.networkError || 'Network error contacting WordPress REST API:') + ' ' + (netErr && netErr.message ? netErr.message : ''));
			})
			.then(function (res) {
				return res.text().then(function (text) {
					var body = null;
					try {
						body = text ? JSON.parse(text) : null;
					} catch (e) {
						throw new Error((cfg.i18n.parseError || 'Unexpected non-JSON response from server') + ' (HTTP ' + res.status + ').');
					}
					if (!res.ok) {
						if (res.status === 401 || res.status === 403) {
							throw new Error(
								(cfg.i18n.authError || 'Session expired or permission denied (REST nonce/auth). Reload the page and try again.') +
								(body && body.message ? ' (' + body.message + ')' : '')
							);
						}
						if (res.status === 404) {
							throw new Error(cfg.i18n.routeError || 'PageSpeed REST endpoint not found (HTTP 404). Check permalinks and REST API.');
						}
						throw new Error((body && body.message) || (cfg.i18n.failed + ' (HTTP ' + res.status + ')'));
					}
					return body;
				});
			});
	}

	function runStrategy(url, strategy) {
		return request('/run', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ url: url, strategy: strategy, sync: true })
		});
	}

	document.addEventListener('click', function (event) {
		var button = event.target.closest && event.target.closest('.wd-seo-speed-run');
		if (!button) {
			return;
		}
		var block = button.closest('.wd-seo-speed-url');
		if (!block) {
			return;
		}
		var url = block.getAttribute('data-wd-seo-speed-url');
		button.setAttribute('data-label', button.textContent);
		button.disabled = true;
		button.textContent = cfg.i18n.running;
		block.classList.add('is-pending');

		setStatus(block, cfg.i18n.runningMobile || 'Running Mobile PageSpeed check (may take up to 60s)…', false);

		runStrategy(url, 'mobile')
			.then(function () {
				setStatus(block, cfg.i18n.runningDesktop || 'Mobile done. Running Desktop PageSpeed check (may take up to 60s)…', false);
				return runStrategy(url, 'desktop');
			})
			.then(function () {
				setStatus(block, cfg.i18n.reloading || 'Done. Updating results…', false);
				window.location.reload();
			})
			.catch(function (err) {
				button.disabled = false;
				button.textContent = button.getAttribute('data-label');
				block.classList.remove('is-pending');
				setStatus(block, (err && err.message) || cfg.i18n.failed, true);
			});
	});
})();
