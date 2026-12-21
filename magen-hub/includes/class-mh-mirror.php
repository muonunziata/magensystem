<?php
/**
 * «Espejo»: the analyzers of this hub, used from magenfold.com/app/ (MAGEN Cloud 1.1.0+).
 *
 * magenfold.com forwards each request of a customer's analyzer session with the header X-Magen-Mirror: a permit
 * signed with HMAC-SHA256 (shared secret) that expires in two minutes and names the laboratory, the person and the
 * analyzer. Here the permit becomes a user of this site for that person (role «Analizadores MAGEN», nothing else),
 * so every person keeps their own work apart. Only the analyzer of the permit can be opened; any other page of the
 * hub sends back to it. The page is drawn without the theme (no menus, no links to this site).
 *
 * The hub also counts the analyses charged on magenfold.com (per month, laboratory, analyzer and person): MAGEN Hub → «Uso desde
 * magenfold.com». The balance and the recharges live on magenfold.com (MAGEN Cloud → Análisis).
 *
 * Secret: MAGEN Hub → Ajustes → «Espejo», or the constant MAGEN_HUB_MIRROR_SECRET in wp-config.php.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_Mirror {

	const STATS = 'magen_hub_mirror_stats';

	/** Data of the valid permit of this request, or null. */
	private static $permit = null;

	public static function init() {
		add_action( 'admin_post_magen_hub_mirror_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		self::$permit = self::read_permit();
		if ( ! self::$permit ) {
			return;
		}
		add_filter( 'determine_current_user', array( __CLASS__, 'current_user' ), 99 );
		add_action( 'init', array( __CLASS__, 'quiet' ), 0 );
		add_action( 'parse_request', array( __CLASS__, 'no_internal' ), 0 );
		add_filter( 'show_admin_bar', '__return_false', 999 );
		add_filter( 'redirect_canonical', '__return_false' );
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 1 );
		add_filter( 'template_include', array( __CLASS__, 'template' ), 999 );
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'rest_ok' ), 100 );
	}

	public static function active() {
		return null !== self::$permit;
	}

	public static function permit() {
		return self::$permit;
	}

	/* ---------- secret and permit ---------- */

	public static function secret() {
		if ( defined( 'MAGEN_HUB_MIRROR_SECRET' ) && MAGEN_HUB_MIRROR_SECRET ) {
			return (string) MAGEN_HUB_MIRROR_SECRET;
		}
		return (string) Magen_Hub::setting( 'mirror_secret' );
	}

	public static function ready() {
		return strlen( self::secret() ) >= 32;
	}

	private static function read_permit() {
		$h = isset( $_SERVER['HTTP_X_MAGEN_MIRROR'] ) ? (string) wp_unslash( $_SERVER['HTTP_X_MAGEN_MIRROR'] ) : ''; // phpcs:ignore
		if ( '' === $h || ! self::ready() ) {
			return null;
		}
		if ( ! Magen_Hub_Signer::ip_allowed( Magen_Hub::client_ip(), (string) Magen_Hub::setting( 'mirror_ips' ) ) ) {
			return null;
		}
		$parts = explode( '.', $h );
		if ( 2 !== count( $parts ) || ! hash_equals( hash_hmac( 'sha256', $parts[0], self::secret() ), $parts[1] ) ) {
			return null;
		}
		$d = json_decode( (string) base64_decode( strtr( $parts[0], '-_', '+/' ) ), true );
		if ( ! is_array( $d ) || empty( $d['lab'] ) || empty( $d['u'] ) || empty( $d['a'] ) || (int) ( $d['x'] ?? 0 ) < time() || (int) $d['x'] > time() + 600 ) {
			return null;
		}
		if ( ! preg_match( '/^[a-z0-9_-]{1,30}$/', (string) $d['a'] ) ) {
			return null;
		}
		return $d;
	}

	/* ---------- the person on this site ---------- */

	private static function login_for( $d ) {
		return 'mc_' . substr( hash( 'sha256', $d['lab'] . '|' . (int) $d['u'] ), 0, 16 );
	}

	/** User of this site for the person of the permit (created the first time). */
	public static function user_id( $d ) {
		if ( ! get_role( Magen_Hub_Analyzers::ROLE ) ) {
			Magen_Hub_Analyzers::ensure_role();
		}
		$login = self::login_for( $d );
		$u     = get_user_by( 'login', $login );
		$name  = trim( (string) ( $d['un'] ?? '' ) ) . ' · ' . trim( (string) ( $d['ln'] ?? '' ) );
		if ( ! $u ) {
			$id = wp_insert_user( array(
				'user_login'   => $login,
				'user_pass'    => wp_generate_password( 40, true, true ),
				'user_email'   => $login . '@espejo.invalid',
				'display_name' => $name,
				'nickname'     => $name,
				'role'         => Magen_Hub_Analyzers::ROLE,
			) );
			if ( is_wp_error( $id ) ) {
				return 0;
			}
			update_user_meta( $id, 'magen_mirror_lab', sanitize_text_field( $d['lab'] ) );
			update_user_meta( $id, 'magen_mirror_code', sanitize_text_field( (string) ( $d['lc'] ?? '' ) ) );
			Magen_Hub_DB::audit( 'mirror_user', 0, $login . ' · ' . $name );
			return (int) $id;
		}
		if ( $u->display_name !== $name ) {
			wp_update_user( array( 'ID' => $u->ID, 'display_name' => $name ) );
		}
		// A person of the mirror only ever has the analyzers role, whatever happened to the account here.
		if ( array_values( (array) $u->roles ) !== array( Magen_Hub_Analyzers::ROLE ) ) {
			$u->set_role( Magen_Hub_Analyzers::ROLE );
		}
		return (int) $u->ID;
	}

	public static function current_user( $uid ) {
		static $id = null;
		if ( null === $id ) {
			$id = self::user_id( self::$permit );
		}
		return $id ? $id : $uid;
	}

	/** No idle sign-out, no back button to the internal page: the session belongs to magenfold.com. */
	public static function quiet() {
		remove_action( 'init', array( 'Magen_Security', 'idle_check' ), 1 );
		remove_action( 'wp_footer', array( 'Magen_Security', 'idle_script' ), 99 );
		remove_action( 'wp_footer', array( 'Magen_Hub_Analyzers', 'back_button' ), 99 );
	}

	/** The hub's own pages (console, «Analizadores», MKT Fit…) never open through the mirror. */
	public static function no_internal() {
		if ( isset( $_GET['magen_mirror_cases'] ) ) { // phpcs:ignore -- «Antes y después» for magenfold.com/analizadores (signed permit).
			self::cases();
		}
		$path =trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$path = $home && 0 === strpos( $path, $home ) ? trim( substr( $path, strlen( $home ) ), '/' ) : $path;
		$slugs = array_filter( array( Magen_Hub::setting( 'console_slug' ), Magen_Hub::setting( 'analyzers_slug' ), Magen_Hub::setting( 'mktfit_slug' ), 'analizadores', 'hub', 'mkt-fit' ) );
		$hit   = in_array( $path, array_map( 'strval', $slugs ), true );
		foreach ( array( 'magen_hub_console', 'magen_analizadores', 'magen_mktfit', 'magen_handoff' ) as $q ) {
			$hit = $hit || isset( $_GET[ $q ] ); // phpcs:ignore
		}
		if ( ! $hit ) {
			return;
		}
		$url = self::analyzer_url( self::$permit['a'] );
		if ( $url ) {
			wp_safe_redirect( $url );
			exit;
		}
		wp_die( 'No disponible.', 'MAGEN', array( 'response' => 404 ) );
	}

	/**
	 * View-only «Antes y después» cases for the «Analizadores» page of magenfold.com (MAGEN Cloud 1.2.0+): the list
	 * (JSON) or one page (WebP). The files never leave this site except as the same view-only images.
	 */
	private static function cases() {
		if ( ! class_exists( 'Magen_Hub_Cases' ) ) {
			status_header( 404 );
			exit;
		}
		$what = sanitize_key( wp_unslash( $_GET['magen_mirror_cases'] ) ); // phpcs:ignore
		if ( 'img' === $what ) {
			$_SERVER['HTTP_X_MAGEN_CASE'] = '1';
			Magen_Hub_Cases::serve(); // Checks the case id and page name, sends the image and stops.
		}
		nocache_headers();
		wp_send_json( array( 'cases' => Magen_Hub_Cases::all() ) );
	}

	public static function rest_ok( $result ) {
		return is_wp_error( $result ) && 'rest_forbidden' === $result->get_error_code() && is_user_logged_in() ? null : $result;
	}

	/* ---------- pages ---------- */

	private static function analyzer_url( $app ) {
		$apps = Magen_Hub_Analyzers::analyzers();
		return isset( $apps[ $app ] ) && ! empty( $apps[ $app ]['active'] ) ? (string) $apps[ $app ]['url'] : '';
	}

	/** Shortcode of the analyzer of the permit on the current page, or ''. */
	private static function on_analyzer() {
		$post = get_queried_object();
		$apps = Magen_Hub_Analyzers::analyzers();
		$sc   = $apps[ self::$permit['a'] ]['shortcode'] ?? '';
		return $post instanceof WP_Post && $sc && has_shortcode( $post->post_content, $sc ) ? $sc : '';
	}

	public static function route() {
		$app = self::$permit['a'];
		$url = self::analyzer_url( $app );
		if ( isset( $_GET['magen_mirror_count'] ) ) { // phpcs:ignore -- one analysis used on magenfold.com (signed permit).
			self::count( self::$permit );
			status_header( 204 );
			exit;
		}
		if ( isset( $_GET['magen_mirror_app'] ) ) { // phpcs:ignore
			if ( ! $url ) {
				wp_die( 'Este analizador no está disponible en este momento.', 'MAGEN', array( 'response' => 503 ) );
			}
			wp_safe_redirect( $url );
			exit;
		}
		if ( is_robots() || is_favicon() || self::on_analyzer() ) {
			return;
		}
		if ( $url ) {
			wp_safe_redirect( $url );
			exit;
		}
		wp_die( 'Este analizador no está disponible en este momento.', 'MAGEN', array( 'response' => 503 ) );
	}

	public static function template( $tpl ) {
		return self::on_analyzer() ? MAGEN_HUB_DIR . 'templates/mirror.php' : $tpl;
	}

	/* ---------- counters ---------- */

	/** One analysis (a document or a manual case) charged on magenfold.com. Counted once per charge id. */
	private static function count( $d ) {
		$sid = preg_replace( '/[^a-f0-9]/', '', (string) ( $d['c'] ?? '' ) );
		$key = 'magen_hm_s_' . $sid;
		if ( '' === $sid || get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, DAY_IN_SECONDS );
		$all = get_option( self::STATS, array() );
		$all = is_array( $all ) ? $all : array();
		$p   = gmdate( 'Y-m' );
		$lab = sanitize_key( $d['lab'] );
		$row = isset( $all[ $p ][ $lab ] ) ? $all[ $p ][ $lab ] : array( 'code' => '', 'name' => '', 'total' => 0, 'apps' => array(), 'people' => array() );
		$row['code']  = sanitize_text_field( (string) ( $d['lc'] ?? '' ) );
		$row['name']  = sanitize_text_field( (string) ( $d['ln'] ?? '' ) );
		$row['total'] = (int) $row['total'] + 1;
		$row['apps'][ $d['a'] ] = (int) ( $row['apps'][ $d['a'] ] ?? 0 ) + 1;
		$u = (string) (int) $d['u'];
		$row['people'][ $u ] = array( 'name' => sanitize_text_field( (string) ( $d['un'] ?? '' ) ), 'n' => (int) ( $row['people'][ $u ]['n'] ?? 0 ) + 1, 'last' => time() );
		$all[ $p ][ $lab ] = $row;
		krsort( $all );
		update_option( self::STATS, array_slice( $all, 0, 24, true ), false );
		Magen_Hub_DB::audit( 'mirror_open', 0, $row['code'] . ' · ' . $row['people'][ $u ]['name'] . ' · ' . $d['a'] );
	}

	public static function stats() {
		$all = get_option( self::STATS, array() );
		return is_array( $all ) ? $all : array();
	}

	/* ---------- screens ---------- */

	public static function menu() {
		add_submenu_page( 'magen-hub', 'Uso desde magenfold.com', 'Uso desde magenfold.com', Magen_Hub::CAP, 'magen-hub-mirror', array( __CLASS__, 'page' ) );
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'magen_hub_mirror_save' ) ) {
			wp_die( 'Sin permiso.' );
		}
		$s = get_option( 'magen_hub_settings', array() );
		$s = is_array( $s ) ? $s : array();
		$secret = isset( $_POST['mirror_secret'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['mirror_secret'] ) ) ) : ''; // phpcs:ignore
		if ( '' !== $secret ) {
			$s['mirror_secret'] = '-' === $secret ? '' : $secret;
		}
		$s['mirror_ips'] = isset( $_POST['mirror_ips'] ) ? sanitize_textarea_field( wp_unslash( $_POST['mirror_ips'] ) ) : ''; // phpcs:ignore
		update_option( 'magen_hub_settings', $s );
		Magen_Hub_DB::audit( 'mirror_saved', 0, '' );
		wp_safe_redirect( admin_url( 'admin.php?page=magen-hub-mirror&saved=1' ) );
		exit;
	}

	public static function page() {
		$all    = self::stats();
		$period = isset( $_GET['mes'] ) && isset( $all[ sanitize_text_field( wp_unslash( $_GET['mes'] ) ) ] ) ? sanitize_text_field( wp_unslash( $_GET['mes'] ) ) : gmdate( 'Y-m' ); // phpcs:ignore
		$rows   = $all[ $period ] ?? array();
		$apps   = Magen_Hub_Analyzers::analyzers();
		echo '<div class="wrap"><h1>Uso desde magenfold.com</h1>';
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success"><p>Guardado.</p></div>';
		}
		echo '<p>Análisis que los clientes abrieron desde su cuenta en magenfold.com (cada documento cargado o caso con datos manuales cuenta uno). El saldo de cada laboratorio y la recarga automática o manual se manejan en magenfold.com → MAGEN Cloud → Análisis.</p>';
		echo '<form method="get"><input type="hidden" name="page" value="magen-hub-mirror"><select name="mes" onchange="this.form.submit()">';
		foreach ( array_unique( array_merge( array( gmdate( 'Y-m' ) ), array_keys( $all ) ) ) as $p ) {
			echo '<option ' . selected( $p, $period, false ) . '>' . esc_html( $p ) . '</option>';
		}
		echo '</select></form><table class="widefat striped" style="margin-top:10px"><thead><tr><th>Laboratorio</th><th>Total</th>';
		foreach ( $apps as $a ) {
			echo '<th>' . esc_html( $a['name'] ) . '</th>';
		}
		echo '<th>Por persona</th></tr></thead><tbody>';
		$sum = 0;
		foreach ( $rows as $r ) {
			$sum += (int) $r['total'];
			echo '<tr><td><b>' . esc_html( $r['name'] ) . '</b><br><small>' . esc_html( $r['code'] ) . '</small></td><td><b>' . (int) $r['total'] . '</b></td>';
			foreach ( array_keys( $apps ) as $k ) {
				echo '<td>' . (int) ( $r['apps'][ $k ] ?? 0 ) . '</td>';
			}
			echo '<td>';
			foreach ( (array) $r['people'] as $pp ) {
				echo '<div>' . esc_html( $pp['name'] ) . ': <b>' . (int) $pp['n'] . '</b> <small>(última ' . esc_html( wp_date( 'j M H:i', (int) $pp['last'] ) ) . ')</small></div>';
			}
			echo '</td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="' . ( 3 + count( $apps ) ) . '">Sin análisis este mes.</td></tr>';
		}
		echo '</tbody><tfoot><tr><th>Total del mes</th><th>' . (int) $sum . '</th><th colspan="' . ( 1 + count( $apps ) ) . '"></th></tr></tfoot></table>';
		if ( current_user_can( 'manage_options' ) ) {
			$const = defined( 'MAGEN_HUB_MIRROR_SECRET' ) && MAGEN_HUB_MIRROR_SECRET;
			echo '<h2>Espejo</h2><p>Estado: <b>' . ( self::ready() ? 'listo' : 'sin clave' ) . '</b>. Pon aquí la misma clave que en magenfold.com → MAGEN Cloud → Ajustes → «Espejo de los analizadores».</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="magen_hub_mirror_save">';
			wp_nonce_field( 'magen_hub_mirror_save' );
			echo '<table class="form-table"><tr><th>Clave compartida</th><td>' . ( $const ? '<code>MAGEN_HUB_MIRROR_SECRET</code> definida en wp-config.php' : '<input type="password" class="regular-text" autocomplete="off" name="mirror_secret" placeholder="' . ( self::ready() ? '••••' . esc_attr( substr( self::secret(), -4 ) ) : '32+ caracteres' ) . '"> <small>Vacío = no cambia; «-» la borra.</small>' ) . '</td></tr>';
			echo '<tr><th>IP de magenfold.com (opcional)</th><td><textarea name="mirror_ips" rows="2" class="regular-text">' . esc_textarea( (string) Magen_Hub::setting( 'mirror_ips' ) ) . '</textarea><p class="description">Si la pones, el hub solo acepta el espejo desde esa IP.</p></td></tr></table><p><button class="button button-primary">Guardar</button></p></form>';
		}
		echo '</div>';
	}
}
