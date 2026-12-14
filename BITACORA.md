# Bitácora

## 14-dic-2026 · Hub 1.6.0 (página interna «Analizadores»)
**Qué:**
- `class-mh-analyzers.php` (nuevo): rol `magen_analizadores` + capacidad `magen_analyzers_use`, siembra de `casamen.demo` (opción `magen_hub_an_seeded`), página en `parse_request`, reglas de acceso (`gate_front`, `gate_admin`, `login_redirect`, `show_admin_bar`, redirección desde `/hub/`), registro de conexiones (metas `magen_an_last_login`, `_last_seen`, `_last_tool`, `_last_ip`, `_logins` y filas `an_*` en la auditoría, una por persona y sitio cada 15 min), acciones `magen_hub_an_grant|create|revoke|reset` y filtros para el analizador NGS (`option_ngs_analyzer_allowed_roles`, `ngs_relay_allow_user`).
- `class-mh-analyzers-page.php` (nuevo): HTML de la página, `assets/analyzers.css` y `analyzers.js` (pestañas y visor de la demo en un iframe con `sandbox="allow-scripts"`).
- `assets/demo-fit/`: copia estática de la demo de MAGEN Fit hecha con `herramientas/demo-fit/capturar.js` (fetch/XHR anulados, CSP `connect-src 'none'`, formularios y enlaces externos desactivados, sin nonces).
- Consola: vista `analizadores` y etiquetas `an_*`; Ajustes: `analyzers_slug` y `cario_url`; Inicio: mosaico «Analizadores».
- `herramientas/videos-analizadores/`: guiones, voz (`motor_voz.py` de MAGEN Fit), grabación con screencast y montaje.
**Por qué:** muo (14-dic) pidió en el hub una sección para autorizar quién usa los analizadores (NGS y cariotipo), un sitio interno «Analizadores» donde esos usuarios solo vean los analizadores, que el hub muestre cuándo se conectaron y que casamen.demo sea el primero. Después sumó la demo de MAGEN Fit «solo visual interactivo pero totalmente desconectado» y la sección Videos: 3 videos en español del flujo, desde la carga hasta el informe, con el 3D, sin explicar el sistema ni las bases de datos.
**Probado (~/hubenv, WP 7.1.3 + SQLite, hub + NGS Alpha001 + cariotipo 0.1.4 + Fit 1.4.0/Fit Hub 1.6.0):**
- casamen.demo (creado con rol ngs_user) pasa sola a `magen_analizadores`; al entrar llega a `/analizadores/`; `/`, `/wp-admin/`, `/hub/`, `/sample-page/` y `/mi-perfil-ngs/` la devuelven ahí.
- Abre el analizador NGS sin «Sin permisos», carga el PDF, ve el 3D y genera el informe; abre el de cariotipo.
- El panel muestra 1 con acceso, las conexiones y la actividad por analizador.
- Demo de Fit dentro del iframe: sin peticiones de red fuera de los archivos de la copia y sin errores de consola; «Guardar mi día» muestra los puntos, las pestañas del hub navegan y «Ajustes» avisa «Demo desconectada».
**Archivos:** `magen-hub/magen-hub.php`, `includes/class-mh-analyzers.php` y `class-mh-analyzers-page.php` (nuevos), `class-mh-console.php`, `class-mh-admin.php`, `assets/analyzers.css|js` (nuevos), `assets/console.css`, `assets/demo-fit/` (nuevo); `herramientas/demo-fit/`, `herramientas/videos-analizadores/` (nuevos); `docs/INSTALAR.md`, `README.md`.

## 12-dic-2026 · Portal 1.6.0 + Hub 1.5.0 (resultado con informe y proteína 3D)
**Qué:**
- **Hub:**
  - `class-mh-protein.php`: `parse` (una línea por variante), `resolve` (genes_uniprot.json del analizador y, si no, la búsqueda de UniProt), `fetch` (API de predicción y PDB, que guarda solo ATOM/TER), `build` (reutiliza, une las proteínas duplicadas por UniProt y borra las que se quitaron) y `public_list`.
  - `do_report` admite actualizar sin PDF nuevo; el campo está en `Magen_Hub_Admin::protein_field()`, en los dos paneles.
  - `push_status` lleva `proteins`, y la ruta firmada `/structure/{uid}/{i}` la atiende `serve_structure`.
- **Portal:**
  - `sync_proteins` / `pull_file` en la API (502 si falla, para que el hub reintente).
  - Enlaces `report_view` (PDF inline, mismo origen) y `structure` (texto, no-store, exige la cabecera X-Magen-Viewer).
  - `Magen_Portal_Front::result()` con `?resultado=ID`, `assets/result.js` y estilos `.mp-v3d`/`.mp-res`.
  - 3Dmol en `assets/vendor/3dmol/`, con LICENSE y CREDITS.
  - Ajuste `structure_credit`.
  - Limpieza de estructuras en `class-mp-accounts.php` y `class-mh-clients.php`.
  - 26 textos nuevos en `i18n_portal.py`.
**Por qué:** muo (12-dic) quería que el cliente, al pulsar su resultado, abra una página con el informe para descargar y la proteína en 3D solo para ver. El crédito, «sumamente pequeño, casi imperceptible», a petición suya.
**Probado (~/mgenv, hub → portal reales):**
- Con «TP53 p.R175H / TP53 p.R273C / PIK3CA p.H1047R» el hub envía 2 proteínas y el portal las descarga.
- La página de resultado en es y he, en escritorio y móvil, muestra TP53 de 393 aminoácidos con sus 2 marcas, la pestaña PIK3CA, el zoom a la variante, el PDF inline y el crédito.
- El enlace directo a la estructura da 403. No hay errores de consola.
- Al actualizar sin PDF con «TP53 p.R248Q / BRCA1», TP53 se reutiliza, BRCA1 es nueva y PIK3CA se borra.
- Un gen inexistente produce un aviso.
**Archivos:** `magen-hub/includes/class-mh-protein.php` (nuevo), `class-mh-admin.php`, `class-mh-console.php`, `class-mh-api.php`, `class-mh-clients.php`, `assets/console.css`, `assets/hub-admin.css`, `magen-hub.php`; `magen-portal/includes/class-mp-front.php`, `class-mp-api.php`, `class-mp-storage.php`, `class-mp-accounts.php`, `class-mp-admin.php`, `i18n/*`, `assets/result.js` (nuevo), `assets/portal.css`, `assets/vendor/3dmol/` (nuevo), `assets/vendor/CREDITS.txt`, `magen-portal.php`; `herramientas/i18n_portal.py`.

## 12-dic-2026 · Portal 1.5.6 + Hub 1.4.6 + Admin 1.0.2 (sin WordPress a la vista)
**Qué:** en `class-magen-brand.php`, compartido:
- `panel_icons()`: los paneles propios siempre imprimen el icono (el del sitio o el M). La causa del fallo era que `has_site_icon()` siempre es verdadero, porque el filtro de icono ya devuelve uno, así que `head_links()` no imprimía nada en esos paneles.
- `faviconico()` en `do_faviconico`.
- `home_screen()` en `load-index.php`: pantalla Inicio con `home_tiles()`, ampliable con el filtro `magen_brand_home_tiles`. Reemplaza el escritorio entero, con su bienvenida, widgets y versión.
- `menu_labels()`, `no_help()`, `no_about()` y el filtro `gettext` en admin y wp-login.
- Se quitó `dashboard()`. El `remove_action('welcome_panel')` no funcionaba, porque se ejecutaba antes de que wp-admin lo registrara.

MAGEN Admin y el panel del hub llaman a `panel_icons()`.
**Por qué:** muo (12-dic) vio el icono de WordPress en la pestaña de /administracion/ y el escritorio con «Welcome to WordPress!» y «WordPress 7.2 running…». Pidió que WordPress no salga por ningún lado.
**Probado:** ~/mgenv con WP 7.2, en los dos sitios, con y sin icono propio:
- wp-admin abre Inicio, con título «Inicio · Magen Fold», menú «Inicio», sin Ayuda y sin la palabra WordPress.
- plugins, update-core, options-general, profile y pages tampoco la muestran; about.php redirige a Inicio.
- Los paneles traen los enlaces de icono, y /favicon.ico devuelve el .ico de Magen.
- Capturas en 1366 y 390 sin errores de consola.

**Archivos:** `magen-portal/includes/class-magen-brand.php`, `magen-hub/includes/class-magen-brand.php`, `magen-admin/includes/class-ma-panel.php`, `magen-hub/includes/class-mh-console.php`, `magen-portal.php`, `magen-hub.php`, `magen-admin.php`.

## 12-dic-2026 · MAGEN Mail 1.0.0 (correo propio con DKIM) + Portal 1.5.5 + Hub 1.4.5
**Qué:** plugin `magen-mail/`. `class-mm-core.php`: remitente, `wp_mail_from(_name)`, filtro `wp_mail` (asunto sin WordPress, Reply-To), `phpmailer_init` (SMTP; plantilla HTML + AltBody, Sender = From, Hostname del dominio, XMailer vacío, firma). `class-mm-dkim.php`: par RSA 2048 con OpenSSL (privada con `seal`, misma clave que Magen_Security), selector por sitio («magen» en el dominio del remitente, «magen<host>» en otro), firma con `DKIM_private_string`, consultas `dns_get_record` (DKIM/SPF/DMARC; sin NS = «no se pudo consultar») y propuestas de SPF/DMARC. `class-mm-log.php`: tabla `wp_magen_mail_log` y purga diaria. `class-mm-admin.php`: menú MAGEN Mail con Ajustes y prueba, DNS y DKIM, Registro. `Magen_Brand` cede el correo si existe `Magen_Mail` (sender/email_html delegan). Sin servicios externos, por decisión de muo.
**Por qué:** muo (12-dic): el correo de prueba llegaba «vía p3plzcpnl505663.prod.phx3.secureserver.net», no autenticado y a spam; pidió «un plugin que haga ese envío más limpio y profesional», «sin depender de nadie externo», con el correo de info@ y la identidad de Magen.
**Probado:** ~/mgenv con un SMTP falso que guarda el mensaje crudo. Los dos sitios envían como «Magen Fold <info@magenfold.com>», con MAIL FROM info@, sin X-Mailer, en multipart/alternative y con la plantilla. La firma DKIM se verificó con dkimpy contra el TXT publicado: válida en el portal («Password Reset» de WordPress) y en el hub (aviso HTML). Pantallas probadas: prueba enviada, registro con 4 filas, DNS «No se pudo consultar» en el sandbox (su DNS no responde TXT/NS). Sin errores de consola.
**Archivos:** `magen-mail/*`, `magen-portal/includes/class-magen-brand.php`, `magen-hub/includes/class-magen-brand.php`, `magen-portal/includes/class-mp-admin.php`, `magen-portal.php`, `magen-hub.php`, `herramientas/empaquetar.sh`.

## 12-dic-2026 · Remitente info@magenfold.com (Portal 1.5.4, Hub 1.4.4)
**Qué:** valores por defecto de la opción `magen_mail`: from_name «Magen Fold», from info@magenfold.com. **Por qué:** muo (12-dic): «info@magenfold.com este es el correo». **Probado:** sin ajustes guardados, la confirmación de registro sale como «Magen Fold <info@magenfold.com>». **Archivos:** `class-magen-brand.php` (portal y hub), `magen-portal.php`, `magen-hub.php`.

## 12-dic-2026 · Correo corporativo y SMTP (Portal 1.5.3, Hub 1.4.3)
**Qué:** en `class-magen-brand.php`, opción `magen_mail` (remitente + SMTP, contraseña con `Magen_Security::seal`), `sender()` como fuente única (Correo MAGEN → filtro `magen_mail_sender_fallback` con los ajustes del portal → usuario SMTP → no-reply@dominio), `phpmailer_init` para el SMTP, y la página Ajustes → Correo MAGEN con correo de prueba y su error. `Magen_Portal_Mail::sender()` delega en ella.
**Por qué:** muo (12-dic): «voy a crear un correo corporativo para que sea el que aparece como remitente».
**Probado:** contra un SMTP falso local con AUTH LOGIN. La confirmación de registro, «Password Reset» y la prueba salen como «Magen Fold <info@magenfold.com>», autenticadas. La contraseña queda guardada como `enc1:` y no aparece en el formulario. Con una contraseña mala, la pantalla muestra «SMTP Error: Could not authenticate».
**Archivos:** `magen-portal/includes/class-magen-brand.php`, `magen-hub/includes/class-magen-brand.php`, `magen-portal/includes/class-mp-mail.php`, `class-mp-admin.php`, `magen-portal.php`, `magen-hub.php`.

## 12-dic-2026 · Correos de Magen Fold (Portal 1.5.2, Hub 1.4.2)
**Qué:** `Magen_Portal_Mail::sender()` (ajustes o «Magen Fold» <no-reply@dominio>), `send()` siempre con From, `wrap()` con plantilla de tablas y logo PNG (`assets/brand/magen-fold-logo-email.png`). `Magen_Brand::mail_from/mail_name` usan ese remitente para todos los wp_mail (también los de WordPress).
**Por qué:** muo (12-dic): «el correo de confirmación que envía es de WordPress, no quiero que sea de WordPress sino de la página de magenfold.com».
**Probado:** ~/mgenv con registro de phpmailer_init. La confirmación de registro, un wp_mail de núcleo y «Password Reset» salen como «Magen Fold <no-reply@magenfold.com>». La plantilla se revisó en el navegador.
**Archivos:** `magen-portal/includes/class-mp-mail.php`, `class-mp-admin.php`, `class-magen-brand.php` (portal y hub), `assets/brand/magen-fold-logo-email.png`, `magen-portal.php`, `magen-hub.php`.

## 12-dic-2026 · Marca Magen en lugar de WordPress (Portal 1.5.1, Hub 1.4.1, Admin 1.0.1)
**Qué:** `class-magen-brand.php` (mismo archivo en portal y hub; `empaquetar.sh` lo compara junto con los iconos): CSS de wp-login, `login_headerurl/headertext/title`, `get_site_icon_url` y `<link rel=icon>` de reserva, `admin_title`, quita el nodo `wp-logo`, pie y versión, widgets de noticias, `wp_mail_from(_name)`, y en el hub escondido redirige a wp-login a quien no tiene sesión. Iconos en `assets/brand/` (M de magen-fold-blanco a 32/180/192/512, logo y escudo del NGS). Paneles con escudo y favicon; textos sin «WordPress».
**Por qué:** muo (12-dic): «el login es de wp y sale en el explorador el icono de wp; quiero que tenga toda la marca de Magen, que WP no aparezca por ningún lado visualmente».
**Probado:** ~/mgenv, los dos sitios: acceso, recuperar contraseña y 2FA a 1280 px y en móvil; título «· Magen Fold», icono Magen, sin `#wp-admin-bar-wp-logo`, pie «Magen Fold», paneles sin la palabra WordPress; sin errores de consola.
**Archivos:** `magen-portal/includes/class-magen-brand.php`, `magen-hub/includes/class-magen-brand.php`, `*/assets/brand/*`, `magen-portal.php`, `magen-hub.php`, `magen-admin/magen-admin.php`, `class-ma-panel.php`, `class-mh-console.php`, `class-mh-clients.php`, `assets/panel.css`, `assets/console.css`, `magen-admin/assets/admin.css`, `herramientas/empaquetar.sh`.

## 12-dic-2026 · MAGEN Admin 1.0.0 + Portal 1.5.0 + Hub 1.4.0 (hub administrativo, registro y seguridad)
**Qué:** Plugin nuevo `magen-admin/` (roles en `class-ma-roles.php`, tablas `wp_magen_adm_*` en `class-ma-db.php`, acciones admin-post `magen_admin_*` en `class-ma-actions.php`, panel en `class-ma-panel.php` que reutiliza el CSS/JS del panel del hub). Portal: `admin_mode()` retiene la solicitud hasta `approve_payment()`; estado de cuenta «pendiente»; `class-mp-crypto.php` (sodium secretbox, prefijo `enc1:`) para el documento; teléfono con código de país; confirmación del correo (`magen_email_verified`, `magen_verify`). Capa de seguridad común `class-magen-security.php` (mismo archivo en portal y hub; `empaquetar.sh` comprueba que sean iguales): TOTP RFC 6238 propio + QR con qrcode-generator (MIT, en `assets/vendor/`), bloqueo con transients, políticas de contraseña, inactividad (`magen_last_seen` + ping AJAX), cabeceras, endurecimiento, modo escondido, lista de IP, alertas y auditoría. Firmas de la API con límite de fallos. Hub: DB 4 (documento `text` cifrado), modo `operational_only`, ruta `/clients`.
**Por qué:** muo (12-dic): MAGEN Admin con roles por área y RRHH solo para el admin, en el sitio de los clientes («seguirán siendo solo dos sites»); «quiero que el registro de usuario tenga el ID card o Pasaporte, validación por email, número de teléfono con código de país»; «agrega todos los protocolos de seguridad digital».
**Probado:** ~/mgenv. Registro con pasaporte y +58 → correo → sin confirmar no entra (botón para reenviar) → enlace malo rechazado → enlace bueno entra; documento cifrado en la base. Pendiente → admin aprueba registro → la solicitud no llega al hub hasta aprobar el pago → hub en_analisis y modo operativo. Contabilidad (tasa, Bs→USD, CSV), RRHH (9 días hábiles, nómina → gasto), usuario de Pagos (solo ve sus áreas, RRHH 403, wp-admin → panel). Seguridad: alta de 2FA con QR, código incorrecto, código de recuperación (no se reutiliza), TOTP; bloqueo tras 5 fallos aun con la clave correcta; correos de alerta; registro demasiado rápido y clave común rechazados; cierre por inactividad; cabeceras; XML-RPC 403; ?author 301; /wp/v2/users 404; hub: REST anónimo 401, robots cerrado, noindex, API 429 tras 10 firmas malas. Registro en es y he (RTL), escritorio y móvil.
**Archivos:** `magen-admin/*`, `magen-portal/magen-portal.php`, `includes/class-magen-security.php`, `class-mp-crypto.php`, `class-mp-accounts.php`, `class-mp-api.php`, `class-mp-front.php`, `class-mp-signer.php`, `class-mp-storage.php`, `assets/portal.*`, `assets/vendor/*`, `includes/i18n/*`, `magen-hub/magen-hub.php`, `includes/class-magen-security.php`, `class-mh-*.php`, `assets/vendor/*`, `herramientas/i18n_portal.py`, `herramientas/empaquetar.sh`.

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
