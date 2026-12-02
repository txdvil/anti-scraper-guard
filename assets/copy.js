(function () {
	'use strict';
	var c = window.asgCopy || {};

	function esc(s) {
		return String(s).replace(/[&<>"']/g, function (ch) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
		});
	}

	function exempt(node) {
		var el = node && node.nodeType === 3 ? node.parentElement : node;
		return !!(el && el.closest && el.closest('input,textarea,select,[contenteditable="true"],pre,code'));
	}

	function source() {
		if (c.singular) {
			return { text: c.sourceText, html: c.sourceHtml };
		}
		var url = window.location.href, title = document.title;
		var text = String(c.tpl).split('{judul}').join(title).split('{situs}').join(c.site).split('{url}').join(url);
		var html = esc(c.tpl)
			.split('{judul}').join('<a href="' + esc(url) + '">' + esc(title) + '</a>')
			.split('{situs}').join(esc(c.site))
			.split('{url}').join('<a href="' + esc(url) + '">' + esc(url) + '</a>');
		return { text: text, html: html };
	}

	if (c.source) {
		document.addEventListener('copy', function (e) {
			var sel = window.getSelection();
			if (!sel || sel.rangeCount === 0 || !e.clipboardData) return;
			var text = sel.toString();
			if (text.length < (c.min || 0) || exempt(sel.anchorNode)) return;

			var box = document.createElement('div');
			for (var i = 0; i < sel.rangeCount; i++) {
				box.appendChild(sel.getRangeAt(i).cloneContents());
			}
			var src = source();
			e.clipboardData.setData('text/plain', text + '\n\n' + src.text);
			e.clipboardData.setData('text/html', box.innerHTML + '<br><br>' + src.html);
			e.preventDefault();
		});
	}

	if (c.noRight) {
		document.addEventListener('contextmenu', function (e) {
			if (exempt(e.target)) return;
			if (e.target.closest && e.target.closest('a') && e.target.tagName !== 'IMG') return;
			e.preventDefault();
		});
	}

	if (c.noSelect) {
		var st = document.createElement('style');
		st.textContent = 'body{-webkit-user-select:none;user-select:none}' +
			'input,textarea,select,[contenteditable],pre,code{-webkit-user-select:text;user-select:text}';
		document.head.appendChild(st);
	}
})();
