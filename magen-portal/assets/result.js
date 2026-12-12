/* MAGEN Portal — result page: 3D protein viewer (view only) with the report's variants marked. */
(function () {
  'use strict';
  var box = document.querySelector('[data-mp-v3d]');
  if (!box || !window.$3Dmol) { return; }
  var list = [];
  try { list = JSON.parse(box.getAttribute('data-mp-v3d')) || []; } catch (e) { return; }
  if (!list.length) { return; }

  var stage = box.querySelector('.mp-v3d-stage');
  var gl = box.querySelector('.mp-v3d-gl');
  var load = box.querySelector('.mp-v3d-load');
  var err = box.querySelector('.mp-v3d-err');
  var marksEl = box.querySelector('.mp-v3d-marks');
  var legend = box.querySelector('.mp-v3d-legend');
  var t = {};
  box.querySelectorAll('.mp-v3d-t [data-k]').forEach(function (i) { t[i.getAttribute('data-k')] = i.textContent; });
  var cache = {};
  var cur = 0;
  var color = 'conf';
  var spinning = !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  var RED = '#e0245e';
  var v = window.$3Dmol.createViewer(gl, { backgroundColor: 'white', antialias: true });

  // View only: no menu on the drawing, nothing to save from here.
  stage.addEventListener('contextmenu', function (e) { e.preventDefault(); });
  stage.addEventListener('dragstart', function (e) { e.preventDefault(); });

  function plddt(a) { return a.b > 90 ? '#0053d6' : a.b > 70 ? '#65cbf3' : a.b > 50 ? '#ffdb13' : '#ff7d45'; }
  function brand(len) {
    var c1 = [42, 102, 152], c2 = [60, 162, 151];
    return function (a) {
      var k = len ? Math.min(1, Math.max(0, a.resi / len)) : 0;
      var c = c1.map(function (x, n) { return Math.round(x + (c2[n] - x) * k); });
      return 'rgb(' + c.join(',') + ')';
    };
  }

  function style() {
    var p = list[cur];
    v.setStyle({}, { cartoon: { colorfunc: color === 'conf' ? plddt : brand(p.len), thickness: 0.4 } });
    v.removeAllLabels();
    (p.marks || []).forEach(function (m) {
      v.addStyle({ resi: m.res }, { stick: { color: RED, radius: 0.28 } });
      v.addStyle({ resi: m.res, atom: 'CA' }, { sphere: { color: RED, radius: 1.15 } });
      var at = v.selectedAtoms({ resi: m.res, atom: 'CA' })[0];
      if (at) {
        v.addLabel(m.label, { position: { x: at.x, y: at.y, z: at.z }, backgroundColor: '#0b2545', backgroundOpacity: 0.88, fontColor: '#ffffff', fontSize: 13, borderRadius: 6, padding: 3, inFront: true, showBackground: true });
      }
    });
    legend.hidden = color !== 'conf';
    v.render();
  }

  function side() {
    var p = list[cur];
    box.querySelector('.mp-v3d-gene').textContent = p.gene;
    box.querySelector('.mp-v3d-full').textContent = p.name || '';
    box.querySelector('.mp-v3d-len').textContent = (p.len ? p.len + ' ' + (t.aa || '') : '') + (p.plddt ? ' · ' + (t.conf || '') + ': ' + Math.round(p.plddt) : '');
    marksEl.innerHTML = '';
    if (!p.marks || !p.marks.length) {
      var n = document.createElement('p'); n.className = 'mp-small'; n.textContent = t.none || ''; marksEl.appendChild(n);
      return;
    }
    p.marks.forEach(function (m) {
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'mp-v3d-mark';
      var s1 = document.createElement('b'); s1.textContent = m.label;
      var s2 = document.createElement('small'); s2.textContent = (t.pos || '') + ' ' + m.res;
      b.appendChild(s1); b.appendChild(s2);
      b.addEventListener('click', function () {
        setSpin(false);
        marksEl.querySelectorAll('.is-on').forEach(function (x) { x.classList.remove('is-on'); });
        b.classList.add('is-on');
        v.zoomTo({ resi: [Math.max(1, m.res - 25) + '-' + (m.res + 25)] }, 700);
      });
      marksEl.appendChild(b);
    });
  }

  function setSpin(on) {
    spinning = on;
    v.spin(on ? 'y' : false, 0.5);
    var b = box.querySelector('[data-act=spin]');
    if (b) { b.classList.toggle('is-on', on); }
  }

  function show(i) {
    cur = i;
    box.querySelectorAll('.mp-v3d-tab').forEach(function (b) { b.classList.toggle('is-on', +b.getAttribute('data-i') === i); });
    side();
    err.hidden = true;
    var draw = function (txt) {
      load.hidden = true;
      v.clear();
      v.addModel(txt, 'pdb');
      style();
      v.zoomTo();
      v.zoom(1.1);
      v.render();
      setSpin(spinning);
    };
    if (cache[i]) { draw(cache[i]); return; }
    load.hidden = false;
    fetch(list[i].src, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Magen-Viewer': '1' } })
      .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.text(); })
      .then(function (txt) {
        if (txt.indexOf('ATOM') !== 0) { throw new Error('bad'); }
        cache[i] = txt;
        if (cur === i) { draw(txt); }
      })
      .catch(function () { load.hidden = true; err.hidden = false; });
  }

  box.querySelectorAll('.mp-v3d-tab').forEach(function (b) {
    b.addEventListener('click', function () { show(+b.getAttribute('data-i')); });
  });
  box.querySelectorAll('[data-color]').forEach(function (b) {
    b.addEventListener('click', function () {
      color = b.getAttribute('data-color');
      box.querySelectorAll('[data-color]').forEach(function (x) { x.classList.toggle('is-on', x === b); });
      style();
    });
  });
  box.querySelector('[data-act=spin]').addEventListener('click', function () { setSpin(!spinning); });
  box.querySelector('[data-act=reset]').addEventListener('click', function () {
    marksEl.querySelectorAll('.is-on').forEach(function (x) { x.classList.remove('is-on'); });
    v.zoomTo({}, 600);
  });
  box.querySelector('[data-act=full]').addEventListener('click', function () {
    if (document.fullscreenElement) { document.exitFullscreen(); return; }
    if (stage.requestFullscreen) { stage.requestFullscreen(); }
  });
  document.addEventListener('fullscreenchange', function () { setTimeout(function () { v.resize(); v.render(); }, 60); });
  window.addEventListener('resize', function () { v.resize(); v.render(); });
  ['mousedown', 'touchstart', 'wheel'].forEach(function (ev) {
    gl.addEventListener(ev, function () { if (spinning) { setSpin(false); } }, { passive: true });
  });

  show(0);
})();
