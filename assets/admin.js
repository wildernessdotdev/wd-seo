(function () {
	'use strict';

	function updateCounter(el) {
		const max = parseInt(el.getAttribute('data-wd-seo-count'), 10);
		if (!max) return;
		const len = el.value.length;
		const wrapper = el.closest('.wd-seo-field, td');
		if (!wrapper) return;
		const counter = wrapper.querySelector('.wd-seo-counter');
		if (!counter) return;
		counter.textContent = len > 0 ? len + ' / ' + max : '';
		counter.classList.toggle('is-over', len > max);
	}

	function updatePreview(el) {
		const kind = el.getAttribute('data-wd-seo-preview');
		if (!kind) return;
		const box = document.querySelector('.wd-seo-preview');
		if (!box) return;
		const target = box.querySelector(kind === 'title' ? '.wd-seo-preview-title' : '.wd-seo-preview-desc');
		if (!target) return;
		const fallback = box.getAttribute(kind === 'title' ? 'data-default-title' : 'data-default-desc') || '';
		target.textContent = el.value.trim() || fallback;
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('[data-wd-seo-count]').forEach(function (el) {
			updateCounter(el);
			el.addEventListener('input', function () {
				updateCounter(el);
				updatePreview(el);
			});
		});
	});
})();
