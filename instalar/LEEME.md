# Qué instalar (últimas versiones, 14-dic-2026)

Novedad (Hub 1.7.0): pestaña **Antes y después** en `/analizadores/`, con los informes del laboratorio al lado del resultado de Magen Fold, solo para ver. Los casos se suben aparte (ver el punto 9 del sitio 2).

Novedad: todas las páginas (perfil de MAGEN Fit, `/hub/`, `/fit-hub/`, `/administracion/`, `/analizadores/`, acceso, correos y PDF) llevan un enlace a **magenfold.com**.

En cada plugin: Plugins → Añadir nuevo → Subir plugin → elegir el zip → **Reemplazar el actual** si ya estaba → Activar. Sigue el orden de los números.

## Sitio 1: magenfold.com (portal, administración y perfil de MAGEN Fit)
1. `1-magen-portal-1.8.2.zip`: portal de clientes, con «Ver resultado» y la proteína 3D, en 4 idiomas. Desde 1.8.0 el crédito de AlphaFold DB bajo la proteína 3D se lee bien y lleva la licencia, los cambios y las citas.
2. `2-magen-admin-1.0.3.zip`: administración (clientes, pagos, contabilidad, RRHH) en `/administracion/`.
3. `3-magen-mail-1.0.1.zip`: correo con la marca y firma DKIM propia.
4. `4-magen-fit-1.4.1.zip`: MAGEN Fit (perfil `/mi-fit/` simple, demos abiertas en `/mi-fit/?demo=1` y `/mi-fit/?demo=2` sin genética, 5 videos guiados por paciente que se ven desde «Hoy» y desde Mi plan, audios con voz cálida y sonido envolvente, y botón «MAGEN FIT» en la portada).
5. `5-magen-cloud-1.3.0.zip` (nuevo, 21-dic): MAGEN como SaaS. Cuentas por laboratorio en `/app/`, planes, facturas, pasarelas de pago (se activan en MAGEN Cloud → Pasarelas de pago con tus claves) y pagos manuales, API y licencias. Desde 1.1.0 cada persona abre los analizadores desde su perfil en `/app/` (espejo del hub: no se ve su dirección), con saldo de análisis (se descuenta uno al cargar cada documento o al meter datos a mano en un caso sin documento) y recarga automática o manual en MAGEN Cloud → Análisis. Configura el espejo en MAGEN Cloud → Ajustes con la misma clave que en el hub. Desde 1.2.0 trae la página **Analizadores** en `/analizadores/` (igual a la del hub, con «Carga de documento» y videos descargables): sube los tres videos del analizador a `wp-content/uploads/magen-cloud/videos/` (zip `videos-analizadores-magenfold.zip`); los de los programas ya están en `uploads/magen-fold/videos/`. Desde 1.3.0 el cliente elige en su perfil la modalidad (suscripción o detallado por caso) y la forma de pago; los estudios, la lista del informe y los precios del detallado se ponen en MAGEN Cloud → Servicio detallado. Guía en `docs/SAAS.md`.
6. Carpeta `videos-demo/`: NO es un plugin. Son los 10 videos narrados de las dos demos (≈100 MB). Súbelos a `wp-content/uploads/magen-fit/videos/` (crea las carpetas si no existen), por el administrador de archivos del hosting. Si no los subes, las demos muestran la versión en vivo de los mismos videos.
7. Carpeta `audios-demo/`: NO es un plugin. Son los 10 audios narrados de las dos demos con voz cálida y sonido envolvente (≈24 MB, cada `.mp3` con su `.json`). Súbelos a `wp-content/uploads/magen-fit/audios/`. Si no los subes, el perfil usa la voz del teléfono o la computadora con el sonido envolvente en vivo.
8. Al terminar: Ajustes → Enlaces permanentes → Guardar (una vez).

## Sitio 2: sitio escondido (analizador NGS y analizador de MAGEN Fit)
1. `1-analizador-ngs-alpha004.zip`: el analizador NGS Alpha004 (trae lo de Alpha002 y Alpha003, más el uso legal de AlphaFold DB, el 3D de todas las variantes en el informe y el botón «Foto» del visor; versión 1.87.7: el informe lleva las fotos del usuario o, si no hay, una por gen).
2. `2-datos-idiomas-alpha004.zip`: NO es un plugin. Descomprímelo y sube su contenido a `wp-content/uploads/magen-fold/data/` (por el administrador de archivos del hosting).
3. `3-magen-hub-1.13.1.zip`: el hub que recibe los casos pagados y envía el informe y la proteína 3D al portal. Desde 1.6.0 trae la página interna **Analizadores** (`/analizadores/`): analizadores NGS y de cariotipo, demo de MAGEN Fit y videos. Desde 1.11.0 solo entran los administradores y el rol **Interno** (socios y abogados), que no ve nada más del sitio; se crean y se ven sus conexiones en `/hub/` → Analizadores. Desde 1.8.0 trae también la página **MKT Fit** (`/mkt-fit/`) y el rol mktfit. Desde 1.10.0, el **Espejo**: sirve los analizadores a magenfold.com/app/ (clave en MAGEN Hub → «Uso desde magenfold.com», donde también están los contadores). Desde 1.11.0, el rol **Interno** (socios y abogados) y la pestaña **Documentos**: se crean y se suben en `/hub/` → Analizadores → «Rol Interno y documentos».
4. `4-magen-mail-1.0.1.zip`: el mismo plugin de correo que en el sitio 1.
5. `5-magen-fit-hub-1.6.2.zip`: el analizador de MAGEN Fit, en `/fit-hub/` del sitio escondido, con pestañas por factor, plan completo, órdenes de laboratorio y genética, lectura automática de los PDF de los estudios, opción de analizar sin estudio genético y dos pacientes demo.
6. `6-analizador-cariotipo-0.1.28.zip`: el analizador de cariotipo (Sinapsa 0.1.28, repo wakoo). Instálalo aquí para que aparezca en `/analizadores/` (también vale poner su dirección en MAGEN Hub → Ajustes si está en otro sitio).
7. Ajustes → Enlaces permanentes → Guardar (una vez).
8. Videos de Analizadores: van aparte, en `videos-analizadores.zip`, cuando estén listos.
9. Casos «Antes y después»: NO son plugins y no van en este repositorio. En `/hub/` → Analizadores → «Subir casos», elige `casos-antes-despues-parte-1.zip`, `-parte-2` y `-parte-3` (de una en una si el hosting no deja subir más de 8 MB). Si ni así deja, cópialos a `wp-content/uploads/magen-hub-casos/` y pulsa «Importar de la carpeta».

## Conectar MAGEN Fit con su hub (una sola vez)
1. En el sitio escondido abre `/fit-hub/?v=ajustes`: pon la dirección de magenfold.com y copia la **clave compartida** (se genera sola al activar).
2. En magenfold.com: Ajustes → MAGEN Fit → pon la dirección del sitio escondido y pega la misma clave → **Probar conexión**. Debe decir «Conexión correcta con MAGEN Fit Hub 1.6.2».
3. La conexión del hub NGS con el portal no cambia: sigue con su propia clave.

## Web del cliente (opcional)
- `web-del-cliente/magen-conector-1.0.0.zip`: lo instala el laboratorio en su propia web, con la licencia que crea en `/app/` → API y licencias. Shortcode `[magen_conector]`.

## Opcional
- `opcional/paginas-magen-fold-blanco.zip`: páginas de la web (Wakoo → Exportar / importar). Solo si quieres reimportar las páginas; el portal ya pone el botón «Portal de clientes» en la cabecera aunque no lo hagas.

## Pendiente de tu lado
- MAGEN Mail: publicar en GoDaddy el registro TXT de DKIM de cada sitio (lo da el asistente DNS del plugin) y añadir al SPF la IP del hub.
