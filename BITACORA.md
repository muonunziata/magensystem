# Bitácora

## 12-dic-2026 · versión 1.0.0
**Qué:** se crean los plugins MAGEN Portal y MAGEN Hub, más el blindaje legal del registro pedido por muo.
**Por qué:** que el cliente nunca entre al sitio del analizador NGS; todo pasa por un portal público y una API privada firmada.
**Probado** (WordPress 7.2 + SQLite, dos sitios en localhost, Playwright):
- Registro sin casillas legales → el servidor lo rechaza; con casillas → cuenta creada y aceptación guardada.
- Cliente sin acceso a wp-admin (redirige al portal).
- Solicitud con PDF + VCF y comprobante → el hub la recibe, descarga los archivos (huella verificada) y el portal los borra.
- «No verificado» con motivo → el cliente lo ve y reenvía comprobante; «Aprobar pago» → En análisis; «Enviar informe» → Listo y el cliente descarga el PDF (mismo tamaño).
- Referencia repetida (con otro formato: `0012-3456789` frente a `00123456789`) → alerta en el hub.
- Un `.pdf` falso se rechaza; un enlace de descarga manipulado se rechaza.
- Cambio de versión de un documento legal → el cliente debe aceptarlo antes de su próxima solicitud.
- «Abrir en el analizador» con el analizador NGS v1.86.1 instalado en el hub: el PDF y el VCF se cargan solos en su análisis rápido.
- Capturas en escritorio y móvil; sin errores de consola.
**Archivos:** `magen-portal/`, `magen-hub/`, `herramientas/empaquetar.sh`, `docs/INSTALAR.md`.
