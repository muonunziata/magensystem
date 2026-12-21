<?php
/**
 * API keys and connector licences. Only a SHA-256 of each key is stored; the key is shown once.
 * A licence is a key bound to the web domains where the connector plugin runs.
 * Idea from open-source key managers and starter kits (BoxyHQ, Unkey): prefix to recognise the key,
 * hash at rest, per-key rate limit, last use visible to the customer.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Keys {

	public static function create( $tenant_id, $kind, $name, $max_domains = 1 ) {
		$kind   = 'license' === $kind ? 'license' : 'api';
		$secret = ( 'license' === $kind ? 'mgl_' : 'mgk_' ) . wp_generate_password( 40, false, false );
		$id     = Magen_Cloud_DB::insert( 'keys', array(
			'tenant_id'   => (int) $tenant_id,
			'kind'        => $kind,
			'name'        => sanitize_text_field( $name ),
			'prefix'      => substr( $secret, 0, 12 ),
			'hash'        => hash( 'sha256', $secret ),
			'domains'     => array(),
			'max_domains' => max( 1, (int) $max_domains ),
			'created_by'  => get_current_user_id(),
		) );
		Magen_Cloud_DB::audit( 'key_created', $tenant_id, $kind . ' ' . substr( $secret, 0, 12 ) );
		return $id ? $secret : new WP_Error( 'db', 'No se pudo crear la clave.' );
	}

	public static function revoke( $tenant_id, $key_id ) {
		$k = Magen_Cloud_DB::get( 'keys', $key_id );
		if ( ! $k || (int) $k['tenant_id'] !== (int) $tenant_id ) {
			return false;
		}
		Magen_Cloud_DB::update( 'keys', $key_id, array( 'revoked' => time() ) );
		Magen_Cloud_DB::audit( 'key_revoked', $tenant_id, $k['prefix'] );
		return true;
	}

	/** Free a licence's domains so it can be moved to another site. */
	public static function reset_domains( $tenant_id, $key_id ) {
		$k = Magen_Cloud_DB::get( 'keys', $key_id );
		if ( ! $k || (int) $k['tenant_id'] !== (int) $tenant_id ) {
			return false;
		}
		Magen_Cloud_DB::update( 'keys', $key_id, array( 'domains' => array() ) );
		Magen_Cloud_DB::audit( 'license_reset', $tenant_id, $k['prefix'] );
		return true;
	}

	public static function for_tenant( $tenant_id ) {
		return Magen_Cloud_DB::for_tenant( 'keys', $tenant_id, 100, 'AND revoked = 0' );
	}

	public static function normalize_domain( $d ) {
		$d = strtolower( trim( (string) $d ) );
		$h = wp_parse_url( false === strpos( $d, '://' ) ? 'https://' . $d : $d, PHP_URL_HOST );
		return $h ? preg_replace( '/^www\./', '', $h ) : '';
	}

	/**
	 * Authenticate a REST request by its key.
	 *
	 * @return array|WP_Error array( key, tenant ).
	 */
	public static function authenticate( WP_REST_Request $req ) {
		$h = (string) $req->get_header( 'authorization' );
		$s = 0 === stripos( $h, 'Bearer ' ) ? trim( substr( $h, 7 ) ) : trim( (string) $req->get_header( 'x_magen_key' ) );
		if ( ! preg_match( '/^mg[kl]_[A-Za-z0-9]{40}$/', $s ) ) {
			return new WP_Error( 'mc_no_key', 'Falta la clave de API o de licencia.', array( 'status' => 401 ) );
		}
		$fail = 'magen_cloud_fail_' . md5( Magen_Cloud::client_ip() );
		if ( (int) get_transient( $fail ) >= 20 ) {
			return new WP_Error( 'mc_blocked', 'Demasiados intentos con claves no válidas. Espera unos minutos.', array( 'status' => 429 ) );
		}
		$k = Magen_Cloud_DB::get_by( 'keys', 'hash', hash( 'sha256', $s ) );
		if ( ! $k || ! empty( $k['revoked'] ) ) {
			set_transient( $fail, (int) get_transient( $fail ) + 1, 15 * MINUTE_IN_SECONDS );
			return new WP_Error( 'mc_bad_key', 'Clave no válida o revocada.', array( 'status' => 401 ) );
		}
		$t = Magen_Cloud_Tenants::get( (int) $k['tenant_id'] );
		if ( ! $t ) {
			return new WP_Error( 'mc_bad_key', 'Clave no válida.', array( 'status' => 401 ) );
		}
		$need = 'license' === $k['kind'] ? 'connector' : 'api';
		if ( ! Magen_Cloud_Plans::limit( $t, $need ) ) {
			return new WP_Error( 'mc_plan', 'license' === $k['kind'] ? 'El plan no incluye el plugin conector.' : 'El plan no incluye la API.', array( 'status' => 403 ) );
		}
		if ( 'license' === $k['kind'] ) {
			$ok = self::check_domain( $k, $t, (string) $req->get_header( 'x_magen_site' ) );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			$k = Magen_Cloud_DB::get( 'keys', (int) $k['id'] );
		}
		$rl = self::rate_limit( $k, $t );
		if ( is_wp_error( $rl ) ) {
			return $rl;
		}
		if ( time() - (int) $k['last_used'] > 60 ) {
			Magen_Cloud_DB::update( 'keys', (int) $k['id'], array( 'last_used' => time(), 'last_ip' => Magen_Cloud::client_ip() ) );
		}
		return array( 'key' => $k, 'tenant' => $t );
	}

	/** A licence works on up to max_domains sites; the first calls register them. */
	private static function check_domain( $k, $t, $site ) {
		$d = self::normalize_domain( $site );
		if ( '' === $d ) {
			return new WP_Error( 'mc_site', 'El conector debe indicar su dominio.', array( 'status' => 400 ) );
		}
		$list = array_values( array_filter( (array) $k['domains'] ) );
		if ( in_array( $d, $list, true ) ) {
			return true;
		}
		$max = min( (int) $k['max_domains'], max( 1, (int) Magen_Cloud_Plans::limit( $t, 'domains' ) ) );
		if ( count( $list ) >= $max ) {
			Magen_Cloud_DB::audit( 'license_domain_denied', (int) $t['id'], $k['prefix'] . ' ' . $d );
			return new WP_Error( 'mc_domain', 'Esta licencia ya está activa en otro dominio. Libérala desde tu cuenta de MAGEN.', array( 'status' => 403 ) );
		}
		$list[] = $d;
		Magen_Cloud_DB::update( 'keys', (int) $k['id'], array( 'domains' => $list ) );
		Magen_Cloud_DB::audit( 'license_activated', (int) $t['id'], $k['prefix'] . ' ' . $d );
		return true;
	}

	/** Fixed one-minute window per key (object cache when the VPS has Redis/Memcached). */
	private static function rate_limit( $k, $t ) {
		$rpm = (int) Magen_Cloud_Plans::limit( $t, 'api_rpm' );
		if ( $rpm <= 0 ) {
			$rpm = 30;
		}
		$win = 'magen_cloud_rl_' . $k['id'] . '_' . floor( time() / 60 );
		$n   = (int) get_transient( $win ) + 1;
		set_transient( $win, $n, 120 );
		if ( $n > $rpm ) {
			return new WP_Error( 'mc_rate', sprintf( 'Límite de %d peticiones por minuto del plan.', $rpm ), array( 'status' => 429 ) );
		}
		return true;
	}
}
