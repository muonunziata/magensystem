# Cambios

## Portal 1.8.2 + Hub 1.13.1 + Fit Hub 1.6.2 (22-dic-2026): arreglo de la verificación en dos pasos
- Si cambiaban las claves de seguridad de `wp-config.php` (`AUTH_KEY` o `MAGEN_PORTAL_KEY`), la clave guardada de cada cuenta quedaba ilegible y se aceptaba el código de una clave vacía, que cualquiera puede calcular. Hacía falta además la contraseña. Ahora ningún código entra sin una clave legible.
- En ese caso la pantalla lo explica: se entra con un código de recuperación o el administrador restablece la cuenta.

## MAGEN Hub 1.13.0 (21-dic-2026): todos los videos de MAGEN en la página Analizadores
- muo: «en la página de analizadores coloca en videos todos los videos que tenemos, desde MAGEN Fit, los que están en la página y todo lo demás».
- La pestaña Videos suma, después de los programas y el analizador NGS: los videos de la web magenfold.com (Quiénes somos y los 4 de «Cómo trabajamos», es/en/fr), los 6 reels de Instagram (es/en), los 3 reels de familias (en), los 5 reels de marketing de MAGEN Fit y los 10 videos guiados de las pacientes demo de MAGEN Fit. Cada uno se ve en la página, cambia de idioma y se descarga.
- Archivos: zips «videos-biblioteca-*» que se descomprimen en `wp-content/uploads/` (quedan en `magen-hub/videos/<grupo>/`; los reels de MAGEN Fit usan la carpeta de MKT Fit). Un grupo sin archivos no se muestra.

## MAGEN Hub 1.12.0 (21-dic-2026): videos de magenfold.com y documento ya cargado
- muo: «no cargaste el documento con el membrete, ni el link a los videos de la página… los del home».
- **Videos:** la pestaña Videos de la página Analizadores trae los videos de los programas de magenfold.com (NGS y cariotipo, en español, inglés, francés y hebreo) con botones para cambiar de idioma y **Descargar**; los tres del analizador NGS también se pueden descargar. Archivos en `wp-content/uploads/magen-hub/videos/`.
- **Documentos incluidos en el instalador:** si el zip del hub trae la carpeta `documentos-iniciales/`, al instalarlo esos documentos pasan solos a la carpeta privada y aparecen en la pestaña Documentos (una sola vez; la copia del plugin se borra). La copia del repo no trae ningún documento.

## MAGEN Hub 1.11.1 (21-dic-2026): el usuario Interno ya puede entrar
- muo: al entrar con el usuario nuevo salía «Tu usuario no está asociado a ninguna organización». Lo bloqueaba la opción «Exigir organización» del analizador NGS. Las cuentas Interno (y las del rol Analizadores) ya no necesitan organización para entrar ni para usar el NGS; una cuenta suspendida sigue bloqueada y el resto de usuarios sin organización también.

## MAGEN Hub 1.11.0 (21-dic-2026): rol «Interno» y pestaña «Documentos»
- Pedidos de muo: «agrégale el membrete de MAGEN a este documento y súbelo en la página de analizadores para poder descargarse»; «esta página de analizadores solo tendrán acceso interno abogados y socios, no es pública»; «crea un rol que se llame interno para que solo ese rol tenga acceso».
- muo: «el rol Interno es el único rol, además del admin, con acceso a Analizadores».
- **Rol «Interno»** (`magen_interno`): con los administradores, es el único que entra a la página Analizadores del hub y ve la pestaña **Documentos**. No ve nada más del sitio. Las cuentas con solo el rol anterior «Analizadores MAGEN» (y el equipo del hub que no es administrador) ya no entran; casamen.demo ya no recibe acceso sola. El espejo de magenfold.com sigue igual.
- **Documentos:** se guardan en la carpeta privada del hub (fuera de la web) y se descargan por la página tras comprobar el rol; cada descarga queda en el registro. El espejo de magenfold.com nunca los alcanza.
- **`/hub/` → Analizadores → «Rol Interno y documentos»:** crear un usuario Interno, dar el rol a una cuenta existente y subir o quitar documentos; la tabla de abajo muestra quién entra y permite quitar el acceso (.docx, .pdf, .xlsx, .pptx, .odt).

## MAGEN Cloud 1.3.0 (21-dic-2026): dos modalidades, suscripción o detallado por caso
- Pedido de muo: «ahora tiene dos modalidades, la de suscripción (tantos análisis mensuales) y detallado, que es el que teníamos (más costoso), donde el usuario envía el archivo y nosotros lo analizamos según lo que requiera y entregamos el análisis; crea en el perfil la posibilidad de que el cliente elija la modalidad y forma de pago; de ser unitario, que elija de todo lo que ofrecemos un checklist para el informe».
- **Perfil → «Modalidad y pago»:** el cliente elige Suscripción o Detallado y su forma de pago preferida (tarjeta, PayPal, Mercado Pago, Binance Pay, Pago Móvil, transferencia o Zelle). Esa forma sale primero al pagar.
- **Casos → «Análisis detallado»:** estudio (NGS, MLPA/CNV, cariotipo, MAGEN Fit), lista para marcar todo lo que quiere en el informe (lo incluido va marcado; lo demás suma al precio), archivos, total en vivo y «Enviar y pagar». Cada caso detallado tiene su propia factura; al confirmarse el pago entra en la cola y llega al hub con la lista que pidió el cliente (la entrega urgente va primero).
- **wp-admin → MAGEN Cloud → Servicio detallado:** estudios, opciones del informe y precios (los de fábrica son orientativos).

## MAGEN Cloud 1.2.0 + MAGEN Hub 1.10.2 (21-dic-2026): página «Analizadores» en magenfold.com
- Pedido de muo: «crea en magenfold.com una página exacta a Analizadores y agrega una pestaña que sea carga de documento, coloca videos y da la opción para descargarlos».
- **Cloud:** nueva página `magenfold.com/analizadores/` (solo con usuario de un laboratorio), igual a la del hub: Analizadores, **Carga de documento** (nueva), Antes y después, Demo MAGEN Fit y Videos. En «Carga de documento» se elige NGS o cariotipo, se suelta el informe o las fotos y se entra al analizador con el documento ya cargado (usa un análisis, como cualquier documento). «Videos» trae los videos de los programas (ES, EN, FR, HE) y los tres del analizador NGS, cada uno con botón **Descargar**. Los analizadores siguen abriéndose por el espejo. Enlace a la página desde `/app/`.
- **Hub:** el espejo entrega a magenfold.com la lista de casos «Antes y después» y sus páginas como imágenes de solo lectura.

## MAGEN Cloud 1.1.1 + MAGEN Hub 1.10.1 (21-dic-2026): el análisis se descuenta al cargar el input
- Pedido de muo: «que sea por carga de input: al cargar un documento o colocar información manual ya descuente un análisis».
- **Cloud:** abrir el analizador ya no gasta. Un script en la página del espejo pide un análisis al cargar un documento (archivo, arrastre o texto pegado) y con el primer dato manual de un caso sin documento; sin saldo detiene la carga y avisa. La píldora se actualiza al momento.
- **Hub:** cuenta cada análisis que le avisa magenfold.com (antes contaba sesiones).

## MAGEN Cloud 1.1.0 + MAGEN Hub 1.10.0 (21-dic-2026): analizar desde el perfil, con el hub escondido
- Pedido de muo: con el SaaS, cada persona entra con su usuario y abre el analizador desde su perfil en magenfold.com, sin que se vea dónde está; contadores de análisis y recarga automática o manual desde el panel administrativo.
- **MAGEN Cloud 1.1.0:** «Analiza ahora» en la app (`/app/`) con el saldo y los análisis del mes; los analizadores se usan en `magenfold.com/app/m/…` a través de un espejo en el servidor (el navegador nunca ve la dirección del hub). Saldo de análisis por laboratorio con recarga automática (cada período pagado) o manual, recargas a mano con motivo, contadores por mes, analizador y persona en MAGEN Cloud → Análisis. Columna «Análisis» en Planes (Prueba 3, Laboratorio 40, Clínica 150, Empresa 600). Ajustes → «Espejo de los analizadores».
- **MAGEN Hub 1.10.0:** «Espejo»: acepta los permisos firmados de magenfold.com (HMAC, 2 minutos), crea un usuario propio por persona con el rol «Analizadores MAGEN», abre solo el analizador de la sesión, sin tema ni enlaces al hub; página «Uso desde magenfold.com» con los contadores y la clave.
- Guía: `docs/SAAS.md` → «Analizar desde el perfil: el espejo».

## MAGEN Cloud 1.0.0 + MAGEN Conector 1.0.0 + MAGEN Portal 1.8.1 (21-dic-2026): MAGEN como SaaS
- Pedido de muo: preparar la plataforma para venderla como SaaS, con las pasarelas de pago más usadas listas para activar.
- **MAGEN Cloud 1.0.0 (nuevo):** cuentas por laboratorio o clínica con equipo y roles; planes con casos al mes, casos adicionales, personas, casos a la vez, tamaño de archivo, API y conector; facturas con renovación, gracia de 7 días y suspensión; cola de casos con límite por cliente y reintentos; API con claves y licencias atadas a dominios; app del cliente en `/app/`; pantallas del equipo en wp-admin → MAGEN Cloud. Pasarelas Stripe, PayPal, Mercado Pago y Binance Pay (se activan con las claves de muo; sin claves reales en el código) junto a Pago Móvil, transferencia y Zelle con comprobante. Guía: `docs/SAAS.md`.
- **MAGEN Conector 1.0.0 (nuevo):** plugin pequeño para la web del cliente, con licencia, formulario de casos y descarga de informes.
- **MAGEN Portal 1.8.1:** el resumen legal que va al hub ya no falla con personas sin aceptación guardada (miembros del equipo de un laboratorio).

## MAGEN Portal 1.8.0 + MAGEN Hub 1.9.0 (21-dic-2026): uso legal de AlphaFold DB
- Pedido de muo: cumplir la licencia CC BY 4.0 de AlphaFold DB para usarla en el servicio.
- **Portal:** bajo la proteína 3D, el crédito pasa de 8 px casi invisibles a una línea legible con la fuente (AlphaFold DB, EMBL-EBI / Google DeepMind), la licencia CC BY 4.0 enlazada, «MAGEN marcó la variante y aplicó los colores» y las citas. Siempre se muestra, aunque el ajuste quede vacío. La nota del visor dice que el modelo es teórico y no está validado para uso clínico. En es, en, fr y he.
- **Hub:** de las entradas que lista AlphaFold DB usa solo el modelo canónico AF-<UniProt>-F1 de Google DeepMind (antes, la primera de la lista, que puede ser otra cosa); cada estructura se descarga una vez y queda en la carpeta privada (`af-cache/`), así los casos siguientes no vuelven a pedirla; las peticiones se identifican como «MAGEN-Hub/versión».
- En `instalar/`: Portal 1.8.0, Hub 1.9.0 y el analizador NGS Alpha004 1.87.7 (repo wakoo: fotos del visor o una foto por gen en el informe).

## MAGEN Hub 1.8.3 (15-dic-2026): «Plan completo» en las dos demos
- muo: en `/mkt-fit/`, en la vista del especialista de los dos demos, la pestaña «Plan completo» salía con «Este contenido está bloqueado». Ese recuadro mostraba el perfil del paciente desde el sitio real, y la copia desconectada lo tenía apagado.
- Ahora muestra la copia estática del perfil de cada paciente (Valentina y Daniel), sin la barra de arriba y con su altura completa. Sigue sin conectarse a nada. Lo mismo vale para la demo de `/analizadores/`.

## MAGEN Hub 1.8.2 (14-dic-2026): las cuentas mktfit entran aunque el analizador NGS pida organización, y cuenta demo
- muo no podía entrar con una cuenta mktfit: salía «Tu usuario no está asociado a ninguna organización». Ese bloqueo es del analizador NGS cuando tiene activado «Exigir que cada usuario pertenezca a un cliente». Ahora una cuenta con el rol mktfit entra igual, siempre que el único motivo sea no tener organización. Una cuenta suspendida, o una de una organización suspendida, sigue bloqueada.
- Cuenta demo pedida por muo: **magenfit.demo@magenfold.com**. Si existe en el sitio (como usuario o como correo), recibe sola el rol mktfit. Si no existe, el formulario «Crear un usuario mktfit» aparece ya llenado con ella y solo falta la contraseña (que no se guarda en el código).

## MAGEN Hub 1.8.1 (14-dic-2026): los avisos del bloque MKT Fit se ven
- muo no podía crear un usuario mktfit: «no sale nada y no aparece». El aviso (por ejemplo, «La contraseña debe combinar letras y números» o «Ese usuario o correo ya existe») salía arriba de la página, pero la página saltaba al bloque MKT Fit y el aviso se escondía solo a los 9 s, así que no se veía.
- Ahora el aviso sale dentro del bloque MKT Fit, en verde o en rojo, y no desaparece. El campo de contraseña explica la regla (10 caracteres o más, con letras y números) y el navegador avisa si tiene menos de 10.

## MAGEN Hub 1.8.0 (14-dic-2026): página interna «MKT Fit» y rol mktfit
- Pedido de muo: una página como la de Analizadores pero exclusiva de MAGEN Fit, con una portada de marketing, los dos demos y por qué es una herramienta para especialistas que marca un antes y un después en el control de la obesidad, pensada para especialistas y para el público general; y un rol **mktfit** para quienes tendrán acceso.
- Página nueva `/mkt-fit/` en el hub escondido, con 5 pestañas: **Portada** (titular, cifras de la OMS, el antes y el después, los cuatro pilares y los cinco pasos), **Especialistas** (lectura automática, Informe FIT, panel monogénico, análisis por factor, medicina de precisión, firmas, seguimiento y lo que gana el equipo), **Para todos** (no es falta de voluntad, el perfil del paciente y los hábitos), **Demos** (Valentina con estudio genético y Daniel sin él: perfil del paciente y vista del especialista, desconectados) y **Reels** (los 5 reels de Instagram con su texto, botón Descargar y Copiar texto).
- Rol **mktfit** («MKT Fit»): quien solo tiene este rol entra a `/mkt-fit/` y nada más (el resto del sitio, `/hub/`, `/analizadores/` y el escritorio lo devuelven ahí). Si además tiene Analizadores, cada página enlaza a la otra.
- En `/hub/` → Analizadores (solo administradores): crear usuarios mktfit, dar el rol a una cuenta existente, enlace de contraseña, quitar acceso, última conexión y actividad (entradas y descargas de reels), y **Subir reels**.
- Ajustes: «Página MKT Fit» para cambiar la dirección.
- Herramienta `herramientas/reels-fit/` para rehacer los 5 reels (guiones, voz humana, metraje de Pexels y render).

## MAGEN Hub 1.7.0 (14-dic-2026): «Antes y después» del analizador NGS
- Pedido de muo: un sistema para ver el antes y el después de los informes, con una lista de ejemplos que no se puedan descargar, solo ver.
- Pestaña nueva **Antes y después** en la página interna `/analizadores/`: lista de 28 casos (5 clínicos anonimizados MF-2026-C01…C05 y 23 de prueba del laboratorio ficticio Helixora), con buscador y filtro. Cada caso se abre en pantalla completa: a la izquierda el informe del laboratorio (LAB) y a la derecha el de Magen Fold (MAG), con «Completo / Paciente» y «ES / EN» cuando existen, zoom y flechas para pasar de caso. En el móvil se cambia entre «Antes» y «Después».
- Solo para ver: las páginas son imágenes que llegan solo al visor de la página (no se abren con un enlace directo), se pintan en un lienzo con marca de agua (nombre de quien mira y fecha), y no hay descarga, impresión, clic derecho ni arrastrar. Los PDF no se suben al sitio.
- Los casos se cargan desde `/hub/` → Analizadores (zips por partes, o desde la carpeta `wp-content/uploads/magen-hub-casos/` si el hosting limita el tamaño) y se guardan en la carpeta privada del hub. Cada caso abierto queda en la auditoría.
- Herramienta `herramientas/casos-antes-despues/preparar.py` para rehacer el paquete con informes nuevos.

## Enlace a magenfold.com en todas las páginas (14-dic-2026): Portal 1.7.1, Admin 1.0.3, Mail 1.0.1, Fit 1.4.1, Fit Hub 1.6.1, Hub 1.6.1
- Pedido de muo: todas las páginas de MAGEN llevan un enlace a **magenfold.com** (icono de globo y el nombre del sitio).
  - Perfil de MAGEN Fit `/mi-fit/` y sus demos: en la cabecera; en el móvil queda solo el globo.
  - Paneles `/hub/`, `/fit-hub/` y `/administracion/`: arriba del pie de la barra lateral (se abre en otra pestaña para no perder lo que estás haciendo).
  - Página interna `/analizadores/`: en la cabecera, junto al usuario.
  - Pantalla de acceso (contraseña, doble factor, recuperar contraseña): al pie.
  - Inicio del escritorio: mosaico «Web de Magen Fold» en los sitios que no son magenfold.com (el hub escondido).
  - Correos: el logo y el nombre llevan a magenfold.com también desde el hub escondido (antes llevaban a la dirección del sitio que enviaba).
  - Informe FIT, plan y órdenes en PDF: magenfold.com al pie.
- La dirección se cambia con el filtro `magen_site_url` (por defecto `https://magenfold.com/`).
- Esta versión junta MAGEN Fit (PR #1) con MAGEN Hub 1.6.0 (Analizadores, PR #2).

## MAGEN Hub 1.6.0 (14-dic-2026)
- **Página interna «Analizadores»** en el sitio escondido (`/analizadores/`, se cambia en Ajustes). Tiene tres pestañas:
  - **Analizadores:** el Analizador NGS (Magen Fold) y el de cariotipo (Sinapsa), cada uno con su botón «Abrir el analizador». El NGS se detecta solo; el de cariotipo, si su plugin está activo en el sitio o si se indica su dirección en Ajustes.
  - **Demo MAGEN Fit:** el perfil de la paciente y la vista interna del Fit Hub, para tocar (pestañas, tarjetas, audios guiados, «Guardar mi día»), pero totalmente desconectados: copia estática con pacientes ficticias que no envía ni guarda nada.
  - **Videos:** 3 videos en español del flujo del analizador NGS (cargar el informe del laboratorio, resultados y proteína en 3D, informe final), con subtítulos. Los archivos van aparte, en `uploads/magen-hub/videos/`.
- **Rol nuevo «Analizadores MAGEN»** (`magen_analizadores`): solo da acceso a esa página y a los analizadores. Quien lo tiene no puede entrar al panel, a `/hub/` ni a otras páginas del sitio (vuelve a Analizadores) y en el analizador ve un botón «← Analizadores». El analizador NGS lo acepta solo (roles permitidos y consultas del analizador).
- **casamen.demo es el primer usuario**: recibe el rol sola en cuanto la cuenta existe en el sitio.
- **Panel del hub → Analizadores** (administradores): crear usuarios Analizadores (con la contraseña que escribas o con un correo para que la creen) o dar acceso a una cuenta existente, enviar el enlace de contraseña y quitar el acceso (cierra sus sesiones). Muestra la última conexión con su IP, la última actividad y el analizador usado, el número de conexiones y la lista de inicios y cierres de sesión, entradas y aperturas de cada analizador. Todo queda también en Auditoría.
- En Inicio aparece el acceso «Analizadores» para el equipo.

## Audios y videos de las demos con voz humana (13-dic-2026, sin cambio de plugin)
- Pedido de muo: los 10 videos de las demos se regeneraron con el sonido envolvente nuevo y una voz «lo más humana posible». Los 10 audios también.
- La voz es Chatterbox Multilingual (Resemble AI, licencia MIT), que respira y entona como una persona. Su timbre sale de una frase de Kokoro, así que no imita a nadie real. Cada frase se revisa con Whisper y se repite si no se entiende. Se generan en `herramientas/audios-fit/motor_voz.py`, y con `VOZ=kokoro` se vuelve a la voz anterior.
- Siguen en MAGEN Fit 1.4.0: solo cambian los archivos de `uploads/magen-fit/videos/` y `uploads/magen-fit/audios/`.

## MAGEN Fit 1.4.0 (13-dic-2026)
- **Videos también en «Hoy»**, porque muo no los encontraba: la pestaña Hoy muestra los 5 videos guiados, con uno marcado como «Video de hoy» (va primero en el móvil). Siguen también en Mi plan → Mente.
- **Sonido envolvente**, pedido de muo: el paisaje sonoro ahora suena en una sala con eco suave; el acorde cálido se mueve despacio de izquierda a derecha, el mar pasa de un lado al otro, hay campanitas lejanas alrededor y los cuencos suenan en estéreo. Funciona en vivo y en los archivos narrados.
- **Voz más humana y cálida**, pedido de muo: los audios de las dos demos vienen narrados con voz neuronal (Kokoro), frase por frase y con pausas para respirar, con la voz ecualizada para que suene más cálida y cercana. Van en `wp-content/uploads/magen-fit/audios/` y el perfil los usa solos, con subtítulos sincronizados. Sin esos archivos, el perfil elige la voz más natural del teléfono o la computadora y lee más despacio, frase por frase. Herramienta en `herramientas/audios-fit/`.

## MAGEN Fit 1.3.0 + MAGEN Fit Hub 1.6.0 (13-dic-2026)
- **Audios con sonido hipnótico**, pedido de muo: el reproductor suma un paisaje sonoro generado en el navegador: drone cálido, ondas binaurales suaves (de 4 a 10 Hz según el audio; mejor con audífonos), mar que sube y baja al ritmo de la respiración y un cuenco al final de cada frase. La voz va más lenta y el reproductor muestra una imagen que respira.
- **5 videos guiados hipnóticos por paciente**, hechos con su análisis: «Respira y suelta», «Mi porqué» (con su motivo y su familia), «La ola del antojo» o «Comer con calma» (según atracón, comer emocional o comer rápido), «Dormir profundo» (con apnea: de lado y sin retener el aire) y «Mi yo del futuro». Imágenes lentas sin destellos (círculo que respira, túnel, olas, estrellas y mandala), subtítulos, voz y sonido. Están en Mi plan → Mente, y el hub los muestra en la pestaña Psicológico.
- Versión narrada en MP4 para las dos demos (voz Kokoro): si se suben a `wp-content/uploads/magen-fit/videos/`, el perfil reproduce el MP4. Herramienta en `herramientas/videos-fit/`.

## MAGEN Fit 1.2.0 + MAGEN Fit Hub 1.5.0 (13-dic-2026)
- **Análisis sin estudio genético**, pedido de muo: en la pestaña Estudios del hub hay un botón «Analizar sin estudio genético». El paciente pasa a necesitar 3 estudios (laboratorio, física y psicológica), el Informe FIT ya no pide el resultado genético y el plan sale como «Plan sin estudio genético» (el fármaco se elige por el perfil metabólico). Se puede volver a incluir la genética y se recuperan los datos que había.
- **Segunda demo sin genética**: MF-FIT-0002 · Daniel Gómez (ficticio): 45 años, obesidad de inicio adulto, prediabetes, tensión alta y riesgo de apnea, con sus 3 informes modelo, Informe FIT, plan aprobado y cuatro semanas de registros. Aparece sola en el hub al actualizar. Perfil abierto en `/mi-fit/?demo=2`, con enlace desde la otra demo y desde la portada.
- **Perfil del paciente nuevo**, más gráfico y directo: 4 pestañas (Hoy, Mi plan, Progreso, Logros). «Hoy» es una sola pantalla con un anillo de misiones (x de 6), seis tarjetas grandes que se tocan (agua y comidas con + y −, pasos, ejercicio, audio, ánimo), botón «Guardar mi día» fijo en el móvil y lo que toca hoy (menú, ejercicio, reto y mensaje del equipo). «Mi plan» son cuatro tarjetas: Comer, Moverme, Mente y Medicina; el detalle queda plegado. El audio guiado se abre abajo y sigue sonando al cambiar de pestaña.
- El menú respeta lo que el paciente no come (por ejemplo, pescado se cambia por pollo o pavo).
- Lectura de PDF: si el signo de un valor que puede ser negativo (flexibilidad) no se lee, el hub avisa «Revisa el signo» en vez de adivinarlo.

## MAGEN Fit Hub 1.4.0 (13-dic-2026)
- **Lectura automática de los estudios**, pedido de muo: al subir un PDF, el hub lee sus valores y propone pasarlos al Informe FIT (laboratorio, genética, evaluación física y psicológica). El equipo revisa la lista, desmarca lo que no quiera y confirma; si hay un plan en borrador, se puede recalcular en el mismo paso. Botón «Leer valores» en cada estudio PDF.
- El PDF se lee en el navegador con PDF.js (Apache 2.0, incluido en el plugin): nada sale a servicios externos. Reconoce nombres en español (y los más comunes en inglés) y convierte unidades SI (mmol/L, µmol/L, nmol/L). Los PDF escaneados como imagen no tienen texto: se avisa y se cargan a mano.

## MAGEN Fit Hub 1.3.1 (13-dic-2026)
- Órdenes **para enviar al laboratorio**, pedido de muo: laboratorio y genética en una sola página, solo con lo solicitado (análisis, estudio, genes, muestra y firma), sin explicaciones. Las versiones explicadas siguen disponibles para el equipo.

## MAGEN Fit Hub 1.3.0 (13-dic-2026)
- **Órdenes de estudios**, pedido de muo: en Documentos hay una **orden de laboratorio** (no genético) y una **orden de estudio genético**, en blanco o con los datos del paciente. También salen desde la pestaña Estudios de cada paciente.
  - Laboratorio: las pruebas del Informe FIT por grupo, con su referencia y para qué las usa el plan; las de sospecha clínica (cortisol con dexametasona, leptina, prolactina, hormonas) se marcan según el caso; preparación del paciente y firma del médico.
  - Genética: motivo de la solicitud (marcado según el perfil), panel NGS de obesidad monogénica y sindrómica con CNV (16p11.2), metilación 15q11-q13 y microarray opcionales, genes mínimos, muestra, qué debe traer el informe, por qué cambia el tratamiento y consentimiento informado.

## MAGEN Fit Hub 1.2.2 (13-dic-2026)
- La paciente demo aparece también al **actualizar** el plugin (al reemplazar un plugin activo no se ejecuta la activación, por eso a muo le salía la lista vacía). Se crea una sola vez; si luego la borras, no vuelve sola (Ajustes → Crear paciente demo).

## MAGEN Fit Hub 1.2.1 (13-dic-2026)
- El Fit Hub puede ir en el **sitio escondido junto al hub NGS** (decisión de muo). Con MAGEN Hub activo, la capa de seguridad y de marca la arranca MAGEN Hub y el Fit Hub solo le suma su equipo; las rutas firmadas de los dos hubs siguen abiertas para el portal.

## MAGEN Fit Hub 1.2.0 (13-dic-2026)
- La ficha del paciente tiene una pestaña por factor, como pidió muo: **Laboratorio**, **Físico** y **Psicológico**. Cada una muestra a la izquierda el análisis (resultados con su rango, índices que calcula el analizador, genética, pruebas funcionales, cuestionarios e interpretación) y a la derecha el plan del mes de ese factor (medicina de referencia, nutrición, rutina por semana, programa mental, audios y retos), con la indicación y la firma de cada especialista.
- Pestaña **Plan completo**: lo mismo que verá el paciente en su perfil, entero y sin salir del hub, con su estado (borrador, por aprobar o ya en su perfil). La pestaña de firmas se llama ahora **Aprobación**.

## MAGEN Fit 1.1.0 + MAGEN Fit Hub 1.1.0 (13-dic-2026)
- **Demo abierta**: `/mi-fit/?demo=1` muestra el perfil de la paciente ficticia Valentina sin cuenta ni clave. Se puede tocar todo (registrar el día, ver los XP, escuchar audios, abrir el plan) y no se guarda nada. Hay un botón «Ver un perfil demo» en la portada de MAGEN Fit y en el bloque «MAGEN FIT». Se apaga en Ajustes → MAGEN Fit.
- **Flujo guiado en el hub**, como lo pidió muo: 1) se suben los estudios uno por uno, 2) los datos pasan al analizador (Informe FIT), 3) el analizador genera el plan, 4) los cuatro especialistas lo aprueban, 5) el plan aparece en el perfil del paciente. El panel muestra en qué paso va cada paciente y qué falta.
- **Pestaña Estudios**: laboratorio, genética, evaluación física y psicológica (PDF o imagen) en una carpeta privada. Solo el equipo los abre, y cada apertura queda en la auditoría.
- La paciente demo aparece en el hub con sus 4 estudios, el Informe FIT y el plan aprobado. Se crea sola al activar el hub. En el mismo sitio es la misma cuenta que `demo.fit`, así que sus registros llegan al hub.
- El plan no se genera sin sexo, fecha de nacimiento, talla y peso; el resto de datos faltantes se avisan.

## MAGEN Fit 1.0.0 + MAGEN Fit Hub 1.0.0 (plugins nuevos) + MAGEN Portal 1.7.0 (13-dic-2026)
- **MAGEN Fit (`magen-fit/`)**, programa de control de la obesidad, en el sitio del portal y de MAGEN Admin. Pedido de muo.
  - Inscripción y pago desde `/mi-fit/` con los métodos del portal. Con MAGEN Admin el pago se aprueba allí y el caso pasa al hub de Fit, no al hub NGS.
  - **Perfil del paciente con dashboard**: misiones del día (peso, agua, pasos, comidas, rutina, audio, ánimo, sueño), progreso con gráficos (peso con zona meta, pasos, constancia, medidas, laboratorio), plan del mes (nutrición con menú de 7 días, rutina de 4 semanas, medicina), **Mente** con audios guiados de PNL y relajación (voz del navegador, sin servicios externos) y **Logros** con XP, 8 niveles, rachas, 14 insignias y retos semanales.
  - Modo suave automático cuando hay atracones o antecedente de TCA: sin metas de báscula, déficit menor.
  - Botón **«MAGEN FIT»** en la portada (inyectado tras la primera sección) y shortcode `[magen_fit_cta]`.
- **MAGEN Fit Hub (`magen-fit-hub/`)**, independiente del hub NGS y con la misma metodología: API HMAC, outbox con reintentos, auditoría, seguridad y marca Magen.
  - Panel `/fit-hub/`: resumen, pacientes, ficha con **Informe FIT** (unos 110 datos, cada uno con su «por qué»), seguimiento y controles, y plan mensual.
  - El motor propone medicina de precisión (según la genética), nutrición, rutina y programa mental. Endocrinología, nutrición, entrenamiento y psicología firman cada una su parte, y el plan se publica al perfil con las cuatro firmas.
  - PDF: metodología, Informe FIT en blanco y lleno, plan del equipo y plan del paciente. Paciente demo MF-FIT-0001.
  - Puede ir en el mismo sitio que el portal (se conecta solo, sin llamada HTTP) o en un sitio escondido aparte.
- **MAGEN Portal 1.7.0**: `payment_fields()` público y `take_payment()` para otros programas; filtros `magen_portal_forward_to_hub` y `magen_portal_request_link`, y acción `magen_portal_request_kept`. Así las solicitudes de Fit no van al hub NGS.
- **Metas, no garantías**: los textos hablan de metas de trabajo con seguimiento. Los fármacos son referencia para el médico tratante, y la PNL y la hipnosis son apoyo motivacional.
- `herramientas/informes-modelo-fit/`: informes modelo (laboratorio, panel genético, evaluación física y psicológica) de la paciente demo, con datos ficticios.

## MAGEN Portal 1.6.0 + MAGEN Hub 1.5.0 (12-dic-2026)
- **Página «Ver resultado» para el cliente.** Cuando su caso está listo, el cliente pulsa «Ver resultado» y llega a una página que tiene:
  - un encabezado con el código del caso y el botón **Descargar informe (PDF)**;
  - el visor **«Tu proteína en 3D»**, donde puede girar, acercar, centrar, ponerlo a pantalla completa y activar el giro automático. Las variantes del informe aparecen marcadas en rojo con su etiqueta; al pulsar una, el visor se acerca a ella. Puede colorear por confianza del modelo (con leyenda) o con los colores de Magen, y hay pestañas cuando hay varias proteínas;
  - la vista previa del PDF.
- **El 3D es solo para ver.** No hay botón ni enlace de descarga. La estructura solo la recibe el visor de la página, con la sesión del dueño del caso y con un enlace firmado que caduca. Si se abre el enlace directamente, responde «solo se puede ver en la página de resultado», y en el visor no hay menú contextual. Tiene un límite: el navegador del cliente recibe los átomos para dibujarlos.
- **En el hub (los dos paneles)**, junto al PDF, va el campo «Proteínas en 3D para el cliente», con una variante por línea («TP53 p.R175H», «P04637 175»).
  - El hub busca el código UniProt: primero en la tabla del analizador NGS y, si no lo encuentra, en UniProt.
  - Descarga la estructura predicha y guarda solo los átomos.
  - Admite hasta 6 proteínas y 12 marcas por proteína.
  - Se puede actualizar sin subir otro PDF.
- **El portal descarga las estructuras igual que el informe**: con un GET firmado a `/magen-hub/v1/structure/{uid}/{i}`, comprobando la huella, y reutiliza las que no cambiaron. Al eliminar o anonimizar un cliente se borran también las estructuras.
- **Crédito de la estructura**: una línea diminuta bajo el visor, «AlphaFold DB (EMBL-EBI) · CC BY 4.0», que exige la licencia. Se edita en MAGEN Portal → Ajustes → Página de resultado. Pedido de muo: «sumamente pequeño, casi imperceptible».
- **Visor**: 3Dmol.js 2.5.5 (BSD-3), incluido en el plugin, sin CDN; solo se carga en la página de resultado. Textos en en/fr/he.

## MAGEN Portal 1.5.6 + MAGEN Hub 1.4.6 + MAGEN Admin 1.0.2 (12-dic-2026)
- **Pestaña con el icono de Magen en los paneles** /administracion/ y /hub/. Antes, si el sitio tenía icono propio, estos paneles no indicaban ninguno y el navegador mostraba el de WordPress. Además, /favicon.ico devuelve el icono M cuando el sitio no tiene uno propio.
- **El escritorio de WordPress ya no existe**: wp-admin abre una pantalla **Inicio** de Magen Fold con saludo, logo y accesos (MAGEN Admin o MAGEN Hub, Portal de clientes, Páginas, MAGEN Mail, Seguridad, Usuarios y Ver el sitio), cada uno según los permisos de la cuenta. En el menú lateral, «Dashboard» pasa a llamarse «Inicio» y lleva el icono M.
- Desaparecen la pestaña de Ayuda y las páginas «Acerca de», créditos y libertades (redirigen a Inicio). En los textos de las pantallas del equipo y del acceso, «WordPress» se reemplaza por «Magen Fold» (direcciones como wordpress.org no se tocan).

## MAGEN Mail 1.0.0 (plugin nuevo) + MAGEN Portal 1.5.5 + MAGEN Hub 1.4.5 (12-dic-2026)
- **MAGEN Mail 1.0.0**: plugin propio para el correo, sin depender de servicios externos. Se instala en los dos sitios y se encarga de todos los correos (registro, avisos, contraseñas, alertas y los de WordPress):
  - Remitente **Magen Fold <info@magenfold.com>** y Responder a info@.
  - Return-Path (remitente de sobre) = info@, para que el SPF se alinee y Gmail deje de mostrar «vía secureserver.net». Message-ID en magenfold.com, sin cabecera X-Mailer.
  - **Firma DKIM propia**: al activarse crea una clave RSA de 2048 bits (la privada se guarda cifrada) y firma cada correo. La pantalla DNS y DKIM muestra el registro TXT para pegar en GoDaddy, los pasos y un botón «Verificar ahora».
  - Revisa SPF y DMARC y propone valores. Si el servidor no puede consultar el DNS, lo dice en vez de dar «no encontrado».
  - Plantilla de marca y versión de texto en todos los correos, también en los de WordPress (contraseñas, avisos), que antes salían en texto plano. La palabra «WordPress» se cambia por Magen Fold en asuntos y textos, y los avisos de actualización de WordPress no se envían.
  - Envío por el servidor del sitio o por SMTP con el buzón info@ (la contraseña se guarda cifrada).
  - Registro de envíos (fecha, destinatario, asunto, resultado y error, nunca el contenido), con borrado automático a los 90 días, y correo de prueba.
- Portal 1.5.5 y Hub 1.4.5: cuando MAGEN Mail está activo le ceden todo el correo; la pantalla Ajustes → Correo MAGEN desaparece y queda solo como respaldo sin el plugin. Los ajustes guardados allí (SMTP) los toma MAGEN Mail.

## MAGEN Portal 1.5.4 + MAGEN Hub 1.4.4 (12-dic-2026)
- Remitente por defecto: **Magen Fold <info@magenfold.com>**, el correo corporativo de muo. Se cambia en Ajustes → Correo MAGEN.

## MAGEN Portal 1.5.3 + MAGEN Hub 1.4.3 (12-dic-2026)
- Pantalla nueva **Ajustes → Correo MAGEN**, en los dos sitios, para usar el correo corporativo de muo. Se configura el remitente (nombre y correo) y el **envío por SMTP** (servidor, puerto, cifrado SSL/TLS, usuario y contraseña). La contraseña se guarda cifrada y no se vuelve a mostrar. Al guardar se puede enviar un correo de prueba; si falla, la pantalla dice por qué (por ejemplo «Could not authenticate»). Vale para todos los correos del sitio. Tiene prioridad sobre el remitente de MAGEN Portal → Ajustes, y si se deja vacío usa el usuario del SMTP o no-reply@dominio.

## MAGEN Portal 1.5.2 + MAGEN Hub 1.4.2 (12-dic-2026)
- Los correos salen de Magen Fold, no de WordPress (pedido de muo): remitente «Magen Fold» <no-reply@(dominio del sitio)>, por ejemplo no-reply@magenfold.com, o el que se ponga en MAGEN Portal → Ajustes. Vale para todos los correos del sitio: confirmación de registro, avisos de solicitudes, contraseñas y alertas. Antes, si el campo del remitente estaba vacío, WordPress ponía «WordPress <wordpress@…>».
- Plantilla HTML nueva con la marca: logo Magen Fold, franja azul-verde, botón en degradado y pie con el enlace al sitio. Hecha con tablas para que se vea bien en Gmail, Outlook y el móvil.

## MAGEN Portal 1.5.1 + MAGEN Hub 1.4.1 + MAGEN Admin 1.0.1 (12-dic-2026)
- Marca Magen Fold en lugar de WordPress en los dos sitios (pedido de muo): la página de acceso, el segundo paso y la recuperación de contraseña llevan el logo Magen Fold, fondo azul noche con retícula y botón en degradado azul-verde, sin selector de idioma de WordPress. El icono de la pestaña es la «M» de Magen cuando el sitio no tiene uno propio (nunca la «W»). Los títulos dicen «· Magen Fold». En wp-admin se quitan el logo de WordPress de la barra, el texto y la versión del pie, y el panel de noticias de WordPress. Los correos del sitio salen como «Magen Fold» (no «WordPress <wordpress@…>»). Los paneles /administracion/ y /hub/ llevan el escudo y el icono Magen, y ya no nombran WordPress. El hub escondido manda a cualquier visitante sin sesión a la página de acceso, así nunca se ve el tema de WordPress.

## MAGEN Admin 1.0.0 + MAGEN Portal 1.5.0 + MAGEN Hub 1.4.0 (12-dic-2026)
- **MAGEN Admin 1.0.0** (plugin nuevo, va en magenfold.com junto al portal): hub administrativo en `/administracion/`, fuera de wp-admin. Módulos: Resumen (indicadores, colas, gráfico de 6 meses), Clientes (aprobar o rechazar registros, suspender, anonimizar, eliminar), Pagos (aprobar o marcar no verificado, con el comprobante y alerta de referencia repetida), Contabilidad (ingresos y gastos en USD y Bs con tasa del día, categorías, cierre de mes, exportación a Excel), RRHH (fichas, vacaciones y permisos con días hábiles, nómina simple que pasa a gastos), Equipo y Ajustes. Cada área tiene su rol (Atención al cliente, Pagos, Contabilidad, Publicidad); RRHH, Equipo y Ajustes solo los ve el administrador de WordPress, que es quien crea los usuarios. El equipo no ve wp-admin.
- Flujo de dos sitios: con MAGEN Admin activo, el portal retiene cada solicitud hasta que Pagos aprueba el pago; solo entonces pasa al hub, que queda en **modo operativo** (solo ve casos pagados, sin la sección Pagos). El ingreso se anota solo en contabilidad.
- **MAGEN Portal 1.5.0**, registro: documento de identidad (cédula/ID o pasaporte, guardado cifrado), teléfono con selector de código de país (40 países, con bandera) y confirmación del correo: la cuenta no entra hasta abrir el enlace (vale 48 h, se puede pedir otro).
- **Seguridad** (portal y hub, sin ofuscar nada): verificación en dos pasos obligatoria para el administrador y el equipo (app de autenticación con QR + 8 códigos de recuperación); bloqueo tras 5 intentos fallidos (15 min) por conexión y por cuenta; contraseñas fuertes (equipo 12+ con tres tipos de caracteres, clientes 10+ con letras y números, comunes rechazadas); cierre de sesión por inactividad (equipo 30 min, clientes 60 min); anti-bots en el registro (campo trampa + tiempo mínimo); cabeceras de seguridad (HSTS con HTTPS, nosniff, anti-iframe, Referrer-Policy, Permissions-Policy, CSP base); XML-RPC cerrado, sin listar usuarios, sin editor de archivos, sin versión de WordPress visible; la API firmada bloquea 15 min una IP tras 10 firmas no válidas; avisos por correo (bloqueos, entrada del equipo desde una conexión nueva, uso de códigos de recuperación). Ajustes en Ajustes → Seguridad MAGEN, con lista opcional de IP permitidas para entrar.
- **MAGEN Hub 1.4.0**: sitio escondido (noindex, robots.txt cerrado, la API REST solo responde a la API firmada de MAGEN para visitantes sin sesión), documento del cliente cifrado también en el hub, modo operativo y ruta `/magen-hub/v1/clients` para las órdenes de cuentas que vienen de MAGEN Admin.

## MAGEN Portal 1.4.0 + MAGEN Hub 1.3.0 (12-dic-2026)
- MAGEN Hub 1.3.0: más opciones para los usuarios en el panel (`/hub/` → Clientes). Hay pestañas Activos / Suspendidos / Anonimizados, casillas para actuar sobre varios clientes a la vez y una ficha nueva por cliente. Las acciones son:
  - **Suspender acceso**, y **Reactivar**: el cliente no puede entrar al portal y su sesión abierta se cierra.
  - **Anonimizar**: borra nombre, correo, teléfono, documento, titular del pago, notas y archivos, y conserva códigos, montos, referencias, fechas, estados y la aceptación legal (versiones, huellas y fechas; la IP queda recortada).
  - **Eliminar definitivamente**: con sus archivos, o conservando las carpetas de archivos en la carpeta privada.
  Anonimizar y eliminar piden escribir ANONIMIZAR o ELIMINAR, se confirman otra vez y solo las puede hacer un administrador de WordPress. Todo queda en la auditoría con un motivo opcional.
- MAGEN Portal 1.4.0: recibe esas órdenes firmadas del hub y cambia la cuenta también en el portal. No toca nunca cuentas de administradores ni editores. El aviso «Esta cuenta está suspendida» sale en los cuatro idiomas.

## MAGEN Portal 1.3.0 + MAGEN Hub 1.2.0 (12-dic-2026)
- MAGEN Portal 1.3.0: el portal del cliente está en inglés, español, francés y hebreo (acceso, registro, perfil, solicitudes, mensajes, los cinco documentos legales y los correos). Sigue el idioma de la página de Magen Fold (bandera); el hebreo va de derecha a izquierda con la misma diagramación. Los correos salen en el idioma con el que se registró el cliente. Las traducciones de los documentos legales se editan en MAGEN Portal → Documentos legales, con una pestaña por idioma. La aceptación guarda también el idioma en el que se leyó.
- Paquete magen-fold-blanco (repo wakoo): páginas del portal y de documentos legales en los cuatro idiomas (`/client-portal/`, `/portal-clientes/`, `/espace-client/`, `/portal-lakochot/`), enlazadas por las banderas; el botón de la cabecera lleva al portal del mismo idioma.
- MAGEN Hub 1.2.0: panel nuevo en su propio enlace (`/hub/` del sitio del analizador, se puede cambiar en Ajustes), fuera de wp-admin, con el acceso de WordPress (administradores y operadores MAGEN; cualquier otro usuario ve «sin acceso»). Resumen con indicadores, solicitudes por estado, gráfico de 30 días, colas de trabajo, actividad y salud de la conexión con el portal; pagos por conciliar en tarjetas con el comprobante; ficha de cada solicitud con pasos, pago, cliente (con su idioma), archivos y analizador, informe final para arrastrar, historial y auditoría; clientes, cola de envíos (con «Reintentar ahora») y auditoría. Funciona en móvil. El hub guarda el idioma de cada cliente.

## MAGEN Portal 1.2.0 + MAGEN Hub 1.1.0 (12-dic-2026)
- El informe final ya no viaja dentro del mensaje del hub al portal: el hub avisa con un mensaje pequeño y el portal descarga el PDF del hub con una petición firmada (ruta nueva `/magen-hub/v1/report/{uid}`). En magenfold.com la solicitud se quedaba en «En análisis» porque un informe grande no cabía en el POST (límite de PHP o firewall del hosting). Si la descarga falla, el portal responde 502 y el hub lo reintenta solo; el estado pasa a «Listo» solo cuando el informe está guardado. Los envíos antiguos que quedaron en la cola se convierten solos al nuevo formato.
- Arrastrar y soltar funciona en toda la zona de carga del informe y también en la del comprobante (antes el navegador abría el archivo).
- La nueva solicitud ya no pide elegir el tipo de estudio (pedido de muo); se usa el primer estudio configurado en el hub.
- La API ya no anota en la auditoría un falso «api_denied magen_replay» después de cada mensaje correcto (WordPress repetía la comprobación de permisos para la cabecera Allow).

## 1.1.1 (12-dic-2026)
- MAGEN Portal 1.1.1: si una página de Magen Fold no trae el botón «Portal de clientes» en la cabecera (por ejemplo, una portada editada en el sitio, que la actualización del paquete de Wakoo no reemplaza), el plugin lo añade solo, en el idioma de la página. Se puede apagar en MAGEN Portal → Ajustes → Cabecera del sitio.
- Paquete magen-fold-blanco: en móviles el logo se compacta para que quepan el botón del portal, las banderas y el menú (por debajo de 375 px queda solo el escudo).

## 1.1.0 (12-dic-2026)
- MAGEN Portal 1.1.0: pantalla nueva de acceso y registro. A la izquierda, panel azul noche con una doble hélice de ADN animada (canvas propio, sigue al ratón, se detiene si el visitante pide menos movimiento), ventajas y los tres pasos del servicio. A la derecha, pestañas «Iniciar sesión» / «Crear cuenta», campos con icono, botón para ver la contraseña y medidor de seguridad. `?vista=registro` abre directamente el registro. En móvil y tablet todo queda en una columna. Los campos y la validación del servidor no cambian.
- Paquete magen-fold-blanco: botón «Portal de clientes» (candado) en todas las cabeceras de Magen Fold (es/en/fr/he), solo icono en tablet y móvil.

## 1.0.1 (12-dic-2026)
- MAGEN Portal 1.0.1: el portal y los documentos legales pueden ir dentro de una página diseñada con Elementor/Wakoo (widget Shortcode). El plugin encuentra solo la página nueva si la que creó al activarse se borra, y carga sus estilos también dentro de Elementor. Así el portal de magenfold.com lleva la cabecera de Magen Fold (paquete `magen-fold-blanco.zip` del repo wakoo).

## 1.0.0 (12-dic-2026)
- MAGEN Portal 1.0.0: registro con cinco documentos legales (cada uno con su casilla, versión, huella, fecha, IP y navegador), perfil «Mis solicitudes», subida privada de PDF/VCF/FASTQ, conciliación de pagos con comprobante, reenvío de comprobante sin volver a subir archivos, enlaces de descarga firmados que caducan, auditoría, borrado automático y correos en cada cambio de estado.
- MAGEN Hub 1.0.0: API privada firmada con HMAC y reintentos, lista de solicitudes con filtros, clientes, avisos en el escritorio y por correo, revisión de pagos con alerta de referencia repetida, «Aprobar pago» / «No verificado», apertura de archivos en el analizador NGS, envío del informe final, auditoría y borrado automático.
