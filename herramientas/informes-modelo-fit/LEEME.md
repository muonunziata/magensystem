# Informes modelo de la paciente demo de MAGEN Fit

`generar.js` crea los cuatro informes de origen de la paciente ficticia **MF-FIT-0001 · Valentina Rojas**, con los mismos datos que `Magen_Fit_Demo_Data` (paciente demo del perfil y del hub):

1. Laboratorio de sangre y orina (Helixora Diagnostics, laboratorio ficticio).
2. Panel genético de obesidad monogénica: MC4R c.105C>A p.(Tyr35Ter), heterocigota, patogénica.
3. Evaluación física: antropometría, bioimpedancia, signos vitales y pruebas funcionales.
4. Evaluación psicológica: BES, PHQ-9, GAD-7, TFEQ-R18, PSQI, Rosenberg, STOP-BANG, IWQOL-Lite.

Desde Fit Hub 1.5.0 también crea los tres informes de **MF-FIT-0002 · Daniel Gómez** (demo sin estudio genético): laboratorio, evaluación física y psicológica. `node generar.js <carpeta> 1` hace solo la demo 1 y `... 2` solo la demo 2; sin número, las dos.

Todos llevan la marca «MODELO · DATOS FICTICIOS». Para regenerarlos: `node generar.js <carpeta-de-salida>` (necesita Playwright).
Si cambian los datos de la paciente demo en `class-mf-demo-data.php`, hay que cambiarlos también aquí.
