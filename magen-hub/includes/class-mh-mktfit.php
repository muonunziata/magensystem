<?php
/**
 * «MKT Fit»: internal MAGEN Fit marketing page inside the hub (default /mkt-fit/), like «Analizadores».
 *
 * - Role «mktfit» (pedido de muo, 14-dic) with the capability magen_mktfit_use and nothing else. Accounts are
 *   created and managed in the hub console → Analizadores.
 * - People with only this role see the page and nothing else of the site (no wp-admin, no console). If they also
 *   have the «Analizadores MAGEN» role, both pages link to each other.
 * - Sign-ins, page visits and reel downloads go to the hub audit log (actions «mk_*»).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_MktFit {

	const ROLE = 'mktfit';
	const CAP  = 'magen_mktfit_use';
	const SEED = 'magenfit.demo@magenfold.com';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'ensure_role' ), 5 );
		add_action( 'parse_request', array( __CLASS__, 'maybe_render' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'gate_front' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'gate_admin' ), 0 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar_visible' ), 99 );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 31, 3 );
		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 20, 2 );
		add_action( 'wp_logout', array( __CLASS__, 'on_logout' ), 5 );
		add_filter( 'magen_brand_home_tiles', array( __CLASS__, 'home_tile' ) );
		// The NGS analyzer can demand an organization for every login; MKT Fit people have none.
		add_filter( 'wp_authenticate_user', array( __CLASS__, 'auth_remember' ), 9, 2 );
		add_filter( 'wp_authenticate_user', array( __CLASS__, 'auth_lift_ngs' ), 11, 2 );
		foreach ( array( 'grant', 'create', 'revoke', 'reset', 'reels' ) as $a ) {
			add_action( 'admin_post_magen_hub_mk_' . $a, array( __CLASS__, 'do_' . $a ) );
		}
	}

	/* ---------- role ---------- */

	public static function ensure_role() {
		if ( ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, 'MKT Fit', array( 'read' => true, self::CAP => true ) );
		}
		$admin = get_role( 'administrator' );
		if ( $admin && ! $admin->has_cap( self::CAP ) ) {
			$admin->add_cap( self::CAP );
		}
		self::seed();
	}

	/** Demo account asked for by muo: it gets the role as soon as it exists on this site (by login or email). */
	public static function seed_user() {
		$u = get_user_by( 'login', self::SEED );
		return $u ? $u : get_user_by( 'email', self::SEED );
	}

	private static function seed() {
		if ( get_option( 'magen_hub_mk_seeded' ) ) {
			return;
		}
		$u = self::seed_user();
		if ( ! $u ) {
			return;
		}
		if ( ! in_array( self::ROLE, (array) $u->roles, true ) ) {
			if ( self::is_staff( $u ) || user_can( $u, Magen_Hub_Analyzers::CAP ) ) {
				$u->add_role( self::ROLE );
			} else {
				$u->set_role( self::ROLE );
			}
			self::audit( 'mk_granted', $u->user_login . ' (cuenta demo)' );
		}
		update_option( 'magen_hub_mk_seeded', time(), false );
	}

	/* ---------- login next to the NGS analyzer ---------- */

	private static $auth_user = null;

	public static function auth_remember( $user, $password ) {
		self::$auth_user = $user instanceof WP_User ? $user : null;
		return $user;
	}

	/** Lets mktfit people in when the only objection is that they belong to no NGS organization. */
	public static function auth_lift_ngs( $user, $password ) {
		$u = self::$auth_user;
		if ( ! is_wp_error( $user ) || 'ngs_access_denied' !== $user->get_error_code() || ! $u ) {
			return $user;
		}
		if ( ! in_array( self::ROLE, (array) $u->roles, true ) || 'suspended' === get_user_meta( $u->ID, 'ngs_user_status', true ) ) {
			return $user;
		}
		if ( function_exists( 'ngs_hub_user_tenant_id' ) && ngs_hub_user_tenant_id( $u->ID ) ) {
			return $user; // has an organization: the NGS reason is about it (suspended, gone), keep it
		}
		return $u;
	}

	private static function is_staff( $u ) {
		if ( user_can( $u, 'manage_options' ) || user_can( $u, Magen_Hub::CAP ) || user_can( $u, 'edit_posts' ) ) {
			return true;
		}
		return class_exists( 'Magen_Security' ) && Magen_Security::is_staff( $u );
	}

	/** True for people who may only see this page (the role without staff or analyzer access). */
	public static function only( $u = null ) {
		$u = $u ? $u : wp_get_current_user();
		$u = $u instanceof WP_User ? $u : get_userdata( (int) $u );
		return $u && $u->exists() && in_array( self::ROLE, (array) $u->roles, true ) && ! self::is_staff( $u ) && ! user_can( $u, Magen_Hub_Analyzers::CAP );
	}

	public static function can_enter( $u = null ) {
		$u = $u ? $u : wp_get_current_user();
		return $u && $u->exists() && ( user_can( $u, self::CAP ) || user_can( $u, 'manage_options' ) || user_can( $u, Magen_Hub::CAP ) );
	}

	public static function slug() {
		$s = sanitize_title( (string) Magen_Hub::setting( 'mktfit_slug' ) );
		return '' !== $s ? $s : 'mkt-fit';
	}

	public static function url( $args = array() ) {
		$base = home_url( '/' . self::slug() . '/' );
		return $args ? add_query_arg( $args, $base ) : $base;
	}

	public static function users() {
		return get_users( array( 'role' => self::ROLE, 'orderby' => 'login', 'number' => 500 ) );
	}

	/* ---------- access rules ---------- */

	private static function path() {
		$path = wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return '/' . trim( substr( (string) $path, strlen( rtrim( (string) $home, '/' ) ) ), '/' );
	}

	private static function on_page() {
		return isset( $_GET['magen_mktfit'] ) || '/' . self::slug() === self::path(); // phpcs:ignore
	}

	public static function gate_front() {
		if ( ! is_user_logged_in() || ! self::only() || is_robots() || is_favicon() ) {
			return;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function gate_admin() {
		if ( wp_doing_ajax() || ! self::only() ) {
			return;
		}
		global $pagenow;
		if ( 'admin-post.php' === $pagenow ) {
			return;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function admin_bar_visible( $show ) {
		return self::only() ? false : $show;
	}

	public static function login_redirect( $to, $requested, $user ) {
		if ( ! $user instanceof WP_User || ! self::only( $user ) ) {
			return $to;
		}
		return self::url();
	}

	public static function home_tile( $t ) {
		if ( self::can_enter() ) {
			array_splice( $t, 2, 0, array( array( self::url(), 'heart', 'MKT Fit', 'Página interna de marketing de MAGEN Fit: portada, especialistas, los dos demos y los reels.', false ) ) );
		}
		return $t;
	}

	/* ---------- connections ---------- */

	public static function audit( $action, $detail, $uid = null ) {
		global $wpdb;
		$wpdb->insert( Magen_Hub_DB::t( 'audit' ), array(
			'at'         => current_time( 'mysql', true ),
			'user_id'    => null === $uid ? get_current_user_id() : (int) $uid,
			'request_id' => 0,
			'action'     => $action,
			'ip'         => Magen_Hub::client_ip(),
			'detail'     => (string) $detail,
		) );
	}

	public static function on_login( $login, $user ) {
		if ( ! $user instanceof WP_User || ! in_array( self::ROLE, (array) $user->roles, true ) || user_can( $user, 'manage_options' ) ) {
			return;
		}
		update_user_meta( $user->ID, 'magen_mk_last_login', time() );
		update_user_meta( $user->ID, 'magen_mk_last_ip', Magen_Hub::client_ip() );
		update_user_meta( $user->ID, 'magen_mk_logins', (int) get_user_meta( $user->ID, 'magen_mk_logins', true ) + 1 );
		self::audit( 'mk_login', $login, $user->ID );
	}

	public static function on_logout( $uid = 0 ) {
		$uid = $uid ? (int) $uid : get_current_user_id();
		$u   = $uid ? get_userdata( $uid ) : null;
		if ( $u && in_array( self::ROLE, (array) $u->roles, true ) && ! user_can( $u, 'manage_options' ) ) {
			self::audit( 'mk_logout', $u->user_login, $uid );
		}
	}

	/** Last-seen time, and one audit line per user and action every 15 minutes. */
	public static function touch( $action, $what ) {
		$uid = get_current_user_id();
		if ( ! $uid || user_can( $uid, 'manage_options' ) ) {
			return;
		}
		update_user_meta( $uid, 'magen_mk_last_seen', time() );
		$key = 'mh_mk_' . md5( $uid . '|' . $action . '|' . $what );
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, 15 * MINUTE_IN_SECONDS );
		self::audit( $action, $what );
	}

	/* ---------- admin actions (from the hub console → Analizadores) ---------- */

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( $action ) ) {
			wp_die( 'No autorizado.', 'MAGEN Hub', array( 'response' => 403 ) );
		}
	}

	private static function back( $msg, $ok = true ) {
		$to = isset( $_POST['_mh_back'] ) ? esc_url_raw( wp_unslash( $_POST['_mh_back'] ) ) : ''; // phpcs:ignore
		$to = $to && Magen_Hub_Console::back_ok( $to ) ? $to : Magen_Hub_Console::url( array( 'v' => 'analizadores' ) );
		wp_safe_redirect( add_query_arg( array( 'magen_msg' => rawurlencode( $msg ), 'magen_ok' => $ok ? 1 : 0, 'magen_box' => 'mktfit' ), remove_query_arg( array( 'magen_msg', 'magen_ok', 'magen_box' ), $to ) ) . '#mktfit' );
		exit;
	}

	public static function do_grant() {
		self::guard( 'magen_hub_mk_grant' );
		$who = trim( sanitize_text_field( wp_unslash( $_POST['who'] ?? '' ) ) ); // phpcs:ignore
		$u   = is_email( $who ) ? get_user_by( 'email', $who ) : get_user_by( 'login', $who );
		if ( ! $u ) {
			self::back( sprintf( 'No hay ninguna cuenta «%s» en este sitio. Créala con el formulario de al lado.', $who ), false );
		}
		// Staff and analyzer people keep what they have and add the role; everyone else keeps only this page.
		if ( self::is_staff( $u ) || in_array( Magen_Hub_Analyzers::ROLE, (array) $u->roles, true ) ) {
			$u->add_role( self::ROLE );
			$msg = sprintf( '%s ya puede entrar en MKT Fit y conserva sus otros accesos.', $u->user_login );
		} else {
			$u->set_role( self::ROLE );
			$msg = sprintf( '%s ya tiene el rol mktfit: solo verá la página MKT Fit.', $u->user_login );
		}
		self::audit( 'mk_granted', $u->user_login );
		self::back( $msg );
	}

	public static function do_create() {
		self::guard( 'magen_hub_mk_create' );
		$login = sanitize_user( wp_unslash( $_POST['login'] ?? '' ), true ); // phpcs:ignore
		$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ); // phpcs:ignore
		$name  = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ); // phpcs:ignore
		$pass  = (string) wp_unslash( $_POST['pass'] ?? '' ); // phpcs:ignore
		if ( '' === $login || ! is_email( $email ) ) {
			self::back( 'Escribe un usuario y un correo válidos.', false );
		}
		if ( username_exists( $login ) || email_exists( $email ) ) {
			self::back( 'Ese usuario o correo ya existe: usa «Dar acceso a una cuenta existente».', false );
		}
		if ( '' !== $pass && class_exists( 'Magen_Security' ) ) {
			$bad = Magen_Security::password_problem( $pass, false, array( $login, $email, $name ) );
			if ( $bad ) {
				self::back( $bad, false );
			}
		}
		$id = wp_insert_user( array(
			'user_login'   => $login,
			'user_email'   => $email,
			'display_name' => '' !== $name ? $name : $login,
			'first_name'   => $name,
			'user_pass'    => '' !== $pass ? $pass : wp_generate_password( 32, true, true ),
			'role'         => self::ROLE,
		) );
		if ( is_wp_error( $id ) ) {
			self::back( $id->get_error_message(), false );
		}
		self::audit( 'mk_granted', $login . ' (cuenta nueva)' );
		if ( '' !== $pass ) {
			self::back( sprintf( 'Cuenta %s creada con la contraseña que escribiste. Ya puede entrar en %s', $login, self::url() ) );
		}
		wp_new_user_notification( $id, null, 'user' );
		self::back( sprintf( 'Cuenta %s creada. Le llegó a %s un correo para crear su contraseña.', $login, $email ) );
	}

	public static function do_revoke() {
		self::guard( 'magen_hub_mk_revoke' );
		$u = get_userdata( (int) ( $_POST['user_id'] ?? 0 ) ); // phpcs:ignore
		if ( ! $u || ! in_array( self::ROLE, (array) $u->roles, true ) ) {
			self::back( 'Esa cuenta no tiene el rol mktfit.', false );
		}
		$only = self::only( $u );
		$u->remove_role( self::ROLE );
		if ( $only && class_exists( 'WP_Session_Tokens' ) ) {
			WP_Session_Tokens::get_instance( $u->ID )->destroy_all();
		}
		self::audit( 'mk_revoked', $u->user_login );
		self::back( sprintf( 'Se quitó el acceso a MKT Fit a %s.', $u->user_login ) );
	}

	public static function do_reset() {
		self::guard( 'magen_hub_mk_reset' );
		$u = get_userdata( (int) ( $_POST['user_id'] ?? 0 ) ); // phpcs:ignore
		if ( ! $u ) {
			self::back( 'Cuenta no encontrada.', false );
		}
		$r = retrieve_password( $u->user_login );
		self::audit( 'mk_reset', $u->user_login );
		self::back( true === $r ? sprintf( 'Enlace para crear la contraseña enviado a %s.', $u->user_email ) : 'No se pudo enviar el correo. Revisa MAGEN Mail.', true === $r );
	}

	/** Uploads reels (.mp4) and covers (.jpg) chosen in the console. Only the names of reels() are accepted. */
	public static function do_reels() {
		self::guard( 'magen_hub_mk_reels' );
		$files = isset( $_FILES['reels'] ) ? $_FILES['reels'] : null; // phpcs:ignore
		if ( ! $files || empty( $files['name'] ) ) {
			self::back( 'Elige los archivos de los reels (.mp4 y su portada .jpg).', false );
		}
		$ok          = wp_list_pluck( Magen_Hub_MktFit_Page::reels(), 'file' );
		list( $dir ) = self::reel_dir();
		wp_mkdir_p( $dir );
		$done = array();
		$skip = array();
		foreach ( (array) $files['name'] as $i => $name ) {
			$name = sanitize_file_name( (string) $name );
			$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			$base = pathinfo( $name, PATHINFO_FILENAME );
			$tmp  = $files['tmp_name'][ $i ] ?? '';
			if ( UPLOAD_ERR_OK !== (int) ( $files['error'][ $i ] ?? 1 ) || ! is_uploaded_file( $tmp ) || ! in_array( $base, $ok, true ) || ! in_array( $ext, array( 'mp4', 'jpg' ), true ) ) {
				$skip[] = $name;
				continue;
			}
			$head = (string) file_get_contents( $tmp, false, null, 0, 12 ); // phpcs:ignore
			$real = 'mp4' === $ext ? 'ftyp' === substr( $head, 4, 4 ) : "\xFF\xD8\xFF" === substr( $head, 0, 3 );
			if ( ! $real || ! move_uploaded_file( $tmp, $dir . $base . '.' . $ext ) ) {
				$skip[] = $name;
				continue;
			}
			$done[] = $base . '.' . $ext;
		}
		self::audit( 'mk_reels', implode( ', ', $done ) );
		self::back( ( $done ? sprintf( 'Subidos: %s.', implode( ', ', $done ) ) : 'No se subió nada.' ) . ( $skip ? sprintf( ' No se aceptaron: %s (solo los reels de la lista, .mp4 y .jpg).', implode( ', ', $skip ) ) : '' ), (bool) $done );
	}

	/* ---------- the page and its reels ---------- */

	/** Reels folder in uploads: <file>.mp4, <file>.jpg (cover). */
	public static function reel_dir() {
		$up = wp_upload_dir( null, false );
		return array( trailingslashit( $up['basedir'] ) . 'magen-hub/mktfit/', trailingslashit( $up['baseurl'] ) . 'magen-hub/mktfit/' );
	}

	/** Streams a reel as a download (the marketing team posts them) and writes it to the audit log. */
	private static function download( $file ) {
		$ok = wp_list_pluck( Magen_Hub_MktFit_Page::reels(), 'file' );
		if ( ! in_array( $file, $ok, true ) ) {
			status_header( 404 );
			exit;
		}
		list( $dir ) = self::reel_dir();
		$path        = $dir . $file . '.mp4';
		if ( ! is_file( $path ) ) {
			status_header( 404 );
			exit;
		}
		self::touch( 'mk_download', $file . '.mp4' );
		header( 'Content-Type: video/mp4' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Content-Disposition: attachment; filename="magen-fit-' . $file . '.mp4"' );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore
		exit;
	}

	public static function maybe_render() {
		if ( ! self::on_page() ) {
			if ( is_user_logged_in() && self::only() && ( isset( $_GET['magen_hub_console'] ) || '/' . Magen_Hub_Console::slug() === self::path() || '/' . Magen_Hub_Analyzers::slug() === self::path() ) ) { // phpcs:ignore
				wp_safe_redirect( self::url() );
				exit;
			}
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url() ) );
			exit;
		}
		if ( ! self::can_enter() ) {
			status_header( 403 );
			Magen_Hub_MktFit_Page::denied();
			exit;
		}
		if ( isset( $_GET['descargar'] ) ) { // phpcs:ignore
			self::download( sanitize_file_name( wp_unslash( $_GET['descargar'] ) ) ); // phpcs:ignore
		}
		self::touch( 'mk_page', 'MKT Fit' );
		Magen_Hub_MktFit_Page::render();
		exit;
	}
}
