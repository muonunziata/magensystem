#!/usr/bin/env python3
"""MAGEN Fit reels (Spanish): narration with the MAGEN Fit voice engine (../videos-analizadores/motor_voz.py,
Chatterbox Multilingual; VOZ=kokoro for the fast voice), a warm piano + strings score generated in code,
the timeline and the subtitles. Same structure as the Magen Fold family reels (wakoo PR #23).

Usage: python3 audio_fit.py <work_dir> [video_numbers...]
Needs what motor_voz.py needs (chatterbox-tts, faster-whisper, kokoro-onnx, soundfile, scipy, $KOKORO_DIR).
"""
import json, os, sys
import numpy as np
import soundfile as sf
from scipy.signal import fftconvolve, butter, sosfilt

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(HERE, '..', 'videos-analizadores'))
import motor_voz  # noqa: E402

SR = motor_voz.SR
SPEED = 0.9      # Kokoro only: calm, close delivery
HOOK = 0.6
LEAD = 0.55
GAP = 0.45
TAIL = 0.9
MIN_SCENE = 4.6
OUTRO_LEAD = 1.0
OUTRO_TAIL = 3.2
BPM = 72
BEAT = 60 / BPM


def note(m):
    return 440.0 * 2 ** ((m - 69) / 12)


def ts(t, sep):
    h = int(t // 3600)
    m = int(t % 3600 // 60)
    s = t % 60
    return f'{h:02d}:{m:02d}:{int(s):02d}{sep}{int(round((s - int(s)) * 1000)) % 1000:03d}'


def wrap(text, n=42):
    """Split a cue into at most two balanced lines."""
    if len(text) <= n:
        return text
    words = text.split(' ')
    bi = min(range(1, len(words)), key=lambda i: abs(len(' '.join(words[:i])) - len(' '.join(words[i:]))))
    return ' '.join(words[:bi]) + '\n' + ' '.join(words[bi:])

ROOT = {'D': 50, 'G': 43 + 12, 'A': 45 + 12}


def env_ar(n, att, rel):
    t = np.arange(n) / SR
    d = n / SR
    return np.minimum(1, t / max(att, 1e-4)) * np.minimum(1, np.maximum(0, (d - t) / max(rel, 1e-4)))


def piano(f, dur, vel=1.0, seed=0):
    """Soft felt-piano-like tone: inharmonic partials, hammer click, two-stage decay."""
    rng = np.random.default_rng(seed)
    n = int(dur * SR)
    t = np.arange(n) / SR
    w = np.zeros(n)
    B = 0.0004
    for h in range(1, 9):
        fh = f * h * np.sqrt(1 + B * h * h)
        if fh > 12000:
            break
        amp = (1 / h ** 1.6) * (0.6 + 0.4 * vel)
        dec = 1.2 + h * 0.9 + f / 500
        w += amp * np.sin(2 * np.pi * fh * t + rng.uniform(0, 6.28)) * (0.75 * np.exp(-t * dec) + 0.25 * np.exp(-t * dec * 0.18))
    w += rng.standard_normal(n) * np.exp(-t * 180) * 0.02
    w *= np.minimum(1, t / 0.004)
    lp = butter(2, min(9000, 1800 + 4000 * vel), btype='low', fs=SR, output='sos')
    return (sosfilt(lp, w) * vel).astype(np.float32)


def strings(freqs, dur, seed, bright=0.35):
    rng = np.random.default_rng(seed)
    n = int(dur * SR)
    t = np.arange(n) / SR
    out = np.zeros((n, 2), np.float32)
    vib = 1 + 0.0025 * np.sin(2 * np.pi * 5.2 * t)
    for f in freqs:
        for k, det in enumerate((-0.06, 0.0, 0.07)):
            ff = f * 2 ** (det / 12)
            ph = np.cumsum(ff * vib) / SR * 2 * np.pi + rng.uniform(0, 6.28)
            w = np.zeros(n)
            for h in range(1, 7):
                w += np.sin(ph * h) / h * (bright ** (h - 1))
            pan = 0.5 + 0.35 * (k - 1)
            out[:, 0] += w * (1 - pan)
            out[:, 1] += w * pan
    lp = butter(2, 2600, btype='low', fs=SR, output='sos')
    out = sosfilt(lp, out, axis=0)
    return (out / (len(freqs) * 3)).astype(np.float32)


def music(total, scene_starts, outro_start, mood, seed=1):
    n = int(total * SR)
    mix = np.zeros((n, 2), np.float32)
    r = ROOT[mood]
    # I - V - vi - IV, one chord per bar
    prog = [[0, 4, 7], [7, 11, 14], [9, 12, 16], [5, 9, 12]]
    bar = 4 * BEAT
    rng = np.random.default_rng(seed)
    second = scene_starts[0] if scene_starts else 4.0
    lift = scene_starts[-1] if scene_starts else outro_start - 6
    t0, i = 0.0, 0
    while t0 < total:
        ch = prog[i % 4]
        # strings from the second scene, bigger towards the end
        if t0 + bar > second - 1.0:
            g = 0.22 + 0.28 * min(1.0, max(0.0, (t0 - second) / max(1.0, lift - second)))
            if t0 >= lift:
                g = 0.6
            if t0 >= outro_start:
                g = 0.45
            dur = bar + 1.6
            seg = strings([note(r - 12 + ch[0])] + [note(r + x) for x in ch], dur, seed=i, bright=0.3 + 0.2 * g)
            seg *= env_ar(len(seg), 1.2, 1.6)[:, None] * g
            a = int(t0 * SR)
            b = min(n, a + len(seg))
            mix[a:b] += seg[:b - a]
        # piano: bass note + rolling eighth-note arpeggio
        pat = [0, 1, 2, 3, 2, 1, 2, 3]
        voic = [note(r + ch[0] - 12)] + [note(r + x) for x in ch] + [note(r + ch[0] + 12)]
        for k in range(8):
            t = t0 + k * BEAT / 2
            if t >= total - 0.5:
                break
            if t >= outro_start + 2 * bar:
                break
            idx = 0 if k == 0 else 1 + pat[k] % 4
            vel = (0.55 if k == 0 else 0.32 + 0.06 * (k % 2 == 0)) * (0.85 + 0.15 * rng.random())
            x = piano(voic[idx], 3.2 if k == 0 else 1.8, vel, seed=i * 8 + k)
            a = int(t * SR)
            b = min(n, a + len(x))
            pan = 0.5 + (idx - 2) * 0.08
            mix[a:b, 0] += x[:b - a] * (1 - pan) * 0.9
            mix[a:b, 1] += x[:b - a] * pan * 0.9
        # high melody notes on the lift
        if t0 >= lift - 0.1 and t0 < outro_start:
            for k, m in enumerate([ch[2] + 12, ch[1] + 12]):
                x = piano(note(r + m), 2.6, 0.42, seed=500 + i * 2 + k)
                a = int((t0 + k * 2 * BEAT) * SR)
                b = min(n, a + len(x))
                mix[a:b] += x[:b - a, None] * 0.5
        t0 += bar
        i += 1
    # soft chime on every scene change
    for s in scene_starts:
        x = piano(note(r + 24 + 7), 3.0, 0.3, seed=int(s * 100))
        a = int(s * SR)
        b = min(n, a + len(x))
        mix[a:b] += x[:b - a, None] * 0.45
    # final resolving chord on the logo
    fin = strings([note(r - 12), note(r), note(r + 4), note(r + 7), note(r + 12)], total - outro_start + 0.5, seed=99, bright=0.4)
    fin *= env_ar(len(fin), 0.8, 2.5)[:, None] * 0.7
    a = int(outro_start * SR)
    b = min(n, a + len(fin))
    mix[a:b] += fin[:b - a]
    for k, m in enumerate([0, 7, 12, 16]):
        x = piano(note(r + m), 4.0, 0.5, seed=900 + k)
        a = int((outro_start + 0.15 * k) * SR)
        b = min(n, a + len(x))
        mix[a:b] += x[:b - a, None] * 0.6
    # hall reverb
    ir_t = np.arange(int(2.8 * SR)) / SR
    ir = rng.standard_normal((len(ir_t), 2)) * np.exp(-ir_t * 2.2)[:, None] * 0.02
    wet = np.stack([fftconvolve(mix[:, c], ir[:, c])[:n] for c in range(2)], 1)
    out = mix * 0.7 + wet * 0.6
    fo = int(2.2 * SR)
    out[-fo:] *= np.linspace(1, 0, fo)[:, None]
    fi = int(0.8 * SR)
    out[:fi] *= np.linspace(0, 1, fi)[:, None]
    return out / (np.max(np.abs(out)) + 1e-9) * 0.9


def build(video, work, cache):
    n = video['n']
    pref = video['file']
    t = 0.0
    scenes, cues, clips = [], [], []
    for si, sc in enumerate(video['scenes']):
        start = t
        outro = sc.get('outro', False)
        t += HOOK if si == 0 else (OUTRO_LEAD if outro else LEAD)
        first_cue = len(cues)
        for ln in sc['lines']:
            x = motor_voz.tts(ln.get('tts') or ln['text'], cache, SPEED)
            d = len(x) / SR
            cues.append({'start': round(t, 3), 'end': round(t + d + 0.2, 3), 'dur': round(d, 3), 'text': ln['text']})
            clips.append(x)
            t += d + GAP
        t += (OUTRO_TAIL if outro else TAIL) - GAP
        t = max(t, start + MIN_SCENE)
        # when a scene has several clips, cut just before each new line
        cuts = [start]
        for k in range(1, len(sc['clips'])):
            c = cues[first_cue + k] if first_cue + k < len(cues) else None
            cuts.append(round(c['start'] - 0.25, 3) if c else round(start + (t - start) * k / len(sc['clips']), 3))
        scenes.append({'start': round(start, 3), 'end': round(t, 3), 'outro': outro, 'cuts': cuts})
    total = t
    json.dump({'n': n, 'duration': round(total, 3), 'scenes': scenes, 'cues': cues},
              open(os.path.join(work, f'timeline-{n}.json'), 'w'), ensure_ascii=False, indent=1)
    mus = music(total, [s['start'] for s in scenes[1:-1]], scenes[-1]['start'], video['mood'], seed=n)
    N = len(mus)
    voice = np.zeros(N, np.float32)
    act = np.zeros(N, np.float32)
    for c, x in zip(cues, clips):
        a = int(c['start'] * SR)
        b = min(N, a + len(x))
        voice[a:b] += x[:b - a]
        act[max(0, a - int(0.25 * SR)):min(N, b + int(0.2 * SR))] = 1
    voice = voice / (np.max(np.abs(voice)) + 1e-9) * 0.85
    k = int(0.35 * SR)
    act = np.convolve(act, np.ones(k) / k, mode='same')
    gain = 0.55 - 0.3 * act
    mix = mus * gain[:, None] + voice[:, None]
    mix = np.tanh(mix * 1.15) / np.tanh(1.15)
    sf.write(os.path.join(work, f'audio-{n}.wav'), mix.astype(np.float32), SR, subtype='PCM_16')
    vtt, srt = ['WEBVTT', ''], []
    for i, c in enumerate(cues, 1):
        txt = wrap(c['text'], 42)
        vtt += [str(i), f"{ts(c['start'], '.')} --> {ts(c['end'], '.')}", txt, '']
        srt += [str(i), f"{ts(c['start'], ',')} --> {ts(c['end'], ',')}", txt, '']
    open(os.path.join(work, f'{pref}.vtt'), 'w').write('\n'.join(vtt))
    open(os.path.join(work, f'{pref}.srt'), 'w').write('\n'.join(srt))
    print(f'reel {n}: {total:.1f}s, {len(cues)} cues')


if __name__ == '__main__':
    work = sys.argv[1]
    only = [int(x) for x in sys.argv[2:]]
    data = json.load(open(os.path.join(HERE, 'guiones-fit.json')))
    cache = os.path.join(work, 'tts-cache')
    os.makedirs(cache, exist_ok=True)
    for v in data['videos']:
        if not only or v['n'] in only:
            build(v, work, cache)
