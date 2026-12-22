/* MAGEN Cloud · «Analizadores» page additions: «Carga de documento» and the video language buttons. No libraries. */
(function () {
	'use strict';

	/* ---------- Carga de documento ---------- */
	var up = document.querySelector('[data-up]');
	if (up) {
		var input = up.querySelector('[data-up-file]');
		var drop = up.querySelector('[data-up-drop]');
		var list = up.querySelector('[data-up-list]');
		var go = up.querySelector('[data-up-go]');
		var msg = up.querySelector('[data-up-msg]');
		var hint = up.querySelector('[data-up-hint]');
		var apps = up.querySelectorAll('[data-up-app]');
		var app = '', files = [];

		function size(n) { return n > 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; }
		function draw() {
			list.innerHTML = '';
			files.forEach(function (f) {
				var li = document.createElement('li');
				li.innerHTML = '<svg class="an-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/></svg><span></span><small></small>';
				li.querySelector('span').textContent = f.name;
				li.querySelector('small').textContent = size(f.size);
				list.appendChild(li);
			});
			list.hidden = !files.length;
			go.disabled = !files.length || input.disabled;
		}
		function pick(b) {
			apps.forEach(function (x) { x.classList.toggle('is-on', x === b); });
			app = b.getAttribute('data-up-app');
			input.accept = b.getAttribute('data-accept');
			input.multiple = !!b.getAttribute('data-multiple');
			hint.textContent = b.getAttribute('data-hint');
			files = [];
			input.value = '';
			draw();
		}
		function take(fl) {
			var ok = Array.prototype.slice.call(fl || []);
			files = input.multiple ? ok : ok.slice(0, 1);
			draw();
		}
		apps.forEach(function (b) { b.addEventListener('click', function () { pick(b); }); });
		if (apps.length) { pick(up.querySelector('[data-up-app].is-on') || apps[0]); }
		input.addEventListener('change', function () { take(input.files); });
		['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
		['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function () { drop.classList.remove('is-over'); }); });
		drop.addEventListener('drop', function (e) { e.preventDefault(); if (!input.disabled && e.dataTransfer) { take(e.dataTransfer.files); } });

		// The files wait in this site's IndexedDB; the analyzer page (opened through the mirror) picks them up.
		go.addEventListener('click', function () {
			if (!files.length) { return; }
			var form = up.querySelector('[data-up-form="' + app + '"]');
			if (!window.indexedDB || !form) { msg.textContent = 'Este navegador no permite pasar el documento. Ábrelo desde el analizador.'; msg.classList.add('is-err'); return; }
			go.disabled = true;
			msg.classList.remove('is-err');
			msg.textContent = 'Abriendo el analizador…';
			var q = indexedDB.open('magen-cloud', 1);
			q.onupgradeneeded = function () { q.result.createObjectStore('pending'); };
			q.onerror = function () { go.disabled = false; msg.textContent = 'No se pudo preparar el documento. Inténtalo de nuevo.'; msg.classList.add('is-err'); };
			q.onsuccess = function () {
				var tx = q.result.transaction('pending', 'readwrite');
				tx.objectStore('pending').put({ app: app, files: files, at: Date.now() }, 'doc');
				tx.oncomplete = function () { form.submit(); };
				tx.onerror = q.onerror;
			};
		});
	}

	/* ---------- Videos: language of the player ---------- */
	document.querySelectorAll('[data-vid]').forEach(function (card) {
		var v = card.querySelector('[data-vid-player]');
		if (!v) { return; }
		card.querySelectorAll('[data-vid-lang]').forEach(function (b) {
			b.addEventListener('click', function () {
				card.querySelectorAll('[data-vid-lang]').forEach(function (x) { x.classList.toggle('is-on', x === b); });
				v.pause();
				v.querySelectorAll('source,track').forEach(function (n) { n.remove(); });
				var s = document.createElement('source');
				s.src = b.getAttribute('data-src'); s.type = 'video/mp4';
				v.appendChild(s);
				if (b.getAttribute('data-vtt')) {
					var t = document.createElement('track');
					t.kind = 'subtitles'; t.srclang = b.getAttribute('data-vid-lang'); t.label = b.getAttribute('data-label'); t.src = b.getAttribute('data-vtt');
					v.appendChild(t);
				}
				v.load();
				v.play().catch(function () {});
			});
		});
	});
})();
