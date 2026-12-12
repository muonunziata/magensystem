<?php
/**
 * Plugin Name: MAGEN Admin
 * Description: Hub administrativo de MAGEN, en el mismo sitio que MAGEN Portal (donde se registran los clientes): aprueba registros, gestiona cuentas, concilia pagos, lleva la contabilidad (ingresos, gastos, tasa Bs/USD, cierre mensual) y RRHH. Cada área entra a su panel con su propio rol. El sitio de MAGEN Hub queda como hub operativo y solo recibe casos ya pagados.
 * Version: 1.0.1
 * Author: MAGEN
 * License: GPL-2.0-or-later
 * Text Domain: magen-admin
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MAGEN_ADMIN_VERSION', '1.0.1' );
define( 'MAGEN_ADMIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAGEN_ADMIN_URL', plugin_dir_url( __FILE__ ) );

require_once MAGEN_ADMIN_DIR . 'includes/class-ma-roles.php';
require_once MAGEN_ADMIN_DIR . 'includes/class-ma-db.php';
require_once MAGEN_ADMIN_DIR . 'includes/class-ma-actions.php';
require_once MAGEN_ADMIN_DIR . 'includes/class-ma-panel.php';

register_activation_hook( __FILE__, array( 'Magen_Admin', 'activate' ) );

/**
 * Bootstrap. Needs MAGEN Portal on the same site (clients, requests and receipts live there).
 */
class Magen_Admin {

	public static function init() {
		if ( ! class_exists( 'Magen_Portal' ) || ! method_exists( 'Magen_Portal_API', 'approve_payment' ) ) {
			add_action( 'admin_notices', function () {
				echo '<div class="notice notice-error"><p><strong>MAGEN Admin</strong> necesita MAGEN Portal 1.5.0 o posterior activo en este mismo sitio.</p></div>';
			} );
			return;
		}
		Magen_Admin_Roles::maybe_install();
		Magen_Admin_DB::maybe_upgrade();
		// Payments are reviewed here; the hub only receives paid cases.
		add_filter( 'magen_portal_admin_mode', '__return_true' );
		add_filter( 'magen_portal_approve_accounts', function () {
			return ! empty( Magen_Admin::setting( 'approve_accounts' ) );
		} );
		add_filter( 'magen_portal_staff_can_download', function ( $ok, $kind ) {
			return $ok || ( 'receipt' === $kind && ( current_user_can( 'magen_adm_pagos' ) || current_user_can( 'magen_adm_contabilidad' ) ) );
		}, 10, 2 );
		add_action( 'magen_portal_payment_approved', array( 'Magen_Admin_DB', 'income_from_payment' ) );
		add_action( 'magen_portal_payment_submitted', array( __CLASS__, 'notify_payment' ), 10, 2 );
		add_action( 'magen_portal_registered', array( __CLASS__, 'notify_registration' ) );
		Magen_Admin_Actions::init();
		Magen_Admin_Panel::init();
	}

	public static function activate() {
		Magen_Admin_Roles::install();
		Magen_Admin_DB::install();
	}

	public static function defaults() {
		return array(
			'slug'             => 'administracion',
			'approve_accounts' => 1,
			'notify_email'     => get_option( 'admin_email' ),
			'income_cats'      => "Servicios de interpretación\nConsultoría\nOtros ingresos",
			'expense_cats'     => "Hosting y software\nPublicidad\nNómina\nServicios profesionales\nImpuestos\nComisiones bancarias\nOficina\nOtros gastos",
		);
	}

	public static function settings() {
		$s = get_option( 'magen_admin_settings', array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
	}

	public static function setting( $k ) {
		$s = self::settings();
		return isset( $s[ $k ] ) ? $s[ $k ] : null;
	}

	public static function cats( $type ) {
		$raw = (string) self::setting( 'ingreso' === $type ? 'income_cats' : 'expense_cats' );
		return array_values( array_filter( array_map( 'trim', explode( "\n", $raw ) ) ) );
	}

	/** Can the current user open an area? RRHH, team and settings: WordPress administrators only. */
	public static function can( $area ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		$map = array(
			'resumen'      => array( 'magen_adm_access' ),
			'clientes'     => array( 'magen_adm_clientes', 'magen_adm_pagos' ),
			'cliente'      => array( 'magen_adm_clientes', 'magen_adm_pagos' ),
			'pagos'        => array( 'magen_adm_pagos', 'magen_adm_contabilidad' ),
			'contabilidad' => array( 'magen_adm_contabilidad' ),
		);
		foreach ( $map[ $area ] ?? array() as $cap ) {
			if ( current_user_can( $cap ) ) {
				return true;
			}
		}
		return false;
	}

	private static function mail_staff( $subject, $lines, $view ) {
		$to = array_filter( array_map( 'trim', explode( ',', (string) self::setting( 'notify_email' ) ) ), 'is_email' );
		if ( ! $to ) {
			return;
		}
		$li = '';
		foreach ( $lines as $k => $v ) {
			$li .= '<li><strong>' . esc_html( $k ) . ':</strong> ' . esc_html( $v ) . '</li>';
		}
		wp_mail( $to, '[MAGEN Admin] ' . $subject, '<ul>' . $li . '</ul><p><a href="' . esc_url( Magen_Admin_Panel::url( array( 'v' => $view ) ) ) . '">Abrir MAGEN Admin</a></p>', array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	public static function notify_payment( $r, $type ) {
		$u = get_userdata( (int) $r['user_id'] );
		self::mail_staff( ( 'created' === $type ? 'Pago por conciliar en ' : 'Nuevo comprobante en ' ) . $r['code'], array(
			'Cliente'    => $u ? $u->display_name : '',
			'Método'     => $r['payment']['method_label'] ?? '',
			'Referencia' => $r['payment']['reference'] ?? '',
			'Monto'      => $r['payment']['amount'] ?? '',
		), 'pagos' );
	}

	public static function notify_registration( $user_id ) {
		if ( ! self::setting( 'approve_accounts' ) ) {
			return;
		}
		$u = get_userdata( $user_id );
		self::mail_staff( 'Registro por aprobar', array( 'Cliente' => $u ? $u->display_name : '', 'Correo' => $u ? $u->user_email : '' ), 'clientes' );
	}
}

add_action( 'plugins_loaded', array( 'Magen_Admin', 'init' ), 20 );
