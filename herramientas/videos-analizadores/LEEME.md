# Videos de la página «Analizadores» (MAGEN Hub)

Tres videos en español del flujo del analizador NGS, de la carga del informe del laboratorio al informe final. El caso es ficticio: el laboratorio Helixora y su panel de cáncer de mama (5 variantes), en español.

| Video | Archivo |
|---|---|
| 1. Cargar el informe del laboratorio | `ngs-1-cargar-informe` |
| 2. Resultados y proteína en 3D | `ngs-2-resultados-3d` |
| 3. El informe final | `ngs-3-informe-final` |

Van a `wp-content/uploads/magen-hub/videos/<archivo>.mp4`, con su `.jpg` (portada) y `.vtt` (subtítulos). La página los muestra solos si están.

## Cómo se rehacen
Hace falta un WordPress de prueba con MAGEN Hub y el analizador NGS, una cuenta con el rol «Analizadores MAGEN» y salida a internet (el analizador consulta sus fuentes).

1. Textos: `guiones.json` (una entrada por escena; el código de cada escena es el que usa `grabar.js`).
2. Voz: `python3 voz.py guiones.json <trabajo>`. Usa `motor_voz.py` (el mismo de MAGEN Fit): Chatterbox Multilingual, voz humana, unos 30 s por frase en CPU; con `VOZ=kokoro`, la voz rápida. Instalar: `pip install chatterbox-tts faster-whisper "setuptools<81" kokoro-onnx soundfile scipy` y `KOKORO_DIR` con `kokoro.onnx` y `voices.bin`.
3. Grabación: `node grabar.js <sitio> <usuario> <clave> <informe.pdf> <trabajo>/duraciones.json <trabajo> [video]`. Junto al PDF tiene que estar su imagen `.png` (se muestra en pantalla). Antes de grabar, carga el caso una vez sin cámara para que nada espere; la espera del informe se corta del video.
4. Montaje: `python3 montar.py <trabajo> <salida>` → MP4 (H.264 + AAC), JPG y VTT.

Regla de muo (14-dic): solo el flujo de trabajo, sin explicar el sistema ni las bases de datos.
