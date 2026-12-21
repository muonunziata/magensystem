<?php
/**
 * Plugin Name: MAGEN Conector
 * Description: Muestra MAGEN dentro de la web de tu laboratorio. Con la licencia de tu cuenta MAGEN, tu equipo envía casos y descarga los informes sin salir de tu web. El análisis se hace en los servidores de MAGEN: este plugin no contiene la lógica del análisis y deja de funcionar si la licencia se revoca o la cuenta se suspende.
 * Version: 1.0.0
 * Author: MAGEN
 * License: GPL-2.0-or-later
 * Text Domain: magen-conector
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MAGEN_CONECTOR_VERSION', '1.0.0' );

/**
 * Thin client of the MAGEN Cloud API: settings, licence check and a [magen_conector] shortcode.
 */
class Magen_Conector {

	const OPT = 'magen_conector';
	const CAP = 'magen_conector_use';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_magen_conector_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_magen_conector_case', array( __CLASS__, 'send_case' ) );
		add_action( 'admin_post_magen_conector_report', array( __CLASS__, 'report' ) );
		add_shortcode( 'magen_conector', array( __CLASS__, 'shortcode' ) );
	}

	public static function activate() {
		foreach ( array( 'administrator', 'editor' ) as $r ) {
			$role = get_role( $r );
			if ( $role ) {
				$role->add_cap( self::CAP );
			}
		}
	}

	public static function opts() {
		$o = get_option( self::OPT, array() );
		return wp_parse_args( is_array( $o ) ? $o : array(), array( 'server' => 'https://app.magenfold.com', 'key' => '' ) );
	}

	/** Licence stored encrypted with the site's own salt (defining MAGEN_CONECTOR_LICENSE in wp-config.php also works). */
	private static function key() {
		if ( defined( 'MAGEN_CONECTOR_LICENSE' ) && MAGEN_CONECTOR_LICENSE ) {
			return (string) MAGEN_CONECTOR_LICENSE;
		}
		$v = (string) self::opts()['key'];
		if ( 0 === strpos( $v, 'enc1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$raw = base64_decode( substr( $v, 5 ), true );
			$k   = hash( 'sha256', 'magen-conector|' . wp_salt( 'auth' ), true );
			$p   = $raw ? sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $k ) : false;
			return false === $p ? '' : $p;
		}
		return $v;
	}

	private static function enc( $plain ) {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return $plain;
		}
		$n = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return 'enc1:' . base64_encode( $n . sodium_crypto_secretbox( $plain, $n, hash( 'sha256', 'magen-conector|' . wp_salt( 'auth' ), true ) ) );
	}

	private static function url( $route ) {
		$parts = explode( '?', ltrim( $route, '/' ), 2 );
		$url   = add_query_arg( 'rest_route', '/magen-cloud/v1/' . $parts[0], trailingslashit( self::opts()['server'] ) );
		if ( isset( $parts[1] ) ) {
			parse_str( $parts[1], $q );
			$url = add_query_arg( $q, $url );
		}
		return $url;
	}

	private static function headers() {
		return array(
			'Authorization' => 'Bearer ' . self::key(),
			'X-Magen-Site'  => home_url( '/' ),
			'User-Agent'    => 'MAGEN-Conector/' . MAGEN_CONECTOR_VERSION . ' (+' . home_url( '/' ) . ')',
		);
	}

	/** @return array|WP_Error */
	private static function api( $method, $route, $args = array() ) {
		$res = wp_remote_request( self::url( $route ), array_merge( array( 'method' => $method, 'timeout' => 60, 'headers' => self::headers() ), $args ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code >= 300 ) {
			return new WP_Error( 'magen', is_array( $body ) && ! empty( $body['message'] ) ? $body['message'] : 'MAGEN respondió ' . $code . '.' );
		}
		return is_array( $body ) ? $body : array();
	}

	/** Licence state, cached 12 hours (and refreshed when settings change). */
	public static function license( $fresh = false ) {
		$c = get_transient( 'magen_conector_license' );
		if ( ! $fresh && is_array( $c ) ) {
			return $c;
		}
		if ( '' === self::key() ) {
			return array( 'valid' => false, 'message' => 'Falta la licencia.' );
		}
		$r = self::api( 'GET', 'license' );
		$c = is_wp_error( $r ) ? array( 'valid' => false, 'message' => $r->get_error_message() ) : $r;
		set_transient( 'magen_conector_license', $c, is_wp_error( $r ) ? 10 * MINUTE_IN_SECONDS : 12 * HOUR_IN_SECONDS );
		return $c;
	}

	/* ---------- settings ---------- */

	public static function menu() {
		add_options_page( 'MAGEN Conector', 'MAGEN Conector', 'manage_options', 'magen-conector', array( __CLASS__, 'page' ) );
	}

	public static function page() {
		$o = self::opts();
		$l = self::license( isset( $_GET['check'] ) ); // phpcs:ignore
		?>
		<div class="wrap"><h1>MAGEN Conector</h1>
		<?php if ( isset( $_GET['saved'] ) ) : // phpcs:ignore ?><div class="notice notice-success"><p>Guardado.</p></div><?php endif; ?>
		<p>Pega la licencia que creaste en tu cuenta de MAGEN (<em>API y licencias</em>) y pon el shortcode <code>[magen_conector]</code> en una página privada de tu web. Solo lo usan las personas con el permiso «<?php echo esc_html( self::CAP ); ?>» (administradores y editores por defecto).</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="magen_conector_save"><?php wp_nonce_field( 'magen_conector_save' ); ?>
			<table class="form-table">
				<tr><th>Servidor de MAGEN</th><td><input class="regular-text" name="server" value="<?php echo esc_attr( $o['server'] ); ?>"></td></tr>
				<tr><th>Licencia</th><td><?php if ( defined( 'MAGEN_CONECTOR_LICENSE' ) ) : ?>Definida en wp-config.php<?php else : ?><input class="regular-text" type="password" autocomplete="off" name="key" placeholder="<?php echo self::key() ? '••••' . esc_attr( substr( self::key(), -4 ) ) : 'mgl_…'; ?>"><?php endif; ?></td></tr>
			</table>
			<p><button class="button button-primary">Guardar</button> <a class="button" href="<?php echo esc_url( add_query_arg( 'check', 1 ) ); ?>">Comprobar licencia</a></p>
		</form>
		<h2>Estado</h2>
		<?php if ( ! empty( $l['valid'] ) ) : ?>
			<p>✅ Activa · <?php echo esc_html( ( $l['account']['name'] ?? '' ) . ' · plan ' . ( $l['plan']['name'] ?? '' ) ); ?> · casos disponibles este mes: <?php echo -1 === (int) ( $l['cases_left'] ?? 0 ) ? 'sin límite' : (int) ( $l['cases_left'] ?? 0 ); ?></p>
		<?php else : ?>
			<p>⚠️ <?php echo esc_html( $l['message'] ?? 'Licencia no válida.' ); ?></p>
		<?php endif; ?>
		</div>
		<?php
	}

	public static function save() {
		check_admin_referer( 'magen_conector_save' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Sin permiso.' );
		}
		$o           = self::opts();
		$o['server'] = esc_url_raw( wp_unslash( $_POST['server'] ?? '' ) ); // phpcs:ignore
		$key         = trim( sanitize_text_field( wp_unslash( $_POST['key'] ?? '' ) ) ); // phpcs:ignore
		if ( '' !== $key ) {
			$o['key'] = self::enc( $key );
		}
		update_option( self::OPT, $o, false );
		delete_transient( 'magen_conector_license' );
		wp_safe_redirect( admin_url( 'options-general.php?page=magen-conector&saved=1' ) );
		exit;
	}

	/* ---------- front ---------- */

	public static function shortcode() {
		if ( ! is_user_logged_in() ) {
			return '<p>' . esc_html__( 'Inicia sesión para usar MAGEN.', 'magen-conector' ) . ' <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">Entrar</a></p>';
		}
		if ( ! current_user_can( self::CAP ) ) {
			return '<p>No tienes permiso para usar MAGEN en esta web.</p>';
		}
		$l = self::license();
		$o = '<div class="magen-conector" style="max-width:900px;font:15px/1.5 system-ui,sans-serif">';
		if ( isset( $_GET['mcon'] ) ) { // phpcs:ignore
			$o .= '<p style="padding:10px 14px;border-radius:8px;background:#e8f1fb">' . esc_html( sanitize_text_field( wp_unslash( $_GET['mcon'] ) ) ) . '</p>'; // phpcs:ignore
		}
		if ( empty( $l['valid'] ) ) {
			return $o . '<p style="padding:10px 14px;border-radius:8px;background:#fbe4e2;color:#b3261e">MAGEN no está disponible: ' . esc_html( $l['message'] ?? 'licencia no válida' ) . '</p></div>';
		}
		$products = array( 'ngs' => 'Analizador NGS', 'mlpa' => 'MLPA / CNV', 'cariotipo' => 'Cariotipo', 'fit' => 'MAGEN Fit' );
		$o       .= '<h3 style="margin-top:0">' . esc_html( $l['account']['name'] ?? 'MAGEN' ) . '</h3>';
		$o       .= '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:grid;gap:10px;padding:16px;border:1px solid #dbe3ee;border-radius:12px">';
		$o       .= '<input type="hidden" name="action" value="magen_conector_case">' . wp_nonce_field( 'magen_conector_case', '_wpnonce', true, false ) . '<input type="hidden" name="back" value="' . esc_attr( get_permalink() ) . '">';
		$o       .= '<label>Análisis <select name="product">';
		foreach ( (array) ( $l['plan']['products'] ?? array() ) as $p ) {
			$o .= '<option value="' . esc_attr( $p ) . '">' . esc_html( $products[ $p ] ?? $p ) . '</option>';
		}
		$o .= '</select></label><label>Referencia interna (sin datos del paciente) <input name="reference" maxlength="120"></label>';
		$o .= '<label>Informe del laboratorio (PDF, VCF o FASTQ) <input type="file" name="files[]" multiple required></label>';
		$o .= '<label>Notas <textarea name="notes" rows="2"></textarea></label>';
		$o .= '<label><input type="checkbox" name="authorize" value="1" required> Tengo autorización del paciente para compartir estos archivos.</label>';
		$o .= '<button type="submit">Enviar a MAGEN</button></form>';
		$cases = self::api( 'GET', 'cases?limit=50' );
		$o    .= '<h4>Casos enviados desde esta web</h4>';
		if ( is_wp_error( $cases ) || ! $cases ) {
			$o .= '<p>' . esc_html( is_wp_error( $cases ) ? $cases->get_error_message() : 'Todavía no hay casos.' ) . '</p>';
		} else {
			$o .= '<table style="width:100%;border-collapse:collapse"><tr><th align="left">Caso</th><th align="left">Referencia</th><th align="left">Estado</th><th></th></tr>';
			foreach ( $cases as $c ) {
				$dl = $c['report_ready'] ? '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=magen_conector_report&id=' . rawurlencode( $c['id'] ) ), 'magen_conector_report' ) ) . '">Informe PDF</a>' : '';
				$o .= '<tr style="border-top:1px solid #eef2f7"><td>' . esc_html( $c['code'] ? $c['code'] : substr( $c['id'], 0, 8 ) ) . '</td><td>' . esc_html( $c['reference'] ) . '</td><td>' . esc_html( $c['status_label'] ) . '</td><td>' . $dl . '</td></tr>';
			}
			$o .= '</table>';
		}
		return $o . '<p style="font-size:12px;color:#5b6b82">Servicio de <a href="https://magenfold.com/" target="_blank" rel="noopener">MAGEN</a>.</p></div>';
	}

	/** Forward the uploaded files to MAGEN as multipart/form-data. */
	public static function send_case() {
		check_admin_referer( 'magen_conector_case' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Sin permiso.' );
		}
		$back = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['back'] ?? '' ) ), home_url( '/' ) ); // phpcs:ignore
		if ( empty( $_POST['authorize'] ) ) { // phpcs:ignore
			wp_safe_redirect( add_query_arg( 'mcon', rawurlencode( 'Confirma la autorización del paciente.' ), $back ) );
			exit;
		}
		$boundary = 'magen' . wp_generate_password( 24, false, false );
		$body     = '';
		foreach ( array( 'product', 'reference', 'notes' ) as $f ) {
			$v     = 'notes' === $f ? sanitize_textarea_field( wp_unslash( $_POST[ $f ] ?? '' ) ) : sanitize_text_field( wp_unslash( $_POST[ $f ] ?? '' ) ); // phpcs:ignore
			$body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$f\"\r\n\r\n$v\r\n";
		}
		$files = $_FILES['files'] ?? array(); // phpcs:ignore
		$n     = 0;
		foreach ( (array) ( $files['name'] ?? array() ) as $i => $name ) {
			if ( '' === $name || ! empty( $files['error'][ $i ] ) || ! is_uploaded_file( $files['tmp_name'][ $i ] ) ) {
				continue;
			}
			$name  = sanitize_file_name( $name );
			$body .= "--$boundary\r\nContent-Disposition: form-data; name=\"files[]\"; filename=\"$name\"\r\nContent-Type: application/octet-stream\r\n\r\n" . file_get_contents( $files['tmp_name'][ $i ] ) . "\r\n"; // phpcs:ignore
			$n++;
		}
		$body .= "--$boundary--\r\n";
		if ( ! $n ) {
			wp_safe_redirect( add_query_arg( 'mcon', rawurlencode( 'Sube al menos un archivo.' ), $back ) );
			exit;
		}
		$r = self::api( 'POST', 'cases', array( 'timeout' => 300, 'headers' => self::headers() + array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary ), 'body' => $body ) );
		wp_safe_redirect( add_query_arg( 'mcon', rawurlencode( is_wp_error( $r ) ? $r->get_error_message() : 'Caso enviado a MAGEN.' ), $back ) );
		exit;
	}

	/** Download a report through this site (the licence never reaches the browser). */
	public static function report() {
		check_admin_referer( 'magen_conector_report' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Sin permiso.' );
		}
		$id  = preg_replace( '/[^a-z0-9]/', '', strtolower( wp_unslash( $_GET['id'] ?? '' ) ) ); // phpcs:ignore
		$res = wp_remote_get( self::url( 'cases/' . $id . '/report' ), array( 'timeout' => 120, 'headers' => self::headers() ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			wp_die( 'El informe no está disponible todavía.' );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="informe-magen-' . substr( $id, 0, 8 ) . '.pdf"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo wp_remote_retrieve_body( $res ); // phpcs:ignore
		exit;
	}
}

register_activation_hook( __FILE__, array( 'Magen_Conector', 'activate' ) );
add_action( 'plugins_loaded', array( 'Magen_Conector', 'init' ) );
