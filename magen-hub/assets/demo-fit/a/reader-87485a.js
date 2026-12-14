/* MAGEN Fit Hub: reads the values of a study PDF in the browser (bundled PDF.js) and proposes them for the Informe FIT. */
(function () {
	'use strict';
	var cfg = window.MFH_READER;
	if (!cfg) { return; }
	var lib = null;

	function pdfjs() {
		if (lib) { return Promise.resolve(lib); }
		return import(cfg.lib).then(function (m) {
			m.GlobalWorkerOptions.workerSrc = cfg.worker;
			lib = m;
			return m;
		});
	}

	// Text by lines: items grouped by their baseline, left to right. Rotated text (watermarks) is skipped.
	function pageLines(page) {
		return page.getTextContent().then(function (tc) {
			var rows = [];
			tc.items.forEach(function (it) {
				if (!it.str || !it.str.trim()) { return; }
				var t = it.transform;
				if (Math.abs(t[1]) > 0.01 || Math.abs(t[2]) > 0.01) { return; }
				var y = t[5], x = t[4], row = null;
				for (var i = 0; i < rows.length; i++) {
					if (Math.abs(rows[i].y - y) <= Math.max(2, (it.height || 8) * 0.35)) { row = rows[i]; break; }
				}
				if (!row) { row = { y: y, items: [] }; rows.push(row); }
				row.items.push({ x: x, w: it.width || 0, h: Math.abs(t[3]) || it.height || 8, s: it.str });
			});
			rows.sort(function (a, b) { return b.y - a.y; });
			return rows.map(function (r) {
				r.items.sort(function (a, b) { return a.x - b.x; });
				// Kerned text comes in fragments: glue them unless there is a real gap between them.
				var out = '', end = null;
				r.items.forEach(function (i) {
					if (end !== null && i.x - end > i.h * 0.18) { out += ' '; }
					out += i.s;
					end = i.x + i.w;
				});
				return out.replace(/\s+/g, ' ').trim();
			});
		});
	}

	function extract(url) {
		return pdfjs().then(function (m) {
			return m.getDocument({ url: url, withCredentials: true, isEvalSupported: false }).promise;
		}).then(function (doc) {
			var jobs = [];
			for (var p = 1; p <= Math.min(doc.numPages, 12); p++) {
				jobs.push(doc.getPage(p).then(pageLines));
			}
			return Promise.all(jobs);
		}).then(function (pages) {
			return [].concat.apply([], pages).join('\n');
		});
	}

	function el(tag, cls, html) {
		var e = document.createElement(tag);
		if (cls) { e.className = cls; }
		if (html !== undefined) { e.innerHTML = html; }
		return e;
	}
	function esc(s) {
		return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
	}

	function modal(inner) {
		var old = document.querySelector('.mfh-modal');
		if (old) { old.remove(); }
		var m = el('div', 'mfh-modal', '<div class="mfh-modal-box">' + inner + '</div>');
		m.addEventListener('click', function (e) {
			if (e.target === m || e.target.closest('[data-mfh-close]')) { m.remove(); }
		});
		document.body.appendChild(m);
		return m;
	}

	function review(btn, data) {
		var rows = data.rows || [];
		if (!rows.length) {
			modal('<h2>No se reconocieron valores</h2><p class="hc-muted">' + esc(data.note || 'El PDF no trae los valores en un formato que el lector conozca. Cárgalos a mano en el Informe FIT.') + '</p><div class="mfh-modal-a"><button type="button" class="hc-btn hc-btn-ghost" data-mfh-close>Cerrar</button></div>');
			return;
		}
		var body = '', sec = '', news = 0;
		rows.forEach(function (r) {
			if (r.section !== sec) { sec = r.section; body += '<tr class="mfh-rv-sec"><td colspan="4">' + esc(sec) + '</td></tr>'; }
			if (!r.same) { news++; }
			body += '<tr' + (r.same ? ' class="is-same"' : '') + '><td><input type="checkbox" name="v[' + esc(r.key) + ']" value="' + esc(r.value) + '"' + (r.same ? '' : ' checked') + '></td><td>' + esc(r.label) + '</td><td><b>' + esc(r.shown) + '</b>' + (r.sign ? '<br><small class="mfh-sign">Revisa el signo (+ o −) en el PDF</small>' : '') + '</td><td class="hc-muted">' + (r.current === '' ? '—' : esc(r.current)) + (r.same ? ' · igual' : '') + '</td></tr>';
		});
		var m = modal('<h2>Valores encontrados en el estudio</h2><p class="hc-muted">' + rows.length + ' datos leídos, ' + news + ' nuevos o distintos. Revisa cada uno contra el PDF: solo se pasan los marcados.</p>'
			+ '<form method="post" action="' + esc(cfg.post) + '"><input type="hidden" name="action" value="mfh_autofill"><input type="hidden" name="_wpnonce" value="' + esc(cfg.nonce) + '"><input type="hidden" name="_back" value="' + esc(cfg.back) + '"><input type="hidden" name="id" value="' + esc(btn.dataset.id) + '"><input type="hidden" name="f" value="' + esc(btn.dataset.file) + '">'
			+ '<div class="mfh-rv-wrap"><table class="hc-table mfh-rv"><thead><tr><th><input type="checkbox" class="mfh-rv-all" checked></th><th>Dato</th><th>En el estudio</th><th>En el Informe FIT</th></tr></thead><tbody>' + body + '</tbody></table></div>'
			+ (data.plan ? '<label class="mfh-rv-regen"><input type="checkbox" name="regen" value="1" checked> Recalcular el plan en borrador con los datos nuevos</label>' : '')
			+ '<div class="mfh-modal-a"><button type="button" class="hc-btn hc-btn-ghost" data-mfh-close>Cancelar</button><button class="hc-btn" type="submit">Pasar al Informe FIT</button></div></form>');
		m.querySelector('.mfh-rv-all').addEventListener('change', function () {
			var on = this.checked;
			m.querySelectorAll('tbody input[type=checkbox]').forEach(function (c) { c.checked = on; });
		});
	}

	function run(btn) {
		var label = btn.innerHTML;
		btn.disabled = true;
		btn.innerHTML = 'Leyendo…';
		extract(btn.dataset.url).then(function (text) {
			if (text.replace(/\s/g, '').length < 40) {
				throw new Error('scan');
			}
			var fd = new FormData();
			fd.append('action', 'mfh_read');
			fd.append('_wpnonce', cfg.nonce);
			fd.append('id', btn.dataset.id);
			fd.append('type', btn.dataset.type);
			fd.append('text', text.slice(0, 200000));
			return fetch(cfg.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
		}).then(function (res) {
			if (!res || !res.success) { throw new Error((res && res.data) || 'error'); }
			review(btn, res.data);
		}).catch(function (e) {
			var msg = e && e.message === 'scan'
				? 'Este PDF es una imagen escaneada, sin texto que leer. Pide al laboratorio el PDF original o carga los valores a mano en el Informe FIT.'
				: 'No se pudo leer el PDF (' + esc(e && e.message ? e.message : e) + ').';
			modal('<h2>Lectura no disponible</h2><p class="hc-muted">' + msg + '</p><div class="mfh-modal-a"><button type="button" class="hc-btn hc-btn-ghost" data-mfh-close>Cerrar</button></div>');
		}).then(function () {
			btn.disabled = false;
			btn.innerHTML = label;
		});
	}

	document.addEventListener('click', function (e) {
		var b = e.target.closest('.mfh-read');
		if (b) { e.preventDefault(); run(b); }
	});
	var auto = document.querySelector('.mfh-read[data-auto]');
	if (auto) { run(auto); }
}());
