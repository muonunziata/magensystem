# Audios guiados de MAGEN Fit (voz cálida + sonido envolvente, en MP3)

Cada plan trae 5 audios guiados (`Magen_Fit_Mind::audios()`): Mi porqué, La ola del antojo, Calma y visualización, Calma para dormir y Mi yo del futuro. Sin archivos, el perfil los lee con la mejor voz natural que tenga el teléfono o la computadora y genera el sonido envolvente en vivo (`magen-fit/assets/hypno.js`).

Si existe `wp-content/uploads/magen-fit/audios/<CÓDIGO>-<clave>.mp3` (con su `.json` de subtítulos al lado), el perfil reproduce ese MP3: voz neuronal cálida y paisaje sonoro ya mezclados. Esta carpeta los fabrica para las dos demos (MF-FIT-0001 y MF-FIT-0002).

1. `wp eval-file guiones.php /tmp/guiones-audios.json`: textos personalizados de las dos demos.
2. `KOKORO_DIR=<carpeta con kokoro.onnx y voices.bin> python3 voz.py /tmp/guiones-audios.json <trabajo>`: voz frase por frase, con una pausa de respiración entre frases y una campana con silencio al final de cada bloque. El motor está en `motor_voz.py`:
   - Por defecto (`VOZ=humana`), **Chatterbox Multilingual** (Resemble AI, licencia MIT), la voz abierta más humana que encontramos en español: respira y entona de forma natural. Su timbre sale de una frase corta que lee Kokoro, así que no copia la voz de ninguna persona real. Cada frase se comprueba con Whisper (faster-whisper, MIT) y se repite si las palabras no coinciden. Chatterbox agrega a su audio la marca de agua inaudible de Resemble (Perth). Es lenta en CPU: unos 40 s por frase, y la primera vez descarga los modelos.
   - `VOZ=kokoro`: la voz anterior (Kokoro, Apache-2.0, `ef_dora`), mucho más rápida.
   - Instalar: `pip install chatterbox-tts faster-whisper "setuptools<81" kokoro-onnx soundfile scipy`. Python 3.13 funciona con torch 2.6 de CPU.
3. `node mezcla.js <trabajo> <salida> [MF-FIT-0001-porque ...]`: genera el paisaje sonoro con OfflineAudioContext (`fondo.html` + `hypno.js`: acorde cálido que se mueve de izquierda a derecha, sala con eco, mar que pasa de un lado al otro, campanitas lejanas, ondas binaurales suaves y cuencos), da calidez a la voz (ecualización, compresión suave y un poco de sala) y deja el volumen igual en todo el archivo. Sale MP3 estéreo 128k + JSON.

Copiar los `.mp3` y `.json` de la salida a `wp-content/uploads/magen-fit/audios/`.

Es apoyo para relajarse y motivarse, no un tratamiento. Mejor con audífonos; no escuchar mientras se maneja.
