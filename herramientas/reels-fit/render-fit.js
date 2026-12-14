#!/usr/bin/env node
// MAGEN Fit reels (Spanish): stock footage (frames pre-extracted with ffmpeg) + HUD in fit.html,
// rendered with Playwright at 1080x1920 and encoded for Instagram Reels.
// Usage:
//   node render-fit.js <work_dir> <clips_dir> <n> frames            -> extract the frames of video n
//   node render-fit.js <work_dir> <clips_dir> <n> stills t1,t2,...  -> PNG stills (checks)
//   node render-fit.js <work_dir> <clips_dir> <n> cover [t]         -> JPEG cover
//   node render-fit.js <work_dir> <clips_dir> <n> video [out.mp4]   -> MP4 (H.264 + AAC)
// <clips_dir> holds the Pexels clips as <id>.mp4 (see CREDITOS.md).
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const fs = require('fs'), path = require('path');
const [workArg, clipsArg, nArg, mode, extra] = process.argv.slice(2);
const work = path.resolve(workArg), clipsDir = path.resolve(clipsArg);
const n = +nArg, FPS = 30, XF = 0.55, OW = 1188, OH = 2112;
const data = JSON.parse(fs.readFileSync(path.join(__dirname, 'guiones-fit.json'), 'utf8'));
const video = data.videos.find(v => v.n === n);
const tl = JSON.parse(fs.readFileSync(path.join(work, `timeline-${n}.json`), 'utf8'));

// one segment per clip: from its cut to the next cut (or the end of the scene)
const segs = [];
tl.scenes.forEach((sc, i) => video.scenes[i].clips.forEach((c, k) => {
  segs.push({ ...c, scene: i, outro: !!sc.outro, start: sc.cuts[k], end: k + 1 < sc.cuts.length ? sc.cuts[k + 1] : sc.end });
}));
segs.forEach((s, j) => { s.dir = path.join(work, `frames-${n}`, `s${String(j).padStart(2, '0')}-${s.id}`); });

function probe(f) {
  return +execFileSync('ffprobe', ['-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', f]).toString().trim();
}

function extract() {
  segs.forEach(s => {
    const src = path.join(clipsDir, `${s.id}.mp4`);
    const need = s.end - s.start + XF + 0.2;               // timeline seconds this clip is on screen
    const avail = probe(src) - s.ss - 0.05;
    const rate = Math.max(0.5, Math.min(s.rate || 1, avail / need)); // slow it down if the clip is short
    fs.rmSync(s.dir, { recursive: true, force: true }); fs.mkdirSync(s.dir, { recursive: true });
    const cx = s.cx == null ? .5 : s.cx;
    const vf = `setpts=(PTS-STARTPTS)/${rate.toFixed(4)},fps=${FPS},` +
      `scale=w='if(gt(a,${OW}/${OH}),-2,${OW})':h='if(gt(a,${OW}/${OH}),${OH},-2)':flags=lanczos,` +
      `crop=${OW}:${OH}:(iw-${OW})*${cx}:(ih-${OH})/2,setsar=1`;
    execFileSync('ffmpeg', ['-v', 'error', '-y', '-ss', String(s.ss), '-i', src, '-an', '-vf', vf,
      '-frames:v', String(Math.ceil(need * FPS)), '-q:v', '3', path.join(s.dir, '%05d.jpg')]);
    console.log(`seg ${s.id} rate ${rate.toFixed(2)} frames ${fs.readdirSync(s.dir).length}`);
  });
}

(async () => {
  if (mode === 'frames') return extract();
  const segData = segs.map(s => ({ start: s.start, end: s.end, outro: s.outro,
    frames: fs.readdirSync(s.dir).filter(f => f.endsWith('.jpg')).sort().map(f => 'file://' + path.join(s.dir, f)) }));
  const browser = await chromium.launch({ args: ['--allow-file-access-from-files'] });
  const page = await browser.newPage({ viewport: { width: 1080, height: 1920 }, deviceScaleFactor: 1 });
  const errs = [];
  page.on('pageerror', e => errs.push(String(e)));
  page.on('console', m => { if (m.type() === 'error') errs.push(m.text()); });
  await page.goto('file://' + path.join(__dirname, 'fit.html'));
  await page.evaluate(() => document.fonts.ready);
  await page.evaluate(([d, v, t, s]) => window.famSetup(d, v, t, s), [data, video, tl, segData]);
  if (mode === 'stills') {
    for (const t of extra.split(',').map(Number)) {
      await page.evaluate(t => window.famRenderAt(t), t);
      await page.screenshot({ path: path.join(work, `still-${n}-${t}.png`) });
    }
  } else if (mode === 'cover') {
    await page.evaluate(t => window.famRenderAt(t), +(extra || 2.2));
    await page.screenshot({ path: path.join(work, `${video.file}.jpg`), type: 'jpeg', quality: 90 });
  } else {
    const out = extra || path.join(work, `${video.file}.mp4`);
    const frames = Math.ceil(tl.duration * FPS);
    const ff = spawn('ffmpeg', ['-y', '-loglevel', 'error', '-f', 'image2pipe', '-framerate', String(FPS), '-c:v', 'mjpeg', '-i', '-',
      '-i', path.join(work, `audio-${n}.wav`),
      '-c:v', 'libx264', '-preset', 'slow', '-crf', '19', '-maxrate', '9M', '-bufsize', '18M', '-pix_fmt', 'yuv420p', '-profile:v', 'high', '-level', '4.2',
      '-c:a', 'aac', '-b:a', '192k', '-ar', '48000', '-shortest', '-movflags', '+faststart', out], { stdio: ['pipe', 'inherit', 'inherit'] });
    const t0 = Date.now();
    for (let f = 0; f < frames; f++) {
      await page.evaluate(t => window.famRenderAt(t), f / FPS);
      const buf = await page.screenshot({ type: 'jpeg', quality: 93 });
      if (!ff.stdin.write(buf)) await new Promise(r => ff.stdin.once('drain', r));
      if (f % 150 === 0) console.log(`fit${n} ${f}/${frames} ${((Date.now() - t0) / 1000).toFixed(0)}s`);
    }
    ff.stdin.end();
    await new Promise(r => ff.on('close', r));
    console.log('done', out);
  }
  if (errs.length) console.log('PAGE ERRORS:\n' + [...new Set(errs)].join('\n'));
  await browser.close();
})();
