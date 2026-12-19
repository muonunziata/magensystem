# Reels de Instagram de MAGEN Fit

Cinco reels verticales en español (pedido de muo, 14-dic-2026): «muy humanos», sobre salud, tecnología médica y estilo de vida, para especialistas y para el público general. Se ven y se descargan en la página interna `/mkt-fit/` del hub (pestaña Reels), con el texto de cada publicación.

| N | Archivo | Idea |
|---|---|---|
| 1 | `fit-1-no-es-voluntad` | La obesidad no es falta de voluntad: es una enfermedad crónica y compleja; MAGEN Fit empieza por entender |
| 2 | `fit-2-cuatro-especialistas` | Endocrinólogo, nutricionista, psicólogo y entrenador; el plan se aprueba con las cuatro firmas |
| 3 | `fit-3-tu-biologia` | Tecnología médica: lectura automática de los estudios y panel genético opcional |
| 4 | `fit-4-cada-dia-cuenta` | Estilo de vida: agua, pasos, comida en casa, sueño y calma; el perfil celebra cada logro |
| 5 | `fit-5-antes-y-despues` | Un antes y un después, para especialistas y para todos |

Formato: 1080×1920, 30 fps, H.264 + AAC 48 kHz, −14 LUFS, subtítulos quemados palabra a palabra (y `.srt`/`.vtt`), portada `.jpg`. Cierre con «Empieza hoy» y magenfold.com.

Regla del metraje (licencia de Pexels): ningún texto dice que las personas del video tengan obesidad ni otra condición. Las frases sobre la enfermedad van sobre planos sin personas reconocibles (ADN, laboratorio, paisajes).

## Cómo se hacen
Misma estructura que los reels de familias de Magen Fold (wakoo, PR #23).

1. `guiones-fit.json`: escenas con `eyebrow`, `big`, `clips` (id de Pexels, `ss` segundo de inicio, `cx` centro del recorte, `rate` cámara lenta) y `lines` (narración; `tts` si se lee distinto de como se escribe).
2. `python3 audio_fit.py <trabajo>`: voz humana de MAGEN Fit (`../videos-analizadores/motor_voz.py`, Chatterbox; con `VOZ=kokoro`, la rápida), música de piano y cuerdas hecha con código, línea de tiempo y subtítulos. Con Chatterbox en CPU tarda ~1 min por frase.
3. Clips: `<clips>/<id>.mp4` (ver `CREDITOS.md`). `curl -sI https://www.pexels.com/download/video/<id>/` da la dirección del archivo.
4. `node render-fit.js <trabajo> <clips> N frames` y luego `... N video` (también `stills t1,t2` y `cover t`). Después `ffmpeg -c:v copy -af loudnorm=I=-14:TP=-1.5`.

Playwright necesita `NODE_PATH=$(npm root -g)`. Fuentes: Montserrat y JetBrains Mono (OFL, `fonts/OFL.txt`).
