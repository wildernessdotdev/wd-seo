(function () {
	'use strict';

	var cfg = window.wdSeoSpeed || {};
	if (!cfg.root) {
		return;
	}

	function request(path, options) {
		options = options || {};
		options.credentials = 'same-origin';
		options.headers = Object.assign({ 'X-WP-Nonce': cfg.nonce }, options.headers || {});
		return fetch(cfg.root + path, options).then(function (res) {
			return res.json().then(function (body) {
				if (!res.ok) {
					throw new Error((body && body.message) || cfg.i18n.failed);
				}
				return body;
			});
		});
	}

	function pending(row) {
		return row && row.pending && (row.pending.mobile || row.pending.desktop);
	}

	function poll(block, button, tries) {
		var url = block.getAttribute('data-wd-seo-speed-url');
		request('/status?url=' + encodeURIComponent(url)).then(function (status) {
			var row = status.results && status.results[0];
			if (pending(row) && tries < 40) {
				window.setTimeout(function () {
					poll(block, button, tries + 1);
				}, 4000);
				return;
			}
			window.location.reload();
		}).catch(function () {
			button.disabled = false;
			button.textContent = button.getAttribute('data-label') || button.textContent;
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
		request('/run', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ url: url, strategy: 'both' })
		}).then(function () {
			poll(block, button, 0);
		}).catch(function (err) {
			button.disabled = false;
			button.textContent = button.getAttribute('data-label');
			block.classList.remove('is-pending');
			window.alert(err.message || cfg.i18n.failed);
		});
	});
})();
