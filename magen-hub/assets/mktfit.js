/* MAGEN Hub · «MKT Fit» page: tabs, demo viewer, one reel at a time and «Copiar texto». No libraries. */
(function () {
	var tabs = document.querySelectorAll('[data-mk-tab]');
	function show(id, scroll) {
		var found = false;
		tabs.forEach(function (t) { var on = t.getAttribute('data-mk-tab') === id; t.classList.toggle('is-on', on); found = found || on; });
		if (!found) { return; }
		document.querySelectorAll('[data-mk-panel]').forEach(function (p) { p.classList.toggle('is-on', p.getAttribute('data-mk-panel') === id); });
		document.querySelectorAll('video').forEach(function (v) { v.pause(); });
		if (scroll) { window.scrollTo({ top: 0, behavior: 'smooth' }); }
	}
	function go(id) {
		show(id, true);
		history.replaceState(null, '', '#' + id);
	}
	tabs.forEach(function (t) {
		t.addEventListener('click', function (e) { e.preventDefault(); go(t.getAttribute('data-mk-tab')); });
	});
	document.querySelectorAll('[data-mk-go]').forEach(function (b) {
		b.addEventListener('click', function () { go(b.getAttribute('data-mk-go')); });
	});
	if (location.hash) { show(location.hash.slice(1)); }
	window.addEventListener('hashchange', function () { show(location.hash.slice(1)); });

	// Demo viewer: static copies in a sandboxed frame.
	var modal = document.querySelector('[data-mk-modal]');
	var frame = modal && modal.querySelector('[data-mk-frame]');
	var opener = null;
	function close() {
		if (!modal || modal.hidden) { return; }
		modal.hidden = true;
		frame.removeAttribute('src');
		document.body.classList.remove('mk-lock');
		if (opener) { opener.focus(); }
	}
	document.querySelectorAll('[data-mk-open]').forEach(function (b) {
		b.addEventListener('click', function () {
			opener = b;
			modal.querySelector('[data-mk-modal-title]').textContent = b.getAttribute('data-mk-title');
			frame.src = b.getAttribute('data-mk-open');
			modal.hidden = false;
			document.body.classList.add('mk-lock');
			modal.querySelector('[data-mk-close]').focus();
		});
	});
	if (modal) {
		modal.querySelector('[data-mk-close]').addEventListener('click', close);
		document.addEventListener('keydown', function (e) { if ('Escape' === e.key) { close(); } });
	}

	// Only one reel plays at a time.
	var vids = document.querySelectorAll('.mk-reel video');
	vids.forEach(function (v) {
		v.addEventListener('play', function () { vids.forEach(function (o) { if (o !== v) { o.pause(); } }); });
	});

	// Copy the Instagram text.
	function copied(btn) {
		var l = btn.querySelector('span'), old = l.textContent;
		l.textContent = 'Copiado';
		btn.classList.add('is-ok');
		setTimeout(function () { l.textContent = old; btn.classList.remove('is-ok'); }, 1800);
	}
	document.querySelectorAll('[data-mk-copy]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var src = btn.closest('.mk-reel').querySelector('[data-mk-copy-src]');
			var text = src.textContent;
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(text).then(function () { copied(btn); });
				return;
			}
			var ta = document.createElement('textarea');
			ta.value = text;
			ta.setAttribute('readonly', '');
			ta.style.position = 'fixed';
			ta.style.opacity = '0';
			document.body.appendChild(ta);
			ta.select();
			try { document.execCommand('copy'); copied(btn); } catch (e) { src.parentNode.open = true; }
			document.body.removeChild(ta);
		});
	});
})();
