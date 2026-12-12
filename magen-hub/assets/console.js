/* MAGEN Hub console: menu, confirmations, clickable rows, report drop zone, toasts. No dependencies. */
(function () {
	'use strict';
	var body = document.body;

	// Off-canvas menu on tablets and phones.
	document.addEventListener('click', function (e) {
		if (e.target.closest('[data-hc-menu]')) {
			body.classList.toggle('hc-menu-open');
			return;
		}
		if (body.classList.contains('hc-menu-open') && !e.target.closest('.hc-side')) {
			body.classList.remove('hc-menu-open');
		}
	});
	document.addEventListener('keydown', function (e) {
		if ('Escape' === e.key) {
			body.classList.remove('hc-menu-open');
		}
	});

	// Confirm before sensitive actions, and stop double submits.
	document.addEventListener('submit', function (e) {
		var f = e.target;
		var msg = f.getAttribute('data-hc-confirm');
		if (msg && !window.confirm(msg)) {
			e.preventDefault();
			return;
		}
		if (f.dataset.sent) {
			e.preventDefault();
			return;
		}
		f.dataset.sent = '1';
		var b = f.querySelector('button');
		if (b) {
			b.setAttribute('disabled', 'disabled');
		}
	});

	// Whole table rows open the request, unless a link or button was clicked.
	document.addEventListener('click', function (e) {
		var tr = e.target.closest('tr[data-href]');
		if (tr && !e.target.closest('a, button, input, form')) {
			window.location.href = tr.getAttribute('data-href');
		}
	});

	// Report drop zone: show the chosen file and accept drag and drop.
	Array.prototype.forEach.call(document.querySelectorAll('.hc-drop'), function (zone) {
		var input = zone.querySelector('input[type=file]');
		var name = zone.querySelector('.hc-drop-name');
		function show() {
			var f = input.files && input.files[0];
			name.textContent = f ? f.name : '';
			zone.classList.toggle('has-file', !!f);
		}
		input.addEventListener('change', show);
		['dragenter', 'dragover'].forEach(function (t) {
			zone.addEventListener(t, function (e) {
				e.preventDefault();
				zone.classList.add('is-over');
			});
		});
		['dragleave', 'drop'].forEach(function (t) {
			zone.addEventListener(t, function () {
				zone.classList.remove('is-over');
			});
		});
		zone.addEventListener('drop', function (e) {
			e.preventDefault();
			if (e.dataTransfer && e.dataTransfer.files.length) {
				try {
					var dt = new DataTransfer();
					dt.items.add(e.dataTransfer.files[0]);
					input.files = dt.files;
				} catch (err) {
					input.files = e.dataTransfer.files;
				}
				show();
			}
		});
	});
	// A file dropped outside a drop zone must not open in the browser.
	['dragover', 'drop'].forEach(function (t) {
		window.addEventListener(t, function (e) {
			if (!e.target.closest || !e.target.closest('.hc-drop')) {
				e.preventDefault();
			}
		});
	});

	// Toasts: hide on click or after a while, and clean the message from the address bar.
	var toast = document.querySelector('.hc-toast');
	if (toast) {
		var hide = function () {
			toast.style.transition = 'opacity .3s';
			toast.style.opacity = '0';
			setTimeout(function () { toast.remove(); }, 320);
		};
		toast.addEventListener('click', hide);
		setTimeout(hide, 9000);
		if (window.history && window.history.replaceState) {
			var u = new URL(window.location.href);
			u.searchParams.delete('magen_msg');
			u.searchParams.delete('magen_ok');
			window.history.replaceState(null, '', u.toString());
		}
	}

	// Open the rejection form when arriving with #rechazo.
	if ('#rechazo' === window.location.hash) {
		var d = document.getElementById('rechazo');
		if (d) {
			d.open = true;
			d.scrollIntoView({ block: 'center' });
		}
	}
})();
