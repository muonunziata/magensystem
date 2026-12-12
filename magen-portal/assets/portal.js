/* MAGEN Portal — tabs, file list, size check and upload progress. */
(function () {
  'use strict';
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
        li.textContent = 'Los archivos suman ' + fmt(total) + ' y el máximo es ' + cfg.maxText + '.';
        list.appendChild(li);
      }
    }
    input.addEventListener('change', paint);
    ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function () { drop.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function () { drop.classList.remove('is-over'); }); });
  });

  // Upload with a progress bar; the server answers with a redirect (success) or the same page with errors.
  document.querySelectorAll('form[data-upload]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (!window.FormData || !window.XMLHttpRequest) return;
      var total = 0;
      form.querySelectorAll('input[type=file]').forEach(function (i) { Array.prototype.forEach.call(i.files, function (f) { total += f.size; }); });
      if (cfg.maxBytes && total > cfg.maxBytes) {
        e.preventDefault();
        alert('Los archivos suman ' + fmt(total) + ' y el máximo es ' + cfg.maxText + '.');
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
        alert('Se cortó la conexión durante la subida. Inténtalo de nuevo.');
      };
      xhr.send(new FormData(form));
    });
  });
})();
