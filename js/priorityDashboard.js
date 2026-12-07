/**
 * js/priorityDashboard.js
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Progressive enhancement UI helpers for toggling drawers, copying links, and confirmation prompts.
 */
(function () {
	'use strict';

	document.addEventListener('click', function (event) {
		var toggleBtn = event.target.closest('[data-pd-toggle]');
		if (toggleBtn) {
			event.preventDefault();
			var targetId = toggleBtn.getAttribute('data-pd-toggle');
			var targetEl = document.getElementById(targetId);
			if (targetEl) {
				targetEl.classList.toggle('pd-hidden');
			}
			return;
		}

		var copyBtn = event.target.closest('[data-pd-copy-target]');
		if (copyBtn) {
			event.preventDefault();
			var inputId = copyBtn.getAttribute('data-pd-copy-target');
			var inputEl = document.getElementById(inputId);
			if (!inputEl) {
				return;
			}
			var originalText = copyBtn.textContent;
			var copiedLabel = copyBtn.getAttribute('data-pd-copied-label') || originalText;

			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(inputEl.value).then(function () {
					copyBtn.textContent = copiedLabel;
					setTimeout(function () {
						copyBtn.textContent = originalText;
					}, 1800);
				});
			} else {
				inputEl.select();
				document.execCommand('copy');
				copyBtn.textContent = copiedLabel;
				setTimeout(function () {
					copyBtn.textContent = originalText;
				}, 1800);
			}
			return;
		}

		var confirmBtn = event.target.closest('[data-pd-confirm]');
		if (confirmBtn) {
			var message = confirmBtn.getAttribute('data-pd-confirm');
			if (message && !window.confirm(message)) {
				event.preventDefault();
			}
		}
	});
})();
