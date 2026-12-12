<?php
/**
 * HMAC-SHA256 signing for the private API between MAGEN Portal and MAGEN Hub.
 *
 * Signed string: METHOD \n ROUTE \n TIMESTAMP \n NONCE \n sha256(BODY)
 * Headers: X-Magen-Time, X-Magen-Nonce, X-Magen-Signature. Window: 5 minutes. Each nonce is accepted once.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Portal_Signer {

	const WINDOW = 300;

	public static function headers( $secret, $method, $route, $body ) {
		$time  = (string) time();
		$nonce = wp_generate_password( 24, false, false );
		$base  = strtoupper( $method ) . "\n" . $route . "\n" . $time . "\n" . $nonce . "\n" . hash( 'sha256', (string) $body );
		return array(
			'X-Magen-Time'      => $time,
			'X-Magen-Nonce'     => $nonce,
			'X-Magen-Signature' => hash_hmac( 'sha256', $base, $secret ),
		);
	}

	/**
	 * @return true|WP_Error
	 */
	public static function verify( WP_REST_Request $req, $secret, $allowed_ips = '' ) {
		// Rate limit: 10 failed signatures from one IP in 15 minutes block that IP for 15 minutes.
		$k = 'magen_api_fail_' . md5( Magen_Portal::client_ip() );
		if ( (int) get_transient( $k ) >= 10 ) {
			return new WP_Error( 'magen_rate', 'Demasiadas peticiones no válidas. Espera unos minutos.', array( 'status' => 429 ) );
		}
		$ok = self::check( $req, $secret, $allowed_ips );
		if ( is_wp_error( $ok ) && 'magen_no_secret' !== $ok->get_error_code() ) {
			set_transient( $k, (int) get_transient( $k ) + 1, 15 * MINUTE_IN_SECONDS );
		}
		return $ok;
	}

	private static function check( WP_REST_Request $req, $secret, $allowed_ips = '' ) {
		if ( strlen( (string) $secret ) < 32 ) {
			return new WP_Error( 'magen_no_secret', 'Conexión no configurada.', array( 'status' => 503 ) );
		}
		if ( ! self::ip_allowed( Magen_Portal::client_ip(), $allowed_ips ) ) {
			return new WP_Error( 'magen_ip', 'IP no permitida.', array( 'status' => 403 ) );
		}
		$time  = (string) $req->get_header( 'x_magen_time' );
		$nonce = (string) $req->get_header( 'x_magen_nonce' );
		$sig   = (string) $req->get_header( 'x_magen_signature' );
		if ( '' === $time || '' === $nonce || '' === $sig || ! ctype_digit( $time ) || strlen( $nonce ) > 64 ) {
			return new WP_Error( 'magen_unsigned', 'Firma ausente.', array( 'status' => 401 ) );
		}
		if ( abs( time() - (int) $time ) > self::WINDOW ) {
			return new WP_Error( 'magen_expired', 'Firma fuera de tiempo (revisa la hora del servidor).', array( 'status' => 401 ) );
		}
		$base = strtoupper( $req->get_method() ) . "\n" . $req->get_route() . "\n" . $time . "\n" . $nonce . "\n" . hash( 'sha256', (string) $req->get_body() );
		if ( ! hash_equals( hash_hmac( 'sha256', $base, $secret ), $sig ) ) {
			return new WP_Error( 'magen_bad_sig', 'Firma no válida.', array( 'status' => 401 ) );
		}
		$key = 'magen_pn_' . md5( $nonce );
		if ( get_transient( $key ) ) {
			return new WP_Error( 'magen_replay', 'Firma ya usada.', array( 'status' => 401 ) );
		}
		set_transient( $key, 1, self::WINDOW * 2 );
		return true;
	}

	/** Empty list = any IP. Accepts single IPs and IPv4 CIDR ranges, separated by commas, spaces or new lines. */
	public static function ip_allowed( $ip, $list ) {
		$items = preg_split( '/[\s,]+/', trim( (string) $list ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $items ) {
			return true;
		}
		foreach ( $items as $it ) {
			if ( $it === $ip ) {
				return true;
			}
			if ( strpos( $it, '/' ) !== false && filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
				list( $net, $bits ) = explode( '/', $it, 2 );
				$bits = (int) $bits;
				if ( filter_var( $net, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) && $bits >= 0 && $bits <= 32 ) {
					$mask = $bits ? ( -1 << ( 32 - $bits ) ) & 0xFFFFFFFF : 0;
					if ( ( ip2long( $ip ) & $mask ) === ( ip2long( $net ) & $mask ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/** Signed request to the other side. Returns array( code, data|null, error ). */
	public static function request( $base_url, $secret, $method, $route, $payload = null, $extra = array() ) {
		$body = null === $payload ? '' : wp_json_encode( $payload );
		$url  = add_query_arg( 'rest_route', $route, trailingslashit( $base_url ) );
		$args = array_merge( array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array_merge( array( 'Content-Type' => 'application/json' ), self::headers( $secret, $method, $route, $body ) ),
			'body'    => 'GET' === $method ? null : $body,
		), $extra );
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return array( 0, null, $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$err  = ( $code >= 200 && $code < 300 ) ? '' : ( 'HTTP ' . $code . ( is_array( $data ) && isset( $data['message'] ) ? ': ' . $data['message'] : '' ) );
		return array( $code, $data, $err );
	}
}
