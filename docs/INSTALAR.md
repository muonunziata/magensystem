# Instalar MAGEN Portal y MAGEN Hub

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
