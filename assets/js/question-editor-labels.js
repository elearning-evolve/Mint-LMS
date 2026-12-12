/**
 * Always-visible labels on the native Question block editor.
 * Placeholders alone disappear once the title/body have text.
 */
(function () {
	'use strict';

	var cfg = window.mintLmsQuestionEditor || {};
	var titleLabel = cfg.titleLabel || 'Question title';
	var bodyLabel = cfg.bodyLabel || 'Question text (what students see)';
	var notice = cfg.notice || '';

	function injectLabels() {
		var titleWrap =
			document.querySelector('.edit-post-visual-editor__post-title-wrapper') ||
			document.querySelector('.editor-visual-editor__post-title-wrapper');

		if (titleWrap && !titleWrap.querySelector('.mint-lms-q-label--title')) {
			var titleEl = document.createElement('div');
			titleEl.className = 'mint-lms-q-label mint-lms-q-label--title';
			titleEl.textContent = titleLabel;
			titleWrap.insertBefore(titleEl, titleWrap.firstChild);
		}

		if (titleWrap && titleWrap.parentNode && !document.querySelector('.mint-lms-q-label--body')) {
			var bodyEl = document.createElement('div');
			bodyEl.className = 'mint-lms-q-label mint-lms-q-label--body';
			bodyEl.textContent = bodyLabel;
			titleWrap.parentNode.insertBefore(bodyEl, titleWrap.nextSibling);
		}
	}

	function showNoticeOnce() {
		if (!notice || !window.wp || !wp.data || !wp.data.dispatch) {
			return;
		}
		try {
			wp.data.dispatch('core/notices').createNotice('info', notice, {
				id: 'mintlms-question-editor-labels',
				isDismissible: true,
			});
		} catch (e) {
			/* ignore */
		}
	}

	function start() {
		injectLabels();
		showNoticeOnce();

		if (window.wp && wp.data && wp.data.subscribe) {
			wp.data.subscribe(function () {
				injectLabels();
			});
		}

		window.setInterval(injectLabels, 1500);
	}

	if (window.wp && wp.domReady) {
		wp.domReady(start);
	} else if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
