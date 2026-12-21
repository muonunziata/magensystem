<?php
/**
 * Analyzer mirror: the customer opens the analyzers from their profile at magenfold.com/app/ and works on them
 * there, while the analyzers keep living on the hidden hub. The browser only ever talks to magenfold.com:
 *
 *   browser ⇄ magenfold.com/app/m/… (this class, server side) ⇄ hidden hub (MAGEN Hub «Espejo»)
 *
 * - «Abrir» opens a session (free; it needs analyses left): a random id kept in a cookie limited to
 *   /app/m/ and in a transient on this server, tied to the person and the laboratory, valid for «mirror_hours».
 * - Each request of that session is forwarded to the hub with the header X-Magen-Mirror: a permit signed with
 *   HMAC-SHA256 (shared secret) that expires in two minutes and names the laboratory, the person and the analyzer.
 *   The hub turns it into its own user for that person (role «Analizadores MAGEN»). No cookie of the browser goes to
 *   the hub and no cookie of the hub comes back.
 * - Text answers (HTML, CSS, JS, JSON) are rewritten so the hub's address becomes magenfold.com/app/m; redirects too.
 * - Only what the analyzers need passes: their pages, files under wp-content / wp-includes, admin-ajax.php and the
 *   REST API. Sign-in, wp-admin and the rest of the hub are refused here and again on the hub.
 * - Analyses are charged on input (muo, 21-dic): a small script added to the analyzer page asks
 *   /app/m/__magen/charge for one analysis when a document is loaded (file chosen, dropped or report text pasted)
 *   or, in a case without a document, at the first manual entry. With no analyses left the input is stopped.
 *   Each charge is also reported to the hub, which keeps its own counters.
 *
 * Settings: MAGEN Cloud → Ajustes → «Espejo de los analizadores» or constants in wp-config.php:
 *   MAGEN_CLOUD_MIRROR_HUB_URL   (e.g. https://hub-escondido.example/)
 *   MAGEN_CLOUD_MIRROR_SECRET    (same value as MAGEN_HUB_MIRROR_SECRET on the hub, 32+ characters)
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Mirror {

	const COOKIE  = 'magen_m';
	const PREFIX  = 'm';
	const MAX_MB  = 64;

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'maybe_proxy' ), 0 );
	}

	/** Analyzers that can be opened, and the plan product that includes each one. */
	public static function apps() {
		return apply_filters( 'magen_cloud_mirror_apps', array(
			'ngs'       => array(
				'name' => 'Analizador NGS', 'text' => 'Variantes, MLPA/CNV, estructura 3D y el informe final.', 'products' => array( 'ngs', 'mlpa' ),
				// Inputs that use an analysis: document (file field, drop zone, pasted report) and manual entry.
				'charge' => array( 'file' => '#quickFileInput', 'drop' => '#quickDropzone', 'paste' => '#quickPasteArea', 'manual' => '#btnAddVariant,#btnAddCnv', 'manual_text' => '#txtLabAlts,#txtLabPgx' ),
			),
			'cariotipo' => array(
				'name' => 'Analizador de cariotipo', 'text' => 'De las fotos de la metafase al cariotipo ordenado y la fórmula ISCN.', 'products' => array( 'cariotipo' ),
				'charge' => array( 'file' => '.cario-drop input[type=file],input.cario-file', 'drop' => '.cario-drop', 'paste' => '', 'manual' => '', 'manual_text' => '' ),
			),
		) );
	}

	public static function app_allowed( $t, $app ) {
		$apps = self::apps();
		if ( ! $t || ! isset( $apps[ $app ] ) ) {
			return false;
		}
		$plan = Magen_Cloud_Plans::get( $t['plan'] );
		return $plan && array_intersect( (array) $apps[ $app ]['products'], (array) $plan['products'] );
	}

	/* ---------- settings ---------- */

	public static function hub_url() {
		$u = Magen_Cloud_Secrets::get( 'mirror', 'hub_url' );
		return $u ? trailingslashit( esc_url_raw( $u ) ) : '';
	}

	private static function secret() {
		return (string) Magen_Cloud_Secrets::get( 'mirror', 'secret' );
	}

	public static function ready() {
		return '' !== self::hub_url() && strlen( self::secret() ) >= 32;
	}

	public static function hours() {
		$h = (int) Magen_Cloud::setting( 'mirror_hours' );
		return $h > 0 ? min( 24, $h ) : 4;
	}

	/** Public base of the mirror, e.g. https://magenfold.com/app/m */
	public static function base() {
		return untrailingslashit( Magen_Cloud::app_url() ) . '/' . self::PREFIX;
	}

	/* ---------- sessions ---------- */

	private static function session_key( $sid ) {
		return 'magen_cm_' . hash( 'sha256', $sid );
	}

	private static function current_session() {
		$sid = isset( $_COOKIE[ self::COOKIE ] ) ? preg_replace( '/[^a-zA-Z0-9]/', '', (string) wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : ''; // phpcs:ignore
		if ( strlen( $sid ) < 32 ) {
			return null;
		}
		$s = get_transient( self::session_key( $sid ) );
		if ( ! is_array( $s ) || (int) $s['exp'] < time() || (int) $s['user'] !== get_current_user_id() ) {
			return null;
		}
		$s['sid'] = $sid;
		return $s;
	}

	/**
	 * Opens an analyzer for the current person: uses one analysis unless a session for the same analyzer is still
	 * open. Returns the URL to go to, or WP_Error.
	 */
	public static function open( $t, $app ) {
		if ( ! self::ready() ) {
			return new WP_Error( 'magen_mirror', 'Los analizadores aún no están conectados. Avisa al equipo MAGEN.' );
		}
		if ( ! Magen_Cloud_Tenants::can_use( $t ) ) {
			return new WP_Error( 'magen_mirror', Magen_Cloud_Tenants::why_blocked( $t ) ? Magen_Cloud_Tenants::why_blocked( $t ) : 'La cuenta no está activa.' );
		}
		if ( ! self::app_allowed( $t, $app ) ) {
			return new WP_Error( 'magen_mirror', 'Tu plan no incluye este analizador.' );
		}
		$uid = get_current_user_id();
		$cur = self::current_session();
		if ( $cur && $cur['app'] === $app && (int) $cur['tenant'] === (int) $t['id'] ) {
			return self::base() . '/?magen_mirror_app=' . rawurlencode( $app );
		}
		if ( 0 === Magen_Cloud_Credits::balance( $t ) ) {
			return new WP_Error( 'magen_credits', 'Tu laboratorio no tiene análisis disponibles. ' . ( 'auto' === Magen_Cloud_Credits::mode( $t ) ? 'Se recargan con el próximo período pagado, o pide una recarga al equipo MAGEN.' : 'Pide una recarga al equipo MAGEN.' ) );
		}
		$sid = wp_generate_password( 40, false, false );
		$exp = time() + self::hours() * HOUR_IN_SECONDS;
		set_transient( self::session_key( $sid ), array( 'tenant' => (int) $t['id'], 'user' => $uid, 'app' => $app, 'exp' => $exp ), self::hours() * HOUR_IN_SECONDS );
		$path = (string) wp_parse_url( Magen_Cloud::app_url(), PHP_URL_PATH ); // /app/: the profile sees the session too.
		setcookie( self::COOKIE, $sid, array( 'expires' => $exp, 'path' => $path, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
		$_COOKIE[ self::COOKIE ] = $sid;
		return self::base() . '/?magen_mirror_app=' . rawurlencode( $app );
	}

	/** Permit for the hub: base64url(JSON).hex(HMAC-SHA256). Valid for two minutes. */
	private static function permit( $s, $t, $extra = array() ) {
		$u    = wp_get_current_user();
		$data = array(
			'v'  => 1,
			'lab' => $t['uid'],
			'lc' => $t['code'],
			'ln' => $t['name'],
			'u'  => (int) $u->ID,
			'un' => $u->display_name,
			'a'  => $s['app'],
			's'  => substr( hash( 'sha256', $s['sid'] ), 0, 24 ),
			'ip' => Magen_Cloud::client_ip(),
			'x'  => time() + 120,
		) + $extra;
		$b64 = rtrim( strtr( base64_encode( wp_json_encode( $data ) ), '+/', '-_' ), '=' );
		return $b64 . '.' . hash_hmac( 'sha256', $b64, self::secret() );
	}

	/**
	 * One signed GET to the hub outside an analyzer session (the «Antes y después» cases of the «Analizadores» page).
	 * Returns array( code, headers[], body ) or WP_Error.
	 */
	public static function hub_get( $t, $query, $timeout = 30 ) {
		if ( ! self::ready() ) {
			return new WP_Error( 'magen_mirror', 'Los analizadores aún no están conectados.' );
		}
		$s = array( 'app' => 'ngs', 'sid' => 'page|' . get_current_user_id() . '|' . $t['uid'] );
		return self::http( 'GET', self::hub_url() . '?' . $query, array( 'X-Magen-Mirror: ' . self::permit( $s, $t ), 'Accept: */*' ), null, $timeout );
	}

	/* ---------- proxy ---------- */

	/** Path of this request inside the mirror («» for the root), or null when it is not a mirror request. */
	private static function mirror_path() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$base = (string) wp_parse_url( self::base(), PHP_URL_PATH );
		if ( $path === $base ) {
			return '';
		}
		if ( 0 !== strpos( $path, $base . '/' ) ) {
			return null;
		}
		return substr( $path, strlen( $base ) + 1 );
	}

	/** Paths the analyzers need. Everything else of the hub stays closed. */
	public static function path_allowed( $p ) {
		$p = ltrim( rawurldecode( (string) $p ), '/' );
		if ( false !== strpos( $p, '..' ) || preg_match( '#(^|/)\.#', $p ) ) {
			return false;
		}
		if ( preg_match( '#^(wp-login\.php|xmlrpc\.php|wp-cron\.php|wp-config|wp-signup\.php|wp-activate\.php|wp-trackback\.php|wp-mail\.php|wp-links-opml\.php|readme\.html|license\.txt)#i', $p ) ) {
			return false;
		}
		if ( 0 === strpos( $p, 'wp-admin/' ) ) {
			return 'wp-admin/admin-ajax.php' === $p;
		}
		if ( preg_match( '#^wp-content/(uploads/(magen|ngs|cario)[^/]*-priv|debug\.log|.*\.(php|phtml|sql|log|zip|bak)$)#i', $p ) ) {
			return false;
		}
		if ( preg_match( '#^wp-json/wp/v2/(users|settings|plugins|themes)#i', $p ) ) {
			return false;
		}
		return true;
	}

	private static function deny( $code, $msg ) {
		status_header( $code );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>MAGEN</title><link rel="stylesheet" href="' . esc_url( MAGEN_CLOUD_URL . 'assets/app.css?v=' . MAGEN_CLOUD_VERSION ) . '"></head><body class="mc"><main class="mc-main" style="max-width:640px;margin:8vh auto"><div class="mc-card"><h1>' . esc_html( $msg ) . '</h1><p><a class="mc-btn" href="' . esc_url( Magen_Cloud::app_url() ) . '">Volver a mi cuenta</a></p></div></main></body></html>';
		exit;
	}

	public static function maybe_proxy() {
		$p = self::mirror_path();
		if ( null === $p ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( Magen_Cloud::app_url() );
			exit;
		}
		$s = self::current_session();
		if ( ! $s ) {
			self::deny( 403, 'La sesión del analizador terminó. Ábrelo de nuevo desde tu cuenta.' );
		}
		$t = Magen_Cloud_Tenants::get( (int) $s['tenant'] );
		if ( ! $t || ! Magen_Cloud_Tenants::member_role( (int) $t['id'], get_current_user_id() ) || ! Magen_Cloud_Tenants::can_use( $t ) ) {
			self::deny( 403, 'Tu cuenta no tiene acceso a este analizador.' );
		}
		if ( '__magen/charge' === $p ) {
			self::charge( $s, $t );
		}
		if ( ! self::path_allowed( $p ) ) {
			self::deny( 404, 'Esta dirección no forma parte del analizador.' );
		}
		self::forward( $p, $s, $t );
		exit;
	}

	/** Query string of the browser, without our own keys. */
	private static function query() {
		$q = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore
		return $q;
	}

	private static function forward( $path, $s, $t ) {
		$hub    = self::hub_url();
		$url    = $hub . ltrim( $path, '/' );
		$q      = self::query();
		$url   .= '' !== $q ? '?' . $q : '';
		$method = strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET' ); // phpcs:ignore
		if ( ! in_array( $method, array( 'GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS' ), true ) ) {
			self::deny( 405, 'Método no permitido.' );
		}
		$headers = array( 'X-Magen-Mirror: ' . self::permit( $s, $t ), 'Expect:' );
		foreach ( array( 'HTTP_ACCEPT' => 'Accept', 'HTTP_ACCEPT_LANGUAGE' => 'Accept-Language', 'HTTP_X_REQUESTED_WITH' => 'X-Requested-With', 'HTTP_X_WP_NONCE' => 'X-WP-Nonce', 'HTTP_IF_NONE_MATCH' => 'If-None-Match', 'HTTP_IF_MODIFIED_SINCE' => 'If-Modified-Since', 'HTTP_RANGE' => 'Range' ) as $k => $h ) {
			if ( ! empty( $_SERVER[ $k ] ) ) {
				$headers[] = $h . ': ' . str_replace( array( "\r", "\n" ), '', (string) wp_unslash( $_SERVER[ $k ] ) ); // phpcs:ignore
			}
		}
		$ctype = isset( $_SERVER['CONTENT_TYPE'] ) ? (string) wp_unslash( $_SERVER['CONTENT_TYPE'] ) : ''; // phpcs:ignore
		$body  = null;
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			if ( 0 === stripos( $ctype, 'multipart/form-data' ) ) {
				$body = self::multipart_fields(); // curl builds the multipart body and its boundary.
			} else {
				$body = (string) file_get_contents( 'php://input' );
				if ( '' === $body && ! empty( $_POST ) ) { // phpcs:ignore
					$body = http_build_query( wp_unslash( $_POST ) ); // phpcs:ignore
				}
				if ( $ctype ) {
					$headers[] = 'Content-Type: ' . str_replace( array( "\r", "\n" ), '', $ctype );
				}
			}
		}
		$res = self::http( $method, $url, $headers, $body );
		if ( is_wp_error( $res ) ) {
			self::deny( 502, 'El analizador no responde en este momento. Inténtalo de nuevo en unos minutos.' );
		}
		self::respond( $res, $s, $t );
	}

	/** $_POST and $_FILES as a flat list for curl (nested names like a[b][] kept). */
	private static function multipart_fields() {
		$out  = array();
		$flat = function ( $prefix, $v ) use ( &$flat, &$out ) {
			if ( is_array( $v ) ) {
				foreach ( $v as $k => $x ) {
					$flat( $prefix . '[' . $k . ']', $x );
				}
			} else {
				$out[ $prefix ] = (string) $v;
			}
		};
		foreach ( wp_unslash( $_POST ) as $k => $v ) { // phpcs:ignore
			$flat( $k, $v );
		}
		foreach ( $_FILES as $k => $f ) { // phpcs:ignore
			if ( is_array( $f['name'] ) ) {
				foreach ( array_keys( $f['name'] ) as $i ) {
					if ( UPLOAD_ERR_OK === (int) $f['error'][ $i ] && is_uploaded_file( $f['tmp_name'][ $i ] ) ) {
						$out[ $k . '[' . $i . ']' ] = new CURLFile( $f['tmp_name'][ $i ], (string) $f['type'][ $i ], (string) $f['name'][ $i ] );
					}
				}
			} elseif ( UPLOAD_ERR_OK === (int) $f['error'] && is_uploaded_file( $f['tmp_name'] ) ) {
				$out[ $k ] = new CURLFile( $f['tmp_name'], (string) $f['type'], (string) $f['name'] );
			}
		}
		return $out;
	}

	/** One request to the hub. Returns array( code, headers[], body ) or WP_Error. */
	private static function http( $method, $url, $headers, $body, $timeout = 0 ) {
		if ( ! function_exists( 'curl_init' ) ) {
			return new WP_Error( 'magen_mirror', 'Falta la extensión curl de PHP.' );
		}
		$resp_headers = array();
		$ch           = curl_init( $url ); // phpcs:ignore
		$opts         = array(
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT        => $timeout ? (int) $timeout : (int) apply_filters( 'magen_cloud_mirror_timeout', 180 ),
			CURLOPT_ENCODING       => '',
			CURLOPT_USERAGENT      => 'MAGEN-Cloud-Mirror/' . MAGEN_CLOUD_VERSION,
			CURLOPT_HEADERFUNCTION => function ( $ch, $line ) use ( &$resp_headers ) {
				$len = strlen( $line );
				if ( preg_match( '#^HTTP/\S+\s+\d+#', $line ) ) {
					$resp_headers = array(); // Keep only the final response (after 100-continue).
				} elseif ( strpos( $line, ':' ) ) {
					list( $k, $v )  = explode( ':', $line, 2 );
					$resp_headers[] = array( strtolower( trim( $k ) ), trim( $v ) );
				}
				return $len;
			},
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
		);
		if ( 'HEAD' === $method ) {
			$opts[ CURLOPT_NOBODY ] = true;
		}
		if ( null !== $body ) {
			$opts[ CURLOPT_POSTFIELDS ] = $body;
		}
		$ca = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
		if ( is_readable( $ca ) && ! apply_filters( 'magen_cloud_mirror_system_ca', false ) ) {
			$opts[ CURLOPT_CAINFO ] = $ca;
		}
		curl_setopt_array( $ch, $opts ); // phpcs:ignore
		$out  = curl_exec( $ch ); // phpcs:ignore
		$code = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE ); // phpcs:ignore
		$err  = curl_error( $ch ); // phpcs:ignore
		curl_close( $ch ); // phpcs:ignore
		if ( false === $out || ! $code ) {
			return new WP_Error( 'magen_mirror', $err ? $err : 'Sin respuesta.' );
		}
		if ( strlen( (string) $out ) > self::MAX_MB * MB_IN_BYTES ) {
			return new WP_Error( 'magen_mirror', 'Respuesta demasiado grande.' );
		}
		return array( $code, $resp_headers, (string) $out );
	}

	/** Hub address in every form it can appear in a text answer. */
	private static function rewrite( $text ) {
		$hub  = untrailingslashit( self::hub_url() );
		$base = self::base();
		$hp   = wp_parse_url( $hub );
		$bp   = wp_parse_url( $base );
		$host = $hp['host'] . ( isset( $hp['port'] ) ? ':' . $hp['port'] : '' );
		$hpath = isset( $hp['path'] ) ? rtrim( $hp['path'], '/' ) : '';
		$bhost = $bp['host'] . ( isset( $bp['port'] ) ? ':' . $bp['port'] : '' );
		$map  = array();
		foreach ( array( 'https://', 'http://', '//' ) as $sch ) {
			$map[ $sch . $host . $hpath ]                                 = ( '//' === $sch ? '//' . $bhost . $bp['path'] : $base );
			$map[ str_replace( '/', '\/', $sch . $host . $hpath ) ]       = str_replace( '/', '\/', '//' === $sch ? '//' . $bhost . $bp['path'] : $base );
			$map[ rawurlencode( $sch . $host . $hpath ) ]                 = rawurlencode( $base );
		}
		$text = strtr( $text, $map );
		// Last guard: the bare host name of the hub never reaches the browser.
		return str_ireplace( $hp['host'], $bp['host'], $text );
	}

	/** One analysis for an input of the analyzer (POST from the page script). Answers JSON and stops. */
	private static function charge( $s, $t ) {
		nocache_headers();
		$in   = json_decode( (string) file_get_contents( 'php://input' ), true );
		$in   = is_array( $in ) ? $in : array();
		$kind = in_array( $in['kind'] ?? '', array( 'doc', 'manual' ), true ) ? $in['kind'] : 'doc';
		$id   = preg_replace( '/[^a-zA-Z0-9]/', '', (string) ( $in['id'] ?? '' ) );
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! wp_verify_nonce( (string) ( $in['nonce'] ?? '' ), 'magen_mirror_charge' ) || strlen( $id ) < 8 ) {
			wp_send_json( array( 'ok' => false, 'msg' => 'La sesión caducó. Abre el analizador de nuevo desde tu cuenta.' ), 403 );
		}
		$key  = 'magen_cmc_' . md5( $s['sid'] . '|' . $id );
		$done = get_transient( $key );
		if ( false !== $done ) {
			wp_send_json( array( 'ok' => true, 'left' => (int) $done, 'again' => true ) );
		}
		$bal = Magen_Cloud_Credits::consume( $t, get_current_user_id(), $s['app'], $kind );
		if ( is_wp_error( $bal ) ) {
			wp_send_json( array( 'ok' => false, 'left' => 0, 'msg' => $bal->get_error_message() ), 402 );
		}
		set_transient( $key, (int) $bal, self::hours() * HOUR_IN_SECONDS );
		// The hub keeps its own counters: tell it (best effort, does not hold the answer if the hub is slow).
		self::http( 'GET', self::hub_url() . '?magen_mirror_count=1', array( 'X-Magen-Mirror: ' . self::permit( $s, $t, array( 'k' => $kind, 'c' => substr( hash( 'sha256', $key ), 0, 24 ) ) ) ), null, 8 );
		wp_send_json( array( 'ok' => true, 'left' => (int) $bal ) );
	}

	/** Pill «← Mi cuenta · quedan N análisis» and the script that charges one analysis per input. */
	private static function bar( $s, $t ) {
		$left = Magen_Cloud_Credits::balance( $t );
		$apps = self::apps();
		$app  = isset( $apps[ $s['app'] ] ) ? $apps[ $s['app'] ] : array( 'name' => '', 'charge' => array() );
		$css  = 'position:fixed;z-index:2147483000;right:12px;bottom:12px;display:flex;gap:10px;align-items:center;padding:7px 12px;border-radius:999px;background:#0b2a4a;color:#fff;font:600 12px/1.2 system-ui,sans-serif;box-shadow:0 6px 20px rgba(0,0,0,.25)';
		$cfg  = array(
			'url'   => self::base() . '/__magen/charge',
			'app'   => $s['app'],
			'nonce' => wp_create_nonce( 'magen_mirror_charge' ),
			'left'  => $left,
			'sel'   => wp_parse_args( (array) ( $app['charge'] ?? array() ), array( 'file' => '', 'drop' => '', 'paste' => '', 'manual' => '', 'manual_text' => '' ) ),
			'empty' => 'Tu laboratorio no tiene análisis disponibles. Pide una recarga desde tu cuenta.',
		);
		$html  = '<div id="magen-mirror-bar" style="' . $css . '"><a href="' . esc_url( Magen_Cloud::app_url() ) . '" style="color:#fff;text-decoration:none">← Mi cuenta</a><span style="opacity:.75">' . esc_html( $app['name'] ) . ' · <span id="magen-mirror-left">' . ( $left < 0 ? 'análisis sin límite' : 'quedan ' . (int) $left . ' análisis' ) . '</span></span></div>';
		$html .= '<script id="magen-mirror-charge">' . self::charge_js( $cfg ) . '</script>';
		return $html;
	}

	/**
	 * Page script. A document (file chosen or dropped, report text pasted) always uses one analysis and starts a new
	 * case; a manual entry uses one only when the case has no document yet. With no analyses left the input is
	 * stopped before the analyzer sees it.
	 */
	private static function charge_js( $cfg ) {
		return '(function(c){"use strict";'
			. 'var left=c.left,manualPaid=false,lastPaste="",busy={};'
			. 'function uid(){return Date.now().toString(36)+Math.random().toString(36).slice(2,10);}'
			. 'function show(){var e=document.getElementById("magen-mirror-left");if(e)e.textContent=left<0?"análisis sin límite":"quedan "+left+" análisis";}'
			. 'function stop(){var o=document.getElementById("magen-mirror-stop");if(!o){o=document.createElement("div");o.id="magen-mirror-stop";o.setAttribute("style","position:fixed;inset:0;z-index:2147483001;background:rgba(11,42,74,.82);display:flex;align-items:center;justify-content:center;font:600 18px/1.5 system-ui,sans-serif;color:#fff;text-align:center;padding:24px");o.innerHTML="<div style=\\"max-width:520px\\"><p></p><a style=\\"color:#7ee0c3\\"></a></div>";o.querySelector("p").textContent=c.empty;var a=o.querySelector("a");a.href=document.querySelector("#magen-mirror-bar a").href;a.textContent="Ir a mi cuenta";document.body.appendChild(o);}}'
			. 'function pay(kind){var id=uid();busy[id]=1;return fetch(c.url,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json"},body:JSON.stringify({kind:kind,id:id,nonce:c.nonce})}).then(function(r){return r.json();}).then(function(j){delete busy[id];if(typeof j.left==="number")left=j.left;show();if(!j.ok)stop();return j.ok;}).catch(function(){delete busy[id];return true;});}'
			. 'function m(el,s){return s&&el&&el.closest&&el.closest(s);}'
			. 'function blockIf(e){if(left===0){e.preventDefault();e.stopImmediatePropagation();if(e.target&&e.target.type==="file")e.target.value="";stop();return true;}return false;}'
			// Document: file field.
			. 'document.addEventListener("change",function(e){var t=e.target;if(m(t,c.sel.file)&&t.files&&t.files.length){if(blockIf(e))return;manualPaid=true;pay("doc");}},true);'
			// Document: dropped files.
			. 'document.addEventListener("drop",function(e){if(m(e.target,c.sel.drop)&&e.dataTransfer&&e.dataTransfer.files&&e.dataTransfer.files.length){if(blockIf(e))return;manualPaid=true;pay("doc");}},true);'
			// Document: report text pasted or typed (counted once the text settles and is different from the last one).
			. 'var pt;document.addEventListener("input",function(e){var t=e.target;if(m(t,c.sel.paste)){clearTimeout(pt);pt=setTimeout(function(){var v=(t.value||"").trim();if(v.length<20||v===lastPaste)return;lastPaste=v;if(left===0){t.value="";stop();return;}manualPaid=true;pay("doc");},1200);}else if(m(t,c.sel.manual_text)&&!manualPaid&&(t.value||"").trim().length>2){if(left===0){t.value="";stop();return;}manualPaid=true;pay("manual");}},true);'
			. 'document.addEventListener("paste",function(e){if(m(e.target,c.sel.paste)&&left===0){e.preventDefault();stop();}},true);'
			// Manual entry: first «Agregar» of a case without a document.
			. 'document.addEventListener("click",function(e){if(!m(e.target,c.sel.manual))return;if(left===0){e.preventDefault();e.stopImmediatePropagation();stop();return;}if(!manualPaid){manualPaid=true;pay("manual");}},true);'
			// Document chosen on the «Carga de documento» tab of the «Analizadores» page: hand it to the analyzer
			// (IndexedDB of this same site). The change event goes through the listener above, so it uses one analysis.
			. 'function handoff(){if(window.top!==window||!window.indexedDB||!window.DataTransfer||!c.sel.file)return;var n=0,iv=setInterval(function(){var inp=document.querySelector(c.sel.file);if(!inp){if(++n>=60)clearInterval(iv);return;}clearInterval(iv);var q=indexedDB.open("magen-cloud",1);q.onupgradeneeded=function(){q.result.createObjectStore("pending");};q.onsuccess=function(){var st=q.result.transaction("pending","readwrite").objectStore("pending"),g=st.get("doc");g.onsuccess=function(){var r=g.result;if(!r||r.app!==c.app)return;st.delete("doc");if(Date.now()-r.at>600000||!r.files||!r.files.length)return;setTimeout(function(){var dt=new DataTransfer();(inp.multiple?r.files:r.files.slice(0,1)).forEach(function(f){dt.items.add(f);});inp.files=dt.files;inp.dispatchEvent(new Event("change",{bubbles:true}));},800);};};},300);}'
			. 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",handoff);else handoff();'
			. '})(' . wp_json_encode( $cfg ) . ');';
	}

	private static function respond( $res, $s, $t ) {
		list( $code, $hdrs, $body ) = $res;
		status_header( $code );
		$ctype = '';
		$pass  = array( 'content-type', 'cache-control', 'expires', 'last-modified', 'etag', 'content-disposition', 'content-range', 'accept-ranges', 'location', 'x-wp-total', 'x-wp-totalpages', 'allow', 'vary' );
		foreach ( $hdrs as $h ) {
			list( $k, $v ) = $h;
			if ( ! in_array( $k, $pass, true ) ) {
				continue; // set-cookie, server, x-powered-by, link (wp-json) and the rest stay on the hub.
			}
			if ( 'content-type' === $k ) {
				$ctype = strtolower( $v );
			}
			if ( 'location' === $k ) {
				$v = self::rewrite( $v );
				if ( 0 !== strpos( $v, self::base() ) && 0 !== strpos( $v, '/' ) ) {
					$v = Magen_Cloud::app_url(); // Never send the browser outside the mirror.
				} elseif ( 0 === strpos( $v, '/' ) && 0 !== strpos( $v, (string) wp_parse_url( self::base(), PHP_URL_PATH ) ) ) {
					$v = self::base() . $v;
				}
			}
			header( ucwords( $k, '-' ) . ': ' . $v, false );
		}
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: same-origin' );
		header( 'X-Content-Type-Options: nosniff' );
		if ( preg_match( '#^(text/|application/(javascript|x-javascript|json|ld\+json|xml)|image/svg)#', $ctype ) ) {
			$body = self::rewrite( $body );
			if ( 0 === strpos( $ctype, 'text/html' ) && false !== stripos( $body, '<body' ) ) {
				$body = preg_replace( '#<meta name=["\']generator["\'][^>]*>|<link rel=["\'](https://api\.w\.org/|EditURI|wlwmanifest|shortlink|pingback)["\'][^>]*>#i', '', $body );
				$body = preg_replace( '#(<body[^>]*>)#i', '$1' . self::bar( $s, $t ), $body, 1 );
			}
		}
		header( 'Content-Length: ' . strlen( $body ) );
		echo $body; // phpcs:ignore -- proxied answer of the hub.
	}
}
