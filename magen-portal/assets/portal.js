/* MAGEN Portal — tabs, file list, size check and upload progress. */
(function () {
  'use strict';
  function L(k) { var d = (window.magenPortal && window.magenPortal.i18n) || {}; return d[k] || k; }
  var cfg = window.magenPortal || { maxBytes: 0, maxText: '' };

  document.querySelectorAll('.mp-auth').forEach(function (box) {
    box.querySelectorAll('.mp-tab').forEach(function (tab) {
      tab.addEventListener('click', function () {
        box.querySelectorAll('.mp-tab').forEach(function (t) { t.classList.toggle('is-on', t === tab); });
        box.querySelectorAll('.mp-pane').forEach(function (p) { p.hidden = p.getAttribute('data-pane') !== tab.getAttribute('data-tab'); });
      });
    });
  });

  function fmt(n) {
    var u = ['B', 'KB', 'MB', 'GB'], i = 0;
    while (n >= 1024 && i < 3) { n /= 1024; i++; }
    return n.toFixed(i ? 1 : 0) + ' ' + u[i];
  }

  // A file dropped next to a zone must not replace the page.
  if (document.querySelector('.mp-drop')) {
    ['dragover', 'drop'].forEach(function (ev) {
      window.addEventListener(ev, function (e) { if (!(e.target.closest && e.target.closest('.mp-drop'))) e.preventDefault(); });
    });
  }

  document.querySelectorAll('.mp-drop').forEach(function (drop) {
    var input = drop.querySelector('input[type=file]');
    var list = drop.parentNode.querySelector('.mp-filelist');
    function paint() {
      if (!list) return;
      list.innerHTML = '';
      var total = 0;
      Array.prototype.forEach.call(input.files, function (f) {
        total += f.size;
        var li = document.createElement('li');
        li.textContent = '📄 ' + f.name + ' (' + fmt(f.size) + ')';
        list.appendChild(li);
      });
      if (cfg.maxBytes && total > cfg.maxBytes) {
        var li = document.createElement('li');
        li.style.color = '#8a1c1c';
        li.textContent = L('Los archivos suman %1$s y el máximo es %2$s.').replace('%1$s', fmt(total)).replace('%2$s', cfg.maxText);
        list.appendChild(li);
      }
    }
    input.addEventListener('change', paint);
    // Drag and drop on the whole zone: without preventDefault the browser opens the file instead.
    ['dragenter', 'dragover'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) { e.preventDefault(); e.stopPropagation(); if (e.dataTransfer) e.dataTransfer.dropEffect = 'copy'; drop.classList.add('is-over'); });
    });
    drop.addEventListener('dragleave', function (e) { if (!drop.contains(e.relatedTarget)) drop.classList.remove('is-over'); });
    drop.addEventListener('drop', function (e) {
      e.preventDefault(); e.stopPropagation();
      drop.classList.remove('is-over');
      var files = e.dataTransfer && e.dataTransfer.files;
      if (!files || !files.length) return;
      try {
        var dt = new DataTransfer();
        if (input.multiple) { Array.prototype.forEach.call(input.files, function (f) { dt.items.add(f); }); }
        Array.prototype.forEach.call(input.multiple ? files : [files[0]], function (f) { dt.items.add(f); });
        input.files = dt.files;
      } catch (err) { input.files = files; }
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
  });

  // Upload with a progress bar; the server answers with a redirect (success) or the same page with errors.
  document.querySelectorAll('form[data-upload]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (!window.FormData || !window.XMLHttpRequest) return;
      var total = 0;
      form.querySelectorAll('input[type=file]').forEach(function (i) { Array.prototype.forEach.call(i.files, function (f) { total += f.size; }); });
      if (cfg.maxBytes && total > cfg.maxBytes) {
        e.preventDefault();
        alert(L('Los archivos suman %1$s y el máximo es %2$s.').replace('%1$s', fmt(total)).replace('%2$s', cfg.maxText));
        return;
      }
      e.preventDefault();
      var btn = form.querySelector('button[type=submit]');
      var prog = form.querySelector('.mp-progress');
      var bar = prog && prog.querySelector('.mp-bar');
      if (btn) btn.disabled = true;
      if (prog) prog.hidden = false;
      var xhr = new XMLHttpRequest();
      xhr.open('POST', form.getAttribute('action') || location.href);
      xhr.upload.onprogress = function (ev) {
        if (ev.lengthComputable && bar) bar.style.setProperty('--p', Math.round(ev.loaded / ev.total * 100) + '%');
      };
      xhr.onload = function () {
        if (xhr.responseURL && xhr.responseURL.split('#')[0] !== location.href.split('#')[0]) {
          location.href = xhr.responseURL;
          return;
        }
        document.open();
        document.write(xhr.responseText);
        document.close();
      };
      xhr.onerror = function () {
        if (btn) btn.disabled = false;
        if (prog) prog.hidden = true;
        alert(L('Se cortó la conexión durante la subida. Inténtalo de nuevo.'));
      };
      xhr.send(new FormData(form));
    });
  });
})();

/* Sign-in screen: tabs, show password, strength meter and the animated DNA helix (canvas, no libraries). */
(function () {
  'use strict';
  function L(k) { var d = (window.magenPortal && window.magenPortal.i18n) || {}; return d[k] || k; }
  document.querySelectorAll('.mp-auth2').forEach(function (box) {
    function go(tab) {
      box.setAttribute('data-active', tab);
      box.querySelectorAll('.mp-tab').forEach(function (t) { t.classList.toggle('is-on', t.getAttribute('data-tab') === tab); });
      box.querySelectorAll('.mp-pane').forEach(function (p) { p.hidden = p.getAttribute('data-pane') !== tab; });
    }
    box.querySelectorAll('.mp-tab').forEach(function (t) { t.addEventListener('click', function () { go(t.getAttribute('data-tab')); }); });
    box.querySelectorAll('[data-go]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); go(a.getAttribute('data-go')); }); });
    box.querySelectorAll('.mp-eye').forEach(function (b) {
      b.addEventListener('click', function () {
        var i = b.parentNode.querySelector('input');
        i.type = i.type === 'password' ? 'text' : 'password';
        b.classList.toggle('is-on', i.type === 'text');
      });
    });
    var pw = box.querySelector('input[data-strength]'), meter = box.querySelector('.mp-strength');
    if (pw && meter) {
      pw.addEventListener('input', function () {
        var v = pw.value, s = 0;
        if (v.length >= 10) s++;
        if (v.length >= 14) s++;
        if (/[0-9]/.test(v) && /[a-zA-Z]/.test(v)) s++;
        if (/[^a-zA-Z0-9]/.test(v) || /[A-Z]/.test(v) && /[a-z]/.test(v)) s++;
        var txt = L(['Muy corta', 'Débil', 'Aceptable', 'Buena', 'Excelente'][s]);
        var col = ['#d63638', '#e0a200', '#e0a200', '#3CA297', '#2A6698'][s];
        meter.style.setProperty('--s', (v ? Math.max(12, s * 25) : 0) + '%');
        meter.style.setProperty('--c', col);
        meter.querySelector('em').textContent = v ? L('Seguridad: %s').replace('%s', txt) : L('Usa al menos 10 caracteres, con números y letras.');
      });
    }
  });

  document.querySelectorAll('.mp-helix').forEach(function (cv) {
    var ctx = cv.getContext('2d');
    if (!ctx) return;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var W = 0, H = 0, dpr = Math.min(window.devicePixelRatio || 1, 2), mx = 0, my = 0;
    var dust = [];
    function size() {
      var r = cv.getBoundingClientRect();
      W = r.width; H = r.height;
      cv.width = W * dpr; cv.height = H * dpr;
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      dust = [];
      for (var i = 0; i < 46; i++) dust.push({ x: Math.random() * W, y: Math.random() * H, r: Math.random() * 1.6 + .4, v: Math.random() * .25 + .05 });
    }
    size();
    window.addEventListener('resize', size);
    cv.parentNode.addEventListener('pointermove', function (e) {
      var r = cv.getBoundingClientRect();
      mx = (e.clientX - r.left) / r.width - .5; my = (e.clientY - r.top) / r.height - .5;
    });
    function frame(t) {
      t = t || 0;
      ctx.clearRect(0, 0, W, H);
      // floating particles
      dust.forEach(function (d) {
        d.y -= reduce ? 0 : d.v; if (d.y < -4) { d.y = H + 4; d.x = Math.random() * W; }
        ctx.fillStyle = 'rgba(150,200,240,.35)';
        ctx.beginPath(); ctx.arc(d.x, d.y, d.r, 0, 6.283); ctx.fill();
      });
      // double helix along a slanted axis, on the right side of the panel
      var cx = W * (W < 600 ? .78 : .8) + mx * 20, R = Math.min(W * .13, 90), n = 46, ph = reduce ? 0 : t * .0007;
      var tilt = -0.18 + my * .1, pts = [];
      for (var i = 0; i < n; i++) {
        var k = i / (n - 1), y = -40 + k * (H + 80), a = k * 9.5 + ph;
        var xo = (y - H / 2) * tilt;
        pts.push([cx + xo + Math.sin(a) * R, y, Math.cos(a), cx + xo + Math.sin(a + Math.PI) * R, Math.cos(a + Math.PI)]);
      }
      for (var j = 0; j < n; j += 2) {           // base pairs
        var p = pts[j], al = .1 + .25 * (1 - Math.abs(p[2]));
        var g = ctx.createLinearGradient(p[0], p[1], p[3], p[1]);
        g.addColorStop(0, 'rgba(124,196,255,' + al + ')'); g.addColorStop(1, 'rgba(95,227,200,' + al + ')');
        ctx.strokeStyle = g; ctx.lineWidth = 2;
        ctx.beginPath(); ctx.moveTo(p[0], p[1]); ctx.lineTo(p[3], p[1]); ctx.stroke();
      }
      [[0, 2, '124,196,255'], [3, 4, '95,227,200']].forEach(function (s) {
        ctx.strokeStyle = 'rgba(' + s[2] + ',.35)'; ctx.lineWidth = 1.5;
        ctx.beginPath();
        pts.forEach(function (p, i) { if (i) ctx.lineTo(p[s[0]], p[1]); else ctx.moveTo(p[s[0]], p[1]); });
        ctx.stroke();
        pts.forEach(function (p) {
          var z = (p[s[1]] + 1) / 2, r = 2.2 + z * 3.6;
          ctx.fillStyle = 'rgba(' + s[2] + ',' + (.35 + z * .65) + ')';
          ctx.shadowColor = 'rgba(' + s[2] + ',.9)'; ctx.shadowBlur = z * 12;
          ctx.beginPath(); ctx.arc(p[s[0]], p[1], r, 0, 6.283); ctx.fill();
        });
        ctx.shadowBlur = 0;
      });
      if (!reduce) requestAnimationFrame(frame);
    }
    if ('IntersectionObserver' in window && !reduce) {
      var running = false;
      new IntersectionObserver(function (es) { if (es[0].isIntersecting && !running) { running = true; requestAnimationFrame(frame); } }).observe(cv);
    } else { frame(0); }
  });

  // Country code: keep the chosen country (several share +1) in the hidden field.
  document.querySelectorAll('select[data-mp-cc]').forEach(function (sel) {
    var hid = sel.parentNode.querySelector('input[name="phone_cc_iso"]');
    function sync() { var o = sel.options[sel.selectedIndex]; if (hid && o) hid.value = o.getAttribute('data-iso') || ''; }
    sel.addEventListener('change', sync); sync();
  });
})();
