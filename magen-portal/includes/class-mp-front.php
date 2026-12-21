<?php
/**
 * Public side: registration with informed consent, login, profile with «Mis solicitudes», new request with
 * payment proof, payment resubmission and delivered report. Clients never see wp-admin.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Portal_Front {

	private static $errors = array();
	private static $form   = '';

	public static function init() {
		add_shortcode( 'magen_portal', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'magen_perfil', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'magen_registro', function () {
			return is_user_logged_in() ? self::shortcode() : self::wrap( self::auth_forms( 'registro' ) );
		} );
		add_shortcode( 'magen_acceso', function () {
			return is_user_logged_in() ? self::shortcode() : self::wrap( self::auth_forms( 'acceso' ) );
		} );
		add_action( 'template_redirect', array( __CLASS__, 'handle_post' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'block_admin' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ) );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
	}

	/* ---------- access rules ---------- */

	public static function block_admin() {
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( Magen_Portal::is_client_only() ) {
			wp_safe_redirect( Magen_Portal::portal_url() );
			exit;
		}
	}

	public static function admin_bar( $show ) {
		return Magen_Portal::is_client_only() ? false : $show;
	}

	public static function login_redirect( $to, $requested, $user ) {
		if ( $user instanceof WP_User && Magen_Portal::is_client_only( $user ) ) {
			return Magen_Portal::portal_url();
		}
		return $to;
	}

	public static function assets() {
		self::header_link();
		global $post;
		if ( ! $post ) {
			return;
		}
		// The shortcode can sit in the page content or inside an Elementor/Wakoo design (Shortcode widget).
		$src = (string) $post->post_content . ' ' . (string) get_post_meta( $post->ID, '_elementor_data', true );
		if ( ! preg_match( '/\[magen_(portal|perfil|registro|acceso|legal)/', $src ) ) {
			return;
		}
		self::enqueue();
		nocache_headers();
	}

	/** Client portal button for the Magen Fold header (only added by the script where the header lacks it). */
	public static function header_link() {
		if ( ! Magen_Portal::setting( 'header_link' ) || is_admin() ) {
			return;
		}
		wp_enqueue_script( 'magen-portal-header', MAGEN_PORTAL_URL . 'assets/header-link.js', array(), MAGEN_PORTAL_VERSION, true );
		wp_localize_script( 'magen-portal-header', 'magenPortalHeader', array(
			'url'    => Magen_Portal::portal_url(),
			'labels' => array( 'es' => 'Portal de clientes', 'en' => 'Client portal', 'fr' => 'Espace client', 'he' => 'פורטל לקוחות', 'it' => 'Area clienti', 'zh' => '客戶入口' ),
		) );
		wp_register_style( 'magen-portal-header', false, array(), MAGEN_PORTAL_VERSION );
		wp_enqueue_style( 'magen-portal-header' );
		wp_add_inline_style( 'magen-portal-header', implode( '', array(
			'.elementor-widget-button.mp-hdr-link{display:block!important;flex:0 0 auto}',
			'.elementor-widget-button.mp-hdr-link .elementor-button{display:inline-flex;align-items:center;gap:7px;background:linear-gradient(135deg,rgba(42,102,152,.08),rgba(60,162,151,.12));border:1px solid rgba(60,162,151,.55);color:#0b2545}',
			'.elementor-widget-button.mp-hdr-link .elementor-button:hover{background:linear-gradient(135deg,#2A6698,#3CA297);border-color:transparent;color:#fff}',
			'.mp-hdr-link .elementor-button-icon{display:inline-flex}.mp-hdr-link .elementor-button-icon svg{width:1em;height:1em;fill:#3CA297}',
			'.mp-hdr-link .elementor-button:hover .elementor-button-icon svg{fill:#fff}',
			'@media (max-width:1100px){.mp-hdr-link .elementor-button{padding:9px 12px!important}.mp-hdr-link .elementor-button-text{display:none}}',
		) ) );
	}

	/** Also called from the shortcodes, in case the page builder renders them where the check above cannot see them. */
	public static function enqueue() {
		if ( wp_style_is( 'magen-portal', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style( 'magen-portal', MAGEN_PORTAL_URL . 'assets/portal.css', array(), MAGEN_PORTAL_VERSION );
		wp_enqueue_script( 'magen-portal', MAGEN_PORTAL_URL . 'assets/portal.js', array(), MAGEN_PORTAL_VERSION, true );
		wp_localize_script( 'magen-portal', 'magenPortal', array(
			'maxBytes' => self::max_bytes(),
			'maxText'  => size_format( self::max_bytes() ),
			'i18n'     => Magen_Portal_I18n::js(),
		) );
	}

	public static function max_bytes() {
		return (int) min( wp_max_upload_size(), max( 1, (int) Magen_Portal::setting( 'max_mb' ) ) * MB_IN_BYTES );
	}

	/* ---------- POST handling (before any output) ---------- */

	public static function handle_post() {
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) || empty( $_POST['magen_action'] ) ) { // phpcs:ignore
			return;
		}
		$action      = sanitize_key( wp_unslash( $_POST['magen_action'] ) ); // phpcs:ignore
		self::$form  = $action;
		if ( ! isset( $_POST['_magen_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_magen_nonce'] ) ), 'magen_' . $action ) ) {
			self::$errors[] = 'La página caducó. Recárgala e inténtalo de nuevo.';
			return;
		}
		switch ( $action ) {
			case 'login':
				self::do_login();
				break;
			case 'register':
				self::do_register();
				break;
			case 'new_request':
				self::do_new_request();
				break;
			case 'resubmit_payment':
				self::do_resubmit();
				break;
			case 'profile':
				self::do_profile();
				break;
			case 'legal_accept':
				self::do_legal_accept();
				break;
			case 'resend_verify':
				self::do_resend_verify();
				break;
		}
	}

	private static function post( $k ) {
		return isset( $_POST[ $k ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ) : ''; // phpcs:ignore
	}

	private static function rate_limited( $what, $max ) {
		$key = 'magen_rl_' . $what . '_' . md5( Magen_Portal::client_ip() );
		$n   = (int) get_transient( $key );
		if ( $n >= $max ) {
			return true;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return false;
	}

	private static function do_login() {
		if ( self::rate_limited( 'login', 20 ) ) {
			self::$errors[] = 'Demasiados intentos. Espera unos minutos.';
			return;
		}
		$user = wp_signon( array(
			'user_login'    => self::post( 'email' ),
			'user_password' => isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '', // phpcs:ignore
			'remember'      => ! empty( $_POST['remember'] ), // phpcs:ignore
		), is_ssl() );
		if ( is_wp_error( $user ) ) {
			$code = $user->get_error_code();
			if ( 'magen_unverified' === $code ) {
				self::$errors[]     = 'Confirma tu correo antes de entrar: abre el enlace que te enviamos.';
				self::$resend_email = self::post( 'email' );
			} else {
				self::$errors[] = 'magen_suspended' === $code ? 'Esta cuenta está suspendida. Escríbenos si crees que es un error.' : ( 'magen_locked' === $code ? wp_strip_all_tags( $user->get_error_message() ) : 'Correo o contraseña incorrectos.' );
			}
			return;
		}
		wp_safe_redirect( Magen_Portal::portal_url() );
		exit;
	}

	/** Email typed at login when the account still has to confirm its address. */
	private static $resend_email = '';

	private static function do_resend_verify() {
		if ( self::rate_limited( 'resend', 5 ) ) {
			self::$errors[] = 'Demasiados intentos. Espera unos minutos.';
			return;
		}
		$u = get_user_by( 'email', sanitize_email( self::post( 'email' ) ) );
		if ( $u && Magen_Portal_Accounts::unverified( $u->ID ) ) {
			Magen_Portal_Accounts::start_email_check( $u->ID );
		}
		// Same answer whether or not the account exists.
		wp_safe_redirect( Magen_Portal::portal_url( array( 'mp_msg' => 'verifica' ) ) );
		exit;
	}

	/** Country code + number → "+58 4141234567" (empty if the number is too short). */
	private static function phone_from_post() {
		$cc  = preg_replace( '/[^0-9]/', '', self::post( 'phone_cc' ) );
		$num = preg_replace( '/[^0-9]/', '', self::post( 'phone' ) );
		if ( '' === $cc ) {
			return strlen( $num ) >= 7 ? $num : '';
		}
		$num = ltrim( $num, '0' );
		return strlen( $num ) >= 6 ? '+' . $cc . ' ' . $num : '';
	}

	public static function countries() {
		return array(
			array( 'VE', '58', 'Venezuela' ), array( 'US', '1', 'Estados Unidos / Canadá' ), array( 'CO', '57', 'Colombia' ), array( 'ES', '34', 'España' ),
			array( 'MX', '52', 'México' ), array( 'AR', '54', 'Argentina' ), array( 'CL', '56', 'Chile' ), array( 'PE', '51', 'Perú' ),
			array( 'EC', '593', 'Ecuador' ), array( 'PA', '507', 'Panamá' ), array( 'CR', '506', 'Costa Rica' ), array( 'DO', '1', 'República Dominicana' ),
			array( 'PR', '1', 'Puerto Rico' ), array( 'BO', '591', 'Bolivia' ), array( 'PY', '595', 'Paraguay' ), array( 'UY', '598', 'Uruguay' ),
			array( 'GT', '502', 'Guatemala' ), array( 'HN', '504', 'Honduras' ), array( 'SV', '503', 'El Salvador' ), array( 'NI', '505', 'Nicaragua' ),
			array( 'CU', '53', 'Cuba' ), array( 'BR', '55', 'Brasil' ), array( 'IL', '972', 'Israel' ), array( 'FR', '33', 'Francia' ),
			array( 'IT', '39', 'Italia' ), array( 'PT', '351', 'Portugal' ), array( 'DE', '49', 'Alemania' ), array( 'GB', '44', 'Reino Unido' ),
			array( 'CH', '41', 'Suiza' ), array( 'BE', '32', 'Bélgica' ), array( 'NL', '31', 'Países Bajos' ), array( 'IE', '353', 'Irlanda' ),
			array( 'CA', '1', 'Canadá' ), array( 'AU', '61', 'Australia' ), array( 'AE', '971', 'Emiratos Árabes Unidos' ), array( 'CN', '86', 'China' ),
			array( 'TW', '886', 'Taiwán' ), array( 'JP', '81', 'Japón' ), array( 'IN', '91', 'India' ), array( 'RU', '7', 'Rusia' ),
		);
	}

	private static function flag( $iso ) {
		$out = '';
		foreach ( str_split( $iso ) as $ch ) {
			$out .= mb_chr( 0x1F1E6 + ord( $ch ) - 65, 'UTF-8' );
		}
		return $out;
	}

	/** Phone with country code selector. $current: stored "+58 4141234567" (or old free text). */
	private static function phone_field( $current = '', $required = true ) {
		$def = array( 'es' => 'VE', 'en' => 'US', 'fr' => 'FR', 'he' => 'IL' );
		$cc  = '';
		$num = (string) $current;
		if ( preg_match( '/^\+(\d{1,4})\s*(.*)$/', $num, $m ) ) {
			$cc  = $m[1];
			$num = $m[2];
		}
		$sel_iso = '';
		if ( isset( $_POST['phone_cc'] ) ) { // phpcs:ignore
			$sel_iso = sanitize_text_field( wp_unslash( $_POST['phone_cc_iso'] ?? '' ) ); // phpcs:ignore
			$num     = self::val( 'phone' );
		} elseif ( '' === $cc ) {
			$sel_iso = $def[ Magen_Portal_I18n::lang() ] ?? 'VE';
		}
		$opts = '';
		foreach ( self::countries() as $c ) {
			$on    = $sel_iso ? $sel_iso === $c[0] : ( $cc === $c[1] && '' === $opts );
			$opts .= '<option value="' . esc_attr( $c[1] ) . '" data-iso="' . esc_attr( $c[0] ) . '"' . ( $on ? ' selected' : '' ) . '>' . self::flag( $c[0] ) . ' +' . esc_html( $c[1] ) . ' · ' . esc_html( Magen_Portal_I18n::t( $c[2] ) ) . '</option>';
			if ( $on ) {
				$sel_iso = $c[0];
			}
		}
		return '<label class="mp-field mp-phone"><span class="mp-field-l">Teléfono</span><span class="mp-phone-row"><select name="phone_cc" aria-label="Código de país" data-mp-cc>' . $opts . '</select><input type="hidden" name="phone_cc_iso" value="' . esc_attr( $sel_iso ) . '"><span class="mp-field-in">' . self::icon( 'phone' ) . '<input type="tel" name="phone" inputmode="tel" value="' . esc_attr( $num ) . '" ' . ( $required ? 'required ' : '' ) . 'autocomplete="tel-national" placeholder="414 1234567"></span></span></label>';
	}

	/** Identity document: type (ID card or passport) + number. */
	private static function document_field( $type = '', $number = '' ) {
		if ( isset( $_POST['document_type'] ) ) { // phpcs:ignore
			$type   = self::post( 'document_type' );
			$number = self::val( 'document' );
		}
		return '<div class="mp-field mp-doc"><span class="mp-field-l">Documento de identidad</span><span class="mp-doc-row">'
			. '<label class="mp-seg-opt"><input type="radio" name="document_type" value="cedula"' . checked( 'pasaporte' !== $type, true, false ) . '> Cédula / ID</label>'
			. '<label class="mp-seg-opt"><input type="radio" name="document_type" value="pasaporte"' . checked( 'pasaporte', $type, false ) . '> Pasaporte</label></span>'
			. '<span class="mp-field-in">' . self::icon( 'id' ) . '<input type="text" name="document" value="' . esc_attr( $number ) . '" required minlength="5" maxlength="30" autocomplete="off" placeholder="V-12345678 / AB1234567" aria-label="Número del documento"></span></div>';
	}

	private static function do_register() {
		$t0 = explode( '.', self::post( 'mp_t' ) );
		$ok = 2 === count( $t0 ) && hash_equals( wp_hash( 'mp_t|' . $t0[0] ), $t0[1] ) && time() - (int) $t0[0] >= 3 && time() - (int) $t0[0] < DAY_IN_SECONDS;
		if ( '' !== self::post( 'website' ) || ! $ok ) {
			Magen_Portal_DB::audit( 'sec_bot_register', 0, 'IP ' . Magen_Portal::client_ip() );
			self::$errors[] = 'No se pudo crear la cuenta. Espera unos segundos y vuelve a intentarlo.';
			return;
		}
		$first = self::post( 'first_name' );
		$last  = self::post( 'last_name' );
		$email = sanitize_email( self::post( 'email' ) );
		$phone    = self::phone_from_post();
		$doc      = preg_replace( '/[^A-Za-z0-9\-]/', '', self::post( 'document' ) );
		$doc_type = 'pasaporte' === self::post( 'document_type' ) ? 'pasaporte' : 'cedula';
		$pass  = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore
		$pass2 = isset( $_POST['password2'] ) ? (string) wp_unslash( $_POST['password2'] ) : ''; // phpcs:ignore
		if ( '' === $first || '' === $last ) {
			self::$errors[] = 'Escribe tu nombre y tu apellido.';
		}
		if ( ! is_email( $email ) ) {
			self::$errors[] = 'Escribe un correo válido.';
		} elseif ( email_exists( $email ) ) {
			self::$errors[] = 'Ya existe una cuenta con ese correo. Inicia sesión o recupera tu contraseña.';
		}
		if ( '' === $phone ) {
			self::$errors[] = 'Escribe un teléfono de contacto con su código de país.';
		}
		if ( strlen( $doc ) < 5 ) {
			self::$errors[] = 'Escribe el número de tu cédula, ID o pasaporte.';
		}
		$weak = Magen_Security::password_problem( $pass, false, array( $first, $last, strstr( $email, '@', true ) ) );
		if ( $weak ) {
			self::$errors[] = $weak;
		} elseif ( $pass !== $pass2 ) {
			self::$errors[] = 'Las contraseñas no coinciden.';
		}
		foreach ( Magen_Portal_Legal::missing_from_post() as $t ) {
			self::$errors[] = sprintf( 'Para crear la cuenta debes aceptar: %s.', $t );
		}
		if ( self::$errors ) {
			return;
		}
		if ( self::rate_limited( 'register', 8 ) ) {
			self::$errors[] = 'Demasiados registros desde esta conexión. Inténtalo más tarde.';
			return;
		}
		$uid = wp_insert_user( array(
			'user_login'   => $email,
			'user_email'   => $email,
			'user_pass'    => $pass,
			'first_name'   => $first,
			'last_name'    => $last,
			'display_name' => $first . ' ' . $last,
			'role'         => Magen_Portal::ROLE,
		) );
		if ( is_wp_error( $uid ) ) {
			self::$errors[] = $uid->get_error_message();
			return;
		}
		update_user_meta( $uid, 'magen_phone', $phone );
		Magen_Portal_Crypto::save_document( $uid, $doc_type, $doc );
		update_user_meta( $uid, 'magen_lang', Magen_Portal_I18n::lang() );
		Magen_Portal_DB::audit( 'register', 0, 'Usuario #' . $uid );
		wp_set_current_user( $uid ); // Legal record keeps the user, IP and browser of this request.
		Magen_Portal_Legal::record( $uid );
		wp_set_current_user( 0 );
		if ( apply_filters( 'magen_portal_approve_accounts', false ) ) {
			update_user_meta( $uid, Magen_Portal_Accounts::META, 'pendiente' );
		}
		Magen_Portal_Accounts::start_email_check( $uid );
		wp_safe_redirect( Magen_Portal::portal_url( array( 'mp_msg' => 'verifica' ) ) );
		exit;
	}

	private static function do_legal_accept() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$pending = Magen_Portal_Legal::pending( get_current_user_id() );
		foreach ( $pending as $k => $d ) {
			if ( empty( $_POST[ 'legal_' . $k ] ) ) { // phpcs:ignore
				self::$errors[] = sprintf( 'Debes aceptar: %s.', $d['title'] );
			}
		}
		if ( self::$errors ) {
			return;
		}
		Magen_Portal_Legal::record( get_current_user_id() );
		wp_safe_redirect( Magen_Portal::portal_url( array( 'mp_msg' => 'legal' ) ) );
		exit;
	}

	/** Shown instead of the new-request form while there are documents to (re)accept. */
	private static function legal_gate() {
		$pending = Magen_Portal_Legal::pending( get_current_user_id() );
		if ( ! $pending ) {
			return '';
		}
		return '<form method="post" class="mp-card mp-legal-gate"><h3>Actualizamos nuestros documentos legales</h3><p>Antes de enviar una nueva solicitud, lee y acepta la versión actual:</p>'
			. self::nonce( 'legal_accept' ) . Magen_Portal_Legal::checkboxes( $pending ) . '<button class="mp-btn" type="submit">Aceptar y continuar</button></form>';
	}

	private static function do_profile() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$id = get_current_user_id();
		$first = self::post( 'first_name' );
		$last  = self::post( 'last_name' );
		if ( '' === $first || '' === $last ) {
			self::$errors[] = 'Escribe tu nombre y tu apellido.';
			return;
		}
		wp_update_user( array( 'ID' => $id, 'first_name' => $first, 'last_name' => $last, 'display_name' => $first . ' ' . $last ) );
		$phone = self::phone_from_post();
		if ( '' !== $phone ) {
			update_user_meta( $id, 'magen_phone', $phone );
		}
		$doc = preg_replace( '/[^A-Za-z0-9\-]/', '', self::post( 'document' ) );
		if ( strlen( $doc ) >= 5 ) {
			Magen_Portal_Crypto::save_document( $id, self::post( 'document_type' ), $doc );
		}
		wp_safe_redirect( Magen_Portal::portal_url( array( 'mp_msg' => 'datos' ) ) );
		exit;
	}

	/**
	 * Payment block for other MAGEN plugins (MAGEN Fit): returns array( payment|null, errors ).
	 */
	public static function take_payment( $uid ) {
		$keep         = self::$errors;
		self::$errors = array();
		$p            = self::read_payment( $uid );
		$err          = self::$errors;
		self::$errors = $keep;
		return array( $p, $err );
	}

	/** Validate and store the payment block (shared by new request and resubmission). */
	private static function read_payment( $uid ) {
		$cfg     = Magen_Portal::remote_config();
		$methods = wp_list_pluck( $cfg['methods'], 'label', 'key' );
		$method  = sanitize_key( self::post( 'pay_method' ) );
		$p       = array(
			'method'       => $method,
			'method_label' => isset( $methods[ $method ] ) ? $methods[ $method ] : '',
			'reference'    => self::post( 'pay_reference' ),
			'date'         => self::post( 'pay_date' ),
			'amount'       => self::post( 'pay_amount' ),
			'bank'         => self::post( 'pay_bank' ),
			'holder'       => self::post( 'pay_holder' ),
			'at'           => time(),
		);
		if ( ! isset( $methods[ $method ] ) ) {
			self::$errors[] = 'Elige el método de pago.';
		}
		if ( '' === $p['reference'] ) {
			self::$errors[] = 'Escribe el número de referencia del pago.';
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $p['date'] ) ) {
			self::$errors[] = 'Indica la fecha del pago.';
		}
		if ( '' === $p['amount'] ) {
			self::$errors[] = 'Indica el monto pagado.';
		}
		if ( '' === $p['holder'] ) {
			self::$errors[] = 'Indica el titular de la cuenta desde la que pagaste.';
		}
		$rec = Magen_Portal_Storage::files_list( 'pay_receipt' );
		if ( ! $rec ) {
			self::$errors[] = 'Sube la imagen del comprobante de pago.';
		}
		if ( self::$errors ) {
			return null;
		}
		$file = Magen_Portal_Storage::store_upload( $rec[0], $uid, Magen_Portal_Storage::receipt_types(), 15 * MB_IN_BYTES );
		if ( is_wp_error( $file ) ) {
			self::$errors[] = $file->get_error_message();
			return null;
		}
		$p['receipt'] = $file;
		return $p;
	}

	private static function do_new_request() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		if ( Magen_Portal_Accounts::is_pending( get_current_user_id() ) ) {
			self::$errors[] = 'Tu cuenta está en revisión. Te escribiremos en cuanto la aprobemos y podrás enviar tu solicitud.';
			return;
		}
		$cfg     = Magen_Portal::remote_config();
		$studies = array();
		foreach ( $cfg['studies'] as $s ) {
			$studies[ $s['key'] ] = $s;
		}
		// The study type is no longer chosen by the client (muo, 12-dic): the first study set in the hub is used.
		$study = sanitize_key( self::post( 'study' ) );
		if ( ! isset( $studies[ $study ] ) ) {
			$study = $studies ? (string) key( $studies ) : 'informe';
		}
		if ( ! isset( $studies[ $study ] ) ) {
			$studies[ $study ] = array( 'key' => $study, 'label' => 'Interpretación de informe', 'price' => '', 'currency' => '' );
		}
		if ( empty( $_POST['authorize'] ) ) { // phpcs:ignore
			self::$errors[] = 'Confirma que tienes autorización para compartir estos archivos.';
		}
		if ( Magen_Portal_Legal::pending( get_current_user_id() ) ) {
			self::$errors[] = 'Antes de enviar una solicitud acepta la versión actual de los documentos legales.';
			return;
		}
		$uploads = Magen_Portal_Storage::files_list( 'study_files' );
		if ( ! $uploads ) {
			self::$errors[] = 'Sube al menos un archivo del estudio (PDF, VCF o FASTQ).';
		}
		$total = array_sum( wp_list_pluck( $uploads, 'size' ) );
		if ( $total > self::max_bytes() ) {
			self::$errors[] = sprintf( 'Los archivos suman %s y el máximo es %s.', size_format( $total ), size_format( self::max_bytes() ) );
		}
		if ( self::$errors ) {
			return;
		}
		$uid     = strtolower( wp_generate_password( 32, false, false ) );
		$payment = self::read_payment( $uid );
		if ( ! $payment ) {
			return;
		}
		$files = array();
		foreach ( $uploads as $u ) {
			$f = Magen_Portal_Storage::store_upload( $u, $uid, Magen_Portal_Storage::report_types(), self::max_bytes() );
			if ( is_wp_error( $f ) ) {
				self::$errors[] = $f->get_error_message();
				break;
			}
			$files[] = $f;
		}
		if ( self::$errors ) {
			foreach ( $files as $f ) {
				Magen_Portal_Storage::delete_file( $f['path'] );
			}
			Magen_Portal_Storage::delete_file( $payment['receipt']['path'] );
			return;
		}
		$s  = $studies[ $study ];
		$id = Magen_Portal_DB::insert( array(
			'uid'         => $uid,
			'user_id'     => get_current_user_id(),
			'study'       => $study,
			'study_label' => $s['label'],
			'price'       => trim( $s['price'] . ' ' . $s['currency'] ),
			'status'      => 'pago_verificacion',
			'files'       => $files,
			'notes'       => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '', // phpcs:ignore
			'payment'     => $payment,
			'payments'    => array(),
			'history'     => array( array( 'status' => 'pago_verificacion', 'at' => time(), 'note' => '' ) ),
		) );
		if ( ! $id ) {
			self::$errors[] = 'No se pudo guardar la solicitud. Inténtalo de nuevo.';
			return;
		}
		Magen_Portal_DB::update( $id, array( 'code' => sprintf( 'MAG-%s-%05d', gmdate( 'Y' ), $id ) ) );
		$r = Magen_Portal_DB::get( $id );
		Magen_Portal_DB::audit( 'request_created', $id, count( $files ) . ' archivo(s), ' . size_format( $total ) );
		Magen_Portal_API::submit( $r, 'created' );
		Magen_Portal_Mail::status_changed( $r );
		wp_safe_redirect( Magen_Portal::portal_url( array( 'solicitud' => $id, 'mp_msg' => 'enviada' ) ) );
		exit;
	}

	private static function do_resubmit() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$r = Magen_Portal_DB::get( absint( self::post( 'request_id' ) ) );
		if ( ! $r || (int) $r['user_id'] !== get_current_user_id() ) {
			self::$errors[] = 'Solicitud no encontrada.';
			return;
		}
		if ( 'pago_rechazado' !== $r['status'] ) {
			self::$errors[] = 'Esta solicitud no necesita un comprobante nuevo.';
			return;
		}
		$payment = self::read_payment( $r['uid'] );
		if ( ! $payment ) {
			return;
		}
		$old   = $r['payments'];
		$old[] = $r['payment'];
		Magen_Portal_DB::update( $r['id'], array( 'payment' => $payment, 'payments' => $old, 'reason' => '' ) );
		Magen_Portal_DB::set_status( $r['id'], 'pago_verificacion', 'Nuevo comprobante' );
		Magen_Portal_DB::audit( 'payment_resubmitted', $r['id'], $payment['method_label'] . ' ' . $payment['reference'] );
		$r = Magen_Portal_DB::get( $r['id'] );
		Magen_Portal_API::submit( Magen_Portal_DB::get( $r['id'] ), 'payment' );
		Magen_Portal_Mail::status_changed( $r );
		wp_safe_redirect( Magen_Portal::portal_url( array( 'solicitud' => $r['id'], 'mp_msg' => 'pago' ) ) );
		exit;
	}

	/* ---------- rendering ---------- */

	public static function shortcode() {
		self::enqueue();
		if ( ! is_user_logged_in() ) {
			return self::wrap( self::auth_forms( 'registro' === self::$form || 'register' === self::$form ? 'registro' : 'acceso' ) );
		}
		$out = self::notices();
		if ( Magen_Portal_Accounts::is_pending( get_current_user_id() ) ) {
			$out .= '<div class="mp-notice mp-info"><strong>Tu cuenta está en revisión.</strong> Te escribiremos en cuanto la aprobemos y podrás enviar tu solicitud.</div>';
		}
		if ( isset( $_GET['nueva'] ) && ! Magen_Portal_Accounts::is_pending( get_current_user_id() ) ) { // phpcs:ignore
			$out .= self::new_request_form();
		} elseif ( isset( $_GET['resultado'] ) ) { // phpcs:ignore
			$out .= self::result( absint( $_GET['resultado'] ) ); // phpcs:ignore
		} elseif ( isset( $_GET['solicitud'] ) ) { // phpcs:ignore
			$out .= self::detail( absint( $_GET['solicitud'] ) ); // phpcs:ignore
		} else {
			$out .= self::profile();
		}
		return self::wrap( $out );
	}

	/** Every screen of the portal goes through here: translated to the page language (Spanish is the master). */
	private static function wrap( $html ) {
		$l = Magen_Portal_I18n::lang();
		if ( is_user_logged_in() ) {
			Magen_Portal_I18n::remember( get_current_user_id() );
		}
		$html = Magen_Portal_I18n::html( $html, $l );
		return '<div class="magen-portal mp-lang-' . esc_attr( $l ) . ( Magen_Portal_I18n::is_rtl( $l ) ? ' mp-rtl' : '' ) . '" lang="' . esc_attr( $l ) . '">' . $html . '</div>';
	}

	private static function notices() {
		$msgs = array(
			'bienvenida' => 'Tu cuenta está lista. Ya puedes crear tu primera solicitud.',
			'verifica'   => 'Te enviamos un correo para confirmar tu dirección. Abre el enlace para activar tu cuenta (revisa también la carpeta de spam).',
			'verificado' => 'Correo confirmado. ¡Bienvenido!',
			'enlace'     => 'El enlace de confirmación no es válido o caducó. Inicia sesión para recibir uno nuevo.',
			'inactividad' => 'Cerramos tu sesión tras un rato sin actividad, para proteger tus datos. Vuelve a entrar.',
			'enviada'    => 'Recibimos tu solicitud. Estamos verificando tu pago y te avisaremos por correo.',
			'pago'       => 'Recibimos tu nuevo comprobante. Lo verificaremos de inmediato.',
			'datos'      => 'Tus datos se guardaron.',
			'legal'      => 'Gracias. Aceptaste la versión actual de los documentos legales.',
		);
		$out = '';
		$k   = isset( $_GET['mp_msg'] ) ? sanitize_key( $_GET['mp_msg'] ) : ''; // phpcs:ignore
		if ( isset( $msgs[ $k ] ) ) {
			$out .= '<div class="mp-notice mp-ok">' . esc_html( $msgs[ $k ] ) . '</div>';
		}
		return $out . self::errors();
	}

	private static function errors() {
		if ( ! self::$errors ) {
			return '';
		}
		$li = '';
		foreach ( self::$errors as $e ) {
			$li .= '<li>' . esc_html( $e ) . '</li>';
		}
		return '<div class="mp-notice mp-error"><ul>' . $li . '</ul></div>';
	}

	private static function val( $k ) {
		return esc_attr( self::post( $k ) );
	}

	private static function nonce( $action ) {
		return '<input type="hidden" name="magen_action" value="' . esc_attr( $action ) . '">' . wp_nonce_field( 'magen_' . $action, '_magen_nonce', false, false );
	}

	/** Inline SVG icons for the sign-in screen (no icon font needed). */
	private static function icon( $name ) {
		$p = array(
			'lock'   => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
			'check'  => '<path d="M20 6 9 17l-5-5"/>',
			'file'   => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><path d="M9 15l2 2 4-4"/>',
			'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
			'mail'   => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
			'key'    => '<circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 8.2-8.2M16 7l3 3"/>',
			'user'   => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
			'phone'  => '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>',
			'id'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="12" r="2"/><path d="M14 10h4M14 14h4"/>',
			'eye'    => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
			'download' => '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/>',
			'rotate' => '<path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 3v6h-6"/>',
			'target' => '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="2"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/>',
			'expand' => '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
		);
		return '<svg class="mp-ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . ( isset( $p[ $name ] ) ? $p[ $name ] : '' ) . '</svg>';
	}

	/** Text field with an icon inside. */
	private static function field( $label, $name, $type, $icon, $attrs = '', $value = '' ) {
		$eye = 'password' === $type ? '<button type="button" class="mp-eye" aria-label="Mostrar contraseña" tabindex="-1">' . self::icon( 'eye' ) . '</button>' : '';
		return '<label class="mp-field"><span class="mp-field-l">' . $label . '</span><span class="mp-field-in">' . self::icon( $icon )
			. '<input type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . $value . '" ' . $attrs . '>' . $eye . '</span></label>';
	}

	public static function auth_forms( $active ) {
		if ( isset( $_GET['vista'] ) && 'registro' === $_GET['vista'] && ! self::$form ) { // phpcs:ignore
			$active = 'registro';
		}
		$login_email = 'login' === self::$form ? self::val( 'email' ) : '';
		$reg_email   = 'register' === self::$form ? self::val( 'email' ) : '';
		ob_start();
		?>
		<div class="mp-auth2" data-active="<?php echo esc_attr( $active ); ?>">
			<aside class="mp-hero" aria-hidden="false">
				<canvas class="mp-helix" aria-hidden="true"></canvas>
				<div class="mp-hero-in">
					<span class="mp-chip"><span class="mp-dot"></span> Portal seguro de clientes</span>
					<h2 class="mp-hero-t">Tu ADN, leído con <em>precisión</em>.</h2>
					<p class="mp-hero-p">Envía tu informe de laboratorio, sigue tu solicitud en tiempo real y recibe tu informe completo, claro y con evidencia, en tu perfil.</p>
					<ul class="mp-feats">
						<li><?php echo self::icon( 'lock' ); // phpcs:ignore ?><span><strong>Archivos privados</strong>Guardados fuera de la web pública y con enlaces que caducan.</span></li>
						<li><?php echo self::icon( 'shield' ); // phpcs:ignore ?><span><strong>Datos genéticos protegidos</strong>Conexión firmada y registro de cada acceso.</span></li>
						<li><?php echo self::icon( 'file' ); // phpcs:ignore ?><span><strong>Informe en tu perfil</strong>Te avisamos por correo en cada paso.</span></li>
					</ul>
					<ol class="mp-flow"><li><b>1</b>Sube tu informe</li><li><b>2</b>Verificamos el pago</li><li><b>3</b>Recibe tu análisis</li></ol>
				</div>
			</aside>
			<section class="mp-panel">
				<div class="mp-seg" role="tablist">
					<button type="button" class="mp-tab<?php echo 'acceso' === $active ? ' is-on' : ''; ?>" data-tab="acceso" role="tab">Iniciar sesión</button>
					<button type="button" class="mp-tab<?php echo 'registro' === $active ? ' is-on' : ''; ?>" data-tab="registro" role="tab">Crear cuenta</button>
					<span class="mp-seg-glow" aria-hidden="true"></span>
				</div>
				<?php echo self::notices(); // phpcs:ignore ?>
				<?php if ( self::$resend_email ) : ?>
					<form method="post" class="mp-resend"><?php echo self::nonce( 'resend_verify' ); // phpcs:ignore ?><input type="hidden" name="email" value="<?php echo esc_attr( self::$resend_email ); ?>"><button class="mp-btn mp-btn-sec" type="submit">Enviarme otro enlace de confirmación</button></form>
				<?php endif; ?>
				<form method="post" class="mp-pane" data-pane="acceso"<?php echo 'acceso' === $active ? '' : ' hidden'; ?>>
					<h3 class="mp-pane-t">Bienvenido de nuevo</h3>
					<p class="mp-pane-p">Entra para ver tus solicitudes y descargar tus informes.</p>
					<?php echo self::nonce( 'login' ); // phpcs:ignore ?>
					<?php echo self::field( 'Correo', 'email', 'email', 'mail', 'required autocomplete="username" placeholder="tu@correo.com"', $login_email ); // phpcs:ignore ?>
					<?php echo self::field( 'Contraseña', 'password', 'password', 'key', 'required autocomplete="current-password" placeholder="••••••••"' ); // phpcs:ignore ?>
					<div class="mp-row-between">
						<label class="mp-check"><input type="checkbox" name="remember" value="1"> <span>Recordarme</span></label>
						<a class="mp-small" href="<?php echo esc_url( wp_lostpassword_url( Magen_Portal::portal_url() ) ); ?>">¿Olvidaste tu contraseña?</a>
					</div>
					<button class="mp-btn mp-btn-glow" type="submit">Entrar <span aria-hidden="true">→</span></button>
					<p class="mp-switch">¿Primera vez? <a href="#" data-go="registro">Crea tu cuenta</a></p>
				</form>
				<form method="post" class="mp-pane" data-pane="registro"<?php echo 'registro' === $active ? '' : ' hidden'; ?>>
					<h3 class="mp-pane-t">Crea tu cuenta</h3>
					<p class="mp-pane-p">Solo te pedimos lo necesario para atender tu estudio.</p>
					<?php echo self::nonce( 'register' ); // phpcs:ignore ?>
					<div class="mp-grid2">
						<?php echo self::field( 'Nombre', 'first_name', 'text', 'user', 'required autocomplete="given-name"', self::val( 'first_name' ) ); // phpcs:ignore ?>
						<?php echo self::field( 'Apellido', 'last_name', 'text', 'user', 'required autocomplete="family-name"', self::val( 'last_name' ) ); // phpcs:ignore ?>
					</div>
					<?php echo self::field( 'Correo', 'email', 'email', 'mail', 'required autocomplete="email" placeholder="tu@correo.com"', $reg_email ); // phpcs:ignore ?>
					<?php echo self::phone_field(); // phpcs:ignore ?>
					<?php echo self::document_field(); // phpcs:ignore ?>
					<div class="mp-grid2">
						<?php echo self::field( 'Contraseña', 'password', 'password', 'key', 'required minlength="10" autocomplete="new-password" data-strength="1"' ); // phpcs:ignore ?>
						<?php echo self::field( 'Repite la contraseña', 'password2', 'password', 'key', 'required minlength="8" autocomplete="new-password"' ); // phpcs:ignore ?>
					</div>
					<div class="mp-strength" aria-live="polite"><span></span><em>Usa al menos 10 caracteres, con números y letras.</em></div>
					<label class="mp-hp" aria-hidden="true">Web<input type="text" name="website" tabindex="-1" autocomplete="off"></label><input type="hidden" name="mp_t" value="<?php $mp_t = time(); echo esc_attr( $mp_t . '.' . wp_hash( 'mp_t|' . $mp_t ) ); ?>">
					<p class="mp-legal-h"><?php echo self::icon( 'shield' ); // phpcs:ignore ?> Lee y acepta cada documento</p>
					<?php echo Magen_Portal_Legal::checkboxes(); // phpcs:ignore ?>
					<button class="mp-btn mp-btn-glow" type="submit">Crear mi cuenta <span aria-hidden="true">→</span></button>
					<p class="mp-switch">¿Ya tienes cuenta? <a href="#" data-go="acceso">Inicia sesión</a></p>
				</form>
			</section>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function badge( $status ) {
		return '<span class="mp-badge mp-st-' . esc_attr( $status ) . '">' . esc_html( Magen_Portal::status_label( $status ) ) . '</span>';
	}

	private static function profile() {
		$u    = wp_get_current_user();
		$rows = Magen_Portal_DB::for_user( $u->ID );
		ob_start();
		?>
		<div class="mp-head">
			<div><h2>Hola, <?php echo esc_html( $u->first_name ? $u->first_name : $u->display_name ); ?></h2><p class="mp-small"><?php echo esc_html( $u->user_email ); ?> · <a href="<?php echo esc_url( wp_logout_url( Magen_Portal::portal_url() ) ); ?>">Cerrar sesión</a></p></div>
			<?php if ( ! Magen_Portal_Accounts::is_pending( $u->ID ) ) : ?><a class="mp-btn" href="<?php echo esc_url( Magen_Portal::portal_url( array( 'nueva' => 1 ) ) ); ?>">+ Nueva solicitud</a><?php endif; ?>
		</div>
		<?php echo self::legal_gate(); // phpcs:ignore ?>
		<div class="mp-card">
			<h3>Mis solicitudes</h3>
			<?php if ( ! $rows ) : ?>
				<p class="mp-empty">Aún no tienes solicitudes. Pulsa «Nueva solicitud» para enviarnos tu informe de laboratorio.</p>
			<?php else : ?>
				<table class="mp-table">
					<thead><tr><th>Solicitud</th><th>Estudio</th><th>Fecha</th><th>Estado</th><th></th></tr></thead>
					<tbody>
					<?php foreach ( $rows as $r ) : ?>
						<tr>
							<td data-l="Solicitud"><strong><?php echo esc_html( $r['code'] ); ?></strong></td>
							<td data-l="Estudio"><?php echo esc_html( $r['study_label'] ); ?></td>
							<td data-l="Fecha"><?php echo esc_html( self::date( $r['created'] ) ); ?></td>
							<td data-l="Estado"><?php echo self::badge( $r['status'] ); // phpcs:ignore ?></td>
							<td><?php
							$done = 'listo' === $r['status'] && ! empty( $r['report']['path'] );
							// Other MAGEN programs (MAGEN Fit) can send the client to their own page.
							list( $href, $label, $hot ) = apply_filters( 'magen_portal_request_link', array( Magen_Portal::portal_url( $done ? array( 'resultado' => $r['id'] ) : array( 'solicitud' => $r['id'] ) ), $done ? 'Ver resultado' : ( 'pago_rechazado' === $r['status'] ? 'Subir comprobante' : 'Ver' ), $done ), $r );
							?><a class="mp-link<?php echo $hot ? ' mp-link-result' : ''; ?>" href="<?php echo esc_url( $href ); ?>"><?php echo esc_html( $label ); ?></a></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<details class="mp-card mp-mydata"<?php echo 'profile' === self::$form ? ' open' : ''; ?>>
			<summary>Mis datos</summary>
			<form method="post">
				<?php echo self::nonce( 'profile' ); // phpcs:ignore ?>
				<div class="mp-grid2">
					<label>Nombre<input type="text" name="first_name" required value="<?php echo esc_attr( $u->first_name ); ?>"></label>
					<label>Apellido<input type="text" name="last_name" required value="<?php echo esc_attr( $u->last_name ); ?>"></label>
				</div>
				<?php $d = Magen_Portal_Crypto::document( $u->ID ); ?>
				<?php echo self::phone_field( get_user_meta( $u->ID, 'magen_phone', true ), false ); // phpcs:ignore ?>
				<?php echo self::document_field( $d['type'], $d['number'] ); // phpcs:ignore ?>
				<?php $c = (int) get_user_meta( $u->ID, 'magen_consent_at', true ); ?>
				<?php if ( $c ) : ?><p class="mp-small">Documentos legales aceptados el <?php echo esc_html( wp_date( 'd/m/Y H:i', $c ) ); ?>. <a href="<?php echo esc_url( Magen_Portal::legal_url() ); ?>" target="_blank">Ver documentos</a></p><?php endif; ?>
				<button class="mp-btn mp-btn-sec" type="submit">Guardar mis datos</button>
				<a class="mp-small" href="<?php echo esc_url( wp_lostpassword_url( Magen_Portal::portal_url() ) ); ?>">Cambiar contraseña</a>
			</form>
		</details>
		<?php
		return ob_get_clean();
	}

	private static function date( $mysql_gmt ) {
		return wp_date( 'd/m/Y', strtotime( $mysql_gmt . ' UTC' ) );
	}

	public static function payment_fields() {
		$cfg = Magen_Portal::remote_config();
		$sel = self::post( 'pay_method' );
		ob_start();
		?>
		<fieldset class="mp-pay">
			<legend>Pago</legend>
			<p class="mp-small">Haz el pago con uno de estos métodos y luego completa los datos del comprobante.</p>
			<div class="mp-methods">
				<?php foreach ( $cfg['methods'] as $m ) : ?>
					<label class="mp-method">
						<input type="radio" name="pay_method" value="<?php echo esc_attr( $m['key'] ); ?>" required <?php checked( $sel, $m['key'] ); ?>>
						<span class="mp-method-name"><?php echo esc_html( $m['label'] ); ?></span>
						<?php if ( $m['details'] ) : ?><span class="mp-method-details"><?php echo nl2br( esc_html( $m['details'] ) ); ?></span><?php endif; ?>
					</label>
				<?php endforeach; ?>
			</div>
			<div class="mp-grid2">
				<label>Número de referencia<input type="text" name="pay_reference" required value="<?php echo self::val( 'pay_reference' ); ?>"></label>
				<label>Fecha del pago<input type="date" name="pay_date" required max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" value="<?php echo self::val( 'pay_date' ); ?>"></label>
				<label>Monto pagado<input type="text" name="pay_amount" required inputmode="decimal" placeholder="Ej. 150,00 USD" value="<?php echo self::val( 'pay_amount' ); ?>"></label>
				<label>Banco de origen <span class="mp-opt">(si aplica)</span><input type="text" name="pay_bank" value="<?php echo self::val( 'pay_bank' ); ?>"></label>
				<label>Titular de la cuenta<input type="text" name="pay_holder" required value="<?php echo self::val( 'pay_holder' ); ?>"></label>
			</div>
			<div class="mp-receipt">
				<div class="mp-lbl">Comprobante (imagen o PDF)</div>
				<label class="mp-drop mp-drop--sm"><input type="file" name="pay_receipt" required accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf"><span>Arrastra aquí la captura o el PDF del pago, o pulsa para elegirlo.</span></label>
				<ul class="mp-filelist"></ul>
			</div>
		</fieldset>
		<?php
		return ob_get_clean();
	}

	private static function new_request_form() {
		$cfg = Magen_Portal::remote_config();
		if ( ! $cfg['methods'] ) {
			Magen_Portal_API::refresh_config();
			$cfg = Magen_Portal::remote_config();
		}
		$back = '<p><a class="mp-link" href="' . esc_url( Magen_Portal::portal_url() ) . '">← Volver a mis solicitudes</a></p>';
		if ( ! $cfg['studies'] || ! $cfg['methods'] ) {
			return $back . '<div class="mp-notice mp-error">El portal todavía no está listo para recibir solicitudes. Inténtalo más tarde.</div>';
		}
		$gate = self::legal_gate();
		if ( $gate ) {
			return $back . $gate;
		}
		ob_start();
		echo $back; // phpcs:ignore
		?>
		<form method="post" enctype="multipart/form-data" class="mp-card mp-request" data-upload="1">
			<h2>Nueva solicitud</h2>
			<?php echo self::nonce( 'new_request' ); // phpcs:ignore ?>
			<fieldset>
				<legend>Informe de laboratorio</legend>
				<label class="mp-drop">
					<input type="file" name="study_files[]" multiple required accept=".pdf,.vcf,.gz,.fastq,.fq">
					<span>Arrastra aquí tus archivos o pulsa para elegirlos.<br><span class="mp-small">PDF, VCF o FASTQ (también .gz). Máximo <?php echo esc_html( size_format( self::max_bytes() ) ); ?> en total.</span></span>
				</label>
				<ul class="mp-filelist"></ul>
				<label>Notas para el laboratorio <span class="mp-opt">(opcional)</span><textarea name="notes" rows="3"><?php echo isset( $_POST['notes'] ) ? esc_textarea( wp_unslash( $_POST['notes'] ) ) : ''; // phpcs:ignore ?></textarea></label>
			</fieldset>
			<?php echo self::payment_fields(); // phpcs:ignore ?>
			<label class="mp-check"><input type="checkbox" name="authorize" value="1" required> <span>Confirmo que tengo autorización para compartir estos archivos, que los datos del pago son correctos y que conozco la <a href="<?php echo esc_url( Magen_Portal::legal_url( 'pagos' ) ); ?>" target="_blank" rel="noopener">política de pagos y reembolsos</a>.</span></label>
			<div class="mp-progress" hidden><div class="mp-bar"></div><span class="mp-small">Subiendo… no cierres esta página.</span></div>
			<button class="mp-btn" type="submit">Enviar solicitud</button>
		</form>
		<?php
		return ob_get_clean();
	}

	/** Result page: the report (preview + download) and the 3D protein, view only (pedido de muo, 12-dic). */
	private static function result( $id ) {
		$r    = Magen_Portal_DB::get( $id );
		$back = '<p><a class="mp-link" href="' . esc_url( Magen_Portal::portal_url() ) . '">← Volver a mis solicitudes</a></p>';
		if ( ! $r || (int) $r['user_id'] !== get_current_user_id() ) {
			return $back . '<div class="mp-notice mp-error">Solicitud no encontrada.</div>';
		}
		if ( 'listo' !== $r['status'] || empty( $r['report']['path'] ) ) {
			return self::detail( $id );
		}
		Magen_Portal_DB::audit( 'view_result', $r['id'] );
		$prot = isset( $r['report']['proteins'] ) ? array_values( (array) $r['report']['proteins'] ) : array();
		$list = array();
		foreach ( $prot as $i => $p ) {
			$list[] = array(
				'gene'   => $p['gene'] ? $p['gene'] : $p['uniprot'],
				'name'   => $p['name'],
				'len'    => (int) $p['length'],
				'plddt'  => $p['plddt'],
				'marks'  => $p['marks'],
				'src'    => Magen_Portal_Storage::link( $r['id'], 'structure', (string) $i ),
			);
		}
		if ( $list ) {
			wp_enqueue_script( 'magen-3dmol', MAGEN_PORTAL_URL . 'assets/vendor/3dmol/3Dmol-min.js', array(), '2.5.5', true );
			wp_enqueue_script( 'magen-portal-result', MAGEN_PORTAL_URL . 'assets/result.js', array( 'magen-3dmol' ), MAGEN_PORTAL_VERSION, true );
		}
		$dl   = Magen_Portal_Storage::link( $r['id'], 'report' );
		$view = Magen_Portal_Storage::link( $r['id'], 'report_view' );
		ob_start();
		echo $back; // phpcs:ignore
		?>
		<div class="mp-result">
			<div class="mp-res-hero">
				<div class="mp-res-hero-txt">
					<span class="mp-res-kicker">Resultado de tu análisis</span>
					<h2><?php echo esc_html( $r['code'] ); ?></h2>
					<p><?php echo esc_html( $r['study_label'] ); ?> · <?php echo esc_html( self::date( ! empty( $r['report']['at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $r['report']['at'] ) : $r['updated'] ) ); ?></p>
				</div>
				<a class="mp-btn mp-res-dl" href="<?php echo esc_url( $dl ); ?>"><?php echo self::icon( 'download' ); // phpcs:ignore ?><span>Descargar informe (PDF)</span></a>
			</div>

			<?php if ( $list ) : ?>
			<div class="mp-card mp-v3d" data-mp-v3d="<?php echo esc_attr( wp_json_encode( $list ) ); ?>">
				<div class="mp-v3d-head">
					<div><h3>Tu proteína en 3D</h3><p class="mp-small">Gira con el ratón o el dedo, acerca con la rueda o pellizcando. Las variantes de tu informe aparecen marcadas en rojo.</p></div>
					<?php if ( count( $list ) > 1 ) : ?>
					<div class="mp-v3d-tabs" role="tablist">
						<?php foreach ( $list as $i => $p ) : ?><button type="button" role="tab" class="mp-v3d-tab<?php echo 0 === $i ? ' is-on' : ''; ?>" data-i="<?php echo (int) $i; ?>"><?php echo esc_html( $p['gene'] ); ?></button><?php endforeach; ?>
					</div>
					<?php endif; ?>
				</div>
				<div class="mp-v3d-body">
					<div class="mp-v3d-stage">
						<div class="mp-v3d-gl" aria-label="Estructura 3D de la proteína"></div>
						<div class="mp-v3d-load"><span class="mp-v3d-spin"></span><span>Cargando la estructura…</span></div>
						<div class="mp-v3d-err" hidden>No se pudo cargar la estructura. Recarga la página para intentarlo de nuevo.</div>
						<div class="mp-v3d-tools">
							<button type="button" data-act="spin" title="Girar sola" aria-label="Girar sola"><?php echo self::icon( 'rotate' ); // phpcs:ignore ?></button>
							<button type="button" data-act="reset" title="Centrar" aria-label="Centrar"><?php echo self::icon( 'target' ); // phpcs:ignore ?></button>
							<button type="button" data-act="full" title="Pantalla completa" aria-label="Pantalla completa"><?php echo self::icon( 'expand' ); // phpcs:ignore ?></button>
						</div>
					</div>
					<aside class="mp-v3d-side">
						<div class="mp-v3d-name"><b class="mp-v3d-gene"></b><span class="mp-v3d-full"></span><small class="mp-v3d-len"></small></div>
						<div class="mp-v3d-marks"></div>
						<div class="mp-v3d-color">
							<span>Color</span>
							<button type="button" class="is-on" data-color="conf">Confianza</button>
							<button type="button" data-color="chain">Magen</button>
						</div>
						<div class="mp-v3d-legend" data-for="conf">
							<span><i style="background:#0053d6"></i>Muy alta</span><span><i style="background:#65cbf3"></i>Alta</span><span><i style="background:#ffdb13"></i>Baja</span><span><i style="background:#ff7d45"></i>Muy baja</span>
						</div>
						<span class="mp-v3d-t" hidden><i data-k="aa">aminoácidos</i><i data-k="pos">Posición</i><i data-k="none">Esta proteína no tiene una variante marcada en tu informe.</i><i data-k="conf">Confianza media del modelo</i></span>
						<p class="mp-small mp-v3d-note">Modelo predicho de la proteína completa, teórico y no validado para uso clínico. La interpretación clínica está en tu informe firmado.</p>
					</aside>
				</div>
				<?php // Uso legal de la licencia CC BY 4.0 (pedido de muo, 21-dic): source, license with link, changes made and references, always visible. ?>
				<?php $credit = trim( preg_replace( '/\s*[·,]?\s*CC[ -]?BY[ -]?4\.0\s*$/i', '', (string) Magen_Portal::setting( 'structure_credit' ) ) ); ?>
				<p class="mp-v3d-credit"><span>Estructura predicha:</span> <span translate="no"><?php echo esc_html( '' !== $credit ? $credit : 'AlphaFold DB (EMBL-EBI / Google DeepMind)' ); ?></span> · <span>Licencia</span> <a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener noreferrer license" translate="no">CC BY 4.0</a>. <span>MAGEN marcó la variante y aplicó los colores.</span> <span>Citas:</span> <span translate="no">Jumper J. et al., Nature 2021; Fleming J. et al., J. Mol. Biol. 2025.</span></p>
			</div>
			<?php endif; ?>

			<div class="mp-card mp-res-pdf">
				<div class="mp-v3d-head"><div><h3>Tu informe</h3><p class="mp-small"><?php echo esc_html( $r['report']['name'] ); ?> · <?php echo esc_html( size_format( $r['report']['size'] ) ); ?></p></div><a class="mp-btn mp-btn-sec" href="<?php echo esc_url( $dl ); ?>">Descargar</a></div>
				<iframe class="mp-res-frame" src="<?php echo esc_url( $view ); ?>#view=FitH" title="Informe" loading="lazy"></iframe>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function detail( $id ) {
		$r    = Magen_Portal_DB::get( $id );
		$back = '<p><a class="mp-link" href="' . esc_url( Magen_Portal::portal_url() ) . '">← Volver a mis solicitudes</a></p>';
		if ( ! $r || (int) $r['user_id'] !== get_current_user_id() ) {
			return $back . '<div class="mp-notice mp-error">Solicitud no encontrada.</div>';
		}
		Magen_Portal_DB::audit( 'view_request', $r['id'] );
		$steps = array( 'pago_verificacion' => 'Pago en verificación', 'en_analisis' => 'En análisis', 'listo' => 'Listo' );
		$order = array_keys( $steps );
		$cur   = 'pago_rechazado' === $r['status'] ? 0 : array_search( $r['status'], $order, true );
		ob_start();
		echo $back; // phpcs:ignore
		?>
		<div class="mp-card">
			<div class="mp-head"><div><h2><?php echo esc_html( $r['code'] ); ?></h2><p class="mp-small"><?php echo esc_html( $r['study_label'] . ( $r['price'] ? ' · ' . $r['price'] : '' ) ); ?> · <?php echo esc_html( self::date( $r['created'] ) ); ?></p></div><?php echo self::badge( $r['status'] ); // phpcs:ignore ?></div>
			<ol class="mp-steps">
				<?php foreach ( $order as $i => $k ) : ?>
					<li class="<?php echo ( false !== $cur && $i < $cur ) || 'listo' === $r['status'] ? 'is-done' : ( $i === $cur ? ( 'pago_rechazado' === $r['status'] ? 'is-warn' : 'is-on' ) : '' ); ?>"><?php echo esc_html( 0 === $i && 'pago_rechazado' === $r['status'] ? 'Pago no verificado' : ( 0 === $i && $cur > 0 ? 'Pago confirmado' : $steps[ $k ] ) ); ?></li>
				<?php endforeach; ?>
			</ol>

			<?php if ( 'listo' === $r['status'] && ! empty( $r['report']['path'] ) ) : ?>
				<div class="mp-report">
					<div><strong>Tu informe está listo</strong><br><span class="mp-small"><?php echo esc_html( $r['report']['name'] ); ?> · <?php echo esc_html( size_format( $r['report']['size'] ) ); ?></span></div>
					<span class="mp-report-actions"><a class="mp-btn" href="<?php echo esc_url( Magen_Portal::portal_url( array( 'resultado' => $r['id'] ) ) ); ?>">Ver resultado</a> <a class="mp-btn mp-btn-sec" href="<?php echo esc_url( Magen_Portal_Storage::link( $r['id'], 'report' ) ); ?>">Descargar informe (PDF)</a></span>
				</div>
			<?php elseif ( 'en_analisis' === $r['status'] ) : ?>
				<p class="mp-notice mp-info">Tu pago está confirmado y tu estudio está en análisis. Te avisaremos por correo cuando el informe esté listo.</p>
			<?php elseif ( 'pago_verificacion' === $r['status'] ) : ?>
				<p class="mp-notice mp-info">Estamos verificando tu pago. Normalmente tarda poco; te avisaremos por correo.</p>
			<?php endif; ?>

			<?php if ( 'pago_rechazado' === $r['status'] ) : ?>
				<div class="mp-notice mp-warn">
					<p><strong>No pudimos confirmar tu pago todavía.</strong> Revisa los datos del comprobante o sube uno nuevo y lo verificaremos de inmediato.</p>
					<?php if ( $r['reason'] ) : ?><p><strong>Detalle:</strong> <?php echo esc_html( $r['reason'] ); ?></p><?php endif; ?>
					<p class="mp-small">Tus archivos del estudio ya están con nosotros: no hace falta volver a subirlos.</p>
				</div>
				<details class="mp-resubmit"<?php echo 'resubmit_payment' === self::$form ? ' open' : ''; ?>>
					<summary class="mp-btn">Enviar nuevo comprobante</summary>
					<form method="post" enctype="multipart/form-data" class="mp-request" data-upload="1">
						<?php echo self::nonce( 'resubmit_payment' ); // phpcs:ignore ?>
						<input type="hidden" name="request_id" value="<?php echo (int) $r['id']; ?>">
						<?php echo self::payment_fields(); // phpcs:ignore ?>
						<div class="mp-progress" hidden><div class="mp-bar"></div><span class="mp-small">Subiendo…</span></div>
						<button class="mp-btn" type="submit">Enviar comprobante</button>
					</form>
				</details>
			<?php endif; ?>

			<div class="mp-grid2 mp-cols">
				<div>
					<h3>Archivos del estudio</h3>
					<ul class="mp-files">
					<?php foreach ( $r['files'] as $f ) : ?>
						<li><span><?php echo esc_html( $f['name'] ); ?> <span class="mp-small">(<?php echo esc_html( size_format( $f['size'] ) ); ?>)</span></span>
						<?php if ( empty( $f['deleted'] ) && ! empty( $f['path'] ) ) : ?>
							<a class="mp-link" href="<?php echo esc_url( Magen_Portal_Storage::link( $r['id'], 'file', $f['id'] ) ); ?>">Descargar</a>
						<?php else : ?>
							<span class="mp-small"><?php echo ! empty( $f['pulled'] ) ? 'Entregado al laboratorio' : 'Borrado'; ?></span>
						<?php endif; ?></li>
					<?php endforeach; ?>
					</ul>
				</div>
				<div>
					<h3>Pago</h3>
					<?php $p = $r['payment']; ?>
					<dl class="mp-dl">
						<dt>Método</dt><dd><?php echo esc_html( isset( $p['method_label'] ) ? $p['method_label'] : '' ); ?></dd>
						<dt>Referencia</dt><dd><?php echo esc_html( isset( $p['reference'] ) ? $p['reference'] : '' ); ?></dd>
						<dt>Fecha</dt><dd><?php echo esc_html( isset( $p['date'] ) ? $p['date'] : '' ); ?></dd>
						<dt>Monto</dt><dd><?php echo esc_html( isset( $p['amount'] ) ? $p['amount'] : '' ); ?></dd>
						<?php if ( ! empty( $p['bank'] ) ) : ?><dt>Banco</dt><dd><?php echo esc_html( $p['bank'] ); ?></dd><?php endif; ?>
						<dt>Titular</dt><dd><?php echo esc_html( isset( $p['holder'] ) ? $p['holder'] : '' ); ?></dd>
					</dl>
					<?php if ( ! empty( $p['receipt']['path'] ) ) : ?><a class="mp-link" href="<?php echo esc_url( Magen_Portal_Storage::link( $r['id'], 'receipt' ) ); ?>">Ver comprobante</a><?php endif; ?>
				</div>
			</div>
			<?php if ( $r['notes'] ) : ?><h3>Notas</h3><p><?php echo nl2br( esc_html( $r['notes'] ) ); ?></p><?php endif; ?>
			<h3>Historial</h3>
			<ul class="mp-history">
				<?php foreach ( array_reverse( $r['history'] ) as $h ) : ?>
					<li><span class="mp-small"><?php echo esc_html( wp_date( 'd/m/Y H:i', (int) $h['at'] ) ); ?></span> <?php echo esc_html( Magen_Portal::status_label( $h['status'] ) ); ?><?php echo ! empty( $h['note'] ) ? ' · ' . esc_html( $h['note'] ) : ''; ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
		return ob_get_clean();
	}
}
