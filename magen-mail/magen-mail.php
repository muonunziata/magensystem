<?php
/**
 * Plugin Name: MAGEN Mail
 * Description: Envío de correo profesional para los sitios de Magen Fold. Todos los correos del sitio (registro, avisos, contraseñas, alertas) salen de info@magenfold.com con la plantilla de la marca, una versión de texto, Return-Path alineado y sin rastro de WordPress. Firma cada correo con DKIM propio (sin servicios externos) y envía por el servidor o por SMTP con el buzón corporativo. Incluye registro de envíos, correo de prueba y un asistente con los registros DNS (SPF, DKIM, DMARC) a copiar y verificar.
 * Version: 1.0.0
 * Author: MAGEN
 * License: GPL-2.0-or-later
 * Text Domain: magen-mail
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MAGEN_MAIL_VERSION', '1.0.0' );
define( 'MAGEN_MAIL_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAGEN_MAIL_URL', plugin_dir_url( __FILE__ ) );

require_once MAGEN_MAIL_DIR . 'includes/class-mm-core.php';
require_once MAGEN_MAIL_DIR . 'includes/class-mm-log.php';
require_once MAGEN_MAIL_DIR . 'includes/class-mm-dkim.php';
require_once MAGEN_MAIL_DIR . 'includes/class-mm-admin.php';

register_activation_hook( __FILE__, function () {
	Magen_Mail_Log::install();
	Magen_Mail_DKIM::ensure_key();
} );
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'magen_mail_purge' );
} );

add_action( 'plugins_loaded', array( 'Magen_Mail', 'init' ), 5 );
