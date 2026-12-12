# Cambios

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
