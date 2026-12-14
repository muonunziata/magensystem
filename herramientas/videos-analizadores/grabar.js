// Records the three «Analizadores» training videos (Spanish) on a test site, scene by scene, timed to the narration.
//
// node grabar.js <site> <user> <password> <lab report PDF> <duraciones.json> <work dir> [video ...]
//
// - Frames come from the browser screencast (JPEG + timestamp) of whichever page is on screen; the report tab is
//   recorded too. Long waits (the report being prepared) are cut out of the timeline.
// - A visible cursor, highlight rings, a title card and the lab report are drawn over the page (helpers below).
// - Writes <work>/<video>/frames/*.jpg, frames.json (timestamps) and marcas.json (start of each scene).
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const [B, USER, PASS, LAB, DUR, WORK, ...ONLY] = process.argv.slice(2);
const durs = JSON.parse(fs.readFileSync(DUR, 'utf8'));
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

// Drawn inside the page: cursor, rings, title card, picture panel.
const HELPERS = `(() => {
 if (window.__mgv) { return; }
 const css = document.createElement('style');
 css.textContent = '#mgv-cur{position:fixed;left:0;top:0;width:26px;height:26px;z-index:2147483646;pointer-events:none;transform:translate(-3px,-2px);transition:opacity .2s}'
  + '#mgv-cur svg{filter:drop-shadow(0 2px 3px rgba(0,0,0,.35))}'
  + '.mgv-rip{position:fixed;z-index:2147483645;width:40px;height:40px;margin:-20px 0 0 -20px;border-radius:50%;border:3px solid #3ca297;pointer-events:none;animation:mgvr .6s ease-out forwards}'
  + '@keyframes mgvr{from{transform:scale(.3);opacity:1}to{transform:scale(1.6);opacity:0}}'
  + '.mgv-ring{position:fixed;z-index:2147483640;border:3px solid #3ca297;border-radius:14px;box-shadow:0 0 0 6px rgba(60,162,151,.22),0 0 0 9999px rgba(11,37,69,.28);pointer-events:none;transition:all .45s cubic-bezier(.4,0,.2,1)}'
  + '.mgv-tag{position:absolute;left:-3px;top:-34px;background:#3ca297;color:#fff;font:700 14px/1 system-ui,sans-serif;padding:7px 11px;border-radius:9px;white-space:nowrap}'
  + '#mgv-title{position:fixed;inset:0;z-index:2147483644;display:grid;place-items:center;background:radial-gradient(circle at 80% 20%,rgba(60,162,151,.5),transparent 45%),linear-gradient(120deg,#0b2545,#163a5f);color:#fff;font-family:system-ui,sans-serif;text-align:center;transition:opacity .6s}'
  + '#mgv-title small{display:block;color:#7fe0c9;font-size:20px;letter-spacing:.18em;text-transform:uppercase;font-weight:700;margin-bottom:18px}'
  + '#mgv-title b{display:block;font-size:52px;line-height:1.15;font-weight:750}#mgv-title i{display:block;margin-top:18px;color:#cfe0ee;font-size:22px;font-style:normal}'
  + '#mgv-pic{position:fixed;inset:0;z-index:2147483643;background:rgba(11,37,69,.82);display:grid;place-items:center;transition:opacity .4s}'
  + '#mgv-pic div{height:92vh;overflow:hidden;border-radius:10px;box-shadow:0 20px 60px rgba(0,0,0,.4);background:#fff}#mgv-pic img{display:block;height:auto;width:760px;transition:transform 6s ease-in-out}';
 (document.head || document.documentElement).appendChild(css);
 const cur = document.createElement('div'); cur.id = 'mgv-cur';
 cur.innerHTML = '<svg viewBox="0 0 24 24" width="26" height="26"><path d="M4 2l15 11-6.5 1.2L16 21l-3 1.4-3.4-6.6L4 20z" fill="#fff" stroke="#0b2545" stroke-width="1.6" stroke-linejoin="round"/></svg>';
 const add = () => document.body && !cur.isConnected && document.body.appendChild(cur);
 add(); document.addEventListener('DOMContentLoaded', add);
 addEventListener('mousemove', (e) => { add(); cur.style.left = e.clientX + 'px'; cur.style.top = e.clientY + 'px'; }, true);
 addEventListener('mousedown', (e) => { const r = document.createElement('div'); r.className = 'mgv-rip'; r.style.left = e.clientX + 'px'; r.style.top = e.clientY + 'px'; document.body.appendChild(r); setTimeout(() => r.remove(), 700); }, true);
 let ring = null;
 window.__mgv = {
  ring(x, y, w, h, tag) {
   if (!ring) { ring = document.createElement('div'); ring.className = 'mgv-ring'; ring.style.cssText = 'left:' + (x + w / 2) + 'px;top:' + (y + h / 2) + 'px;width:0;height:0'; document.body.appendChild(ring); void ring.offsetWidth; }
   const p = 8; ring.style.left = (x - p) + 'px'; ring.style.top = (y - p) + 'px'; ring.style.width = (w + 2 * p) + 'px'; ring.style.height = (h + 2 * p) + 'px';
   ring.innerHTML = tag ? '<span class="mgv-tag">' + tag + '</span>' : '';
   if (y < 50) { const t = ring.querySelector('.mgv-tag'); if (t) { t.style.top = 'auto'; t.style.bottom = '-34px'; } }
  },
  clear() { if (ring) { ring.remove(); ring = null; } },
  title(sup, big, sub) { let t = document.getElementById('mgv-title'); if (!t) { t = document.createElement('div'); t.id = 'mgv-title'; document.body.appendChild(t); } t.style.opacity = 1; t.innerHTML = '<div><small>' + sup + '</small><b>' + big + '</b><i>' + (sub || '') + '</i></div>'; },
  untitle() { const t = document.getElementById('mgv-title'); if (t) { t.style.opacity = 0; setTimeout(() => t.remove(), 700); } },
  pic(src) { const p = document.createElement('div'); p.id = 'mgv-pic'; p.innerHTML = '<div><img src="' + src + '"></div>'; document.body.appendChild(p); return true; },
  picScroll(px) { const i = document.querySelector('#mgv-pic img'); if (i) { i.style.transform = 'translateY(-' + px + 'px)'; } },
  unpic() { const p = document.getElementById('mgv-pic'); if (p) { p.style.opacity = 0; setTimeout(() => p.remove(), 450); } },
 };
})();`;

(async () => {
	const br = await chromium.launch({ proxy: process.env.HTTPS_PROXY ? { server: process.env.HTTPS_PROXY, bypass: 'localhost,127.0.0.1' } : undefined, args: ['--use-gl=swiftshader', '--enable-webgl', '--ignore-gpu-blocklist'] });
	const ctx = await br.newContext({ viewport: { width: 1600, height: 900 }, locale: 'es-ES' });
	await ctx.addInitScript(HELPERS);
	let page = await ctx.newPage();
	page.on('dialog', (d) => d.accept());
	await page.goto(B + '/wp-login.php');
	await page.fill('#user_login', USER); await page.fill('#user_pass', PASS);
	await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);

	// ---------- recorder: screencast of the page on screen, with cuts ----------
	let rec = null; // { dir, frames: [], cuts: [], marks: [], cdp, n }
	async function watch(p) {
		if (rec.cdp) { await rec.cdp.send('Page.stopScreencast').catch(() => {}); rec.cdp.detach().catch(() => {}); }
		const cdp = await ctx.newCDPSession(p);
		cdp.on('Page.screencastFrame', (f) => {
			cdp.send('Page.screencastFrameAck', { sessionId: f.sessionId }).catch(() => {});
			if (!rec || rec.paused || rec.cdp !== cdp) { return; }
			const file = String(rec.n++).padStart(6, '0') + '.jpg';
			fs.writeFileSync(path.join(rec.dir, 'frames', file), Buffer.from(f.data, 'base64'));
			rec.frames.push({ file, t: f.metadata.timestamp });
		});
		rec.cdp = cdp;
		await p.evaluate(HELPERS).catch(() => {});
		await cdp.send('Page.startScreencast', { format: 'jpeg', quality: 90, maxWidth: 1600, maxHeight: 900, everyNthFrame: 1 });
	}
	const now = () => Date.now() / 1000;
	async function start(vid) {
		const dir = path.join(WORK, vid);
		fs.rmSync(path.join(dir, 'frames'), { recursive: true, force: true });
		fs.mkdirSync(path.join(dir, 'frames'), { recursive: true });
		rec = { vid, dir, frames: [], cuts: [], marks: [], n: 0, t0: now() };
		await watch(page);
	}
	async function stop() {
		rec.t1 = now();
		await rec.cdp.send('Page.stopScreencast').catch(() => {});
		fs.writeFileSync(path.join(rec.dir, 'frames.json'), JSON.stringify({ t0: rec.t0, t1: rec.t1, frames: rec.frames, cuts: rec.cuts, marks: rec.marks }, null, 1));
		rec = null;
	}
	// Anything slow that should not be seen (or heard): paused, then removed from the timeline.
	async function cut(fn) { const a = now(); rec.paused = true; try { return await fn(); } finally { rec.paused = false; rec.cuts.push([a, now()]); } }

	// ---------- gestures ----------
	let mx = 800, my = 450;
	async function moveTo(x, y, ms = 700) {
		const n = Math.max(8, Math.round(ms / 16)), sx = mx, sy = my;
		for (let i = 1; i <= n; i++) { const k = i / n, e = k < 0.5 ? 2 * k * k : 1 - Math.pow(-2 * k + 2, 2) / 2; await page.mouse.move(sx + (x - sx) * e, sy + (y - sy) * e); await sleep(16); }
		mx = x; my = y;
	}
	async function box(sel) { const l = typeof sel === 'string' ? page.locator(sel).first() : sel; await l.scrollIntoViewIfNeeded().catch(() => {}); return l.boundingBox(); }
	async function point(sel, ms) { const b = await box(sel); if (b) { await moveTo(b.x + b.width / 2, b.y + Math.min(b.height / 2, 40), ms); } return b; }
	async function click(sel) { await point(sel); await sleep(250); await page.mouse.down(); await sleep(90); await page.mouse.up(); }
	const ensure = () => page.evaluate(HELPERS).catch(() => {});
	async function ring(sel, tag) {
		await ensure(); const b = typeof sel === 'object' && 'x' in sel ? sel : await box(sel); if (b) { await page.evaluate(([x, y, w, h, t]) => window.__mgv && window.__mgv.ring(x, y, w, h, t), [b.x, b.y, b.width, b.height, tag || '']); } return b; }
	const clear = () => page.evaluate(() => window.__mgv && window.__mgv.clear());
	async function smooth(sel, block = 'center') { await page.locator(sel).first().evaluate((e, b) => e.scrollIntoView({ behavior: 'smooth', block: b }), block); await sleep(900); }
	async function wheel(dy, steps = 10) { for (let i = 0; i < steps; i++) { await page.mouse.wheel(0, dy / steps); await sleep(40); } }

	async function scenes(vid, acts) {
		await start(vid);
		for (const s of durs[vid]) {
			const t = now(), cutsBefore = rec.cuts.length;
			rec.marks.push({ key: s.key, t, secs: s.secs, text: s.text });
			await (acts[s.key] || (async () => {}))(s.secs * 1000);
			// Wait for the narration to end, counting only what stays in the video (cuts are removed).
			const gone = rec.cuts.slice(cutsBefore).reduce((a, c) => a + c[1] - c[0], 0);
			const left = s.secs + 0.65 - (now() - t - gone);
			if (left > 0) { await sleep(left * 1000); }
		}
		await sleep(1200);
		await stop();
	}

	const ANA = B + '/analizador-ngs-alphafold/?ngs_lang=es';
	const ready = () => page.waitForFunction(() => typeof runQuickAutodetect === 'function' && typeof appState === 'object', null, { timeout: 120000 });
	const labPng = 'data:image/png;base64,' + fs.readFileSync(LAB.replace(/\.pdf$/, '.png')).toString('base64');

	// Warm-up off camera: every structure and the report once, so on camera nothing waits.
	if (!process.env.SIN_PRECALENTAR) {
		await page.goto(ANA); await ready();
		await page.setInputFiles('#quickFileInput', LAB);
		await page.waitForFunction(() => appState.variants.length >= 5, null, { timeout: 60000 });
		for (let i = 0; i < 5; i++) { await page.locator('.variant-card').nth(i).click(); await sleep(9000); }
		const [w] = await Promise.all([ctx.waitForEvent('page'), page.click('#btnPrintFullReport')]);
		await w.waitForFunction(() => !/Preparando|Preparing/.test(document.body.innerText.slice(0, 200)) && document.body.innerText.length > 600, null, { timeout: 400000 });
		await w.close();
	}

	const want = (v) => !ONLY.length || ONLY.includes(v);

	// ---------- video 1: load the lab report ----------
	if (want('ngs-1-cargar-informe')) {
		await page.goto(B + '/analizadores/'); await sleep(800); await ensure(); await moveTo(800, 470, 10);
		await page.evaluate(() => window.__mgv.title('Analizador NGS · Magen Fold', 'Cargar el informe<br>del laboratorio', 'Video 1 de 3'));
		await scenes('ngs-1-cargar-informe', {
			titulo: async (ms) => { await sleep(ms - 300); await page.evaluate(() => window.__mgv.untitle()); },
			pagina: async () => { await sleep(600); await ring('.an-hero'); await sleep(2600); await ring('.an-grid', 'Tus analizadores'); },
			abrir: async (ms) => {
				await clear(); await ring('.an-tool:first-child'); await point('.an-tool:first-child .an-btn', 900); await sleep(Math.max(300, ms - 2600)); await clear();
				await Promise.all([page.waitForNavigation(), click('.an-tool:first-child .an-btn')]);
				await ready(); await watch(page); await page.waitForTimeout(800);
			},
			'informe-lab': async (ms) => { await page.evaluate((s) => window.__mgv.pic(s), labPng); await sleep(ms * 0.45); await page.evaluate(() => window.__mgv.picScroll(220)); await sleep(ms * 0.55 - 200); await page.evaluate(() => window.__mgv.unpic()); },
			zonas: async (ms) => { const k = ms / 4; await sleep(k * 0.6); await ring({ x: 14, y: 70, width: 318, height: 815 }, 'Carga del informe'); await sleep(k * 1.1); await ring('#molstarViewer', 'Proteína en 3D'); await sleep(k * 1.1); await ring({ x: 1208, y: 70, width: 378, height: 815 }, 'Análisis'); await sleep(k); await clear(); },
			soltar: async (ms) => {
				await ring('#quickDropzone', 'Análisis rápido'); await point('#quickDropzone', 900); await sleep(ms * 0.45); await page.mouse.down(); await sleep(90); await page.mouse.up();
				await page.setInputFiles('#quickFileInput', LAB); await sleep(400); await clear();
			},
			tarjetas: async () => { await page.waitForFunction(() => appState.variants.length >= 5, null, { timeout: 60000 }); await sleep(900); await smooth('.variant-card', 'start'); await ring('#variantList', '5 variantes'); },
			tarjeta: async () => { await clear(); await ring('.variant-card >> nth=0', 'PIK3CA'); await point('.variant-card >> nth=0'); },
			comparar: async (ms) => { await clear(); await page.evaluate((s) => window.__mgv.pic(s), labPng); await sleep(300); await page.evaluate(() => window.__mgv.picScroll(220)); await sleep(ms * 0.5); await page.evaluate(() => window.__mgv.unpic()); await sleep(500); await ring('#variantList'); },
			manual: async (ms) => { await clear(); await smooth('#inputGene'); await ring({ ...(await box('#inputGene')), height: 150, width: 294 }, 'Ingreso manual'); await point('#inputGene'); await sleep(ms * 0.4); await point('#btnAddVariant'); },
			mlpa: async () => { await clear(); await smooth('#cnvEntry'); await ring('#cnvEntry', 'Deleciones y duplicaciones'); },
			cierre: async () => { await clear(); await smooth('.variant-card', 'start'); await moveTo(760, 420); },
		});
	}

	// ---------- video 2: results and the 3D protein ----------
	if (want('ngs-2-resultados-3d')) {
		if (!page.url().includes('analizador-ngs')) { await page.goto(ANA); await ready(); await page.setInputFiles('#quickFileInput', LAB); await page.waitForFunction(() => appState.variants.length >= 5, null, { timeout: 60000 }); }
		await ensure(); await page.evaluate(() => { const c = document.querySelector('.variant-card'); c && c.scrollIntoView({ block: 'start' }); });
		await page.evaluate(() => window.__mgv.title('Analizador NGS · Magen Fold', 'Resultados y<br>proteína en 3D', 'Video 2 de 3'));
		await scenes('ngs-2-resultados-3d', {
			titulo: async (ms) => { await sleep(ms - 300); await page.evaluate(() => window.__mgv.untitle()); },
			elegir: async () => { await ring('.variant-card >> nth=0', 'PIK3CA'); await click('.variant-card >> nth=0'); await sleep(600); await clear(); },
			visor: async () => { await page.waitForFunction(() => !document.getElementById('loadingOverlay') || getComputedStyle(document.getElementById('loadingOverlay')).display === 'none' || document.getElementById('loadingOverlay').style.opacity === '0', null, { timeout: 60000 }).catch(() => {}); await ring({ x: 600, y: 330, width: 420, height: 340 }, 'Cambio en la proteína'); },
			girar: async () => {
				await clear(); await moveTo(780, 330); await page.mouse.down();
				for (let i = 0; i <= 60; i++) { await page.mouse.move(780 + Math.sin(i / 60 * Math.PI) * 220, 330 + i * 1.4); await sleep(30); }
				await page.mouse.up(); mx = 780; my = 414; await sleep(400); await wheel(500); await sleep(500); await wheel(-500);
			},
			colores: async () => { await ring('#viewerOverlay', 'Confianza del modelo'); await point('#viewerOverlay', 800); },
			botones: async (ms) => { await clear(); await ring('#btnResetViewer', 'Reset'); await point('#btnResetViewer'); await sleep(ms * 0.45); await ring('#btnFullscreen, button[title*="antalla"], #molstarViewer ~ * button', ''); await page.evaluate(() => { const b = document.querySelector('#btnResetViewer'); const f = b && b.previousElementSibling; if (f) { const r = f.getBoundingClientRect(); window.__mgv.ring(r.x, r.y, r.width, r.height, 'Pantalla completa'); } }); await moveTo(1027, 93); },
			tratamiento: async () => { await clear(); await ring('#treatSection', 'Tratamientos'); await point('#treatSection', 900); },
			metadatos: async (ms) => { await clear(); await smooth('#fracVeryHigh'); await page.evaluate(() => { const e = document.getElementById('fracVeryHigh'); const s = e.closest('.info-section') || e.parentElement.parentElement; const r = s.getBoundingClientRect(); window.__mgv.ring(r.x, Math.max(r.y, 70), r.width, Math.min(r.height, 800), 'Datos y confianza'); }); },
			dominios: async () => { await clear(); await smooth('#domainList'); await ring('#domainList', 'Dominio afectado'); },
			tabla: async () => { await clear(); await page.evaluate(() => { const o = document.getElementById('viewerOverlay'); if (o) { o.style.transition = 'opacity .4s'; o.style.opacity = '0'; } }); await ring('#comparisonTableSection', 'Todas las variantes'); await point('#comparisonTableSection', 900); },
			vaf: async () => { await clear(); await page.evaluate(() => { const o = document.getElementById('viewerOverlay'); if (o) { o.style.opacity = '1'; } }); await smooth('.variant-card >> nth=4'); await ring('.variant-card >> nth=4', 'VAF 48,6 %'); await point('.variant-card >> nth=4'); },
			otra: async () => { await clear(); await smooth('.variant-card >> nth=2'); await ring('.variant-card >> nth=2', 'TP53'); await click('.variant-card >> nth=2'); await sleep(700); await clear(); await sleep(2500); await ring({ x: 600, y: 330, width: 420, height: 340 }); },
			sin3d: async () => { await clear(); await smooth('.variant-card >> nth=4'); await ring('.variant-card >> nth=4', 'Sin modelo 3D'); await point('.variant-card >> nth=4'); },
			cierre: async () => { await clear(); await ring('#btnPrintFullReport', 'Generar informe'); await point('#btnPrintFullReport'); },
		});
	}

	// ---------- video 3: the final report ----------
	if (want('ngs-3-informe-final')) {
		const main = page;
		await ensure(); await clear().catch(() => {});
		await page.evaluate(() => window.__mgv.title('Analizador NGS · Magen Fold', 'El informe final', 'Video 3 de 3'));
		const T = async (t) => { const b = await page.locator('nav >> text=' + t).first().boundingBox().catch(() => null) || await page.getByText(t, { exact: true }).first().boundingBox(); return b; };
		await scenes('ngs-3-informe-final', {
			titulo: async (ms) => { await sleep(ms - 300); await page.evaluate(() => window.__mgv.untitle()); },
			generar: async () => {
				await ring('#btnPrintFullReport', 'Generar informe'); await point('#btnPrintFullReport', 800); await sleep(400);
				const [w] = await Promise.all([ctx.waitForEvent('page'), click('#btnPrintFullReport')]);
				await cut(async () => { await w.waitForFunction(() => !/Preparando|Preparing/.test(document.body.innerText.slice(0, 200)) && document.body.innerText.length > 600, null, { timeout: 400000 }); await w.evaluate(HELPERS); await w.waitForTimeout(800); });
				page = w; await watch(page); await page.mouse.move(mx, my);
			},
			version: async (ms) => { await ring(await page.getByText('Informe completo', { exact: true }).first().boundingBox().then((a) => ({ x: a.x, y: a.y, width: 300, height: a.height })), 'Versión'); await moveTo(330, 30); await sleep(ms * 0.55); await ring(await page.getByText('ES', { exact: true }).first().boundingBox().then((a) => ({ x: a.x, y: a.y, width: 110, height: a.height })), 'Idioma'); await moveTo(1130, 30); },
			resumen: async () => { await clear(); await ring(page.getByText('Resumen de los hallazgos').first().locator('xpath=..'), ''); await moveTo(700, 330); },
			tabla: async () => { await clear(); await ring(page.getByText('Variantes y enfermedad o condición relacionada').first().locator('xpath=..')); await moveTo(500, 560); },
			cuadro: async (ms) => { await clear(); await click(page.getByText('Cuadro de mando', { exact: true }).first()); await sleep(ms * 0.5); await wheel(380, 14); },
			terapias: async (ms) => { await click(page.getByText('Terapias', { exact: true }).first()); await sleep(1500); await moveTo(800, 520); for (let i = 0; i < 4; i++) { await sleep(ms / 6); await wheel(260, 12); } },
			vistas: async (ms) => { await click(page.getByText('Vistas 3D de la variante', { exact: true }).first()); await sleep(ms * 0.5); await moveTo(800, 500); await wheel(300, 12); },
			residuo: async (ms) => { await click(page.getByText('Análisis de residuo por variante', { exact: true }).first()); await sleep(1500); await moveTo(800, 520); for (let i = 0; i < 3; i++) { await sleep(ms / 5); await wheel(320, 12); } },
			firmas: async () => { await click(page.getByText('Firmas', { exact: true }).first()); await sleep(1200); await moveTo(800, 400); },
			paciente: async (ms) => { await click(page.getByText('Para el paciente', { exact: true }).first()); await sleep(ms * 0.45); await moveTo(800, 520); await wheel(420, 16); await sleep(ms * 0.2); await wheel(420, 16); },
			pdf: async (ms) => { await page.evaluate(() => scrollTo({ top: 0, behavior: 'smooth' })); await sleep(500); await ring(page.getByText('Imprimir / Guardar como PDF').first(), 'PDF'); await point(page.getByText('Imprimir / Guardar como PDF').first()); await sleep(ms * 0.5); await ring(page.getByText('Guardar HTML').first(), 'Copia sin conexión'); await point(page.getByText('Guardar HTML').first()); },
			cierre: async (ms) => {
				await clear(); await sleep(ms * 0.35);
				await page.close(); page = main; await watch(page); await page.mouse.move(mx, my);
				await page.evaluate(() => { const a = [...document.querySelectorAll('a')].find((x) => /Analizadores/.test(x.textContent)); if (a) { const r = a.getBoundingClientRect(); window.__mgv.ring(r.x, r.y, r.width, r.height, ''); } });
				const a = page.locator('a', { hasText: 'Analizadores' }).last(); await point(a, 900);
			},
		});
	}
	await br.close();
})().catch((e) => { console.error(e); process.exit(1); });
