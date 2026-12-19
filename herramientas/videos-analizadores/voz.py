"""Narration for the «Analizadores» training videos: one WAV per scene, plus durations.

Usage: python3 voz.py guiones.json <work dir>   (VOZ=kokoro for the fast voice; default: Chatterbox, see motor_voz.py)
Writes <work>/<video>/<nn>-<scene>.wav (48 kHz mono) and <work>/duraciones.json.
"""
import json, os, sys
import numpy as np
import soundfile as sf
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from motor_voz import tts, SR

src, work = sys.argv[1], sys.argv[2]
cache = os.path.join(work, 'cache')
os.makedirs(cache, exist_ok=True)
data = json.load(open(src, encoding='utf-8'))
dur = {}
for vid, v in data.items():
    os.makedirs(os.path.join(work, vid), exist_ok=True)
    dur[vid] = []
    for i, (key, text) in enumerate(v['escenas']):
        # Each sentence alone (the engine is best with short sentences), with a short breath between them.
        parts = [p.strip() for p in text.replace('. ', '.|').replace(': ', ':|').split('|') if p.strip()]
        gap = np.zeros(int(SR * 0.28), dtype=np.float32)
        x = np.concatenate([np.concatenate([tts(p, cache, speed=0.95), gap]) for p in parts])[:-len(gap)]
        out = os.path.join(work, vid, f'{i:02d}-{key}.wav')
        sf.write(out, x, SR)
        dur[vid].append({'key': key, 'file': out, 'secs': round(len(x) / SR, 2), 'text': text})
        print(vid, key, round(len(x) / SR, 1), flush=True)
json.dump(dur, open(os.path.join(work, 'duraciones.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
