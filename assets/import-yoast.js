(function () {
	'use strict';

	var cfg = window.wdSeoImportYoast || {};
	var root = document.querySelector('.wd-seo-import-yoast');
	if (!root || !cfg.root) {
		return;
	}

	var previewBtn = root.querySelector('.wd-seo-import-preview');
	var importBtn = root.querySelector('.wd-seo-import-run');
	var overwrite = root.querySelector('.wd-seo-import-overwrite');
	var results = root.querySelector('.wd-seo-import-results');
	var progressWrap = root.querySelector('.wd-seo-import-progress');
	var bar = root.querySelector('.wd-seo-progress');
	var fill = root.querySelector('.wd-seo-progress-fill');
	var text = root.querySelector('.wd-seo-progress-text');
	var i18n = cfg.i18n || {};

	function request(path, options) {
		options = options || {};
		return fetch(cfg.root + path, {
			method: options.method || 'GET',
			credentials: 'same-origin',
			headers: {
				'X-WP-Nonce': cfg.nonce,
				'Content-Type': 'application/json'
			},
			body: options.body ? JSON.stringify(options.body) : undefined
		}).then(function (res) {
			return res.json().then(function (body) {
				if (!res.ok) {
					throw new Error((body && body.message) || i18n.failed);
				}
				return body;
			});
		});
	}

	function el(tag, value) {
		var node = document.createElement(tag);
		if (value !== undefined) {
			node.textContent = value;
		}
		return node;
	}

	function list(title, items) {
		if (!items || !items.length) {
			return null;
		}
		var wrap = el('div');
		wrap.appendChild(el('h4', title));
		var ul = el('ul', undefined);
		ul.className = 'ul-disc';
		items.forEach(function (item) {
			ul.appendChild(el('li', item));
		});
		wrap.appendChild(ul);
		return wrap;
	}

	function showPreview(data) {
		results.textContent = '';
		var table = el('table');
		table.className = 'widefat striped wd-seo-import-table';
		var rows = [
			[i18n.posts, data.posts, data.post_fields, data.post_skipped],
			[i18n.terms, data.terms, data.term_fields, data.term_skipped],
			[i18n.site, '', data.site_fields, data.site_skipped]
		];
		var thead = el('thead');
		var hr = el('tr');
		[i18n.item, i18n.found, i18n.toImport, i18n.skipped].forEach(function (h) {
			hr.appendChild(el('th', h));
		});
		thead.appendChild(hr);
		table.appendChild(thead);
		var tbody = el('tbody');
		rows.forEach(function (row) {
			var tr = el('tr');
			row.forEach(function (cell) {
				tr.appendChild(el('td', String(cell)));
			});
			tbody.appendChild(tr);
		});
		table.appendChild(tbody);
		results.appendChild(table);
		var bad = list(i18n.unconvertible, data.unconvertible);
		var unmapped = list(i18n.unmapped, data.unmapped);
		if (bad) {
			results.appendChild(bad);
		}
		if (unmapped) {
			results.appendChild(unmapped);
		}
		if (!bad && !unmapped) {
			results.appendChild(el('p', i18n.nothingFlagged));
		}
		results.hidden = false;
	}

	function setProgress(done, total, label) {
		var pct = total ? Math.min(100, Math.round((done / total) * 100)) : 0;
		fill.style.width = pct + '%';
		bar.setAttribute('aria-valuenow', String(pct));
		text.textContent = label || (pct + '%');
	}

	previewBtn.addEventListener('click', function () {
		previewBtn.disabled = true;
		request('/preview').then(showPreview).catch(function (err) {
			results.textContent = err.message;
			results.hidden = false;
		}).then(function () {
			previewBtn.disabled = false;
		});
	});

	importBtn.addEventListener('click', function () {
		importBtn.disabled = true;
		previewBtn.disabled = true;
		progressWrap.hidden = false;
		var total = 0;
		var done = 0;
		var imported = 0;
		var skipped = 0;
		var notes = [];
		var state = { phase: 'site', offset: 0 };
		var over = !!(overwrite && overwrite.checked);

		function step() {
			return request('/batch', {
				method: 'POST',
				body: { phase: state.phase, offset: state.offset, overwrite: over }
			}).then(function (body) {
				done += body.done_steps || 0;
				imported += body.imported || 0;
				skipped += body.skipped || 0;
				notes = notes.concat(body.notes || []);
				setProgress(done, total);
				if (body.finished) {
					return body;
				}
				state = { phase: body.phase, offset: body.offset };
				return step();
			});
		}

		request('/preview').then(function (preview) {
			total = preview.total_steps || 1;
			setProgress(0, total);
			return step();
		}).then(function () {
			setProgress(total, total, i18n.done.replace('%1$s', String(imported)).replace('%2$s', String(skipped)));
			if (notes.length) {
				results.appendChild(list(i18n.unconvertible, notes));
				results.hidden = false;
			}
		}).catch(function (err) {
			text.textContent = err.message || i18n.failed;
		}).then(function () {
			importBtn.disabled = false;
			previewBtn.disabled = false;
		});
	});
})();
