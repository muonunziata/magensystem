<?php
/**
 * Private API with MAGEN Fit (portal site), HMAC-SHA256 like the NGS hub.
 * In:  GET /magen-fit-hub/v1/ping · POST /magen-fit-hub/v1/enroll · POST /magen-fit-hub/v1/checkin
 * Out: /magen-fit/v1/event (plan, update, account) through a retrying outbox.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Hub_API {

	public static function init() {
		add_action( 'rest_api_init', function () {
			$auth = array( __CLASS__, 'auth' );
			register_rest_route( 'magen-fit-hub/v1', '/ping', array(
				'methods'             => 'GET',
				'callback'            => function () {
					return array( 'ok' => true, 'app' => 'MAGEN Fit Hub', 'version' => MAGEN_FIT_HUB_VERSION );
				},
				'permission_callback' => $auth,
			) );
			register_rest_route( 'magen-fit-hub/v1', '/enroll', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'enroll' ), 'permission_callback' => $auth ) );
			register_rest_route( 'magen-fit-hub/v1', '/checkin', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'checkin' ), 'permission_callback' => $auth ) );
		} );
	}

	public static function auth( WP_REST_Request $req ) {
		return Magen_Fit_Core::verify( $req, (string) Magen_Fit_Hub::setting( 'secret' ) );
	}

	public static function enroll( WP_REST_Request $req ) {
		$p = json_decode( (string) $req->get_body(), true );
		$c = (array) ( $p['client'] ?? array() );
		$uid = sanitize_key( $c['uid'] ?? '' );
		if ( '' === $uid ) {
			return new WP_Error( 'mfh_uid', 'Falta el identificador del paciente.', array( 'status' => 400 ) );
		}
		$old  = Magen_Fit_Hub_DB::patient_by_uid( $uid );
		$data = array(
			'uid'     => $uid,
			'code'    => sanitize_text_field( $c['code'] ?? '' ),
			'name'    => sanitize_text_field( $c['name'] ?? '' ),
			'email'   => sanitize_email( $c['email'] ?? '' ),
			'phone'   => sanitize_text_field( $c['phone'] ?? '' ),
			'paid'    => empty( $p['paid'] ) ? 0 : 1,
			'request' => array_map( 'sanitize_text_field', (array) ( $p['request'] ?? array() ) ),
		);
		if ( ! $old ) {
			$data['status']  = 'evaluacion';
			$data['profile'] = array( 'codigo' => $data['code'], 'nombre' => $data['name'] );
		}
		$id = Magen_Fit_Hub_DB::save_patient( $data, $old ? $old['id'] : 0 );
		Magen_Fit_Hub_DB::audit( $old ? 'enroll_update' : 'enroll', $id, $data['code'] . ( $data['paid'] ? ' · pago aprobado en MAGEN Admin' : ' · pago por verificar' ) );
		if ( ! $old ) {
			Magen_Fit_Hub::notify( 'Nuevo paciente ' . $data['code'], 'Se inscribió ' . $data['name'] . '. Agenda la evaluación y carga su Informe FIT.', array( 'v' => 'paciente', 'id' => $id ) );
		}
		return array( 'ok' => true, 'id' => $id );
	}

	public static function checkin( WP_REST_Request $req ) {
		$p  = json_decode( (string) $req->get_body(), true );
		$pt = Magen_Fit_Hub_DB::patient_by_uid( sanitize_key( $p['uid'] ?? '' ) );
		$r  = (array) ( $p['row'] ?? array() );
		if ( ! $pt || empty( $r['day'] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $r['day'] ) ) {
			return new WP_Error( 'mfh_checkin', 'Registro no válido.', array( 'status' => 400 ) );
		}
		$clean = array( 'day' => $r['day'] );
		foreach ( array( 'weight', 'water', 'steps', 'meals', 'workout', 'audio', 'mood', 'sleep' ) as $k ) {
			$clean[ $k ] = isset( $r[ $k ] ) && is_numeric( $r[ $k ] ) ? $r[ $k ] + 0 : ( 'weight' === $k ? null : 0 );
		}
		$clean['note'] = sanitize_textarea_field( (string) ( $r['note'] ?? '' ) );
		Magen_Fit_Hub_DB::put_checkin( $pt['id'], $clean );
		return array( 'ok' => true );
	}

	/* ---------- outgoing ---------- */

	public static function enqueue( $payload ) {
		Magen_Fit_Core::enqueue( Magen_Fit_Hub_DB::t( 'outbox' ), '/magen-fit/v1/event', $payload );
		self::process( 5 );
	}

	public static function process( $limit = 30 ) {
		Magen_Fit_Core::process( Magen_Fit_Hub_DB::t( 'outbox' ), (string) Magen_Fit_Hub::setting( 'portal_url' ), (string) Magen_Fit_Hub::setting( 'secret' ), is_numeric( $limit ) ? (int) $limit : 30 );
	}

	public static function ping() {
		$s = Magen_Fit_Hub::settings();
		if ( ! $s['portal_url'] || strlen( $s['secret'] ) < 32 ) {
			return new WP_Error( 'cfg', 'Falta la URL del sitio de MAGEN Fit o la clave compartida (mínimo 32 caracteres).' );
		}
		list( , $data, $err ) = Magen_Fit_Core::request( $s['portal_url'], $s['secret'], 'GET', '/magen-fit/v1/ping' );
		return $err ? new WP_Error( 'cfg', $err ) : $data;
	}

	/** The validated plan goes to the patient's profile. */
	public static function push_plan( $pt, $plan ) {
		$prof          = $pt['profile'];
		$data          = $plan['data'];
		$data['notas'] = $plan['notes'];
		self::enqueue( array(
			'type'         => 'plan',
			'uid'          => $pt['uid'],
			'code'         => $pt['code'],
			'month'        => (int) $plan['month'],
			'plan_id'      => (int) $plan['id'],
			'plan'         => $data,
			'signs'        => $plan['signs'],
			'start_weight' => isset( $prof['peso'] ) ? (float) $prof['peso'] : null,
			'labs'         => Magen_Fit_Engine::lab_cards( $prof ),
			'team'         => array_filter( array( 'Endocrinología' => $prof['endocrino'] ?? '', 'Nutrición' => $prof['nutricionista'] ?? '', 'Psicología y PNL' => $prof['psicologo'] ?? '', 'Entrenamiento' => $prof['entrenador'] ?? '' ) ),
			'visits'       => $pt['visits'],
			'message'      => $pt['message'],
			'next_appt'    => $pt['next_appt'],
		) );
	}

	public static function push_update( $pt ) {
		self::enqueue( array( 'type' => 'update', 'uid' => $pt['uid'], 'visits' => $pt['visits'], 'message' => $pt['message'], 'next_appt' => $pt['next_appt'] ) );
	}
}
