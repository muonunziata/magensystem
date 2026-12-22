# MAGEN como SaaS

Esta guía explica cómo vender las apps de MAGEN (analizador NGS, MLPA, cariotipo y MAGEN Fit) como servicio por suscripción, sin instalar el análisis en la web de cada cliente. Sigue la Parte 2 del documento «Descripción técnica para patente y arquitectura SaaS» (21-dic-2026).

## Piezas

| Pieza | Dónde va | Qué hace |
|---|---|---|
| **MAGEN Cloud** (`magen-cloud/`, nuevo) | Lado comercial: `app.magenfold.com` o magenfold.com, junto a MAGEN Portal (y MAGEN Admin si lo usas) | Cuentas por laboratorio o clínica, con su equipo y sus roles. También planes con cuotas, facturas y renovación, pasarelas de pago y pagos manuales, la cola de casos con límites por cliente, la API con claves, las licencias del conector, la app del cliente en `/app/` y las pantallas del equipo en wp-admin → MAGEN Cloud. |
| **MAGEN Conector** (`magen-conector/`, nuevo) | En la web del laboratorio cliente (opcional) | Plugin pequeño con la licencia. Muestra un formulario para enviar casos y la lista con los informes, con el shortcode `[magen_conector]`. No trae la lógica del análisis. Si la licencia se revoca o la cuenta se suspende, deja de funcionar. |
| MAGEN Portal | Lado comercial | Lo de siempre. Además, cada caso de MAGEN Cloud entra como una solicitud ya pagada (el plan la paga) y viaja al hub por el canal firmado HMAC. |
| MAGEN Hub y los analizadores | Lado analítico, en su propio VPS | Reciben los casos pagados y, desde Hub 1.10.0, sirven los analizadores a magenfold.com por el espejo (ver «Analizar desde el perfil»). |

```
Laboratorio ─┬─ app.magenfold.com/app/ ─┐
             ├─ API (clave mgk_…) ──────┤   MAGEN Cloud ── cola por cliente ── MAGEN Portal ──(HMAC)──► MAGEN Hub ► analizadores
             └─ su web + MAGEN Conector ┘        ▲  facturas ◄── Stripe · PayPal · Mercado Pago · Binance Pay · Pago Móvil · transferencia · Zelle
                       (licencia mgl_…)          └── informe listo (aviso firmado opcional al sistema del cliente)
```

## Planes, cuotas y estados
- Planes por defecto: Prueba (14 días, 3 casos, no se muestra en la lista), Laboratorio (149 USD), Clínica (399 USD) y Empresa (999 USD). Los precios son orientativos y se cambian en MAGEN Cloud → Planes.
- Cada plan fija:
  - casos al mes y el precio de cada caso adicional (0 = no se puede pasar del límite);
  - personas del equipo;
  - casos en análisis a la vez: la cola de cada cliente, para que uno que sube 500 casos no frene a los demás;
  - MB por archivo;
  - API y peticiones por minuto;
  - conector y dominios por licencia;
  - productos incluidos.
- Estados de la cuenta:
  - **En prueba**: al terminar la prueba, pasa a Suspendida hasta elegir un plan.
  - **Activa**: 5 días antes del fin del período se emite la factura de renovación, con los casos adicionales del período.
  - **Pago pendiente**: vencida, pero sigue trabajando durante 7 días de gracia.
  - **Suspendida**: no se envían casos nuevos; los informes siguen disponibles.
  - **Cancelada**: el cliente pidió no renovar.
- Pagar cualquier factura activa o renueva el plan. Un aviso repetido de la pasarela no lo alarga dos veces.

## Pasarelas de pago
Todas siguen el mismo esquema: el cliente paga en la página segura del proveedor, y la factura se marca pagada solo con un aviso firmado (webhook) o después de leer el pago en la API del proveedor. Nunca se guardan datos de tarjetas. Cada pasarela se activa en **MAGEN Cloud → Pasarelas de pago** marcando «Activa» y poniendo sus claves. Cada campo muestra el nombre de su constante para `wp-config.php`, por si prefieres no guardar la clave en la base de datos. Las claves guardadas van cifradas con libsodium.

| Pasarela | Qué necesitas | Webhook | Cómo se verifica |
|---|---|---|---|
| Stripe (tarjetas, Apple Pay, Google Pay) | Clave secreta `sk_…` y secreto de webhook `whsec_…` | `…/magen-cloud/v1/webhook/stripe`, con los eventos `checkout.session.completed` y `checkout.session.async_payment_succeeded` | Firma HMAC-SHA256 de `Stripe-Signature`, con 5 minutos de tolerancia |
| PayPal | Client ID, Secret y Webhook ID (Sandbox o Live según el modo) | `…/webhook/paypal`, con `CHECKOUT.ORDER.APPROVED` y `PAYMENT.CAPTURE.COMPLETED` | API `verify-webhook-signature` de PayPal y captura de la orden |
| Mercado Pago (AR, BR, CL, CO, MX, PE, UY) | Access token, clave secreta de webhooks, moneda de la cuenta y tasa por 1 USD | `…/webhook/mercadopago`, evento «Pagos» | `x-signature` (HMAC de `id;request-id;ts`) y lectura del pago en `/v1/payments/{id}` |
| Binance Pay (USDT) | API key y API secret de comerciante | Se envía con cada orden | Firma RSA del aviso (certificado nuevo o viejo de Binance) y consulta de la orden |
| Pago Móvil, transferencia, Zelle (y Binance sin cuenta de comerciante) | Los datos para pagar, en MAGEN Cloud → Ajustes | No aplica | El cliente sube la referencia y el comprobante. El equipo aprueba en MAGEN Cloud → Facturas, con alerta si la referencia se repite. Si está activo MAGEN Admin, el pago entra en su contabilidad. |

El modo «Pruebas / Real» se elige en la misma pantalla. Empieza en Pruebas, con las claves de sandbox de cada proveedor, y cambia a Real cuando un pago de prueba haya marcado la factura como pagada.

## API
Clave en la cabecera `Authorization: Bearer mgk_…`. Se crea en la app → API y licencias, y se ve una sola vez; solo se guarda su huella SHA-256.

| Método y ruta (`?rest_route=/magen-cloud/v1/…`) | Qué hace |
|---|---|
| `GET /plans` | Lista pública de planes, para la web comercial |
| `GET /me` | Cuenta, plan, estado y casos usados o disponibles |
| `GET /cases` · `GET /cases/{id}` | Casos y su estado (`queued`, `processing`, `done`, `retry`, `dead`) |
| `POST /cases` | Caso nuevo: multipart con `files[]`, `product` (ngs, mlpa, cariotipo, fit), `reference` y `notes` |
| `GET /cases/{id}/report` | PDF final |
| `GET /license` | Comprobación de la licencia, para el conector |

- **Límites:** peticiones por minuto según el plan (429 si se pasa); 20 claves falsas desde una IP la bloquean 15 minutos.
- **Licencias:** una licencia (`mgl_…`) solo funciona en sus dominios, enviados en la cabecera `X-Magen-Site`. El primer sitio que la usa queda registrado, y el cliente lo libera desde la app.
- **Aviso al sistema del cliente:** con una URL https en Ajustes, enviamos `case.ready` firmado con `X-Magen-Signature = HMAC-SHA256(X-Magen-Time + "." + cuerpo, secreto)`.

## Analizar desde el perfil: el espejo (MAGEN Cloud 1.1.1 + MAGEN Hub 1.10.1)
Pedido de muo (21-dic): «la gente se loguea y entra a la app desde su perfil para hacer el análisis directamente… que no salga dónde está, ya que está en la página escondida; que sea como un mirror».

```
navegador ⇄ magenfold.com/app/m/…  (MAGEN Cloud, en el servidor) ⇄ hub escondido (MAGEN Hub «Espejo») ⇄ analizador
             cookie de sesión limitada a /app/       permiso firmado X-Magen-Mirror (HMAC-SHA256, 2 minutos)
```

- **Cómo lo ve el cliente:** entra a `magenfold.com/app/`, en «Analiza ahora» pulsa «Abrir» en el analizador NGS o en el de cariotipo y trabaja en `magenfold.com/app/m/…`. Una píldora abajo a la derecha dice cuántos análisis le quedan y lo devuelve a su cuenta.
- **Por qué no se ve el hub:** el navegador solo habla con magenfold.com. Este servidor pide cada página, script, archivo y llamada del analizador al hub, y cambia en las respuestas la dirección del hub por `magenfold.com/app/m`. No pasa ninguna cookie en ningún sentido. Probado: 0 peticiones del navegador al hub y su dirección no aparece en el HTML.
- **Qué deja pasar:** solo las páginas de los analizadores, los archivos de `wp-content` y `wp-includes`, `admin-ajax.php` y la API REST. El acceso, wp-admin, xmlrpc, la lista de usuarios y los archivos `.php`/`.log`/`.zip` responden 404 en magenfold.com. En el hub, el permiso solo abre el analizador de esa sesión; la consola, «Analizadores» y MKT Fit devuelven al analizador. La página sale sin el tema (sin menús ni enlaces al hub), sin «Volver al hub» ni «Salir».
- **Quién es quién en el hub:** cada persona de magenfold.com tiene su propio usuario en el hub (`mc_…`, rol «Analizadores MAGEN» y nada más), creado la primera vez. Así el trabajo de cada persona queda aparte.
- **Análisis y contadores (pedido de muo: «por carga de input»):** abrir el analizador no gasta. Se usa un análisis cada vez que entra un documento (archivo elegido o arrastrado, o el texto del informe pegado) y, en un caso sin documento, con el primer dato manual («Agregar variante», «Agregar deleción o duplicación», alteraciones o farmacogenética); los siguientes datos manuales de ese caso no gastan. Sin saldo, el analizador no recibe el archivo y sale un aviso. Contadores por mes, laboratorio, analizador y persona: en magenfold.com → MAGEN Cloud → Análisis, en la app del cliente y en el hub → MAGEN Hub → «Uso desde magenfold.com» (magenfold.com le avisa de cada análisis con un permiso firmado).
- **Recarga:** cada laboratorio está en **automática** (cada período pagado deja el saldo en los «Análisis» del plan: Prueba 3, Laboratorio 40, Clínica 150, Empresa 600) o en **manual** (el saldo solo cambia cuando el equipo lo recarga). En los dos modos el equipo puede sumar análisis a mano con un motivo (o restar con un número negativo); las últimas recargas quedan anotadas.
- **Configuración (una vez):**
  1. En el hub: MAGEN Hub → «Uso desde magenfold.com» → «Espejo»: la clave compartida (o `define( 'MAGEN_HUB_MIRROR_SECRET', '…' );` en wp-config.php) y, si quieres, la IP del servidor de magenfold.com.
  2. En magenfold.com: MAGEN Cloud → Ajustes → «Espejo de los analizadores»: la dirección del hub y la misma clave (o `MAGEN_CLOUD_MIRROR_HUB_URL` y `MAGEN_CLOUD_MIRROR_SECRET` en wp-config.php).
  3. En MAGEN Cloud → Planes, revisa la columna «Análisis».
- **Límites:** el espejo necesita la extensión curl de PHP (viene en casi todos los hostings). Cada respuesta del analizador pasa por magenfold.com, así que ese servidor necesita algo de ancho de banda; las librerías públicas que el analizador carga de internet (visor 3D, fuentes) siguen viniendo de su CDN y no revelan el hub.

## Dos modalidades: suscripción o detallado (MAGEN Cloud 1.3.0)
- **Suscripción:** el plan trae análisis al mes; el equipo del laboratorio abre los analizadores desde su perfil y analiza al momento.
- **Detallado (pago por caso, el servicio de siempre):** el cliente envía el archivo, marca en una lista todo lo que quiere en el informe y paga ese caso; el equipo MAGEN hace el análisis y entrega el informe firmado.
- El cliente elige la modalidad y su forma de pago en `/app/` → «Modalidad y pago». En Casos puede usar las dos («Con mi plan» o «Análisis detallado») aunque haya elegido una.
- Cada caso detallado tiene su factura. Con el pago confirmado (pasarela o comprobante revisado en MAGEN Cloud → Facturas) entra a la cola y llega al hub con la lista del cliente en las notas. «Entrega urgente» va primero.
- Estudios, opciones y precios: wp-admin → MAGEN Cloud → Servicio detallado. Los precios de fábrica son orientativos: ponlos tú.

## Página «Analizadores» en magenfold.com (MAGEN Cloud 1.2.0 + MAGEN Hub 1.10.2)
- Dirección: `magenfold.com/analizadores/` (se cambia en el ajuste `analyzers_slug`). Solo para personas de un laboratorio; sin sesión lleva al portal.
- Es la misma página que la interna del hub, con una pestaña más: **Carga de documento**. Se elige el analizador, se suelta el informe (NGS) o las fotos (cariotipo) y se entra al analizador con el documento ya cargado. El archivo no sale del navegador hasta que el analizador lo abre, y usa un análisis como cualquier otro documento.
- **Videos con descarga:** los de los programas (`wp-content/uploads/magen-fold/videos/programa-ngs.<es|en|fr|he>.mp4` y `programa-cariotipo.*`, los mismos de la web) y los tres del analizador NGS en `wp-content/uploads/magen-cloud/videos/` (`ngs-1-cargar-informe`, `ngs-2-resultados-3d`, `ngs-3-informe-final`, cada uno con .jpg y .vtt). Si falta alguno, el equipo ve qué archivo subir.
- **Antes y después:** los casos siguen en el hub (MAGEN Hub → Analizadores → Casos). magenfold.com los pide por el espejo con el permiso firmado y los muestra como imágenes de solo lectura.

## Servidores (dos VPS)
1. **Hub (VPS 1, unos 4 núcleos y 8 GB):** MAGEN Hub, los analizadores y MAGEN Mail. No se enlaza desde ninguna página pública. Lista de IP permitidas en MAGEN Hub → Ajustes (la IP del VPS 2).
2. **Comercial (VPS 2, más pequeño):** MAGEN Portal, MAGEN Cloud, MAGEN Admin, MAGEN Mail y MAGEN Fit, en `app.magenfold.com` o en magenfold.com.
3. En los dos, cambia el cron de WordPress por uno real, para que la cola avance cada minuto aunque nadie visite la web:
   - en `wp-config.php`: `define( 'DISABLE_WP_CRON', true );`
   - en el crontab: `* * * * * curl -s https://app.magenfold.com/wp-cron.php?doing_wp_cron >/dev/null`
4. Recomendado: Redis como caché de objetos (los límites por minuto y los tokens de PayPal van ahí); HTTPS con Let's Encrypt; copias diarias de la base de datos y de la carpeta privada (`../magen-portal-privado`); y la clave `MAGEN_CLOUD_KEY` en `wp-config.php`, para que cambiar AUTH_KEY no deje ilegibles las claves guardadas.
5. Más adelante, como dice el documento: varios servidores web detrás de un balanceador, workers separados para el análisis, la caché del proteoma humano de AlphaFold DB (CC BY 4.0, con su atribución) y una región por país donde la ley lo pida.

## Datos y legal
- Cada fila de MAGEN Cloud lleva `tenant_id` y cada consulta la filtra. Un laboratorio nunca ve los casos de otro, y una licencia solo ve los casos que se enviaron desde sus dominios.
- Para enviar casos desde la app, la persona tiene que haber aceptado los documentos legales vigentes del portal. Los textos siguen siendo un borrador para revisar con un abogado, incluido el contrato B2B con los laboratorios (encargado de tratamiento de datos de salud).
- AlphaFold DB se usa como hasta ahora, con su licencia CC BY 4.0 y el crédito visible. No hay nada en MAGEN Cloud que cambie u oculte ese uso.

## Referencias de código abierto (solo ideas; no se copió código)

| Proyecto | Licencia | Idea que tomamos |
|---|---|---|
| [Lago](https://github.com/getlago/lago) | AGPL-3.0 (no se copia código) | Medición de uso por cliente y factura con líneas por casos adicionales |
| [Kill Bill](https://github.com/killbill/killbill) | Apache-2.0 | Estados de la suscripción (activa, vencida, suspendida, cancelada) y la factura como única fuente de verdad |
| [Hyperswitch](https://github.com/juspay/hyperswitch) | Apache-2.0 | Un conector pequeño por pasarela detrás de una interfaz común, idempotencia por id de pago |
| [BoxyHQ SaaS Starter Kit](https://github.com/boxyhq/saas-starter-kit) | Apache-2.0 | Equipos con roles (propietario, administrador, miembro), claves de API, webhooks salientes firmados y auditoría |
| [Polar](https://github.com/polarsource/polar) | Apache-2.0 | Portal del cliente con plan, facturas y método de pago en una sola pantalla |
| [Paid Memberships Pro](https://github.com/strangerstudios/paid-memberships-pro) | GPL | Pasarelas como clases de WordPress con su pantalla de claves |
| [Laravel Cashier](https://github.com/laravel/cashier-stripe) | MIT | Verificación manual de la firma de Stripe y respuesta rápida al webhook |

Documentación de cada proveedor consultada el 21-dic-2026: Stripe Checkout Sessions y verificación de webhooks; PayPal Orders v2 y verify-webhook-signature; Mercado Pago Checkout Pro y validación de `x-signature`; Binance Pay API común (HMAC-SHA512), Create Order v3, Query Order y certificados de webhook (`certificates-new`).
