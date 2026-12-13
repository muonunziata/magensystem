/* MAGEN Fit · hypnotic visuals and relaxing soundscape for the guided audios and videos.
 * Canvas 2D + Web Audio, no external libraries. Everything moves slowly and brightness changes are smooth:
 * no flashes, no strobing (photosensitivity). Used live in the profile and by the MP4 renderer. */
(function (root) {
	'use strict';
	var TAU = Math.PI * 2;
	function hex(c) { c = c.replace('#', ''); return [parseInt(c.slice(0, 2), 16), parseInt(c.slice(2, 4), 16), parseInt(c.slice(4, 6), 16)]; }
	function mix(a, b, k) { return [a[0] + (b[0] - a[0]) * k, a[1] + (b[1] - a[1]) * k, a[2] + (b[2] - a[2]) * k]; }
	function rgba(c, a) { return 'rgba(' + Math.round(c[0]) + ',' + Math.round(c[1]) + ',' + Math.round(c[2]) + ',' + a + ')'; }
	function ease(x) { return 0.5 - 0.5 * Math.cos(Math.PI * Math.max(0, Math.min(1, x))); }
	// Deterministic pseudo-random (same frame for the same t, live or rendered).
	function rnd(i) { var x = Math.sin(i * 127.1 + 311.7) * 43758.5453; return x - Math.floor(x); }

	/** Breathing guide: 4 s in, 6 s out. Returns 0..1. */
	function breath(t) { var c = t % 10; return c < 4 ? ease(c / 4) : 1 - ease((c - 4) / 6); }

	function bg(ctx, W, H, A, B, t) {
		var g = ctx.createRadialGradient(W / 2, H / 2, 0, W / 2, H / 2, Math.max(W, H) * 0.75);
		var k = 0.5 + 0.5 * Math.sin(t * 0.05);
		g.addColorStop(0, rgba(mix(B, A, 0.18 + 0.06 * k), 1));
		g.addColorStop(1, rgba(mix(B, [0, 0, 0], 0.55), 1));
		ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
	}

	var V = {};
	V.breath = function (ctx, W, H, t, A, B) {
		bg(ctx, W, H, A, B, t);
		var m = Math.min(W, H), b = breath(t), cx = W / 2, cy = H / 2;
		for (var i = 0; i < 7; i++) {
			var ph = ((t * 0.04 + i / 7) % 1), r = m * (0.12 + ph * 0.55);
			ctx.beginPath(); ctx.arc(cx, cy, r, 0, TAU); ctx.strokeStyle = rgba(A, 0.16 * (1 - ph)); ctx.lineWidth = m * 0.004; ctx.stroke();
		}
		var R = m * (0.13 + 0.12 * b);
		var g = ctx.createRadialGradient(cx, cy, 0, cx, cy, R * 1.9);
		g.addColorStop(0, rgba(mix(A, [255, 255, 255], 0.35), 0.85)); g.addColorStop(0.45, rgba(A, 0.45)); g.addColorStop(1, rgba(A, 0));
		ctx.fillStyle = g; ctx.beginPath(); ctx.arc(cx, cy, R * 1.9, 0, TAU); ctx.fill();
		ctx.beginPath(); ctx.arc(cx, cy, R, 0, TAU); ctx.strokeStyle = rgba([255, 255, 255], 0.5); ctx.lineWidth = m * 0.003; ctx.stroke();
		for (var p = 0; p < 60; p++) {
			var a = rnd(p) * TAU + t * 0.03 * (rnd(p + 9) - 0.5), d = m * (0.2 + 0.35 * rnd(p + 3)) * (0.85 + 0.15 * b);
			ctx.fillStyle = rgba(A, 0.25 + 0.25 * rnd(p + 5)); ctx.beginPath(); ctx.arc(cx + Math.cos(a) * d, cy + Math.sin(a) * d, m * 0.0025, 0, TAU); ctx.fill();
		}
	};
	V.tunnel = function (ctx, W, H, t, A, B) {
		bg(ctx, W, H, A, B, t);
		var m = Math.max(W, H), cx = W / 2 + Math.sin(t * 0.07) * W * 0.02, cy = H / 2 + Math.cos(t * 0.05) * H * 0.02, n = 22;
		for (var i = n; i >= 0; i--) {
			var z = (i + (t * 0.25) % 1) / n, s = Math.pow(z, 2.2) * m * 0.9, rot = t * 0.06 + z * 2.4;
			ctx.save(); ctx.translate(cx, cy); ctx.rotate(rot);
			ctx.strokeStyle = rgba(mix(A, B, z * 0.8), 0.08 + 0.42 * (1 - z) * z * 3.2);
			ctx.lineWidth = Math.max(1, s * 0.035);
			var sides = 6; ctx.beginPath();
			for (var k = 0; k <= sides; k++) { var a = k / sides * TAU; var px = Math.cos(a) * s, py = Math.sin(a) * s * 0.86; if (k) { ctx.lineTo(px, py); } else { ctx.moveTo(px, py); } }
			ctx.stroke(); ctx.restore();
		}
		var g = ctx.createRadialGradient(cx, cy, 0, cx, cy, m * 0.12);
		g.addColorStop(0, rgba(mix(A, [255, 255, 255], 0.5), 0.75)); g.addColorStop(1, rgba(A, 0));
		ctx.fillStyle = g; ctx.beginPath(); ctx.arc(cx, cy, m * 0.12, 0, TAU); ctx.fill();
	};
	V.waves = function (ctx, W, H, t, A, B) {
		var g = ctx.createLinearGradient(0, 0, 0, H);
		g.addColorStop(0, rgba(mix(B, [0, 0, 0], 0.35), 1)); g.addColorStop(1, rgba(mix(B, A, 0.25), 1));
		ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
		var sw = 0.5 + 0.5 * Math.sin(t * TAU / 10); // swell: one breath every 10 s
		var mg = ctx.createRadialGradient(W * 0.5, H * 0.28, 0, W * 0.5, H * 0.28, H * 0.35);
		mg.addColorStop(0, rgba([255, 255, 255], 0.22)); mg.addColorStop(1, rgba([255, 255, 255], 0));
		ctx.fillStyle = mg; ctx.fillRect(0, 0, W, H);
		for (var l = 0; l < 9; l++) {
			var y0 = H * (0.42 + l * 0.065), amp = H * (0.012 + 0.02 * sw) * (1 + l * 0.18), sp = 0.25 + l * 0.05;
			ctx.beginPath(); ctx.moveTo(0, H);
			for (var x = 0; x <= W; x += W / 90) {
				var y = y0 + Math.sin(x / W * TAU * (1.2 + l * 0.15) + t * sp + l) * amp + Math.sin(x / W * TAU * 3.1 - t * sp * 0.6) * amp * 0.35;
				ctx.lineTo(x, y);
			}
			ctx.lineTo(W, H); ctx.closePath();
			ctx.fillStyle = rgba(mix(A, B, 0.35 + l * 0.07), 0.12 + l * 0.035); ctx.fill();
		}
	};
	V.stars = function (ctx, W, H, t, A, B) {
		ctx.fillStyle = rgba(B, 1); ctx.fillRect(0, 0, W, H);
		for (var a = 0; a < 3; a++) {
			var y = H * (0.3 + a * 0.12) + Math.sin(t * 0.05 + a) * H * 0.04;
			var g = ctx.createLinearGradient(0, y - H * 0.15, 0, y + H * 0.15);
			g.addColorStop(0, rgba(A, 0)); g.addColorStop(0.5, rgba(A, 0.07 + 0.03 * Math.sin(t * 0.08 + a * 2))); g.addColorStop(1, rgba(A, 0));
			ctx.fillStyle = g; ctx.beginPath(); ctx.moveTo(0, y - H * 0.15);
			for (var x = 0; x <= W; x += W / 40) { ctx.lineTo(x, y + Math.sin(x / W * 5 + t * 0.07 + a) * H * 0.05 - H * 0.15); }
			for (var x2 = W; x2 >= 0; x2 -= W / 40) { ctx.lineTo(x2, y + Math.sin(x2 / W * 5 + t * 0.07 + a) * H * 0.05 + H * 0.15); }
			ctx.fill();
		}
		var m = Math.max(W, H);
		for (var i = 0; i < 260; i++) {
			var z = ((rnd(i) + t * 0.012) % 1), px = W / 2 + (rnd(i + 1) - 0.5) * m * (0.15 + z * 1.4), py = H / 2 + (rnd(i + 2) - 0.5) * m * (0.15 + z * 1.4) * 0.7;
			var tw = 0.55 + 0.25 * Math.sin(t * 0.6 + i); // gentle, slow twinkle
			ctx.fillStyle = rgba(mix([255, 255, 255], A, rnd(i + 4) * 0.6), Math.min(1, z * 1.6) * tw);
			ctx.beginPath(); ctx.arc(px, py, 0.6 + z * 2.2, 0, TAU); ctx.fill();
		}
	};
	V.mandala = function (ctx, W, H, t, A, B) {
		bg(ctx, W, H, A, B, t);
		var m = Math.min(W, H), cx = W / 2, cy = H / 2, b = breath(t);
		for (var layer = 0; layer < 4; layer++) {
			var petals = 8 + layer * 4, r = m * (0.12 + layer * 0.09) * (0.94 + 0.06 * b), dir = layer % 2 ? -1 : 1;
			ctx.save(); ctx.translate(cx, cy); ctx.rotate(dir * t * (0.035 - layer * 0.006));
			ctx.strokeStyle = rgba(mix(A, B, layer / 4), 0.55 - layer * 0.09); ctx.lineWidth = m * 0.0025;
			ctx.fillStyle = rgba(mix(A, B, layer / 4), 0.05);
			for (var p = 0; p < petals; p++) {
				ctx.rotate(TAU / petals); ctx.beginPath(); ctx.moveTo(0, 0);
				ctx.bezierCurveTo(r * 0.35, r * 0.25, r * 0.75, r * 0.2, r, 0);
				ctx.bezierCurveTo(r * 0.75, -r * 0.2, r * 0.35, -r * 0.25, 0, 0);
				ctx.fill(); ctx.stroke();
			}
			ctx.restore();
		}
		var g = ctx.createRadialGradient(cx, cy, 0, cx, cy, m * 0.08);
		g.addColorStop(0, rgba(mix(A, [255, 255, 255], 0.5), 0.8)); g.addColorStop(1, rgba(A, 0));
		ctx.fillStyle = g; ctx.beginPath(); ctx.arc(cx, cy, m * 0.08, 0, TAU); ctx.fill();
	};

	function draw(ctx, W, H, t, spec) {
		var c = (spec && spec.color) || ['#7fe0c9', '#13315c'];
		(V[spec && spec.visual] || V.breath)(ctx, W, H, t, hex(c[0]), hex(c[1]));
	}

	/** Caption for the rendered MP4 (the live player uses HTML text). */
	function caption(ctx, W, H, text, alpha) {
		if (!text || alpha <= 0) { return; }
		var fs = Math.round(H * 0.045), maxW = W * 0.78, words = text.split(' '), lines = [], cur = '';
		ctx.font = '600 ' + fs + 'px "Inter", "Segoe UI", Roboto, Arial, sans-serif';
		words.forEach(function (w) { var test = cur ? cur + ' ' + w : w; if (ctx.measureText(test).width > maxW && cur) { lines.push(cur); cur = w; } else { cur = test; } });
		if (cur) { lines.push(cur); }
		var lh = fs * 1.35, y = H * 0.86 - (lines.length - 1) * lh;
		ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
		lines.forEach(function (l, i) {
			ctx.fillStyle = 'rgba(0,0,0,' + (0.45 * alpha) + ')'; ctx.fillText(l, W / 2 + 2, y + i * lh + 2);
			ctx.fillStyle = 'rgba(255,255,255,' + (0.95 * alpha) + ')'; ctx.fillText(l, W / 2, y + i * lh);
		});
	}

	/**
	 * Soundscape on any audio context (live or offline): warm drone, soft binaural beat (needs headphones),
	 * slow ocean-like noise that swells every 10 s (breathing pace) and singing-bowl bells.
	 */
	function Sound(ctx, opts) {
		opts = opts || {};
		var base = opts.base || 98, hz = opts.hz || 6, out = ctx.createGain(), nodes = [];
		out.gain.value = 0; out.connect(opts.dest || ctx.destination);
		var t0 = ctx.currentTime;
		out.gain.setValueAtTime(0, t0); out.gain.linearRampToValueAtTime(opts.level || 0.9, t0 + 5);
		function osc(type, f, g, to) { var o = ctx.createOscillator(), gg = ctx.createGain(); o.type = type; o.frequency.value = f; gg.gain.value = g; o.connect(gg); gg.connect(to || out); o.start(t0); nodes.push(o); return o; }
		// Drone through a slowly moving low-pass filter.
		var lp = ctx.createBiquadFilter(); lp.type = 'lowpass'; lp.frequency.value = 700; lp.Q.value = 0.7; lp.connect(out);
		var lfo = ctx.createOscillator(), lfoG = ctx.createGain(); lfo.frequency.value = 0.045; lfoG.gain.value = 320; lfo.connect(lfoG); lfoG.connect(lp.frequency); lfo.start(t0); nodes.push(lfo);
		osc('sine', base, 0.09, lp); osc('triangle', base * 1.5, 0.035, lp); osc('sine', base * 2, 0.05, lp); osc('sine', base * 2.997, 0.018, lp);
		osc('sine', base * 1.003, 0.05, lp);
		// Binaural beat: left base*2, right base*2 + hz.
		if (opts.binaural !== false) {
			var mg = ctx.createChannelMerger(2), bg = ctx.createGain(); bg.gain.value = 0.05; mg.connect(bg); bg.connect(out);
			var l = ctx.createOscillator(), r = ctx.createOscillator(); l.frequency.value = base * 2; r.frequency.value = base * 2 + hz;
			l.connect(mg, 0, 0); r.connect(mg, 0, 1); l.start(t0); r.start(t0); nodes.push(l, r);
		}
		// Ocean: brown-ish noise, low-pass, swelling with the breath.
		var len = ctx.sampleRate * 4, buf = ctx.createBuffer(1, len, ctx.sampleRate), d = buf.getChannelData(0), last = 0;
		for (var i = 0; i < len; i++) { var w = Math.random() * 2 - 1; last = (last + 0.02 * w) / 1.02; d[i] = last * 3.2; }
		var ns = ctx.createBufferSource(); ns.buffer = buf; ns.loop = true;
		var nf = ctx.createBiquadFilter(); nf.type = 'lowpass'; nf.frequency.value = 520;
		var ng = ctx.createGain(); ng.gain.value = opts.waves === false ? 0 : 0.22;
		var sw = ctx.createOscillator(), swG = ctx.createGain(); sw.frequency.value = 0.1; swG.gain.value = opts.waves === false ? 0 : 0.17; sw.connect(swG); swG.connect(ng.gain); sw.start(t0); nodes.push(sw);
		ns.connect(nf); nf.connect(ng); ng.connect(out); ns.start(t0); nodes.push(ns);
		return {
			bell: function (at) {
				var t = at == null ? ctx.currentTime : at, f = base * 4;
				[[1, 0.05], [2.76, 0.022], [5.4, 0.01], [1.004, 0.03]].forEach(function (p) {
					var o = ctx.createOscillator(), g = ctx.createGain(); o.frequency.value = f * p[0];
					g.gain.setValueAtTime(0, t); g.gain.linearRampToValueAtTime(p[1], t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 7);
					o.connect(g); g.connect(out); o.start(t); o.stop(t + 7.2);
				});
			},
			stop: function (fade) {
				var t = ctx.currentTime; fade = fade == null ? 2 : fade;
				try { out.gain.cancelScheduledValues(t); out.gain.setValueAtTime(out.gain.value, t); out.gain.linearRampToValueAtTime(0, t + fade); } catch (e) {}
				setTimeout(function () { nodes.forEach(function (n) { try { n.stop(); } catch (e) {} }); }, fade * 1000 + 100);
			},
			gain: out
		};
	}

	root.MagenHypno = { draw: draw, caption: caption, breath: breath, Sound: Sound };
})(window);
