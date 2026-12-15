# Instalar MAGEN Portal, MAGEN Hub y MAGEN Admin

Necesitas dos WordPress con HTTPS: el **público** (clientes) y el **del analizador NGS**.

## 1. MAGEN Hub (sitio del analizador)
1. Plugins → Añadir nuevo → Subir plugin → `magen-hub.zip` → Activar.
2. MAGEN Hub → **Ajustes**:
   - **URL del portal**: la dirección del sitio público (p. ej. `https://magenfold.com/`).
   - **Clave compartida**: ya viene generada. Pulsa **Copiar**.
   - **Métodos de pago**: completa los datos de Pago Móvil, transferencia, Zelle, Binance… (puedes añadir o desactivar).
   - **Estudios y precios**: nombre, precio y moneda de cada estudio.
   - **Correo(s) para avisos** y **días de borrado automático**.
   - Guarda.
3. Si un operador que no es administrador va a usar el analizador: dale el rol **Operador MAGEN** y añade ese rol en los «Roles permitidos» del analizador NGS.

## 2. MAGEN Portal (sitio público)
1. Plugins → Subir plugin → `magen-portal.zip` → Activar. Se crean las páginas **Portal de clientes** (`[magen_portal]`) y **Documentos legales** (`[magen_legal]`). Ponlas en el menú.
2. MAGEN Portal → **Conexión y ajustes**: URL del hub, pega la **clave compartida**, guarda y pulsa **Probar conexión y sincronizar**. Debe decir cuántos métodos de pago y estudios recibió.
3. MAGEN Portal → **Documentos legales**: rellena razón social, RIF, dirección, correo y jurisdicción, y revisa los textos. **Son un borrador: pide a un abogado que los revise antes de abrir el portal al público.**
4. Haz una prueba completa con una cuenta tuya: solicitud → aprobar o rechazar en el hub → enviar informe.

## Notas del hosting
- **Tamaño de subida**: para FASTQ grandes sube `upload_max_filesize` y `post_max_size` en el PHP del hosting. El portal muestra el máximo real.
- **Correos**: usa un plugin SMTP y un remitente de tu dominio para que no lleguen a spam.
- **Cron**: los reintentos y la descarga de archivos usan WP-Cron. Si el sitio tiene poco tráfico, crea un cron real del hosting cada 5 minutos a `https://tusitio/wp-cron.php`.
- **Caché**: excluye de la caché la página del portal y `/wp-json/` (o `?rest_route=`).
- **IP permitidas** (opcional): pon la IP del otro servidor en cada lado para cerrar aún más la API.

## 3. Portal con la cabecera de Magen Fold (magenfold.com)
1. Páginas → manda a la **papelera** «Portal de clientes» y «Documentos legales», las que creó el plugin. Así quedan libres sus direcciones.
2. Wakoo → Exportar / importar → sube `magen-fold-blanco.zip`, marca **Publicar** y **Actualizar** → Importar.
3. Abre `/portal-clientes/`: ya sale con la cabecera, las banderas y el pie de Magen Fold. El plugin detecta solo la página nueva.
4. Si tienes caché (LiteSpeed u otra), vacíala.

### Actualizar a MAGEN Portal 1.1.0 (acceso nuevo + enlace en la cabecera)
1. Plugins → Añadir nuevo → Subir `magen-portal.zip` → **Reemplazar el actual**. No se pierden datos ni ajustes.
2. Wakoo → Exportar / importar → sube el `magen-fold-blanco.zip` nuevo con **Publicar** y **Actualizar**. Esto pone el botón «Portal de clientes» en todas las cabeceras.
3. Vacía la caché y abre `/portal-clientes/` en una ventana privada para ver el acceso nuevo.

### Actualizar a MAGEN Portal 1.2.0 + MAGEN Hub 1.1.0 (informe al perfil del cliente)
1. Actualiza **los dos** plugins (Plugins → Añadir nuevo → Subir → «Reemplazar el actual»): `magen-hub.zip` en el sitio del analizador y `magen-portal.zip` en magenfold.com. No se pierden datos.
2. En el hub: MAGEN Hub → Cola de envíos → **Reintentar ahora**. Los informes que se quedaron atascados se entregan y la solicitud pasa a «Listo».
3. Si alguno sigue sin llegar, en esa misma pantalla aparece el error de cada envío: mándamelo.

### Actualizar a MAGEN Portal 1.3.0 + MAGEN Hub 1.2.0 (idiomas y panel del hub)
1. Actualiza los dos plugins como siempre («Reemplazar el actual»). No se pierden datos.
2. En magenfold.com importa el `magen-fold-blanco.zip` nuevo (Wakoo → Exportar / importar, con Publicar y Actualizar): crea las páginas del portal y de los documentos legales en inglés, francés y hebreo, enlazadas con la española por las banderas.
3. Panel del hub: entra a **https://(sitio del analizador)/hub/** con tu usuario administrador de WordPress. También está en MAGEN Hub → «Abrir el panel» y en la barra superior. La dirección se cambia en MAGEN Hub → Ajustes → Dirección del panel.
4. Si quieres retocar una traducción de los documentos legales: MAGEN Portal → Documentos legales → pestaña del idioma.

### Actualizar a MAGEN Portal 1.4.0 + MAGEN Hub 1.3.0 (gestión de usuarios)
1. Actualiza los dos plugins («Reemplazar el actual»).
2. En el panel del hub, entra en Clientes. Marca uno o varios y elige Suspender, Reactivar, Anonimizar o Eliminar; también puedes hacerlo desde la ficha de un cliente. Para anonimizar o eliminar hay que escribir la palabra que se pide y entrar con un administrador de WordPress.

### Actualizar a MAGEN Portal 1.5.0 + MAGEN Hub 1.4.0 + instalar MAGEN Admin 1.0.0
**Antes de empezar:** ten a mano el teléfono con una app de autenticación (Google Authenticator, Microsoft Authenticator, 1Password…). Desde esta versión el administrador y el equipo entran con contraseña + código.
1. Sitio del analizador (hub): sube `magen-hub.zip` → «Reemplazar el actual». El sitio queda escondido (no se indexa) y en cuanto llegue el primer caso desde MAGEN Admin pasa solo a modo operativo.
2. magenfold.com: sube `magen-portal.zip` → «Reemplazar el actual». Luego sube `magen-admin.zip` → Activar. Se crean los roles Atención al cliente, Pagos, Contabilidad y Publicidad.
3. Al volver a entrar con tu usuario administrador verás «Activa la verificación en dos pasos»: escanea el QR con la app, escribe el código y **guarda los 8 códigos de recuperación** (en papel o en tu gestor de contraseñas). Haz lo mismo en el sitio del hub.
4. Abre **https://magenfold.com/administracion/**. En **Equipo** crea a cada persona con su rol: le llega un correo para elegir su contraseña (mínimo 12 caracteres) y en su primer acceso activa también su código.
5. En **Ajustes** del panel revisa el correo de avisos y las categorías de contabilidad. En WordPress, Ajustes → **Seguridad MAGEN** puedes cambiar los intentos, los minutos de inactividad y, si tienes IP fija, limitar la entrada a esa IP.
6. Haz una prueba: registra una cuenta de cliente con tu correo (llega el enlace de confirmación), apruébala en Clientes, envía una solicitud y apruébala en Pagos: debe aparecer en el hub como «En análisis».

**Si te quedas fuera** (perdiste el teléfono y los códigos): por FTP o el administrador de archivos del hosting, añade en `wp-config.php` la línea `define( 'MAGEN_DISABLE_2FA', true );`, entra, y quítala después. Para un miembro del equipo, el administrador lo restablece en Usuarios → (la persona) → «Restablecer». Si una lista de IP te deja fuera, usa `define( 'MAGEN_SECURITY_OFF', true );` del mismo modo.
**Correo:** la confirmación del registro y las alertas dependen del correo del sitio: usa un plugin SMTP con remitente de tu dominio.

### Actualizar a MAGEN Portal 1.5.1 + MAGEN Hub 1.4.1 + MAGEN Admin 1.0.1 (marca Magen, sin WordPress)
1. Sube los tres zips con «Reemplazar el actual» (portal y admin en magenfold.com, hub en el sitio del analizador). No se pierden datos.
2. Vacía la caché del sitio y del navegador: el icono de la pestaña a veces tarda en cambiar porque el navegador lo guarda.
3. Si quieres otro icono, ponlo en Ajustes → Generales → Icono del sitio: el tuyo tiene prioridad sobre la «M».

### Correos de Magen Fold (MAGEN Portal 1.5.2 + MAGEN Hub 1.4.2)
1. Reemplaza los dos plugins. Desde ya los correos salen como **Magen Fold <no-reply@magenfold.com>**. Para usar otra dirección (por ejemplo info@magenfold.com): MAGEN Portal → Ajustes → Correo del remitente.
2. **Para que no lleguen a spam** (recomendado de verdad):
   - Lo mejor es instalar un plugin SMTP gratuito (FluentSMTP o WP Mail SMTP) y conectarlo a un buzón real de tu dominio: crea en el hosting una cuenta como no-reply@magenfold.com y pon sus datos SMTP en el plugin. El remitente del plugin debe ser la misma dirección.
   - En el DNS de magenfold.com (en el panel del hosting o de Cloudflare) revisa estos registros:
     - **SPF** (TXT): que incluya tu hosting, por ejemplo `v=spf1 include:(el de tu hosting) ~all`.
     - **DKIM**: actívalo en el panel de correo del hosting; él te da el registro.
     - **DMARC** (TXT en `_dmarc`): `v=DMARC1; p=none; rua=mailto:(tu correo)`.
   - Prueba enviando un correo a mail-tester.com: debería sacar 9/10 o más.

### Correo corporativo como remitente (MAGEN Portal 1.5.3 + MAGEN Hub 1.4.3)
1. Crea el buzón en tu hosting, por ejemplo info@magenfold.com, y anota sus datos SMTP. Suelen estar en el panel de correo, en «Configurar cliente de correo»: servidor (p. ej. `mail.magenfold.com`), puerto 465 con SSL o 587 con TLS, y usuario (el correo completo) con su contraseña.
2. Reemplaza los dos plugins. En cada sitio entra en **Ajustes → Correo MAGEN**:
   - Ya viene con Magen Fold <info@magenfold.com> por defecto; solo cámbialo si quieres otro.
   - Marca «Enviar todos los correos por SMTP» y rellena servidor, puerto, cifrado, usuario y contraseña.
   - Deja marcada «Enviar una prueba al guardar» y pulsa **Guardar**. Si la prueba falla, el mensaje dice qué revisar.
3. Si usas Google Workspace o Microsoft 365, la contraseña tiene que ser una «contraseña de aplicación» (se crea en la seguridad de la cuenta).
4. Con SMTP y el SPF/DKIM del dominio (ver arriba), los correos dejan de caer en spam. Puedes comprobarlo con mail-tester.com.

### Sin WordPress a la vista (MAGEN Portal 1.5.6 + MAGEN Hub 1.4.6 + MAGEN Admin 1.0.2)
1. Actualiza los tres plugins (Plugins → Añadir nuevo → Subir → Reemplazar): Portal y Admin en magenfold.com, Hub en el sitio del hub.
2. Al entrar a wp-admin verás la pantalla **Inicio** de Magen Fold en lugar del escritorio de WordPress.
3. Si la pestaña todavía muestra el icono viejo, es la caché del navegador: recarga con Ctrl+F5 o abre la página en una ventana privada. Si el hosting tiene un archivo `favicon.ico` propio en la raíz del sitio (el administrador de archivos de GoDaddy, carpeta `public_html`), bórralo o cámbialo por el de Magen (`magen-portal/assets/brand/favicon.ico`).

### Resultado con informe y proteína 3D (MAGEN Portal 1.6.0 + MAGEN Hub 1.5.0)
1. Actualiza MAGEN Portal en magenfold.com y MAGEN Hub en el sitio del hub. Hazlo en los dos sitios: el hub nuevo envía las estructuras y el portal nuevo las recibe.
2. En el hub, al enviar el informe de un caso, escribe en «Proteínas en 3D para el cliente» una variante por línea, por ejemplo `TP53 p.R175H`. Vale el gen o el código UniProt. El hub trae la estructura solo; el servidor del hub tiene que poder salir a internet, igual que el analizador.
3. Para corregir las proteínas de un caso ya enviado, cambia las líneas y pulsa «Actualizar y reenviar» sin elegir PDF.
4. El cliente ve el botón «Ver resultado» en su perfil. El crédito diminuto bajo el visor se cambia en MAGEN Portal → Ajustes → Página de resultado.

### Página interna «MKT Fit» (MAGEN Hub 1.8.0)
1. Actualiza MAGEN Hub en el sitio del hub escondido. La página queda en `https://<sitio del hub>/mkt-fit/` (se cambia en MAGEN Hub → Ajustes → «Página MKT Fit»).
2. En `/hub/` → **Analizadores** → «Rol mktfit · página MKT Fit»: crea los usuarios de marketing (con contraseña o con correo para que la creen) o da el rol a una cuenta que ya exista. Quien solo tiene este rol ve `/mkt-fit/` y nada más.
3. **Reels:** en el mismo lugar, «Subir reels», elige los `.mp4` y los `.jpg` de `reels-mkt-fit/` (o cópialos a `wp-content/uploads/magen-hub/mktfit/`). Sin ellos la pestaña Reels muestra «Reel pendiente de subir».
4. Los demos usan la copia desconectada que ya trae el plugin (`assets/demo-fit/`): no hay que instalar nada más.

### Página interna «Analizadores» (MAGEN Hub 1.6.0)
1. Actualiza MAGEN Hub en el sitio escondido (Plugins → Añadir nuevo → Subir plugin → `magen-hub.zip` → Reemplazar). Solo cambia el hub; el portal no se toca.
2. La página queda en `https://<sitio del hub>/analizadores/`. Para cambiar la dirección: MAGEN Hub → Ajustes → «Página Analizadores».
3. **casamen.demo** recibe el rol «Analizadores MAGEN» sola en cuanto el plugin se actualiza, si la cuenta ya existe en ese sitio. Si no existe, en el panel `/hub/` → **Analizadores** sale un aviso con el formulario para crearla (le llega un correo para crear su contraseña).
4. Desde `/hub/` → Analizadores (solo administradores): crear usuarios Analizadores (con contraseña escrita por ti o con correo para que la creen), dar acceso a una cuenta existente, enviar el enlace de contraseña y quitar el acceso. Ahí se ve la última conexión, la última actividad, cuántas veces entró cada persona y la lista de conexiones (también en Auditoría).
5. Quien tiene solo este rol entra a `/analizadores/` y nada más: el resto del sitio, `/hub/` y el panel lo mandan de vuelta. En el analizador ve un botón «← Analizadores» para volver.
6. **Analizadores en la página:** el NGS se detecta solo. El de cariotipo (Sinapsa) aparece cuando su plugin está activo en el mismo sitio, o si pones su dirección en Ajustes → «Página del analizador de cariotipo».
7. **Videos:** descomprime `videos-analizadores.zip` y sube los `.mp4`, `.jpg` y `.vtt` a `wp-content/uploads/magen-hub/videos/` (por FTP o el administrador de archivos del hosting). Sin ellos la pestaña Videos muestra «Video pendiente de subir».
8. La **demo de MAGEN Fit** va dentro del plugin: es una copia que no se conecta a nada (pacientes ficticias).

### «Antes y después» (MAGEN Hub 1.7.0)
1. Pestaña nueva en `/analizadores/`: lista de casos con el informe del laboratorio (antes) al lado del resultado de Magen Fold (después). Buscador por enfermedad, gen o código, y filtro Clínicos / De prueba.
2. Los casos NO van dentro del plugin (traen informes reales anonimizados). Se cargan en `/hub/` → **Analizadores** → «Casos «Antes y después»» → **Subir casos** con los zips `casos-antes-despues-parte-N.zip` (se pueden elegir varios; cada uno pesa menos de 8 MB).
3. Si el hosting no deja subirlos por tamaño: copia los zips con el administrador de archivos a `wp-content/uploads/magen-hub-casos/` y pulsa **Importar de la carpeta** (los zips se borran de ahí al importar).
4. Los casos quedan en la carpeta privada del hub (`magen-hub-privado/casos-antes-despues/`), fuera de la web. Solo se ven en la página: sin botón de descarga, sin imprimir, sin clic derecho, y con marca de agua con el nombre de quien mira y la fecha. Una captura de pantalla no se puede impedir; la marca de agua dice quién la hizo.
5. Cada caso abierto queda en Auditoría y en la lista de conexiones («miró un caso antes y después»).
6. Para rehacer el paquete con informes nuevos: `python3 -I herramientas/casos-antes-despues/preparar.py "<carpeta Informes Secuenciacion ADN>" <salida> --mb 7.5`.

## MAGEN Mail 1.0.0 (correo profesional con DKIM propio)
Se instala en **los dos sitios** (magenfold.com y el del hub). No usa servicios externos.
1. Actualiza MAGEN Portal (1.5.5) y MAGEN Hub (1.4.5), y sube `magen-mail.zip` en Plugins → Añadir nuevo → Subir → Activar. Al activarse crea su clave DKIM.
2. Menú **MAGEN Mail → Ajustes y prueba**: el remitente ya es Magen Fold <info@magenfold.com>. Elige **Servidor del sitio** o **SMTP** con el buzón info@ (servidor, puerto 465 SSL, usuario y contraseña del panel de correo de GoDaddy). Guarda.
3. **MAGEN Mail → DNS y DKIM**: copia el registro TXT (Nombre `magen._domainkey` en magenfold.com; en el hub sale otro nombre, p. ej. `magenhub._domainkey`) y pégalo en GoDaddy → Mis productos → DNS → Agregar nuevo registro → TXT. Haz lo mismo con el registro del hub: van los dos en el DNS de magenfold.com.
4. Espera unos minutos y pulsa **Verificar ahora** hasta que diga «Publicado».
5. SPF: en la misma pantalla verás si hay que añadir la IP del servidor del hub (`ip4:…`) al registro SPF que ya tienes. No crees un segundo SPF: edita el que hay. DMARC: el tuyo (quarantine) está bien; con DKIM publicado los correos de MAGEN Mail pasan.
6. Envía una prueba (a tu Gmail y a mail-tester.com). En Gmail, «Mostrar original» debe decir **SPF: PASS, DKIM: PASS, DMARC: PASS**, y ya no aparece «vía secureserver.net».
7. **MAGEN Mail → Registro de envíos** muestra cada correo enviado y, si alguno falla, el error.

## MAGEN Fit 1.0.0 + MAGEN Fit Hub 1.0.0 (control de la obesidad) · requiere MAGEN Portal 1.7.0
MAGEN Fit es un programa aparte del análisis NGS: el paciente se inscribe y paga en el portal, MAGEN Admin aprueba el pago, el caso entra en el **MAGEN Fit Hub** (independiente del hub NGS, con la misma metodología: API firmada, estados y reintentos) y el plan mensual validado aparece en su perfil `/mi-fit/`.

### Opción A: todo en magenfold.com (junto al portal y a MAGEN Admin)
1. Actualiza **MAGEN Portal** con `magen-portal.zip` (1.7.0) → Reemplazar el actual.
2. Plugins → Subir `magen-fit.zip` → Activar. Luego sube `magen-fit-hub.zip` → Activar.
3. No hay que copiar direcciones ni claves: en el mismo sitio se conectan solos. El panel del equipo queda en `/fit-hub/` y el perfil del paciente en `/mi-fit/`.
4. Ajustes → Enlaces permanentes → Guardar (una vez), para que respondan las direcciones nuevas.

### Opción B (la elegida por muo): el Fit Hub en el sitio escondido, junto al hub NGS
1. En magenfold.com: portal 1.7.0 + `magen-fit.zip`.
2. En el otro sitio: `magen-fit-hub.zip`. En `/fit-hub/?v=ajustes` pon la dirección de magenfold.com y copia la **clave compartida** (se genera sola al activar).
3. En magenfold.com: Ajustes → MAGEN Fit → dirección del hub y la misma clave → **Probar conexión**.

### Después de instalar
- **Equipo:** crea los usuarios con su rol: Coordinación, Endocrinología, Nutrición, Psicología y PNL, Entrenamiento. Cada especialista firma solo su parte; el plan se publica con las cuatro firmas.
- **Precio:** Ajustes → MAGEN Fit → precio y moneda. Los métodos de pago son los del portal.
- **Botón «MAGEN FIT» en la portada:** sale solo en la página de inicio, después de la primera sección. También puedes ponerlo donde quieras con el shortcode `[magen_fit_cta]` (y apagar el automático en Ajustes → MAGEN Fit).
- **Paciente demo:** en `/fit-hub/?v=ajustes` → «Crear paciente demo» (equipo) y en Ajustes → MAGEN Fit → «Crear paciente demo» (perfil con usuario `demo.fit`). Sus datos son ficticios.
- **Demo abierta:** `/mi-fit/?demo=1` enseña el perfil de la paciente ficticia a cualquiera, sin cuenta (no guarda nada). La paciente demo también está en el hub con sus 4 estudios y su plan.
- **Flujo del equipo:** en la ficha del paciente, Estudios (subir uno por uno) → Informe FIT (pasar los datos) → Plan mensual (lo genera el analizador) → cada especialista aprueba su parte → Publicar en su perfil.
- **Documentos:** `/fit-hub/?v=documentos` abre la metodología, el Informe FIT en blanco y los PDF del plan para imprimir.
