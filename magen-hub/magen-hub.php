<?php
/**
 * Plugin Name: MAGEN Hub
 * Description: Centro de operaciones de MAGEN (va en el sitio del analizador NGS): recibe las solicitudes del portal de clientes por una API firmada, verifica pagos, entrega los archivos al analizador y envía el informe final al perfil del cliente.
 * Version: 1.11.0
 * Author: MAGEN
 * License: GPL-2.0-or-later
 * Text Domain: magen-hub
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MAGEN_HUB_VERSION', '1.11.0' );
define( 'MAGEN_HUB_FILE', __FILE__ );
define( 'MAGEN_HUB_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAGEN_HUB_URL', plugin_dir_url( __FILE__ ) );

require_once MAGEN_HUB_DIR . 'includes/class-magen-security.php';
require_once MAGEN_HUB_DIR . 'includes/class-magen-brand.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-signer.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-db.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-storage.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-api.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-protein.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-admin.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-ngs.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-console.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-clients.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-analyzers.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-analyzers-page.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-mirror.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-cases.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-docs.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-mktfit.php';
require_once MAGEN_HUB_DIR . 'includes/class-mh-mktfit-page.php';

register_activation_hook( __FILE__, array( 'Magen_Hub', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Magen_Hub', 'deactivate' ) );

/**
 * Bootstrap, settings and shared helpers.
 */
class Magen_Hub {

	const CAP  = 'magen_hub_manage';
	const ROLE = 'magen_operador';

	public static function init() {
		Magen_Hub_DB::maybe_upgrade();
		Magen_Hub_API::init();
		Magen_Hub_Admin::init();
		Magen_Hub_Storage::init();
		Magen_Hub_NGS::init();
		Magen_Hub_Console::init();
		Magen_Hub_Clients::init();
		Magen_Hub_Analyzers::init();
		Magen_Hub_Mirror::init();
		Magen_Hub_Cases::init();
		Magen_Hub_Docs::init();
		Magen_Hub_MktFit::init();
		Magen_Security::init( array(
			'staff_caps' => array( 'manage_options', self::CAP, 'edit_posts' ),
			'log'        => function ( $action, $detail ) { Magen_Hub_DB::audit( $action, 0, $detail ); },
			'url'        => MAGEN_HUB_URL,
			'name'       => 'MAGEN Hub',
			'hidden'     => (bool) apply_filters( 'magen_hub_hidden_site', true ),
		) );
		Magen_Brand::init( MAGEN_HUB_URL, (bool) apply_filters( 'magen_hub_hidden_site', true ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
	}

	public static function activate() {
		Magen_Hub_DB::install();
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( self::CAP );
		}
		if ( ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, 'Operador MAGEN', array( 'read' => true, self::CAP => true ) );
		}
		$s = self::settings();
		if ( empty( $s['shared_secret'] ) ) {
			$s['shared_secret'] = self::new_secret();
		}
		if ( empty( $s['private_dir'] ) ) {
			$s['private_dir'] = Magen_Hub_Storage::default_private_dir();
		}
		if ( empty( $s['analyzer_url'] ) ) {
			$s['analyzer_url'] = Magen_Hub_NGS::detect_analyzer_url();
		}
		update_option( 'magen_hub_settings', $s );
		Magen_Hub_Storage::prepare_dir( $s['private_dir'] );
		self::schedule();
	}

	public static function deactivate() {
		foreach ( array( 'magen_hub_outbox', 'magen_hub_pull', 'magen_hub_cleanup' ) as $h ) {
			wp_clear_scheduled_hook( $h );
		}
	}

	public static function new_secret() {
		return wp_generate_password( 48, false, false );
	}

	public static function cron_schedules( $s ) {
		$s['magen_5min'] = array( 'interval' => 300, 'display' => 'Cada 5 minutos (MAGEN)' );
		return $s;
	}

	public static function schedule() {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		if ( ! wp_next_scheduled( 'magen_hub_outbox' ) ) {
			wp_schedule_event( time() + 60, 'magen_5min', 'magen_hub_outbox' );
		}
		if ( ! wp_next_scheduled( 'magen_hub_pull' ) ) {
			wp_schedule_event( time() + 90, 'magen_5min', 'magen_hub_pull' );
		}
		if ( ! wp_next_scheduled( 'magen_hub_cleanup' ) ) {
			wp_schedule_event( time() + 3600, 'daily', 'magen_hub_cleanup' );
		}
	}

	public static function defaults() {
		return array(
			'portal_url'    => '',
			'shared_secret' => '',
			'allowed_ips'   => '',
			'private_dir'   => '',
			'notify_email'  => get_option( 'admin_email' ),
			'analyzer_url'  => '',
			'delete_days'   => 30,
			'console_slug'  => 'hub',
			'analyzers_slug' => 'analizadores',
			'mktfit_slug'    => 'mkt-fit',
			'cario_url'     => '',
			'mirror_secret' => '',
			'mirror_ips'    => '',
			'methods'       => array(
				array( 'key' => 'pago_movil', 'label' => 'Pago Móvil', 'details' => "Banco: \nTeléfono: \nCédula/RIF: \nNombre: ", 'active' => 1 ),
				array( 'key' => 'transferencia', 'label' => 'Transferencia bancaria', 'details' => "Banco: \nCuenta: \nTitular: \nCédula/RIF: ", 'active' => 1 ),
				array( 'key' => 'zelle', 'label' => 'Zelle', 'details' => "Correo Zelle: \nTitular: ", 'active' => 1 ),
				array( 'key' => 'binance', 'label' => 'Binance Pay (USDT)', 'details' => "Binance Pay ID: \nCorreo: ", 'active' => 1 ),
			),
			'studies'       => array(
				array( 'key' => 'ngs_somatico', 'label' => 'Interpretación de informe NGS somático (oncología)', 'price' => '', 'currency' => 'USD', 'description' => 'Informe PDF o VCF de un panel tumoral.' ),
				array( 'key' => 'germinal', 'label' => 'Interpretación de panel germinal (cáncer hereditario)', 'price' => '', 'currency' => 'USD', 'description' => '' ),
				array( 'key' => 'exoma', 'label' => 'Exoma o genoma (VCF/FASTQ)', 'price' => '', 'currency' => 'USD', 'description' => 'Archivos VCF o FASTQ del laboratorio.' ),
			),
		);
	}

	public static function settings() {
		$s = get_option( 'magen_hub_settings', array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
	}

	public static function setting( $key ) {
		$s = self::settings();
		return isset( $s[ $key ] ) ? $s[ $key ] : null;
	}

	public static function statuses() {
		return array(
			'pago_verificacion' => 'Pago en verificación',
			'pago_rechazado'    => 'Pago no verificado',
			'en_analisis'       => 'En análisis',
			'listo'             => 'Listo',
			'cancelado'         => 'Cancelado',
		);
	}

	public static function status_label( $k ) {
		$s = self::statuses();
		return isset( $s[ $k ] ) ? $s[ $k ] : $k;
	}

	public static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	public static function can() {
		return current_user_can( self::CAP ) || current_user_can( 'manage_options' );
	}

	/** Capability needed to approve or reject payments (MAGEN Admin moves this to its payments role). */
	public static function payment_cap() {
		return apply_filters( 'magen_hub_payment_cap', self::CAP );
	}

	/** True when MAGEN Admin handles payments and clients: the hub console then shows only paid cases (hub operativo). */
	public static function operational_only() {
		return (bool) apply_filters( 'magen_hub_operational_only', ! empty( self::setting( 'operational_only' ) ) );
	}

	/** Public config for the portal: active payment methods and study types with prices. */
	public static function public_config() {
		$s       = self::settings();
		$methods = array();
		foreach ( (array) $s['methods'] as $m ) {
			if ( ! empty( $m['active'] ) && ! empty( $m['key'] ) ) {
				$methods[] = array( 'key' => $m['key'], 'label' => $m['label'], 'details' => $m['details'] );
			}
		}
		$studies = array();
		foreach ( (array) $s['studies'] as $st ) {
			if ( ! empty( $st['key'] ) ) {
				$studies[] = array( 'key' => $st['key'], 'label' => $st['label'], 'price' => $st['price'], 'currency' => $st['currency'], 'description' => $st['description'] );
			}
		}
		return array( 'methods' => $methods, 'studies' => $studies );
	}
}

add_action( 'plugins_loaded', array( 'Magen_Hub', 'init' ) );
add_action( 'init', array( 'Magen_Hub', 'schedule' ), 20 );
