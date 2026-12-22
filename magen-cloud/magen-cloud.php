<?php
/**
 * Plugin Name: MAGEN Cloud
 * Description: Capa SaaS de MAGEN para el lado comercial (app.magenfold.com, junto a MAGEN Portal): cuentas por laboratorio o clínica con sus usuarios, planes con cuotas, facturas y suscripciones, pasarelas de pago (Stripe, PayPal, Mercado Pago, Binance Pay) junto a los pagos manuales (Pago Móvil, transferencia, Zelle), cola de casos con límites por cliente, dos modalidades (suscripción con análisis al mes o análisis detallado pagado por caso con checklist del informe), analizadores abiertos desde el perfil a través de un espejo (el navegador nunca ve el hub) con contadores y recarga de análisis automática o manual, API con claves y licencias para el plugin conector. El análisis sigue en el hub escondido: los casos pagados viajan por el canal firmado de MAGEN Portal.
 * Version: 1.3.0
 * Author: MAGEN
 * License: GPL-2.0-or-later
 * Text Domain: magen-cloud
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MAGEN_CLOUD_VERSION', '1.3.0' );
define( 'MAGEN_CLOUD_FILE', __FILE__ );
define( 'MAGEN_CLOUD_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAGEN_CLOUD_URL', plugin_dir_url( __FILE__ ) );

require_once MAGEN_CLOUD_DIR . 'includes/class-mc-db.php';
require_once MAGEN_CLOUD_DIR . 'includes/class-mc-secrets.php';
require_once MAGEN_CLOUD_DIR . 'includes/class-mc-plans.php';
require_once MAGEN_CLOUD_DIR . 'includes/class-mc-tenants.php';
require_once MAGEN_CLOUD_DIR . 'includes/class-mc-billing.php';
require_once MAGEN_CLOUD_DIR . 'includes/gateways/class-mc-gateway.php';
require_once MAGEN_CLOUD_DIR . 'includes/gateways/class-mc-gateway-stripe.php';
require_once MAGEN_CLOUD_DIR . 'includes/gateways/class-mc-gateway-paypal.php';
require_once MAGEN_CLOUD_DIR . 'includes/gateways/class-mc-gateway-mercadopago.php';
require_once MAGEN_CLOUD_DIR . 'includes/gateways/class-mc-gateway-binance.php';
require_once MAGEN_CLOUD_DIR . 'includes/class-mc-keys.php';
require_once MAGEN_CLOUD_DIR . 'includes/class-mc-jobs.php';
require_once MAGEN_CLOUD_DIR . 'includes/class-mc-api.php';
require_once MAGEN_CLOUD_DIR . 'includes/class-mc-credits.php';
require_once MAGEN_CLOUD_DIR . 'includes/class-mc-detailed.php';
require_once MAGEN_CLOUD_DIR . 'includes/class-mc-mirror.php';
require_once MAGEN_CLOUD_DIR . 'includes/class-mc-app.php';
require_once MAGEN_CLOUD_DIR . 'includes/class-mc-analyzers-page.php';
require_once MAGEN_CLOUD_DIR . 'includes/class-mc-admin.php';

register_activation_hook( __FILE__, array( 'Magen_Cloud', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Magen_Cloud', 'deactivate' ) );

/**
 * Bootstrap. Cases are handed to MAGEN Portal (same site), which forwards them to the hidden hub.
 */
class Magen_Cloud {

	const CAP = 'magen_cloud_manage';

	public static function init() {
		Magen_Cloud_DB::maybe_upgrade();
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		add_action( 'magen_cloud_minute', array( 'Magen_Cloud_Jobs', 'tick' ) );
		add_action( 'magen_cloud_daily', array( 'Magen_Cloud_Billing', 'daily' ) );
		Magen_Cloud_API::init();
		Magen_Cloud_Credits::init();
		Magen_Cloud_Detailed::init();
		Magen_Cloud_Mirror::init();
		Magen_Cloud_App::init();
		Magen_Cloud_Analyzers_Page::init();
		Magen_Cloud_Admin::init();
		if ( ! class_exists( 'Magen_Portal' ) ) {
			add_action( 'admin_notices', function () {
				echo '<div class="notice notice-warning"><p><strong>MAGEN Cloud</strong>: activa MAGEN Portal en este mismo sitio. Sin él, los casos quedan en la cola y no llegan al hub.</p></div>';
			} );
		}
	}

	public static function activate() {
		Magen_Cloud_DB::install();
		$role = get_role( 'administrator' );
		if ( $role ) {
			$role->add_cap( self::CAP );
		}
		self::schedule();
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'magen_cloud_minute' );
		wp_clear_scheduled_hook( 'magen_cloud_daily' );
	}

	public static function cron_schedules( $s ) {
		$s['magen_minute'] = array( 'interval' => 60, 'display' => 'Cada minuto (MAGEN Cloud)' );
		return $s;
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( 'magen_cloud_minute' ) ) {
			wp_schedule_event( time() + 60, 'magen_minute', 'magen_cloud_minute' );
		}
		if ( ! wp_next_scheduled( 'magen_cloud_daily' ) ) {
			wp_schedule_event( time() + 300, 'daily', 'magen_cloud_daily' );
		}
	}

	public static function defaults() {
		return array(
			'app_slug'       => 'app',
			'company'        => 'MAGEN',
			'notify_email'   => get_option( 'admin_email' ),
			'trial_plan'     => 'prueba',
			'grace_days'     => 7,
			'invoice_days'   => 5,
			'tax_rate'       => 0,
			'tax_label'      => 'IVA',
			'gateway_mode'   => 'test',
			'manual_methods' => array(
				array( 'key' => 'pago_movil', 'label' => 'Pago Móvil', 'details' => "Banco: \nTeléfono: \nCédula/RIF: \nNombre: ", 'currency' => 'VES', 'active' => 1 ),
				array( 'key' => 'transferencia', 'label' => 'Transferencia bancaria', 'details' => "Banco: \nCuenta: \nTitular: \nCédula/RIF: ", 'currency' => 'USD', 'active' => 1 ),
				array( 'key' => 'zelle', 'label' => 'Zelle', 'details' => "Correo Zelle: \nTitular: ", 'currency' => 'USD', 'active' => 1 ),
			),
			'ves_rate'       => '',
			'mirror_hours'   => 4,
			'analyzers_slug' => 'analizadores',
			'detailed_file_mb' => 500,
		);
	}

	public static function settings() {
		$s = get_option( 'magen_cloud_settings', array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
	}

	public static function setting( $k ) {
		$s = self::settings();
		return isset( $s[ $k ] ) ? $s[ $k ] : null;
	}

	public static function can_manage() {
		return current_user_can( self::CAP ) || current_user_can( 'manage_options' );
	}

	public static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	public static function app_url( $args = array() ) {
		$url = home_url( '/' . trim( (string) self::setting( 'app_slug' ), '/' ) . '/' );
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	/** REST URL that also works without pretty permalinks (same style as MAGEN Portal/Hub). */
	public static function rest_url( $route ) {
		return add_query_arg( 'rest_route', '/' . Magen_Cloud_API::NS . '/' . ltrim( $route, '/' ), home_url( '/' ) );
	}

	public static function uid( $len = 24 ) {
		return strtolower( wp_generate_password( $len, false, false ) );
	}

	public static function money( $amount, $currency = 'USD' ) {
		return number_format( (float) $amount, 2, ',', '.' ) . ' ' . strtoupper( (string) $currency );
	}
}

add_action( 'plugins_loaded', array( 'Magen_Cloud', 'init' ), 20 );
add_action( 'init', array( 'Magen_Cloud', 'schedule' ), 20 );
