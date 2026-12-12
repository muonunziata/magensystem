/* MAGEN Hub → NGS Analyzer: load the request's private file into the analyzer's autodetect loader. */
(function () {
  'use strict';
  var cfg = window.magenHandoff;
  if (!cfg || !cfg.token) return;

  var box = document.createElement('div');
  box.setAttribute('style', 'position:fixed;right:16px;bottom:16px;z-index:2147483000;max-width:340px;background:#0b2545;color:#fff;font:14px/1.4 system-ui,sans-serif;padding:12px 16px;border-radius:10px;box-shadow:0 6px 24px rgba(0,0,0,.3)');
  function say(msg, ok) {
    box.textContent = 'MAGEN Hub · ' + (cfg.code || '') + ': ' + msg;
    box.style.background = ok === false ? '#8a1c1c' : (ok ? '#0b6b52' : '#0b2545');
    if (!box.parentNode) document.body.appendChild(box);
  }

  function waitFor(test, timeout) {
    return new Promise(function (resolve, reject) {
      var t0 = Date.now();
      (function loop() {
        var v = test();
        if (v) return resolve(v);
        if (Date.now() - t0 > timeout) return reject(new Error('timeout'));
        setTimeout(loop, 300);
      })();
    });
  }

  function start() {
    say('descargando el archivo del caso…');
    var url = cfg.url + '?action=magen_hub_handoff&t=' + encodeURIComponent(cfg.token);
    fetch(url, { credentials: 'same-origin' }).then(function (res) {
      if (!res.ok) return res.text().then(function (t) { throw new Error(t.replace(/<[^>]+>/g, ' ').trim().slice(0, 200) || ('HTTP ' + res.status)); });
      var name = decodeURIComponent(res.headers.get('X-Magen-Name') || 'informe');
      return res.blob().then(function (b) { return new File([b], name, { type: b.type || 'application/octet-stream' }); });
    }).then(function (file) {
      say('esperando a que el analizador esté listo…');
      return waitFor(function () {
        return typeof window.handleQuickAutodetectFile === 'function' || document.getElementById('quickFileInput');
      }, 90000).then(function () {
        if (typeof window.handleQuickAutodetectFile === 'function') {
          return window.handleQuickAutodetectFile(file);
        }
        var input = document.getElementById('quickFileInput');
        var dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
      }).then(function () {
        say('archivo «' + file.name + '» cargado en el analizador.', true);
        setTimeout(function () { box.remove(); }, 8000);
        try { history.replaceState(null, '', location.pathname); } catch (e) { /* ignore */ }
      });
    }).catch(function (e) {
      say(e && e.message === 'timeout' ? 'el analizador no se abrió (¿sesión iniciada con un rol permitido?).' : ('no se pudo cargar: ' + (e && e.message ? e.message : e)), false);
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
