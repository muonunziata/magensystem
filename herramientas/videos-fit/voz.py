#!/usr/bin/env python3
"""MAGEN Fit guided videos: human narration (../audios-fit/motor_voz.py) and the timeline of each video.

Usage: python3 voz.py <guiones.json> <work_dir> [CODE-id ...]
See ../audios-fit/motor_voz.py for what it needs.
Writes <work>/<CODE>-<id>.voz.wav (48 kHz mono) and <CODE>-<id>.json (start/end of each line, bells, total).
"""
import json, os, sys, hashlib
import numpy as np
import soundfile as sf
from scipy.signal import resample_poly

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'audios-fit'))
from motor_voz import SR, tts   # VOZ=humana (Chatterbox) by default, VOZ=kokoro for the faster voice

LEAD = 5.0    # title and music before the first line
TAIL = 9.0    # music after the last line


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
