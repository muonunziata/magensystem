<?php
/**
 * Plans and their limits. Editable in MAGEN Cloud → Planes; the defaults are only a starting point.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Plans {

	const OPTION = 'magen_cloud_plans';

	/** Products a plan can include. */
	public static function products() {
		return array(
			'ngs'       => 'Analizador NGS (variantes y estructura 3D)',
			'mlpa'      => 'MLPA / CNV',
			'cariotipo' => 'Analizador de cariotipo',
			'fit'       => 'MAGEN Fit',
		);
	}

	public static function defaults() {
		return array(
			'prueba'      => array( 'name' => 'Prueba', 'month' => 0, 'year' => 0, 'trial_days' => 14, 'cases' => 3, 'analyses' => 3, 'users' => 2, 'concurrent' => 1, 'file_mb' => 50, 'api_rpm' => 0, 'api' => 0, 'connector' => 0, 'domains' => 0, 'products' => array( 'ngs', 'mlpa' ), 'extra_case' => 0, 'public' => 0 ),
			'laboratorio' => array( 'name' => 'Laboratorio', 'month' => 149, 'year' => 1490, 'trial_days' => 0, 'cases' => 40, 'analyses' => 40, 'users' => 5, 'concurrent' => 2, 'file_mb' => 200, 'api_rpm' => 60, 'api' => 0, 'connector' => 1, 'domains' => 1, 'products' => array( 'ngs', 'mlpa' ), 'extra_case' => 6, 'public' => 1 ),
			'clinica'     => array( 'name' => 'Clínica', 'month' => 399, 'year' => 3990, 'trial_days' => 0, 'cases' => 150, 'analyses' => 150, 'users' => 15, 'concurrent' => 4, 'file_mb' => 500, 'api_rpm' => 120, 'api' => 1, 'connector' => 1, 'domains' => 3, 'products' => array( 'ngs', 'mlpa', 'cariotipo', 'fit' ), 'extra_case' => 4, 'public' => 1 ),
			'empresa'     => array( 'name' => 'Empresa', 'month' => 999, 'year' => 9990, 'trial_days' => 0, 'cases' => 600, 'analyses' => 600, 'users' => 50, 'concurrent' => 10, 'file_mb' => 2048, 'api_rpm' => 600, 'api' => 1, 'connector' => 1, 'domains' => 10, 'products' => array( 'ngs', 'mlpa', 'cariotipo', 'fit' ), 'extra_case' => 3, 'public' => 1 ),
		);
	}

	public static function all() {
		$p = get_option( self::OPTION, array() );
		return is_array( $p ) && $p ? $p : self::defaults();
	}

	public static function get( $key ) {
		$all = self::all();
		if ( ! isset( $all[ $key ] ) ) {
			return null;
		}
		$d = self::defaults();
		return wp_parse_args( $all[ $key ], isset( $d[ $key ] ) ? $d[ $key ] : $d['laboratorio'] ) + array( 'key' => $key );
	}

	public static function public_plans() {
		return array_filter( self::all(), function ( $p ) {
			return ! empty( $p['public'] );
		} );
	}

	public static function price( $plan, $interval ) {
		$p = self::get( $plan );
		if ( ! $p ) {
			return 0.0;
		}
		return (float) ( 'year' === $interval ? $p['year'] : $p['month'] );
	}

	public static function save( $plans ) {
		update_option( self::OPTION, $plans, false );
	}

	/** Limit of a tenant (its plan), 0 = not included. */
	public static function limit( $tenant, $field ) {
		$p = self::get( $tenant['plan'] );
		return $p && isset( $p[ $field ] ) ? $p[ $field ] : 0;
	}
}
