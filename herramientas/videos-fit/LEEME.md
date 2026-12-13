# Videos guiados de MAGEN Fit (versión narrada en MP4)

Cada plan trae 5 videos guiados con imágenes hipnóticas lentas, hechos con el análisis del paciente (`Magen_Fit_Mind::videos()`): respiración, su porqué, su conducta alimentaria (ola del antojo o comer con calma), sueño y su yo del futuro. En el perfil se ven en vivo: mismas imágenes (`magen-fit/assets/hypno.js`), voz del navegador y sonido relajante (drone, ondas binaurales suaves, mar y cuencos).

Si existe `wp-content/uploads/magen-fit/videos/<CÓDIGO>-<id>.mp4`, el perfil reproduce ese MP4 en su lugar. Esta carpeta los fabrica para las dos demos (MF-FIT-0001 y MF-FIT-0002) con voz Kokoro.

1. `wp eval-file guiones.php /tmp/guiones.json`: guiones de las dos demos.
2. `KOKORO_DIR=<carpeta con kokoro.onnx y voices.bin> python3 voz.py /tmp/guiones.json <trabajo>`: voz, línea de tiempo y campanas. Usa el mismo motor que los audios (`../audios-fit/motor_voz.py`): Chatterbox, la voz humana, por defecto, o Kokoro con `VOZ=kokoro`. Modelos de Kokoro en github.com/thewh1teagle/kokoro-onnx (release model-files-v1.0).
3. `node render.js <trabajo> <salida> [MF-FIT-0001-respira ...]`: dibuja `render.html` cuadro a cuadro (1280×720, 24 fps) con Playwright, genera el sonido con OfflineAudioContext y mezcla con ffmpeg (H.264 + AAC). La voz lleva la misma calidez que los audios y el fondo es el sonido envolvente de `hypno.js`.

Seguridad: sin destellos ni parpadeos; el brillo cambia despacio. Son apoyo para relajarse y motivarse, no un tratamiento.
