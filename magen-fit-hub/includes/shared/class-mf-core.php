<?php
/**
 * Shared constants of MAGEN Fit (patient site) and MAGEN Fit Hub (team site): plan sections, team roles,
 * legal texts and the HMAC signer used by their private API.
 * Shared file: identical copy in MAGEN Fit and MAGEN Fit Hub.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Core {

	/** Plan sections that need a professional's validation: key => [title, signer, capability]. */
	public static function sections() {
		return array(
			'medicina'  => array( 'Medicina de precisión', 'Endocrinología', 'magen_fit_sign_medicina' ),
			'nutricion' => array( 'Nutrición', 'Nutrición', 'magen_fit_sign_nutricion' ),
			'ejercicio' => array( 'Rutina física', 'Entrenamiento', 'magen_fit_sign_ejercicio' ),
			'mente'     => array( 'Mente, PNL y hábitos', 'Psicología', 'magen_fit_sign_mente' ),
		);
	}

	public static function text( $k ) {
		$t = array(
			'clinic'     => 'Magen Fold · MAGEN Fit',
			'disclaimer' => 'Plan individual elaborado con la información clínica aportada y validado por el equipo profesional de MAGEN Fit. Los fármacos se indican como referencia para el médico tratante, que decide su uso, dosis y control. El programa mental (PNL, relajación guiada y visualización) es apoyo motivacional y no sustituye la atención psicológica o psiquiátrica. Las metas son objetivos de trabajo: la respuesta varía en cada persona.',
		);
		$v = get_option( 'magen_fit_text_' . $k, '' );
		return '' !== $v ? $v : ( $t[ $k ] ?? '' );
	}

	public static function ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/* ---------- HMAC signer (same scheme as MAGEN Portal ↔ MAGEN Hub) ---------- */

	const WINDOW = 300;

	public static function sign_headers( $secret, $method, $route, $body ) {
		$time  = (string) time();
		$nonce = wp_generate_password( 24, false, false );
		$base  = strtoupper( $method ) . "\n" . $route . "\n" . $time . "\n" . $nonce . "\n" . hash( 'sha256', (string) $body );
		return array(
			'X-Magen-Time'      => $time,
			'X-Magen-Nonce'     => $nonce,
			'X-Magen-Signature' => hash_hmac( 'sha256', $base, $secret ),
		);
	}

	/** @return true|WP_Error */
	public static function verify( WP_REST_Request $req, $secret ) {
		$k = 'magen_fit_fail_' . md5( self::ip() );
		if ( (int) get_transient( $k ) >= 10 ) {
			return new WP_Error( 'magen_rate', 'Demasiadas peticiones no válidas.', array( 'status' => 429 ) );
		}
		$fail = function ( $code, $msg, $status ) use ( $k ) {
			set_transient( $k, (int) get_transient( $k ) + 1, 15 * MINUTE_IN_SECONDS );
			return new WP_Error( $code, $msg, array( 'status' => $status ) );
		};
		if ( strlen( (string) $secret ) < 32 ) {
			return new WP_Error( 'magen_no_secret', 'Conexión no configurada.', array( 'status' => 503 ) );
		}
		$time  = (string) $req->get_header( 'x_magen_time' );
		$nonce = (string) $req->get_header( 'x_magen_nonce' );
		$sig   = (string) $req->get_header( 'x_magen_signature' );
		if ( '' === $time || '' === $nonce || '' === $sig || ! ctype_digit( $time ) || strlen( $nonce ) > 64 ) {
			return $fail( 'magen_unsigned', 'Firma ausente.', 401 );
		}
		if ( abs( time() - (int) $time ) > self::WINDOW ) {
			return $fail( 'magen_expired', 'Firma fuera de tiempo (revisa la hora del servidor).', 401 );
		}
		$base = strtoupper( $req->get_method() ) . "\n" . $req->get_route() . "\n" . $time . "\n" . $nonce . "\n" . hash( 'sha256', (string) $req->get_body() );
		if ( ! hash_equals( hash_hmac( 'sha256', $base, $secret ), $sig ) ) {
			return $fail( 'magen_bad_sig', 'Firma no válida.', 401 );
		}
		$nk = 'magen_fit_pn_' . md5( $nonce );
		if ( get_transient( $nk ) ) {
			return $fail( 'magen_replay', 'Firma ya usada.', 401 );
		}
		set_transient( $nk, 1, self::WINDOW * 2 );
		return true;
	}

	public static function same_site( $url ) {
		$a = wp_parse_url( (string) $url );
		$b = wp_parse_url( home_url( '/' ) );
		return ! empty( $a['host'] ) && strtolower( $a['host'] ) === strtolower( (string) ( $b['host'] ?? '' ) ) && ( $a['port'] ?? '' ) === ( $b['port'] ?? '' ) && rtrim( $a['path'] ?? '', '/' ) === rtrim( $b['path'] ?? '', '/' );
	}

	/** Signed request. Returns array( code, data|null, error ). */
	public static function request( $base_url, $secret, $method, $route, $payload = null ) {
		$body = null === $payload ? '' : wp_json_encode( $payload );
		if ( self::same_site( $base_url ) && function_exists( 'rest_do_request' ) ) {
			// MAGEN Fit and its hub on the same site: same signed request, dispatched in-process.
			$req = new WP_REST_Request( strtoupper( $method ), $route );
			$req->set_header( 'Content-Type', 'application/json' );
			foreach ( self::sign_headers( $secret, $method, $route, $body ) as $h => $v ) {
				$req->set_header( $h, $v );
			}
			if ( 'GET' !== strtoupper( $method ) ) {
				$req->set_body( $body );
			}
			$res  = rest_do_request( $req );
			$code = (int) $res->get_status();
			$data = $res->get_data();
			if ( $data instanceof WP_Error ) {
				$data = array( 'message' => $data->get_error_message() );
			}
			$data = json_decode( (string) wp_json_encode( $data ), true );
			$err  = ( $code >= 200 && $code < 300 ) ? '' : ( 'HTTP ' . $code . ( is_array( $data ) && isset( $data['message'] ) ? ': ' . $data['message'] : '' ) );
			return array( $code, $data, $err );
		}
		$res  = wp_remote_request( add_query_arg( 'rest_route', $route, trailingslashit( $base_url ) ), array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array_merge( array( 'Content-Type' => 'application/json' ), self::sign_headers( $secret, $method, $route, $body ) ),
			'body'    => 'GET' === $method ? null : $body,
		) );
		if ( is_wp_error( $res ) ) {
			return array( 0, null, $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$err  = ( $code >= 200 && $code < 300 ) ? '' : ( 'HTTP ' . $code . ( is_array( $data ) && isset( $data['message'] ) ? ': ' . $data['message'] : '' ) );
		return array( $code, $data, $err );
	}

	/* ---------- outbox (signed messages with retries) ---------- */

	public static function outbox_sql( $table, $collate ) {
		return 'CREATE TABLE ' . $table . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			route varchar(190) NOT NULL DEFAULT '',
			payload longtext NULL,
			attempts int(11) NOT NULL DEFAULT 0,
			next_try bigint(20) NOT NULL DEFAULT 0,
			last_error text NULL,
			status varchar(12) NOT NULL DEFAULT 'pending',
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status)
		) $collate;";
	}

	public static function enqueue( $table, $route, $payload ) {
		global $wpdb;
		$wpdb->insert( $table, array(
			'route'    => $route,
			'payload'  => wp_json_encode( $payload ),
			'attempts' => 0,
			'next_try' => 0,
			'status'   => 'pending',
			'created'  => current_time( 'mysql', true ),
		) );
	}

	public static function process( $table, $url, $secret, $limit = 30 ) {
		global $wpdb;
		if ( ! $url || ! $secret || get_transient( 'lock_' . md5( $table ) ) ) {
			return;
		}
		set_transient( 'lock_' . md5( $table ), 1, 120 );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE status = 'pending' ORDER BY id ASC LIMIT %d", (int) $limit ), ARRAY_A ); // phpcs:ignore
		foreach ( (array) $rows as $row ) {
			if ( (int) $row['next_try'] > time() ) {
				break;
			}
			list( $code, , $err ) = self::request( $url, $secret, 'POST', $row['route'], json_decode( (string) $row['payload'], true ) );
			$att = (int) $row['attempts'] + 1;
			if ( '' === $err ) {
				$wpdb->update( $table, array( 'status' => 'sent', 'attempts' => $att, 'last_error' => '' ), array( 'id' => $row['id'] ) );
				continue;
			}
			$perm = $code >= 400 && $code < 500 && ! in_array( $code, array( 401, 403, 429 ), true );
			$wpdb->update( $table, array(
				'status'     => ( $perm || $att >= 12 ) ? 'failed' : 'pending',
				'attempts'   => $att,
				'next_try'   => time() + min( 6 * HOUR_IN_SECONDS, 60 * pow( 2, $att - 1 ) ),
				'last_error' => $err,
			), array( 'id' => $row['id'] ) );
			if ( ! $perm ) {
				break;
			}
		}
		delete_transient( 'lock_' . md5( $table ) );
	}
}
