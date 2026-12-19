# Demo de MAGEN Fit para la página «Analizadores»

`capturar.js` copia la demo de MAGEN Fit (perfil de la paciente y vista del Fit Hub, con las pacientes ficticias MF-FIT-0001 y MF-FIT-0002) a `magen-hub/assets/demo-fit/` como páginas estáticas:

- los enlaces entre páginas capturadas siguen funcionando; los demás y todos los formularios muestran «Demo desconectada»;
- `fetch` y `XMLHttpRequest` no salen a ningún sitio (más una política CSP con `connect-src 'none'`); «Guardar mi día» responde con un resultado calculado al capturar;
- se quitan los nonces y la dirección del sitio de prueba.

`node capturar.js <sitio de prueba> <usuario admin> <clave> <carpeta de salida>`. Usa una cuenta con nombre de equipo (p. ej. «Equipo MAGEN»): su nombre sale en la copia. Pedido de muo (14-dic): «solo visual interactivo pero totalmente desconectado».
