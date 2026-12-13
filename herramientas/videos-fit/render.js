// MAGEN Fit guided videos: draws render.html frame by frame with Playwright and encodes with ffmpeg.
// Usage: node render.js <work_dir> <out_dir> [CODE-id ...]   (after voz.py). Needs Playwright and ffmpeg.
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const fs = require('fs'), path = require('path');
const [work, outDir, ...only] = process.argv.slice(2);
const FPS = 24, HERE = __dirname, HYPNO = path.join(HERE, '../../magen-fit/assets/hypno.js');
fs.mkdirSync(outDir, { recursive: true });
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1280, height: 720 } });
  await p.route('**/hypno.js', r => r.fulfill({ body: fs.readFileSync(HYPNO), contentType: 'text/javascript' }));
  await p.goto('file://' + path.join(HERE, 'render.html'));
  const metas = fs.readdirSync(work).filter(f => /^MF-FIT-\d+-[a-z]+\.json$/.test(f)).sort();
  for (const mf of metas) {
    const name = mf.replace('.json', '');
    if (only.length && !only.includes(name)) continue;
    const meta = JSON.parse(fs.readFileSync(path.join(work, mf), 'utf8'));
    meta.lead = 5;
    await p.evaluate(m => setup(m), meta);
    const bed = path.join(work, name + '.bed.wav');
    fs.writeFileSync(bed, Buffer.from(await p.evaluate(() => soundtrack()), 'base64'));
    const silent = path.join(work, name + '.v.mp4');
    const ff = spawn('ffmpeg', ['-y', '-loglevel', 'error', '-f', 'image2pipe', '-framerate', String(FPS), '-c:v', 'mjpeg', '-i', '-', '-c:v', 'libx264', '-preset', 'medium', '-crf', '22', '-pix_fmt', 'yuv420p', silent]);
    const total = Math.ceil(meta.total * FPS), B = 24;
    for (let f = 0; f < total; f += B) {
      const imgs = await p.evaluate(([t0, n, fps]) => frames(t0, n, fps), [f / FPS, Math.min(B, total - f), FPS]);
      for (const d of imgs) { if (!ff.stdin.write(Buffer.from(d.slice(d.indexOf(',') + 1), 'base64'))) await new Promise(r => ff.stdin.once('drain', r)); }
    }
    ff.stdin.end(); await new Promise(r => ff.on('close', r));
    // Voice over the soundscape, gently compressed, AAC 160k; the voice is mono in the centre.
    execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-i', silent, '-i', path.join(work, name + '.voz.wav'), '-i', bed,
      '-filter_complex', '[1:a]aformat=channel_layouts=stereo,volume=1.0[v];[2:a]volume=0.4[m];[v][m]amix=inputs=2:normalize=0,alimiter=limit=0.95[a]',
      '-map', '0:v', '-map', '[a]', '-c:v', 'copy', '-c:a', 'aac', '-b:a', '160k', '-shortest', '-movflags', '+faststart', path.join(outDir, name + '.mp4')]);
    fs.unlinkSync(silent);
    console.log(name, (fs.statSync(path.join(outDir, name + '.mp4')).size / 1e6).toFixed(1) + ' MB');
  }
  await b.close();
})();
