/* MAGEN Hub — admin helpers: repeaters, secret generator, confirmations. */
(function () {
  'use strict';
  document.querySelectorAll('[data-mh-add]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var table = document.getElementById(btn.getAttribute('data-mh-add'));
      var tpl = table.querySelector('template');
      var idx = Date.now();
      var html = tpl.innerHTML.replace(/__i__/g, idx);
      table.querySelector('tbody').insertAdjacentHTML('beforeend', html);
    });
  });
  document.addEventListener('click', function (e) {
    var del = e.target.closest('[data-mh-del]');
    if (del) { e.preventDefault(); del.closest('tr').remove(); }
    var gen = e.target.closest('[data-mh-gen]');
    if (gen) {
      e.preventDefault();
      var a = new Uint8Array(36); crypto.getRandomValues(a);
      var s = Array.prototype.map.call(a, function (b) { return 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'[b % 57]; }).join('');
      var input = document.getElementById(gen.getAttribute('data-mh-gen'));
      input.value = s; input.type = 'text';
    }
    var copy = e.target.closest('[data-mh-copy]');
    if (copy) {
      e.preventDefault();
      var inp = document.getElementById(copy.getAttribute('data-mh-copy'));
      inp.type = 'text'; inp.select();
      try { navigator.clipboard.writeText(inp.value); copy.textContent = 'Copiada'; } catch (x) { document.execCommand('copy'); }
    }
  });
  document.querySelectorAll('form[data-mh-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!confirm(f.getAttribute('data-mh-confirm'))) e.preventDefault(); });
  });
})();
