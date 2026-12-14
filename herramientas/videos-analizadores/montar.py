"""Builds each training video from the recording (grabar.js) and the narration (voz.py).

python3 montar.py <work dir> <out dir> [video ...]
Out: <video>.mp4 (H.264 + AAC), <video>.jpg (poster) and <video>.vtt (Spanish captions).
"""
import json, os, re, shutil, subprocess, sys
import numpy as np
import soundfile as sf

work, out = sys.argv[1], sys.argv[2]
only = sys.argv[3:]
os.makedirs(out, exist_ok=True)
durs = json.load(open(os.path.join(work, 'duraciones.json'), encoding='utf-8'))
SR = 48000


def vtt_time(s):
    h, s = divmod(s, 3600)
    m, s = divmod(s, 60)
    return '%02d:%02d:%06.3f' % (h, m, s)


for vid in durs:
    if only and vid not in only:
        continue
    d = json.load(open(os.path.join(work, vid, 'frames.json')))
    cuts = d['cuts']

    def tl(t):
        """Recording time → video time, without the cut intervals."""
        gone = sum(min(b, t) - a for a, b in cuts if t > a)
        return t - d['t0'] - gone

    frames = [f for f in d['frames'] if not any(a <= f['t'] < b for a, b in cuts)]
    end = tl(d['t1'])
    lst = os.path.join(work, vid, 'frames.txt')
    with open(lst, 'w') as fh:
        for i, f in enumerate(frames):
            nxt = tl(frames[i + 1]['t']) if i + 1 < len(frames) else end
            start = 0 if i == 0 else tl(f['t'])
            fh.write("file 'frames/%s'\nduration %.4f\n" % (f['file'], max(0.001, nxt - start)))
        fh.write("file 'frames/%s'\n" % frames[-1]['file'])
    # Narration track: each scene's voice at the moment its scene starts.
    audio = np.zeros(int((end + 1) * SR), dtype=np.float32)
    cues = []
    for m, s in zip(d['marks'], durs[vid]):
        x, _ = sf.read(s['file'], dtype='float32')
        at = int(max(0, tl(m['t'])) * SR)
        audio[at:at + len(x)] += x[: max(0, len(audio) - at)]
        # Captions: one cue per sentence, timed by its share of the text.
        parts = [p for p in re.split(r'(?<=[.:])\s+', s['text']) if p]
        total = sum(len(p) for p in parts)
        t = tl(m['t'])
        for p in parts:
            dd = s['secs'] * len(p) / total
            cues.append((t, t + dd, p))
            t += dd
    wav = os.path.join(work, vid, 'voz.wav')
    sf.write(wav, np.clip(audio, -1, 1), SR)
    mp4 = os.path.join(out, vid + '.mp4')
    subprocess.run(['ffmpeg', '-y', '-loglevel', 'error', '-f', 'concat', '-safe', '0', '-i', lst, '-i', wav,
                    '-vf', 'fps=25,format=yuv420p,fade=t=in:st=0:d=0.5,fade=t=out:st=%.2f:d=0.8' % max(0, end - 0.8),
                    '-af', 'afade=t=out:st=%.2f:d=0.8' % max(0, end - 0.8),
                    '-c:v', 'libx264', '-preset', 'slow', '-crf', '24', '-tune', 'animation', '-movflags', '+faststart',
                    '-c:a', 'aac', '-b:a', '112k', '-ac', '1', '-t', '%.2f' % end, mp4], check=True)
    with open(os.path.join(out, vid + '.vtt'), 'w', encoding='utf-8') as fh:
        fh.write('WEBVTT\n\n')
        for i, (a, b, p) in enumerate(cues, 1):
            fh.write('%d\n%s --> %s\n%s\n\n' % (i, vtt_time(a), vtt_time(b), p))
    shutil.copy(os.path.join(work, vid, 'frames', frames[min(len(frames) - 1, 5)]['file']), os.path.join(out, vid + '.jpg'))
    print(vid, round(end, 1), 's', os.path.getsize(mp4) // 1024, 'KB')
