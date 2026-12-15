// Builds the static, disconnected copy of the MAGEN Fit demo for the «Analizadores» page (magen-hub/assets/demo-fit/).
// The account used should be named like the team (e.g. «Equipo MAGEN»): its name appears in the copy.
// Needs a test WordPress with MAGEN Fit + MAGEN Fit Hub (demo patients created) and an administrator account.
// Usage: node capturar.js http://localhost:8092 admin admin ../../magen-hub/assets/demo-fit
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path'), crypto = require('crypto');
const [B, USER, PASS, OUTARG] = process.argv.slice(2);
const OUT = path.resolve(OUTARG || '../../magen-hub/assets/demo-fit');
const HUB_TABS = ['resumen', 'estudios', 'informe', 'laboratorio', 'fisico', 'psicologico', 'completo', 'plan', 'seguimiento', 'historial'];
const pages = { [B + '/mi-fit/?demo=1']: 'perfil-paciente.html', [B + '/mi-fit/?demo=2']: 'perfil-paciente-2.html', [B + '/fit-hub/']: 'hub-equipo.html', [B + '/fit-hub/?v=pacientes']: 'hub-pacientes.html' };
for (const st of ['evaluacion', 'activo', 'pausado', 'alta']) { pages[`${B}/fit-hub/?v=pacientes&st=${st}`] = `hub-pacientes-${st}.html`; }
pages[B + '/fit-hub/?v=documentos'] = 'hub-documentos.html';
for (const id of [1, 2]) { for (const t of HUB_TABS) { pages[`${B}/fit-hub/?v=paciente&id=${id}&tab=${t}`] = `hub-p${id}-${t}.html`; } pages[`${B}/fit-hub/?v=paciente&id=${id}`] = `hub-p${id}-resumen.html`; }
const norm = (u) => u.replace(/&amp;|&#0?38;/g, '&').replace(/#.*$/, '');

(async () => {
	const br = await chromium.launch();
	const ctx = await br.newContext();
	const pg = await ctx.newPage();
	await pg.goto(B + '/wp-login.php'); await pg.fill('#user_login', USER); await pg.fill('#user_pass', PASS);
	await Promise.all([pg.waitForNavigation(), pg.click('#wp-submit')]);
	fs.rmSync(OUT, { recursive: true, force: true }); fs.mkdirSync(path.join(OUT, 'a'), { recursive: true });
	const assets = {};
	async function asset(url) {
		url = norm(url);
		if (assets[url]) { return assets[url]; }
		const clean = url.split('?')[0], ext = (path.extname(clean) || '.bin').toLowerCase();
		const name = path.basename(clean, ext).replace(/[^a-z0-9-]/gi, '').slice(0, 24) + '-' + crypto.createHash('sha1').update(url).digest('hex').slice(0, 6) + ext;
		assets[url] = 'a/' + name;
		const r = await ctx.request.get(url);
		if (!r.ok()) { console.warn('asset', r.status(), url); return assets[url]; }
		let body = await r.body();
		if (ext === '.css') {
			let css = body.toString('utf8');
			const refs = [...css.matchAll(/url\(\s*['"]?([^'")]+)['"]?\s*\)/g)].map((m) => m[1]).filter((u) => !/^data:|^#/.test(u));
			for (const ref of [...new Set(refs)]) { const abs = new URL(ref, url).href; if (abs.startsWith(B)) { const loc = await asset(abs); css = css.split(ref).join(path.basename(loc)); } }
			body = Buffer.from(css);
		}
		fs.writeFileSync(path.join(OUT, assets[url]), body);
		return assets[url];
	}
	// Answer of the demo check-in, worked out once, so «Guardar mi día» still shows points and badges.
	const checkins = {};
	for (const n of [1, 2]) {
		const r = await ctx.request.post(B + '/wp-admin/admin-ajax.php', { form: { action: 'magen_fit_demo_checkin', demo: String(n), water: '8', steps: '9000', meals: '4', mood: '4', sleep: '7.5', workout: '1', audio: '1' } });
		checkins[n] = await r.json().catch(() => ({ success: false }));
	}
	for (const [url, file] of Object.entries(pages)) {
		const r = await ctx.request.get(url);
		let html = await r.text();
		const refs = [...html.matchAll(/(?:src|href)=["'](https?:\/\/[^"']+)["']/g)].map((m) => m[1]).filter((u) => u.startsWith(B));
		// Longest first, so «/fit-hub/» does not eat «/fit-hub/?v=…».
		for (const ref of [...new Set(refs)].sort((a, b) => b.length - a.length)) {
			const n = norm(ref);
			if (pages[n]) { html = html.split(ref).join(pages[n]); continue; }
			if (/\.(css|js|png|jpe?g|webp|svg|gif|woff2?|ico)(\?|$)/i.test(n) && !/admin-ajax|wp-login|admin-post/.test(n)) { html = html.split(ref).join(await asset(n)); continue; }
			html = html.split(ref).join('#demo-off');
		}
		html = html.replace(/name=(["'])_wpnonce\1 value=(["'])[^"']*\2/g, 'name="_wpnonce" value=""')
			.replace(/("nonce"\s*:\s*")[^"]*"/g, '$1"')
			.replace(/_wpnonce=[0-9a-f]+/g, '_wpnonce=')
			.split(B).join('#demo-off');
		const demo = /perfil-paciente-2/.test(file) ? 2 : 1;
		const stub = `<meta http-equiv="Content-Security-Policy" content="default-src 'self' data: blob:; script-src 'self' 'unsafe-inline' blob:; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src 'self' data: blob:; connect-src 'none'; form-action 'none'; frame-src 'self'">`
			+ `<script>/* Plan completo: the patient profile is embedded as a static page and reports its height. */(function(){if(/[?&]embed=1/.test(location.search)){document.addEventListener('DOMContentLoaded',function(){var b=document.querySelector('.bar');if(b){b.remove();}var s=function(){parent.postMessage({demoH:document.documentElement.scrollHeight+20},'*');};s();if(window.ResizeObserver){new ResizeObserver(s).observe(document.body);}window.addEventListener('load',s);});}window.addEventListener('message',function(e){if(!e.data||!e.data.demoH){return;}document.querySelectorAll('iframe').forEach(function(f){if(f.contentWindow===e.source){f.style.height=e.data.demoH+'px';}});});})();</script>`
			+ `<script>/* Demo desconectada: nada sale de esta página. */(function(){var C=${JSON.stringify(checkins[demo])};`
			+ `window.fetch=function(u,o){var b=o&&o.body;var isCk=b&&b.get&&/checkin/.test(b.get('action')||'');return Promise.resolve(new Response(JSON.stringify(isCk?C:{success:false,data:{message:'Demo desconectada: aquí no se guarda ni se envía nada.'}}),{headers:{'Content-Type':'application/json'}}));};`
			+ `var X=window.XMLHttpRequest;window.XMLHttpRequest=function(){var x=new X();x.send=function(){};return x;};`
			+ `function msg(){var t=document.getElementById('demo-off-toast');if(!t){t=document.createElement('div');t.id='demo-off-toast';t.style.cssText='position:fixed;left:50%;bottom:22px;transform:translateX(-50%);z-index:2147483000;background:#0b2545;color:#fff;padding:10px 16px;border-radius:12px;font:600 13px/1.3 system-ui,sans-serif;box-shadow:0 8px 24px rgba(0,0,0,.25)';document.body.appendChild(t);}t.textContent='Demo desconectada: esta acción no está disponible.';clearTimeout(msg.t);msg.t=setTimeout(function(){t.remove();},2600);}`
			+ `document.addEventListener('submit',function(e){e.preventDefault();e.stopPropagation();msg();},true);`
			+ `document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('a[href^="#demo-off"]');if(a){e.preventDefault();msg();}},true);`
			+ `document.addEventListener('change',function(e){if(e.target&&e.target.type==='file'){e.target.value='';msg();}},true);})();</script>`;
		// «Plan completo» shows the patient profile: point its frame at the static copy instead of the live site.
		const comp = file.match(/^hub-p(\d)-completo\.html$/);
		if (comp) {
			html = html.replace('<iframe src="#demo-off"', '<iframe src="' + ('1' === comp[1] ? 'perfil-paciente.html' : 'perfil-paciente-2.html') + '?embed=1"');
		}
		html = html.replace(/<head([^>]*)>/i, (m) => m + stub);
		fs.writeFileSync(path.join(OUT, file), html);
		console.log(file, html.length);
	}
	fs.writeFileSync(path.join(OUT, 'LEEME.txt'), 'Copia estática de la demo de MAGEN Fit (pacientes ficticias). Generada con herramientas/demo-fit/capturar.js. No se conecta a nada.\n');
	await br.close();
})();
