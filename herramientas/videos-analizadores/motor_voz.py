"""MAGEN Fit narration engine, shared by the guided audios and videos.

VOZ=humana (default): Chatterbox Multilingual (Resemble AI, MIT), the most human open voice we found for Spanish:
natural breathing and intonation. Its timbre comes from a short reference clip that Kokoro reads (synthetic, so no
real person's voice is copied). Every sentence is checked with Whisper (faster-whisper, MIT) and generated again if
the words don't match. Chatterbox adds Resemble's inaudible watermark (Perth) to what it generates.
VOZ=kokoro: the previous voice (Kokoro, Apache-2.0, ef_dora), much faster.

Needs: chatterbox-tts, faster-whisper, setuptools<81 (Perth uses pkg_resources), kokoro-onnx, soundfile, scipy;
$KOKORO_DIR with kokoro.onnx + voices.bin. Models download from Hugging Face the first time.
"""
import difflib, hashlib, os, re, unicodedata
import numpy as np
import soundfile as sf
from scipy.signal import resample_poly

SR = 48000
MODE = os.environ.get('VOZ', 'humana')
REF_TEXT = 'Hola. Busca un lugar cómodo y respira con calma. Hoy es un buen día para cuidarte, paso a paso, con cariño y sin prisa.'
_k = _cb = _asr = None


def kokoro():
    global _k
    if _k is None:
        from kokoro_onnx import Kokoro
        d = os.environ.get('KOKORO_DIR', '/tmp/tts')
        _k = Kokoro(os.path.join(d, 'kokoro.onnx'), os.path.join(d, 'voices.bin'))
    return _k


def _trim(s, sr):
    idx = np.where(np.abs(s) > 0.006)[0]
    if len(idx):
        s = s[max(0, idx[0] - int(sr * 0.005)): idx[-1] + int(sr * 0.05)]
    n = min(len(s), int(sr * 0.03))
    if n:
        s[-n:] *= np.linspace(1, 0, n)
    return s


def _norm(t):
    t = unicodedata.normalize('NFD', t.lower())
    t = ''.join(c for c in t if unicodedata.category(c) != 'Mn')
    nums = 'cero uno dos tres cuatro cinco seis siete ocho nueve diez'.split()
    t = re.sub(r'\b(10|[0-9])\b', lambda m: nums[int(m.group(1))], t)   # Whisper writes «7, 6, 5»
    return re.sub(r'[^a-z0-9ñ ]+', ' ', t).split()


def _score(text, x, sr):
    global _asr
    if _asr is None:
        from faster_whisper import WhisperModel
        _asr = WhisperModel('small', device='cpu', compute_type='int8')
    y = resample_poly(x, 16000, sr).astype('float32')
    seg, _ = _asr.transcribe(y, language='es', beam_size=3)
    heard = ' '.join(s.text for s in seg)
    return difflib.SequenceMatcher(None, _norm(text), _norm(heard)).ratio(), heard


def _ref(cache):
    p = os.path.join(cache, 'referencia-kokoro.wav')
    if not os.path.exists(p):
        s, sr = kokoro().create(REF_TEXT, voice='ef_dora', speed=0.9, lang='es')
        sf.write(p, np.asarray(s, dtype=np.float32), sr)
    return p


def _chatterbox(text, cache):
    global _cb
    import torch
    if _cb is None:
        torch.set_num_threads(os.cpu_count() or 4)
        from chatterbox.mtl_tts import ChatterboxMultilingualTTS
        _cb = ChatterboxMultilingualTTS.from_pretrained(device='cpu')
    best, top = None, -1
    for k in range(4):
        torch.manual_seed(1985 + k)
        w = _cb.generate(text.replace('…', '...'), language_id='es', audio_prompt_path=_ref(cache),
                         exaggeration=0.38, cfg_weight=0.3, temperature=0.7)
        x = _trim(w.squeeze(0).numpy().astype(np.float32), _cb.sr)
        ok, heard = _score(text, x, _cb.sr)
        # Reject long silences or runaway endings: the length must fit the text.
        words = len(text.split())
        if len(x) / _cb.sr > 1.2 + words * 0.75:
            ok -= 0.3
        if ok > top:
            best, top = x, ok
        if ok >= 0.9:
            break
    if top < 0.8:
        print('  ! revisar:', round(top, 2), text)
    return resample_poly(best, SR, _cb.sr).astype(np.float32)


def tts(text, cache, speed=0.84):
    key = hashlib.sha1(f'{MODE}|{speed}|{text}'.encode()).hexdigest()[:16]
    p = os.path.join(cache, key + '.wav')
    if not os.path.exists(p):
        if MODE == 'kokoro':
            s, sr = kokoro().create(text.replace('…', '...'), voice='ef_dora', speed=speed, lang='es')
            x = resample_poly(_trim(np.asarray(s, dtype=np.float32), sr), SR, sr).astype(np.float32)
        else:
            x = _chatterbox(text, cache)
        sf.write(p, x, SR)
    x, _ = sf.read(p, dtype='float32')
    # Same loudness for every sentence (RMS of the voiced part about -21 dBFS), whatever the engine.
    act = x[np.abs(x) > 0.01]
    if len(act):
        x = x * min(10 ** (-21 / 20) / (np.sqrt(np.mean(act ** 2)) + 1e-9), 0.95 / (np.abs(x).max() + 1e-9))
    return x.astype(np.float32)
