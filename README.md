# MAGEN System

Dos plugins de WordPress que separan al cliente del analizador NGS:

| Plugin | Dónde se instala | Qué hace |
|---|---|---|
| **MAGEN Portal** (`magen-portal/`) | Sitio público de clientes | Registro con documentos legales, perfil con «Mis solicitudes», subida privada del informe (PDF/VCF/FASTQ) y del comprobante de pago, estados y descarga del informe final. |
| **MAGEN Hub** (`magen-hub/`) | Sitio del analizador NGS | Recibe las solicitudes por una API firmada, verifica pagos (alerta de referencia repetida), abre los archivos en el analizador y envía el informe final al perfil del cliente. Panel propio en `/hub/` (acceso con el usuario de WordPress). Página interna `/analizadores/` para quien solo usa los analizadores (NGS y cariotipo), con casos «Antes y después» (solo para ver), la demo de MAGEN Fit y videos. Página interna `/mkt-fit/` para el rol mktfit: marketing de MAGEN Fit, los dos demos y los reels de Instagram. |
| **MAGEN Fit** (`magen-fit/`) | Sitio público (con el portal) | Programa de control de la obesidad: inscripción y pago por el portal, perfil del paciente `/mi-fit/` con dashboard, plan mensual, audios de PNL y gamificación; botón «MAGEN FIT» en la portada. |
| **MAGEN Fit Hub** (`magen-fit-hub/`) | Mismo sitio o uno escondido | Hub independiente de MAGEN Fit: Informe FIT, plan mensual que firman endocrinología, nutrición, entrenamiento y psicología, seguimiento y PDF. |
| **MAGEN Cloud** (`magen-cloud/`) | Sitio público (con el portal) | Capa SaaS: cuentas por laboratorio con su equipo, planes con cuotas, facturas y renovación, pasarelas (Stripe, PayPal, Mercado Pago, Binance Pay) y pagos manuales (Pago Móvil, transferencia, Zelle), cola de casos con límites por cliente, API y licencias. App del cliente en `/app/`, desde donde cada persona abre los analizadores (espejo del hub) con su saldo de análisis y recarga automática o manual. Ver `docs/SAAS.md`. |
| **MAGEN Conector** (`magen-conector/`) | Web del laboratorio cliente (opcional) | Plugin pequeño con licencia: envía casos a MAGEN y descarga los informes con el shortcode `[magen_conector]`. Sin la lógica del análisis. |

El cliente nunca ve el sitio del analizador: solo el portal. Los dos sitios hablan por una API REST privada firmada con HMAC-SHA256 (clave compartida, ventana de 5 minutos, cada firma vale una vez, lista de IP opcional) y cada envío que falla se reintenta solo.

```
Cliente ──► MAGEN Portal ──(firma HMAC)──► MAGEN Hub ──► Analizador NGS
             ▲    estados, informe final ◄──────┘
```

## Flujo
1. El cliente crea su cuenta y acepta cada documento legal con su propia casilla (términos, privacidad y datos genéticos, consentimiento informado, aviso médico, pagos y reembolsos). Se guarda versión, huella del texto, fecha, IP y navegador.
2. Nueva solicitud: estudio (con precio), archivos del estudio, método de pago (con los datos del beneficiario), referencia, fecha, monto, banco, titular e imagen del comprobante.
3. Estado **Pago en verificación** → el hub recibe la solicitud, descarga los archivos del portal (y, por defecto, el portal los borra en cuanto el hub confirma) y avisa al equipo por correo y en el escritorio.
4. En el hub: **Aprobar pago** → **En análisis**; o **No verificado** con motivo → el cliente ve un mensaje amable y un botón para subir otro comprobante sin volver a subir los archivos.
5. Con el pago aprobado se habilitan **Abrir en el analizador** (PDF/VCF) y **Enviar informe**. El PDF final aparece en el perfil del cliente → **Listo**.
6. Cada cambio de estado envía un correo al cliente (sin datos clínicos).

## Seguridad y privacidad
- Archivos fuera de la carpeta pública (`../magen-portal-privado`, `../magen-hub-privado`), con nombres aleatorios `.bin`; si el hosting no lo permite, carpeta aleatoria en uploads bloqueada con `.htaccess`/`web.config`.
- Se comprueba el contenido real de cada archivo (no basta la extensión).
- Descargas del cliente con enlaces firmados que caducan (15 min por defecto) y solo para su cuenta.
- Registro de auditoría en los dos sitios: vistas, descargas, aperturas en el analizador, pagos, informes y accesos rechazados a la API.
- Borrado automático configurable de los archivos originales.
- Clientes sin acceso a wp-admin ni barra de administración.
- Código PHP legible, sin ofuscar (el antivirus del hosting marcaba los nombres `_0x…`).

## Enganche con el analizador NGS
El analizador (repo `muonunziata/wakoo`, `proyectos/ngs-analyzer/`) trabaja en el navegador. El hub abre la página `[ngs_alphafold_analyzer]` con un token de 15 minutos y un script pasa el archivo privado al cargador «autodetect» del analizador (`window.handleQuickAutodetectFile`). Probado con la v1.86.1. FASTQ necesita antes la llamada de variantes. Para otros pipelines: acción `magen_hub_file_ready( $request, $file, $path )` y filtro `magen_hub_analyzer_url`.

## Empaquetar
```bash
herramientas/empaquetar.sh            # deja dist/magen-portal.zip y dist/magen-hub.zip
```
Instrucciones de instalación: `docs/INSTALAR.md`.
