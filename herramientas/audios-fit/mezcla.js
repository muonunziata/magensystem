// MAGEN Fit guided audios: renders the soundscape (fondo.html + hypno.js, offline Web Audio) and mixes it with
// the narration from voz.py. The voice gets warmth (EQ, soft compression) and a little room reverb.
// Usage: node mezcla.js <work_dir> <out_dir> [CODE-key ...]   Needs Playwright, ffmpeg and python3 + numpy/soundfile.
// Output: <CODE>-<key>.mp3 (stereo 128k) + <CODE>-<key>.json (caption timeline for the profile player).
const { chromium } = require('playwright');
const { execFileSync, spawnSync } = require('child_process');
const fs = require('fs'), path = require('path');
const [work, outDir, ...only] = process.argv.slice(2);
const HERE = __dirname, HYPNO = path.join(HERE, '../../magen-fit/assets/hypno.js');
// Same soundscapes as the live player (fit.js, SCAPE).
const SCAPE = { porque: { hz: 10, base: 98 }, ola: { hz: 6, base: 87 }, calma: { hz: 7, base: 92 }, sueno: { hz: 4, base: 73 }, futuro: { hz: 6, base: 82 } };
const SR = 48000, SL = SR * 20;
fs.mkdirSync(outDir, { recursive: true });
// Small warm room for the voice (stereo impulse, 1.6 s).
const ir = path.join(work, 'sala.wav');
if (!fs.existsSync(ir)) {
  execFileSync('python3', ['-c', `
import numpy as np, soundfile as sf
sr=${SR}; n=int(sr*1.6); r=np.random.default_rng(7); k=np.arange(n)/n
x=np.stack([np.convolve(r.standard_normal(n),[.35,.4,.25],'same')*(1-k)**3.2 for _ in range(2)],1)
x[:int(sr*.015)]*=np.linspace(0,1,int(sr*.015))[:,None]; x/=np.abs(x).max()*6
sf.write('${ir}',x.astype('float32'),sr)`]);
}
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage();
  await p.route('**/*', r => {
    const u = r.request().url();
    if (u.endsWith('/hypno.js')) return r.fulfill({ body: fs.readFileSync(HYPNO), contentType: 'text/javascript' });
    return r.fulfill({ body: fs.readFileSync(path.join(HERE, 'fondo.html')), contentType: 'text/html' });
  });
  await p.goto('http://mezcla.local/');
  const metas = fs.readdirSync(work).filter(f => /^MF-FIT-\d+-[a-z]+\.json$/.test(f)).sort();
  for (const mf of metas) {
    const name = mf.replace('.json', '');
    if (only.length && !only.includes(name)) continue;
    const meta = JSON.parse(fs.readFileSync(path.join(work, mf), 'utf8'));
    const n = await p.evaluate(([m, s]) => render(m, s), [meta, SCAPE[meta.key] || SCAPE.calma]);
    const raw = path.join(work, name + '.bed.raw'), fd = fs.openSync(raw, 'w');
    for (let i = 0; i < n; i += SL) fs.writeSync(fd, Buffer.from(await p.evaluate(([a, c]) => slice(a, c), [i, SL]), 'base64'));
    fs.closeSync(fd);
    const out = path.join(outDir, name + '.mp3'), mix = path.join(work, name + '.mix.wav');
    execFileSync('ffmpeg', ['-y', '-loglevel', 'error',
      '-i', path.join(work, name + '.voz.wav'), '-f', 's16le', '-ar', String(SR), '-ac', '2', '-i', raw, '-i', ir,
      '-filter_complex',
      // Warm voice: cut rumble, a little body at 180 Hz, softer presence and air, gentle compression.
      '[0:a]highpass=f=75,equalizer=f=180:t=q:w=1:g=3,equalizer=f=3000:t=q:w=1.4:g=-2.5,highshelf=f=7500:g=-4,acompressor=threshold=-22dB:ratio=2.2:attack=25:release=300:makeup=2,asplit[d][w];' +
      '[w][2:a]afir=dry=0:wet=1[r];[d]aformat=channel_layouts=stereo[ds];[r]volume=0.55[rw];' +
      '[ds][rw]amix=inputs=2:normalize=0[v];[1:a]volume=0.6[m];[v][m]amix=inputs=2:normalize=0[a]',
      '-map', '[a]', '-c:a', 'pcm_f32le', mix]);
    // Two-pass loudness (linear: the same gain for the whole file, so the quiet intro stays quiet).
    const st = spawnSync('ffmpeg', ['-hide_banner', '-i', mix, '-af', 'loudnorm=I=-19:TP=-2:LRA=20:print_format=json', '-f', 'null', '-']).stderr.toString();
    const L = JSON.parse(st.slice(st.lastIndexOf('{'), st.lastIndexOf('}') + 1));
    execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-i', mix, '-af',
      `loudnorm=I=-19:TP=-2:LRA=20:linear=true:measured_I=${L.input_i}:measured_TP=${L.input_tp}:measured_LRA=${L.input_lra}:measured_thresh=${L.input_thresh}:offset=${L.target_offset}`,
      '-ar', '44100', '-c:a', 'libmp3lame', '-b:a', '128k', out]);
    fs.unlinkSync(mix);
    fs.unlinkSync(raw);
    fs.writeFileSync(path.join(outDir, name + '.json'), JSON.stringify({ lines: meta.lines.map(l => [l.start, l.end]), total: meta.total }));
    console.log(name, (fs.statSync(out).size / 1e6).toFixed(1) + ' MB', Math.round(meta.total) + ' s');
  }
  await b.close();
})();
