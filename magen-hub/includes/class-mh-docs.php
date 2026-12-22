<?php
/**
 * Role «Interno» and the «Documentos» tab of the internal «Analizadores» page (pedidos de muo, 21-dic: partners and
 * lawyers; «el rol Interno es el único rol, además del admin, con acceso a Analizadores»). Private files (patent
 * draft, contracts…) live in the hub's private folder, never in a public URL, and are downloaded through the page after
 * the role check. Interno people only reach this page.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_Docs {

	const ROLE = 'magen_interno';
	const CAP  = 'magen_docs_internos';

	const NAME = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,119}\.(docx|pdf|xlsx|pptx|odt)$/';
	const MIME = array(
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'pdf'  => 'application/pdf',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
		'odt'  => 'application/vnd.oasis.opendocument.text',
	);

	public static function init() {
		add_action( 'admin_post_magen_hub_docs_upload', array( __CLASS__, 'do_upload' ) );
		add_action( 'admin_post_magen_hub_docs_delete', array( __CLASS__, 'do_delete' ) );
		add_action( 'admin_post_magen_hub_int_grant', array( __CLASS__, 'do_grant' ) );
		add_action( 'admin_post_magen_hub_int_revoke', array( __CLASS__, 'do_revoke' ) );
		add_action( 'admin_post_magen_hub_int_create', array( __CLASS__, 'do_create' ) );
		add_action( 'init', array( __CLASS__, 'ensure_role' ), 6 );
		add_action( 'admin_init', array( __CLASS__, 'preload' ) );
		add_action( 'parse_request', array( __CLASS__, 'preload' ), 0 );
	}

	/**
	 * Documents shipped inside the plugin zip («documentos-iniciales/», only in the copy given to muo, never in the
	 * repo) are moved once to the private folder, so the tab is not empty after installing. A document removed from
	 * the console does not come back.
	 */
	public static function preload() {
		$src = MAGEN_HUB_DIR . 'documentos-iniciales';
		if ( ! is_dir( $src ) ) {
			return;
		}
		$done = (array) get_option( 'magen_hub_docs_preloaded', array() );
		foreach ( (array) glob( $src . '/*' ) as $f ) {
			$n = basename( $f );
			$k = $n . '|' . filesize( $f );
			if ( preg_match( self::NAME, $n ) && ! in_array( $k, $done, true ) && @copy( $f, self::dir() . '/' . $n ) ) { // phpcs:ignore
				$done[] = $k;
				Magen_Hub_DB::audit( 'docs_upload', 0, $n . ' (incluido en el instalador)' );
			}
		}
		update_option( 'magen_hub_docs_preloaded', $done, false );
		// Leave no copy in the public plugin folder.
		foreach ( (array) glob( $src . '/*' ) as $f ) {
			@unlink( $f ); // phpcs:ignore
		}
		@rmdir( $src ); // phpcs:ignore
	}

	/** Role «Interno»: the «Analizadores» page plus the internal documents, nothing else. */
	public static function ensure_role() {
		if ( ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, 'Interno', array( 'read' => true, Magen_Hub_Analyzers::CAP => true, self::CAP => true ) );
		}
		$admin = get_role( 'administrator' );
		if ( $admin && ! $admin->has_cap( self::CAP ) ) {
			$admin->add_cap( self::CAP );
		}
	}

	public static function users() {
		return get_users( array( 'role' => self::ROLE, 'orderby' => 'login', 'number' => 500 ) );
	}

	public static function dir() {
		$d = Magen_Hub_Storage::dir() . '/documentos';
		Magen_Hub_Storage::prepare_dir( $d );
		return $d;
	}

	/** The role «Interno» and administrators (never the mirror's per-customer users). */
	public static function can_see( $u = null ) {
		$u = $u ? $u : wp_get_current_user();
		return $u && $u->exists() && user_can( $u, self::CAP ) && 0 !== strpos( (string) $u->user_login, 'mc_' );
	}

	/** «MAGEN-patente-SaaS.docx» → «MAGEN patente SaaS». */
	public static function title( $name ) {
		return trim( preg_replace( '/[-_]+/', ' ', preg_replace( '/\.[a-z]+$/i', '', $name ) ) );
	}

	public static function all() {
		$out = array();
		foreach ( (array) glob( self::dir() . '/*' ) as $p ) {
			$n = basename( $p );
			if ( ! is_file( $p ) || ! preg_match( self::NAME, $n ) ) {
				continue;
			}
			$out[] = array( 'name' => $n, 'title' => self::title( $n ), 'ext' => strtolower( pathinfo( $n, PATHINFO_EXTENSION ) ), 'size' => filesize( $p ), 'time' => filemtime( $p ) );
		}
		usort( $out, function ( $a, $b ) { return $b['time'] - $a['time']; } );
		return $out;
	}

	public static function url( $name ) {
		return add_query_arg( 'doc', rawurlencode( $name ), Magen_Hub_Analyzers::url() );
	}

	/** Download, called from the page after its login and access checks. */
	public static function serve() {
		$n = isset( $_GET['doc'] ) ? sanitize_file_name( wp_unslash( $_GET['doc'] ) ) : ''; // phpcs:ignore
		$p = self::dir() . '/' . $n;
		if ( ! self::can_see() || ! preg_match( self::NAME, $n ) || ! is_file( $p ) ) {
			status_header( 404 );
			exit;
		}
		Magen_Hub_DB::audit( 'an_doc', get_current_user_id(), $n );
		$ext = strtolower( pathinfo( $n, PATHINFO_EXTENSION ) );
		nocache_headers();
		header( 'Content-Type: ' . self::MIME[ $ext ] );
		header( 'Content-Length: ' . filesize( $p ) );
		header( 'Content-Disposition: attachment; filename="' . $n . '"' );
		header( 'Cache-Control: private, no-store' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		readfile( $p ); // phpcs:ignore
		exit;
	}

	/* ---------- admin ---------- */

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

	public static function do_upload() {
		self::guard( 'magen_hub_docs_upload' );
		$f = isset( $_FILES['doc'] ) ? $_FILES['doc'] : array(); // phpcs:ignore
		if ( empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) || ! empty( $f['error'] ) ) {
			self::back( 'No llegó el archivo. Límite de subida de este sitio: ' . size_format( wp_max_upload_size() ) . '.', false );
		}
		$n = sanitize_file_name( remove_accents( wp_unslash( $f['name'] ) ) );
		$n = preg_replace( '/[^A-Za-z0-9._-]+/', '-', $n );
		if ( ! preg_match( self::NAME, $n ) ) {
			self::back( 'Solo documentos .docx, .pdf, .xlsx, .pptx u .odt.', false );
		}
		if ( ! move_uploaded_file( $f['tmp_name'], self::dir() . '/' . $n ) ) { // phpcs:ignore
			self::back( 'No se pudo guardar el documento.', false );
		}
		Magen_Hub_DB::audit( 'docs_upload', 0, $n );
		self::back( 'Documento «' . self::title( $n ) . '» publicado en la pestaña Documentos.' );
	}

	public static function do_delete() {
		self::guard( 'magen_hub_docs_delete' );
		$n = isset( $_POST['doc'] ) ? sanitize_file_name( wp_unslash( $_POST['doc'] ) ) : ''; // phpcs:ignore
		if ( preg_match( self::NAME, $n ) && is_file( self::dir() . '/' . $n ) ) {
			@unlink( self::dir() . '/' . $n ); // phpcs:ignore
			Magen_Hub_DB::audit( 'docs_delete', 0, $n );
		}
		self::back( 'Documento quitado.' );
	}

	/** Gives the role. Staff accounts keep their roles and add it; anyone else gets only «Interno». */
	public static function do_grant() {
		self::guard( 'magen_hub_int_grant' );
		$who = trim( sanitize_text_field( wp_unslash( $_POST['who'] ?? '' ) ) ); // phpcs:ignore
		$u   = is_email( $who ) ? get_user_by( 'email', $who ) : get_user_by( 'login', $who );
		if ( ! $u ) {
			self::back( sprintf( 'No hay ninguna cuenta «%s» en este sitio.', $who ), false );
		}
		$staff = user_can( $u, 'manage_options' ) || user_can( $u, Magen_Hub::CAP ) || user_can( $u, 'edit_posts' );
		$staff ? $u->add_role( self::ROLE ) : $u->set_role( self::ROLE );
		Magen_Hub_DB::audit( 'int_granted', 0, $u->user_login );
		self::back( sprintf( '%s ya tiene el rol Interno: ve la pestaña Documentos de la página Analizadores.', $u->user_login ) );
	}

	public static function do_create() {
		self::guard( 'magen_hub_int_create' );
		$login = sanitize_user( wp_unslash( $_POST['login'] ?? '' ), true ); // phpcs:ignore
		$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ); // phpcs:ignore
		$name  = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ); // phpcs:ignore
		$pass  = (string) wp_unslash( $_POST['pass'] ?? '' ); // phpcs:ignore
		if ( '' === $login || ! is_email( $email ) ) {
			self::back( 'Escribe un usuario y un correo válidos.', false );
		}
		if ( username_exists( $login ) || email_exists( $email ) ) {
			self::back( 'Ese usuario o correo ya existe: usa «Dar el rol Interno a una cuenta existente».', false );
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
		Magen_Hub_DB::audit( 'int_granted', 0, $login . ' (cuenta nueva)' );
		if ( '' === $pass ) {
			wp_new_user_notification( $id, null, 'user' );
			self::back( sprintf( 'Cuenta Interno %s creada. Le llegó a %s un correo para crear su contraseña.', $login, $email ) );
		}
		self::back( sprintf( 'Cuenta Interno %s creada. Ya puede entrar en %s', $login, Magen_Hub_Analyzers::url() ) );
	}

	/** Console card (tab «Analizadores», administrators): people with the role and the documents. */
	public static function console_card( $form ) {
		$docs = self::all();
		$out  = '<div class="hc-card"><div class="hc-card-h"><h2>Rol Interno y documentos (' . count( self::users() ) . ' personas, ' . count( $docs ) . ' documentos)</h2></div>'
			. '<p class="hc-muted">La página Analizadores es solo para el rol <b>Interno</b> (socios y abogados) y los administradores. Ellos ven la pestaña «Documentos» y descargan los archivos. Entran con su usuario en <a href="' . esc_url( Magen_Hub_Analyzers::url() ) . '" target="_blank" rel="noopener">' . esc_html( wp_parse_url( Magen_Hub_Analyzers::url(), PHP_URL_PATH ) ) . '</a> y no ven nada más del sitio. Cada descarga queda en el registro.</p>'
			. '<section class="hc-grid2"><div>'
			. '<h3>Crear un usuario Interno</h3>' . $form( 'magen_hub_int_create', null, '<p><input type="text" name="login" required placeholder="usuario" style="width:100%"></p><p><input type="email" name="email" required placeholder="correo" style="width:100%"></p><p><input type="text" name="name" placeholder="nombre (opcional)" style="width:100%"></p><p><input type="text" name="pass" autocomplete="new-password" minlength="10" placeholder="contraseña (opcional: si la dejas vacía le llega un correo)" style="width:100%"></p><button class="hc-btn">Crear usuario Interno</button>' )
			. '<h3>Dar el rol Interno a una cuenta existente</h3>' . $form( 'magen_hub_int_grant', null, '<p><input type="text" name="who" required placeholder="usuario o correo" style="width:100%"></p><button class="hc-btn">Dar el rol Interno</button>' )
			. '</div><div>'
			. '<h3>Documentos</h3>' . str_replace( '<form ', '<form data-hc-max="' . (int) wp_max_upload_size() . '" ', $form( 'magen_hub_docs_upload', null, '<p><input type="file" name="doc" accept=".docx,.pdf,.xlsx,.pptx,.odt" required></p><button class="hc-btn">Subir documento</button>', '', true ) )
			. '<p class="hc-muted">Un archivo con el mismo nombre se reemplaza. También puedes copiarlo a <code>' . esc_html( self::folder_label() ) . '</code>.</p>';
		foreach ( $docs as $d ) {
			$out .= '<p>' . esc_html( $d['title'] ) . ' <small class="hc-muted">' . esc_html( strtoupper( $d['ext'] ) . ' · ' . size_format( $d['size'] ) ) . '</small> '
				. $form( 'magen_hub_docs_delete', null, '<input type="hidden" name="doc" value="' . esc_attr( $d['name'] ) . '"><button class="hc-btn hc-btn-sm hc-btn-danger">Quitar</button>', '¿Quitar «' . $d['title'] . '»?', false, 'hc-inline' ) . '</p>';
		}
		$out .= '</div></section>';
		return $out . '</div>';
	}

	public static function do_revoke() {
		self::guard( 'magen_hub_int_revoke' );
		$u = get_userdata( (int) ( $_POST['user_id'] ?? 0 ) ); // phpcs:ignore
		if ( ! $u || ! in_array( self::ROLE, (array) $u->roles, true ) ) {
			self::back( 'Esa cuenta no tiene el rol Interno.', false );
		}
		$u->remove_role( self::ROLE );
		if ( ! $u->roles && class_exists( 'WP_Session_Tokens' ) ) {
			WP_Session_Tokens::get_instance( $u->ID )->destroy_all();
		}
		Magen_Hub_DB::audit( 'int_revoked', 0, $u->user_login );
		self::back( sprintf( 'Se quitó el rol Interno a %s.', $u->user_login ) );
	}

	public static function folder_label() {
		return str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( self::dir() ) );
	}
}
