/* MAGEN Fit: adds the «MAGEN FIT» call to action under the first section of the home when the page has none. */
(function () {
	'use strict';
	if (!window.MAGEN_FIT_CTA || document.querySelector('.mfit-cta')) { return; }
	var box = document.createElement('div');
	box.innerHTML = MAGEN_FIT_CTA.html;
	var cta = box.firstElementChild;
	var page = document.querySelector('[data-elementor-type="wp-page"], [data-elementor-type="page"], .elementor:not([data-elementor-type="header"]):not([data-elementor-type="footer"])');
	var first = null;
	if (page) {
		var kids = page.children;
		for (var i = 0; i < kids.length; i++) {
			if (kids[i].offsetHeight > 80) { first = kids[i]; break; }
		}
	}
	if (!first) { first = document.querySelector('main > *, #content > *, .site-main > *, .entry-content > *'); }
	if (first && first.parentNode) { first.parentNode.insertBefore(cta, first.nextSibling); } else { document.body.appendChild(cta); }
})();
