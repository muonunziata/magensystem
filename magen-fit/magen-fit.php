<?php
/**
 * Plugin Name: MAGEN Fit
 * Description: Programa de control de la obesidad de Magen Fold, en el sitio de MAGEN Portal y MAGEN Admin. El paciente se inscribe desde «Mi MAGEN Fit» (el pago se concilia en MAGEN Admin), su caso pasa al hub independiente de MAGEN Fit, donde el equipo carga el Informe FIT y valida el plan mensual, y el paciente vive su plan con dashboard, registro diario, retos, niveles, insignias y audios guiados. Incluye el botón «MAGEN FIT» para la portada.
 * Version: 1.3.0
 * Author: MAGEN
 * License: GPL-2.0-or-later
 * Text Domain: magen-fit
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MAGEN_FIT_VERSION', '1.3.0' );
define( 'MAGEN_FIT_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAGEN_FIT_URL', plugin_dir_url( __FILE__ ) );

// Shared with MAGEN Fit Hub (identical files). Guarded in case both plugins run on the same site.
foreach ( array( 'core' => 'Magen_Fit_Core', 'schema' => 'Magen_Fit_Schema', 'engine' => 'Magen_Fit_Engine', 'mind' => 'Magen_Fit_Mind', 'game' => 'Magen_Fit_Game', 'ui' => 'Magen_Fit_UI', 'print' => 'Magen_Fit_Print', 'demo-data' => 'Magen_Fit_Demo_Data' ) as $mf_file => $mf_class ) {
	if ( ! class_exists( $mf_class ) ) {
		require_once MAGEN_FIT_DIR . 'includes/shared/class-mf-' . $mf_file . '.php';
	}
}
unset( $mf_file, $mf_class );
require_once MAGEN_FIT_DIR . 'includes/class-mf-store.php';
require_once MAGEN_FIT_DIR . 'includes/class-mf-api.php';
require_once MAGEN_FIT_DIR . 'includes/class-mf-bridge.php';
require_once MAGEN_FIT_DIR . 'includes/class-mf-patient.php';
require_once MAGEN_FIT_DIR . 'includes/class-mf-cta.php';
require_once MAGEN_FIT_DIR . 'includes/class-mf-settings.php';

register_activation_hook( __FILE__, array( 'Magen_Fit', 'activate' ) );

/**
 * Bootstrap and settings of the patient side.
 */
class Magen_Fit {

	public static function init() {
		if ( get_option( 'magen_fit_db' ) !== MAGEN_FIT_VERSION ) {
			self::activate();
		}
		Magen_Fit_API::init();
		// If the site runs the security layer in hidden mode, keep the signed Fit API reachable.
		add_filter( 'magen_security_public_rest', function ( $p ) {
			$p[] = '/magen-fit/';
			return $p;
		} );
		Magen_Fit_Bridge::init();
		Magen_Fit_Patient::init();
		Magen_Fit_CTA::init();
		Magen_Fit_Settings::init();
		add_filter( 'cron_schedules', function ( $s ) {
			$s['magen_fit_5min'] = array( 'interval' => 300, 'display' => 'MAGEN Fit cada 5 minutos' );
			return $s;
		} );
		add_action( 'magen_fit_outbox', array( 'Magen_Fit_API', 'process' ) );
		add_action( 'init', function () {
			if ( ! wp_next_scheduled( 'magen_fit_outbox' ) ) {
				wp_schedule_event( time() + 60, 'magen_fit_5min', 'magen_fit_outbox' );
			}
		} );
		add_filter( 'magen_brand_home_tiles', function ( $tiles ) {
			if ( current_user_can( 'manage_options' ) ) {
				$tiles[] = array( admin_url( 'options-general.php?page=magen-fit' ), 'heart', 'MAGEN Fit', 'Conexión con el hub de MAGEN Fit, botón de portada y demo.', false );
			}
			return $tiles;
		} );
	}

	public static function activate() {
		Magen_Fit_Store::install();
		update_option( 'magen_fit_db', MAGEN_FIT_VERSION );
	}

	public static function defaults() {
		return array(
			'hub_url'     => '',
			'secret'      => '',
			'slug'        => 'mi-fit',
			'study_label' => 'MAGEN Fit · programa mensual de control de la obesidad',
			'price'       => '',
			'currency'    => 'USD',
			'cta_on'      => 1,
			'demo_public' => 1,
			'cta_title'   => 'MAGEN FIT',
			'cta_text'    => 'Control de la obesidad con medicina de precisión: tu genética, tu laboratorio y tu mente en un plan mensual con endocrinólogo, nutricionista, psicólogo y entrenador.',
			'cta_button'  => 'Quiero empezar',
		);
	}

	public static function settings() {
		$s = get_option( 'magen_fit_settings', array() );
		$s = wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
		if ( class_exists( 'Magen_Fit_Hub' ) ) {
			// MAGEN Fit Hub installed on this same site: no address or key to copy.
			$h = (array) get_option( 'magen_fit_hub_settings', array() );
			if ( '' === $s['hub_url'] ) {
				$s['hub_url'] = home_url( '/' );
			}
			if ( '' === $s['secret'] && ! empty( $h['secret'] ) ) {
				$s['secret'] = $h['secret'];
			}
		}
		return $s;
	}

	public static function setting( $k ) {
		return self::settings()[ $k ] ?? '';
	}

	public static function url( $args = array() ) {
		$slug = sanitize_title( (string) self::setting( 'slug' ) );
		$base = home_url( '/' . ( $slug ? $slug : 'mi-fit' ) . '/' );
		return $args ? add_query_arg( $args, $base ) : $base;
	}

	public static function logo() {
		return MAGEN_FIT_URL . 'assets/brand/magen-fold-mark.webp';
	}

	public static function head_icons() {
		if ( class_exists( 'Magen_Brand' ) && method_exists( 'Magen_Brand', 'panel_icons' ) ) {
			Magen_Brand::panel_icons();
			return;
		}
		echo '<link rel="icon" href="' . esc_url( MAGEN_FIT_URL . 'assets/brand/magen-icon-32.png' ) . '" sizes="32x32">' . "\n";
	}

	/** MAGEN Portal 1.7.0+ lends its accounts, legal acceptance and payment form. */
	public static function portal_ready() {
		return class_exists( 'Magen_Portal' ) && class_exists( 'Magen_Portal_DB' ) && method_exists( 'Magen_Portal_Front', 'payment_fields' );
	}
}

add_action( 'plugins_loaded', array( 'Magen_Fit', 'init' ), 25 );
