#!/usr/bin/env python3
"""MAGEN Fit guided audios: warm, slow narration with Kokoro TTS (Apache-2.0), sentence by sentence.

Usage: python3 voz.py <guiones-audios.json> <work_dir> [CODE-key ...]
Needs kokoro-onnx, soundfile, numpy, scipy and $KOKORO_DIR with kokoro.onnx + voices.bin.
Each «[p]» block is one caption; inside a block every sentence gets a short breath pause, and after the block
comes a bell and a longer silence. Writes <CODE>-<key>.voz.wav (48 kHz mono) and <CODE>-<key>.json (timeline).
"""
import json, os, re, sys, hashlib
import numpy as np
import soundfile as sf
from scipy.signal import resample_poly

SR = 48000
VOICE, SPEED = 'ef_dora', 0.84
LEAD, TAIL = 7.0, 14.0         # soundscape before the first word and after the last
BREATH, BLOCK = 0.85, 4.2      # pause between sentences / after each block (plus the bell)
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


def sentences(block):
    # Split after . ? ! … (and before «), keeping quoted phrases whole.
    parts = re.split(r'(?<=[.?!…])\s+(?=[«¿¡A-ZÁÉÍÓÚÑ0-9])', block.strip())
    return [s for s in (p.strip() for p in parts) if s]


def main():
    src, work = sys.argv[1], sys.argv[2]
    only = set(sys.argv[3:])
    os.makedirs(work, exist_ok=True)
    cache = os.path.join(work, 'cache')
    os.makedirs(cache, exist_ok=True)
    for pt in json.load(open(src, encoding='utf-8')):
        for key, a in pt['audios'].items():
            name = f"{pt['code']}-{key}"
            if only and name not in only:
                continue
            blocks = [b.strip() for b in a['texto'].split('[p]') if b.strip()]
            t, chunks, lines, bells = LEAD, [], [], []
            for b in blocks:
                st = t
                for s in sentences(b):
                    x = tts(s, cache)
                    chunks.append((t, x))
                    t += len(x) / SR + BREATH
                t -= BREATH
                lines.append({'text': b, 'start': round(st, 3), 'end': round(t, 3)})
                t += 0.6
                bells.append(round(t, 3))
                t += BLOCK
            total = t + TAIL
            out = np.zeros(int(total * SR) + SR, dtype=np.float32)
            for st, x in chunks:
                i = int(st * SR)
                out[i:i + len(x)] += x * 0.9
            sf.write(os.path.join(work, name + '.voz.wav'), out, SR)
            meta = {'key': key, 'code': pt['code'], 'titulo': a['titulo'], 'lines': lines, 'bells': bells, 'total': round(total, 2)}
            json.dump(meta, open(os.path.join(work, name + '.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
            print(name, f'{total:.0f} s')


if __name__ == '__main__':
    main()
