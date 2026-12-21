<?php
/**
 * Public REST API (namespace magen-cloud/v1). Works with or without pretty permalinks
 * (?rest_route=/magen-cloud/v1/...).
 *
 *   GET  /plans                    Public price list (for the public website).
 *   GET  /me                       Account, plan, usage.                         Key: API or licence.
 *   GET  /cases                    Last cases.                                   Key: API or licence.
 *   POST /cases                    New case (multipart: files[], product, reference, notes).
 *   GET  /cases/{id}               One case.
 *   GET  /cases/{id}/report        Final PDF.
 *   GET  /license                  Licence check for the connector plugin.
 *   POST /webhook/{gateway}        Payment notifications (signed by each provider).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_API {

	const NS = 'magen-cloud/v1';

	/** @var array|null Authenticated key + tenant of the current request. */
	private static $ctx = null;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route( self::NS, '/plans', array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'callback'            => array( __CLASS__, 'plans' ),
		) );
		$auth = array( __CLASS__, 'auth' );
		register_rest_route( self::NS, '/me', array(
			'methods'             => 'GET',
			'permission_callback' => $auth,
			'callback'            => array( __CLASS__, 'me' ),
		) );
		register_rest_route( self::NS, '/license', array(
			'methods'             => 'GET',
			'permission_callback' => $auth,
			'callback'            => array( __CLASS__, 'me' ),
		) );
		register_rest_route( self::NS, '/cases', array(
			array(
				'methods'             => 'GET',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'list_cases' ),
			),
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'create_case' ),
			),
		) );
		register_rest_route( self::NS, '/cases/(?P<id>[a-z0-9]{32})', array(
			'methods'             => 'GET',
			'permission_callback' => $auth,
			'callback'            => array( __CLASS__, 'get_case' ),
		) );
		register_rest_route( self::NS, '/cases/(?P<id>[a-z0-9]{32})/report', array(
			'methods'             => 'GET',
			'permission_callback' => $auth,
			'callback'            => array( __CLASS__, 'report' ),
		) );
		register_rest_route( self::NS, '/webhook/(?P<gw>[a-z0-9_]+)', array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true', // Each gateway checks the provider's signature.
			'callback'            => array( __CLASS__, 'webhook' ),
		) );
	}

	public static function auth( WP_REST_Request $req ) {
		$ctx = Magen_Cloud_Keys::authenticate( $req );
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}
		self::$ctx = $ctx;
		return true;
	}

	public static function plans() {
		$out = array();
		foreach ( Magen_Cloud_Plans::public_plans() as $k => $p ) {
			$out[] = array(
				'key'        => $k,
				'name'       => $p['name'],
				'month'      => (float) $p['month'],
				'year'       => (float) $p['year'],
				'currency'   => 'USD',
				'cases'      => (int) $p['cases'],
				'users'      => (int) $p['users'],
				'concurrent' => (int) $p['concurrent'],
				'api'        => (bool) $p['api'],
				'connector'  => (bool) $p['connector'],
				'products'   => array_values( (array) $p['products'] ),
				'extra_case' => (float) $p['extra_case'],
			);
		}
		return $out;
	}

	public static function me() {
		$t    = self::$ctx['tenant'];
		$k    = self::$ctx['key'];
		$plan = Magen_Cloud_Plans::get( $t['plan'] );
		return array(
			'valid'       => Magen_Cloud_Tenants::can_use( $t ),
			'message'     => Magen_Cloud_Tenants::why_blocked( $t ),
			'account'     => array( 'code' => $t['code'], 'name' => $t['name'], 'logo' => $t['logo_url'] ),
			'plan'        => array( 'key' => $t['plan'], 'name' => $plan ? $plan['name'] : $t['plan'], 'products' => $plan ? array_values( (array) $plan['products'] ) : array(), 'file_mb' => $plan ? (int) $plan['file_mb'] : 0 ),
			'status'      => $t['status'],
			'period_end'  => gmdate( 'c', (int) $t['period_end'] ),
			'cases_used'  => Magen_Cloud_DB::usage_get( (int) $t['id'], 'cases' ),
			'cases_left'  => Magen_Cloud_Tenants::cases_left( $t ),
			'key'         => array( 'kind' => $k['kind'], 'prefix' => $k['prefix'], 'domains' => array_values( (array) $k['domains'] ) ),
			'app_url'     => Magen_Cloud::app_url(),
		);
	}

	public static function list_cases( WP_REST_Request $req ) {
		$t    = self::$ctx['tenant'];
		$rows = Magen_Cloud_DB::for_tenant( 'jobs', (int) $t['id'], min( 200, max( 1, (int) $req->get_param( 'limit' ) ? (int) $req->get_param( 'limit' ) : 50 ) ), self::license_filter() );
		return array_map( array( 'Magen_Cloud_Jobs', 'public_view' ), $rows );
	}

	/** A licence sees only the cases sent from its own sites. */
	private static function license_filter() {
		$k = self::$ctx['key'];
		if ( 'license' !== $k['kind'] ) {
			return '';
		}
		global $wpdb;
		return $wpdb->prepare( 'AND source = %s', 'lic' . (int) $k['id'] );
	}

	private static function find( WP_REST_Request $req ) {
		$j = Magen_Cloud_Jobs::get_by_uid( (int) self::$ctx['tenant']['id'], (string) $req['id'] );
		if ( $j && 'license' === self::$ctx['key']['kind'] && 'lic' . (int) self::$ctx['key']['id'] !== $j['source'] ) {
			$j = null;
		}
		return $j ? $j : new WP_Error( 'mc_not_found', 'Caso no encontrado.', array( 'status' => 404 ) );
	}

	public static function create_case( WP_REST_Request $req ) {
		$t     = self::$ctx['tenant'];
		$k     = self::$ctx['key'];
		$files = array();
		foreach ( (array) $req->get_file_params() as $f ) {
			if ( isset( $f['name'] ) && is_array( $f['name'] ) ) {
				foreach ( $f['name'] as $i => $n ) {
					$files[] = array( 'name' => $n, 'tmp_name' => $f['tmp_name'][ $i ], 'size' => $f['size'][ $i ], 'error' => $f['error'][ $i ] );
				}
			} elseif ( isset( $f['name'] ) ) {
				$files[] = $f;
			}
		}
		$source = 'license' === $k['kind'] ? 'lic' . (int) $k['id'] : 'api';
		$j      = Magen_Cloud_Jobs::create( $t, (int) $k['created_by'], $source, (string) $req->get_param( 'product' ), $files, (string) $req->get_param( 'notes' ), (string) $req->get_param( 'reference' ) );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$res = rest_ensure_response( Magen_Cloud_Jobs::public_view( $j ) );
		$res->set_status( 201 );
		return $res;
	}

	public static function get_case( WP_REST_Request $req ) {
		$j = self::find( $req );
		return is_wp_error( $j ) ? $j : Magen_Cloud_Jobs::public_view( $j );
	}

	public static function report( WP_REST_Request $req ) {
		$j = self::find( $req );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$rep = Magen_Cloud_Jobs::report( $j );
		$abs = $rep && class_exists( 'Magen_Portal_Storage' ) ? Magen_Portal_Storage::abs( $rep['path'] ) : '';
		if ( ! $abs || ! is_file( $abs ) ) {
			return new WP_Error( 'mc_not_ready', 'El informe todavía no está listo.', array( 'status' => 409 ) );
		}
		Magen_Cloud_DB::audit( 'report_download', (int) self::$ctx['tenant']['id'], $j['uid'] . ' · ' . self::$ctx['key']['prefix'] );
		Magen_Portal_Storage::send_file( $abs, $rep['name'] ); // Streams the file and exits.
	}

	public static function webhook( WP_REST_Request $req ) {
		$gw = Magen_Cloud_Gateway::get( (string) $req['gw'] );
		if ( ! $gw || ! $gw->is_ready() ) {
			return new WP_Error( 'mc_gateway', 'Pasarela no activa.', array( 'status' => 404 ) );
		}
		$report = $gw->webhook( $req );
		if ( is_wp_error( $report ) ) {
			Magen_Cloud_DB::audit( 'webhook_rejected', 0, $gw->id() . ' · ' . $report->get_error_message() );
			$data = $report->get_error_data();
			if ( ! is_array( $data ) || empty( $data['status'] ) ) {
				$report->add_data( array( 'status' => 500 ) ); // Provider error: let it retry later.
			}
			return $report;
		}
		$result = Magen_Cloud_Gateway::settle( $gw, $report );
		if ( 'ignored' !== $result ) {
			Magen_Cloud_DB::audit( 'webhook_' . $result, 0, $gw->id() . ' · ' . ( is_array( $report ) ? $report['invoice_uid'] : '' ) );
		}
		return method_exists( $gw, 'ack' ) ? $gw->ack() : array( 'ok' => true, 'result' => $result );
	}
}
