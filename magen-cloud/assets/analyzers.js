/* MAGEN Hub · «Analizadores» page: tabs, «Antes y después» viewer and the demo viewer. No libraries. */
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
	window.addEventListener('hashchange', function () { show(location.hash.slice(1)); });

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

	/* ---------- «Antes y después»: view only ----------
	 * Pages come as WebP from a URL that answers only this script (X-Magen-Case header) and are painted
	 * on a canvas with a watermark: no <img> to save, no right-click menu, nothing to print. */
	var dataEl = document.getElementById('an-cs-data');
	var cmp = document.querySelector('[data-cmp]');
	if (!dataEl || !cmp) { return; }
	var D = JSON.parse(dataEl.textContent);
	var cases = D.cases || [];
	var cur = -1, kind = 'completo', lang = 'es', zoom = 1, side = 'before', io = null, gen = 0;
	var $ = function (s, r) { return (r || cmp).querySelector(s); };

	// List: search and group filter.
	var q = document.querySelector('[data-cs-q]'), grp = '';
	function filter() {
		var t = (q.value || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''), n = 0;
		document.querySelectorAll('[data-cs-i]').forEach(function (li) {
			var ok = (!grp || li.getAttribute('data-cs-group-of') === grp) && (!t || li.getAttribute('data-cs-text').indexOf(t) > -1);
			li.hidden = !ok; n += ok ? 1 : 0;
		});
		document.querySelector('[data-cs-empty]').hidden = n > 0;
	}
	if (q) { q.addEventListener('input', filter); }
	document.querySelectorAll('[data-cs-group]').forEach(function (b) {
		b.addEventListener('click', function () {
			grp = b.getAttribute('data-cs-group');
			document.querySelectorAll('[data-cs-group]').forEach(function (o) { o.classList.toggle('is-on', o === b); });
			filter();
		});
	});
	document.querySelectorAll('[data-cs-open]').forEach(function (b) {
		b.addEventListener('click', function () { cmpOpen(+b.getAttribute('data-cs-open')); });
	});

	function visible() {
		return Array.prototype.filter.call(document.querySelectorAll('[data-cs-i]'), function (li) { return !li.hidden; })
			.map(function (li) { return +li.getAttribute('data-cs-i'); });
	}
	function version(c) {
		var want = kind + '-' + lang;
		if (c.mag[want]) { return want; }
		var keys = Object.keys(c.mag);
		return keys.filter(function (k) { return k.indexOf(kind) === 0; })[0] || keys.filter(function (k) { return k.slice(-2) === lang; })[0] || keys[0];
	}
	function mark(ctx, w, h) {
		ctx.save();
		ctx.translate(w / 2, h / 2);
		ctx.rotate(-Math.PI / 6);
		ctx.font = '600 ' + Math.round(w / 42) + 'px system-ui, sans-serif';
		ctx.fillStyle = 'rgba(11, 37, 69, .07)';
		ctx.textAlign = 'center';
		for (var y = -h; y < h; y += w / 5) {
			for (var x = -w; x < w; x += w * 0.9) { ctx.fillText(D.mark, x + (y / 3 % (w * 0.45)), y); }
		}
		ctx.restore();
	}
	function paint(cv) {
		var url = D.src.replace('__C__', encodeURIComponent(cv._case)).replace('__P__', encodeURIComponent(cv._file));
		var my = gen;
		cv.parentNode.classList.add('is-loading');
		fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Magen-Case': '1' } })
			.then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.blob(); })
			.then(function (b) {
				return window.createImageBitmap ? createImageBitmap(b) : new Promise(function (ok, ko) {
					var u = URL.createObjectURL(b), im = new Image();
					im.onload = function () { URL.revokeObjectURL(u); ok(im); };
					im.onerror = ko; im.src = u;
				});
			})
			.then(function (im) {
				if (my !== gen) { return; }
				var ctx = cv.getContext('2d');
				ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, cv.width, cv.height);
				ctx.drawImage(im, 0, 0, cv.width, cv.height);
				if (im.close) { im.close(); }
				mark(ctx, cv.width, cv.height);
				cv.parentNode.classList.remove('is-loading');
			})
			.catch(function () { cv.parentNode.classList.remove('is-loading'); cv.parentNode.classList.add('is-error'); });
	}
	function pages(where, id, list) {
		var box = $('[data-cmp-pages="' + where + '"]');
		box.innerHTML = '';
		list.forEach(function (p, i) {
			var fig = document.createElement('figure');
			var cv = document.createElement('canvas');
			cv.width = p.w; cv.height = p.h;
			cv._case = id; cv._file = p.f;
			fig.style.aspectRatio = p.w + ' / ' + p.h;
			fig.appendChild(cv);
			var cap = document.createElement('figcaption');
			cap.textContent = 'Página ' + (i + 1) + ' de ' + list.length;
			fig.appendChild(cap);
			box.appendChild(fig);
			io.observe(cv);
		});
		box.scrollTop = 0;
	}
	function after() {
		var c = cases[cur], v = version(c);
		kind = v.split('-')[0]; lang = v.split('-')[1];
		var has = function (k) { return !!c.mag[k]; };
		$('[data-cmp-kind]').hidden = !(has('completo-' + lang) && has('paciente-' + lang));
		$('[data-cmp-lang]').hidden = !(has(kind + '-es') && has(kind + '-en'));
		cmp.querySelectorAll('[data-cmp-v]').forEach(function (b) { b.classList.toggle('is-on', b.getAttribute('data-cmp-v') === kind); });
		cmp.querySelectorAll('[data-cmp-l]').forEach(function (b) { b.classList.toggle('is-on', b.getAttribute('data-cmp-l') === lang); });
		pages('after', c.id, c.mag[v]);
	}
	function cmpOpen(i) {
		if (!cases[i]) { return; }
		cur = i; gen++;
		if (io) { io.disconnect(); }
		io = new IntersectionObserver(function (es) {
			es.forEach(function (e) { if (e.isIntersecting && !e.target._done) { e.target._done = true; paint(e.target); } });
		}, { root: null, rootMargin: '600px 0px' });
		var c = cases[i];
		$('[data-cmp-title]').textContent = c.code + ' · ' + c.title + (c.gene ? ' (' + c.gene + ')' : '');
		$('[data-cmp-sub]').textContent = c.result;
		pages('before', c.id, c.lab);
		after();
		var vis = visible(), k = vis.indexOf(i);
		$('[data-cmp-prev]').disabled = k <= 0;
		$('[data-cmp-next]').disabled = k < 0 || k >= vis.length - 1;
		cmp.hidden = false;
		document.body.classList.add('an-lock');
	}
	function step(d) {
		var vis = visible(), k = vis.indexOf(cur);
		if (k > -1 && vis[k + d] !== undefined) { cmpOpen(vis[k + d]); }
	}
	function cmpClose() {
		cmp.hidden = true; gen++;
		if (io) { io.disconnect(); }
		cmp.querySelectorAll('[data-cmp-pages]').forEach(function (b) { b.innerHTML = ''; });
		document.body.classList.remove('an-lock');
	}
	function setZoom(z) {
		zoom = Math.max(0.6, Math.min(2.2, Math.round(z * 10) / 10));
		cmp.style.setProperty('--cmp-zoom', zoom);
		$('[data-cmp-zoom-l]').textContent = Math.round(zoom * 100) + '%';
	}
	function setSide(s) {
		side = s;
		cmp.setAttribute('data-side', s);
		cmp.querySelectorAll('[data-cmp-side]').forEach(function (b) { b.classList.toggle('is-on', b.getAttribute('data-cmp-side') === s); });
	}
	setSide('before');
	cmp.querySelectorAll('[data-cmp-v]').forEach(function (b) { b.addEventListener('click', function () { kind = b.getAttribute('data-cmp-v'); after(); }); });
	cmp.querySelectorAll('[data-cmp-l]').forEach(function (b) { b.addEventListener('click', function () { lang = b.getAttribute('data-cmp-l'); after(); }); });
	cmp.querySelectorAll('[data-cmp-zoom]').forEach(function (b) { b.addEventListener('click', function () { setZoom(zoom + 0.2 * +b.getAttribute('data-cmp-zoom')); }); });
	cmp.querySelectorAll('[data-cmp-side]').forEach(function (b) { b.addEventListener('click', function () { setSide(b.getAttribute('data-cmp-side')); }); });
	$('[data-cmp-close]').addEventListener('click', cmpClose);
	$('[data-cmp-prev]').addEventListener('click', function () { step(-1); });
	$('[data-cmp-next]').addEventListener('click', function () { step(1); });
	document.addEventListener('keydown', function (e) {
		if (cmp.hidden) { return; }
		if ('Escape' === e.key) { cmpClose(); }
		if ('ArrowLeft' === e.key) { step(-1); }
		if ('ArrowRight' === e.key) { step(1); }
		// No save or print shortcuts while a case is open.
		if ((e.ctrlKey || e.metaKey) && /^[sp]$/i.test(e.key)) { e.preventDefault(); }
	});
	['contextmenu', 'dragstart', 'copy'].forEach(function (ev) { cmp.addEventListener(ev, function (e) { e.preventDefault(); }); });
	window.addEventListener('beforeprint', cmpClose);
})();
