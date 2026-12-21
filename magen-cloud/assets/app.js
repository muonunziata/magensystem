/* MAGEN Cloud customer app: detailed case form (options of the chosen study and live total). No libraries. */
(function () {
	'use strict';
	var f = document.querySelector('[data-det]');
	if (!f) { return; }
	var out = f.querySelector('[data-det-total]');
	var hint = f.querySelector('[data-det-files]');
	function money(n) { return n.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ' USD'; }
	function update() {
		var s = f.querySelector('input[name=study]:checked');
		if (!s) { return; }
		var study = s.value, total = parseFloat(s.getAttribute('data-price')) || 0;
		f.querySelectorAll('.mc-opt').forEach(function (o) {
			var g = o.getAttribute('data-group'), on = g === 'all' || g === study, c = o.querySelector('input');
			o.hidden = !on;
			if (!on && !c.disabled) { c.checked = false; }
			if (on && c.checked && !c.disabled) { total += parseFloat(c.getAttribute('data-price')) || 0; }
		});
		f.querySelectorAll('.mc-study').forEach(function (l) { l.classList.toggle('on', l.contains(s)); });
		out.textContent = money(total);
		hint.textContent = s.getAttribute('data-files');
	}
	f.addEventListener('change', update);
	update();
})();
