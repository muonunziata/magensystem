<?php
/**
 * MAGEN security layer, shared by MAGEN Portal (site 1) and MAGEN Hub (site 2). The same file ships in both
 * plugins (herramientas/empaquetar.sh checks they are identical); the first copy loaded wins.
 *
 * - Two-step verification (TOTP, RFC 6238) for staff, with recovery codes. Forced enrollment at sign-in.
 * - Sign-in lockout per IP and per account, with alert emails. Generic sign-in errors.
 * - Strong passwords (staff: 12+ characters, 3 kinds; clients: 10+, letters and numbers), common ones refused.
 * - Sign-out after inactivity (server side, plus a small timer in the page).
 * - Security headers (HSTS on HTTPS, nosniff, frame, referrer, permissions, CSP base).
 * - Hardening: no XML-RPC, no user enumeration, no file editor, no WordPress version in the page.
 * - Hidden site mode (operational hub): noindex, robots.txt closed, REST closed to anonymous visitors except the
 *   MAGEN API, optional IP allowlist for wp-login, wp-admin and the console.
 * - Every event goes to the plugin's audit log.
 * Emergency switches for wp-config.php: MAGEN_DISABLE_2FA (true) and MAGEN_SECURITY_OFF (true).
 *
 * @package MagenSecurity
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Magen_Security' ) ) :

class Magen_Security {

	const VERSION = '1.0.1';
	const OPT     = 'magen_security';
	const COOKIE  = 'magen_2fa';

	private static $cfg  = array();
	private static $done = false;

	/**
	 * $args: staff_caps (array), log (callable $action, $detail), url (plugin URL, ends with /), hidden (bool),
	 * idle_redirect (callable, URL for clients after an idle sign-out), name (shown in emails).
	 */
	public static function init( $args ) {
		if ( self::$done ) { // Two MAGEN plugins on one site: merge the staff capabilities.
			self::$cfg['staff_caps'] = array_unique( array_merge( self::$cfg['staff_caps'], (array) ( $args['staff_caps'] ?? array() ) ) );
			self::$cfg['hidden']     = self::$cfg['hidden'] || ! empty( $args['hidden'] );
			return;
		}
		self::$done = true;
		self::$cfg  = wp_parse_args( $args, array(
			'staff_caps'    => array( 'manage_options' ),
			'log'           => null,
			'url'           => '',
			'hidden'        => false,
			'idle_redirect' => null,
			'name'          => 'MAGEN',
		) );
		if ( defined( 'MAGEN_SECURITY_OFF' ) && MAGEN_SECURITY_OFF ) {
			return;
		}
		$s = self::settings();

		// Sign-in: lockout, 2FA, alerts.
		add_filter( 'authenticate', array( __CLASS__, 'check_lock' ), 99, 3 );
		add_filter( 'authenticate', array( __CLASS__, 'second_step' ), 100, 3 );
		add_action( 'wp_login_failed', array( __CLASS__, 'login_failed' ), 10, 1 );
		add_action( 'wp_login', array( __CLASS__, 'login_ok' ), 10, 2 );
		add_action( 'login_form_magen_2fa', array( __CLASS__, 'screen_2fa' ) );
		add_filter( 'login_errors', array( __CLASS__, 'generic_error' ) );
		add_filter( 'auth_cookie_expiration', array( __CLASS__, 'cookie_life' ), 10, 3 );

		// Passwords.
		add_action( 'user_profile_update_errors', array( __CLASS__, 'profile_password' ), 10, 3 );
		add_action( 'validate_password_reset', array( __CLASS__, 'reset_password' ), 10, 2 );

		// Inactivity.
		add_action( 'init', array( __CLASS__, 'idle_check' ), 1 );
		add_action( 'wp_ajax_magen_sec_ping', array( __CLASS__, 'ping' ) );
		add_action( 'wp_footer', array( __CLASS__, 'idle_script' ), 99 );
		add_action( 'admin_footer', array( __CLASS__, 'idle_script' ), 99 );

		// Headers and hardening.
		if ( $s['headers'] ) {
			add_action( 'send_headers', array( __CLASS__, 'headers' ) );
			add_action( 'admin_init', array( __CLASS__, 'headers' ) );
			add_action( 'login_init', array( __CLASS__, 'headers' ) );
		}
		if ( $s['harden'] ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_action( 'init', array( __CLASS__, 'no_xmlrpc' ), 0 );
			add_filter( 'xmlrpc_methods', '__return_empty_array' );
			add_filter( 'wp_headers', array( __CLASS__, 'drop_pingback' ) );
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
			add_action( 'template_redirect', array( __CLASS__, 'no_author_scan' ), 0 );
			add_filter( 'rest_endpoints', array( __CLASS__, 'hide_users_endpoint' ) );
			add_filter( 'map_meta_cap', array( __CLASS__, 'no_file_editor' ), 10, 2 );
		}

		// Hidden site (operational hub).
		add_action( 'init', array( __CLASS__, 'ip_gate' ), 0 );
		if ( self::$cfg['hidden'] ) {
			add_filter( 'wp_robots', array( __CLASS__, 'robots_meta' ), 99 );
			add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 99 );
			add_filter( 'rest_authentication_errors', array( __CLASS__, 'private_rest' ), 99 );
		}

		// Settings and per-user 2FA reset.
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_magen_security_save', array( __CLASS__, 'save' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'profile_box' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'profile_box' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'profile_reset' ) );
	}

	/* ----------------------------------------------------------------- settings */

	public static function defaults() {
		return array(
			'twofa'         => 1,   // Required for staff.
			'lock_attempts' => 5,
			'lock_minutes'  => 15,
			'idle_staff'    => 30,
			'idle_client'   => 60,
			'headers'       => 1,
			'harden'        => 1,
			'alerts'        => 1,
			'alert_email'   => '',
			'panel_ips'     => '',
		);
	}

	public static function settings() {
		$s = get_option( self::OPT, array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
	}

	private static function log( $action, $detail = '' ) {
		if ( is_callable( self::$cfg['log'] ) ) {
			call_user_func( self::$cfg['log'], $action, $detail );
		}
	}

	public static function ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/** Staff = any of the configured capabilities (admin, MAGEN Admin roles, hub operators). */
	public static function is_staff( $user ) {
		$user = $user instanceof WP_User ? $user : get_userdata( (int) $user );
		if ( ! $user || ! $user->exists() ) {
			return false;
		}
		foreach ( self::$cfg['staff_caps'] as $cap ) {
			if ( user_can( $user, $cap ) ) {
				return true;
			}
		}
		return false;
	}

	public static function requires_2fa( $user ) {
		if ( defined( 'MAGEN_DISABLE_2FA' ) && MAGEN_DISABLE_2FA ) {
			return false;
		}
		$on = self::settings()['twofa'] && self::is_staff( $user );
		return (bool) apply_filters( 'magen_security_requires_2fa', $on, $user );
	}

	/* --------------------------------------------------------------- encryption */

	private static function key() {
		$base = defined( 'MAGEN_PORTAL_KEY' ) ? MAGEN_PORTAL_KEY : ( defined( 'AUTH_KEY' ) ? AUTH_KEY : wp_salt( 'auth' ) );
		return hash( 'sha256', 'magen-security|' . $base, true );
	}

	/** Encrypts a short string (sodium secretbox). Values already sealed are returned unchanged. */
	public static function seal( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain || 0 === strpos( $plain, 'enc1:' ) || ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return $plain;
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return 'enc1:' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) );
	}

	public static function open( $value ) {
		$value = (string) $value;
		if ( 0 !== strpos( $value, 'enc1:' ) ) {
			return $value;
		}
		$raw = base64_decode( substr( $value, 5 ), true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$out = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );
		return false === $out ? '' : $out;
	}

	/* --------------------------------------------------------------------- TOTP */

	private static function b32_encode( $bin ) {
		$alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$bits  = '';
		foreach ( str_split( $bin ) as $c ) {
			$bits .= str_pad( decbin( ord( $c ) ), 8, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 5 ) as $chunk ) {
			$out .= $alpha[ bindec( str_pad( $chunk, 5, '0' ) ) ];
		}
		return $out;
	}

	private static function b32_decode( $s ) {
		$alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$bits  = '';
		foreach ( str_split( strtoupper( preg_replace( '/[^A-Za-z2-7]/', '', $s ) ) ) as $c ) {
			$bits .= str_pad( decbin( strpos( $alpha, $c ) ), 5, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 8 ) as $byte ) {
			if ( 8 === strlen( $byte ) ) {
				$out .= chr( bindec( $byte ) );
			}
		}
		return $out;
	}

	public static function totp( $secret_b32, $step ) {
		$h   = hash_hmac( 'sha1', pack( 'N2', 0, $step ), self::b32_decode( $secret_b32 ), true );
		$o   = ord( $h[19] ) & 0xf;
		$num = ( ( ord( $h[ $o ] ) & 0x7f ) << 24 ) | ( ord( $h[ $o + 1 ] ) << 16 ) | ( ord( $h[ $o + 2 ] ) << 8 ) | ord( $h[ $o + 3 ] );
		return str_pad( (string) ( $num % 1000000 ), 6, '0', STR_PAD_LEFT );
	}

	/** Returns the matched time step, or 0. A window of ±1 step (30 s) absorbs clock drift. */
	private static function totp_match( $secret_b32, $code, $last_step = 0 ) {
		$code = preg_replace( '/\D/', '', (string) $code );
		// Without a readable secret nothing may match: the code of an empty key can be computed by anyone.
		if ( 6 !== strlen( $code ) || '' === (string) $secret_b32 || strlen( self::b32_decode( $secret_b32 ) ) < 16 ) {
			return 0;
		}
		$now = (int) floor( time() / 30 );
		for ( $i = -1; $i <= 1; $i++ ) {
			$step = $now + $i;
			if ( $step > $last_step && hash_equals( self::totp( $secret_b32, $step ), $code ) ) {
				return $step;
			}
		}
		return 0;
	}

	public static function has_2fa( $uid ) {
		return '' !== (string) get_user_meta( $uid, 'magen_2fa_secret', true );
	}

	/* ----------------------------------------------------------- sign-in checks */

	private static function lock_key( $what ) {
		return 'magen_sec_' . md5( $what );
	}

	private static function locked( $username ) {
		$ip = self::ip();
		return get_transient( self::lock_key( 'lock|ip|' . $ip ) ) || ( $username && get_transient( self::lock_key( 'lock|u|' . strtolower( $username ) ) ) );
	}

	public static function check_lock( $user, $username, $password ) {
		if ( ( $username || $password ) && self::locked( (string) $username ) ) {
			$m = self::settings()['lock_minutes'];
			return new WP_Error( 'magen_locked', sprintf( self::t( 'Demasiados intentos fallidos. Por seguridad, espera %d minutos e inténtalo de nuevo.' ), $m ) );
		}
		return $user;
	}

	/** Counts a failure; at the limit locks the IP (and the account name, at twice the limit) and sends an alert. */
	public static function login_failed( $username, $why = 'password' ) {
		if ( 'password' === $why && self::locked( (string) $username ) ) {
			return; // Already locked: the refusal is not a new attempt.
		}
		$s   = self::settings();
		$ip  = self::ip();
		$max = max( 3, (int) $s['lock_attempts'] );
		$ttl = max( 5, (int) $s['lock_minutes'] ) * MINUTE_IN_SECONDS;
		$k   = self::lock_key( 'fail|ip|' . $ip );
		$n   = (int) get_transient( $k ) + 1;
		set_transient( $k, $n, $ttl );
		$ku = self::lock_key( 'fail|u|' . strtolower( (string) $username ) );
		$nu = (int) get_transient( $ku ) + 1;
		set_transient( $ku, $nu, $ttl );
		self::log( '2fa' === $why ? 'sec_2fa_fail' : 'sec_login_fail', sprintf( '%s · IP %s · intento %d', $username, $ip, $n ) );
		if ( $n >= $max && ! get_transient( self::lock_key( 'lock|ip|' . $ip ) ) ) {
			set_transient( self::lock_key( 'lock|ip|' . $ip ), 1, $ttl );
			self::log( 'sec_lockout', sprintf( 'IP %s bloqueada %d min (último usuario: %s)', $ip, $ttl / 60, $username ) );
			self::alert( 'Bloqueo por intentos fallidos', sprintf( "Se bloqueó la IP %s durante %d minutos tras %d intentos fallidos.\nÚltimo usuario probado: %s\nSitio: %s", $ip, $ttl / 60, $n, $username, home_url() ) );
		}
		if ( $username && $nu >= $max * 2 && ! get_transient( self::lock_key( 'lock|u|' . strtolower( $username ) ) ) ) {
			set_transient( self::lock_key( 'lock|u|' . strtolower( $username ) ), 1, $ttl );
			self::log( 'sec_lockout', sprintf( 'Cuenta %s bloqueada %d min (intentos desde varias IP)', $username, $ttl / 60 ) );
			self::alert( 'Cuenta bloqueada por intentos fallidos', sprintf( "La cuenta %s recibió %d intentos fallidos desde varias conexiones y quedó bloqueada %d minutos.\nSitio: %s", $username, $nu, $ttl / 60, home_url() ) );
		}
	}

	public static function generic_error( $msg ) {
		global $errors;
		if ( $errors instanceof WP_Error ) {
			$codes = $errors->get_error_codes();
			if ( array_intersect( $codes, array( 'invalid_username', 'invalid_email', 'incorrect_password' ) ) ) {
				return '<strong>' . esc_html( self::t( 'Error' ) ) . '</strong>: ' . esc_html( self::t( 'Usuario o contraseña incorrectos.' ) );
			}
		}
		return $msg;
	}

	/** Staff sessions are shorter: 12 hours, or 3 days with "remember me" (WordPress: 2 and 14 days). */
	public static function cookie_life( $seconds, $user_id, $remember ) {
		if ( self::is_staff( $user_id ) ) {
			return $remember ? 3 * DAY_IN_SECONDS : 12 * HOUR_IN_SECONDS;
		}
		return $seconds;
	}

	/** After a correct password: staff go to the second step instead of being signed in. */
	public static function second_step( $user, $username, $password ) {
		if ( ! $user instanceof WP_User || ! self::requires_2fa( $user ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $user;
		}
		if ( wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return new WP_Error( 'magen_2fa', self::t( 'Esta cuenta usa verificación en dos pasos: entra desde la página de inicio de sesión.' ) );
		}
		$token = wp_generate_password( 40, false, false );
		$req   = isset( $_REQUEST['redirect_to'] ) ? wp_unslash( $_REQUEST['redirect_to'] ) : ''; // phpcs:ignore
		set_transient( 'magen_2fa_' . hash( 'sha256', $token ), array(
			'uid'      => $user->ID,
			'remember' => ! empty( $_POST['rememberme'] ) || ! empty( $_POST['remember'] ), // phpcs:ignore
			'redirect' => wp_validate_redirect( $req, '' ),
			'tries'    => 0,
			'secret'   => '', // Enrollment secret, until confirmed.
			'codes'    => array(),
			'ip'       => self::ip(),
		), 10 * MINUTE_IN_SECONDS );
		setcookie( self::COOKIE, $token, array( 'expires' => time() + 10 * MINUTE_IN_SECONDS, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'domain' => COOKIE_DOMAIN, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
		wp_safe_redirect( add_query_arg( 'action', 'magen_2fa', wp_login_url() ) );
		exit;
	}

	private static function pending() {
		$token = isset( $_COOKIE[ self::COOKIE ] ) ? preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : ''; // phpcs:ignore
		if ( strlen( $token ) < 30 ) {
			return array( null, '' );
		}
		$p = get_transient( 'magen_2fa_' . hash( 'sha256', $token ) );
		return array( is_array( $p ) && $p['ip'] === self::ip() ? $p : null, $token );
	}

	private static function end_pending( $token ) {
		delete_transient( 'magen_2fa_' . hash( 'sha256', $token ) );
		setcookie( self::COOKIE, '', array( 'expires' => time() - 3600, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'domain' => COOKIE_DOMAIN, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
	}

	private static function recovery_codes() {
		$codes = array();
		for ( $i = 0; $i < 8; $i++ ) {
			$raw     = strtolower( self::b32_encode( random_bytes( 5 ) ) );
			$codes[] = substr( $raw, 0, 4 ) . '-' . substr( $raw, 4, 4 );
		}
		return $codes;
	}

	private static function use_recovery( $uid, $code ) {
		$code  = strtolower( preg_replace( '/[^a-z2-7]/i', '', (string) $code ) );
		$saved = (array) get_user_meta( $uid, 'magen_2fa_recovery', true );
		foreach ( $saved as $i => $hash ) {
			if ( 8 === strlen( $code ) && wp_check_password( $code, $hash ) ) {
				unset( $saved[ $i ] );
				update_user_meta( $uid, 'magen_2fa_recovery', array_values( $saved ) );
				return count( $saved );
			}
		}
		return -1;
	}

	/** wp-login.php?action=magen_2fa: code entry, or enrollment (QR + confirm + recovery codes). */
	public static function screen_2fa() {
		list( $p, $token ) = self::pending();
		if ( ! $p ) {
			wp_safe_redirect( add_query_arg( 'magen_2fa', 'caducado', wp_login_url() ) );
			exit;
		}
		$user  = get_userdata( $p['uid'] );
		$error = '';
		$key   = 'magen_2fa_' . hash( 'sha256', $token );
		$enrol = ! self::has_2fa( $user->ID );
		if ( $enrol && '' === $p['secret'] ) {
			$p['secret'] = self::b32_encode( random_bytes( 20 ) );
			set_transient( $key, $p, 10 * MINUTE_IN_SECONDS );
		}

		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore
			if ( ! isset( $_POST['_magen2fa'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_magen2fa'] ) ), 'magen_2fa|' . $p['uid'] ) ) { // phpcs:ignore
				$error = self::t( 'La página caducó. Recárgala e inténtalo de nuevo.' );
			} elseif ( ! empty( $_POST['magen_done'] ) && $p['codes'] ) { // phpcs:ignore
				return self::finish( $user, $p, $token, 'sec_2fa_enrolled' );
			} else {
				$code = sanitize_text_field( wp_unslash( $_POST['magen_code'] ?? '' ) ); // phpcs:ignore
				if ( $enrol ) {
					$step = self::totp_match( $p['secret'], $code );
					if ( $step ) {
						$codes = self::recovery_codes();
						update_user_meta( $user->ID, 'magen_2fa_secret', self::seal( $p['secret'] ) );
						update_user_meta( $user->ID, 'magen_2fa_last', $step );
						update_user_meta( $user->ID, 'magen_2fa_recovery', array_map( function ( $c ) { return wp_hash_password( str_replace( '-', '', $c ) ); }, $codes ) );
						$p['codes'] = $codes;
						set_transient( $key, $p, 10 * MINUTE_IN_SECONDS );
						self::log( 'sec_2fa_enrolled', $user->user_login );
					} else {
						$error = self::t( 'El código no es correcto. Revisa que la hora de tu teléfono sea automática.' );
					}
				} else {
					$secret = self::open( get_user_meta( $user->ID, 'magen_2fa_secret', true ) ); // '' if the site keys changed.
					$step   = self::totp_match( $secret, $code, (int) get_user_meta( $user->ID, 'magen_2fa_last', true ) );
					if ( $step ) {
						update_user_meta( $user->ID, 'magen_2fa_last', $step );
						return self::finish( $user, $p, $token, 'sec_2fa_ok' );
					}
					$left = self::use_recovery( $user->ID, $code );
					if ( $left >= 0 ) {
						self::log( 'sec_2fa_recovery', sprintf( '%s · quedan %d códigos', $user->user_login, $left ) );
						self::alert( 'Se usó un código de recuperación', sprintf( "%s entró con un código de recuperación (quedan %d).\nIP: %s\nSitio: %s", $user->user_login, $left, self::ip(), home_url() ), $user->user_email );
						return self::finish( $user, $p, $token, 'sec_2fa_ok' );
					}
					$error = '' === $secret
						? self::t( 'Las claves del sitio cambiaron y tu app ya no sirve. Usa un código de recuperación o pide al administrador que restablezca tu verificación.' )
						: self::t( 'El código no es correcto.' );
				}
				if ( $error ) {
					$p['tries']++;
					self::login_failed( $user->user_login, '2fa' );
					if ( $p['tries'] >= 5 ) {
						self::end_pending( $token );
						self::alert( 'Cinco códigos de verificación incorrectos', sprintf( "Alguien con la contraseña correcta de %s falló 5 veces el código de verificación.\nIP: %s\nSi no fuiste tú, cambia la contraseña.\nSitio: %s", $user->user_login, self::ip(), home_url() ), $user->user_email );
						wp_safe_redirect( add_query_arg( 'magen_2fa', 'caducado', wp_login_url() ) );
						exit;
					}
					set_transient( $key, $p, 10 * MINUTE_IN_SECONDS );
				}
			}
		}

		$wp_error = new WP_Error();
		if ( $error ) {
			$wp_error->add( 'magen_2fa', esc_html( $error ) );
		}
		login_header( self::t( 'Verificación en dos pasos' ), '', $wp_error );
		$nonce = wp_nonce_field( 'magen_2fa|' . $p['uid'], '_magen2fa', false, false );
		echo '<form name="magen2fa" id="loginform" method="post" action="' . esc_url( add_query_arg( 'action', 'magen_2fa', wp_login_url() ) ) . '">' . $nonce; // phpcs:ignore
		if ( $p['codes'] ) {
			echo '<p><strong>' . esc_html( self::t( 'Listo. Guarda estos códigos de recuperación' ) ) . '</strong></p><p>' . esc_html( self::t( 'Cada uno sirve una sola vez si pierdes el teléfono. No los volveremos a mostrar.' ) ) . '</p>';
			echo '<pre class="magen-codes" style="font-size:16px;line-height:1.7;background:#f3f6fa;padding:12px;border-radius:6px;text-align:center">' . esc_html( implode( "\n", $p['codes'] ) ) . '</pre>';
			echo '<input type="hidden" name="magen_done" value="1"><p class="submit"><button type="submit" class="button button-primary button-large" style="width:100%">' . esc_html( self::t( 'Ya los guardé, continuar' ) ) . '</button></p>';
		} elseif ( $enrol ) {
			$uri = 'otpauth://totp/' . rawurlencode( self::$cfg['name'] . ':' . $user->user_email ) . '?secret=' . $p['secret'] . '&issuer=' . rawurlencode( self::$cfg['name'] ) . '&digits=6&period=30';
			echo '<p><strong>' . esc_html( self::t( 'Activa la verificación en dos pasos' ) ) . '</strong></p>';
			echo '<p>' . esc_html( self::t( 'Tu cuenta tiene acceso interno, así que necesita un segundo paso. Escanea el código con Google Authenticator, Microsoft Authenticator, 1Password o similar, y escribe el código de 6 cifras.' ) ) . '</p>';
			echo '<div id="magen-qr" data-uri="' . esc_attr( $uri ) . '" style="display:flex;justify-content:center;margin:14px 0"></div>';
			echo '<p style="font-size:12px;text-align:center">' . esc_html( self::t( 'O escribe esta clave en la app:' ) ) . '<br><code style="font-size:13px;word-break:break-all">' . esc_html( trim( chunk_split( $p['secret'], 4, ' ' ) ) ) . '</code></p>';
		} else {
			echo '<p>' . esc_html( self::t( 'Escribe el código de 6 cifras de tu app de autenticación. Si perdiste el teléfono, usa uno de tus códigos de recuperación.' ) ) . '</p>';
		}
		if ( ! $p['codes'] ) {
			echo '<p><label for="magen_code">' . esc_html( self::t( 'Código' ) ) . '</label><input type="text" name="magen_code" id="magen_code" class="input" inputmode="numeric" autocomplete="one-time-code" autofocus required maxlength="12" style="letter-spacing:.3em;font-size:22px;text-align:center"></p>';
			echo '<p class="submit"><button type="submit" class="button button-primary button-large" style="width:100%">' . esc_html( self::t( 'Verificar' ) ) . '</button></p>';
		}
		echo '</form>';
		if ( $enrol && ! $p['codes'] && self::$cfg['url'] ) {
			echo '<script src="' . esc_url( self::$cfg['url'] . 'assets/vendor/qrcode.js?ver=1.4.4' ) . '"></script>'; // phpcs:ignore
			echo '<script>(function(){var el=document.getElementById("magen-qr");if(!el||!window.qrcode)return;var q=qrcode(0,"M");q.addData(el.getAttribute("data-uri"));q.make();el.innerHTML=q.createSvgTag({cellSize:5,margin:2,scalable:false});})();</script>';
		}
		login_footer( 'magen_code' );
		exit;
	}

	private static function finish( $user, $p, $token, $action ) {
		self::end_pending( $token );
		if ( 'sec_2fa_ok' === $action ) {
			self::log( 'sec_2fa_ok', $user->user_login );
		}
		wp_set_auth_cookie( $user->ID, ! empty( $p['remember'] ), is_ssl() );
		do_action( 'wp_login', $user->user_login, $user );
		$to = $p['redirect'] ? $p['redirect'] : apply_filters( 'login_redirect', admin_url(), '', $user );
		wp_safe_redirect( $to );
		exit;
	}

	/** Successful sign-in: clear failures, start the activity clock, alert on a new IP for staff. */
	public static function login_ok( $login, $user ) {
		delete_transient( self::lock_key( 'fail|ip|' . self::ip() ) );
		delete_transient( self::lock_key( 'fail|u|' . strtolower( $login ) ) );
		update_user_meta( $user->ID, 'magen_last_seen', time() );
		if ( ! self::is_staff( $user ) ) {
			return;
		}
		self::log( 'sec_login_ok', sprintf( '%s · IP %s', $login, self::ip() ) );
		$known = (array) get_user_meta( $user->ID, 'magen_known_ips', true );
		$ip    = self::ip();
		if ( $ip && ! in_array( $ip, $known, true ) ) {
			if ( $known ) { // Not on the very first sign-in.
				self::log( 'sec_new_ip', sprintf( '%s · IP %s', $login, $ip ) );
				self::alert( 'Nuevo inicio de sesión', sprintf( "Hola %s,\n\nSe inició sesión en tu cuenta desde una conexión nueva.\nIP: %s\nNavegador: %s\nFecha: %s\n\nSi fuiste tú, no hagas nada. Si no, cambia tu contraseña y avisa al administrador.\n%s", $user->display_name, $ip, sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ), wp_date( 'Y-m-d H:i' ), home_url() ), $user->user_email, false ); // phpcs:ignore
			}
			array_unshift( $known, $ip );
			update_user_meta( $user->ID, 'magen_known_ips', array_slice( array_values( array_unique( $known ) ), 0, 10 ) );
		}
	}

	private static function alert( $subject, $body, $to = '', $admin_copy = true ) {
		$s = self::settings();
		if ( ! $s['alerts'] ) {
			return;
		}
		$admin = is_email( $s['alert_email'] ) ? $s['alert_email'] : get_option( 'admin_email' );
		$list  = array_filter( array_unique( array( $to, $admin_copy ? $admin : '' ) ) );
		$k     = self::lock_key( 'alert|' . $subject . '|' . implode( ',', $list ) . '|' . self::ip() );
		if ( get_transient( $k ) ) {
			return; // One alert of each kind per hour and IP.
		}
		set_transient( $k, 1, HOUR_IN_SECONDS );
		foreach ( $list as $addr ) {
			wp_mail( $addr, '[' . self::$cfg['name'] . '] ' . $subject, $body );
		}
	}

	/* ---------------------------------------------------------------- passwords */

	private static function common() {
		return array( 'password', 'contraseña', 'contrasena', '123456', '12345678', '123456789', '1234567890', 'qwerty', 'qwertyuiop', 'abc123', '111111', '000000', 'iloveyou', 'admin', 'welcome', 'bienvenido', 'magen', 'magenfold', 'letmein', 'monkey', 'dragon', 'football', 'baseball', 'sunshine', 'princess', 'passw0rd', 'p@ssw0rd', 'venezuela', 'caracas' );
	}

	/** Returns '' when the password is fine, otherwise the message (Spanish master text; translated by the caller). */
	public static function password_problem( $pass, $staff, $user_words = array() ) {
		$pass = (string) $pass;
		$min  = $staff ? 12 : 10;
		if ( strlen( $pass ) < $min ) {
			return $staff ? 'La contraseña del equipo debe tener al menos 12 caracteres.' : 'La contraseña debe tener al menos 10 caracteres.';
		}
		$kinds = (int) preg_match( '/[a-z]/', $pass ) + (int) preg_match( '/[A-Z]/', $pass ) + (int) preg_match( '/\d/', $pass ) + (int) preg_match( '/[^A-Za-z0-9]/', $pass );
		if ( $staff && $kinds < 3 ) {
			return 'Combina al menos tres de estos: minúsculas, mayúsculas, números y símbolos.';
		}
		if ( ! $staff && ( ! preg_match( '/[A-Za-z]/', $pass ) || ! preg_match( '/\d/', $pass ) ) ) {
			return 'La contraseña debe combinar letras y números.';
		}
		$low = strtolower( $pass );
		foreach ( self::common() as $w ) {
			if ( false !== strpos( $low, $w ) && strlen( $w ) >= strlen( $low ) - 4 ) {
				return 'Esa contraseña es demasiado común. Elige otra.';
			}
		}
		if ( preg_match( '/^(.)\1+$/', $pass ) ) {
			return 'Esa contraseña es demasiado común. Elige otra.';
		}
		foreach ( $user_words as $w ) {
			$w = strtolower( (string) $w );
			if ( strlen( $w ) >= 4 && false !== strpos( $low, $w ) ) {
				return 'La contraseña no puede contener tu nombre ni tu correo.';
			}
		}
		return '';
	}

	private static function words_of( $user ) {
		if ( ! $user ) {
			return array();
		}
		$mail = isset( $user->user_email ) ? strstr( $user->user_email, '@', true ) : '';
		return array_filter( array( $user->user_login ?? '', $mail, $user->first_name ?? '', $user->last_name ?? '' ) );
	}

	public static function profile_password( $errors, $update, $user ) {
		if ( empty( $user->user_pass ) || empty( $_POST['pass1'] ) ) { // phpcs:ignore
			return;
		}
		$staff = $update ? self::is_staff( $user->ID ) : ( ! empty( $user->role ) && 'subscriber' !== $user->role );
		$msg   = self::password_problem( $user->user_pass, $staff, self::words_of( $user ) );
		if ( $msg ) {
			$errors->add( 'magen_weak', self::t( $msg ) );
		}
	}

	public static function reset_password( $errors, $user ) {
		if ( ! $user instanceof WP_User || empty( $_POST['pass1'] ) ) { // phpcs:ignore
			return;
		}
		$msg = self::password_problem( wp_unslash( $_POST['pass1'] ), self::is_staff( $user ), self::words_of( $user ) ); // phpcs:ignore
		if ( $msg ) {
			$errors->add( 'magen_weak', self::t( $msg ) );
		}
	}

	/* --------------------------------------------------------------- inactivity */

	private static function idle_minutes( $uid ) {
		$s = self::settings();
		return (int) ( self::is_staff( $uid ) ? $s['idle_staff'] : $s['idle_client'] );
	}

	public static function idle_check() {
		$uid = get_current_user_id();
		if ( ! $uid || ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) {
			return;
		}
		$mins = self::idle_minutes( $uid );
		if ( $mins <= 0 ) {
			return;
		}
		$last = (int) get_user_meta( $uid, 'magen_last_seen', true );
		if ( $last && time() - $last > $mins * MINUTE_IN_SECONDS ) {
			$staff = self::is_staff( $uid );
			self::log( 'sec_idle_logout', sprintf( 'Usuario #%d tras %d min sin actividad', $uid, $mins ) );
			delete_user_meta( $uid, 'magen_last_seen' );
			wp_logout();
			if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
				wp_send_json_error( array( 'idle' => true ), 401 );
			}
			$to = ( ! $staff && is_callable( self::$cfg['idle_redirect'] ) ) ? call_user_func( self::$cfg['idle_redirect'] ) : add_query_arg( 'magen_idle', '1', wp_login_url() );
			wp_safe_redirect( $to );
			exit;
		}
		// The WordPress heartbeat is not activity (it would keep an abandoned tab signed in).
		$heartbeat = wp_doing_ajax() && isset( $_POST['action'] ) && 'heartbeat' === $_POST['action']; // phpcs:ignore
		if ( ! $heartbeat && time() - $last > 60 ) {
			update_user_meta( $uid, 'magen_last_seen', time() );
		}
	}

	public static function ping() {
		check_ajax_referer( 'magen_sec_ping' );
		wp_send_json_success( array( 'ok' => 1 ) );
	}

	/** Reports real activity (mouse, keys, touch) at most every 2 minutes, and reloads once the limit is reached. */
	public static function idle_script() {
		$uid = get_current_user_id();
		if ( ! $uid || self::idle_minutes( $uid ) <= 0 ) {
			return;
		}
		$cfg = array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'magen_sec_ping' ),
			'mins'  => self::idle_minutes( $uid ),
		);
		echo '<script>(function(c){var last=Date.now(),sent=Date.now();function act(){last=Date.now();if(last-sent>120000){sent=last;var f=new FormData();f.append("action","magen_sec_ping");f.append("_ajax_nonce",c.nonce);fetch(c.ajax,{method:"POST",body:f,credentials:"same-origin"}).catch(function(){});}}'
			. '["mousemove","keydown","click","touchstart","scroll"].forEach(function(e){addEventListener(e,act,{passive:true});});'
			. 'setInterval(function(){if(Date.now()-last>c.mins*60000+5000)location.reload();},30000);})(' . wp_json_encode( $cfg ) . ');</script>'; // phpcs:ignore
	}

	/* --------------------------------------------------------- headers, harden */

	public static function headers() {
		if ( headers_sent() ) {
			return;
		}
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( 'Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()' );
		header( 'Cross-Origin-Opener-Policy: same-origin-allow-popups' );
		$csp = "frame-ancestors 'self'; base-uri 'self'; object-src 'none'";
		if ( did_action( 'login_init' ) || is_admin() ) {
			$csp .= "; form-action 'self'";
		}
		header( 'Content-Security-Policy: ' . apply_filters( 'magen_security_csp', $csp ) );
		if ( is_ssl() ) {
			header( 'Strict-Transport-Security: max-age=31536000; includeSubDomains' );
		}
		if ( is_user_logged_in() && ! is_admin() ) {
			header( 'Cache-Control: no-store, private', false );
		}
	}

	/** XML-RPC answers nothing at all (it is a common door for password guessing). */
	public static function no_xmlrpc() {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			status_header( 403 );
			exit( 'Forbidden' );
		}
	}

	public static function drop_pingback( $h ) {
		unset( $h['X-Pingback'] );
		return $h;
	}

	public static function no_author_scan() {
		if ( ! is_user_logged_in() && ( isset( $_GET['author'] ) || is_author() ) ) { // phpcs:ignore
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	public static function hide_users_endpoint( $endpoints ) {
		if ( ! is_user_logged_in() ) {
			foreach ( array_keys( $endpoints ) as $route ) {
				if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
					unset( $endpoints[ $route ] );
				}
			}
		}
		return $endpoints;
	}

	public static function no_file_editor( $caps, $cap ) {
		return in_array( $cap, array( 'edit_plugins', 'edit_themes', 'edit_files' ), true ) ? array( 'do_not_allow' ) : $caps;
	}

	/* ------------------------------------------------------------- hidden site */

	public static function robots_meta( $r ) {
		$r['noindex']  = true;
		$r['nofollow'] = true;
		unset( $r['max-image-preview'] );
		return $r;
	}

	public static function robots_txt() {
		return "User-agent: *\nDisallow: /\n";
	}

	/** Anonymous visitors only reach the MAGEN API (signed). Everything else in /wp-json needs a session. */
	public static function private_rest( $result ) {
		if ( null !== $result || is_user_logged_in() ) {
			return $result;
		}
		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
		foreach ( (array) apply_filters( 'magen_security_public_rest', array( '/magen-hub/', '/magen-portal/' ) ) as $prefix ) {
			if ( 0 === strpos( $route, $prefix ) ) {
				return $result;
			}
		}
		return new WP_Error( 'rest_forbidden', 'Forbidden', array( 'status' => 401 ) );
	}

	public static function ip_allowed( $ip, $list ) {
		$items = preg_split( '/[\s,]+/', trim( (string) $list ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $items ) {
			return true;
		}
		foreach ( $items as $it ) {
			if ( $it === $ip ) {
				return true;
			}
			if ( false !== strpos( $it, '/' ) && filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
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

	/** Optional allowlist: wp-login, wp-admin and the staff panels only from the listed IPs (API and admin-ajax excluded). */
	public static function ip_gate() {
		$list = self::settings()['panel_ips'];
		if ( '' === trim( $list ) || ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() || wp_doing_ajax() ) {
			return;
		}
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore
		$paths = (array) apply_filters( 'magen_security_gated_paths', array( 'wp-login.php', '/wp-admin' ) );
		$hit   = false;
		foreach ( $paths as $p ) {
			if ( $p && false !== strpos( $uri, $p ) ) {
				$hit = true;
				break;
			}
		}
		if ( $hit && ! self::ip_allowed( self::ip(), $list ) ) {
			self::log( 'sec_ip_blocked', sprintf( 'IP %s → %s', self::ip(), substr( $uri, 0, 120 ) ) );
			status_header( 403 );
			nocache_headers();
			exit( 'Forbidden' );
		}
	}

	/* ------------------------------------------------------------ settings UI */

	public static function menu() {
		add_options_page( 'Seguridad MAGEN', 'Seguridad MAGEN', 'manage_options', 'magen-security', array( __CLASS__, 'page' ) );
	}

	public static function page() {
		$s   = self::settings();
		$num = function ( $k, $label, $help = '' ) use ( $s ) {
			return '<tr><th><label for="ms-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td><input type="number" min="0" class="small-text" id="ms-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . (int) $s[ $k ] . '"> ' . esc_html( $help ) . '</td></tr>';
		};
		$chk = function ( $k, $label, $help = '' ) use ( $s ) {
			return '<tr><th>' . esc_html( $label ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $k ) . '" value="1"' . checked( 1, (int) $s[ $k ], false ) . '> ' . esc_html( $help ) . '</label></td></tr>';
		};
		echo '<div class="wrap"><h1>Seguridad MAGEN</h1>';
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success"><p>Ajustes guardados.</p></div>';
		}
		if ( defined( 'MAGEN_DISABLE_2FA' ) && MAGEN_DISABLE_2FA ) {
			echo '<div class="notice notice-warning"><p>La verificación en dos pasos está apagada por la constante <code>MAGEN_DISABLE_2FA</code> en wp-config.php. Quítala cuando recuperes el acceso.</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="magen_security_save">';
		wp_nonce_field( 'magen_security_save' );
		echo '<h2>Acceso</h2><table class="form-table">';
		echo $chk( 'twofa', 'Verificación en dos pasos', 'Obligatoria para el administrador y el equipo (app de autenticación + códigos de recuperación)' ); // phpcs:ignore
		echo $num( 'lock_attempts', 'Intentos antes de bloquear', 'por conexión (la cuenta se bloquea al doble, desde cualquier conexión)' ); // phpcs:ignore
		echo $num( 'lock_minutes', 'Minutos de bloqueo' ); // phpcs:ignore
		echo $num( 'idle_staff', 'Cerrar sesión del equipo tras', 'minutos sin actividad (0 = nunca)' ); // phpcs:ignore
		echo $num( 'idle_client', 'Cerrar sesión de clientes tras', 'minutos sin actividad (0 = nunca)' ); // phpcs:ignore
		echo '<tr><th><label for="ms-ips">IP permitidas para entrar</label></th><td><textarea id="ms-ips" name="panel_ips" rows="3" class="large-text code" placeholder="Vacío = cualquier IP. Ej.: 190.202.10.4, 10.0.0.0/24">' . esc_textarea( $s['panel_ips'] ) . '</textarea><p class="description">Limita wp-login, wp-admin y el panel a estas IP. Tu IP ahora: <code>' . esc_html( self::ip() ) . '</code>. Si te quedas fuera, añade <code>define( \'MAGEN_SECURITY_OFF\', true );</code> en wp-config.php.</p></td></tr>';
		echo '</table><h2>Alertas</h2><table class="form-table">';
		echo $chk( 'alerts', 'Avisos por correo', 'Bloqueos, inicio de sesión del equipo desde una conexión nueva, códigos de recuperación usados' ); // phpcs:ignore
		echo '<tr><th><label for="ms-mail">Correo de alertas</label></th><td><input type="email" class="regular-text" id="ms-mail" name="alert_email" value="' . esc_attr( $s['alert_email'] ) . '" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '"></td></tr>';
		echo '</table><h2>Sitio</h2><table class="form-table">';
		echo $chk( 'headers', 'Cabeceras de seguridad', 'HSTS (con HTTPS), nosniff, anti-iframe, Referrer-Policy, Permissions-Policy, CSP base' ); // phpcs:ignore
		echo $chk( 'harden', 'Endurecer WordPress', 'Sin XML-RPC, sin listar usuarios, sin editor de archivos, sin versión de WordPress visible' ); // phpcs:ignore
		echo '<tr><th>Sitio escondido</th><td>' . ( self::$cfg['hidden'] ? '<strong>Sí</strong> (hub operativo): no se indexa, robots.txt cerrado, la API REST solo responde a la API firmada de MAGEN para visitantes sin sesión.' : 'No (sitio público)' ) . '</td></tr>';
		echo '</table>';
		submit_button( 'Guardar' );
		echo '</form></div>';
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Sin permiso', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'magen_security_save' );
		$d   = self::defaults();
		$new = array();
		foreach ( array( 'twofa', 'headers', 'harden', 'alerts' ) as $k ) {
			$new[ $k ] = empty( $_POST[ $k ] ) ? 0 : 1; // phpcs:ignore
		}
		foreach ( array( 'lock_attempts', 'lock_minutes', 'idle_staff', 'idle_client' ) as $k ) {
			$new[ $k ] = isset( $_POST[ $k ] ) ? absint( $_POST[ $k ] ) : $d[ $k ]; // phpcs:ignore
		}
		$new['lock_attempts'] = max( 3, $new['lock_attempts'] );
		$new['lock_minutes']  = max( 5, $new['lock_minutes'] );
		$new['alert_email']   = sanitize_email( wp_unslash( $_POST['alert_email'] ?? '' ) ); // phpcs:ignore
		$ips                  = preg_split( '/[\s,]+/', sanitize_textarea_field( wp_unslash( $_POST['panel_ips'] ?? '' ) ), -1, PREG_SPLIT_NO_EMPTY ); // phpcs:ignore
		$ips                  = array_filter( $ips, function ( $ip ) { return filter_var( preg_replace( '#/\d+$#', '', $ip ), FILTER_VALIDATE_IP ); } );
		if ( $ips && ! self::ip_allowed( self::ip(), implode( ',', $ips ) ) ) {
			$ips[] = self::ip(); // Never lock out the person saving.
		}
		$new['panel_ips'] = implode( ', ', $ips );
		update_option( self::OPT, $new, false );
		self::log( 'sec_settings', wp_json_encode( array_diff_key( $new, array( 'alert_email' => 1 ) ) ) );
		wp_safe_redirect( admin_url( 'options-general.php?page=magen-security&saved=1' ) );
		exit;
	}

	public static function profile_box( $user ) {
		if ( ! self::is_staff( $user ) ) {
			return;
		}
		$on   = self::has_2fa( $user->ID );
		$left = count( (array) get_user_meta( $user->ID, 'magen_2fa_recovery', true ) );
		echo '<h2>Verificación en dos pasos (MAGEN)</h2><table class="form-table"><tr><th>Estado</th><td>';
		echo $on ? 'Activa · quedan ' . (int) $left . ' códigos de recuperación.' : 'Pendiente: se activará en el próximo inicio de sesión.';
		if ( $on && current_user_can( 'manage_options' ) && get_current_user_id() !== $user->ID ) {
			echo '<p><label><input type="checkbox" name="magen_2fa_reset" value="1"> Restablecer (perdió el teléfono): en su próximo inicio de sesión configurará la app de nuevo.</label></p>';
		}
		echo '</td></tr></table>';
	}

	public static function profile_reset( $uid ) {
		if ( ! empty( $_POST['magen_2fa_reset'] ) && current_user_can( 'manage_options' ) && current_user_can( 'edit_user', $uid ) ) { // phpcs:ignore
			self::reset_2fa( $uid );
		}
	}

	public static function reset_2fa( $uid ) {
		delete_user_meta( $uid, 'magen_2fa_secret' );
		delete_user_meta( $uid, 'magen_2fa_recovery' );
		delete_user_meta( $uid, 'magen_2fa_last' );
		$u = get_userdata( $uid );
		self::log( 'sec_2fa_reset', $u ? $u->user_login : '#' . $uid );
	}

	/* ------------------------------------------------------------------ i18n */

	/** Uses the portal dictionaries when MAGEN Portal is there (site 1); Spanish otherwise. */
	public static function t( $s ) {
		// wp-login.php is the staff door: it stays in Spanish, like the panels.
		return class_exists( 'Magen_Portal_I18n' ) && ! did_action( 'login_init' ) ? Magen_Portal_I18n::t( $s ) : $s;
	}
}

endif;
