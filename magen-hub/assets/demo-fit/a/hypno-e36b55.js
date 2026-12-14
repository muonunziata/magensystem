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
	 * Enveloping soundscape on any audio context (live or offline). Everything sits in a stereo room (generated
	 * reverb): a warm pad whose voices drift slowly left and right, a soft binaural beat (needs headphones),
	 * an ocean that rolls from one side to the other with the breathing pace, sparse crystal chimes placed around
	 * the listener and singing-bowl bells. No samples, no external files.
	 * opts: base, hz, binaural, waves, chimes, level, dest, duration (offline: how long to schedule chimes).
	 */
	function room(ctx, secs) {
		var sr = ctx.sampleRate, len = Math.floor(sr * secs), ir = ctx.createBuffer(2, len, sr);
		for (var c = 0; c < 2; c++) {
			var d = ir.getChannelData(c), lp = 0;
			for (var i = 0; i < len; i++) { var k = i / len; lp = lp * 0.6 + (Math.random() * 2 - 1) * 0.4; d[i] = lp * Math.pow(1 - k, 2.6) * (i < sr * 0.012 ? i / (sr * 0.012) : 1); }
		}
		var cv = ctx.createConvolver(); cv.buffer = ir; return cv;
	}
	function pan(ctx, to, v) {
		if (ctx.createStereoPanner) { var p = ctx.createStereoPanner(); p.pan.value = v || 0; p.connect(to); return p; }
		return to;
	}
	function Sound(ctx, opts) {
		opts = opts || {};
		var base = opts.base || 98, hz = opts.hz || 6, out = ctx.createGain(), nodes = [], timer = 0, live = !(ctx instanceof (window.OfflineAudioContext || function () {}));
		out.gain.value = 0; out.connect(opts.dest || ctx.destination);
		var t0 = ctx.currentTime;
		out.gain.setValueAtTime(0, t0); out.gain.linearRampToValueAtTime(opts.level || 0.9, t0 + 6);
		// Room: dry + wet bus.
		var wet = ctx.createGain(); wet.gain.value = 0.55; var rv = room(ctx, 4.2); wet.connect(rv); rv.connect(out);
		function send(node, dry, w) { var g = ctx.createGain(); g.gain.value = dry; node.connect(g); g.connect(out); var s = ctx.createGain(); s.gain.value = w; node.connect(s); s.connect(wet); }
		function drift(p, rate, depth, phase) {
			if (!p.pan) { return; }
			var o = ctx.createOscillator(), g = ctx.createGain(); o.frequency.value = rate; g.gain.value = depth; o.connect(g); g.connect(p.pan); o.start(t0 + (phase || 0)); nodes.push(o);
		}
		// Warm pad: root, fifth, octave, tenth and twelfth, each detuned pair drifting in the stereo field.
		var bus = ctx.createGain(); bus.gain.value = 1; var lp = ctx.createBiquadFilter(); lp.type = 'lowpass'; lp.frequency.value = 900; lp.Q.value = 0.5; bus.connect(lp); send(lp, 0.75, 0.6);
		var lfo = ctx.createOscillator(), lfoG = ctx.createGain(); lfo.frequency.value = 0.03; lfoG.gain.value = 380; lfo.connect(lfoG); lfoG.connect(lp.frequency); lfo.start(t0); nodes.push(lfo);
		[[1, 0.07, 'sine'], [1.5, 0.03, 'triangle'], [2, 0.04, 'sine'], [2.5, 0.016, 'sine'], [3, 0.014, 'sine']].forEach(function (v, k) {
			[-1, 1].forEach(function (side) {
				var o = ctx.createOscillator(), g = ctx.createGain(); o.type = v[2]; o.frequency.value = base * v[0]; o.detune.value = side * (4 + k * 1.5);
				g.gain.value = v[1] * 0.6; var p = pan(ctx, bus, side * 0.5); o.connect(g); g.connect(p); o.start(t0); nodes.push(o);
				drift(p, 0.017 + k * 0.009, 0.45, k * 3);
				var am = ctx.createOscillator(), amg = ctx.createGain(); am.frequency.value = 0.05 + k * 0.013; amg.gain.value = v[1] * 0.35; am.connect(amg); amg.connect(g.gain); am.start(t0); nodes.push(am);
			});
		});
		// Deep floor.
		var sub = ctx.createOscillator(), sg = ctx.createGain(); sub.frequency.value = base / 2; sg.gain.value = 0.05; sub.connect(sg); sg.connect(out); sub.start(t0); nodes.push(sub);
		// Binaural beat: left base*2, right base*2 + hz.
		if (opts.binaural !== false) {
			var mg = ctx.createChannelMerger(2), bg = ctx.createGain(); bg.gain.value = 0.04; mg.connect(bg); bg.connect(out);
			var l = ctx.createOscillator(), r = ctx.createOscillator(); l.frequency.value = base * 2; r.frequency.value = base * 2 + hz;
			l.connect(mg, 0, 0); r.connect(mg, 0, 1); l.start(t0); r.start(t0); nodes.push(l, r);
		}
		// Ocean: two brown-noise surfs, one per side, swelling out of phase so the waves roll across; plus soft foam.
		if (opts.waves !== false) {
			[-0.8, 0.8].forEach(function (side, k) {
				var len = ctx.sampleRate * 6, buf = ctx.createBuffer(1, len, ctx.sampleRate), d = buf.getChannelData(0), last = 0;
				for (var i = 0; i < len; i++) { var w = Math.random() * 2 - 1; last = (last + 0.02 * w) / 1.02; d[i] = last * 3.2; }
				var ns = ctx.createBufferSource(); ns.buffer = buf; ns.loop = true;
				var nf = ctx.createBiquadFilter(); nf.type = 'lowpass'; nf.frequency.value = 480 + k * 90;
				var ng = ctx.createGain(); ng.gain.value = 0.13;
				var sw = ctx.createOscillator(), swG = ctx.createGain(); sw.frequency.value = 0.1; swG.gain.value = 0.12; sw.connect(swG); swG.connect(ng.gain); sw.start(t0 + k * 5); nodes.push(sw);
				var fo = ctx.createBiquadFilter(); fo.type = 'bandpass'; fo.frequency.value = 1500 + k * 400; fo.Q.value = 0.6; var fg = ctx.createGain(); fg.gain.value = 0.012; swG.connect(fg.gain);
				var p = pan(ctx, out, side); ns.connect(nf); nf.connect(ng); ng.connect(p); ns.connect(fo); fo.connect(fg); fg.connect(p);
				var ws = ctx.createGain(); ws.gain.value = 0.25; ng.connect(ws); ws.connect(wet);
				ns.start(t0); nodes.push(ns);
			});
		}
		// Crystal chimes: pentatonic notes around the listener, far away in the room.
		var scale = [1, 9 / 8, 5 / 4, 3 / 2, 5 / 3, 2, 9 / 4];
		function chime(at) {
			var f = base * 8 * scale[Math.floor(Math.random() * scale.length)];
			var o = ctx.createOscillator(), g = ctx.createGain(), o2 = ctx.createOscillator(), g2 = ctx.createGain(); o.frequency.value = f; o2.frequency.value = f * 2.01;
			var v = 0.012 + Math.random() * 0.01;
			g.gain.setValueAtTime(0, at); g.gain.linearRampToValueAtTime(v, at + 0.01); g.gain.exponentialRampToValueAtTime(0.0001, at + 4.5);
			g2.gain.setValueAtTime(0, at); g2.gain.linearRampToValueAtTime(v * 0.3, at + 0.01); g2.gain.exponentialRampToValueAtTime(0.0001, at + 2);
			var c = ctx.createGain(); c.gain.value = 1; o.connect(g); o2.connect(g2); g.connect(c); g2.connect(c);
			var pp = ctx.createStereoPanner ? ctx.createStereoPanner() : ctx.createGain(); if (pp.pan) { pp.pan.value = Math.random() * 1.6 - 0.8; }
			c.connect(pp); send(pp, 0.35, 0.9);
			o.start(at); o2.start(at); o.stop(at + 4.7); o2.stop(at + 2.2);
		}
		if (opts.chimes !== false) {
			if (live) {
				var nextAt = t0 + 6;
				timer = setInterval(function () { while (nextAt < ctx.currentTime + 2) { chime(nextAt); nextAt += 6 + Math.random() * 9; } }, 500);
			} else {
				for (var at = t0 + 6; at < (opts.duration || 600) - 8; at += 6 + Math.random() * 9) { chime(at); }
			}
		}
		return {
			bell: function (at) {
				var t = at == null ? ctx.currentTime : at, f = base * 4;
				[[1, 0.045, -0.15], [2.76, 0.02, 0.2], [5.4, 0.009, -0.3], [1.004, 0.028, 0.3]].forEach(function (p) {
					var o = ctx.createOscillator(), g = ctx.createGain(); o.frequency.value = f * p[0];
					g.gain.setValueAtTime(0, t); g.gain.linearRampToValueAtTime(p[1], t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 8);
					var pp = ctx.createStereoPanner ? ctx.createStereoPanner() : ctx.createGain(); if (pp.pan) { pp.pan.value = p[2]; }
					o.connect(g); g.connect(pp); send(pp, 0.8, 0.7); o.start(t); o.stop(t + 8.2);
				});
			},
			stop: function (fade) {
				var t = ctx.currentTime; fade = fade == null ? 2 : fade; clearInterval(timer);
				try { out.gain.cancelScheduledValues(t); out.gain.setValueAtTime(out.gain.value, t); out.gain.linearRampToValueAtTime(0, t + fade); } catch (e) {}
				setTimeout(function () { nodes.forEach(function (n) { try { n.stop(); } catch (e) {} }); try { out.disconnect(); } catch (e) {} }, fade * 1000 + 100);
			},
			gain: out,
			room: wet
		};
	}

	root.MagenHypno = { draw: draw, caption: caption, breath: breath, Sound: Sound, room: room };
})(window);
