# Bitácora

## 22-dic-2026 · Todo a main: PR 9, 10 y 11
**Qué:** se unen en `main` MAGEN Cloud 1.3.0, el conector 1.0.0, Hub 1.13.1, Portal 1.8.2, Fit Hub 1.6.2 y el cariotipo 0.1.28. `instalar/opcional/paginas-magen-fold-blanco.zip` pasa a la versión de wakoo del 21-dic (portada de marketing, páginas de los programas y cuatro idiomas); la anterior era del 13-dic.
**Por qué:** muo pidió pasar todo a main y actualizar los instaladores.
**Probado:** cada zip de `instalar/` contiene lo mismo que la carpeta de su plugin; `herramientas/empaquetar.sh` sin errores (sintaxis PHP y archivos compartidos iguales).

## 22-dic-2026 · Portal 1.8.2 + Hub 1.13.1 + Fit Hub 1.6.2: segundo paso con clave ilegible
**Qué:** `class-magen-security.php` 1.0.1 (igual en los tres plugins): `totp_match()` devuelve 0 si la clave está vacía o tiene menos de 16 bytes, y mensaje propio en `screen_2fa()`.
**Por qué:** visto al llevar el mismo diseño a Wakoo (Legal.com.ve). muo pidió corregirlo.
**Probado:** WordPress 7.1.3 con el Portal, en navegador, cambiando `MAGEN_PORTAL_KEY` después del alta: con la versión anterior el código de la clave vacía entra; con la nueva no. El código normal de la app y los de recuperación siguen entrando. Hub y Fit Hub no se probaron aparte: llevan el mismo archivo (lo comprueba `empaquetar.sh`).

## 21-dic-2026 · MAGEN Hub 1.13.0: biblioteca de videos en Analizadores
- Qué: `Magen_Hub_Analyzers_Page::library()` (grupos web, instagram, familias, mktfit, fit) y `video_card()` (idiomas `<file>.<lang>.mp4` o `<file>.mp4`, póster `<file>.jpg` o `<file>.<lang>.jpg`, subtítulos .vtt, descarga). Filtro `magen_hub_video_library` para sumar grupos.
- Por qué: muo quiere en la pestaña Videos «todos los videos que tenemos».
- Probado en el hub de prueba con el usuario Interno: 7 grupos, 53 enlaces de descarga que responden, cambio de idioma en un reel, 390 px sin desborde, sin errores.

## 21-dic-2026 · MAGEN Hub 1.12.0: videos de los programas y documentos precargados
- Qué: `class-mh-analyzers-page.php` (program_videos, langs, sección de videos igual a la de MAGEN Cloud, descarga de los videos del NGS); `assets/analyzers-cloud.css/js` copiados de Cloud (empaquetar.sh comprueba que sean iguales); `Magen_Hub_Docs::preload` (carpeta `documentos-iniciales/` del plugin → carpeta privada, una vez; está en .gitignore).
- Por qué: muo no veía el documento con membrete ni los videos del home en la página Analizadores interna.
- Probado: con el usuario Interno, 2 videos de programa × 4 idiomas, cambio a hebreo, descarga, 390 px sin desborde; el documento precargado aparece y la carpeta del plugin queda vacía.

## 21-dic-2026 · MAGEN Hub 1.11.1: «Exigir organización» no bloquea al rol Interno
- Qué: `Magen_Hub_Analyzers::no_tenant_needed` (filtro `option_ngs_hub_require_tenant`) devuelve 0 para quien entra o usa el sitio con el rol Interno o Analizadores (usuario recordado en `wp_authenticate_user` prioridad 9, o el usuario actual). El rol Interno se añade a los roles del NGS.
- Por qué: muo no podía entrar con su usuario Interno («no está asociado a ninguna organización»).
- Probado: con la opción activada, el Interno entra y abre el NGS; un suscriptor sin organización sigue bloqueado; espejo (t9) sin cambios.

## 21-dic-2026 · MAGEN Hub 1.11.0: rol «Interno» y documentos internos
- Qué: la página Analizadores pasa a ser solo para el rol Interno y los administradores (`can_enter`; muo: «el rol Interno es el único rol además del admin con acceso a Analizadores»); el seed de casamen.demo queda desactivado y la consola ya no crea cuentas «Analizadores». `includes/class-mh-docs.php` (Magen_Hub_Docs: rol `magen_interno` con `magen_analyzers_use` + `magen_docs_internos`, carpeta `<privada>/documentos`, descarga `?doc=` desde la página Analizadores, formularios de la consola). `Magen_Hub_Analyzers::only()` también encierra al rol Interno en su página. Pestaña «Documentos» solo para quien tiene el rol (los administradores la ven si se dan el rol). Registro `an_doc`.
- Por qué: muo quiere el documento de patente (con membrete MAGEN) descargable solo para socios y abogados, con un rol «Interno».
- Probado en el hub de prueba: usuario Interno ve la pestaña y descarga el archivo idéntico; usuario con el rol anterior Analizadores recibe «sin acceso» (403); administrador ve todo; espejo de magenfold.com sin cambios (t9: NGS y cariotipo descuentan, 0 peticiones al hub); sin sesión va al login; la carpeta no se sirve por URL; la consola crea usuarios Interno y sube documentos; 390 px sin desborde.
- El documento no va al repo (es confidencial): se sube desde la consola.

## 21-dic-2026 · MAGEN Cloud 1.3.0: modalidad suscripción o detallado, forma de pago y checklist del informe
**Qué:** `includes/class-mc-detailed.php` (modalidad y forma de pago en `meta.modality` / `meta.pay_pref`; catálogo en la opción `magen_cloud_catalog` con estudios y opciones; `quote()`, `create()` → caso `awaiting_payment` con `options` (estudio, lista, total) + factura `kind=case` con `Magen_Cloud_Billing::create_case()`; `on_paid()` en `magen_cloud_invoice_paid` lo pasa a la cola). Tabla jobs: columnas `options` e `invoice_id` (DB 2). Las facturas de caso no anulan ni sustituyen las del plan, no tocan el período (`apply_paid_invoice`) y van a la categoría «Análisis detallados» de MAGEN Admin. La cola despacha los casos detallados aunque el plan no esté activo; en el portal llevan «Detallado · estudio», el precio, la factura y la lista para el equipo en las notas. App: pestaña «Modalidad y pago», selector «Con mi plan / Análisis detallado» en Casos, formulario con total en vivo (`assets/app.js`), varias facturas por pagar con la forma preferida primero, resumen de modalidad en Inicio, botón «Pagar» en la fila del caso. wp-admin: «Servicio detallado».
**Por qué:** muo (21-dic): dos modalidades, suscripción y detallado (el servicio de siempre, más costoso), elegir modalidad y forma de pago en el perfil, y en el unitario un checklist de todo lo que ofrecemos para el informe.
**Probado (Playwright en :8090):** elegir Detallado + Pago Móvil y guardar; Inicio muestra la modalidad; cariotipo con genes por banda, versión para el paciente y urgente → 210 USD (120+20+20+50) en el formulario y en la factura; la factura abre con Pago Móvil elegido; comprobante → «Pago en revisión»; confirmar el pago → caso en cola sin mover el período del plan; despacho → solicitud del portal «MAGEN Cloud · Detallado · Cariotipo», 210,00 USD y la lista en las notas; el formulario del plan sigue igual; móvil 390 px sin desbordes ni errores.

## 21-dic-2026 · MAGEN Cloud 1.2.0 + MAGEN Hub 1.10.2: página «Analizadores» en magenfold.com
**Qué:** Cloud `includes/class-mc-analyzers-page.php` (ruta `/analizadores/`, ajuste `analyzers_slug`; pide sesión y laboratorio; mismo HTML y clases que la página del hub; botones «Abrir» = formulario `open_app` de `/app/`; pestaña «Carga de documento»; casos «Antes y después» pedidos al hub con `Magen_Cloud_Mirror::hub_get()` y caché de 10 min, páginas por `/analizadores/?caso=&pag=` con la cabecera X-Magen-Case; videos de programas en `uploads/magen-fold/videos/programa-*.{es,en,fr,he}.mp4` y del analizador en `uploads/magen-cloud/videos/`, con enlaces `download`). `assets/analyzers.css`, `analyzers.js`, `demo-fit/` y `brand/magen-fold-mark.webp` son copias exactas de las del hub (`empaquetar.sh` lo comprueba); lo propio va en `analyzers-cloud.css/js`. La carga guarda los archivos en IndexedDB del mismo sitio y abre el analizador; `charge_js()` del espejo espera el campo de archivo del analizador, le pone los archivos y dispara `change` (así se cobra un análisis por la vía de siempre), solo en la ventana principal y si el pendiente es de ese analizador y tiene menos de 10 min. `pick_tenant()` pasa a público. Hub `class-mh-mirror.php`: `?magen_mirror_cases=list|img` con permiso firmado.
**Por qué:** muo (21-dic): «crea en magenfold.com una página exacta a Analizadores y agrega una pestaña que sea carga de documento, coloca videos y da la opción para descargarlos».
**Probado (Playwright, :8090 + :8091):** sin sesión → login del portal; 5 pestañas; 9 casos de prueba del hub con sus páginas; demo Fit abre; 14 enlaces de descarga (descarga real del video hebreo, 9 MB); cambio de idioma del reproductor; VCF desde «Carga de documento» → analizador NGS con el archivo leído, saldo −1; cariotipo con 2 fotos −1; recargar la página no vuelve a cobrar; 0 peticiones del navegador al hub; 1700/1440/1200/390 px sin desbordes ni errores de consola.

## 21-dic-2026 · MAGEN Cloud 1.1.1 + MAGEN Hub 1.10.1: cobro por carga de input
**Qué:** Cloud `class-mc-mirror.php`: `open()` ya no consume (solo exige saldo); ruta propia `/app/m/__magen/charge` (POST JSON con nonce e id único, deduplicado por sesión) que consume y avisa al hub con `?magen_mirror_count=1` y el permiso firmado (`k` tipo, `c` id); `bar()` inyecta `charge_js()`: escucha en fase de captura change de archivo, drop, input del texto pegado (1,2 s y distinto del anterior) y clic/entrada manual; sin saldo bloquea el evento y muestra un aviso. Selectores por analizador en `apps()['charge']` (NGS: #quickFileInput, #quickDropzone, #quickPasteArea, #btnAddVariant, #btnAddCnv, #txtLabAlts, #txtLabPgx; cariotipo: input de .cario-drop). `Magen_Cloud_Credits::consume()` con tipo doc/manual. Hub `class-mh-mirror.php`: cuenta en `magen_mirror_count`, no al abrir. Textos de la app y de wp-admin.
**Por qué:** muo (21-dic): «quiero que sea por carga de input, que al cargar un documento o colocar información manual ya descuente un análisis».
**Probado (Playwright, los dos sitios locales):** abrir NGS 140→140; VCF 139 (hub +1); variante manual tras el VCF no gasta; otro VCF −1; caso nuevo con variante manual −1 y la segunda no gasta; texto pegado −1; cariotipo con 2 fotos de una vez −1 (hub +1 por cada uno); con saldo 0 la foto no entra, sale el aviso y «Abrir» queda desactivado.

## 21-dic-2026 · MAGEN Cloud 1.1.0 + MAGEN Hub 1.10.0: analizar desde el perfil (espejo)
**Qué:** Cloud: `class-mc-mirror.php` (sesión con cookie en `/app/`, permiso X-Magen-Mirror firmado, proxy con curl que reenvía GET/POST/multipart, reescribe la dirección del hub en HTML/CSS/JS/JSON y en las redirecciones, quita Set-Cookie y los enlaces de la API de WordPress, lista de rutas permitidas, píldora «← Mi cuenta · quedan N análisis»), `class-mc-credits.php` (saldo en `meta.credits`, modo `meta.recharge`, recarga automática en `magen_cloud_subscription_active`, recargas manuales con registro, contadores `an`, `an_<app>`, `an_u<id>` en la tabla usage), app «Analiza ahora», wp-admin → Análisis, Ajustes → Espejo, plan `analyses`, `Magen_Cloud_Plans::get()` toma los valores por defecto del mismo plan. Hub: `class-mh-mirror.php` (permiso → usuario `mc_<hash>` con solo el rol de analizadores; sin cierre por inactividad; rutas internas → analizador; contadores en la opción `magen_hub_mirror_stats`; página «Uso desde magenfold.com»), `templates/mirror.php` (página sin tema; oculta «Volver al hub», «Inicio» y «Salir»). `docs/SAAS.md`, `instalar/`.
**Por qué:** muo (21-dic): «la gente se loguea y entra a la app desde su perfil para hacer el análisis directamente, pon contadores de análisis en el hub y pon en automático o manual la recarga… que no salga dónde está, ya que está en la página escondida, que sea como un mirror». Elegimos el espejo en el servidor (proxy inverso con permiso firmado) frente a un iframe, que deja ver la dirección del hub en el código de la página.
**Probado (dos WordPress locales: magenfold.com en :8090 con Portal + Cloud, hub en :8091 con Hub 1.10.0, NGS Alpha004 1.87.7 y Sinapsa 0.1.28):** Playwright: app → «Abrir» NGS → informe pegado con BRAF V600E y KRAS G12D: variantes, tratamientos y estructura 3D cargan por el espejo (relay del NGS por REST y admin-ajax), 0 peticiones del navegador al hub y su dirección no aparece en el HTML; cariotipo abre igual; volver a abrir el mismo analizador no gasta otro análisis; sin sesión → 403; wp-login, wp-admin, xmlrpc, usuarios REST y debug.log → 404; consola, «Analizadores» y MKT Fit del hub → analizador. curl al hub: permiso con otra clave o caducado → como visitante; permiso válido en wp-admin → acceso. Saldo: sin análisis → mensaje; período pagado en automática → saldo del plan; en manual no cambia; +10 a mano. Capturas de MAGEN Cloud → Análisis y Ajustes y de MAGEN Hub → Uso desde magenfold.com sin avisos de PHP.

## 21-dic-2026 · MAGEN Cloud 1.0.0 + MAGEN Conector 1.0.0 + Portal 1.8.1 (SaaS)
**Qué:** `magen-cloud/` (nuevo): `class-mc-db.php` (tablas tenants, members, invoices, events, usage, keys, jobs, audit), `class-mc-secrets.php` (claves cifradas o constantes de wp-config), `class-mc-plans.php`, `class-mc-tenants.php`, `class-mc-billing.php` (facturas, pagos manuales, ciclo diario, ingreso en MAGEN Admin), `gateways/` (Stripe, PayPal, Mercado Pago, Binance Pay), `class-mc-keys.php` (API y licencias, límite por minuto), `class-mc-jobs.php` (cola por cliente → solicitud pagada en el portal → hub), `class-mc-api.php`, `class-mc-app.php` (`/app/`), `class-mc-admin.php`, `assets/app.css`. `magen-conector/` (nuevo). Portal: `Magen_Portal_Legal::summary()` tolera meta vacía. `docs/SAAS.md`, `empaquetar.sh`, README, INDICE, `instalar/`.
**Por qué:** muo (21-dic): «prepara la plataforma para que sea un SAAS, entra a github ve los mejores modelos a seguir y ten preparada la opción para las pasarelas de pago más usadas». Arquitectura de la Parte 2 del documento de patente/SaaS. Referencias: Lago, Kill Bill, Hyperswitch, BoxyHQ, Polar, Paid Memberships Pro, Laravel Cashier (solo ideas).
**Probado (WP 7.2 + SQLite, Portal 1.8.1 + Cloud + Conector, APIs de los proveedores simuladas):** 34 comprobaciones de cobro: firmas válidas, falsas y viejas de Stripe; PayPal FAILURE/SUCCESS; Mercado Pago con otro request-id y con monto menor; Binance HMAC-SHA512 de salida y RSA de entrada; avisos repetidos sin cobrar dos veces; Zelle con referencia repetida; renovación, gracia, suspensión y reactivación. Por HTTP con curl: claves falsas (401), licencia sin dominio (400), segundo dominio (403), PDF falso (400), producto fuera del plan (403), cola con 1 caso a la vez, informe 409 antes de estar listo y PDF después. Playwright: las 6 pestañas de la app en 1440 px e iPhone 13, caso nuevo, crear cuenta, error amable con clave falsa de Stripe; conector enviando un caso y descargando el informe.

## 21-dic-2026 · Portal 1.8.0 + Hub 1.9.0: uso legal de AlphaFold DB
**Qué:** Portal: crédito completo y legible bajo el visor 3D (`class-mp-front.php`, `portal.css`, `structure_credit` por defecto «AlphaFold DB (EMBL-EBI / Google DeepMind)», el «· CC BY 4.0» de ajustes viejos se quita para no repetirlo), nota de uso no clínico y traducciones en/fr/he. Hub: `Magen_Hub_Protein::pick_entry()` (solo AF-<acc>-F1, providerId GDM, no complejo, pdbUrl de alphafold.ebi.ac.uk), caché en `<carpeta privada>/af-cache/<ACC>-vN.pdb` + `<ACC>.json` (metadatos 90 días), user-agent identificable; `public_list` añade entry y version.
**Por qué:** muo pidió «haz todo eso para que sea legal su uso» tras ver que la licencia de AlphaFold DB permite el uso comercial con atribución. Ninguna técnica para ocultar el uso.
**Probado:** `pick_entry` contra la respuesta real de la API para P04637 (9 entradas, elige AF-P04637-F1 aunque vaya al final; rechaza otro proveedor y otra dirección); `php -l` en todo con `empaquetar.sh`; captura del crédito con portal.css en Chromium.

## 19-dic-2026 · Las ramas de trabajo entran en `main`
**Qué:** Se unen en `main` las ramas `claude/project-thread-n1wzgt` (Hub 1.8.3, que ya contenía 1jud3o, 72o6m6 y 6q8vmp), `claude/project-thread-n06zwk` (casos clínicos con varias versiones del MAG) y `claude/indice-bitacora-20261217` (índice). `main` queda con Portal 1.7.1, Admin 1.0.3, Mail 1.0.1, Hub 1.8.3, Fit 1.4.1 y Fit Hub 1.6.1. En `instalar/` el zip del hub pasa de 1.7.0 a 1.8.3. `INDICE.md` actualizado.
**Por qué:** muo (19-dic) vio que los plugins de Magen faltaban en la carpeta «Instaladores y plugins» de Drive: el respaldo automático lee `main`, que seguía con las versiones del 12-dic. Aceptó unir las ramas.
**Probado:** la unión no tuvo conflictos de código (solo en esta bitácora); cada `Version:` de los 6 plugins coincide con su zip en `instalar/`; `php -l` sin errores en los archivos PHP.

## 17-dic-2026 · Índice y respaldo
**Qué:** Se añade `INDICE.md` (carpetas, versión vigente, instaladores y ramas pendientes) como parte de la organización de la cuenta de GitHub. Antes se hizo un respaldo completo de este repositorio (todas las ramas, `git bundle` verificado) en Google Drive, carpeta «Respaldo GitHub». Sin cambios en el código.
**Por qué:** muo pidió organizar el GitHub con un índice y una bitácora por proyecto.

## 14-dic-2026 · Hub 1.8.0 (página interna «MKT Fit» y rol mktfit)
**Qué:** `includes/class-mh-mktfit.php` (nuevo): rol `mktfit` («MKT Fit») + capacidad `magen_mktfit_use`, página en `parse_request` (prioridad 0, `/mkt-fit/`, ajuste `mktfit_slug`), reglas de acceso (`gate_front`, `gate_admin`, `login_redirect`, `show_admin_bar`, redirección desde `/hub/` y `/analizadores/`) para quien solo tiene el rol (sin capacidades de equipo ni de Analizadores), conexiones (metas `magen_mk_*`, filas `mk_*` en la auditoría), acciones `magen_hub_mk_grant|create|revoke|reset|reels` y descarga de reels con registro (`?descargar=`). `class-mh-mktfit-page.php` (nuevo): HTML de las pestañas Portada, Especialistas, Para todos, Demos y Reels; los demos abren la copia desconectada `assets/demo-fit/` en un iframe con sandbox. `assets/mktfit.css|js` (nuevos). Consola: bloque «Rol mktfit» dentro de Analizadores, subida de reels y etiquetas `mk_*`. Ajustes: «Página MKT Fit». `class-mh-analyzers-page.php`: enlace a MKT Fit para quien tenga los dos roles. `herramientas/reels-fit/` (nuevo): 5 reels en español con la voz humana de MAGEN Fit.
**Por qué:** muo (14-dic) pidió una página como la de Analizadores, exclusiva de MAGEN Fit, con portada de marketing, los dos demos y por qué es una herramienta para especialistas que marca un antes y un después en el control de la obesidad, para especialistas y público general; 5 videos tipo los de Instagram de Magen Fold, muy humanos; y después «en el hub de magen en analizadores crea un rol que se llame mktfit que son quienes tendrán acceso a esta página».
**Probado (~/hubenv, WP 7.1.3 + SQLite, Hub 1.8.0 + Fit Hub 1.6.1):** un usuario mktfit entra y llega a `/mkt-fit/`; `/wp-admin/`, `/hub/`, `/analizadores/` y `/` lo devuelven ahí. Las 5 pestañas y los 4 demos (perfil y vista del especialista de Valentina y Daniel) sin errores de consola en 1440 px, iPad y iPhone 13. El administrador da el rol a otra cuenta desde `/hub/` → Analizadores y ve conexiones y actividad.
**Archivos:** `magen-hub/magen-hub.php`, `includes/class-mh-mktfit.php` y `class-mh-mktfit-page.php` (nuevos), `class-mh-console.php`, `class-mh-admin.php`, `class-mh-analyzers-page.php`, `assets/mktfit.css|js` (nuevos), `herramientas/reels-fit/` (nuevo), `docs/INSTALAR.md`, `README.md`, `CHANGELOG.md`.

## 14-dic-2026 · Hub 1.7.0 («Antes y después»)
**Qué:** `includes/class-mh-cases.php` (nuevo): casos en `<carpeta privada>/casos-antes-despues/<id>/` (caso.json + una WebP por página), `serve()` entrega cada página solo con la cabecera `X-Magen-Case` y después del control de acceso de la página (`Magen_Hub_Analyzers::maybe_render`, parámetros `caso` y `pag`), subida de zips (`magen_hub_cases_upload`, solo WebP reales y caso.json), importación desde `uploads/magen-hub-casos/` (`magen_hub_cases_folder`, borra los zips) y borrado (`magen_hub_cases_clear`). `class-mh-analyzers-page.php`: pestaña, lista y visor; `analyzers.js`: búsqueda, filtro, visor con lienzo, marca de agua, carga perezosa, teclas y bloqueos (menú, arrastrar, copiar, Ctrl+S/P, imprimir), y `hashchange` para las pestañas; `analyzers.css`; `class-mh-console.php`: tarjeta de carga y etiquetas de auditoría; `console.js`: aviso si los archivos superan el límite de subida. `Magen_Hub_Analyzers::touch()` pasa a pública (registra `an_case`). `herramientas/casos-antes-despues/preparar.py`: PDF → WebP de 1240 px, caso.json con título, gen, estudio y resultado leídos del LAB, zips por partes.
**Por qué:** muo (14-dic) envió los informes LAB (antes del analizador) y MAG (resultado) y pidió «un sistema donde se pueda ver el antes y el después… una lista con estos ejemplos que no sean descargables, solo que se visualicen». Va en el hub escondido porque es material interno de NGS.
**Probado (WP 7.2 + SQLite, hub 1.7.0):** el aviso de tamaño salta con 19 MB y límite de 10 MB; parte 1 subida por el formulario (10 casos) y partes 2 y 3 importadas desde la carpeta (18 casos, zips borrados). casamen.demo ve los 28 casos; «alport» deja 4; C02 lado a lado; paso de caso con flechas; Prueba 02 en Paciente/EN. La URL de una página sin la cabecera da 404, con la cabecera 200 image/webp, y sin sesión redirige al acceso. Ninguna etiqueta `<img>` en el visor. Sin errores de consola en 1440, 820 y 390 px.
**Archivos:** `magen-hub/magen-hub.php`, `includes/class-mh-cases.php` (nuevo), `class-mh-analyzers.php`, `class-mh-analyzers-page.php`, `class-mh-console.php`, `assets/analyzers.css|js`, `assets/console.js`, `herramientas/casos-antes-despues/` (nuevo), `docs/INSTALAR.md`, `README.md`.

## 14-dic-2026 · Enlace a magenfold.com en todas las páginas
**Qué:** `class-magen-brand.php` (igual en portal, hub y fit-hub): `SITE`, `site_url()` (filtro `magen_site_url`), `site_label()`, `site_link()`; enlace al pie del acceso, mosaico en Inicio cuando el sitio no es magenfold.com, logo y nombre del correo hacia magenfold.com. Enlace en la barra lateral de `class-mh-console.php`, `class-mfh-console.php` y `class-ma-panel.php`, en la cabecera de `class-mh-analyzers-page.php` y de `class-mf-patient.php` (con `fit.css`/`analyzers.css` para el móvil: solo el globo), pie de los PDF en `shared/class-mf-print.php`, y logo del correo en `class-mm-core.php`. Cada llamada usa `method_exists` por si carga antes una copia vieja de Magen_Brand. Rama une PR #1 (Fit) y la rama del Hub 1.6.0.
**Por qué:** muo (14-dic): «quiero que todas las páginas tengan un link a magenfold.com, por ejemplo MAGEN Fit no lo tiene».
**Probado (WP 7.1.3 + SQLite, los 6 plugins en el mismo sitio):** `/mi-fit/?demo=1`, `/mi-fit/`, `/hub/`, `/fit-hub/`, `/administracion/`, `/analizadores/` e Inicio en 1440 px y 390 px: el enlace se ve en todas y va a https://magenfold.com/, sin errores en la consola. Acceso con el enlace al pie. El correo de MAGEN Mail lleva magenfold.com.
**Archivos:** los de arriba, más las versiones de los 6 plugins.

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

## 13-dic-2026 · Voz humana en audios y videos de las demos
**Qué:** `herramientas/audios-fit/motor_voz.py` (Chatterbox Multilingual con referencia sintética de Kokoro, verificación con faster-whisper y hasta 4 intentos por frase, volumen igual por frase, modo `VOZ=kokoro`); `voz.py` de audios y de videos usan ese motor; `videos-fit/render.js` mezcla con la misma cadena cálida que los audios y `render.html` usa el `Sound()` envolvente con `duration`.
**Por qué:** muo (13-dic): «sí» a regenerar los videos con el sonido nuevo, y la voz «lo más humana posible».
**Probado:** 181 frases generadas y transcritas con Whisper; una frase mal pronunciada («Inhala calma») se generó de nuevo. Transcripción completa de un audio y de un video, iguales al guion. Volumen de la voz parejo (±1 dB) con el fondo 8 a 10 dB por debajo. Perfil demo 1 y 2: MP3 y MP4 nuevos suenan, sin errores de consola.

## 13-dic-2026 · MAGEN Fit 1.4.0 (videos en Hoy, sonido envolvente y voz cálida)
**Qué:** `fit.js`: tarjeta de videos en Hoy (`videoCards( hl )` con «Video de hoy»), `voice()` puntúa las voces naturales, lectura frase por frase, reproductor de MP3 con subtítulos por línea de tiempo (`D.audios_mp3`); `hypno.js`: `Sound()` nuevo con sala (`room()`, convolución), acorde con paneo que se mueve, mar en estéreo, campanitas y cuencos en estéreo (opción `duration` para render sin conexión); `class-mf-patient.php`: `mp3s()`; `herramientas/audios-fit/` (guiones, voz Kokoro frase a frase, mezcla con Playwright + ffmpeg y volumen lineal de dos pasadas).
**Por qué:** muo (13-dic): «no veo los videos en el perfil demo» y «mejora los audios con sonidos envolventes y la voz más humana y cálida».
**Probado:** ver la entrega de este día en el hilo: demos 1 y 2 en 1440 px y 390 px, videos desde Hoy, audios MP3 con subtítulos, voz en vivo sin MP3 y sin errores de consola; 10 MP3 medidos (voz ≈10 dB sobre el fondo).

## 13-dic-2026 · MAGEN Fit 1.3.0 + Fit Hub 1.6.0 (audios hipnóticos y 5 videos)
**Qué:** `magen-fit/assets/hypno.js` (5 visuales en canvas y `Sound()` con Web Audio: drone, binaural, mar y cuencos; sirve en vivo y sin conexión); `Magen_Fit_Mind::videos()` en los compartidos (5 guiones por paciente según motivo, BES/TFEQ, PSQI/STOP-BANG/apnea, autoestima); reproductor de audio con imagen y paisaje sonoro, reproductor de video a pantalla completa en `fit.js`, tarjetas en Mi plan → Mente; `videos_of()` y `mp4s()` en `class-mf-patient.php`; lista en la pestaña Psicológico del hub; `herramientas/videos-fit/` (guiones, voz Kokoro, render con Playwright + ffmpeg).
**Por qué:** muo (13-dic): mejorar los audios con sonidos hipnóticos y 5 videos con efectos visuales hipnóticos basados en el análisis, aplicados a las dos demos.
**Probado:** demos 1 y 2 en 1280 px y 390 px: los 5 videos abren, arrancan, muestran subtítulos y cierran; audio con imagen; sin errores de consola. 10 MP4 renderizados (≈2 min cada uno) y revisados por cuadros y volumen.

## 13-dic-2026 · MAGEN Fit 1.2.0 + Fit Hub 1.5.0 (genética opcional, demo 2, perfil nuevo)
**Qué:** hub: `no_genetics()`, `readiness()` con 3 o 4 estudios, acción `nogen` (tarjeta en Estudios; guarda lo anterior en la opción `mfh_gen_prev_<id>`), `create_demo( $n )` con `demo_files()`, `seed_demo()` crea las dos demos (opción `magen_fit_hub_demo_seeded` = '2'), Documentos y Ajustes con las dos demos; `assets/demo/*-2.pdf/.jpg`. Compartidos: `Magen_Fit_Demo_Data` con `code( $n )` y `profile2()`; el motor escribe «Plan sin estudio genético» y cambia el pescado si el paciente no lo come. Reader: signo ilegible → aviso «Revisa el signo». Perfil: `fit.js` reescrito (Hoy, Mi plan, Progreso, Logros; reproductor abajo), estilos nuevos en `fit.css`, `?demo=2` en `class-mf-patient.php`. Generador `informes-modelo-fit/generar.js` con la demo 2.
**Por qué:** muo (13-dic): opción de analizar sin examen genético, otra demo sin genética y un perfil del usuario más amigable, gráfico, simple y directo.
**Probado:** lectura de los 3 PDF de MF-FIT-0002 con pdftotext y en el navegador (21 + 19 + 15 valores iguales a la demo); botón sin genética ida y vuelta (4 de 4 → 3 de 3 → 4 de 4); demo 2 en el hub (Estudios, Laboratorio, Plan completo) sin errores; perfil abierto demo 1 y 2 en 1440 px y 390 px: guardar el día, cambiar de pestaña, menú por día y audio sin errores de consola; PDF del plan 200.

## 13-dic-2026 · MAGEN Fit Hub 1.4.0 (lectura automática de estudios)
**Qué:** `assets/vendor/pdfjs/` (PDF.js 4.10.38, Apache 2.0, renombrado a .js); `assets/reader.js` (extrae el texto por líneas, une los fragmentos con interletraje y descarta el texto girado de las marcas de agua; ventana de revisión); `includes/class-mfh-reader.php` (reglas por campo del Informe FIT, conversión de unidades, presión, pasos, etapa de cambio, variante HGVS, cigosidad, clasificación, MLPA y riesgo poligénico; repara símbolos que algunas fuentes llevan a la zona de uso privado); `ajax_read` y `do_autofill` en la consola; al subir un PDF se abre la lectura sola.
**Por qué:** muo (13-dic): que al cargar los exámenes el sistema haga el resto.
**Probado:** con los 4 informes modelo de MF-FIT-0001, subidos a un paciente vacío por el navegador: 23 + 9 + 19 + 15 valores, todos iguales a los de la demo (incluida la variante NM_005912.3:c.105C>A p.(Tyr35Ter)); texto de prueba con «glicemia», mmol/L, µmol/L, nmol/L y plaquetas en /mm³.

## 13-dic-2026 · MAGEN Fit Hub 1.3.1 (órdenes para enviar)
**Qué:** `Magen_Fit_Hub_Orders::lab_send()` y `genetic_send()`; documentos `orden_lab_envio` y `orden_gen_envio` en Documentos (en blanco y de la demo) y en la pestaña Estudios.
**Por qué:** muo (13-dic): «ambas órdenes sin el para qué se usa, la que se enviará a los laboratorios, solo el requerimiento».
**Probado:** las 4 (en blanco y de MF-FIT-0001) responden 200 y salen en 1 página A4.

## 13-dic-2026 · MAGEN Fit Hub 1.3.0 (órdenes de laboratorio y genética)
**Qué:** `includes/class-mfh-orders.php` (nuevo, solo del hub): `lab()` y `genetic()`; `print_doc` atiende `orden_lab` y `orden_gen` con o sin paciente; tarjetas en Documentos (en blanco y de la demo) y bloque «Órdenes para el paciente» en la pestaña Estudios.
**Por qué:** muo (13-dic): «en el hub, en documentos, coloca la orden para el laboratorio genético y el no genético».
**Probado:** las 4 órdenes (en blanco y de MF-FIT-0001) responden 200, salen en 2 páginas A4 cada una, sin avisos de PHP ni errores de consola.

## 13-dic-2026 · MAGEN Fit Hub 1.2.2 (demo al actualizar)
**Qué:** `Magen_Fit_Hub::seed_demo()` en `init` (prioridad 30) y en la activación, una sola vez (opción `magen_fit_hub_demo_seeded`); crea la demo si falta MF-FIT-0001.
**Por qué:** muo instaló el Fit Hub y la lista de pacientes salía vacía: al reemplazar un plugin activo no corre el gancho de activación.
**Probado:** sin la demo y sin la opción, la primera carga del sitio la crea con sus 4 estudios y el plan publicado; las cargas siguientes no la duplican; pestañas sin errores.

## 13-dic-2026 · MAGEN Fit Hub 1.2.1 (junto al hub NGS en el sitio escondido)
**Qué:** `magen-fit-hub.php`: método `security()`; si existe `Magen_Hub`, se llama en `plugins_loaded` con prioridad 20 para que MAGEN Hub configure primero la seguridad (registro, nombre en correos) y el Fit Hub solo sume sus capacidades de equipo.
**Por qué:** muo (13-dic): «el fit hub va en el escondido».
**Probado:** sitio con MAGEN Hub 1.5.0 + Fit Hub: `/hub/` y `/fit-hub/` piden acceso; `/wp/v2/users` cerrado; las rutas `magen-hub` y `magen-fit-hub` responden «firma ausente» (abiertas para el portal); ping firmado en los dos sentidos entre magenfold (MAGEN Fit) y el hub escondido: correcto; pestañas del paciente sin errores.

## 13-dic-2026 · MAGEN Fit Hub 1.2.0 (pestañas por factor y plan completo)
**Qué:** `class-mfh-console.php`: `tab_laboratorio`, `tab_fisico`, `tab_psicologico` (análisis + plan en dos columnas con `two()`, `factor_head()`, `notes_box()`, `findings_of()`) y `tab_completo` (iframe del plan del paciente, que se ajusta a su alto y quita la barra de imprimir). La pestaña «Plan» pasa a «Aprobación». Estilos `mfh-two`, `mfh-labt`, `mfh-range`, `mfh-idx`, `mfh-kv`, `mfh-week`, `mfh-mweek` y demás en `fit-hub.css`.
**Por qué:** muo (13-dic): «en el hub se vea cada uno de los 3 factores, lab, físico y psicológico, con el análisis y el plan, y una pestaña Plan completo con lo que se colocará en el perfil del usuario».
**Probado:** las 4 pestañas en la demo (con plan), en un paciente con plan publicado y en uno nuevo sin datos (avisa y enlaza a generar), escritorio 1440 y móvil 390, sin errores de consola ni avisos de PHP.

## 13-dic-2026 · MAGEN Fit 1.1.0 + Fit Hub 1.1.0 (demo abierta, estudios y flujo guiado)
**Qué:**
- `class-mf-patient.php`: `render_demo()` y `demo_rec()` construyen la demo en memoria desde Demo_Data. `ajax_demo_checkin` (también sin sesión) calcula XP, insignias y nivel sin escribir nada. Ajuste `demo_public`. En fit.js, el modo `D.demo`.
- Hub: columna `files` (BD v2); `tab_estudios`, `do_upload` (comprueba el contenido real: PDF, JPG, PNG o WebP; 15 MB) y `serve_file` con auditoría; carpeta privada `uploads/magen-fit-hub-<clave>` con .htaccess y web.config; `readiness()` y `stepper()`. Los PDF y vistas previas de la demo van en `assets/demo/`. `create_demo` adjunta los 4 estudios y usa el uid de `demo.fit` si está en el mismo sitio. Al activar, si no hay pacientes, crea la demo.
**Por qué:** muo (13-dic): «la cuenta demo totalmente abierta para que vea cómo se ve», «que esa cuenta demo se vea reflejada en el hub con todos los exámenes y el resultado», y el flujo: cargar los estudios uno por uno en el analizador, que este genere el plan mensual y que el plan aparezca en el perfil después de que los especialistas lo aprueben.
**Probado:**
- La demo abierta sin sesión: guardar el día da +10 XP y no escribe nada; el PDF de la demo responde 200.
- Hub: los 4 estudios de la demo se ven, abren el PDF (200, application/pdf) y sin sesión redirigen al acceso. La subida de un PDF funciona. El paciente nuevo muestra el paso 1 y el botón de generar bloqueado.

## 13-dic-2026 · MAGEN Fit 1.0.0 + MAGEN Fit Hub 1.0.0 + Portal 1.7.0
**Qué:**
- `magen-fit/`: tienda en user meta y tablas `magen_fit_checkins` y `magen_fit_outbox`; API `/magen-fit/v1/event|ping`; puente con el portal (`class-mf-bridge.php`); perfil `/mi-fit/` (`class-mf-patient.php`, `assets/fit.js`, `assets/fit.css`); CTA; ajustes y demo `demo.fit`.
- `includes/shared/` (copia idéntica en los dos plugins, empaquetar.sh lo comprueba): Core (firma HMAC y outbox; entrega en proceso si el hub está en el mismo sitio), Schema (Informe FIT), Engine (Mifflin-St Jeor, HOMA-IR, TyG, FIB-4, CKD-EPI 2021, síndrome metabólico, Enright, Karvonen; fármacos según genética y contraindicaciones), Mind, Game, UI, Print y Demo_Data.
- `magen-fit-hub/`: tablas de pacientes, planes, registros, auditoría y outbox; API `/magen-fit-hub/v1/ping|enroll|checkin`; consola `/fit-hub/` con el estilo de MAGEN Admin; roles por especialidad con permisos de firma.
- Portal 1.7.0: `class-mp-front.php` (`payment_fields` público, `take_payment`, filtro del enlace) y `class-mp-api.php` (filtro `magen_portal_forward_to_hub` y acción `magen_portal_request_kept`).
- `herramientas/informes-modelo-fit/generar.js`: 4 informes modelo ficticios de MF-FIT-0001.

**Por qué:** muo (13-dic) pidió una versión **MAGEN Fit** 100 % para obesidad: un informe que diga qué pruebas se necesitan y por qué, un plan mensual (medicina de precisión, dieta, rutina física y psicológica con PNL e hipnosis) validado por un equipo, un perfil del paciente gráfico y motivador con gamificación, un plugin aparte con un hub independiente con la misma metodología, el botón «MAGEN FIT» en la portada y un usuario demo. «Garantizar resultados» quedó como metas con seguimiento; los fármacos son referencia para el médico.

**Probado (~/fitenv: sitio 1 :8090 con portal + Fit, sitio 2 :8091 con Fit Hub):**
- Ping firmado en las dos direcciones.
- Inscripción real desde `/mi-fit/` con comprobante: la solicitud llega al hub de Fit (no al NGS).
- En el hub: Informe FIT por formulario → plan → nota de nutrición (quita la firma) → 4 firmas → publicar. El perfil recibe el plan y la solicitud del portal pasa a «listo».
- El mismo flujo con el hub en el mismo sitio, sin configurar nada. El sitio sigue público.
- Capturas del perfil y del hub en escritorio y móvil, sin errores de consola. PDF con Chromium.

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

### Reels MKT Fit generados (14-dic)
- Los 5 reels en español (35–42 s, 1080×1920, voz Chatterbox, −14 LUFS) salieron de `herramientas/reels-fit/`. No van en el repo: se entregan aparte en `reels-mkt-fit.zip`, que trae la carpeta `magen-hub/mktfit/` y se descomprime en `wp-content/uploads/`.
- Probado en local: la pestaña Reels muestra los 5, «Descargar» baja el mp4 completo, y «Crear un usuario mktfit» crea la cuenta y la pone en la lista.

### Hub 1.8.1: avisos dentro del bloque MKT Fit (14-dic)
- Problema: muo creaba un usuario mktfit en producción y no veía ningún aviso ni el usuario en la lista. Causa: `Magen_Hub_MktFit::back()` volvía a `#mktfit`, pero el aviso (`.hc-toast`) se pinta arriba de la consola y `console.js` lo esconde a los 9 s, así que un error (contraseña débil, usuario o correo existente) pasaba sin verse.
- Arreglo: `back()` añade `magen_box=mktfit`; la consola no pinta ese aviso arriba y `mktfit_block()` lo muestra dentro del bloque (`.hc-msg`, fijo). El campo de contraseña lleva `minlength=10` y la regla en el texto. `console.js` limpia `magen_box` de la dirección. `#mktfit` tiene `scroll-margin-top`.
- Probado en local con Playwright: contraseña solo con letras → aviso rojo visible en el bloque; contraseña válida → aviso verde y el usuario aparece en la lista. Sin errores de consola.
- Archivos: `magen-hub/magen-hub.php`, `includes/class-mh-mktfit.php`, `includes/class-mh-console.php`, `assets/console.js`, `assets/console.css`.

### Hub 1.8.2: login de mktfit junto al NGS y cuenta demo (14-dic)
- Problema: con el analizador NGS activo y «Exigir organización», `ngs_hub_block_login` (filtro `wp_authenticate_user`, prioridad 10) devuelve `ngs_access_denied` a quien no tiene `ngs_tenant_id`, así que las cuentas mktfit no podían entrar.
- Arreglo: `Magen_Hub_MktFit` guarda el usuario en `wp_authenticate_user` (prioridad 9) y en la 11 deshace solo ese error, si la cuenta tiene el rol mktfit, no está suspendida (`ngs_user_status`) y no tiene organización. Si tiene organización, el motivo del NGS se respeta.
- Cuenta demo `magenfit.demo@magenfold.com` (constante `SEED`): en `ensure_role()` recibe el rol si existe, por usuario o por correo (opción `magen_hub_mk_seeded`). Si no existe, la consola llena el formulario de crear con ella. La contraseña no va en el código.
- Probado en local con un mu-plugin que imita el control del NGS: un suscriptor sin organización es rechazado con el mensaje del NGS; la cuenta demo (creada como suscriptor) recibe el rol mktfit sola y entra directo a `/mkt-fit/`.
- Archivos: `magen-hub/magen-hub.php`, `includes/class-mh-mktfit.php`, `includes/class-mh-console.php`.

### Hub 1.8.3: «Plan completo» en las demos desconectadas (15-dic)
- Problema: en `assets/demo-fit/hub-p{1,2}-completo.html` el iframe apuntaba a `#demo-off` y la CSP de la copia tenía `frame-src 'none'`, así que Chrome mostraba «Este contenido está bloqueado».
- Arreglo: el iframe carga `perfil-paciente(-2).html?embed=1`, la CSP pasa a `frame-src 'self'`, y un script pequeño en cada página quita la barra al ir embebido y avisa su altura por `postMessage` (la página que lo contiene ajusta el iframe). Hace falta porque las páginas corren en un iframe con sandbox y no pueden leerse entre sí. `herramientas/demo-fit/capturar.js` hace lo mismo al regenerar.
- Probado en local con Playwright: /mkt-fit/ → Demos → Daniel, vista del especialista → Plan completo muestra el perfil de Daniel (iframe de 1665 px), sin errores de CSP.
