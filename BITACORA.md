# Bitácora

## 12-dic-2026 · Hub 1.3.0 + Portal 1.4.0 (suspender, anonimizar y eliminar usuarios)
**Qué:** `magen-hub/includes/class-mh-clients.php` (manejador admin-post `magen_hub_clients`; operaciones suspend, restore, anonymize, delete; `purge_files()`), columnas `state` y `state_note` en clientes (DB 3), vista `cliente` y barra de acciones en `clientes` del panel. Las órdenes viajan por la cola firmada como evento `client`. En el portal, `class-mp-accounts.php` (filtro `wp_authenticate_user`, cierre de sesión, anonimizado de usuario/solicitudes/meta legal, `wp_delete_user`), y el login muestra el aviso de cuenta suspendida.
**Por qué:** muo (12-dic): «dame en el hub más opciones para eliminar usuarios».
**Probado:** ~/mgenv. Se suspendió un cliente (el portal lo bloquea con el aviso) y se reactivó (vuelve a entrar). Se anonimizaron clientes en el hub y en el portal: archivos borrados, usuario anon-N y aceptación legal conservada con la IP recortada. Se borraron dos clientes a la vez, con archivos y sin ellos (las carpetas quedan y aparecen en la auditoría). Sin la palabra de confirmación, el servidor rechaza la orden. e2e completo sin errores.
**Archivos:** `magen-hub/magen-hub.php`, `includes/class-mh-clients.php`, `class-mh-console.php`, `class-mh-db.php`, `assets/console.*`, `magen-portal/magen-portal.php`, `includes/class-mp-accounts.php`, `class-mp-api.php`, `class-mp-front.php`, `includes/i18n/*`, `herramientas/i18n_portal.py`.
## 12-dic-2026 · Portal 1.3.0 (idiomas) + Hub 1.2.0 (panel en /hub/)
**Qué:** Portal: `Magen_Portal_I18n` (es maestro en el código; diccionarios `includes/i18n/{en,fr,he}.php` generados con `herramientas/i18n_portal.py`; traduce el HTML ya armado por nodos de texto y atributos, y con `t()` los textos con sprintf). Idioma: `mp_lang` → `_wakoo_lang` de la página → locale. `lang_page()` elige la página del portal/legales del mismo idioma. Documentos legales traducidos (`legal-{en,fr,he}.php`) y editables por idioma (opción `magen_portal_legal_tr`). Correos en el idioma del cliente (meta `magen_lang`, que también viaja al hub). Hub: `Magen_Hub_Console` (`class-mh-console.php` + `assets/console.css/js`) responde en la ruta del ajuste `console_slug` sin reglas de reescritura; sin sesión manda a wp-login y vuelve; las acciones usan los mismos manejadores admin-post con `_mh_back`. Columna `lang` en clientes (DB 2). Entrada «Abrir el panel» en el menú y en la barra de administración.
**Por qué:** muo (12-dic): «el portal del cliente está solo en español, lo quiero en todos los idiomas del portal de Magen» y «quiero un hub en un link con dashboard más profesional y todo muy bien organizado; el login de acceso a ese hub es de admin de WP».
**Probado:** e2e completo en español y en inglés (registro, arrastrar archivos, rechazo, reenvío, aprobación, informe descargado por el portal). Capturas en hebreo (RTL) y francés. Panel: sin sesión → login → vuelve a /hub/; suscriptor → «sin acceso»; todas las vistas a 1440 px y en iPhone 13 con menú lateral; rechazar, aprobar, enviar informe y reintentar desde el panel vuelven al panel con su aviso. Sin errores de consola.
**Archivos:** `magen-portal/*` (i18n, front, mail, legal, storage, api, assets), `magen-hub/magen-hub.php`, `includes/class-mh-console.php`, `class-mh-admin.php`, `class-mh-db.php`, `assets/console.*`.
## 12-dic-2026 · Portal 1.2.0 + Hub 1.1.0 (informe que no llegaba, arrastrar archivos, sin bloque «Estudio»)
**Qué:** el hub sirve el informe en `GET /magen-hub/v1/report/{uid}` (firmado) y `push_status()` manda solo `report_pull`, nombre, huella y tamaño; el portal (`pull_report()`) lo descarga en streaming a la carpeta privada, comprueba `%PDF` y la huella, y si algo falla responde 502 para que el hub reintente. Las filas viejas con `_attach.report_b64` se convierten al enviarlas. `portal.js`: `preventDefault` en dragover/drop y asignación de los archivos con DataTransfer; el comprobante también es zona de arrastre. Formulario sin el bloque «Estudio». `auth()` reutiliza el resultado para la misma petición.
**Por qué:** muo (12-dic): el informe enviado desde el hub no llegaba al perfil del cliente (se quedaba en «En análisis»), no podía arrastrar el informe a la zona de carga y pidió quitar la elección del estudio.
**Probado:** e2e en ~/mgenv (portal :8081, hub :8082): registro, archivos y comprobante soltados con arrastrar, rechazo, reenvío de comprobante, aprobación, envío del informe → el portal lo descarga del hub, «Listo» y el cliente baja final.pdf (285708 bytes). Fila antigua con base64 en la cola → enviada bien. Sin errores de consola y sin falsos `api_denied`.
**Archivos:** `magen-hub/includes/class-mh-api.php`, `magen-portal/includes/class-mp-api.php`, `class-mp-front.php`, `assets/portal.js`, `assets/portal.css`, versiones.

## 12-dic-2026 · versión 1.1.1 (botón del portal en cabeceras editadas)
**Qué:** script nuevo `assets/header-link.js` (en todo el sitio, ajuste `header_link`, activo por defecto): busca la cabecera de Magen Fold (`.mfb-nav`/`.mfw-nav`) y, si no tiene ya un enlace al portal, inserta antes de las banderas un botón con el mismo marcado que los botones de Elementor, en el idioma de la página. Estilos mínimos en línea.
**Por qué:** muo vio la portada de magenfold.com sin el botón. Al actualizar un paquete, Wakoo no reemplaza las páginas editadas en el sitio, y su portada ya se había editado.
**Probado:** en el WordPress de prueba se quitó el botón de la portada (simulando una portada editada): el plugin lo añade a 1440, 820 y 390 px sin errores, y en páginas que ya lo traen no lo duplica.
**Archivos:** `magen-portal/magen-portal.php`, `includes/class-mp-front.php`, `includes/class-mp-admin.php`, `assets/header-link.js`.

## 12-dic-2026 · versión 1.1.0 (acceso y registro nuevos)
**Qué:** `MP_Front::auth_forms()` se rehace como pantalla dividida (`.mp-auth2`): panel con hélice de ADN animada en canvas, ventajas y pasos; pestañas de acceso/registro con indicador deslizante, campos con icono SVG, ver contraseña y medidor de seguridad. Estilos y script añadidos al final de `portal.css` y `portal.js`, sin librerías externas.
**Por qué:** muo pidió «una página de registro y login muy hermosa y tecnológica» y el enlace «Portal de clientes» en la cabecera de Magen Fold (eso va en el repo wakoo, paquete magen-fold-blanco).
**Probado:** WordPress con Elementor 4.0.8 + Wakoo alpha160 + paquete importado, Playwright a 1440, 820, 390 y 360 px: sin errores de consola, sin desbordes; pestañas, ver contraseña y medidor funcionan; inicio de sesión y registro completo (con las cinco casillas legales) a través de los formularios nuevos.
**Archivos:** `magen-portal/magen-portal.php`, `includes/class-mp-front.php`, `assets/portal.css`, `assets/portal.js`.

## 12-dic-2026 · versión 1.0.1 (portal con la cabecera de Magen Fold)
**Qué:** `Magen_Portal::page_id()` busca la página publicada que contiene `[magen_portal]` o `[magen_legal]`, en el contenido o en el diseño de Elementor, cuando la página guardada ya no existe. Los estilos se cargan también si el shortcode está en un diseño de Elementor.
**Por qué:** muo quiere el portal con la cabecera de Magen Fold; esa página se diseña con Wakoo (paquete magen-fold-blanco) y sustituye a la que crea el plugin.
**Probado:** WordPress con Elementor 4.0.8 y Wakoo alpha160: se mandaron a la papelera las páginas del plugin, se importó el paquete, las URL `/portal-clientes/` y `/documentos-legales/` se mantienen, y los enlaces del plugin (correos, descargas, política de pagos) apuntan a las páginas nuevas. Registro, perfil y nueva solicitud en escritorio y móvil sin errores.
**Archivos:** `magen-portal/magen-portal.php`, `includes/class-mp-front.php`, `includes/class-mp-legal.php`.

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
