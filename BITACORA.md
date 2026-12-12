# Bitácora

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
