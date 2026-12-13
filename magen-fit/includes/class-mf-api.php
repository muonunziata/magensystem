<?php
/**
 * Private API with MAGEN Fit Hub (HMAC-SHA256, same scheme as MAGEN Portal ↔ MAGEN Hub).
 * In:  POST /magen-fit/v1/event  (plan published, visit, message, account)
 * Out: /magen-fit-hub/v1/enroll and /magen-fit-hub/v1/checkin through a retrying outbox.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_API {

	public static function init() {
		add_action( 'rest_api_init', function () {
			register_rest_route( 'magen-fit/v1', '/event', array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'event' ),
				'permission_callback' => array( __CLASS__, 'auth' ),
			) );
			register_rest_route( 'magen-fit/v1', '/ping', array(
				'methods'             => 'GET',
				'callback'            => function () {
					return array( 'ok' => true, 'app' => 'MAGEN Fit', 'version' => MAGEN_FIT_VERSION );
				},
				'permission_callback' => array( __CLASS__, 'auth' ),
			) );
		} );
	}

	public static function auth( WP_REST_Request $req ) {
		return Magen_Fit_Core::verify( $req, (string) Magen_Fit::setting( 'secret' ) );
	}

	public static function event( WP_REST_Request $req ) {
		$p    = json_decode( (string) $req->get_body(), true );
		$type = sanitize_key( $p['type'] ?? '' );
		$uid  = sanitize_key( $p['uid'] ?? '' );
		$user = $uid ? Magen_Fit_Store::by_uid( $uid ) : 0;
		if ( ! $user ) {
			return new WP_Error( 'magen_fit_unknown', 'Paciente desconocido.', array( 'status' => 404 ) );
		}
		$rec = Magen_Fit_Store::get( $user );
		switch ( $type ) {
			case 'plan':
				if ( empty( $p['plan'] ) || ! is_array( $p['plan'] ) ) {
					return new WP_Error( 'magen_fit_plan', 'Plan vacío.', array( 'status' => 400 ) );
				}
				$first = empty( $rec['plan'] );
				$rec   = Magen_Fit_Store::patch( $user, array(
					'status'       => 'activo',
					'code'         => sanitize_text_field( $p['code'] ?? ( $rec['code'] ?? '' ) ),
					'month'        => (int) ( $p['month'] ?? 1 ),
					'plan_id'      => (int) ( $p['plan_id'] ?? 0 ),
					'plan'         => $p['plan'],
					'signs'        => (array) ( $p['signs'] ?? array() ),
					'published'    => time(),
					'start_weight' => isset( $p['start_weight'] ) ? (float) $p['start_weight'] : ( $rec['start_weight'] ?? null ),
					'labs'         => (array) ( $p['labs'] ?? array() ),
					'team'         => array_map( 'sanitize_text_field', (array) ( $p['team'] ?? array() ) ),
				) );
				self::apply_common( $user, $p );
				if ( $first ) {
					Magen_Fit_Bridge::plan_ready( $user, $rec );
				}
				break;
			case 'update':
				self::apply_common( $user, $p );
				break;
			case 'account':
				if ( 'delete' === ( $p['op'] ?? '' ) ) {
					Magen_Fit_Store::delete_user( $user );
				} elseif ( in_array( $p['op'] ?? '', array( 'pausar', 'activar' ), true ) ) {
					Magen_Fit_Store::patch( $user, array( 'status' => 'pausar' === $p['op'] ? 'pausado' : 'activo' ) );
				}
				break;
			default:
				return new WP_Error( 'magen_fit_type', 'Evento desconocido.', array( 'status' => 400 ) );
		}
		return array( 'ok' => true );
	}

	private static function apply_common( $user, $p ) {
		$patch = array();
		if ( isset( $p['visits'] ) && is_array( $p['visits'] ) ) {
			$patch['visits'] = $p['visits'];
		}
		if ( isset( $p['message'] ) ) {
			$patch['message'] = sanitize_textarea_field( $p['message'] );
		}
		if ( isset( $p['next_appt'] ) ) {
			$patch['next_appt'] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $p['next_appt'] ) ? $p['next_appt'] : '';
		}
		if ( $patch ) {
			Magen_Fit_Store::patch( $user, $patch );
		}
	}

	/* ---------- outgoing ---------- */

	public static function enqueue( $route, $payload ) {
		Magen_Fit_Core::enqueue( Magen_Fit_Store::t( 'outbox' ), $route, $payload );
		self::process( 5 );
	}

	public static function process( $limit = 30 ) {
		Magen_Fit_Core::process( Magen_Fit_Store::t( 'outbox' ), (string) Magen_Fit::setting( 'hub_url' ), (string) Magen_Fit::setting( 'secret' ), is_numeric( $limit ) ? (int) $limit : 30 );
	}

	public static function ping() {
		$s = Magen_Fit::settings();
		if ( ! $s['hub_url'] || strlen( $s['secret'] ) < 32 ) {
			return new WP_Error( 'cfg', 'Falta la URL del hub de MAGEN Fit o la clave compartida (mínimo 32 caracteres).' );
		}
		list( , $data, $err ) = Magen_Fit_Core::request( $s['hub_url'], $s['secret'], 'GET', '/magen-fit-hub/v1/ping' );
		return $err ? new WP_Error( 'cfg', $err ) : $data;
	}

	/** Patient data the hub needs to open the case. */
	public static function client( $user_id ) {
		$u = get_userdata( (int) $user_id );
		return array(
			'uid'    => (string) get_user_meta( $user_id, 'magen_fit_uid', true ),
			'name'   => $u ? trim( $u->first_name . ' ' . $u->last_name ) ?: $u->display_name : '',
			'email'  => $u ? $u->user_email : '',
			'phone'  => $u ? (string) get_user_meta( $user_id, 'magen_phone', true ) : '',
			'code'   => Magen_Fit_Store::get( $user_id )['code'] ?? '',
		);
	}

	public static function enroll( $user_id, $extra = array() ) {
		self::enqueue( '/magen-fit-hub/v1/enroll', array_merge( array( 'client' => self::client( $user_id ) ), $extra ) );
	}

	public static function push_checkin( $user_id, $row ) {
		$uid = (string) get_user_meta( $user_id, 'magen_fit_uid', true );
		if ( $uid ) {
			self::enqueue( '/magen-fit-hub/v1/checkin', array( 'uid' => $uid, 'row' => $row ) );
		}
	}
}
