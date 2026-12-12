<?php
/**
 * Magen Fold brand instead of WordPress, everywhere a person can see it (pedido de muo, 12-dic):
 * sign-in pages (password, two-step, lost password), tab icon, page titles, admin bar, admin footer, dashboard
 * and the sender of the site's emails. Shared by MAGEN Portal and MAGEN Hub (same file in both plugins,
 * herramientas/empaquetar.sh checks it); the first copy loaded wins.
 *
 * @package MagenSecurity
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Magen_Brand' ) ) :

class Magen_Brand {

	const NAME = 'Magen Fold';

	private static $url    = '';
	private static $hidden = false;

	/** $url: plugin URL ending with /. $hidden: operational hub (anonymous visitors only see the sign-in). */
	public static function init( $url, $hidden = false ) {
		if ( self::$url ) {
			self::$hidden = self::$hidden || $hidden;
			return;
		}
		self::$url    = $url;
		self::$hidden = $hidden;

		// Sign-in pages.
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'login_css' ) );
		add_filter( 'login_headerurl', array( __CLASS__, 'home' ) );
		add_filter( 'login_headertext', array( __CLASS__, 'name' ) );
		add_filter( 'login_title', array( __CLASS__, 'login_title' ), 99, 2 );
		add_filter( 'login_display_language_dropdown', '__return_false' );
		add_action( 'login_footer', array( __CLASS__, 'login_footer' ) );

		// Tab icon when the site has none of its own (WordPress would show its "W").
		add_filter( 'get_site_icon_url', array( __CLASS__, 'icon_url' ), 99, 2 );
		add_action( 'login_head', array( __CLASS__, 'head_links' ) );
		add_action( 'admin_head', array( __CLASS__, 'head_links' ) );
		add_action( 'wp_head', array( __CLASS__, 'head_links' ) );

		// wp-admin.
		add_filter( 'admin_title', array( __CLASS__, 'admin_title' ), 99, 2 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 999 );
		add_filter( 'admin_footer_text', array( __CLASS__, 'footer_text' ), 99 );
		add_filter( 'update_footer', '__return_empty_string', 99 );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard' ), 99 );
		remove_action( 'welcome_panel', 'wp_welcome_panel' );

		// Emails: never "WordPress <wordpress@…>"; optional SMTP with the corporate mailbox.
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'mail_name' ), 99 );
		add_filter( 'wp_mail_from', array( __CLASS__, 'mail_from' ), 99 );
		add_action( 'phpmailer_init', array( __CLASS__, 'smtp' ), 5 );
		add_action( 'admin_menu', array( __CLASS__, 'mail_menu' ) );
		add_action( 'admin_post_magen_mail_save', array( __CLASS__, 'mail_save' ) );

		if ( self::$hidden ) {
			add_action( 'template_redirect', array( __CLASS__, 'hidden_front' ), 1 );
		}
	}

	public static function asset( $file ) {
		return self::$url . 'assets/brand/' . $file;
	}

	public static function name() {
		return self::NAME;
	}

	public static function home() {
		return home_url( '/' );
	}

	public static function login_title( $login_title, $title ) {
		return $title . ' · ' . self::NAME;
	}

	public static function admin_title( $admin_title, $title ) {
		return wp_strip_all_tags( $title ) . ' · ' . self::NAME;
	}

	public static function icon_url( $url, $size ) {
		if ( '' === (string) $url || false !== strpos( (string) $url, 'w-logo' ) ) {
			$size = (int) $size;
			$pick = $size <= 32 ? 32 : ( $size <= 180 ? 180 : ( $size <= 192 ? 192 : 512 ) );
			return self::asset( 'magen-icon-' . $pick . '.png' );
		}
		return $url;
	}

	/** Tab and home-screen icons; the site's own icon (Ajustes → Generales) wins when it has one. */
	public static function head_links() {
		if ( function_exists( 'has_site_icon' ) && has_site_icon() ) {
			return;
		}
		echo '<link rel="icon" href="' . esc_url( self::asset( 'magen-icon-32.png' ) ) . '" sizes="32x32">' . "\n";
		echo '<link rel="icon" href="' . esc_url( self::asset( 'magen-icon-192.png' ) ) . '" sizes="192x192">' . "\n";
		echo '<link rel="apple-touch-icon" href="' . esc_url( self::asset( 'magen-icon-180.png' ) ) . '">' . "\n";
	}

	public static function admin_bar( $bar ) {
		$bar->remove_node( 'wp-logo' );
	}

	public static function footer_text() {
		return '<span>' . esc_html( self::NAME ) . '</span>';
	}

	public static function dashboard() {
		remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );
		remove_meta_box( 'dashboard_site_health', 'dashboard', 'normal' );
	}

	/* ------------------------------------------------------------------- email */

	const MAIL_OPT = 'magen_mail';

	public static function mail_settings() {
		$m = get_option( self::MAIL_OPT, array() );
		return wp_parse_args( is_array( $m ) ? $m : array(), array(
			'from_name' => self::NAME,
			'from'      => 'info@magenfold.com', // Corporate mailbox (muo, 12-dic); can be changed in Ajustes → Correo MAGEN.
			'smtp'      => 0,
			'host'      => '',
			'port'      => 465,
			'secure'    => 'ssl',
			'user'      => '',
			'pass'      => '', // Encrypted (Magen_Security::seal).
		) );
	}

	/** [name, address] used by every email of the site. Order: Correo MAGEN → portal settings → no-reply@domain. */
	public static function sender() {
		$m    = self::mail_settings();
		$name = trim( (string) $m['from_name'] );
		$from = (string) $m['from'];
		$fb   = (array) apply_filters( 'magen_mail_sender_fallback', array( '', '' ) );
		if ( '' === $name ) {
			$name = trim( (string) ( $fb[0] ?? '' ) );
		}
		if ( ! is_email( $from ) ) {
			$from = (string) ( $fb[1] ?? '' );
		}
		if ( '' === $name || 'WordPress' === $name ) {
			$name = self::NAME;
		}
		if ( ! is_email( $from ) ) {
			$from = ( $m['smtp'] && is_email( $m['user'] ) ) ? $m['user'] : 'no-reply@' . preg_replace( '/^www\\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		}
		return array( $name, $from );
	}

	public static function mail_name( $name ) {
		return ( '' !== trim( (string) $name ) && 'WordPress' !== $name ) ? $name : self::sender()[0];
	}

	/** WordPress's default sender (wordpress@…) becomes the MAGEN sender. */
	public static function mail_from( $from ) {
		return ( '' !== (string) $from && 0 !== stripos( (string) $from, 'wordpress@' ) ) ? $from : self::sender()[1];
	}

	/** Sends through the corporate mailbox when SMTP is on (better delivery than the server's mail()). */
	public static function smtp( $phpmailer ) {
		$m = self::mail_settings();
		if ( ! $m['smtp'] || '' === $m['host'] ) {
			return;
		}
		$phpmailer->isSMTP();
		$phpmailer->Host       = $m['host'];
		$phpmailer->Port       = (int) $m['port'];
		$phpmailer->SMTPSecure = in_array( $m['secure'], array( 'ssl', 'tls' ), true ) ? $m['secure'] : '';
		$phpmailer->SMTPAutoTLS = 'none' !== $m['secure'];
		$phpmailer->SMTPAuth   = '' !== $m['user'];
		$phpmailer->Username   = $m['user'];
		$phpmailer->Password   = class_exists( 'Magen_Security' ) ? Magen_Security::open( $m['pass'] ) : $m['pass'];
		$phpmailer->Timeout    = 15;
		// Many SMTP servers reject a From that is not the signed-in mailbox (or one of its aliases).
		if ( is_email( $m['user'] ) && ! is_email( $m['from'] ) ) {
			$phpmailer->Sender = $m['user'];
		}
	}

	public static function mail_menu() {
		add_options_page( 'Correo MAGEN', 'Correo MAGEN', 'manage_options', 'magen-mail', array( __CLASS__, 'mail_page' ) );
	}

	public static function mail_page() {
		$m = self::mail_settings();
		list( $name, $from ) = self::sender();
		echo '<div class="wrap"><h1>Correo MAGEN</h1><p>Remitente de todos los correos del sitio (confirmación de registro, avisos, contraseñas y alertas).</p>';
		if ( isset( $_GET['ok'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['ok'] ) ) ) . '</p></div>'; // phpcs:ignore
		}
		if ( isset( $_GET['err'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-error"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['err'] ) ) ) . '</p></div>'; // phpcs:ignore
		}
		echo '<p>Ahora los correos salen como: <strong>' . esc_html( $name . ' <' . $from . '>' ) . '</strong></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="magen_mail_save">';
		wp_nonce_field( 'magen_mail_save' );
		echo '<h2>Remitente</h2><table class="form-table">';
		echo '<tr><th><label for="mm-name">Nombre</label></th><td><input class="regular-text" id="mm-name" name="from_name" value="' . esc_attr( $m['from_name'] ) . '" placeholder="Magen Fold"></td></tr>';
		echo '<tr><th><label for="mm-from">Correo</label></th><td><input class="regular-text" type="email" id="mm-from" name="from" value="' . esc_attr( $m['from'] ) . '" placeholder="info@magenfold.com"><p class="description">Tu correo corporativo (por defecto info@magenfold.com). Con SMTP, usa el mismo buzón o un alias suyo.</p></td></tr>';
		echo '</table><h2>Enviar por SMTP (recomendado)</h2><p>Los correos salen desde tu buzón corporativo en vez del servidor web, y casi nunca caen en spam. Los datos están en el panel de correo de tu hosting (o de Google Workspace / Microsoft 365 / Zoho).</p><table class="form-table">';
		echo '<tr><th>SMTP</th><td><label><input type="checkbox" name="smtp" value="1"' . checked( 1, (int) $m['smtp'], false ) . '> Enviar todos los correos por SMTP</label></td></tr>';
		echo '<tr><th><label for="mm-host">Servidor</label></th><td><input class="regular-text" id="mm-host" name="host" value="' . esc_attr( $m['host'] ) . '" placeholder="mail.magenfold.com · smtp.gmail.com · smtp.office365.com"></td></tr>';
		echo '<tr><th><label for="mm-port">Puerto y cifrado</label></th><td><input class="small-text" type="number" id="mm-port" name="port" value="' . (int) $m['port'] . '"> <select name="secure">';
		foreach ( array( 'ssl' => 'SSL (puerto 465)', 'tls' => 'TLS / STARTTLS (puerto 587)', 'none' => 'Ninguno (no recomendado)' ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $m['secure'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th><label for="mm-user">Usuario</label></th><td><input class="regular-text" id="mm-user" name="user" value="' . esc_attr( $m['user'] ) . '" autocomplete="off" placeholder="info@magenfold.com"></td></tr>';
		echo '<tr><th><label for="mm-pass">Contraseña</label></th><td><input class="regular-text" type="password" id="mm-pass" name="pass" value="" autocomplete="new-password" placeholder="' . ( $m['pass'] ? '•••••••• (guardada; escribe otra para cambiarla)' : '' ) . '"><p class="description">Se guarda cifrada en la base de datos y no se vuelve a mostrar. En Gmail o Microsoft 365 usa una «contraseña de aplicación».</p></td></tr>';
		echo '</table><h2>Probar</h2><table class="form-table"><tr><th><label for="mm-test">Enviar una prueba a</label></th><td><input class="regular-text" type="email" id="mm-test" name="test_to" value="' . esc_attr( wp_get_current_user()->user_email ) . '"> <label><input type="checkbox" name="send_test" value="1" checked> al guardar</label></td></tr></table>';
		submit_button( 'Guardar' );
		echo '</form></div>';
	}

	public static function mail_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Sin permiso', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'magen_mail_save' );
		$old = self::mail_settings();
		$new = array(
			'from_name' => sanitize_text_field( wp_unslash( $_POST['from_name'] ?? '' ) ), // phpcs:ignore
			'from'      => sanitize_email( wp_unslash( $_POST['from'] ?? '' ) ), // phpcs:ignore
			'smtp'      => empty( $_POST['smtp'] ) ? 0 : 1, // phpcs:ignore
			'host'      => preg_replace( '/[^A-Za-z0-9.\-]/', '', wp_unslash( $_POST['host'] ?? '' ) ), // phpcs:ignore
			'port'      => min( 65535, max( 1, absint( $_POST['port'] ?? 465 ) ) ), // phpcs:ignore
			'secure'    => in_array( $_POST['secure'] ?? '', array( 'ssl', 'tls', 'none' ), true ) ? $_POST['secure'] : 'ssl', // phpcs:ignore
			'user'      => sanitize_text_field( wp_unslash( $_POST['user'] ?? '' ) ), // phpcs:ignore
			'pass'      => $old['pass'],
		);
		$pass = isset( $_POST['pass'] ) ? (string) wp_unslash( $_POST['pass'] ) : ''; // phpcs:ignore
		if ( '' !== $pass ) {
			$new['pass'] = class_exists( 'Magen_Security' ) ? Magen_Security::seal( $pass ) : $pass;
		}
		update_option( self::MAIL_OPT, $new, false );
		$args = array( 'page' => 'magen-mail', 'ok' => 'Ajustes guardados.' );
		$to   = sanitize_email( wp_unslash( $_POST['test_to'] ?? '' ) ); // phpcs:ignore
		if ( ! empty( $_POST['send_test'] ) && is_email( $to ) ) { // phpcs:ignore
			$err = '';
			$cb  = function ( $e ) use ( &$err ) { $err = $e->get_error_message(); };
			add_action( 'wp_mail_failed', $cb );
			$ok = wp_mail( $to, 'Prueba de correo · ' . self::NAME, "Este es un correo de prueba de " . home_url() . ".\nSi lo recibiste, el remitente está bien configurado.", array( 'From: ' . self::sender()[0] . ' <' . self::sender()[1] . '>' ) );
			remove_action( 'wp_mail_failed', $cb );
			if ( $ok ) {
				$args['ok'] = 'Ajustes guardados. Enviamos un correo de prueba a ' . $to . ': revisa la bandeja de entrada (y spam).';
			} else {
				unset( $args['ok'] );
				$args['err'] = 'Ajustes guardados, pero la prueba falló: ' . ( $err ? rtrim( $err, '. ' ) : 'el servidor no aceptó el correo' ) . '. Revisa servidor, puerto, cifrado, usuario y contraseña.';
			}
		}
		wp_safe_redirect( add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	/** Operational hub: a visitor without a session sees only the Magen sign-in, never the WordPress theme. */
	public static function hidden_front() {
		if ( is_user_logged_in() || is_robots() || is_favicon() ) {
			return;
		}
		wp_safe_redirect( wp_login_url() );
		exit;
	}

	public static function login_footer() {
		echo '<p class="magen-login-foot">' . esc_html( self::NAME ) . ' · ' . esc_html( wp_date( 'Y' ) ) . '</p>';
	}

	public static function login_css() {
		$logo = esc_url( self::asset( 'magen-fold-logo.webp' ) );
		$css  = <<<CSS
html,body.login{background-color:#06182f}
body.login{min-height:100vh;background-color:#06182f;background-image:radial-gradient(1100px 600px at 12% -10%,rgba(42,102,152,.55),transparent 60%),radial-gradient(900px 600px at 110% 110%,rgba(60,162,151,.35),transparent 60%);background-attachment:fixed;font-family:"Manrope","Inter",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#0b2545;position:relative}
body.login::before{content:"";position:fixed;inset:0;pointer-events:none;background-image:linear-gradient(rgba(255,255,255,.045) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.045) 1px,transparent 1px);background-size:44px 44px;mask-image:radial-gradient(circle at 50% 40%,#000 30%,transparent 75%)}
#login{width:390px;max-width:calc(100% - 32px);padding:6vh 0 24px;position:relative}
body.login h1 a{background:url("{$logo}") center/contain no-repeat;width:150px;height:172px;margin:0 auto 22px;filter:drop-shadow(0 10px 28px rgba(0,0,0,.35)) brightness(1.08)}
.login form,.login #loginform{background:#fff;border:0;border-radius:20px;box-shadow:0 30px 70px -20px rgba(0,0,0,.55),0 0 0 1px rgba(255,255,255,.06);padding:30px 28px 26px;margin-top:0}
.login form p,.login label{color:#0b2545;font-weight:600;font-size:14px}
.login form .input,.login input[type=text],.login input[type=password],.login input[type=email]{border:1.5px solid #dbe3ee;border-radius:12px;padding:10px 14px;font-size:17px;box-shadow:none;background:#fff;min-height:46px}
.login form .input:focus,.login input[type=text]:focus,.login input[type=password]:focus{border-color:#2A6698;box-shadow:0 0 0 4px rgba(42,102,152,.15);outline:0}
.login .button.wp-hide-pw{color:#2A6698;height:46px}
.login .button.wp-hide-pw:focus{border-color:#2A6698;box-shadow:0 0 0 2px rgba(42,102,152,.4)}
.login .forgetmenot{margin:8px 0 14px;float:none}
.login input[type=checkbox]:checked::before{filter:hue-rotate(10deg)}
.login .submit,.login p.submit{float:none;clear:both;margin:0}
body.login .button.button-primary,body.login .button-primary,body.login #wp-submit{float:none;width:100%;min-height:48px;border:0;border-radius:12px;background:linear-gradient(90deg,#2A6698,#3CA297);background-size:200% 100%;box-shadow:0 12px 26px -10px rgba(42,102,152,.7);font-size:16px;font-weight:700;letter-spacing:.01em;text-shadow:none;transition:background-position .4s,transform .15s}
body.login .button.button-primary:hover,body.login #wp-submit:hover{background-position:100% 0;background-color:transparent}
body.login .button.button-primary:focus{box-shadow:0 0 0 3px #fff,0 0 0 5px #3CA297}
.login .message,.login .notice,.login #login_error,.login .success{border:0;border-left:4px solid #2A6698;border-radius:14px;background:rgba(255,255,255,.96);box-shadow:0 12px 30px -16px rgba(0,0,0,.5);color:#0b2545;padding:12px 16px}
.login #login_error,.login .notice-error{border-left-color:#d63638}
.login .success,.login .notice-success{border-left-color:#3CA297}
.login #nav,.login #backtoblog{text-align:center;padding:0;margin:14px 0 0}
.login #nav a,.login #backtoblog a,.login .privacy-policy-page-link a{color:rgba(255,255,255,.78);text-decoration:none}
.login #nav a:hover,.login #backtoblog a:hover{color:#7fe0d4}
.login .privacy-policy-page-link{margin:18px 0 0}
.magen-login-foot{text-align:center;color:rgba(255,255,255,.45);font-size:12px;letter-spacing:.08em;text-transform:uppercase;margin:26px 0 0}
#language-switcher,.language-switcher{display:none}
.login .magen-codes{border:1px dashed #b7c6d8}
#magen-qr svg{border-radius:12px;box-shadow:0 0 0 8px #f3f6fa}
@media (max-width:480px){#login{padding-top:3vh}body.login h1 a{width:118px;height:135px}.login form{padding:24px 18px}}
CSS;
		echo '<style id="magen-brand-login">' . $css . '</style>'; // phpcs:ignore
	}
}

endif;
