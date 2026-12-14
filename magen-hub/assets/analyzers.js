/* MAGEN Hub · «Analizadores» page: tabs and the demo viewer. No libraries. */
(function () {
	var tabs = document.querySelectorAll('[data-an-tab]');
	function show(id) {
		var found = false;
		tabs.forEach(function (t) { var on = t.getAttribute('data-an-tab') === id; t.classList.toggle('is-on', on); found = found || on; });
		if (!found) { return; }
		document.querySelectorAll('[data-an-panel]').forEach(function (p) { p.classList.toggle('is-on', p.getAttribute('data-an-panel') === id); });
	}
	tabs.forEach(function (t) {
		t.addEventListener('click', function (e) {
			e.preventDefault();
			var id = t.getAttribute('data-an-tab');
			show(id);
			history.replaceState(null, '', '#' + id);
		});
	});
	if (location.hash) { show(location.hash.slice(1)); }

	var modal = document.querySelector('[data-an-modal]');
	var frame = modal && modal.querySelector('[data-an-frame]');
	function close() {
		if (!modal) { return; }
		modal.hidden = true;
		frame.removeAttribute('src');
		document.body.classList.remove('an-lock');
	}
	document.querySelectorAll('[data-an-demo]').forEach(function (b) {
		b.addEventListener('click', function () {
			modal.querySelector('[data-an-modal-title]').textContent = b.getAttribute('data-an-title');
			frame.src = b.getAttribute('data-an-demo');
			modal.hidden = false;
			document.body.classList.add('an-lock');
		});
	});
	if (modal) {
		modal.querySelector('[data-an-close]').addEventListener('click', close);
		document.addEventListener('keydown', function (e) { if ('Escape' === e.key) { close(); } });
	}
	// Only one video plays at a time.
	document.querySelectorAll('.an-video video').forEach(function (v) {
		v.addEventListener('play', function () {
			document.querySelectorAll('.an-video video').forEach(function (o) { if (o !== v) { o.pause(); } });
		});
	});
})();
