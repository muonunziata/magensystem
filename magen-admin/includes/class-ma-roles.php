<?php
/**
 * One role per area. The WordPress administrator creates the team users and gives each one a role;
 * RRHH, the team and the settings are only for administrators.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Admin_Roles {

	const VERSION = '1';

	/** role => array( name, caps, description ). */
	public static function roles() {
		return array(
			'magen_atencion'   => array( 'MAGEN · Clientes', array( 'magen_adm_clientes' ), 'Aprueba o rechaza registros, suspende y reactiva clientes.' ),
			'magen_pagos'      => array( 'MAGEN · Pagos', array( 'magen_adm_pagos' ), 'Concilia los pagos (aprobar o marcar no verificado) y ve los clientes.' ),
			'magen_contable'   => array( 'MAGEN · Contabilidad', array( 'magen_adm_contabilidad' ), 'Ingresos, gastos, tasa Bs/USD, cierre mensual y exportación; ve los pagos.' ),
			'magen_publicidad' => array( 'MAGEN · Publicidad', array( 'magen_adm_publicidad' ), 'Campañas y origen de los clientes (módulo en preparación).' ),
		);
	}

	public static function caps() {
		return array( 'magen_adm_access', 'magen_adm_clientes', 'magen_adm_pagos', 'magen_adm_contabilidad', 'magen_adm_publicidad' );
	}

	public static function install() {
		foreach ( self::roles() as $key => $r ) {
			$caps = array( 'read' => true );
			foreach ( $r[1] as $c ) {
				$caps[ $c ] = true;
			}
			$caps['magen_adm_access'] = true;
			remove_role( $key );
			add_role( $key, $r[0], $caps );
		}
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::caps() as $c ) {
				$admin->add_cap( $c );
			}
		}
		update_option( 'magen_admin_roles', self::VERSION );
	}

	public static function maybe_install() {
		if ( get_option( 'magen_admin_roles' ) !== self::VERSION ) {
			self::install();
		}
	}

	/** Users that hold a MAGEN team role. */
	public static function team() {
		return get_users( array( 'role__in' => array_keys( self::roles() ), 'orderby' => 'display_name' ) );
	}

	public static function role_of( $user ) {
		foreach ( (array) $user->roles as $r ) {
			if ( isset( self::roles()[ $r ] ) ) {
				return $r;
			}
		}
		return '';
	}
}
