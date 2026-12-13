<?php
/**
 * Plugin Name: MAGEN Fit Hub
 * Description: Hub operativo de MAGEN Fit, independiente del hub NGS y con su misma metodología: recibe por API firmada a los pacientes cuyo pago se aprobó en MAGEN Admin, el equipo (endocrinología, nutrición, psicología y entrenamiento) carga el Informe FIT, genera el plan mensual, cada especialista valida su parte y el plan llega firmado al perfil del paciente. Incluye Informe FIT, plan y metodología en PDF, seguimiento de registros diarios y paciente demo.
 * Version: 1.5.0
 * Author: MAGEN
 * License: GPL-2.0-or-later
 * Text Domain: magen-fit-hub
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MAGEN_FIT_HUB_VERSION', '1.5.0' );
define( 'MAGEN_FIT_HUB_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAGEN_FIT_HUB_URL', plugin_dir_url( __FILE__ ) );

// Shared with MAGEN Fit (identical files). Guarded in case both plugins run on the same site.
foreach ( array( 'core' => 'Magen_Fit_Core', 'schema' => 'Magen_Fit_Schema', 'engine' => 'Magen_Fit_Engine', 'mind' => 'Magen_Fit_Mind', 'game' => 'Magen_Fit_Game', 'ui' => 'Magen_Fit_UI', 'print' => 'Magen_Fit_Print', 'demo-data' => 'Magen_Fit_Demo_Data' ) as $mfh_file => $mfh_class ) {
	if ( ! class_exists( $mfh_class ) ) {
		require_once MAGEN_FIT_HUB_DIR . 'includes/shared/class-mf-' . $mfh_file . '.php';
	}
}
// Same security and brand layer as MAGEN Portal and MAGEN Hub (identical files).
if ( ! class_exists( 'Magen_Security' ) ) {
	require_once MAGEN_FIT_HUB_DIR . 'includes/class-magen-security.php';
}
if ( ! class_exists( 'Magen_Brand' ) ) {
	require_once MAGEN_FIT_HUB_DIR . 'includes/class-magen-brand.php';
}
unset( $mfh_file, $mfh_class );
require_once MAGEN_FIT_HUB_DIR . 'includes/class-mfh-db.php';
require_once MAGEN_FIT_HUB_DIR . 'includes/class-mfh-api.php';
require_once MAGEN_FIT_HUB_DIR . 'includes/class-mfh-console.php';
require_once MAGEN_FIT_HUB_DIR . 'includes/class-mfh-orders.php';
require_once MAGEN_FIT_HUB_DIR . 'includes/class-mfh-reader.php';

register_activation_hook( __FILE__, array( 'Magen_Fit_Hub', 'activate' ) );

/**
 * Bootstrap, roles and settings.
 */
class Magen_Fit_Hub {

	const CAP = 'magen_fit_staff';

	/** Team roles: each validates its own part of the plan. The coordinator manages patients but signs nothing. */
	public static function roles() {
		return array(
			'magen_fit_coordinador' => array( 'Coordinación (MAGEN Fit)', array() ),
			'magen_fit_endocrino'   => array( 'Endocrinología (MAGEN Fit)', array( 'magen_fit_sign_medicina' ) ),
			'magen_fit_nutricion'   => array( 'Nutrición (MAGEN Fit)', array( 'magen_fit_sign_nutricion' ) ),
			'magen_fit_psicologia'  => array( 'Psicología y PNL (MAGEN Fit)', array( 'magen_fit_sign_mente' ) ),
			'magen_fit_entrenador'  => array( 'Entrenamiento (MAGEN Fit)', array( 'magen_fit_sign_ejercicio' ) ),
		);
	}

	/** Security and brand layer (shared files). Merges with MAGEN Hub's when both run on the hidden site. */
	public static function security( $hidden ) {
		Magen_Security::init( array(
			'staff_caps' => array( 'manage_options', self::CAP, 'edit_posts' ),
			'log'        => function ( $action, $detail ) { Magen_Fit_Hub_DB::audit( $action, 0, $detail ); },
			'url'        => MAGEN_FIT_HUB_URL,
			'name'       => 'MAGEN Fit Hub',
			'hidden'     => $hidden,
		) );
		Magen_Brand::init( MAGEN_FIT_HUB_URL, $hidden );
	}

	public static function init() {
		Magen_Fit_Hub_DB::maybe_upgrade();
		if ( get_option( 'magen_fit_hub_roles' ) !== MAGEN_FIT_HUB_VERSION ) {
			self::install_roles();
		}
		Magen_Fit_Hub_API::init();
		Magen_Fit_Hub_Console::init();
		add_action( 'init', array( __CLASS__, 'seed_demo' ), 30 );
		// On the same site as MAGEN Portal / Admin the site stays public and the portal already runs the security layer.
		$shared = class_exists( 'Magen_Portal' ) || class_exists( 'Magen_Fit' );
		$hidden = (bool) apply_filters( 'magen_fit_hub_hidden_site', ! $shared );
		// The hidden site closes the REST API; the signed Fit routes stay reachable.
		add_filter( 'magen_security_public_rest', function ( $p ) {
			$p[] = '/magen-fit-hub/';
			return $p;
		} );
		if ( ! class_exists( 'Magen_Portal' ) ) {
			// Next to the NGS hub (same hidden site) MAGEN Hub runs the layer first; this call only adds the Fit staff.
			if ( class_exists( 'Magen_Hub' ) ) {
				add_action( 'plugins_loaded', function () {
					Magen_Fit_Hub::security( true );
				}, 20 );
			} else {
				self::security( $hidden );
			}
		}
		add_filter( 'cron_schedules', function ( $s ) {
			$s['magen_fit_5min'] = array( 'interval' => 300, 'display' => 'MAGEN Fit cada 5 minutos' );
			return $s;
		} );
		add_action( 'magen_fit_hub_outbox', array( 'Magen_Fit_Hub_API', 'process' ) );
		add_action( 'init', function () {
			if ( ! wp_next_scheduled( 'magen_fit_hub_outbox' ) ) {
				wp_schedule_event( time() + 60, 'magen_fit_5min', 'magen_fit_hub_outbox' );
			}
		} );
		add_filter( 'magen_brand_home_tiles', function ( $tiles ) {
			if ( current_user_can( self::CAP ) ) {
				array_unshift( $tiles, array( Magen_Fit_Hub_Console::url(), 'heart', 'MAGEN Fit Hub', 'Pacientes, Informe FIT y planes mensuales.', true ) );
			}
			return $tiles;
		} );
	}

	public static function activate() {
		Magen_Fit_Hub_DB::install();
		self::install_roles();
		$s = (array) get_option( 'magen_fit_hub_settings', array() );
		if ( empty( $s['secret'] ) ) {
			$s['secret'] = bin2hex( random_bytes( 24 ) );
			update_option( 'magen_fit_hub_settings', $s );
		}
		self::seed_demo();
	}

	/**
	 * The demo patients (fictitious: one with four studies, one without genetics, both with a published plan) are there from the start. Runs once:
	 * on activation and also on the first load after an update, because replacing an active plugin skips activation.
	 */
	public static function seed_demo() {
		// '2' = both demos seeded (1.5.0 adds MF-FIT-0002, without genetic study, to sites seeded before).
		if ( '2' === get_option( 'magen_fit_hub_demo_seeded' ) ) {
			return;
		}
		update_option( 'magen_fit_hub_demo_seeded', '2', false );
		foreach ( array( 1, 2 ) as $n ) {
			if ( ! Magen_Fit_Hub_DB::patients( '', Magen_Fit_Demo_Data::code( $n ) ) ) {
				Magen_Fit_Hub_Console::create_demo( $n );
			}
		}
	}

	public static function install_roles() {
		foreach ( self::roles() as $role => $r ) {
			remove_role( $role );
			$caps = array( 'read' => true, self::CAP => true );
			foreach ( $r[1] as $c ) {
				$caps[ $c ] = true;
			}
			add_role( $role, $r[0], $caps );
		}
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( self::CAP );
			foreach ( Magen_Fit_Core::sections() as $s ) {
				$admin->add_cap( $s[2] );
			}
		}
		update_option( 'magen_fit_hub_roles', MAGEN_FIT_HUB_VERSION );
	}

	public static function defaults() {
		return array(
			'portal_url'   => '',
			'secret'       => '',
			'slug'         => 'fit-hub',
			'notify_email' => get_option( 'admin_email' ),
		);
	}

	public static function settings() {
		$s = get_option( 'magen_fit_hub_settings', array() );
		$s = wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
		if ( class_exists( 'Magen_Fit' ) && '' === $s['portal_url'] ) {
			$s['portal_url'] = home_url( '/' ); // MAGEN Fit on this same site.
		}
		return $s;
	}

	public static function setting( $k ) {
		return self::settings()[ $k ] ?? '';
	}

	public static function logo() {
		return MAGEN_FIT_HUB_URL . 'assets/brand/magen-fold-mark.webp';
	}

	public static function notify( $subject, $text, $args ) {
		$to = array_filter( array_map( 'trim', explode( ',', (string) self::setting( 'notify_email' ) ) ), 'is_email' );
		if ( $to ) {
			wp_mail( $to, '[MAGEN Fit] ' . $subject, '<p>' . esc_html( $text ) . '</p><p><a href="' . esc_url( Magen_Fit_Hub_Console::url( $args ) ) . '">Abrir MAGEN Fit Hub</a></p>', array( 'Content-Type: text/html; charset=UTF-8' ) );
		}
	}
}

add_action( 'plugins_loaded', array( 'Magen_Fit_Hub', 'init' ), 22 );
