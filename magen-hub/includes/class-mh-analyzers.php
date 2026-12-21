<?php
/**
 * «Analizadores»: an internal site inside the hub (default /analizadores/) for people who may only use the analyzers.
 *
 * - Role «Analizadores MAGEN» (magen_analizadores) with the capability magen_analyzers_use and nothing else.
 * - The page lists the analyzers installed on this site (NGS and karyotype), the MAGEN Fit demo (static, disconnected)
 *   and the training videos. People with only this role cannot reach wp-admin or any other page of the site.
 * - Every sign-in, sign-out and analyzer opening is written to the hub audit log; the console tab «Analizadores»
 *   shows who has access, when each person last connected and lets administrators grant or remove access.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_Analyzers {

	const ROLE = 'magen_analizadores';
	const CAP  = 'magen_analyzers_use';
	const SEED = 'casamen.demo';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'ensure_role' ), 5 );
		add_action( 'parse_request', array( __CLASS__, 'maybe_render' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'gate_front' ), 2 );
		add_action( 'admin_init', array( __CLASS__, 'gate_admin' ), 1 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar_visible' ), 99 );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 30, 3 );
		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 20, 2 );
		add_action( 'wp_logout', array( __CLASS__, 'on_logout' ), 5 );
		add_action( 'wp_footer', array( __CLASS__, 'back_button' ), 99 );
		add_filter( 'magen_brand_home_tiles', array( __CLASS__, 'home_tile' ) );
		// The NGS analyzer only lets in its own roles: open it (page and relay) to this role too.
		add_filter( 'option_ngs_analyzer_allowed_roles', array( __CLASS__, 'ngs_roles' ) );
		add_filter( 'default_option_ngs_analyzer_allowed_roles', array( __CLASS__, 'ngs_roles' ) );
		add_filter( 'ngs_relay_allow_user', array( __CLASS__, 'ngs_relay' ), 10, 2 );
		// «Exigir organización» of the NGS hub: Interno and analyzer people belong to no NGS organization.
		add_filter( 'wp_authenticate_user', array( __CLASS__, 'auth_remember' ), 9, 2 );
		add_filter( 'option_ngs_hub_require_tenant', array( __CLASS__, 'no_tenant_needed' ) );
		foreach ( array( 'grant', 'create', 'revoke', 'reset' ) as $a ) {
			add_action( 'admin_post_magen_hub_an_' . $a, array( __CLASS__, 'do_' . $a ) );
		}
	}

	/* ---------- role, seed and settings ---------- */

	public static function ensure_role() {
		if ( ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, 'Analizadores MAGEN', array( 'read' => true, self::CAP => true ) );
		}
		$admin = get_role( 'administrator' );
		if ( $admin && ! $admin->has_cap( self::CAP ) ) {
			$admin->add_cap( self::CAP );
		}
		self::seed();
	}

	/** First user of the page (pedido de muo): casamen.demo gets the role as soon as the account exists on this site. */
	public static function seed() {
		// Since 1.11.0 the page is only for «Interno» and administrators: no account gets access on its own.
		if ( true || get_option( 'magen_hub_an_seeded' ) ) {
			return;
		}
		$u = get_user_by( 'login', self::SEED );
		if ( ! $u ) {
			return;
		}
		self::apply_role( $u );
		update_option( 'magen_hub_an_seeded', time(), false );
		self::audit( 'an_granted', $u->user_login . ' (primer usuario)', $u->ID );
	}

	/** Gives the role. Analyzer people keep only this role; staff accounts keep theirs and add it. */
	private static function apply_role( WP_User $u ) {
		if ( self::is_staff( $u ) ) {
			$u->add_role( self::ROLE );
			return 'add';
		}
		$u->set_role( self::ROLE );
		return 'set';
	}

	private static function is_staff( $u ) {
		if ( user_can( $u, 'manage_options' ) || user_can( $u, Magen_Hub::CAP ) || user_can( $u, 'edit_posts' ) ) {
			return true;
		}
		return class_exists( 'Magen_Security' ) && Magen_Security::is_staff( $u );
	}

	/** True for people who may only use the analyzers (the role without any staff capability). */
	public static function only( $u = null ) {
		$u = $u ? $u : wp_get_current_user();
		$u = $u instanceof WP_User ? $u : get_userdata( (int) $u );
		$roles = array( self::ROLE, Magen_Hub_Docs::ROLE ); // «Interno» people are locked to this page too.
		return $u && $u->exists() && array_intersect( $roles, (array) $u->roles ) && ! self::is_staff( $u );
	}

	public static function can_enter( $u = null ) {
		$u = $u ? $u : wp_get_current_user();
		// muo (21-dic): «el rol Interno es el único rol, además del admin, con acceso a Analizadores».
		return $u && $u->exists() && ( user_can( $u, 'manage_options' ) || in_array( Magen_Hub_Docs::ROLE, (array) $u->roles, true ) );
	}

	public static function slug() {
		$s = sanitize_title( (string) Magen_Hub::setting( 'analyzers_slug' ) );
		return '' !== $s ? $s : 'analizadores';
	}

	public static function url( $args = array() ) {
		$base = home_url( '/' . self::slug() . '/' );
		return $args ? add_query_arg( $args, $base ) : $base;
	}

	private static function page_with( $shortcode ) {
		global $wpdb;
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND post_content LIKE %s ORDER BY ID ASC LIMIT 1", '%[' . $wpdb->esc_like( $shortcode ) . '%' ) ); // phpcs:ignore
		return $id ? get_permalink( $id ) : '';
	}

	/** Analyzers shown on the page. Others can be added with the filter «magen_hub_analyzers». */
	public static function analyzers() {
		$cario = (string) Magen_Hub::setting( 'cario_url' );
		$list  = array(
			'ngs'       => array(
				'name'      => 'Analizador NGS',
				'brand'     => 'Magen Fold',
				'text'      => 'Carga el informe del laboratorio (PDF o VCF) y obtén la interpretación de cada variante, la proteína en 3D y el informe final.',
				'icon'      => 'dna',
				'shortcode' => 'ngs_alphafold_analyzer',
				'url'       => Magen_Hub_NGS::analyzer_url(),
				'active'    => Magen_Hub_NGS::is_active(),
			),
			'cariotipo' => array(
				'name'      => 'Analizador de cariotipo',
				'brand'     => 'Sinapsa',
				'text'      => 'De las fotos de la metafase al cariotipo ordenado, el mapa cromosómico y la fórmula ISCN, con la propuesta de la IA para revisar.',
				'icon'      => 'chromo',
				'shortcode' => 'cariotipo_analyzer',
				'url'       => '' !== $cario ? $cario : self::page_with( 'cariotipo_analyzer' ),
				'active'    => '' !== $cario || shortcode_exists( 'cariotipo_analyzer' ),
			),
		);
		return apply_filters( 'magen_hub_analyzers', $list );
	}

	/* ---------- NGS integration ---------- */

	public static function ngs_roles( $roles ) {
		$roles = is_array( $roles ) ? $roles : array( 'subscriber', 'contributor', 'author', 'editor', 'administrator', 'ngs_tenant', 'ngs_user' );
		foreach ( array( self::ROLE, Magen_Hub_Docs::ROLE ) as $r ) {
			if ( ! in_array( $r, $roles, true ) ) {
				$roles[] = $r;
			}
		}
		return $roles;
	}

	private static $auth_user = null;

	public static function auth_remember( $user, $password ) {
		self::$auth_user = $user instanceof WP_User ? $user : null;
		return $user;
	}

	/** Off for the person signing in or using the site when they have the role Interno or Analizadores (suspensions still apply). */
	public static function no_tenant_needed( $value ) {
		$u = self::$auth_user ? self::$auth_user : ( did_action( 'set_current_user' ) ? wp_get_current_user() : null );
		if ( $u && $u->exists() && array_intersect( array( self::ROLE, Magen_Hub_Docs::ROLE ), (array) $u->roles ) ) {
			return 0;
		}
		return $value;
	}

	public static function ngs_relay( $ok, $user ) {
		return $ok || ( $user && ( user_can( $user, self::CAP ) || user_can( $user, Magen_Hub::CAP ) ) );
	}

	/* ---------- access rules ---------- */

	/** Request path relative to the site home, e.g. «/analizadores». */
	private static function path() {
		$path = wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return '/' . trim( substr( (string) $path, strlen( rtrim( (string) $home, '/' ) ) ), '/' );
	}

	private static function on_page() {
		return isset( $_GET['magen_analizadores'] ) || '/' . self::slug() === self::path(); // phpcs:ignore
	}

	/** Key of the analyzer shown on the current front-end page, or ''. */
	private static function current_analyzer() {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return '';
		}
		foreach ( self::analyzers() as $k => $a ) {
			if ( ! empty( $a['shortcode'] ) && has_shortcode( $post->post_content, $a['shortcode'] ) ) {
				return $k;
			}
		}
		return '';
	}

	public static function gate_front() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$k = self::current_analyzer();
		if ( $k && user_can( wp_get_current_user(), self::CAP ) ) {
			self::touch( 'an_open', $k );
		}
		if ( ! self::only() || $k || is_robots() || is_favicon() ) {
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
		foreach ( self::analyzers() as $a ) {
			if ( $requested && ! empty( $a['url'] ) && 0 === strpos( $requested, $a['url'] ) ) {
				return $requested;
			}
		}
		return self::url();
	}

	/** «← Analizadores» on the analyzer pages, so the analyzer people always find the way back. */
	public static function back_button() {
		if ( ! is_user_logged_in() || ! user_can( wp_get_current_user(), self::CAP ) || ! self::current_analyzer() ) {
			return;
		}
		echo '<a href="' . esc_url( self::url() ) . '" style="position:fixed;right:14px;bottom:14px;z-index:2147483000;display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:999px;background:#0b2545;color:#fff;font:600 13px/1.2 system-ui,sans-serif;text-decoration:none;box-shadow:0 6px 18px rgba(11,37,69,.25)">&larr; Analizadores</a>';
	}

	public static function home_tile( $t ) {
		if ( self::can_enter() ) {
			array_splice( $t, 1, 0, array( array( self::url(), 'screenoptions', 'Analizadores', 'Página interna con los analizadores, la demo de MAGEN Fit y los videos.', false ) ) );
		}
		return $t;
	}

	/* ---------- connections ---------- */

	private static function audit( $action, $detail, $uid = null ) {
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
		if ( ! $user instanceof WP_User || ! user_can( $user, self::CAP ) || user_can( $user, 'manage_options' ) ) {
			return;
		}
		update_user_meta( $user->ID, 'magen_an_last_login', time() );
		update_user_meta( $user->ID, 'magen_an_last_ip', Magen_Hub::client_ip() );
		update_user_meta( $user->ID, 'magen_an_logins', (int) get_user_meta( $user->ID, 'magen_an_logins', true ) + 1 );
		self::audit( 'an_login', $login, $user->ID );
	}

	public static function on_logout( $uid = 0 ) {
		$uid = $uid ? (int) $uid : get_current_user_id();
		$u   = $uid ? get_userdata( $uid ) : null;
		if ( $u && user_can( $u, self::CAP ) && ! user_can( $u, 'manage_options' ) ) {
			self::audit( 'an_logout', $u->user_login, $uid );
		}
	}

	/** Activity on the page or an analyzer: last-seen time, and one audit line per user and place every 15 minutes. */
	public static function touch( $action, $what ) {
		$uid = get_current_user_id();
		if ( ! $uid || user_can( $uid, 'manage_options' ) ) {
			return;
		}
		update_user_meta( $uid, 'magen_an_last_seen', time() );
		if ( 'an_open' === $action ) {
			update_user_meta( $uid, 'magen_an_last_tool', $what );
		}
		$key = 'mh_an_' . md5( $uid . '|' . $action . '|' . $what );
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, 15 * MINUTE_IN_SECONDS );
		$a = self::analyzers();
		self::audit( $action, isset( $a[ $what ] ) ? $a[ $what ]['name'] : $what );
	}

	/** People with a page role: «Interno» (the only one that enters now) and the old «Analizadores» accounts. Mirror users (mc_*) are counted apart. */
	public static function users() {
		$all = get_users( array( 'role__in' => array( Magen_Hub_Docs::ROLE, self::ROLE ), 'orderby' => 'login', 'number' => 500 ) );
		return array_values( array_filter( $all, function ( $u ) { return 0 !== strpos( $u->user_login, 'mc_' ); } ) );
	}

	/* ---------- admin actions (from the hub console) ---------- */

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( $action ) ) {
			wp_die( 'No autorizado.', 'MAGEN Hub', array( 'response' => 403 ) );
		}
	}

	private static function back( $msg, $ok = true ) {
		$to = isset( $_POST['_mh_back'] ) ? esc_url_raw( wp_unslash( $_POST['_mh_back'] ) ) : ''; // phpcs:ignore
		$to = $to && Magen_Hub_Console::back_ok( $to ) ? $to : Magen_Hub_Console::url( array( 'v' => 'analizadores' ) );
		wp_safe_redirect( add_query_arg( array( 'magen_msg' => rawurlencode( $msg ), 'magen_ok' => $ok ? 1 : 0 ), remove_query_arg( array( 'magen_msg', 'magen_ok' ), $to ) ) );
		exit;
	}

	public static function do_grant() {
		self::guard( 'magen_hub_an_grant' );
		$who = trim( sanitize_text_field( wp_unslash( $_POST['who'] ?? '' ) ) ); // phpcs:ignore
		$u   = is_email( $who ) ? get_user_by( 'email', $who ) : get_user_by( 'login', $who );
		if ( ! $u ) {
			self::back( sprintf( 'No hay ninguna cuenta «%s» en este sitio. Créala con el formulario de al lado.', $who ), false );
		}
		$how = self::apply_role( $u );
		self::audit( 'an_granted', $u->user_login );
		self::back( 'add' === $how ? sprintf( '%s ya puede usar los analizadores (es del equipo: conserva sus otros permisos).', $u->user_login ) : sprintf( '%s ya tiene el rol Analizadores: solo verá los analizadores.', $u->user_login ) );
	}

	public static function do_create() {
		self::guard( 'magen_hub_an_create' );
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
		self::audit( 'an_granted', $login . ' (cuenta nueva)' );
		if ( '' !== $pass ) {
			self::back( sprintf( 'Cuenta %s creada con la contraseña que escribiste. Ya puede entrar en %s', $login, self::url() ) );
		}
		wp_new_user_notification( $id, null, 'user' );
		self::back( sprintf( 'Cuenta %s creada. Le llegó a %s un correo para crear su contraseña.', $login, $email ) );
	}

	public static function do_revoke() {
		self::guard( 'magen_hub_an_revoke' );
		$u = get_userdata( (int) ( $_POST['user_id'] ?? 0 ) ); // phpcs:ignore
		if ( ! $u || ! array_intersect( array( self::ROLE, Magen_Hub_Docs::ROLE ), (array) $u->roles ) ) {
			self::back( 'Esa cuenta no tiene acceso a la página Analizadores.', false );
		}
		$only = self::only( $u );
		$u->remove_role( self::ROLE );
		$u->remove_role( Magen_Hub_Docs::ROLE );
		if ( $only && class_exists( 'WP_Session_Tokens' ) ) {
			WP_Session_Tokens::get_instance( $u->ID )->destroy_all();
		}
		self::audit( 'an_revoked', $u->user_login );
		self::back( sprintf( 'Se quitó el acceso a %s.', $u->user_login ) );
	}

	public static function do_reset() {
		self::guard( 'magen_hub_an_reset' );
		$u = get_userdata( (int) ( $_POST['user_id'] ?? 0 ) ); // phpcs:ignore
		if ( ! $u ) {
			self::back( 'Cuenta no encontrada.', false );
		}
		$r = retrieve_password( $u->user_login );
		self::audit( 'an_reset', $u->user_login );
		self::back( true === $r ? sprintf( 'Enlace para crear la contraseña enviado a %s.', $u->user_email ) : 'No se pudo enviar el correo. Revisa MAGEN Mail.', true === $r );
	}

	/* ---------- the internal page ---------- */

	public static function maybe_render() {
		if ( ! self::on_page() ) {
			// The hub console is not for analyzer people: send them to their page instead of «Sin acceso».
			if ( is_user_logged_in() && self::only() && ( isset( $_GET['magen_hub_console'] ) || '/' . Magen_Hub_Console::slug() === self::path() ) ) { // phpcs:ignore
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
			Magen_Hub_Analyzers_Page::denied();
			exit;
		}
		if ( isset( $_GET['caso'], $_GET['pag'] ) ) { // phpcs:ignore
			Magen_Hub_Cases::serve();
		}
		if ( isset( $_GET['doc'] ) ) { // phpcs:ignore
			Magen_Hub_Docs::serve();
		}
		self::touch( 'an_page', 'page' );
		Magen_Hub_Analyzers_Page::render();
		exit;
	}
}
