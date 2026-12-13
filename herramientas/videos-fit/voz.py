#!/usr/bin/env python3
"""MAGEN Fit guided videos: narration with Kokoro TTS (Apache-2.0) and the timeline of each video.

Usage: python3 voz.py <guiones.json> <work_dir> [CODE-id ...]
Needs kokoro-onnx, soundfile, numpy, scipy and $KOKORO_DIR with kokoro.onnx + voices.bin
(kokoro-v1.0.onnx and voices-v1.0.bin from github.com/thewh1teagle/kokoro-onnx).
Writes <work>/<CODE>-<id>.voz.wav (48 kHz mono) and <CODE>-<id>.json (start/end of each line, bells, total).
"""
import json, os, sys, hashlib
import numpy as np
import soundfile as sf
from scipy.signal import resample_poly

SR = 48000
VOICE, SPEED = 'ef_dora', 0.82   # calm, slow Spanish voice
LEAD = 5.0    # title and music before the first line
TAIL = 9.0    # music after the last line
_k = None


def kokoro():
    global _k
    if _k is None:
        from kokoro_onnx import Kokoro
        d = os.environ.get('KOKORO_DIR', '/tmp/tts')
        _k = Kokoro(os.path.join(d, 'kokoro.onnx'), os.path.join(d, 'voices.bin'))
    return _k


def tts(text, cache):
    key = hashlib.sha1(f'{VOICE}|{SPEED}|{text}'.encode()).hexdigest()[:16]
    p = os.path.join(cache, key + '.wav')
    if not os.path.exists(p):
        s, sr = kokoro().create(text.replace('…', '...'), voice=VOICE, speed=SPEED, lang='es')
        s = np.asarray(s, dtype=np.float32)
        idx = np.where(np.abs(s) > 0.006)[0]
        if len(idx):
            s = s[max(0, idx[0] - 240): idx[-1] + 2400]
        s = resample_poly(s, SR, sr).astype(np.float32)
        sf.write(p, s, SR)
    x, _ = sf.read(p, dtype='float32')
    return x


def main():
    src, work = sys.argv[1], sys.argv[2]
    only = set(sys.argv[3:])
    os.makedirs(work, exist_ok=True)
    cache = os.path.join(work, 'cache')
    os.makedirs(cache, exist_ok=True)
    for pt in json.load(open(src, encoding='utf-8')):
        for v in pt['videos']:
            name = f"{pt['code']}-{v['id']}"
            if only and name not in only:
                continue
            t, parts, lines, bells = LEAD, [], [], []
            for text, pause in v['lineas']:
                x = tts(text, cache)
                d = len(x) / SR
                lines.append({'text': text, 'start': round(t, 3), 'end': round(t + d, 3)})
                parts.append((t, x))
                t += d + 0.4
                bells.append(round(t, 3))
                t += float(pause or 3) + 0.6
            total = t + TAIL
            out = np.zeros(int(total * SR) + SR, dtype=np.float32)
            for st, x in parts:
                i = int(st * SR)
                out[i:i + len(x)] += x * 0.9
            sf.write(os.path.join(work, name + '.voz.wav'), out, SR)
            meta = {'id': v['id'], 'code': pt['code'], 'titulo': v['titulo'], 'visual': v['visual'], 'color': v['color'],
                    'hz': v['hz'], 'base': v['base'], 'lines': lines, 'bells': bells, 'total': round(total, 2)}
            json.dump(meta, open(os.path.join(work, name + '.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
            print(name, f'{total:.0f} s')


if __name__ == '__main__':
    main()
