/* MAGEN Fit · patient dashboard. Vanilla JS, SVG charts, no external libraries or CDN. */
(function () {
	'use strict';
	var el = document.getElementById('mf-data');
	var root = document.getElementById('mf-root');
	if (!el || !root) { return; }
	var D = JSON.parse(el.textContent);
	var P = D.plan;
	var G = D.game;

	/* ---------- helpers ---------- */
	function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
	function num(v, d) { if (v == null || v === '' || isNaN(v)) { return '—'; } d = d == null ? 1 : d; var s = Number(v).toFixed(d).replace('.', ','); if (d > 0) { s = s.replace(/,?0+$/, ''); } return s.replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
	function int(v) { return num(Math.round(v || 0), 0); }
	var MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
	var MONTHS_L = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
	var DAYS_L = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
	function dt(s) { var p = s.split('-'); return new Date(Date.UTC(+p[0], +p[1] - 1, +p[2])); }
	function fdate(s, long) { if (!s) { return '—'; } var d = dt(s); if (!long) { return d.getUTCDate() + ' ' + MONTHS[d.getUTCMonth()]; } var t = DAYS_L[d.getUTCDay()] + ', ' + d.getUTCDate() + ' de ' + MONTHS_L[d.getUTCMonth()]; return t.charAt(0).toUpperCase() + t.slice(1); }
	function addDays(s, n) { var d = dt(s); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); }
	function diffDays(a, b) { return Math.round((dt(b) - dt(a)) / 864e5); }
	var ICONS = {
		flame: '<path d="M12 22c4 0 7-3 7-7 0-5-5-7-5-12-3 2-4 5-4 7-1-1-2-2-2-4-2 2-3 5-3 9 0 4 3 7 7 7z"/>',
		drop: '<path d="M12 3s7 7 7 12a7 7 0 0 1-14 0c0-5 7-12 7-12z"/>',
		steps: '<path d="M8 4c2 0 3 2 3 5s-1 5-3 5-3-2-3-5 1-5 3-5zM16 10c2 0 3 2 3 5s-1 5-3 5-3-2-3-5 1-5 3-5z"/>',
		dumbbell: '<path d="M6 7v10M18 7v10M3 10v4M21 10v4M6 12h12"/>',
		lotus: '<path d="M12 20c-5 0-9-3-9-7 3 0 6 1 9 4 3-3 6-4 9-4 0 4-4 7-9 7zM12 17c-2-3-2-8 0-12 2 4 2 9 0 12z"/>',
		leaf: '<path d="M5 21c0-10 6-16 16-16 0 10-6 16-16 16zM5 21l8-8"/>',
		moon: '<path d="M20 14A8 8 0 1 1 10 4a6 6 0 0 0 10 10z"/>',
		flag: '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>',
		medal: '<circle cx="12" cy="15" r="5"/><path d="M8 3l3 7M16 3l-3 7"/>',
		trophy: '<path d="M8 4h8v5a4 4 0 0 1-8 0zM8 6H5a3 3 0 0 0 3 4M16 6h3a3 3 0 0 1-3 4M12 13v4M8 21h8M10 17h4"/>',
		crown: '<path d="M3 8l4 4 5-7 5 7 4-4-2 11H5z"/>',
		scale: '<rect x="3" y="4" width="18" height="16" rx="3"/><path d="M8 9a5 5 0 0 1 8 0M12 12l2-3"/>',
		plate: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/>',
		play: '<path d="M7 4l13 8-13 8z"/>',
		stop: '<rect x="6" y="6" width="12" height="12" rx="2"/>',
		check: '<path d="M4 12l5 5L20 6"/>',
		calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
		dna: '<path d="M7 3c0 6 10 6 10 12s-10 6-10 6M17 3c0 6-10 6-10 12M8 7h8M8 17h8"/>',
		print: '<path d="M6 9V2h12v7M6 18H4v-7h16v7h-2M8 14h8v8H8z"/>',
		alert: '<path d="M12 3l10 18H2zM12 10v5M12 18h.01"/>',
		star: '<path d="M12 3l2.7 5.6 6.3.9-4.5 4.4 1 6.1-5.5-2.9-5.5 2.9 1-6.1L3 9.5l6.3-.9z"/>',
		team: '<circle cx="7" cy="8" r="3"/><circle cx="17" cy="8" r="3"/><path d="M1 20a6 6 0 0 1 12 0M11 20a6 6 0 0 1 12 0"/>',
		run: '<circle cx="14" cy="4" r="2"/><path d="M8 21l3-6 3 2v5M6 12l3-4 5 1 3 4M11 15l-2-3"/>',
		sparkle: '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5L18 18M6 18l2.5-2.5M15.5 8.5L18 6"/>',
		heart: '<path d="M12 21s-8-5-8-11a5 5 0 0 1 8-3 5 5 0 0 1 8 3c0 6-8 11-8 11z"/>',
		pill: '<rect x="3" y="9" width="18" height="6" rx="3" transform="rotate(-45 12 12)"/><path d="M9 9l6 6"/>'
	};
	function ic(n, c) { return '<svg class="' + (c || 'mf-i') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[n] || ICONS.star) + '</svg>'; }

	var today = D.today;
	var dayN = Math.min(28, Math.max(1, diffDays(P.start, today) + 1));
	var week = Math.min(4, Math.max(1, Math.floor((dayN - 1) / 7) + 1));
	var jsDow = dt(today).getUTCDay();
	var dow = (jsDow + 6) % 7; // Monday = 0, as in the plan
	var waterGoal = (P.retos[1] && P.retos[1].vasos) || 8;
	var mealNames = Object.keys(P.nutricion.reparto);
	var rowsBy = {};
	function indexRows() { rowsBy = {}; D.rows.forEach(function (r) { rowsBy[r.day] = r; }); }
	indexRows();
	var cur = rowsBy[today] || { day: today, weight: null, water: 0, steps: 0, meals: 0, workout: 0, audio: 0, mood: 0, sleep: 0, note: '' };
	var form = JSON.parse(JSON.stringify(cur));
	var wkPlan = P.ejercicio.semanas[week - 1];
	var todayWork = wkPlan.dias[dow];

	/* ---------- shared pieces ---------- */
	function ring(pct, size, stroke, color, inner) {
		var r = (size - stroke) / 2, c = 2 * Math.PI * r, off = c * (1 - Math.max(0, Math.min(1, pct)));
		return '<svg class="mf-ring" width="' + size + '" height="' + size + '" viewBox="0 0 ' + size + ' ' + size + '"><circle cx="' + size / 2 + '" cy="' + size / 2 + '" r="' + r + '" stroke="rgba(255,255,255,.16)" stroke-width="' + stroke + '" fill="none"/><circle cx="' + size / 2 + '" cy="' + size / 2 + '" r="' + r + '" stroke="' + color + '" stroke-width="' + stroke + '" fill="none" stroke-linecap="round" stroke-dasharray="' + c + '" stroke-dashoffset="' + off + '" transform="rotate(-90 ' + size / 2 + ' ' + size / 2 + ')"/>' + (inner || '') + '</svg>';
	}

	function lastWeight() {
		var w = null, d = null;
		D.rows.forEach(function (r) { if (r.weight != null) { w = r.weight; d = r.day; } });
		D.visits.forEach(function (v) { if (!d || v.date >= d) { if (v.peso) { w = v.peso; d = v.date; } } });
		return w;
	}

	function affirmation() { var a = P.mente.afirmaciones; return a[(dayN - 1) % a.length]; }
	function weekChallenge() { return G.retos.filter(function (c) { return c.semana === week; })[0]; }

	function kpi(icon, label, val, sub) { return '<div class="mf-kpi"><span class="mf-mi">' + ic(icon) + '</span><div><small>' + esc(label) + '</small><b>' + val + '</b><em>' + sub + '</em></div></div>'; }
	function delta(v, unit, downGood) { var good = downGood ? v < 0 : v > 0; return '<span class="' + (Math.abs(v) < 0.05 ? '' : (good ? 'mf-good' : 'mf-bad')) + '">' + (v > 0 ? '+' : (v < 0 ? '−' : '')) + num(Math.abs(v)) + unit + '</span>'; }


	var MOODS = ['Muy mal', 'Mal', 'Normal', 'Bien', 'Muy bien'];
	function missions() {
		return [
			form.water >= waterGoal, form.meals >= 4, (form.steps || 0) >= D.stepgoal,
			!!form.workout, !!form.audio, form.mood > 0
		];
	}
	function doneCount() { return missions().filter(Boolean).length; }
	function tile(key, icon, title, value, body, done, cls) {
		return '<div class="mf-tile' + (done ? ' is-done' : '') + (cls ? ' ' + cls : '') + '" data-tile="' + key + '"><div class="mf-tile-top"><span class="mf-tile-ic">' + ic(icon) + '</span><span class="mf-tile-ok">' + ic('check') + '</span></div><b class="mf-tile-v">' + value + '</b><span class="mf-tile-t">' + esc(title) + '</span>' + body + '</div>';
	}
	function stepper(k, max) { return '<div class="mf-step"><button type="button" data-dec="' + k + '" aria-label="Menos">−</button><button type="button" data-inc="' + k + '" data-max="' + max + '" class="mf-step-plus" aria-label="Más">+</button></div>'; }

	// Real length of the narrated MP3 when there is one; otherwise the planned minutes.
	function amin(k) { var m = D.audios_mp3 && D.audios_mp3[k]; return m && m.min ? m.min : P.mente.audios[k].minutos; }

	/* ---------- HOY: one screen, straight to the point ---------- */
	function secHoy() {
		var lw = lastWeight(), w0 = D.start_weight, lost = (w0 && lw) ? w0 - lw : null, n = doneCount();
		var ch = weekChallenge(), wm = P.mente.semanas[week - 1], au = P.mente.audios[wm.audio];
		var h = '<section class="mf-sec is-on" id="sec-hoy">';
		h += '<div class="mf-hero2"><div class="mf-hero2-txt"><span class="mf-kicker">' + esc(fdate(today, true)) + ' · día ' + dayN + ' de 28</span><h1>Hola, ' + esc(D.name) + '</h1><p>' + esc(affirmation()) + '</p>'
			+ '<div class="mf-pills"><span>' + ic('flame') + '<b>' + G.racha + '</b> días seguidos</span>'
			+ (lost != null && !P.suave ? '<span>' + ic('scale') + '<b>−' + num(lost) + '</b> kg</span>' : '<span>' + ic('medal') + '<b>' + G.ganadas + '</b> insignias</span>')
			+ '<span>' + ic('star') + 'Nivel <b>' + G.nivel + '</b> ' + esc(G.nombre) + '</span></div></div>'
			+ '<div class="mf-hero2-ring">' + ring(n / 6, 132, 12, '#7fe0c9', '<text x="66" y="66" text-anchor="middle" class="mf-ring-big">' + n + '/6</text><text x="66" y="88" text-anchor="middle" class="mf-ring-sm">misiones</text>') + '</div></div>';

		h += '<div class="mf-tiles">';
		h += tile('water', 'drop', 'Agua', form.water + '<small>/' + waterGoal + ' vasos</small>', stepper('water', 20), form.water >= waterGoal);
		h += tile('meals', 'leaf', 'Comidas del plan', form.meals + '<small>/5</small>', stepper('meals', 5), form.meals >= 4);
		var sp = Math.min(100, Math.round(100 * (form.steps || 0) / D.stepgoal));
		h += tile('steps', 'steps', 'Pasos · meta ' + int(D.stepgoal), (form.steps ? int(form.steps) : '0'), '<div class="mf-tile-in"><input type="number" inputmode="numeric" min="0" max="60000" step="100" data-f="steps" value="' + (form.steps || '') + '" placeholder="Pasos de hoy" aria-label="Pasos"></div><div class="mf-bar mf-bar-sm"><i style="width:' + sp + '%"></i></div>', (form.steps || 0) >= D.stepgoal);
		var rest = todayWork[1] === 'Descanso';
		h += tile('workout', rest ? 'leaf' : 'dumbbell', rest ? 'Descanso activo' : 'Ejercicio', esc(todayWork[1]), '<button type="button" class="mf-tap" data-toggle="workout">' + (form.workout ? 'Hecho' : 'Marcar hecho') + '</button>', !!form.workout, 'is-tap');
		h += tile('audio', 'lotus', amin(wm.audio) + ' min · ' + au.momento, esc(au.titulo), '<div class="mf-tile-row"><button type="button" class="mf-tap mf-tap-play" data-audio="' + esc(wm.audio) + '">' + ic('play') + ' Escuchar</button><button type="button" class="mf-tap" data-toggle="audio">' + (form.audio ? 'Hecho' : 'Ya lo escuché') + '</button></div>', !!form.audio, 'is-tap');
		var mh = ''; MOODS.forEach(function (m, k) { mh += '<button type="button" class="mf-mood' + (form.mood === k + 1 ? ' is-on' : '') + '" data-mood="' + (k + 1) + '" title="' + m + '" aria-label="' + m + '"><i class="mf-face mf-face-' + (k + 1) + '"></i></button>'; });
		h += tile('mood', 'heart', '¿Cómo te sientes?', form.mood ? MOODS[form.mood - 1] : '—', '<div class="mf-moods">' + mh + '</div>', form.mood > 0);
		h += '</div>';
		/* guided videos right on Today, with one suggested for the day */
		if (VID.length) { h += '<div class="mf-card mf-hoy-vids">' + videoCards((dayN - 1) % VID.length) + '</div>'; }

		h += '<details class="mf-extra"' + (form.weight != null || form.sleep ? ' open' : '') + '><summary>' + ic('scale', 'mf-i mf-i-xs') + ' Peso y sueño <span class="mf-muted">(opcional)</span></summary><div class="mf-extra-b"><label>Peso<span class="mf-in"><input type="number" step="0.1" min="30" max="400" data-f="weight" value="' + (form.weight != null ? form.weight : '') + '" placeholder="' + (lw ? num(lw) : '0,0') + '"><span>kg</span></span></label><label>Dormí<span class="mf-in"><input type="number" min="0" max="14" step="0.5" data-f="sleep" value="' + (form.sleep || '') + '" placeholder="0"><span>horas</span></span></label></div>' + (P.suave ? '<p class="mf-small mf-muted">No hace falta pesarte: tu equipo te pesa en consulta.</p>' : '') + '</details>';

		h += '<div class="mf-save"><button type="button" class="mf-btn mf-btn-lg" id="mf-save"' + (D.readonly ? ' disabled' : '') + '>' + ic('check') + ' Guardar mi día</button><span class="mf-muted" id="mf-save-msg">' + (D.readonly ? 'Vista del equipo: solo lectura.' : (D.demo ? 'Demo: guarda y mira cómo sumas puntos.' : 'Cada misión suma puntos.')) + '</span></div>';

		var menu = P.nutricion.menu[dow];
		h += '<div class="mf-today"><div class="mf-card mf-today-c"><span class="mf-kicker">' + ic('plate', 'mf-i mf-i-xs') + ' Hoy comes</span><ul class="mf-menu-s">';
		mealNames.forEach(function (m) { h += '<li><b>' + esc(m) + '</b><span>' + esc(menu[m]) + '</span></li>'; });
		h += '</ul></div><div class="mf-card mf-today-c"><span class="mf-kicker">' + ic('run', 'mf-i mf-i-xs') + ' Hoy te mueves</span><h3>' + esc(todayWork[1]) + '</h3><p>' + esc(todayWork[2]) + '</p>';
		if (ch) { h += '<div class="mf-today-ch"><span>' + ic('trophy', 'mf-i mf-i-xs') + ' Reto: <b>' + esc(ch.titulo) + '</b></span><div class="mf-bar"><i style="width:' + Math.round(100 * ch.cuenta / ch.meta) + '%"></i></div><small>' + ch.cuenta + ' de ' + ch.meta + ' · +' + ch.xp + ' XP</small></div>'; }
		h += '</div>';
		if (D.message || D.next) {
			h += '<div class="mf-card mf-today-c mf-team-msg"><span class="mf-kicker">' + ic('team', 'mf-i mf-i-xs') + ' Tu equipo</span>' + (D.message ? '<p>' + esc(D.message) + '</p>' : '') + (D.next ? '<div class="mf-appt">' + ic('calendar') + '<span>Próxima cita<br><b>' + esc(fdate(D.next, true)) + '</b></span></div>' : '') + '</div>';
		}
		h += '</div></section>';
		return h;
	}

	/* ---------- MI PLAN: four cards ---------- */
	var menuDay = dow;
	function menuList(d) { var m = P.nutricion.menu[d]; return mealNames.map(function (k) { return '<li><b>' + esc(k) + '</b><span>' + esc(m[k]) + '</span></li>'; }).join(''); }
	function secPlan() {
		var n = P.nutricion, e = P.ejercicio, m = P.mente, wm = m.semanas[week - 1], g = P.genetica;
		var h = '<section class="mf-sec" id="sec-plan"><div class="mf-plan-head"><div><span class="mf-kicker">Validado por tu equipo · mes ' + D.month + '</span><h1>Mi plan</h1><p class="mf-muted">' + fdate(P.start) + ' – ' + fdate(P.end) + '</p></div><a class="mf-btn mf-btn-ghost mf-btn-sm" href="' + esc(D.print) + '" target="_blank" rel="noopener">' + ic('print') + ' PDF</a></div>';
		h += '<div class="mf-pgrid">';
		// Eat
		var kc = n.proteina_g * 4 + n.carbo_g * 4 + n.grasa_g * 9;
		h += '<div class="mf-card mf-pc mf-pc-eat"><div class="mf-pc-h"><span class="mf-pc-ic">' + ic('plate') + '</span><h2>Comer</h2></div><div class="mf-pc-kcal">' + donut([[n.proteina_g * 4, '#3ca297'], [n.carbo_g * 4, '#2a6698'], [n.grasa_g * 9, '#c98a12']], int(n.kcal), 'kcal al día') + '<ul class="mf-macros"><li><i style="background:#3ca297"></i>Proteína <b>' + n.proteina_g + ' g</b></li><li><i style="background:#2a6698"></i>Carbohidratos <b>' + n.carbo_g + ' g</b></li><li><i style="background:#c98a12"></i>Grasas <b>' + n.grasa_g + ' g</b></li><li>' + ic('drop', 'mf-i mf-i-xs') + 'Agua <b>' + num(n.agua_ml / 1000) + ' L</b></li></ul></div>';
		h += '<ul class="mf-rules">' + n.reglas.slice(0, 3).map(function (r) { return '<li>' + ic('check', 'mf-i mf-i-xs') + esc(r) + '</li>'; }).join('') + '</ul>';
		h += '<div class="mf-daychips" role="tablist">' + n.menu.map(function (d, i) { return '<button type="button" data-menu="' + i + '" class="' + (i === menuDay ? 'is-on' : '') + (i === dow ? ' is-today' : '') + '">' + esc(String(d.dia).slice(0, 3)) + '</button>'; }).join('') + '</div><ul class="mf-menu-s" id="mf-menu-day">' + menuList(menuDay) + '</ul>';
		h += '<details class="mf-more"><summary>Preferir y evitar</summary><ul class="mf-tags mf-tags-good">' + n.preferir.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul><ul class="mf-tags mf-tags-bad">' + n.evitar.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>' + (P.notas && P.notas.nutricion ? '<p class="mf-note">' + ic('team', 'mf-i mf-i-xs') + esc(P.notas.nutricion) + '</p>' : '') + '</details></div>';
		// Move
		var wk = e.semanas[week - 1];
		h += '<div class="mf-card mf-pc mf-pc-move"><div class="mf-pc-h"><span class="mf-pc-ic">' + ic('run') + '</span><h2>Moverme</h2><span class="mf-chip">Semana ' + week + '</span></div><p class="mf-pc-lead">' + esc(wk.enfoque) + '</p>';
		h += '<ol class="mf-week7">' + wk.dias.map(function (d, k) { var t = String(d[1]).split(' ')[0].toLowerCase(); return '<li class="t-' + esc(t) + (k === dow ? ' is-today' : '') + '" title="' + esc(d[2]) + '"><b>' + esc(String(d[0]).slice(0, 3)) + '</b><span>' + esc(d[1]) + '</span></li>'; }).join('') + '</ol>';
		h += '<div class="mf-mini3"><div><b>' + e.zona[0] + '–' + e.zona[1] + '</b><small>lpm, zona de quema</small></div><div><b>' + int(wk.pasos) + '</b><small>pasos al día</small></div><div><b>' + esc(e.aerobico.split(' (')[0]) + '</b><small>' + (e.bajo_impacto ? 'bajo impacto' : 'tu actividad') + '</small></div></div>';
		h += '<details class="mf-more"><summary>Mi circuito de fuerza y cuidados</summary><ol class="mf-ex">' + e.fuerza.map(function (f) { return '<li><b>' + esc(f[0]) + '</b><small>' + esc(f[1]) + '</small></li>'; }).join('') + '</ol><ul class="mf-list">' + e.cuidados.map(function (c) { return '<li>' + ic('alert', 'mf-i mf-i-xs') + esc(c) + '</li>'; }).join('') + '</ul>' + (P.notas && P.notas.ejercicio ? '<p class="mf-note">' + ic('team', 'mf-i mf-i-xs') + esc(P.notas.ejercicio) + '</p>' : '') + '</details></div>';
		// Mind
		h += '<div class="mf-card mf-pc mf-pc-mind"><div class="mf-pc-h"><span class="mf-pc-ic">' + ic('lotus') + '</span><h2>Mente</h2><span class="mf-chip">Semana ' + week + '</span></div><h3>' + esc(wm.titulo) + '</h3><p class="mf-pc-lead">' + esc(wm.tarea) + '</p>' + videoCards() + '<h3 class="mf-vh">' + ic('lotus', 'mf-i mf-i-xs') + ' Mis audios</h3><div class="mf-audios2">';
		Object.keys(m.audios).forEach(function (k) { var a = m.audios[k]; h += '<button type="button" class="mf-audio2' + (k === wm.audio ? ' is-week' : '') + '" data-audio="' + esc(k) + '"><span>' + ic('play') + '</span><b>' + esc(a.titulo) + '</b><small>' + a.minutos + ' min</small></button>'; });
		h += '</div><details class="mf-more"><summary>Mis 4 semanas</summary><ol class="mf-modules">' + m.semanas.map(function (w) { return '<li class="' + (w.semana < week ? 'is-done' : (w.semana === week ? 'is-on' : '')) + '"><b>' + w.semana + '</b><span><strong>' + esc(w.titulo) + '</strong><small>' + esc(w.objetivo) + '</small></span></li>'; }).join('') + '</ol>' + (P.notas && P.notas.mente ? '<p class="mf-note">' + ic('team', 'mf-i mf-i-xs') + esc(P.notas.mente) + '</p>' : '') + '</details></div>';
		// Medicine
		var nextC = P.citas.filter(function (c) { return c[0] >= today; }).slice(0, 2);
		h += '<div class="mf-card mf-pc mf-pc-med"><div class="mf-pc-h"><span class="mf-pc-ic">' + ic('pill') + '</span><h2>Medicina</h2></div>' + (P.medico ? '<p class="mf-pre">' + esc(P.medico) + '</p>' : '<p class="mf-muted">Tu médico no indicó fármacos este mes.</p>') + '<p class="mf-small mf-muted">Nunca cambies una dosis sin hablar con tu médico.</p>';
		h += '<div class="mf-dna-s">' + ic('dna', 'mf-i mf-i-xs') + '<span><b>' + esc(g.titulo) + '</b></span></div>';
		if (nextC.length) { h += '<ul class="mf-next">' + nextC.map(function (c) { return '<li>' + ic('calendar', 'mf-i mf-i-xs') + '<b>' + fdate(c[0]) + '</b><span>' + esc(c[1]) + '</span></li>'; }).join('') + '</ul>'; }
		h += '<details class="mf-more"><summary>Avisa a tu equipo si…</summary><ul class="mf-list">' + P.avisar.map(function (a) { return '<li>' + esc(a) + '</li>'; }).join('') + '</ul><p class="mf-small">' + esc(g.texto) + '</p></details></div>';
		return h + '</div></section>';
	}
	function donut(parts, big, small) {
		var tot = parts.reduce(function (a, p) { return a + p[0]; }, 0), r = 62, c = 2 * Math.PI * r, off = 0, s = '<svg class="mf-donut" viewBox="0 0 160 160">';
		parts.forEach(function (p) { var l = c * p[0] / tot; s += '<circle cx="80" cy="80" r="' + r + '" fill="none" stroke="' + p[1] + '" stroke-width="18" stroke-dasharray="' + (l - 2) + ' ' + (c - l + 2) + '" stroke-dashoffset="' + (-off) + '" transform="rotate(-90 80 80)"/>'; off += l; });
		return s + '<text x="80" y="80" text-anchor="middle" class="mf-donut-big">' + big + '</text><text x="80" y="100" text-anchor="middle" class="mf-donut-sm">' + small + '</text></svg>';
	}


	/* ---------- PROGRESO: a chart, three numbers ---------- */
	function secProgreso() {
		var lw = lastWeight(), w0 = D.start_weight, vs = D.visits, v0 = vs[0] || {}, vl = vs[vs.length - 1] || {};
		var h = '<section class="mf-sec" id="sec-progreso"><div class="mf-kpis mf-kpis3">';
		h += kpi('scale', 'Peso', lw ? num(lw) + ' kg' : '—', w0 && lw ? delta(lw - w0, ' kg', true) : '');
		h += kpi('run', 'Cintura', vl.cintura ? num(vl.cintura) + ' cm' : '—', v0.cintura && vl.cintura ? delta(vl.cintura - v0.cintura, ' cm', true) : '');
		h += kpi('calendar', 'Días registrados', D.rows.length, 'de ' + dayN + ' del plan');
		h += '</div><div class="mf-card"><div class="mf-card-h"><h2>Mi peso</h2>' + (P.objetivos.peso ? '<span class="mf-chip mf-chip-mint">Meta: ' + num(P.objetivos.peso[2]) + '–' + num(P.objetivos.peso[3]) + ' kg</span>' : '') + '</div>' + weightChart() + (P.suave ? '<p class="mf-muted mf-small">Lo que cuenta es la tendencia que revisamos en consulta, no el número de cada día.</p>' : '') + '</div>';
		h += '<div class="mf-grid"><div class="mf-card"><div class="mf-card-h"><h3>Pasos · 14 días</h3></div>' + stepsChart() + '</div><div class="mf-card"><div class="mf-card-h"><h3>Mi constancia</h3></div>' + heatmap() + '</div></div>';
		if (D.labs && D.labs.length) { h += '<details class="mf-card mf-more mf-more-card"><summary>Mis análisis del inicio</summary>' + labs() + '</details>'; }
		return h + '</section>';
	}
	function weightChart() {
		var pts = [];
		D.rows.forEach(function (r) { if (r.weight != null) { pts.push([r.day, r.weight]); } });
		D.visits.forEach(function (v) { if (v.peso) { pts.push([v.date, v.peso, 1]); } });
		pts.sort(function (a, b) { return a[0] < b[0] ? -1 : 1; });
		if (!pts.length) { return '<p class="mf-muted">Registra tu peso para ver tu curva.</p>'; }
		var W = 720, H = 260, L = 44, R = 14, T = 16, B = 30;
		var x0 = addDays(P.start, -3), x1 = P.end, span = diffDays(x0, x1);
		var w0 = D.start_weight || pts[0][1], gl = P.objetivos.peso;
		var lo = Math.min.apply(null, pts.map(function (p) { return p[1]; }).concat(gl ? [gl[2]] : [])) - 0.8;
		var hi = Math.max.apply(null, pts.map(function (p) { return p[1]; }).concat([w0])) + 0.8;
		function X(d) { return L + (W - L - R) * diffDays(x0, d) / span; }
		function Y(v) { return T + (H - T - B) * (hi - v) / (hi - lo); }
		var s = '<svg class="mf-chart" viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="Evolución del peso">';
		for (var g = Math.ceil(lo); g <= Math.floor(hi); g++) { s += '<line x1="' + L + '" x2="' + (W - R) + '" y1="' + Y(g) + '" y2="' + Y(g) + '" class="mf-grid-l"/><text x="' + (L - 8) + '" y="' + (Y(g) + 4) + '" text-anchor="end" class="mf-ax">' + g + '</text>'; }
		if (gl) {
			s += '<polygon class="mf-goal" points="' + X(P.start) + ',' + Y(w0) + ' ' + X(P.end) + ',' + Y(gl[3]) + ' ' + X(P.end) + ',' + Y(gl[2]) + ' ' + X(P.start) + ',' + Y(w0) + '"/>';
			s += '<text x="' + (X(P.end) - 6) + '" y="' + (Y(gl[3]) - 8) + '" text-anchor="end" class="mf-ax mf-ax-g">zona meta</text>';
		}
		var dd = '', ar = '';
		pts.forEach(function (p, i) { dd += (i ? 'L' : 'M') + X(p[0]).toFixed(1) + ' ' + Y(p[1]).toFixed(1); });
		ar = dd + 'L' + X(pts[pts.length - 1][0]).toFixed(1) + ' ' + (H - B) + 'L' + X(pts[0][0]).toFixed(1) + ' ' + (H - B) + 'Z';
		s += '<defs><linearGradient id="mfg" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#2a6698" stop-opacity=".28"/><stop offset="1" stop-color="#2a6698" stop-opacity="0"/></linearGradient></defs><path d="' + ar + '" fill="url(#mfg)"/><path d="' + dd + '" class="mf-line"/>';
		pts.forEach(function (p) { s += '<circle cx="' + X(p[0]) + '" cy="' + Y(p[1]) + '" r="' + (p[2] ? 5.5 : 3.2) + '" class="' + (p[2] ? 'mf-dot-v' : 'mf-dot') + '"><title>' + fdate(p[0]) + ': ' + num(p[1]) + ' kg' + (p[2] ? ' (consulta)' : '') + '</title></circle>'; });
		for (var k = 0; k <= 4; k++) { var d = addDays(P.start, k * 7 > 27 ? 27 : k * 7); s += '<text x="' + X(d) + '" y="' + (H - 8) + '" text-anchor="middle" class="mf-ax">' + fdate(d) + '</text>'; }
		var last = pts[pts.length - 1];
		s += '<g class="mf-tip"><rect x="' + (X(last[0]) - 34) + '" y="' + (Y(last[1]) - 34) + '" width="68" height="22" rx="11"/><text x="' + X(last[0]) + '" y="' + (Y(last[1]) - 19) + '" text-anchor="middle">' + num(last[1]) + ' kg</text></g>';
		return s + '</svg><div class="mf-legend"><span><i class="mf-lg-line"></i>Tu registro</span><span><i class="mf-lg-dot"></i>Consulta</span>' + (gl ? '<span><i class="mf-lg-goal"></i>Zona de la meta del mes</span>' : '') + '</div>';
	}

	function stepsChart() {
		var W = 360, H = 170, L = 8, B = 22, days = [];
		for (var i = 13; i >= 0; i--) { days.push(addDays(today, -i)); }
		var max = Math.max(D.stepgoal * 1.25, Math.max.apply(null, days.map(function (d) { return rowsBy[d] ? rowsBy[d].steps : 0; })));
		var bw = (W - 2 * L) / days.length, s = '<svg class="mf-chart" viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="Pasos">';
		var gy = 10 + (H - B - 10) * (1 - D.stepgoal / max);
		days.forEach(function (d, i) {
			var v = rowsBy[d] ? rowsBy[d].steps : 0, h = (H - B - 10) * v / max, ok = v >= Math.min(D.stepgoal, 10000);
			s += '<rect x="' + (L + i * bw + 3) + '" y="' + (H - B - h) + '" width="' + (bw - 6) + '" height="' + Math.max(h, 1) + '" rx="4" class="' + (ok ? 'mf-bar-ok' : 'mf-bar-no') + '"><title>' + fdate(d) + ': ' + int(v) + ' pasos</title></rect>';
			if (i % 2 === 0) { s += '<text x="' + (L + i * bw + bw / 2) + '" y="' + (H - 6) + '" text-anchor="middle" class="mf-ax">' + dt(d).getUTCDate() + '</text>'; }
		});
		s += '<line x1="' + L + '" x2="' + (W - L) + '" y1="' + gy + '" y2="' + gy + '" class="mf-goal-l"/><text x="' + (W - L) + '" y="' + (gy - 5) + '" text-anchor="end" class="mf-ax mf-ax-g">meta ' + int(D.stepgoal) + '</text>';
		return s + '</svg>';
	}

	function heatmap() {
		var h = '<div class="mf-heat">', wd = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];
		wd.forEach(function (x) { h += '<span class="mf-heat-h">' + x + '</span>'; });
		var startDow = (dt(P.start).getUTCDay() + 6) % 7;
		for (var e = 0; e < startDow; e++) { h += '<span></span>'; }
		for (var i = 0; i < 28; i++) {
			var d = addDays(P.start, i), r = rowsBy[d], lv = 0;
			if (r) { var sc = (r.water >= waterGoal) + (r.steps >= 6000) + (r.meals >= 4) + (r.workout ? 1 : 0) + (r.audio ? 1 : 0); lv = sc >= 4 ? 4 : (sc >= 3 ? 3 : (sc >= 1 ? 2 : 1)); }
			h += '<span class="mf-heat-c l' + lv + (d === today ? ' is-today' : '') + (d > today ? ' is-future' : '') + '" title="' + fdate(d) + '">' + dt(d).getUTCDate() + '</span>';
		}
		return h + '</div><div class="mf-legend"><span>Menos</span><i class="mf-heat-c l1"></i><i class="mf-heat-c l2"></i><i class="mf-heat-c l3"></i><i class="mf-heat-c l4"></i><span>Más misiones</span></div>';
	}

	function labs() {
		var h = '<div class="mf-labs">';
		D.labs.forEach(function (l) {
			var lo = l.lo, hi = l.hi, min = l.min, max = l.max, v = l.value;
			var pct = function (x) { return Math.max(0, Math.min(100, 100 * (x - min) / (max - min))); };
			h += '<div class="mf-lab ' + esc(l.estado) + '"><div class="mf-row mf-between"><b>' + esc(l.label) + '</b><span><b>' + num(v, l.dec == null ? 1 : l.dec) + '</b> ' + esc(l.unit) + '</span></div><div class="mf-labbar"><i class="mf-labok" style="left:' + pct(lo) + '%;width:' + (pct(hi) - pct(lo)) + '%"></i><i class="mf-labv" style="left:' + pct(v) + '%"></i></div><small>' + esc(l.nota) + '</small></div>';
		});
		return h + '</div>';
	}


	/* ---------- LOGROS ---------- */
	function secLogros() {
		var LV = ['Semilla', 'Brote', 'Impulso', 'Constancia', 'Fuerza', 'Transformación', 'Inspiración', 'Leyenda MAGEN'];
		var h = '<section class="mf-sec" id="sec-logros"><div class="mf-lvl-hero"><div class="mf-level-badge"><b>' + G.nivel + '</b><span>nivel</span></div><div><h2>' + esc(G.nombre) + '</h2>' + (G.siguiente ? '<p>' + int(G.falta) + ' puntos para <b>' + esc(G.siguiente) + '</b></p>' : '<p>Nivel máximo</p>') + '<div class="mf-bar"><i style="width:' + G.progreso + '%"></i></div></div></div><div class="mf-path">';
		LV.forEach(function (n, i) { h += '<div class="mf-node' + (i + 1 < G.nivel ? ' is-done' : (i + 1 === G.nivel ? ' is-on' : '')) + '"><b>' + (i + 1) + '</b><span>' + esc(n) + '</span></div>'; });
		h += '</div><div class="mf-kpis mf-kpis3">' + kpi('star', 'Puntos', int(G.xp), 'XP') + kpi('flame', 'Racha', G.racha + ' días', 'mejor: ' + G.mejor) + kpi('medal', 'Insignias', G.ganadas + ' de ' + G.insignias.length, '') + '</div>';
		h += '<div class="mf-card"><h2>Retos del mes</h2><div class="mf-challenges">';
		G.retos.forEach(function (c) { h += '<div class="mf-ch ' + c.estado + '"><span class="mf-kicker">Semana ' + c.semana + ' · ' + ({ activo: 'en curso', logrado: 'logrado', cerrado: 'cerrado', proximo: 'próximo' })[c.estado] + '</span><b>' + esc(c.titulo) + '</b><div class="mf-bar"><i style="width:' + Math.round(100 * c.cuenta / c.meta) + '%"></i></div><span class="mf-row mf-between"><span>' + c.cuenta + '/' + c.meta + '</span><b>+' + c.xp + ' XP</b></span></div>'; });
		h += '</div></div><div class="mf-card"><h2>Insignias</h2><div class="mf-badges">';
		G.insignias.forEach(function (b) { h += '<div class="mf-badge' + (b.fecha ? ' is-on' : '') + '" title="' + esc(b.texto) + '"><span>' + ic(b.icono) + '</span><b>' + esc(b.nombre) + '</b><small>' + (b.fecha ? fdate(b.fecha) : 'por ganar') + '</small></div>'; });
		return h + '</div></div></section>';
	}

	/* ---------- render & events ---------- */
	function player() {
		return '<div class="mf-player" id="mf-player" hidden><canvas class="mf-p-orb" id="mf-p-orb" aria-hidden="true"></canvas><div class="mf-player-b"><span class="mf-kicker" id="mf-p-when"></span><h3 id="mf-p-title"></h3><p id="mf-p-line" class="mf-p-line"></p><div class="mf-bar"><i id="mf-p-bar" style="width:0"></i></div><div class="mf-row"><button type="button" class="mf-btn mf-btn-sm" id="mf-p-stop">' + ic('stop') + ' Detener</button><label class="mf-toggle"><input type="checkbox" id="mf-p-pad" checked><span></span>Sonido relajante</label><label class="mf-toggle"><input type="checkbox" id="mf-p-bin" checked><span></span>Ondas binaurales</label></div></div><button type="button" class="mf-p-x" id="mf-p-x" aria-label="Cerrar">×</button></div>';
	}
	function render(tab) {
		root.innerHTML = secHoy() + secPlan() + secProgreso() + secLogros() + player() + '<div class="mf-toast" id="mf-toast" role="status"></div><canvas id="mf-confetti" aria-hidden="true"></canvas>';
		show(tab || (location.hash || '#hoy').slice(1));
		bind();
	}
	function show(tab) {
		if (tab === 'mente') { tab = 'plan'; }
		if (!document.getElementById('sec-' + tab)) { tab = 'hoy'; }
		document.querySelectorAll('.mf-sec').forEach(function (s) { s.classList.toggle('is-on', s.id === 'sec-' + tab); });
		document.querySelectorAll('.mf-tabs a').forEach(function (a) { a.classList.toggle('is-on', a.getAttribute('data-tab') === tab); });
	}
	document.querySelectorAll('.mf-tabs a').forEach(function (a) {
		a.addEventListener('click', function (e) { e.preventDefault(); var t = a.getAttribute('data-tab'); history.replaceState(null, '', '#' + t); show(t); window.scrollTo({ top: 0, behavior: 'smooth' }); });
	});

	function bind() {
		root.querySelectorAll('[data-inc]').forEach(function (b) { b.onclick = function () { var k = b.getAttribute('data-inc'); form[k] = Math.min(+b.getAttribute('data-max'), (form[k] || 0) + 1); refreshHoy(); }; });
		root.querySelectorAll('[data-dec]').forEach(function (b) { b.onclick = function () { var k = b.getAttribute('data-dec'); form[k] = Math.max(0, (form[k] || 0) - 1); refreshHoy(); }; });
		root.querySelectorAll('[data-toggle]').forEach(function (b) { b.onclick = function () { var k = b.getAttribute('data-toggle'); form[k] = form[k] ? 0 : 1; refreshHoy(); }; });
		root.querySelectorAll('[data-mood]').forEach(function (b) { b.onclick = function () { form.mood = +b.getAttribute('data-mood'); refreshHoy(); }; });
		root.querySelectorAll('input[data-f]').forEach(function (i) {
			i.onchange = function () { var f = i.getAttribute('data-f'); form[f] = i.value === '' ? (f === 'weight' ? null : 0) : +i.value; if (f === 'steps') { refreshHoy(); } };
		});
		var sv = document.getElementById('mf-save'); if (sv) { sv.onclick = save; }
		root.querySelectorAll('[data-menu]').forEach(function (b) { b.onclick = function () { menuDay = +b.getAttribute('data-menu'); root.querySelectorAll('[data-menu]').forEach(function (x) { x.classList.toggle('is-on', x === b); }); document.getElementById('mf-menu-day').innerHTML = menuList(menuDay); }; });
		root.querySelectorAll('[data-audio]').forEach(function (b) { b.onclick = function () { play(b.getAttribute('data-audio')); }; });
		var st = document.getElementById('mf-p-stop'); if (st) { st.onclick = stop; }
		var px = document.getElementById('mf-p-x'); if (px) { px.onclick = function () { stop(); document.getElementById('mf-player').hidden = true; }; }
		root.querySelectorAll('[data-video]').forEach(function (b) { b.onclick = function () { openVideo(+b.getAttribute('data-video')); }; });
		thumbs();
	}
	function refreshHoy() {
		var y = window.scrollY, sec = document.getElementById('sec-hoy'), tmp = document.createElement('div');
		var on = sec.classList.contains('is-on'); tmp.innerHTML = secHoy(); tmp.firstChild.classList.toggle('is-on', on); sec.replaceWith(tmp.firstChild); bind(); window.scrollTo(0, y);
	}

	function toast(msg) { var t = document.getElementById('mf-toast'); t.innerHTML = msg; t.classList.add('is-on'); clearTimeout(toast.t); toast.t = setTimeout(function () { t.classList.remove('is-on'); }, 4200); }

	function save() {
		if (D.readonly) { return; }
		var b = document.getElementById('mf-save'); b.disabled = true;
		var fd = new FormData();
		fd.append('action', D.demo ? 'magen_fit_demo_checkin' : 'magen_fit_checkin'); fd.append('nonce', D.nonce); fd.append('day', today);
		if (D.demo) { fd.append('demo', D.demo); }
		['weight', 'water', 'steps', 'meals', 'mood', 'sleep'].forEach(function (k) { fd.append(k, form[k] == null ? '' : form[k]); });
		if (form.workout) { fd.append('workout', 1); }
		if (form.audio) { fd.append('audio', 1); }
		fetch(D.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (res) {
			b.disabled = false;
			if (!res.success) { toast((res.data && res.data.message) || 'No se pudo guardar.'); return; }
			var lvl = res.data.levelup, gained = res.data.gained, nb = res.data.badges;
			G = res.data.game; D.rows = res.data.rows; indexRows(); cur = rowsBy[today] || cur; cur.updated = 1;
			var tab = (document.querySelector('.mf-sec.is-on') || {}).id; render(tab ? tab.replace('sec-', '') : 'hoy');
			var msg = (D.demo ? '<b>¡Así se ve un día guardado!</b> (demo, no se guarda) ' : '<b>¡Día guardado!</b> ') + (gained > 0 ? '+' + gained + ' puntos' : 'Sigue así.');
			if (nb && nb.length) { msg += '<br>' + ic('medal', 'mf-i mf-i-xs') + ' Nueva insignia: <b>' + esc(nb.map(function (x) { return x.nombre; }).join(', ')) + '</b>'; }
			if (lvl) { msg += '<br>' + ic('crown', 'mf-i mf-i-xs') + ' ¡Subiste al nivel ' + G.nivel + ': <b>' + esc(G.nombre) + '</b>!'; }
			toast(msg);
			if (gained > 0 || lvl || (nb && nb.length)) { confetti(); }
		}).catch(function () { b.disabled = false; toast('Sin conexión. Inténtalo de nuevo.'); });
	}

	/* ---------- guided audio (browser voice + hypnotic soundscape, no external service) ---------- */
	var speaking = null, snd = null, actx = null, orbRaf = 0;
	var SCAPE = { porque: { hz: 10, base: 98, visual: 'breath', color: ['#ffd479', '#2e2457'] }, ola: { hz: 6, base: 87, visual: 'waves', color: ['#7fe0c9', '#13315c'] }, calma: { hz: 7, base: 92, visual: 'breath', color: ['#9be7b0', '#13315c'] }, sueno: { hz: 4, base: 73, visual: 'stars', color: ['#c6b8ff', '#0b1430'] }, futuro: { hz: 6, base: 82, visual: 'mandala', color: ['#ffd479', '#1d1840'] } };
	// Warmest voice the device has: natural/neural voices first, Latin American Spanish before Spain.
	function voice() {
		var vs = window.speechSynthesis ? speechSynthesis.getVoices() : [], best = null, top = -1;
		vs.forEach(function (v) {
			if (!/^es/i.test(v.lang)) { return; }
			var sc = 0, n = v.name || '';
			if (/natural|neural|online|premium|enhanced|mejorad/i.test(n)) { sc += 8; }
			if (/google/i.test(n)) { sc += 4; }
			if (/paulina|m[oó]nica|dalia|elvira|sabina|paloma|marisol|helena|salom[eé]|larissa|ximena|camila|elena|lupe|isabela/i.test(n)) { sc += 3; }
			if (/^es(-|_)(419|MX|US|VE|CO|AR)/i.test(v.lang)) { sc += 2; }
			if (v.localService === false) { sc += 1; }
			if (sc > top) { top = sc; best = v; }
		});
		return best;
	}
	function audioCtx() {
		var C = window.AudioContext || window.webkitAudioContext; if (!C) { return null; }
		if (!actx) { try { actx = new C(); } catch (e) { actx = null; } }
		if (actx && actx.state === 'suspended') { actx.resume(); }
		return actx;
	}
	function startSound(sc, binaural) {
		stopSound();
		var c = audioCtx(); if (!c || !window.MagenHypno) { return; }
		snd = MagenHypno.Sound(c, { base: sc.base, hz: sc.hz, binaural: binaural, level: 0.8 });
	}
	function stopSound() { if (snd) { snd.stop(1.8); snd = null; } }
	function bell() { if (snd) { snd.bell(); } }
	function say(txt, rate, done) {
		if (!window.speechSynthesis) { setTimeout(done, Math.max(3500, txt.length * 75)); return; }
		var u = new SpeechSynthesisUtterance(txt); var v = voice(); if (v) { u.voice = v; u.lang = v.lang; } else { u.lang = 'es-ES'; }
		u.rate = rate; u.pitch = 0.96; u.volume = 0.95;
		var ok = false; function fin() { if (!ok) { ok = true; done(); } }
		u.onend = fin; u.onerror = function () { setTimeout(fin, Math.max(3000, txt.length * 60)); };
		speechSynthesis.speak(u);
	}
	function orb(canvas, spec) {
		cancelAnimationFrame(orbRaf);
		if (!canvas || !window.MagenHypno) { return; }
		var x = canvas.getContext('2d'), t0 = performance.now();
		(function f(now) { var r = Math.min(2, window.devicePixelRatio || 1), w = canvas.clientWidth, h = canvas.clientHeight; if (canvas.width !== w * r) { canvas.width = w * r; canvas.height = h * r; } MagenHypno.draw(x, canvas.width, canvas.height, (now - t0) / 1000, spec); orbRaf = requestAnimationFrame(f); })(t0);
	}
	function sentences(b) { return b.split(/(?<=[.?!…])\s+(?=[«¿¡A-ZÁÉÍÓÚÑ0-9])/).filter(Boolean); }
	function play(key) {
		var a = P.mente.audios[key]; if (!a) { return; }
		stop();
		var sc = SCAPE[key] || SCAPE.calma, mp3 = D.audios_mp3 && D.audios_mp3[key];
		var pl = document.getElementById('mf-player'); pl.hidden = false; pl.classList.toggle('is-mp3', !!mp3);
		document.getElementById('mf-p-title').textContent = a.titulo;
		document.getElementById('mf-p-when').textContent = amin(key) + ' min · ' + (mp3 ? 'voz cálida · ' : '') + a.momento;
		var parts = a.texto.split('[p]').map(function (s) { return s.trim(); }).filter(Boolean), i = 0, line = document.getElementById('mf-p-line'), bar = document.getElementById('mf-p-bar');
		speaking = { key: key, stop: false };
		var me = speaking;
		orb(document.getElementById('mf-p-orb'), sc);
		pl.classList.add('is-playing');
		function finish() {
			pl.classList.remove('is-playing'); stopSound(); line.textContent = 'Terminaste. Junta el pulgar y el índice y llévate esta calma contigo.';
			if (!form.audio && !D.readonly) { form.audio = 1; refreshHoy(); save(); }
		}
		if (mp3) {
			// Pre-rendered narration (warm voice + enveloping soundscape already mixed): captions follow the timeline.
			var au = new Audio(mp3.src), tl = mp3.lines || [];
			me.audio = au; line.textContent = 'Busca una postura cómoda. Mejor con audífonos.';
			au.ontimeupdate = function () {
				var t = au.currentTime, k = -1;
				for (var j = 0; j < tl.length && j < parts.length; j++) { if (t >= tl[j][0] - 0.3) { k = j; } }
				if (k >= 0 && line.getAttribute('data-k') !== String(k)) { line.setAttribute('data-k', k); line.textContent = parts[k]; }
				if (au.duration) { bar.style.width = Math.round(100 * t / au.duration) + '%'; }
			};
			au.onended = function () { if (!me.stop) { finish(); } };
			au.play().catch(function () { line.textContent = 'Toca «Escuchar» otra vez para empezar.'; });
			return;
		}
		if (document.getElementById('mf-p-pad').checked) { startSound(sc, document.getElementById('mf-p-bin').checked); }
		function next() {
			if (me.stop) { return; }
			if (i >= parts.length) { finish(); return; }
			var txt = parts[i], ss = sentences(txt), j = 0; line.textContent = txt; bar.style.width = Math.round(100 * (i + 1) / parts.length) + '%'; i++;
			(function one() {
				if (me.stop) { return; }
				if (j >= ss.length) { bell(); setTimeout(next, 3600); return; }
				say(ss[j++], 0.84, function () { setTimeout(one, 650); });
			})();
		}
		setTimeout(next, 2400);
	}
	function stop() { if (speaking) { speaking.stop = true; if (speaking.audio) { speaking.audio.pause(); speaking.audio = null; } } if (window.speechSynthesis) { speechSynthesis.cancel(); } stopSound(); cancelAnimationFrame(orbRaf); var pl = document.getElementById('mf-player'); if (pl) { pl.classList.remove('is-playing'); } }

	/* ---------- guided videos: hypnotic visuals + voice + soundscape, built from the analysis ---------- */
	var VID = (P.mente.videos || []);
	function vidMins(v) { var s = 4; v.lineas.forEach(function (l) { s += l[0].split(' ').length / 2.1 + (l[1] || 3) + 1.5; }); return Math.max(1, Math.round(s / 60)); }
	function videoCards(hl) {
		if (!VID.length) { return ''; }
		return '<h3 class="mf-vh">' + ic('play', 'mf-i mf-i-xs') + ' Mis videos guiados</h3><div class="mf-vids">' + VID.map(function (v, k) {
			return '<button type="button" class="mf-vid' + (k === hl ? ' is-today' : '') + '" data-video="' + k + '"><canvas class="mf-vid-c" data-vthumb="' + k + '" aria-hidden="true"></canvas><span class="mf-vid-play">' + ic('play') + '</span>' + (k === hl ? '<em class="mf-vid-tag">Video de hoy</em>' : '') + '<b>' + esc(v.titulo) + '</b><small>' + vidMins(v) + ' min</small></button>';
		}).join('') + '</div>';
	}
	function thumbs() {
		if (!window.MagenHypno) { return; }
		root.querySelectorAll('[data-vthumb]').forEach(function (c) { var v = VID[+c.getAttribute('data-vthumb')]; c.width = 320; c.height = 180; MagenHypno.draw(c.getContext('2d'), 320, 180, 7.5, v); });
	}
	var vrun = null;
	function openVideo(k) {
		var v = VID[k]; if (!v) { return; }
		stop(); closeVideo();
		var mp4 = D.videos_mp4 && D.videos_mp4[v.id];
		var o = document.createElement('div'); o.className = 'mf-vplayer'; o.id = 'mf-vplayer';
		o.innerHTML = (mp4 ? '<video class="mf-v-mp4" src="' + esc(mp4) + '" playsinline preload="metadata"></video>' : '<canvas class="mf-v-canvas"></canvas>')
			+ '<div class="mf-v-top"><b>' + esc(v.titulo) + '</b><button type="button" class="mf-v-x" aria-label="Cerrar">×</button></div>'
			+ '<p class="mf-v-cap" aria-live="polite"></p>'
			+ '<div class="mf-v-intro"><span class="mf-kicker">Video guiado · ' + vidMins(v) + ' min</span><h2>' + esc(v.titulo) + '</h2><p>' + esc(v.por) + '</p><button type="button" class="mf-btn mf-btn-lg mf-v-go">' + ic('play') + ' Empezar</button>'
			+ (mp4 ? '' : '<label class="mf-toggle"><input type="checkbox" class="mf-v-bin" checked><span></span>Ondas binaurales (mejor con audífonos)</label>')
			+ '<small>Siéntate o acuéstate en un lugar tranquilo. No lo veas mientras manejas. Las imágenes se mueven despacio y sin destellos; si tienes epilepsia, consulta antes con tu médico. Es apoyo para relajarte y motivarte, no un tratamiento.</small></div>'
			+ '<div class="mf-v-bar"><i></i></div>';
		document.body.appendChild(o); document.body.classList.add('mf-noscroll');
		o.querySelector('.mf-v-x').onclick = closeVideo;
		var cap = o.querySelector('.mf-v-cap'), barI = o.querySelector('.mf-v-bar i');
		vrun = { stop: false, raf: 0 };
		var me = vrun;
		if (mp4) {
			var ve = o.querySelector('video');
			o.querySelector('.mf-v-go').onclick = function () { o.classList.add('is-on'); ve.play(); };
			ve.ontimeupdate = function () { barI.style.width = (100 * ve.currentTime / (ve.duration || 1)) + '%'; };
			ve.onended = function () { doneVideo(o, cap); };
			return;
		}
		var cv = o.querySelector('canvas'), x = cv.getContext('2d'), t0 = performance.now();
		(function f(now) {
			if (me.stop) { return; }
			var r = Math.min(2, window.devicePixelRatio || 1), w = cv.clientWidth, h = cv.clientHeight;
			if (cv.width !== Math.round(w * r)) { cv.width = Math.round(w * r); cv.height = Math.round(h * r); }
			MagenHypno.draw(x, cv.width, cv.height, (now - t0) / 1000, v); me.raf = requestAnimationFrame(f);
		})(t0);
		o.querySelector('.mf-v-go').onclick = function () {
			o.classList.add('is-on');
			startSound(v, o.querySelector('.mf-v-bin').checked);
			var i = 0, n = v.lineas.length;
			function next() {
				if (me.stop) { return; }
				if (i >= n) { setTimeout(function () { if (!me.stop) { doneVideo(o, cap); } }, 4000); return; }
				var l = v.lineas[i++]; cap.classList.remove('is-on');
				setTimeout(function () {
					if (me.stop) { return; }
					cap.textContent = l[0]; cap.classList.add('is-on'); barI.style.width = Math.round(100 * i / n) + '%';
					say(l[0], 0.78, function () { if (me.stop) { return; } bell(); setTimeout(next, (l[1] || 3) * 1000); });
				}, 600);
			}
			setTimeout(next, 3500);
		};
	}
	function doneVideo(o, cap) {
		stopSound(); cap.textContent = 'Terminaste. Llévate esta calma contigo.'; cap.classList.add('is-on');
		if (!form.audio && !D.readonly) { form.audio = 1; refreshHoy(); save(); }
	}
	function closeVideo() {
		if (vrun) { vrun.stop = true; cancelAnimationFrame(vrun.raf); vrun = null; }
		if (window.speechSynthesis) { speechSynthesis.cancel(); }
		stopSound();
		var o = document.getElementById('mf-vplayer'); if (o) { o.remove(); }
		document.body.classList.remove('mf-noscroll');
	}
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeVideo(); } });

	/* ---------- confetti ---------- */
	function confetti() {
		var c = document.getElementById('mf-confetti'); if (!c || window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
		var x = c.getContext('2d'), W = c.width = innerWidth, H = c.height = innerHeight, cols = ['#3ca297', '#7fe0c9', '#2a6698', '#c98a12', '#ffffff'], ps = [];
		for (var i = 0; i < 140; i++) { ps.push({ x: W / 2 + (Math.random() - 0.5) * 200, y: H * 0.35, vx: (Math.random() - 0.5) * 12, vy: -Math.random() * 12 - 4, r: Math.random() * 6 + 3, c: cols[i % cols.length], a: Math.random() * 6, s: (Math.random() - 0.5) * 0.3 }); }
		var t = 0; c.style.display = 'block';
		(function f() { x.clearRect(0, 0, W, H); ps.forEach(function (p) { p.vy += 0.32; p.x += p.vx; p.y += p.vy; p.a += p.s; x.save(); x.translate(p.x, p.y); x.rotate(p.a); x.fillStyle = p.c; x.fillRect(-p.r / 2, -p.r / 2, p.r, p.r * 0.6); x.restore(); }); if (++t < 120) { requestAnimationFrame(f); } else { x.clearRect(0, 0, W, H); c.style.display = 'none'; } })();
	}

	if (window.speechSynthesis) { speechSynthesis.onvoiceschanged = function () {}; }
	render();
})();
