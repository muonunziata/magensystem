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

	/* ---------- sections ---------- */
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

	function secHoy() {
		var lw = lastWeight(), w0 = D.start_weight, lost = (w0 && lw) ? w0 - lw : null;
		var ch = weekChallenge();
		var h = '<section class="mf-sec is-on" id="sec-hoy">';
		h += '<div class="mf-hello"><div class="mf-hello-main"><span class="mf-kicker">' + esc(fdate(today, true)) + ' · Mes ' + D.month + '</span><h1>Hola, ' + esc(D.name) + '</h1><p class="mf-aff">' + ic('sparkle') + '<span>' + esc(affirmation()) + '</span></p>'
			+ '<div class="mf-hello-stats"><div><b>' + G.racha + '</b><span>' + ic('flame') + ' días de racha</span></div><div><b>' + (lost != null && !P.suave ? '−' + num(lost) + ' kg' : G.ganadas) + '</b><span>' + (lost != null && !P.suave ? ic('scale') + ' desde el inicio' : ic('medal') + ' insignias') + '</span></div><div><b>' + int(G.xp) + '</b><span>' + ic('star') + ' puntos XP</span></div></div></div>'
			+ '<div class="mf-hello-ring">' + ring(dayN / 28, 150, 12, '#7fe0c9', '<text x="75" y="70" text-anchor="middle" class="mf-ring-big">' + dayN + '</text><text x="75" y="92" text-anchor="middle" class="mf-ring-sm">de 28 días</text>') + '</div></div>';

		h += '<div class="mf-level"><div class="mf-level-badge"><b>' + G.nivel + '</b><span>nivel</span></div><div class="mf-level-info"><div class="mf-level-row"><strong>' + esc(G.nombre) + '</strong>' + (G.siguiente ? '<span>' + int(G.falta) + ' XP para <b>' + esc(G.siguiente) + '</b></span>' : '<span>Nivel máximo</span>') + '</div><div class="mf-bar"><i style="width:' + G.progreso + '%"></i></div></div></div>';

		h += '<div class="mf-grid">';
		// Check-in
		h += '<div class="mf-card mf-checkin"><div class="mf-card-h"><h2>Mis misiones de hoy</h2><span class="mf-chip">' + (cur.updated || rowsBy[today] ? 'Registrado' : 'Pendiente') + '</span></div>';
		h += mission('scale', 'Peso de hoy', P.suave ? 'Opcional. Tu equipo te pesa en consulta.' : 'Opcional: en ayunas, tras ir al baño.', '<div class="mf-in"><input type="number" step="0.1" min="30" max="400" data-f="weight" value="' + (form.weight != null ? form.weight : '') + '" placeholder="' + (lw ? num(lw) : '0,0') + '"><span>kg</span></div>', form.weight != null);
		var drops = ''; for (var i = 1; i <= Math.max(waterGoal, 8); i++) { drops += '<button type="button" class="mf-drop' + (i <= form.water ? ' is-on' : '') + '" data-water="' + i + '" aria-label="' + i + ' vasos">' + ic('drop') + '</button>'; }
		h += mission('drop', 'Agua', form.water + ' de ' + waterGoal + ' vasos', '<div class="mf-drops">' + drops + '</div>', form.water >= waterGoal);
		var sp = Math.min(100, Math.round(100 * (form.steps || 0) / D.stepgoal));
		h += mission('steps', 'Pasos', 'Meta de la semana ' + week + ': ' + int(D.stepgoal), '<div class="mf-in"><input type="number" min="0" max="60000" step="100" data-f="steps" value="' + (form.steps || '') + '" placeholder="0"><span>pasos</span></div><div class="mf-bar mf-bar-sm"><i style="width:' + sp + '%"></i></div>', form.steps >= D.stepgoal);
		var chips = ''; mealNames.forEach(function (m, k) { chips += '<button type="button" class="mf-meal' + (k < form.meals ? ' is-on' : '') + '" data-meal="' + (k + 1) + '">' + ic('check', 'mf-i mf-i-xs') + esc(m) + '</button>'; });
		h += mission('leaf', 'Comidas del plan', form.meals + ' de 5', '<div class="mf-meals">' + chips + '</div>', form.meals >= 4);
		h += mission('dumbbell', 'Entrenamiento: ' + todayWork[1], todayWork[2], toggle('workout', todayWork[1] === 'Descanso' ? 'Hice mi descanso activo' : 'Completado'), !!form.workout);
		var wm = P.mente.semanas[week - 1], au = P.mente.audios[wm.audio];
		h += mission('lotus', 'Audio: ' + au.titulo, au.minutos + ' min · ' + au.momento, '<div class="mf-row"><button type="button" class="mf-btn mf-btn-sm" data-goaudio="' + esc(wm.audio) + '">' + ic('play') + ' Escuchar</button>' + toggle('audio', 'Escuchado') + '</div>', !!form.audio);
		var moods = ['Muy mal', 'Mal', 'Normal', 'Bien', 'Muy bien'], mh = '';
		moods.forEach(function (m, k) { mh += '<button type="button" class="mf-mood' + (form.mood === k + 1 ? ' is-on' : '') + '" data-mood="' + (k + 1) + '" title="' + m + '"><i class="mf-face mf-face-' + (k + 1) + '"></i><span>' + m + '</span></button>'; });
		h += mission('heart', '¿Cómo te sientes?', 'Tu ánimo también cuenta', '<div class="mf-moods">' + mh + '</div>', form.mood > 0);
		h += mission('moon', 'Sueño de anoche', 'Meta: 7 horas o más', '<div class="mf-in"><input type="number" min="0" max="14" step="0.5" data-f="sleep" value="' + (form.sleep || '') + '" placeholder="0"><span>horas</span></div>', form.sleep >= 7);
		h += '<div class="mf-save"><button type="button" class="mf-btn mf-btn-lg" id="mf-save"' + (D.readonly ? ' disabled' : '') + '>' + ic('check') + ' Guardar mi día</button><span class="mf-muted" id="mf-save-msg">' + (D.readonly ? 'Vista del equipo: solo lectura.' : (D.demo ? 'Demo: prueba a guardar y mira cómo sumas XP.' : 'Cada misión suma XP.')) + '</span></div></div>';

		// Side column
		h += '<div class="mf-col">';
		if (ch) {
			h += '<div class="mf-card mf-challenge"><span class="mf-kicker">Reto de la semana ' + week + '</span><h3>' + ic('trophy') + esc(ch.titulo) + '</h3><p>' + esc(ch.texto) + '</p><div class="mf-bar"><i style="width:' + Math.round(100 * ch.cuenta / ch.meta) + '%"></i></div><div class="mf-row mf-between"><span>' + ch.cuenta + ' de ' + ch.meta + '</span><b>+' + ch.xp + ' XP</b></div></div>';
		}
		var menu = P.nutricion.menu[dow];
		h += '<div class="mf-card"><div class="mf-card-h"><h3>' + ic('plate') + 'Menú de hoy</h3><span class="mf-chip">' + int(P.nutricion.kcal) + ' kcal</span></div><ul class="mf-menu">';
		mealNames.forEach(function (m) { h += '<li><b>' + esc(m) + '</b><span>' + esc(menu[m]) + '</span></li>'; });
		h += '</ul></div>';
		if (D.message || D.next) {
			h += '<div class="mf-card mf-team-msg"><h3>' + ic('team') + 'Tu equipo</h3>' + (D.message ? '<p>' + esc(D.message) + '</p>' : '') + (D.next ? '<div class="mf-appt">' + ic('calendar') + '<span>Próxima cita<br><b>' + esc(fdate(D.next, true)) + '</b></span></div>' : '') + '</div>';
		}
		h += '</div></div></section>';
		return h;
	}

	function mission(icon, title, sub, control, done) {
		return '<div class="mf-mission' + (done ? ' is-done' : '') + '"><span class="mf-mi">' + ic(icon) + '</span><div class="mf-mbody"><div class="mf-mt"><b>' + esc(title) + '</b><small>' + esc(sub) + '</small></div>' + control + '</div><span class="mf-tick">' + ic('check') + '</span></div>';
	}
	function toggle(f, label) { return '<label class="mf-toggle"><input type="checkbox" data-f="' + f + '"' + (form[f] ? ' checked' : '') + '><span></span>' + esc(label) + '</label>'; }

	/* ---------- progress ---------- */
	function secProgreso() {
		var lw = lastWeight(), w0 = D.start_weight, vs = D.visits, v0 = vs[0] || {}, vl = vs[vs.length - 1] || {};
		var h = '<section class="mf-sec" id="sec-progreso"><div class="mf-kpis">';
		h += kpi('scale', 'Peso', lw ? num(lw) + ' kg' : '—', w0 && lw ? delta(lw - w0, ' kg', true) + ' · ' + num(100 * (lw - w0) / w0) + ' %' : '');
		h += kpi('run', 'Cintura', vl.cintura ? num(vl.cintura) + ' cm' : '—', v0.cintura && vl.cintura ? delta(vl.cintura - v0.cintura, ' cm', true) : '');
		h += kpi('flame', 'Grasa corporal', vl.grasa ? num(vl.grasa) + ' %' : '—', v0.grasa && vl.grasa ? delta(vl.grasa - v0.grasa, ' puntos', true) : '');
		h += kpi('dumbbell', 'Masa muscular', vl.musculo ? num(vl.musculo) + ' kg' : '—', v0.musculo && vl.musculo ? delta(vl.musculo - v0.musculo, ' kg', false) : '');
		h += '</div><div class="mf-grid mf-grid-chart">';
		h += '<div class="mf-card mf-wide"><div class="mf-card-h"><h2>Mi peso</h2>' + (P.objetivos.peso ? '<span class="mf-chip mf-chip-mint">Meta del mes: ' + num(P.objetivos.peso[2]) + '–' + num(P.objetivos.peso[3]) + ' kg</span>' : '') + '</div>' + weightChart() + (P.suave ? '<p class="mf-muted mf-small">En tu plan el foco son los hábitos: el peso sube y baja cada día; lo que cuenta es la tendencia que revisamos en consulta.</p>' : '') + '</div>';
		h += '<div class="mf-card"><div class="mf-card-h"><h3>Pasos de los últimos 14 días</h3></div>' + stepsChart() + '</div>';
		h += '<div class="mf-card"><div class="mf-card-h"><h3>Constancia del mes</h3><span class="mf-chip">' + D.rows.length + ' días registrados</span></div>' + heatmap() + '</div>';
		if (vs.length > 1) { h += '<div class="mf-card"><div class="mf-card-h"><h3>Composición corporal</h3></div>' + compTable() + '</div>'; }
		if (D.labs && D.labs.length) { h += '<div class="mf-card"><div class="mf-card-h"><h3>Mis análisis</h3><span class="mf-chip">inicio del programa</span></div>' + labs() + '</div>'; }
		h += '</div></section>';
		return h;
	}
	function kpi(icon, label, val, sub) { return '<div class="mf-kpi"><span class="mf-mi">' + ic(icon) + '</span><div><small>' + esc(label) + '</small><b>' + val + '</b><em>' + sub + '</em></div></div>'; }
	function delta(v, unit, downGood) { var good = downGood ? v < 0 : v > 0; return '<span class="' + (Math.abs(v) < 0.05 ? '' : (good ? 'mf-good' : 'mf-bad')) + '">' + (v > 0 ? '+' : (v < 0 ? '−' : '')) + num(Math.abs(v)) + unit + '</span>'; }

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

	function compTable() {
		var h = '<table class="mf-table"><tr><th>Fecha</th><th>Peso</th><th>Cintura</th><th>Grasa</th><th>Músculo</th><th>Tensión</th></tr>';
		D.visits.forEach(function (v) { h += '<tr><td>' + fdate(v.date) + '</td><td>' + num(v.peso) + ' kg</td><td>' + num(v.cintura) + ' cm</td><td>' + num(v.grasa) + ' %</td><td>' + num(v.musculo) + ' kg</td><td>' + (v.pas ? v.pas + '/' + v.pad : '—') + '</td></tr>'; });
		return h + '</table>';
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

	/* ---------- plan ---------- */
	function secPlan() {
		var n = P.nutricion, e = P.ejercicio;
		var h = '<section class="mf-sec" id="sec-plan"><div class="mf-plan-head"><div><span class="mf-kicker">Plan validado por tu equipo</span><h1>Mi plan del mes ' + D.month + '</h1><p class="mf-muted">' + fdate(P.start, true) + ' – ' + fdate(P.end, true) + '</p></div><a class="mf-btn mf-btn-ghost" href="' + esc(D.print) + '" target="_blank" rel="noopener">' + ic('print') + ' Descargar PDF</a></div>';
		h += '<div class="mf-sub" role="tablist"><button class="is-on" data-sub="nut">' + ic('plate') + 'Nutrición</button><button data-sub="rut">' + ic('run') + 'Rutina</button><button data-sub="med">' + ic('pill') + 'Medicina</button></div>';
		// Nutrition
		var kc = n.proteina_g * 4 + n.carbo_g * 4 + n.grasa_g * 9;
		h += '<div class="mf-subp is-on" data-subp="nut"><div class="mf-grid"><div class="mf-card"><div class="mf-donut-wrap">' + donut([[n.proteina_g * 4, '#3ca297'], [n.carbo_g * 4, '#2a6698'], [n.grasa_g * 9, '#c98a12']], int(n.kcal), 'kcal al día') + '<ul class="mf-macros"><li><i style="background:#3ca297"></i>Proteína <b>' + n.proteina_g + ' g</b><small>' + Math.round(100 * n.proteina_g * 4 / kc) + ' %</small></li><li><i style="background:#2a6698"></i>Carbohidratos <b>' + n.carbo_g + ' g</b><small>' + Math.round(100 * n.carbo_g * 4 / kc) + ' %</small></li><li><i style="background:#c98a12"></i>Grasas <b>' + n.grasa_g + ' g</b><small>' + Math.round(100 * n.grasa_g * 9 / kc) + ' %</small></li><li><i style="background:#9fb0c3"></i>Fibra <b>' + n.fibra_g + ' g</b></li><li>' + ic('drop', 'mf-i mf-i-xs') + 'Agua <b>' + num(n.agua_ml / 1000) + ' L</b></li></ul></div><p class="mf-chip mf-chip-mint">' + esc(n.patron) + '</p><h3 style="margin-top:18px">Reparto del día</h3><div class="mf-reparto">' + mealNames.map(function (m) { return '<div><span>' + esc(m) + '</span><span class="mf-bar mf-bar-sm" style="margin:0"><i style="width:' + Math.round(100 * n.reparto[m] / (n.kcal * 0.3)) + '%"></i></span><b>' + n.reparto[m] + ' kcal</b></div>'; }).join('') + '</div><p class="mf-small mf-muted" style="margin-top:14px">Gasto estimado ' + int(n.gasto) + ' kcal · déficit ' + int(n.deficit) + ' kcal al día.</p></div>';
		h += '<div class="mf-card"><h3>Mis reglas</h3><ul class="mf-list">' + n.reglas.map(function (r) { return '<li>' + ic('check', 'mf-i mf-i-xs') + esc(r) + '</li>'; }).join('') + '</ul>' + (P.notas && P.notas.nutricion ? '<div class="mf-note">' + ic('team', 'mf-i mf-i-xs') + '<b>Tu nutricionista:</b> ' + esc(P.notas.nutricion) + '</div>' : '') + '</div></div>';
		h += '<div class="mf-card"><div class="mf-card-h"><h3>Menú de la semana</h3><span class="mf-muted mf-small">' + esc(n.ajuste) + '</span></div><div class="mf-scroll"><table class="mf-table mf-menu-t"><tr><th></th>' + mealNames.map(function (m) { return '<th>' + esc(m) + '<small>' + n.reparto[m] + ' kcal</small></th>'; }).join('') + '</tr>';
		n.menu.forEach(function (d, i) { h += '<tr class="' + (i === dow ? 'is-today' : '') + '"><th>' + esc(d.dia) + '</th>' + mealNames.map(function (m) { return '<td>' + esc(d[m]) + '</td>'; }).join('') + '</tr>'; });
		h += '</table></div></div><div class="mf-grid"><div class="mf-card mf-good-c"><h3>' + ic('leaf') + 'Preferir</h3><ul class="mf-tags">' + n.preferir.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul></div><div class="mf-card mf-bad-c"><h3>' + ic('alert') + 'Evitar este mes</h3><ul class="mf-tags">' + n.evitar.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul></div></div></div>';
		// Routine
		h += '<div class="mf-subp" data-subp="rut"><div class="mf-kpis">' + kpi('heart', 'Zona de quema', e.zona[0] + '–' + e.zona[1] + ' lpm', 'puedes hablar, no cantar') + kpi('run', 'Tu actividad', esc(e.aerobico.split(' (')[0]), e.bajo_impacto ? 'bajo impacto' : '') + kpi('steps', 'Pasos esta semana', int(wkPlan.pasos), 'semana ' + week + ' de 4') + kpi('dumbbell', 'Nivel', esc(e.nivel.charAt(0).toUpperCase() + e.nivel.slice(1)), e.marcha_pct ? 'marcha 6 min: ' + e.marcha_pct + ' % de lo esperado' : '') + '</div>';
		h += '<div class="mf-weeks">';
		e.semanas.forEach(function (w) {
			h += '<div class="mf-card mf-week' + (w.semana === week ? ' is-on' : '') + '"><div class="mf-card-h"><h3>Semana ' + w.semana + '</h3><span class="mf-chip">' + esc(w.enfoque) + '</span></div><ul class="mf-days">';
			w.dias.forEach(function (d, k) { h += '<li class="' + (w.semana === week && k === dow ? 'is-today' : '') + ' t-' + esc(d[1].split(' ')[0].toLowerCase()) + '"><b>' + esc(d[0]) + '</b><span><em>' + esc(d[1]) + '</em>' + esc(d[2]) + '</span></li>'; });
			h += '</ul></div>';
		});
		h += '</div><div class="mf-grid"><div class="mf-card"><h3>' + ic('dumbbell') + 'Mi circuito de fuerza</h3><ol class="mf-ex">' + e.fuerza.map(function (f) { return '<li><b>' + esc(f[0]) + '</b><small>' + esc(f[1]) + '</small></li>'; }).join('') + '</ol></div><div class="mf-card"><h3>' + ic('alert') + 'Seguridad</h3><ul class="mf-list">' + e.cuidados.map(function (c) { return '<li>' + ic('check', 'mf-i mf-i-xs') + esc(c) + '</li>'; }).join('') + '</ul>' + (P.notas && P.notas.ejercicio ? '<div class="mf-note">' + ic('team', 'mf-i mf-i-xs') + '<b>Tu entrenador:</b> ' + esc(P.notas.ejercicio) + '</div>' : '') + '</div></div></div>';
		// Medicine
		var g = P.genetica;
		h += '<div class="mf-subp" data-subp="med"><div class="mf-grid"><div class="mf-card mf-dna"><span class="mf-kicker">' + ic('dna', 'mf-i mf-i-xs') + ' Tu genética</span><h3>' + esc(g.titulo) + '</h3><p>' + esc(g.texto) + '</p>' + (g.poligenico ? '<small>' + esc(g.poligenico) + '</small>' : '') + '</div>';
		h += '<div class="mf-card"><h3>' + ic('pill') + 'Indicación de tu médico</h3>' + (P.medico ? '<p class="mf-pre">' + esc(P.medico) + '</p>' : '<p class="mf-muted">Tu endocrinólogo no indicó fármacos este mes.</p>') + '<p class="mf-small mf-muted">Nunca cambies una dosis sin hablar con tu médico.</p></div></div>';
		h += '<div class="mf-grid"><div class="mf-card"><h3>' + ic('calendar') + 'Mis citas del mes</h3><ul class="mf-timeline">' + P.citas.map(function (c) { return '<li class="' + (c[0] < today ? 'is-past' : '') + '"><b>' + fdate(c[0], true) + '</b><span>' + esc(c[1]) + '</span></li>'; }).join('') + '</ul></div><div class="mf-card mf-bad-c"><h3>' + ic('alert') + 'Avisa a tu equipo si</h3><ul class="mf-list">' + P.avisar.map(function (a) { return '<li>' + esc(a) + '</li>'; }).join('') + '</ul></div></div></div>';
		return h + '</section>';
	}

	function donut(parts, big, small) {
		var tot = parts.reduce(function (a, p) { return a + p[0]; }, 0), r = 62, c = 2 * Math.PI * r, off = 0, s = '<svg class="mf-donut" viewBox="0 0 160 160">';
		parts.forEach(function (p) { var l = c * p[0] / tot; s += '<circle cx="80" cy="80" r="' + r + '" fill="none" stroke="' + p[1] + '" stroke-width="18" stroke-dasharray="' + (l - 2) + ' ' + (c - l + 2) + '" stroke-dashoffset="' + (-off) + '" transform="rotate(-90 80 80)"/>'; off += l; });
		return s + '<text x="80" y="80" text-anchor="middle" class="mf-donut-big">' + big + '</text><text x="80" y="100" text-anchor="middle" class="mf-donut-sm">' + small + '</text></svg>';
	}

	/* ---------- mind ---------- */
	function secMente() {
		var m = P.mente, wm = m.semanas[week - 1];
		var h = '<section class="mf-sec" id="sec-mente"><div class="mf-mind-hero"><span class="mf-kicker">Semana ' + week + ' · Programa de mente</span><h1>' + esc(wm.titulo) + '</h1><p>' + esc(wm.objetivo) + '</p><div class="mf-mind-grid"><div><b>Técnica</b><span>' + esc(wm.tecnica) + '</span></div><div><b>Tu tarea</b><span>' + esc(wm.tarea) + '</span></div></div></div>';
		h += '<div class="mf-player" id="mf-player" hidden><div class="mf-orb"><i></i><i></i><i></i></div><div class="mf-player-b"><span class="mf-kicker" id="mf-p-when"></span><h3 id="mf-p-title"></h3><p id="mf-p-line" class="mf-p-line"></p><div class="mf-bar"><i id="mf-p-bar" style="width:0"></i></div><div class="mf-row"><button type="button" class="mf-btn" id="mf-p-stop">' + ic('stop') + ' Detener</button><label class="mf-toggle"><input type="checkbox" id="mf-p-pad" checked><span></span>Sonido de fondo</label></div></div></div>';
		h += '<div class="mf-audios">';
		Object.keys(m.audios).forEach(function (k) {
			var a = m.audios[k];
			h += '<button type="button" class="mf-audio' + (k === wm.audio ? ' is-week' : '') + '" data-audio="' + esc(k) + '"><span class="mf-audio-play">' + ic('play') + '</span><span><b>' + esc(a.titulo) + '</b><small>' + a.minutos + ' min · ' + esc(a.momento) + '</small></span>' + (k === wm.audio ? '<em>Esta semana</em>' : '') + '</button>';
		});
		h += '</div><div class="mf-grid"><div class="mf-card"><h3>' + ic('sparkle') + 'Cada día</h3><ul class="mf-list">' + m.diario.map(function (x) { return '<li>' + ic('check', 'mf-i mf-i-xs') + esc(x) + '</li>'; }).join('') + '</ul>' + (P.notas && P.notas.mente ? '<div class="mf-note">' + ic('team', 'mf-i mf-i-xs') + '<b>Tu psicólogo:</b> ' + esc(P.notas.mente) + '</div>' : '') + '</div><div class="mf-card mf-affs"><h3>' + ic('heart') + 'Mis afirmaciones</h3><div class="mf-aff-list">' + m.afirmaciones.map(function (x, i) { return '<p class="' + (i === (dayN - 1) % m.afirmaciones.length ? 'is-on' : '') + '">' + esc(x) + '</p>'; }).join('') + '</div></div></div>';
		h += '<div class="mf-card"><h3>Mis 4 semanas</h3><ol class="mf-modules">' + m.semanas.map(function (w) { return '<li class="' + (w.semana < week ? 'is-done' : (w.semana === week ? 'is-on' : '')) + '"><b>' + w.semana + '</b><span><strong>' + esc(w.titulo) + '</strong><small>' + esc(w.objetivo) + '</small></span></li>'; }).join('') + '</ol><p class="mf-small mf-muted">' + esc(m.enfoque) + '</p></div>';
		return h + '</section>';
	}

	/* ---------- achievements ---------- */
	function secLogros() {
		var LV = ['Semilla', 'Brote', 'Impulso', 'Constancia', 'Fuerza', 'Transformación', 'Inspiración', 'Leyenda MAGEN'];
		var h = '<section class="mf-sec" id="sec-logros"><div class="mf-path">';
		LV.forEach(function (n, i) { h += '<div class="mf-node' + (i + 1 < G.nivel ? ' is-done' : (i + 1 === G.nivel ? ' is-on' : '')) + '"><b>' + (i + 1) + '</b><span>' + esc(n) + '</span></div>'; });
		h += '</div><div class="mf-kpis">' + kpi('star', 'Puntos', int(G.xp) + ' XP', G.siguiente ? int(G.falta) + ' para ' + esc(G.siguiente) : '') + kpi('flame', 'Racha actual', G.racha + ' días', 'mejor: ' + G.mejor + ' días') + kpi('medal', 'Insignias', G.ganadas + ' de ' + G.insignias.length, '') + kpi('calendar', 'Días registrados', D.rows.length, 'de ' + dayN + ' del plan') + '</div>';
		h += '<div class="mf-card"><h2>Retos del mes</h2><div class="mf-challenges">';
		G.retos.forEach(function (c) { h += '<div class="mf-ch ' + c.estado + '"><span class="mf-kicker">Semana ' + c.semana + ' · ' + ({ activo: 'en curso', logrado: 'logrado', cerrado: 'cerrado', proximo: 'próximo' })[c.estado] + '</span><b>' + esc(c.titulo) + '</b><small>' + esc(c.texto) + '</small><div class="mf-bar"><i style="width:' + Math.round(100 * c.cuenta / c.meta) + '%"></i></div><span class="mf-row mf-between"><span>' + c.cuenta + '/' + c.meta + '</span><b>+' + c.xp + ' XP</b></span></div>'; });
		h += '</div></div><div class="mf-card"><h2>Insignias</h2><div class="mf-badges">';
		G.insignias.forEach(function (b) { h += '<div class="mf-badge' + (b.fecha ? ' is-on' : '') + '"><span>' + ic(b.icono) + '</span><b>' + esc(b.nombre) + '</b><small>' + (b.fecha ? 'Ganada el ' + fdate(b.fecha) : esc(b.texto)) + '</small></div>'; });
		return h + '</div></div></section>';
	}

	/* ---------- render & events ---------- */
	function render(tab) {
		root.innerHTML = secHoy() + secProgreso() + secPlan() + secMente() + secLogros() + '<div class="mf-toast" id="mf-toast" role="status"></div><canvas id="mf-confetti" aria-hidden="true"></canvas>';
		show(tab || (location.hash || '#hoy').slice(1));
		bind();
	}
	function show(tab) {
		if (!document.getElementById('sec-' + tab)) { tab = 'hoy'; }
		document.querySelectorAll('.mf-sec').forEach(function (s) { s.classList.toggle('is-on', s.id === 'sec-' + tab); });
		document.querySelectorAll('.mf-tabs a').forEach(function (a) { a.classList.toggle('is-on', a.getAttribute('data-tab') === tab); });
	}
	document.querySelectorAll('.mf-tabs a').forEach(function (a) {
		a.addEventListener('click', function (e) { e.preventDefault(); var t = a.getAttribute('data-tab'); history.replaceState(null, '', '#' + t); show(t); window.scrollTo({ top: 0, behavior: 'smooth' }); });
	});

	function bind() {
		root.querySelectorAll('[data-water]').forEach(function (b) { b.onclick = function () { var v = +b.getAttribute('data-water'); form.water = form.water === v ? v - 1 : v; refreshHoy(); }; });
		root.querySelectorAll('[data-meal]').forEach(function (b) { b.onclick = function () { var v = +b.getAttribute('data-meal'); form.meals = form.meals === v ? v - 1 : v; refreshHoy(); }; });
		root.querySelectorAll('[data-mood]').forEach(function (b) { b.onclick = function () { form.mood = +b.getAttribute('data-mood'); refreshHoy(); }; });
		root.querySelectorAll('input[data-f]').forEach(function (i) {
			i.onchange = function () { var f = i.getAttribute('data-f'); form[f] = i.type === 'checkbox' ? (i.checked ? 1 : 0) : (i.value === '' ? (f === 'weight' ? null : 0) : +i.value); if (i.type === 'checkbox') { refreshHoy(); } };
		});
		var sv = document.getElementById('mf-save'); if (sv) { sv.onclick = save; }
		root.querySelectorAll('[data-sub]').forEach(function (b) { b.onclick = function () { var k = b.getAttribute('data-sub'); root.querySelectorAll('[data-sub]').forEach(function (x) { x.classList.toggle('is-on', x === b); }); root.querySelectorAll('[data-subp]').forEach(function (p) { p.classList.toggle('is-on', p.getAttribute('data-subp') === k); }); }; });
		root.querySelectorAll('[data-audio]').forEach(function (b) { b.onclick = function () { play(b.getAttribute('data-audio')); }; });
		root.querySelectorAll('[data-goaudio]').forEach(function (b) { b.onclick = function () { history.replaceState(null, '', '#mente'); show('mente'); play(b.getAttribute('data-goaudio')); }; });
		var st = document.getElementById('mf-p-stop'); if (st) { st.onclick = stop; }
	}
	function refreshHoy() {
		var y = window.scrollY, sec = document.getElementById('sec-hoy'), tmp = document.createElement('div');
		tmp.innerHTML = secHoy(); sec.replaceWith(tmp.firstChild); show('hoy'); bind(); window.scrollTo(0, y);
	}

	function toast(msg) { var t = document.getElementById('mf-toast'); t.innerHTML = msg; t.classList.add('is-on'); clearTimeout(toast.t); toast.t = setTimeout(function () { t.classList.remove('is-on'); }, 4200); }

	function save() {
		if (D.readonly) { return; }
		var b = document.getElementById('mf-save'); b.disabled = true;
		var fd = new FormData();
		fd.append('action', D.demo ? 'magen_fit_demo_checkin' : 'magen_fit_checkin'); fd.append('nonce', D.nonce); fd.append('day', today);
		['weight', 'water', 'steps', 'meals', 'mood', 'sleep'].forEach(function (k) { fd.append(k, form[k] == null ? '' : form[k]); });
		if (form.workout) { fd.append('workout', 1); }
		if (form.audio) { fd.append('audio', 1); }
		fetch(D.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (res) {
			b.disabled = false;
			if (!res.success) { toast((res.data && res.data.message) || 'No se pudo guardar.'); return; }
			var lvl = res.data.levelup, gained = res.data.gained, nb = res.data.badges;
			G = res.data.game; D.rows = res.data.rows; indexRows(); cur = rowsBy[today] || cur; cur.updated = 1;
			render('hoy');
			var msg = (D.demo ? '<b>¡Así se ve un día guardado!</b> (demo, no se guarda) ' : '<b>¡Día guardado!</b> ') + (gained > 0 ? '+' + gained + ' XP' : 'Sigue así.');
			if (nb && nb.length) { msg += '<br>' + ic('medal', 'mf-i mf-i-xs') + ' Nueva insignia: <b>' + esc(nb.map(function (x) { return x.nombre; }).join(', ')) + '</b>'; }
			if (lvl) { msg += '<br>' + ic('crown', 'mf-i mf-i-xs') + ' ¡Subiste al nivel ' + G.nivel + ': <b>' + esc(G.nombre) + '</b>!'; }
			toast(msg);
			if (gained > 0 || lvl || (nb && nb.length)) { confetti(); }
		}).catch(function () { b.disabled = false; toast('Sin conexión. Inténtalo de nuevo.'); });
	}

	/* ---------- guided audio (browser voice + soft pad, no external service) ---------- */
	var speaking = null, pad = null;
	function voice() {
		var vs = window.speechSynthesis ? speechSynthesis.getVoices() : [];
		return vs.filter(function (v) { return /^es(-|_)(419|MX|US|VE|CO|AR|ES)/i.test(v.lang); })[0] || vs.filter(function (v) { return /^es/i.test(v.lang); })[0] || null;
	}
	function startPad() {
		try {
			var C = window.AudioContext || window.webkitAudioContext; if (!C) { return; }
			var ctx = new C(), g = ctx.createGain(); g.gain.value = 0; g.connect(ctx.destination);
			[110, 164.8, 220].forEach(function (f, i) { var o = ctx.createOscillator(); o.type = 'sine'; o.frequency.value = f; var og = ctx.createGain(); og.gain.value = [0.5, 0.25, 0.18][i]; o.connect(og); og.connect(g); o.start(); });
			g.gain.linearRampToValueAtTime(0.045, ctx.currentTime + 3);
			pad = { ctx: ctx, g: g };
		} catch (e) { pad = null; }
	}
	function stopPad() { if (pad) { try { pad.g.gain.linearRampToValueAtTime(0, pad.ctx.currentTime + 1.5); var c = pad.ctx; setTimeout(function () { c.close(); }, 1700); } catch (e) {} pad = null; } }
	function play(key) {
		var a = P.mente.audios[key]; if (!a) { return; }
		stop();
		var pl = document.getElementById('mf-player'); pl.hidden = false;
		document.getElementById('mf-p-title').textContent = a.titulo;
		document.getElementById('mf-p-when').textContent = a.minutos + ' min · ' + a.momento;
		pl.scrollIntoView({ behavior: 'smooth', block: 'center' });
		var parts = a.texto.split('[p]').map(function (s) { return s.trim(); }).filter(Boolean), i = 0, line = document.getElementById('mf-p-line'), bar = document.getElementById('mf-p-bar');
		speaking = { key: key, stop: false };
		var me = speaking;
		if (document.getElementById('mf-p-pad').checked) { startPad(); }
		pl.classList.add('is-playing');
		function next() {
			if (me.stop) { return; }
			if (i >= parts.length) { finish(); return; }
			var txt = parts[i]; line.textContent = txt; bar.style.width = Math.round(100 * (i + 1) / parts.length) + '%'; i++;
			if (!window.speechSynthesis) { setTimeout(next, Math.max(3500, txt.length * 70)); return; }
			var u = new SpeechSynthesisUtterance(txt); var v = voice(); if (v) { u.voice = v; u.lang = v.lang; } else { u.lang = 'es-ES'; }
			u.rate = 0.86; u.pitch = 0.95;
			u.onend = function () { setTimeout(next, 2200); };
			u.onerror = function () { setTimeout(next, Math.max(3000, txt.length * 60)); };
			speechSynthesis.speak(u);
		}
		function finish() {
			pl.classList.remove('is-playing'); stopPad(); line.textContent = 'Terminaste. Junta el pulgar y el índice y llévate esta calma contigo.';
			if (!form.audio && !D.readonly) { form.audio = 1; save(); }
		}
		next();
	}
	function stop() { if (speaking) { speaking.stop = true; } if (window.speechSynthesis) { speechSynthesis.cancel(); } stopPad(); var pl = document.getElementById('mf-player'); if (pl) { pl.classList.remove('is-playing'); } }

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
