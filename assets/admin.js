(function () {
	'use strict';

	var cfg = window.wdSeoTokens || {};
	var TOKEN_RE = /%%([a-z0-9_]+)%%/gi;

	/* ---------- Existing counters and SERP preview ---------- */

	function updateCounter(el) {
		var max = parseInt(el.getAttribute('data-wd-seo-count'), 10);
		if (!max) return;
		var wrapper = el.closest('.wd-seo-field, td');
		if (!wrapper) return;
		var counter = wrapper.querySelector('.wd-seo-counter');
		if (!counter) return;
		var len = el.value.length;
		counter.textContent = len > 0 ? len + ' / ' + max : '';
		counter.classList.toggle('is-over', len > max);
	}

	function updatePreview(el) {
		var kind = el.getAttribute('data-wd-seo-preview');
		if (!kind) return;
		var box = document.querySelector('.wd-seo-preview');
		if (!box) return;
		var target = box.querySelector(kind === 'title' ? '.wd-seo-preview-title' : '.wd-seo-preview-desc');
		if (!target) return;
		var fallback = box.getAttribute(kind === 'title' ? 'data-default-title' : 'data-default-desc') || '';
		var value = el.value.trim();
		if (kind === 'title' && value) {
			value = renderTemplate(value, el.wdSeoSample || {});
		}
		target.textContent = value || fallback;
	}

	/* ---------- Template helpers ---------- */

	function tokenLabel(name) {
		if (name === 'sep') {
			return cfg.separator || '-';
		}
		return (cfg.labels && cfg.labels[name]) || name;
	}

	function tokenName(name) {
		return (cfg.names && cfg.names[name]) || name;
	}

	// Split a template into text and token parts.
	function parseTemplate(value) {
		var parts = [];
		var last = 0;
		var m;
		TOKEN_RE.lastIndex = 0;
		while ((m = TOKEN_RE.exec(value)) !== null) {
			if (m.index > last) {
				parts.push({ type: 'text', value: value.slice(last, m.index) });
			}
			parts.push({ type: 'token', value: m[1].toLowerCase() });
			last = m.index + m[0].length;
		}
		if (last < value.length) {
			parts.push({ type: 'text', value: value.slice(last) });
		}
		return parts;
	}

	// Collapse whitespace and trim, keeping tokens intact.
	function normalizeTemplate(value) {
		return value.replace(/\s+/g, ' ').replace(/%%([a-z0-9_]+)%%(?=%%)/gi, '%%$1%% ').trim();
	}

	function renderTemplate(value, sample) {
		var vars = {
			sitename: cfg.sitename || '',
			tagline: cfg.tagline || '',
			sep: cfg.separator || '-',
			title: sample.title || cfg.sampleTitle || '',
			term: sample.term || cfg.sampleTerm || ''
		};
		var out = value.replace(TOKEN_RE, function (all, name) {
			name = name.toLowerCase();
			return Object.prototype.hasOwnProperty.call(vars, name) ? vars[name] : all;
		});
		return normalizeTemplate(out);
	}

	/* ---------- Token field component ---------- */

	function TokenField(input) {
		this.input = input;
		this.tokens = (input.getAttribute('data-wd-seo-tokens') || '').split(',').filter(Boolean);
		this.sample = {};
		try {
			this.sample = JSON.parse(input.getAttribute('data-wd-seo-sample') || '{}');
		} catch (e) {
			this.sample = {};
		}
		input.wdSeoSample = this.sample;
		this.savedRange = null;
		this.movingChip = null;
		this.dragDroppedOutside = false;
		this.build();
		this.editor.wdSeoField = this;
		this.render(this.input.value);
		this.bind();
	}

	TokenField.prototype.build = function () {
		var input = this.input;
		var wrap = document.createElement('div');
		wrap.className = 'wd-seo-token-wrap';

		var editor = document.createElement('div');
		editor.className = 'wd-seo-token-editor';
		editor.setAttribute('contenteditable', 'true');
		editor.setAttribute('role', 'textbox');
		editor.setAttribute('aria-multiline', 'false');
		editor.setAttribute('spellcheck', 'false');
		editor.setAttribute('aria-label', input.getAttribute('data-wd-seo-label') || cfg.i18n.field);
		if (input.id) {
			editor.id = input.id + '-editor';
			var label = document.querySelector('label[for="' + input.id + '"]');
			if (label) {
				label.setAttribute('for', editor.id);
			}
		}
		if (input.placeholder) {
			editor.setAttribute('data-placeholder', input.placeholder);
		}

		var palette = document.createElement('div');
		palette.className = 'wd-seo-token-palette';
		palette.setAttribute('role', 'group');
		palette.setAttribute('aria-label', cfg.i18n.available);
		var hint = document.createElement('span');
		hint.className = 'wd-seo-token-palette-label';
		hint.textContent = cfg.i18n.insert;
		palette.appendChild(hint);

		this.tokens.forEach(function (name) {
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'wd-seo-token-chip wd-seo-token-chip--palette' + (name === 'sep' ? ' wd-seo-token-chip--sep' : '');
			btn.setAttribute('draggable', 'true');
			btn.setAttribute('data-token', name);
			btn.setAttribute('aria-label', cfg.i18n.insertToken.replace('%s', tokenName(name)));
			btn.textContent = tokenLabel(name);
			btn.title = '%%' + name + '%%';
			palette.appendChild(btn);
		});

		var preview = null;
		var metabox = input.closest('.wd-seo-metabox');
		// The search preview at the top of the meta box already shows the rendered title.
		if (!(metabox && metabox.querySelector('.wd-seo-preview'))) {
			preview = document.createElement('p');
			preview.className = 'wd-seo-token-preview';
			preview.setAttribute('aria-live', 'polite');
		}

		input.parentNode.insertBefore(wrap, input);
		wrap.appendChild(editor);
		wrap.appendChild(palette);
		if (preview) {
			wrap.appendChild(preview);
		}
		if (input.hasAttribute('aria-describedby')) {
			editor.setAttribute('aria-describedby', input.getAttribute('aria-describedby'));
		}

		// Keep the original input as the submitted value, hidden from view and tab order.
		input.classList.add('wd-seo-token-source');
		input.setAttribute('tabindex', '-1');
		input.setAttribute('aria-hidden', 'true');
		wrap.appendChild(input);

		this.wrap = wrap;
		this.editor = editor;
		this.palette = palette;
		this.preview = preview;
	};

	TokenField.prototype.makeChip = function (name) {
		var chip = document.createElement('span');
		chip.className = 'wd-seo-token-chip wd-seo-token-chip--inline' + (name === 'sep' ? ' wd-seo-token-chip--sep' : '');
		chip.setAttribute('contenteditable', 'false');
		chip.setAttribute('draggable', 'true');
		chip.setAttribute('tabindex', '0');
		chip.setAttribute('role', 'group');
		chip.setAttribute('data-token', name);
		chip.setAttribute('aria-label', cfg.i18n.tokenChip.replace('%s', tokenName(name)));
		chip.setAttribute('title', cfg.i18n.removeHint);
		chip.appendChild(document.createTextNode(tokenLabel(name)));

		var remove = document.createElement('button');
		remove.type = 'button';
		remove.className = 'wd-seo-token-remove';
		remove.setAttribute('draggable', 'false');
		remove.setAttribute('aria-label', (cfg.i18n.removeToken || 'Remove %s token').replace('%s', tokenName(name)));
		remove.textContent = '×';
		chip.appendChild(remove);
		return chip;
	};

	// Render a template string into the editor as text and chips.
	TokenField.prototype.render = function (value) {
		var editor = this.editor;
		editor.textContent = '';
		parseTemplate(normalizeTemplate(value)).forEach(function (part) {
			if (part.type === 'token') {
				editor.appendChild(this.makeChip(part.value));
			} else if (part.value !== '') {
				editor.appendChild(document.createTextNode(part.value));
			}
		}, this);
		this.sync(false);
	};

	// Serialize editor contents back to the %%token%% string.
	TokenField.prototype.serialize = function () {
		var out = '';
		this.editor.childNodes.forEach(function (node) {
			if (node.nodeType === Node.TEXT_NODE) {
				out += node.nodeValue.replace(/\u00a0/g, ' ');
			} else if (node.nodeType === Node.ELEMENT_NODE) {
				if (node.hasAttribute('data-token') && node.classList.contains('wd-seo-token-chip--inline')) {
					out += '%%' + node.getAttribute('data-token') + '%%';
				} else if (node.tagName === 'BR') {
					out += ' ';
				} else {
					out += (node.textContent || '').replace(/\u00a0/g, ' ');
				}
			}
		});
		return out;
	};

	TokenField.prototype.sync = function (normalize) {
		var value = this.serialize();
		if (normalize) {
			value = normalizeTemplate(value);
		}
		if (this.input.value !== value) {
			this.input.value = value;
		}
		this.editor.classList.toggle('is-empty', normalizeTemplate(value) === '');
		this.updatePreviewLine(value);
		updateCounter(this.input);
		updatePreview(this.input);
	};

	TokenField.prototype.updatePreviewLine = function (value) {
		if (!this.preview) {
			return;
		}
		var rendered = renderTemplate(normalizeTemplate(value), this.sample);
		this.preview.textContent = '';
		var label = document.createElement('span');
		label.className = 'wd-seo-token-preview-label';
		label.textContent = cfg.i18n.preview + ' ';
		var text = document.createElement('span');
		text.className = 'wd-seo-token-preview-value';
		if (rendered === '') {
			text.textContent = this.input.getAttribute('data-wd-seo-empty-preview') || cfg.i18n.emptyPreview;
			text.classList.add('is-empty');
		} else {
			text.textContent = rendered;
		}
		this.preview.appendChild(label);
		this.preview.appendChild(text);
	};

	// Normalize the DOM on blur: collapse spaces, trim edges, merge text nodes.
	TokenField.prototype.tidy = function () {
		var value = normalizeTemplate(this.serialize());
		var before = this.serialize();
		if (value !== before || this.hasStrayNodes()) {
			var caretAtEnd = true;
			this.render(value);
			if (document.activeElement === this.editor && caretAtEnd) {
				this.placeCaretAtEnd();
			}
		} else {
			this.sync(true);
		}
	};

	TokenField.prototype.hasStrayNodes = function () {
		var stray = false;
		this.editor.childNodes.forEach(function (node) {
			if (node.nodeType === Node.ELEMENT_NODE && !(node.classList && node.classList.contains('wd-seo-token-chip--inline'))) {
				stray = true;
			}
		});
		return stray;
	};

	TokenField.prototype.placeCaretAtEnd = function () {
		var range = document.createRange();
		range.selectNodeContents(this.editor);
		range.collapse(false);
		var sel = window.getSelection();
		sel.removeAllRanges();
		sel.addRange(range);
		this.savedRange = range.cloneRange();
	};

	TokenField.prototype.saveSelection = function () {
		var sel = window.getSelection();
		if (sel.rangeCount && this.editor.contains(sel.getRangeAt(0).startContainer)) {
			this.savedRange = sel.getRangeAt(0).cloneRange();
		}
	};

	TokenField.prototype.currentRange = function () {
		if (this.savedRange && this.editor.contains(this.savedRange.startContainer)) {
			return this.savedRange.cloneRange();
		}
		var range = document.createRange();
		range.selectNodeContents(this.editor);
		range.collapse(false);
		return range;
	};

	// Insert a token chip at the caret (or at a given range for drops).
	TokenField.prototype.insertToken = function (name, range) {
		range = range || this.currentRange();
		if (!this.editor.contains(range.startContainer)) {
			range = document.createRange();
			range.selectNodeContents(this.editor);
			range.collapse(false);
		}
		range.deleteContents();

		var chip = this.makeChip(name);
		var frag = document.createDocumentFragment();
		var before = this.charBefore(range);
		var after = this.charAfter(range);
		if (before !== null && !/\s/.test(before)) {
			frag.appendChild(document.createTextNode(' '));
		}
		frag.appendChild(chip);
		var trailingSpace = null;
		if (after === null || !/\s/.test(after)) {
			trailingSpace = document.createTextNode(' ');
			frag.appendChild(trailingSpace);
		}
		range.insertNode(frag);

		// Put the caret after the chip (after the trailing space when added).
		var caret = document.createRange();
		if (trailingSpace) {
			caret.setStart(trailingSpace, 1);
		} else if (after !== null && range.startContainer === this.editor) {
			caret.setStart(this.editor, Array.prototype.indexOf.call(this.editor.childNodes, chip) + 1);
		} else {
			caret.setStartAfter(chip);
		}
		caret.collapse(true);
		this.editor.focus();
		var sel = window.getSelection();
		sel.removeAllRanges();
		sel.addRange(caret);
		this.savedRange = caret.cloneRange();
		this.sync(false);
	};

	TokenField.prototype.charBefore = function (range) {
		var node = range.startContainer;
		var offset = range.startOffset;
		if (node.nodeType === Node.TEXT_NODE) {
			if (offset > 0) return node.nodeValue.charAt(offset - 1);
			node = node.previousSibling;
		} else {
			node = offset > 0 ? node.childNodes[offset - 1] : null;
		}
		if (!node) return null;
		if (node.nodeType === Node.TEXT_NODE) {
			return node.nodeValue.slice(-1) || null;
		}
		return '%%';
	};

	TokenField.prototype.charAfter = function (range) {
		var node = range.startContainer;
		var offset = range.startOffset;
		if (node.nodeType === Node.TEXT_NODE) {
			if (offset < node.nodeValue.length) return node.nodeValue.charAt(offset);
			node = node.nextSibling;
		} else {
			node = node.childNodes[offset] || null;
		}
		if (!node) return null;
		if (node.nodeType === Node.TEXT_NODE) {
			return node.nodeValue.charAt(0) || null;
		}
		return '%%';
	};


	// Place the caret immediately before (dir=-1) or after (dir=1) a chip and focus the editor.
	TokenField.prototype.caretBesideChip = function (chip, dir) {
		var range = document.createRange();
		if (dir < 0) {
			range.setStartBefore(chip);
		} else {
			range.setStartAfter(chip);
		}
		range.collapse(true);
		this.editor.focus();
		var sel = window.getSelection();
		sel.removeAllRanges();
		sel.addRange(range);
		this.savedRange = range.cloneRange();
	};

	// Chip separated from the caret only by whitespace, so one Backspace/Delete removes the whole chip.
	TokenField.prototype.chipAcrossSpace = function (dir) {
		var sel = window.getSelection();
		if (!sel.rangeCount) return null;
		var range = sel.getRangeAt(0);
		if (!range.collapsed || !this.editor.contains(range.startContainer)) return null;
		var node = range.startContainer;
		if (node.nodeType !== Node.TEXT_NODE) return null;
		var text = node.nodeValue;
		if (dir < 0) {
			if (!/^\s*$/.test(text.slice(0, range.startOffset))) return null;
			var prev = node.previousSibling;
			return prev && prev.nodeType === Node.ELEMENT_NODE && prev.classList.contains('wd-seo-token-chip--inline') ? prev : null;
		}
		if (!/^\s*$/.test(text.slice(range.startOffset))) return null;
		var next = node.nextSibling;
		return next && next.nodeType === Node.ELEMENT_NODE && next.classList.contains('wd-seo-token-chip--inline') ? next : null;
	};

	// Move an existing chip to a drop range inside the same field, then fix spacing.
	TokenField.prototype.moveChip = function (chip, range) {
		if (!range || !this.editor.contains(range.startContainer)) {
			range = document.createRange();
			range.selectNodeContents(this.editor);
			range.collapse(false);
		}
		if (chip.contains(range.startContainer) || range.startContainer === chip) {
			return;
		}
		var marker = document.createComment('wd-seo-drop');
		range.insertNode(marker);
		if (marker.previousSibling === chip || marker.nextSibling === chip) {
			marker.parentNode.removeChild(marker);
			return;
		}
		this.detachChip(chip);
		marker.parentNode.insertBefore(chip, marker);
		marker.parentNode.removeChild(marker);
		this.tidySpacing();
		chip.focus();
		this.sync(false);
	};

	// Remove a chip and one neighbouring space, leaving the rest of the text alone.
	TokenField.prototype.detachChip = function (chip) {
		var next = chip.nextSibling;
		var prev = chip.previousSibling;
		if (next && next.nodeType === Node.TEXT_NODE && /^\s/.test(next.nodeValue)) {
			next.nodeValue = next.nodeValue.replace(/^\s+/, '');
			if (prev && prev.nodeType === Node.TEXT_NODE && /\s$/.test(prev.nodeValue) && next.nodeValue !== '') {
				// Keep the single space that already sits before the chip.
			} else if (prev && prev.nodeType === Node.TEXT_NODE && /\s$/.test(prev.nodeValue) && next.nodeValue === '') {
				prev.nodeValue = prev.nodeValue.replace(/\s+$/, '');
			}
		} else if ((!next || (next.nodeType === Node.TEXT_NODE && next.nodeValue === '')) && prev && prev.nodeType === Node.TEXT_NODE) {
			prev.nodeValue = prev.nodeValue.replace(/\s+$/, '');
		}
		if (chip.parentNode) {
			chip.parentNode.removeChild(chip);
		}
		this.editor.normalize();
	};

	TokenField.prototype.tidySpacing = function () {
		this.tidying = true;
		var value = normalizeTemplate(this.serialize());
		var chips = Array.prototype.slice.call(this.editor.querySelectorAll('.wd-seo-token-chip--inline'));
		var parts = parseTemplate(value);
		var editor = this.editor;
		var chipIndex = 0;
		while (editor.firstChild) {
			editor.removeChild(editor.firstChild);
		}
		parts.forEach(function (part) {
			if (part.type === 'token') {
				var chip = chips[chipIndex];
				chipIndex += 1;
				if (!chip || chip.getAttribute('data-token') !== part.value) {
					chip = this.makeChip(part.value);
				}
				editor.appendChild(chip);
			} else if (part.value !== '') {
				editor.appendChild(document.createTextNode(part.value));
			}
		}, this);
		this.tidying = false;
	};

	TokenField.prototype.removeChip = function (chip) {
		this.tidying = true;
		var next = chip.nextSibling;
		var prev = chip.previousSibling;
		// Drop one neighbouring space so removal never leaves a double space.
		if (next && next.nodeType === Node.TEXT_NODE && /^\s/.test(next.nodeValue)) {
			next.nodeValue = next.nodeValue.replace(/^\s+/, prev && prev.nodeType === Node.TEXT_NODE && /\s$/.test(prev.nodeValue) ? '' : '');
			if (prev && prev.nodeType === Node.TEXT_NODE && /\s$/.test(prev.nodeValue)) {
				next.nodeValue = next.nodeValue.replace(/^\s+/, '');
			}
		} else if ((!next || (next.nodeType === Node.TEXT_NODE && next.nodeValue === '')) && prev && prev.nodeType === Node.TEXT_NODE) {
			prev.nodeValue = prev.nodeValue.replace(/\s+$/, '');
		}
		var focusTarget = prev;
		if (chip.parentNode) {
			chip.parentNode.removeChild(chip);
		}
		this.editor.normalize();
		var range = document.createRange();
		if (focusTarget && focusTarget.parentNode === this.editor) {
			if (focusTarget.nodeType === Node.TEXT_NODE) {
				range.setStart(focusTarget, focusTarget.nodeValue.length);
			} else {
				range.setStartAfter(focusTarget);
			}
		} else {
			range.setStart(this.editor, 0);
		}
		range.collapse(true);
		this.editor.focus();
		var sel = window.getSelection();
		sel.removeAllRanges();
		sel.addRange(range);
		this.savedRange = range.cloneRange();
		this.tidySpacing();
		this.tidying = false;
		this.editor.focus();
		this.sync(true);
	};

	// Find an inline chip directly before (dir=-1) or after (dir=1) a collapsed caret.
	TokenField.prototype.adjacentChip = function (dir) {
		var sel = window.getSelection();
		if (!sel.rangeCount) return null;
		var range = sel.getRangeAt(0);
		if (!range.collapsed || !this.editor.contains(range.startContainer)) return null;
		var node = range.startContainer;
		var offset = range.startOffset;
		var candidate = null;
		if (node.nodeType === Node.TEXT_NODE) {
			if (dir < 0) {
				if (offset > 0) return null;
				candidate = node.previousSibling;
			} else {
				if (offset < node.nodeValue.length) return null;
				candidate = node.nextSibling;
			}
		} else if (node === this.editor) {
			candidate = dir < 0 ? node.childNodes[offset - 1] : node.childNodes[offset];
		} else {
			return null;
		}
		// Skip empty text nodes.
		while (candidate && candidate.nodeType === Node.TEXT_NODE && candidate.nodeValue === '') {
			candidate = dir < 0 ? candidate.previousSibling : candidate.nextSibling;
		}
		if (candidate && candidate.nodeType === Node.ELEMENT_NODE && candidate.classList.contains('wd-seo-token-chip--inline')) {
			return candidate;
		}
		return null;
	};

	TokenField.prototype.rangeFromPoint = function (x, y) {
		var range = null;
		if (document.caretRangeFromPoint) {
			range = document.caretRangeFromPoint(x, y);
		} else if (document.caretPositionFromPoint) {
			var pos = document.caretPositionFromPoint(x, y);
			if (pos) {
				range = document.createRange();
				range.setStart(pos.offsetNode, pos.offset);
				range.collapse(true);
			}
		}
		if (range && this.editor.contains(range.startContainer)) {
			// Dropping on a chip: insert after it.
			var c = range.startContainer;
			if (c.nodeType === Node.ELEMENT_NODE && c.classList && c.classList.contains('wd-seo-token-chip--inline')) {
				range = document.createRange();
				range.setStartAfter(c);
				range.collapse(true);
			}
			return range;
		}
		return null;
	};

	TokenField.prototype.bind = function () {
		var self = this;
		var editor = this.editor;

		editor.addEventListener('input', function () {
			self.sync(false);
			self.saveSelection();
		});
		editor.addEventListener('keyup', function () { self.saveSelection(); });
		editor.addEventListener('mouseup', function () { self.saveSelection(); });
		editor.addEventListener('focus', function () { self.wrap.classList.add('is-focused'); });
		editor.addEventListener('focusout', function (e) {
			if (self.tidying) {
				return;
			}
			if (e.relatedTarget && self.wrap.contains(e.relatedTarget)) {
				return;
			}
			self.wrap.classList.remove('is-focused');
			self.tidy();
		});

		editor.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				return;
			}
			var chipTarget = e.target.closest && e.target.closest('.wd-seo-token-chip--inline');
			if ((e.key === 'ArrowLeft' || e.key === 'ArrowRight') && chipTarget && editor.contains(chipTarget)) {
				e.preventDefault();
				self.caretBesideChip(chipTarget, e.key === 'ArrowLeft' ? -1 : 1);
				return;
			}
			if (e.key === 'Backspace' || e.key === 'Delete') {
				if (chipTarget && editor.contains(chipTarget)) {
					e.preventDefault();
					self.removeChip(chipTarget);
					return;
				}
				var dir = e.key === 'Backspace' ? -1 : 1;
				var chip = self.adjacentChip(dir) || self.chipAcrossSpace(dir);
				if (chip) {
					e.preventDefault();
					self.removeChip(chip);
				}
			}
		});

		// Paste as plain text; tokens in pasted text become chips.
		editor.addEventListener('paste', function (e) {
			e.preventDefault();
			var text = (e.clipboardData || window.clipboardData).getData('text/plain').replace(/\s+/g, ' ');
			var range = self.currentRange();
			var sel = window.getSelection();
			if (sel.rangeCount && editor.contains(sel.getRangeAt(0).startContainer)) {
				range = sel.getRangeAt(0);
			}
			range.deleteContents();
			var frag = document.createDocumentFragment();
			var last = null;
			parseTemplate(text).forEach(function (part) {
				last = part.type === 'token' ? self.makeChip(part.value) : document.createTextNode(part.value);
				frag.appendChild(last);
			});
			range.insertNode(frag);
			if (last) {
				var caret = document.createRange();
				caret.setStartAfter(last);
				caret.collapse(true);
				sel.removeAllRanges();
				sel.addRange(caret);
				self.savedRange = caret.cloneRange();
			}
			self.sync(false);
		});

		// Palette: click inserts at the caret; drag drops into the field.
		// Do not cancel mousedown here: that would prevent palette chips from starting a drag.
		// Insertion uses the saved caret when focus leaves the editor.
		this.palette.addEventListener('click', function (e) {
			var btn = e.target.closest('button[data-token]');
			if (btn) {
				self.insertToken(btn.getAttribute('data-token'));
			}
		});
		this.palette.addEventListener('dragstart', function (e) {
			var btn = e.target.closest('button[data-token]');
			if (!btn) return;
			e.dataTransfer.setData('text/x-wd-seo-token', btn.getAttribute('data-token'));
			e.dataTransfer.setData('text/plain', '');
			e.dataTransfer.effectAllowed = 'copy';
			btn.classList.add('is-dragging');
		});
		this.palette.addEventListener('dragend', function (e) {
			var btn = e.target.closest('button[data-token]');
			if (btn) btn.classList.remove('is-dragging');
			editor.classList.remove('is-drop-target');
		});

		editor.addEventListener('dragover', function (e) {
			var types = Array.prototype.slice.call(e.dataTransfer.types);
			var moving = self.movingChip && editor.contains(self.movingChip);
			if (!moving && types.indexOf('text/x-wd-seo-token') === -1) return;
			e.preventDefault();
			e.dataTransfer.dropEffect = moving ? 'move' : 'copy';
			editor.classList.add('is-drop-target');
			var range = self.rangeFromPoint(e.clientX, e.clientY);
			if (range) {
				var sel = window.getSelection();
				sel.removeAllRanges();
				sel.addRange(range);
			}
		});
		editor.addEventListener('dragleave', function () {
			editor.classList.remove('is-drop-target');
		});
		editor.addEventListener('drop', function (e) {
			editor.classList.remove('is-drop-target');
			if (self.movingChip && editor.contains(self.movingChip)) {
				e.preventDefault();
				e.stopPropagation();
				self.moveChip(self.movingChip, self.rangeFromPoint(e.clientX, e.clientY));
				return;
			}
			var name = e.dataTransfer.getData('text/x-wd-seo-token');
			if (!name) return;
			e.preventDefault();
			self.insertToken(name, self.rangeFromPoint(e.clientX, e.clientY));
		});

		// Inline chip: click selects it; Backspace/Delete handled in keydown.
		editor.addEventListener('click', function (e) {
			var remove = e.target.closest && e.target.closest('.wd-seo-token-remove');
			if (remove) {
				e.preventDefault();
				e.stopPropagation();
				self.removeChip(remove.closest('.wd-seo-token-chip--inline'));
				return;
			}
			var chip = e.target.closest && e.target.closest('.wd-seo-token-chip--inline');
			if (chip) {
				chip.focus();
			}
		});
		editor.addEventListener('mousedown', function (e) {
			if (e.target.closest && e.target.closest('.wd-seo-token-remove')) {
				e.preventDefault();
			}
		});

		editor.addEventListener('dragstart', function (e) {
			if (e.target.closest && e.target.closest('.wd-seo-token-remove')) {
				e.preventDefault();
				return;
			}
			var chip = e.target.closest && e.target.closest('.wd-seo-token-chip--inline');
			if (!chip || !editor.contains(chip)) {
				return;
			}
			self.movingChip = chip;
			self.dragDroppedOutside = false;
			e.dataTransfer.setData('text/x-wd-seo-move', chip.getAttribute('data-token'));
			e.dataTransfer.effectAllowed = 'move';
			chip.classList.add('is-dragging');
		});
		editor.addEventListener('dragend', function () {
			var chip = self.movingChip;
			if (chip) {
				chip.classList.remove('is-dragging');
			}
			editor.classList.remove('is-drop-target');
			if (chip && self.dragDroppedOutside && chip.parentNode === editor) {
				self.removeChip(chip, true);
			}
			self.movingChip = null;
			self.dragDroppedOutside = false;
		});
		editor.addEventListener('focusin', function (e) {
			if (e.target !== editor && e.target.classList && e.target.classList.contains('wd-seo-token-chip--inline')) {
				self.wrap.classList.add('is-focused');
			}
		});

		var form = this.input.form;
		if (form && !form.wdSeoTokenBound) {
			form.wdSeoTokenBound = true;
			form.addEventListener('submit', function () {
				form.querySelectorAll('.wd-seo-token-source').forEach(function (src) {
					src.value = normalizeTemplate(src.value);
				});
			});
		}
	};

	function draggingField() {
		var editors = document.querySelectorAll('.wd-seo-token-editor');
		for (var i = 0; i < editors.length; i++) {
			var field = editors[i].wdSeoField;
			if (field && field.movingChip) {
				return field;
			}
		}
		return null;
	}

	document.addEventListener('dragover', function (e) {
		var field = draggingField();
		if (!field || field.editor.contains(e.target)) {
			return;
		}
		e.preventDefault();
		e.dataTransfer.dropEffect = 'move';
	});

	document.addEventListener('drop', function (e) {
		var field = draggingField();
		if (!field || field.editor.contains(e.target)) {
			return;
		}
		e.preventDefault();
		field.dragDroppedOutside = true;
	});

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('[data-wd-seo-count]').forEach(function (el) {
			updateCounter(el);
			el.addEventListener('input', function () {
				updateCounter(el);
				updatePreview(el);
			});
		});

		if (!cfg.labels) return;
		document.querySelectorAll('input[data-wd-seo-tokens]').forEach(function (input) {
			new TokenField(input);
		});
	});
})();
