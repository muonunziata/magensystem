<?php
/**
 * Customer app (app.magenfold.com/app/): one panel per laboratory with cases, billing, team,
 * API keys / licences and settings. Rendered on its own URL, outside wp-admin, like the other MAGEN panels.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_App {

	private static $notice = '';
	private static $error  = '';
	private static $shown  = ''; // A new key, shown once.

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'maybe_render' ), 1 );
	}

	private static function is_app_request() {
		$slug = trim( (string) Magen_Cloud::setting( 'app_slug' ), '/' );
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( $home && 0 === strpos( $path, $home ) ) {
			$path = trim( substr( $path, strlen( $home ) ), '/' );
		}
		return $slug === $path || isset( $_GET['magen_cloud_app'] ); // phpcs:ignore
	}

	public static function maybe_render() {
		if ( ! self::is_app_request() ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			$login = class_exists( 'Magen_Portal' ) && method_exists( 'Magen_Portal', 'portal_url' ) ? Magen_Portal::portal_url() : wp_login_url( Magen_Cloud::app_url() );
			wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( Magen_Cloud::app_url() ), $login ) );
			exit;
		}
		nocache_headers();
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'X-Robots-Tag: noindex' );
		$uid     = get_current_user_id();
		$tenants = Magen_Cloud_Tenants::of_user( $uid );
		$t       = self::pick_tenant( $tenants );
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['mc_action'] ) ) { // phpcs:ignore
			self::handle_post( $t, $uid );
			$tenants = Magen_Cloud_Tenants::of_user( $uid );
			$t       = self::pick_tenant( $tenants );
		}
		if ( $t && ( isset( $_GET['bp'] ) || ( isset( $_GET['v'] ) && 'pago' === $_GET['v'] ) ) ) { // phpcs:ignore
			self::handle_return( $t );
		}
		if ( $t && isset( $_GET['descargar'] ) ) { // phpcs:ignore
			self::download( $t, sanitize_key( wp_unslash( $_GET['descargar'] ) ) ); // phpcs:ignore
		}
		self::render( $t, $tenants );
		exit;
	}

	public static function pick_tenant( $tenants ) {
		if ( ! $tenants ) {
			return null;
		}
		$want = isset( $_GET['lab'] ) ? sanitize_key( wp_unslash( $_GET['lab'] ) ) : (string) get_user_meta( get_current_user_id(), 'magen_cloud_tenant', true ); // phpcs:ignore
		foreach ( $tenants as $t ) {
			if ( $t['uid'] === $want ) {
				update_user_meta( get_current_user_id(), 'magen_cloud_tenant', $t['uid'] );
				return $t;
			}
		}
		return $tenants[0];
	}

	/** Legal documents of MAGEN Portal still to accept by the current person (terms, data, consent…). */
	private static function legal_pending() {
		return class_exists( 'Magen_Portal_Legal' ) && Magen_Portal_Legal::pending( get_current_user_id() );
	}

	private static function can( $t, $what ) {
		return $t && Magen_Cloud_Tenants::role_can( $t['member_role'], $what );
	}

	private static function post( $k ) {
		return isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : ''; // phpcs:ignore
	}

	/* ---------- actions ---------- */

	private static function handle_post( $t, $uid ) {
		$action = sanitize_key( wp_unslash( $_POST['mc_action'] ) ); // phpcs:ignore
		if ( ! isset( $_POST['_mc'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_mc'] ) ), 'mc_' . $action ) ) { // phpcs:ignore
			self::$error = 'La sesión caducó. Vuelve a intentarlo.';
			return;
		}
		if ( 'create_tenant' === $action ) {
			$name = self::post( 'name' );
			if ( strlen( $name ) < 3 ) {
				self::$error = 'Escribe el nombre del laboratorio o clínica.';
				return;
			}
			$id = Magen_Cloud_Tenants::create( $name, $uid, array( 'country' => self::post( 'country' ), 'tax_id' => self::post( 'tax_id' ), 'billing_email' => self::post( 'billing_email' ) ) );
			if ( is_wp_error( $id ) ) {
				self::$error = $id->get_error_message();
				return;
			}
			$nt = Magen_Cloud_Tenants::get( $id );
			update_user_meta( $uid, 'magen_cloud_tenant', $nt['uid'] );
			self::$notice = 'Cuenta creada. Tienes un período de prueba para enviar tus primeros casos.';
			return;
		}
		if ( ! $t ) {
			return;
		}
		$tid = (int) $t['id'];
		switch ( $action ) {
			case 'open_app':
				if ( ! self::can( $t, 'cases' ) ) {
					self::$error = 'Tu rol en el laboratorio solo permite ver.';
					break;
				}
				if ( self::legal_pending() ) {
					self::$error = 'Antes de analizar acepta la versión actual de los documentos legales en el portal.';
					break;
				}
				$go = Magen_Cloud_Mirror::open( $t, sanitize_key( self::post( 'app' ) ) );
				if ( is_wp_error( $go ) ) {
					self::$error = $go->get_error_message();
					break;
				}
				wp_redirect( $go ); // phpcs:ignore -- same site, mirror path.
				exit;
			case 'new_case':
				if ( ! self::can( $t, 'cases' ) ) {
					break;
				}
				if ( self::legal_pending() ) {
					self::$error = 'Antes de enviar casos acepta la versión actual de los documentos legales en el portal.';
					break;
				}
				$files = class_exists( 'Magen_Portal_Storage' ) ? Magen_Portal_Storage::files_list( 'case_files' ) : array();
				if ( empty( $_POST['authorize'] ) ) { // phpcs:ignore
					self::$error = 'Confirma que tienes autorización para compartir estos archivos.';
					break;
				}
				$j = Magen_Cloud_Jobs::create( $t, $uid, 'app', self::post( 'product' ), $files, isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '', self::post( 'reference' ) ); // phpcs:ignore
				if ( is_wp_error( $j ) ) {
					self::$error = $j->get_error_message();
				} else {
					self::$notice = 'Caso recibido. Te avisaremos cuando el informe esté listo.';
				}
				break;
			case 'modality':
				if ( ! self::can( $t, 'billing' ) ) {
					self::$error = 'Solo el propietario o un administrador del laboratorio puede cambiar la modalidad y la forma de pago.';
					break;
				}
				Magen_Cloud_Detailed::save_profile( $t, sanitize_key( self::post( 'modality' ) ), sanitize_text_field( self::post( 'pay_pref' ) ) );
				self::$notice = 'Guardado. ' . ( 'detallado' === sanitize_key( self::post( 'modality' ) ) ? 'Ya puedes pedir un análisis detallado desde Casos.' : 'Tus análisis del mes salen de tu plan.' );
				break;
			case 'new_detailed':
				if ( ! self::can( $t, 'cases' ) ) {
					self::$error = 'Tu rol en el laboratorio solo permite ver.';
					break;
				}
				if ( self::legal_pending() ) {
					self::$error = 'Antes de enviar casos acepta la versión actual de los documentos legales en el portal.';
					break;
				}
				if ( empty( $_POST['authorize'] ) ) { // phpcs:ignore
					self::$error = 'Confirma que tienes autorización para compartir estos archivos.';
					break;
				}
				$picked = isset( $_POST['opts'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['opts'] ) ) : array(); // phpcs:ignore
				$files  = class_exists( 'Magen_Portal_Storage' ) ? Magen_Portal_Storage::files_list( 'case_files' ) : array();
				$res    = Magen_Cloud_Detailed::create( $t, $uid, sanitize_key( self::post( 'study' ) ), $picked, $files, isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '', self::post( 'reference' ) ); // phpcs:ignore
				if ( is_wp_error( $res ) ) {
					self::$error = $res->get_error_message();
					break;
				}
				wp_safe_redirect( self::url( 'facturas', array( 'inv' => $res['invoice']['uid'], 'nuevo' => 1 ) ) );
				exit;
			case 'choose_plan':
				if ( ! self::can( $t, 'billing' ) ) {
					break;
				}
				$plan = sanitize_key( self::post( 'plan' ) );
				$p    = Magen_Cloud_Plans::get( $plan );
				if ( ! $p || empty( $p['public'] ) ) {
					self::$error = 'Plan no válido.';
					break;
				}
				$kind = in_array( $t['status'], array( 'trialing', 'suspended', 'canceled' ), true ) ? 'new' : ( $plan === $t['plan'] ? 'renewal' : 'change' );
				$inv  = Magen_Cloud_Billing::create( $tid, $plan, self::post( 'interval' ), $kind );
				if ( is_wp_error( $inv ) ) {
					self::$error = $inv->get_error_message();
				} else {
					self::$notice = 'Factura ' . $inv['number'] . ' creada. Elige cómo pagarla.';
				}
				break;
			case 'pay':
				if ( ! self::can( $t, 'billing' ) ) {
					break;
				}
				$inv = Magen_Cloud_Billing::get_by_uid( self::post( 'inv' ) );
				$gw  = Magen_Cloud_Gateway::get( sanitize_key( self::post( 'gw' ) ) );
				if ( ! $inv || (int) $inv['tenant_id'] !== $tid || 'open' !== $inv['status'] || ! $gw || ! $gw->is_ready() ) {
					self::$error = 'No se puede pagar esta factura con ese método.';
					break;
				}
				$url = $gw->checkout( $inv, $t );
				if ( is_wp_error( $url ) ) {
					Magen_Cloud_DB::audit( 'checkout_error', $tid, $gw->id() . ' · ' . $url->get_error_message() );
					self::$error = 'No se pudo abrir el pago con ' . $gw->label() . '. Prueba otro método o escríbenos.';
					break;
				}
				Magen_Cloud_DB::audit( 'checkout_opened', $tid, $inv['number'] . ' · ' . $gw->id() );
				wp_redirect( $url ); // phpcs:ignore -- external hosted checkout of the provider.
				exit;
			case 'manual':
				if ( ! self::can( $t, 'billing' ) ) {
					break;
				}
				$inv = Magen_Cloud_Billing::get_by_uid( self::post( 'inv' ) );
				if ( ! $inv || (int) $inv['tenant_id'] !== $tid || 'open' !== $inv['status'] ) {
					self::$error = 'Factura no válida.';
					break;
				}
				$rec = class_exists( 'Magen_Portal_Storage' ) ? Magen_Portal_Storage::files_list( 'receipt' ) : array();
				if ( ! $rec ) {
					self::$error = 'Sube la imagen o el PDF del comprobante.';
					break;
				}
				$res = Magen_Cloud_Billing::submit_manual( $inv, array(
					'method'    => self::post( 'method' ),
					'reference' => self::post( 'reference' ),
					'date'      => self::post( 'date' ),
					'amount'    => self::post( 'amount' ),
					'holder'    => self::post( 'holder' ),
				), $rec[0] );
				if ( is_wp_error( $res ) ) {
					self::$error = $res->get_error_message();
				} else {
					self::$notice = 'case' === $inv['kind'] ? 'Recibimos tu comprobante. En cuanto se confirme el pago, nuestro equipo empieza el análisis.' : 'Recibimos tu comprobante. Lo revisamos y activamos el plan en cuanto se confirme.';
				}
				break;
			case 'cancel':
				if ( self::can( $t, 'delete' ) ) {
					Magen_Cloud_Tenants::update( $tid, array( 'cancel_at_end' => empty( $t['cancel_at_end'] ) ? 1 : 0 ) );
					Magen_Cloud_DB::audit( empty( $t['cancel_at_end'] ) ? 'cancel_requested' : 'cancel_undone', $tid );
					self::$notice = empty( $t['cancel_at_end'] ) ? 'La suscripción terminará al final del período pagado.' : 'La suscripción seguirá renovándose.';
				}
				break;
			case 'invite':
				if ( ! self::can( $t, 'team' ) ) {
					break;
				}
				self::invite( $t, sanitize_email( self::post( 'email' ) ), sanitize_key( self::post( 'role' ) ) );
				break;
			case 'remove_member':
				$mid = (int) self::post( 'user' );
				if ( self::can( $t, 'team' ) && $mid !== $uid && 'owner' !== Magen_Cloud_Tenants::member_role( $tid, $mid ) ) {
					Magen_Cloud_Tenants::remove_member( $tid, $mid );
					Magen_Cloud_DB::audit( 'member_removed', $tid, (string) $mid );
					self::$notice = 'Persona quitada del equipo.';
				}
				break;
			case 'new_key':
				if ( ! self::can( $t, 'keys' ) ) {
					break;
				}
				$kind = 'license' === self::post( 'kind' ) ? 'license' : 'api';
				if ( ! Magen_Cloud_Plans::limit( $t, 'license' === $kind ? 'connector' : 'api' ) ) {
					self::$error = 'license' === $kind ? 'Tu plan no incluye el plugin conector.' : 'Tu plan no incluye la API.';
					break;
				}
				$k = Magen_Cloud_Keys::create( $tid, $kind, self::post( 'name' ), max( 1, (int) Magen_Cloud_Plans::limit( $t, 'domains' ) ) );
				if ( is_wp_error( $k ) ) {
					self::$error = $k->get_error_message();
				} else {
					self::$shown  = $k;
					self::$notice = 'Copia la clave ahora: no se vuelve a mostrar.';
				}
				break;
			case 'revoke_key':
				if ( self::can( $t, 'keys' ) && Magen_Cloud_Keys::revoke( $tid, (int) self::post( 'key' ) ) ) {
					self::$notice = 'Clave revocada.';
				}
				break;
			case 'reset_domains':
				if ( self::can( $t, 'keys' ) && Magen_Cloud_Keys::reset_domains( $tid, (int) self::post( 'key' ) ) ) {
					self::$notice = 'Dominios liberados: la licencia se activará en el próximo sitio que la use.';
				}
				break;
			case 'settings':
				if ( ! self::can( $t, 'settings' ) ) {
					break;
				}
				$data = array(
					'name'          => self::post( 'name' ) ? self::post( 'name' ) : $t['name'],
					'billing_email' => sanitize_email( self::post( 'billing_email' ) ),
					'tax_id'        => self::post( 'tax_id' ),
					'country'       => strtoupper( substr( sanitize_key( self::post( 'country' ) ), 0, 2 ) ),
					'logo_url'      => esc_url_raw( self::post( 'logo_url' ) ),
					'webhook_url'   => esc_url_raw( self::post( 'webhook_url' ) ),
				);
				if ( $data['webhook_url'] && 0 !== strpos( $data['webhook_url'], 'https://' ) ) {
					self::$error = 'La URL de aviso tiene que empezar por https://';
					break;
				}
				if ( $data['webhook_url'] && ( ! empty( $_POST['new_secret'] ) || '' === (string) $t['webhook_secret'] ) ) { // phpcs:ignore
					$sec                    = wp_generate_password( 40, false, false );
					$data['webhook_secret'] = Magen_Cloud_Secrets::encrypt( $sec );
					self::$shown            = $sec;
				}
				Magen_Cloud_Tenants::update( $tid, $data );
				Magen_Cloud_DB::audit( 'settings_saved', $tid );
				self::$notice = self::$shown ? 'Guardado. Copia ahora el secreto para verificar los avisos: no se vuelve a mostrar.' : 'Guardado.';
				break;
		}
	}

	private static function invite( $t, $email, $role ) {
		if ( ! is_email( $email ) ) {
			self::$error = 'Correo no válido.';
			return;
		}
		$limit = (int) Magen_Cloud_Plans::limit( $t, 'users' );
		if ( $limit && count( Magen_Cloud_Tenants::members( (int) $t['id'] ) ) >= $limit ) {
			self::$error = sprintf( 'Tu plan permite %d personas. Sube de plan para invitar a más.', $limit );
			return;
		}
		$role = in_array( $role, array( 'admin', 'analyst', 'viewer' ), true ) ? $role : 'analyst';
		$u    = get_user_by( 'email', $email );
		$new  = false;
		if ( ! $u ) {
			$login = sanitize_user( current( explode( '@', $email ) ) . wp_rand( 100, 999 ), true );
			$id    = wp_insert_user( array( 'user_login' => $login, 'user_email' => $email, 'user_pass' => wp_generate_password( 24 ), 'role' => get_option( 'default_role', 'subscriber' ) ) );
			if ( is_wp_error( $id ) ) {
				self::$error = $id->get_error_message();
				return;
			}
			$u   = get_userdata( $id );
			$new = true;
		}
		Magen_Cloud_Tenants::add_member( (int) $t['id'], $u->ID, $role );
		Magen_Cloud_DB::audit( 'member_added', (int) $t['id'], $email . ' · ' . $role );
		$link = $new ? network_site_url( 'wp-login.php?action=rp&key=' . get_password_reset_key( $u ) . '&login=' . rawurlencode( $u->user_login ), 'login' ) : Magen_Cloud::app_url();
		wp_mail( $email, sprintf( 'Te invitaron a %s en MAGEN', $t['name'] ), sprintf( "%s te dio acceso a la cuenta de %s en MAGEN.\n%s\n%s", wp_get_current_user()->display_name, $t['name'], $new ? 'Crea tu contraseña aquí:' : 'Entra aquí:', $link ) );
		self::$notice = 'Invitación enviada a ' . $email . '.';
	}

	/** Back from a hosted checkout: confirm with the provider (the webhook may arrive later). */
	private static function handle_return( $t ) {
		if ( isset( $_GET['bp'] ) ) { // phpcs:ignore
			$gw_id = 'binance';
			$uid   = sanitize_key( wp_unslash( $_GET['bp'] ) ); // phpcs:ignore
			$res   = 'ok';
		} else {
			$gw_id = sanitize_key( wp_unslash( $_GET['gw'] ?? '' ) ); // phpcs:ignore
			$uid   = sanitize_key( wp_unslash( $_GET['inv'] ?? '' ) ); // phpcs:ignore
			$res   = sanitize_key( wp_unslash( $_GET['r'] ?? '' ) ); // phpcs:ignore
		}
		$inv = Magen_Cloud_Billing::get_by_uid( $uid );
		$gw  = Magen_Cloud_Gateway::get( $gw_id );
		if ( ! $inv || (int) $inv['tenant_id'] !== (int) $t['id'] || ! $gw ) {
			return;
		}
		if ( 'paid' === $inv['status'] ) {
			self::$notice = 'Pago confirmado. ¡Gracias!';
			return;
		}
		if ( 'cancel' === $res ) {
			self::$error = 'El pago no se completó. Puedes intentarlo de nuevo o elegir otro método.';
			return;
		}
		$report = $gw->is_ready() ? $gw->on_return( $inv, wp_unslash( $_GET ) ) : null; // phpcs:ignore
		if ( is_array( $report ) ) {
			Magen_Cloud_Gateway::settle( $gw, $report );
		}
		$inv = Magen_Cloud_Billing::get_by_uid( $uid );
		self::$notice = 'paid' === $inv['status'] ? 'Pago confirmado. ¡Gracias!' : 'Estamos esperando la confirmación del pago. Esta página se actualizará sola en cuanto llegue.';
	}

	private static function download( $t, $uid ) {
		$j = Magen_Cloud_Jobs::get_by_uid( (int) $t['id'], $uid );
		if ( ! $j || ! self::can( $t, 'view' ) ) {
			wp_die( 'Caso no encontrado.', 'MAGEN', array( 'response' => 404 ) );
		}
		$rep = Magen_Cloud_Jobs::report( $j );
		$abs = $rep ? Magen_Portal_Storage::abs( $rep['path'] ) : '';
		if ( ! $abs || ! is_file( $abs ) ) {
			wp_die( 'El informe todavía no está listo.', 'MAGEN', array( 'response' => 409 ) );
		}
		Magen_Cloud_DB::audit( 'report_download', (int) $t['id'], $j['uid'] );
		Magen_Portal_Storage::send_file( $abs, $rep['name'] );
	}

	/* ---------- view ---------- */

	private static function url( $v, $extra = array() ) {
		return Magen_Cloud::app_url( array_merge( array( 'v' => $v ), $extra ) );
	}

	private static function nonce( $action ) {
		return '<input type="hidden" name="mc_action" value="' . esc_attr( $action ) . '">' . wp_nonce_field( 'mc_' . $action, '_mc', false, false );
	}

	private static function render( $t, $tenants ) {
		$v    = isset( $_GET['v'] ) ? sanitize_key( wp_unslash( $_GET['v'] ) ) : 'inicio'; // phpcs:ignore
		$v    = 'pago' === $v ? 'facturas' : $v;
		$tabs = array(
			'inicio'   => 'Inicio',
			'casos'    => 'Casos',
			'facturas' => 'Plan y facturas',
			'modalidad' => 'Modalidad y pago',
			'equipo'   => 'Equipo',
			'claves'   => 'API y licencias',
			'ajustes'  => 'Ajustes',
		);
		$brand = (string) Magen_Cloud::setting( 'company' );
		?><!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo esc_html( ( $t ? $t['name'] . ' · ' : '' ) . $brand ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( MAGEN_CLOUD_URL . 'assets/app.css?v=' . MAGEN_CLOUD_VERSION ); ?>">
<?php if ( $t && isset( $_GET['v'] ) && 'pago' === $_GET['v'] ) : // phpcs:ignore ?><meta http-equiv="refresh" content="8"><?php endif; ?>
</head><body class="mc">
<aside class="mc-side">
	<a class="mc-logo" href="<?php echo esc_url( Magen_Cloud::app_url() ); ?>"><?php if ( $t && $t['logo_url'] ) : ?><img src="<?php echo esc_url( $t['logo_url'] ); ?>" alt=""><?php endif; ?><span><?php echo esc_html( $t ? $t['name'] : $brand ); ?></span></a>
	<?php if ( $t ) : ?>
	<nav><?php foreach ( $tabs as $k => $label ) : ?><a class="<?php echo $k === $v ? 'on' : ''; ?>" href="<?php echo esc_url( self::url( $k ) ); ?>"><?php echo esc_html( $label ); ?></a><?php endforeach; ?><a href="<?php echo esc_url( Magen_Cloud_Analyzers_Page::url() ); ?>">Analizadores</a></nav>
	<?php if ( count( $tenants ) > 1 ) : ?>
	<form class="mc-switch" method="get" action="<?php echo esc_url( Magen_Cloud::app_url() ); ?>"><select name="lab" onchange="this.form.submit()"><?php foreach ( $tenants as $o ) : ?><option value="<?php echo esc_attr( $o['uid'] ); ?>" <?php selected( $o['uid'], $t['uid'] ); ?>><?php echo esc_html( $o['name'] ); ?></option><?php endforeach; ?></select></form>
	<?php endif; ?>
	<?php endif; ?>
	<div class="mc-foot"><a href="https://magenfold.com/" target="_blank" rel="noopener">magenfold.com</a> · <a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">Salir</a></div>
</aside>
<main class="mc-main">
	<?php if ( self::$notice ) : ?><div class="mc-msg ok"><?php echo esc_html( self::$notice ); ?></div><?php endif; ?>
	<?php if ( self::$error ) : ?><div class="mc-msg err"><?php echo esc_html( self::$error ); ?></div><?php endif; ?>
	<?php if ( self::$shown ) : ?><div class="mc-secret"><code><?php echo esc_html( self::$shown ); ?></code></div><?php endif; ?>
	<?php
	if ( ! $t ) {
		self::view_create();
	} elseif ( Magen_Cloud_Tenants::why_blocked( $t ) && ! in_array( $v, 'detallado' === Magen_Cloud_Detailed::modality( $t ) ? array( 'facturas', 'modalidad', 'casos' ) : array( 'facturas', 'modalidad' ), true ) ) {
		echo '<div class="mc-msg err">' . esc_html( Magen_Cloud_Tenants::why_blocked( $t ) ) . ' <a href="' . esc_url( self::url( 'facturas' ) ) . '">Ver plan y facturas</a></div>';
		self::view_home( $t );
	} else {
		$fn = 'view_' . ( isset( $tabs[ $v ] ) ? $v : 'inicio' );
		$fn = 'view_inicio' === $fn ? 'view_home' : $fn;
		self::$fn( $t );
	}
	?>
</main>
<script src="<?php echo esc_url( MAGEN_CLOUD_URL . 'assets/app.js?v=' . MAGEN_CLOUD_VERSION ); ?>"></script>
</body></html>
		<?php
	}

	private static function view_create() {
		?>
		<h1>Crea la cuenta de tu laboratorio</h1>
		<p class="mc-sub">Tu equipo, tus casos y tus facturas en un solo lugar. Empiezas con un período de prueba.</p>
		<form method="post" class="mc-card mc-form">
			<?php echo self::nonce( 'create_tenant' ); // phpcs:ignore ?>
			<label>Nombre del laboratorio o clínica<input name="name" required minlength="3"></label>
			<label>País (código de 2 letras, p. ej. VE, AR, MX)<input name="country" maxlength="2"></label>
			<label>RIF / NIT / RUT / Tax ID<input name="tax_id"></label>
			<label>Correo de facturación<input type="email" name="billing_email" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>"></label>
			<button class="mc-btn">Crear cuenta</button>
		</form>
		<?php
	}

	private static function bar( $used, $limit ) {
		$pct = $limit > 0 ? min( 100, round( 100 * $used / $limit ) ) : 0;
		return '<div class="mc-bar"><i style="width:' . (int) $pct . '%"></i></div>';
	}

	private static function view_home( $t ) {
		$plan = Magen_Cloud_Plans::get( $t['plan'] );
		$used = Magen_Cloud_DB::usage_get( (int) $t['id'], 'cases' );
		$lim  = (int) Magen_Cloud_Plans::limit( $t, 'cases' );
		$jobs = Magen_Cloud_DB::for_tenant( 'jobs', (int) $t['id'], 5 );
		$open = Magen_Cloud_DB::for_tenant( 'invoices', (int) $t['id'], 1, "AND status IN ('open','review')" );
		$bal  = Magen_Cloud_Credits::balance( $t );
		$an   = Magen_Cloud_DB::usage_get( (int) $t['id'], 'an' );
		$mine = Magen_Cloud_DB::usage_get( (int) $t['id'], 'an_u' . get_current_user_id() );
		?>
		<h1><?php echo esc_html( $t['name'] ); ?></h1>
		<p class="mc-sub"><?php echo esc_html( $t['code'] ); ?> · Plan <?php echo esc_html( $plan ? $plan['name'] : $t['plan'] ); ?> · <span class="mc-pill s-<?php echo esc_attr( $t['status'] ); ?>"><?php echo esc_html( Magen_Cloud_Tenants::status_label( $t['status'] ) ); ?></span></p>
		<?php $mod = Magen_Cloud_Detailed::modality( $t ); $pref = Magen_Cloud_Detailed::pay_label( Magen_Cloud_Detailed::pay_pref( $t ) ); ?>
		<div class="mc-card mc-mod-sum"><span>Modalidad: <b><?php echo esc_html( Magen_Cloud_Detailed::modalities()[ $mod ] ); ?></b><?php echo $pref ? ' · Forma de pago: <b>' . esc_html( $pref ) . '</b>' : ''; ?></span>
			<?php if ( 'detallado' === $mod ) : ?><a class="mc-btn sm" href="<?php echo esc_url( self::url( 'casos', array( 'm' => 'detallado' ) ) ); ?>">Pedir un análisis detallado</a><?php endif; ?>
			<a class="mc-link" href="<?php echo esc_url( self::url( 'modalidad' ) ); ?>">Cambiar</a></div>
		<div class="mc-card mc-apps"><h3>Analiza ahora <small><?php echo $bal < 0 ? 'Análisis sin límite en tu plan' : 'Quedan <b>' . (int) $bal . '</b> análisis en tu laboratorio'; // phpcs:ignore ?> · este mes: <?php echo (int) $an; ?> (tú: <?php echo (int) $mine; ?>)</small></h3>
			<div class="mc-grid">
			<?php foreach ( Magen_Cloud_Mirror::apps() as $k => $a ) : $ok = Magen_Cloud_Mirror::app_allowed( $t, $k ); ?>
				<form method="post" class="mc-app<?php echo $ok ? '' : ' off'; ?>">
					<?php echo self::nonce( 'open_app' ); // phpcs:ignore ?><input type="hidden" name="app" value="<?php echo esc_attr( $k ); ?>">
					<b><?php echo esc_html( $a['name'] ); ?></b><p><?php echo esc_html( $a['text'] ); ?></p>
					<?php if ( $ok ) : ?><button class="mc-btn" <?php disabled( 0 === $bal || ! Magen_Cloud_Tenants::can_use( $t ) || ! self::can( $t, 'cases' ) ); ?>>Abrir</button><?php else : ?><a class="mc-link" href="<?php echo esc_url( self::url( 'facturas' ) ); ?>">No incluido en tu plan · ver planes</a><?php endif; ?>
				</form>
			<?php endforeach; ?>
			</div>
			<p class="mc-note"><a class="mc-link" href="<?php echo esc_url( Magen_Cloud_Analyzers_Page::url() ); ?>">Página Analizadores: carga de documento, videos y casos «antes y después» →</a></p>
			<p class="mc-note">Abrir el analizador no gasta: se usa un análisis cada vez que cargas un documento, o al meter datos a mano en un caso sin documento. <?php echo 'auto' === Magen_Cloud_Credits::mode( $t ) ? 'El saldo se recarga solo con cada período pagado.' : 'El saldo lo recarga el equipo MAGEN.'; ?></p>
		</div>
		<div class="mc-grid">
			<div class="mc-card"><h3>Casos este mes</h3><b class="mc-big"><?php echo (int) $used; ?><small> / <?php echo $lim > 0 ? (int) $lim : '∞'; ?></small></b><?php echo self::bar( $used, $lim ); // phpcs:ignore ?></div>
			<div class="mc-card"><h3><?php echo 'trialing' === $t['status'] ? 'La prueba termina' : 'Próxima renovación'; ?></h3><b class="mc-big"><?php echo esc_html( wp_date( 'j M Y', (int) $t['period_end'] ) ); ?></b><?php if ( ! empty( $t['cancel_at_end'] ) ) : ?><p>No se renovará.</p><?php endif; ?></div>
			<div class="mc-card"><h3>Facturas</h3><?php if ( $open ) : ?><b class="mc-big"><?php echo esc_html( Magen_Cloud::money( $open[0]['total'] ) ); ?></b><p><a href="<?php echo esc_url( self::url( 'facturas' ) ); ?>"><?php echo esc_html( Magen_Cloud_Billing::status_label( $open[0]['status'] ) ); ?> →</a></p><?php else : ?><b class="mc-big">Al día</b><?php endif; ?></div>
		</div>
		<div class="mc-card"><h3>Últimos casos <a class="mc-link" href="<?php echo esc_url( self::url( 'casos' ) ); ?>">Ver todos y enviar uno nuevo →</a></h3><?php self::cases_table( $t, $jobs ); ?></div>
		<?php
	}

	private static function cases_table( $t, $jobs ) {
		if ( ! $jobs ) {
			echo '<p class="mc-empty">Todavía no hay casos.</p>';
			return;
		}
		echo '<table class="mc-table"><thead><tr><th>Caso</th><th>Referencia</th><th>Análisis</th><th>Estado</th><th>Fecha</th><th></th></tr></thead><tbody>';
		$products = Magen_Cloud_Plans::products();
		foreach ( $jobs as $j ) {
			$v = Magen_Cloud_Jobs::public_view( $j );
			echo '<tr><td>' . esc_html( $v['code'] ? $v['code'] : substr( $j['uid'], 0, 8 ) ) . '</td><td>' . esc_html( $j['reference'] ) . '</td><td>' . esc_html( 'detallado' === $j['source'] ? 'Detallado · ' . ( $j['options']['study_label'] ?? '' ) : ( $products[ $j['product'] ] ?? $j['product'] ) ) . '</td><td><span class="mc-pill j-' . esc_attr( $j['status'] ) . '">' . esc_html( $v['status_label'] ) . '</span></td><td>' . esc_html( wp_date( 'j M Y H:i', strtotime( $j['created'] . ' UTC' ) ) ) . '</td><td>';
			if ( 'done' === $j['status'] ) {
				echo '<a class="mc-btn sm" href="' . esc_url( Magen_Cloud::app_url( array( 'descargar' => $j['uid'] ) ) ) . '">Informe PDF</a>';
			} elseif ( 'awaiting_payment' === $j['status'] && ! empty( $j['invoice_id'] ) ) {
				$ji = Magen_Cloud_Billing::get( (int) $j['invoice_id'] );
				if ( $ji && in_array( $ji['status'], array( 'open', 'review' ), true ) ) {
					echo '<a class="mc-btn sm" href="' . esc_url( self::url( 'facturas', array( 'inv' => $ji['uid'] ) ) ) . '">' . ( 'review' === $ji['status'] ? 'Pago en revisión' : 'Pagar ' . esc_html( Magen_Cloud::money( $ji['total'] ) ) ) . '</a>';
				}
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private static function view_casos( $t ) {
		$plan     = Magen_Cloud_Plans::get( $t['plan'] );
		$products = Magen_Cloud_Plans::products();
		$mod      = isset( $_GET['m'] ) ? ( 'detallado' === $_GET['m'] ? 'detallado' : 'plan' ) : ( 'detallado' === Magen_Cloud_Detailed::modality( $t ) ? 'detallado' : 'plan' ); // phpcs:ignore
		?>
		<h1>Casos</h1>
		<div class="mc-seg" role="tablist">
			<a class="<?php echo 'plan' === $mod ? 'on' : ''; ?>" href="<?php echo esc_url( self::url( 'casos', array( 'm' => 'plan' ) ) ); ?>">Con mi plan</a>
			<a class="<?php echo 'detallado' === $mod ? 'on' : ''; ?>" href="<?php echo esc_url( self::url( 'casos', array( 'm' => 'detallado' ) ) ); ?>">Análisis detallado <small>pago por caso</small></a>
		</div>
		<?php if ( self::legal_pending() ) : ?>
		<div class="mc-msg err">Antes de enviar casos acepta los documentos legales (términos, privacidad y datos genéticos, consentimiento). <a href="<?php echo esc_url( class_exists( 'Magen_Portal' ) && method_exists( 'Magen_Portal', 'portal_url' ) ? Magen_Portal::portal_url() : home_url( '/' ) ); ?>">Ir a aceptarlos</a></div>
		<?php elseif ( 'detallado' === $mod ) : ?>
			<?php self::detailed_form( $t ); ?>
		<?php elseif ( self::can( $t, 'cases' ) && Magen_Cloud_Tenants::can_use( $t ) ) : ?>
		<form method="post" enctype="multipart/form-data" class="mc-card mc-form">
			<h3>Nuevo caso</h3>
			<?php echo self::nonce( 'new_case' ); // phpcs:ignore ?>
			<label>Análisis<select name="product"><?php foreach ( (array) $plan['products'] as $p ) : ?><option value="<?php echo esc_attr( $p ); ?>"><?php echo esc_html( $products[ $p ] ?? $p ); ?></option><?php endforeach; ?></select></label>
			<label>Referencia interna (opcional, sin datos del paciente)<input name="reference" maxlength="120"></label>
			<label>Informe del laboratorio (PDF, VCF o FASTQ, máx. <?php echo (int) $plan['file_mb']; ?> MB)<input type="file" name="case_files[]" multiple required accept=".pdf,.vcf,.gz,.fastq,.fq"></label>
			<label>Notas para el equipo (opcional)<textarea name="notes" rows="3"></textarea></label>
			<label class="mc-check"><input type="checkbox" name="authorize" value="1" required> Tengo autorización del paciente para compartir estos archivos.</label>
			<button class="mc-btn">Enviar caso</button>
		</form>
		<?php elseif ( ! Magen_Cloud_Tenants::can_use( $t ) ) : ?>
		<div class="mc-msg">Tu plan no está activo. <a href="<?php echo esc_url( self::url( 'facturas' ) ); ?>">Elige un plan</a> o <a href="<?php echo esc_url( self::url( 'casos', array( 'm' => 'detallado' ) ) ); ?>">pide un análisis detallado</a>, que se paga por caso.</div>
		<?php endif; ?>
		<div class="mc-card"><?php self::cases_table( $t, Magen_Cloud_DB::for_tenant( 'jobs', (int) $t['id'], 200 ) ); ?></div>
		<?php
	}

	/** Detailed case: study, checklist of everything MAGEN offers for the report, files, total and how it is paid. */
	private static function detailed_form( $t ) {
		if ( ! self::can( $t, 'cases' ) ) {
			echo '<div class="mc-msg">Tu rol en el laboratorio solo permite ver.</div>';
			return;
		}
		$studies = Magen_Cloud_Detailed::studies();
		if ( ! $studies ) {
			echo '<div class="mc-msg">El análisis detallado no está disponible en este momento. Escríbenos.</div>';
			return;
		}
		$cat   = Magen_Cloud_Detailed::catalog();
		$first = (string) key( $studies );
		$pref  = Magen_Cloud_Detailed::pay_label( Magen_Cloud_Detailed::pay_pref( $t ) );
		$tax   = (float) Magen_Cloud::setting( 'tax_rate' );
		?>
		<form method="post" enctype="multipart/form-data" class="mc-card mc-form mc-det" data-det data-tax="<?php echo esc_attr( $tax ); ?>">
			<?php echo self::nonce( 'new_detailed' ); // phpcs:ignore ?>
			<h3>Nuevo análisis detallado</h3>
			<p class="mc-note">Nos envías el archivo, marcas todo lo que quieres en el informe y nuestro equipo hace el análisis y te entrega el informe firmado. El análisis empieza cuando se confirma el pago.</p>
			<fieldset class="mc-fs"><legend><span>1</span> Estudio</legend>
				<div class="mc-studies">
				<?php foreach ( $studies as $k => $s ) : ?>
					<label class="mc-study"><input type="radio" name="study" value="<?php echo esc_attr( $k ); ?>" data-price="<?php echo esc_attr( (float) $s['price'] ); ?>" data-files="<?php echo esc_attr( $s['files'] ); ?>" <?php checked( $k, $first ); ?>>
						<span><b><?php echo esc_html( $s['label'] ); ?></b><small><?php echo esc_html( $s['text'] ); ?></small><em><?php echo esc_html( Magen_Cloud::money( $s['price'] ) ); ?></em></span></label>
				<?php endforeach; ?>
				</div>
			</fieldset>
			<fieldset class="mc-fs"><legend><span>2</span> Qué quieres en el informe</legend>
				<p class="mc-note">Lo marcado como «incluido» va siempre. Marca lo demás que necesites.</p>
				<div class="mc-opts">
				<?php foreach ( $cat['options'] as $o ) : if ( empty( $o['key'] ) ) { continue; } $inc = ! empty( $o['included'] ); ?>
					<label class="mc-opt<?php echo $inc ? ' inc' : ''; ?>" data-group="<?php echo esc_attr( $o['group'] ); ?>"><input type="checkbox" name="opts[]" value="<?php echo esc_attr( $o['key'] ); ?>" data-price="<?php echo esc_attr( $inc ? 0 : (float) $o['price'] ); ?>" <?php echo $inc ? 'checked disabled' : ''; ?>>
						<span><?php echo esc_html( $o['label'] ); ?></span><em><?php echo $inc ? 'Incluido' : ( (float) $o['price'] > 0 ? '+ ' . esc_html( Magen_Cloud::money( $o['price'] ) ) : 'Sin costo' ); ?></em></label>
				<?php endforeach; ?>
				</div>
			</fieldset>
			<fieldset class="mc-fs"><legend><span>3</span> Archivos y datos</legend>
				<label>Referencia interna (opcional, sin datos del paciente)<input name="reference" maxlength="120"></label>
				<label><span>Archivos del estudio · <small data-det-files></small></span><input type="file" name="case_files[]" multiple required accept=".pdf,.vcf,.gz,.fastq,.fq,.jpg,.jpeg,.png,.webp"></label>
				<label>Qué necesitas saber (pregunta clínica, antecedentes, sin nombre del paciente)<textarea name="notes" rows="3"></textarea></label>
				<label class="mc-check"><input type="checkbox" name="authorize" value="1" required> Tengo autorización del paciente para compartir estos archivos.</label>
			</fieldset>
			<div class="mc-total">
				<div><span>Total</span><b data-det-total><?php echo esc_html( Magen_Cloud::money( $studies[ $first ]['price'] ) ); ?></b><?php if ( $tax > 0 ) : ?><small>+ <?php echo esc_html( Magen_Cloud::setting( 'tax_label' ) . ' ' . $tax ); ?> %</small><?php endif; ?></div>
				<p><?php echo $pref ? 'Pagarás con <b>' . esc_html( $pref ) . '</b>' : 'Eliges cómo pagar en el paso siguiente'; ?> · <a href="<?php echo esc_url( self::url( 'modalidad' ) ); ?>">cambiar forma de pago</a></p>
				<button class="mc-btn">Enviar y pagar</button>
			</div>
		</form>
		<?php
	}

	/** Profile: modality (subscription or detailed) and the preferred way to pay. */
	private static function view_modalidad( $t ) {
		$mod   = Magen_Cloud_Detailed::modality( $t );
		$pref  = Magen_Cloud_Detailed::pay_pref( $t );
		$opts  = Magen_Cloud_Detailed::pay_options();
		$plan  = Magen_Cloud_Plans::get( $t['plan'] );
		$can   = self::can( $t, 'billing' );
		$cheap = array_filter( wp_list_pluck( Magen_Cloud_Plans::public_plans(), 'month' ) );
		?>
		<h1>Modalidad y pago</h1>
		<p class="mc-sub">Elige cómo trabajas con MAGEN y cómo prefieres pagar. Puedes cambiarlo cuando quieras.</p>
		<form method="post" class="mc-mod">
			<?php echo self::nonce( 'modality' ); // phpcs:ignore ?>
			<div class="mc-mods">
				<label class="mc-card mc-modo"><input type="radio" name="modality" value="suscripcion" <?php checked( $mod, 'suscripcion' ); disabled( ! $can ); ?>>
					<span class="mc-modo-h"><b>Suscripción</b><em>Análisis al mes</em></span>
					<span>Tu equipo abre los analizadores desde su perfil y analiza al momento. El plan trae un número de análisis cada mes y se recarga solo con cada pago.</span>
					<span class="mc-modo-p"><?php echo $cheap ? 'Desde ' . esc_html( Magen_Cloud::money( min( $cheap ) ) ) . ' al mes' : ''; ?><?php echo $plan && Magen_Cloud_Tenants::can_use( $t ) ? ' · Tu plan: ' . esc_html( $plan['name'] ) : ''; ?></span>
				</label>
				<label class="mc-card mc-modo"><input type="radio" name="modality" value="detallado" <?php checked( $mod, 'detallado' ); disabled( ! $can ); ?>>
					<span class="mc-modo-h"><b>Detallado</b><em>Pago por caso</em></span>
					<span>Nos envías el archivo, marcas todo lo que quieres en el informe y nuestro equipo hace el análisis y te entrega el informe firmado.</span>
					<span class="mc-modo-p">Desde <?php echo esc_html( Magen_Cloud::money( Magen_Cloud_Detailed::min_price() ) ); ?> por caso</span>
				</label>
			</div>
			<div class="mc-card"><h3>Forma de pago</h3>
			<?php if ( $opts ) : ?>
				<div class="mc-pays">
				<?php foreach ( $opts as $k => $o ) : ?>
					<label class="mc-pay-opt"><input type="radio" name="pay_pref" value="<?php echo esc_attr( $k ); ?>" <?php checked( $pref, $k ); disabled( ! $can ); ?>><span><b><?php echo esc_html( $o['label'] ); ?></b><small><?php echo esc_html( $o['hint'] ); ?></small></span></label>
				<?php endforeach; ?>
				</div>
			<?php else : ?>
				<p class="mc-empty">Todavía no hay formas de pago activas. Escríbenos.</p>
			<?php endif; ?>
			<p class="mc-note">Se usa para las facturas del plan y para cada análisis detallado. Al pagar siempre puedes elegir otra.</p>
			</div>
			<?php if ( $can ) : ?><button class="mc-btn">Guardar</button><?php else : ?><p class="mc-msg">Solo el propietario o un administrador del laboratorio puede cambiarlo.</p><?php endif; ?>
		</form>
		<?php
	}

	private static function view_facturas( $t ) {
		$plans    = Magen_Cloud_Plans::public_plans();
		$invoices = Magen_Cloud_DB::for_tenant( 'invoices', (int) $t['id'], 50 );
		$want     = isset( $_GET['inv'] ) ? sanitize_key( wp_unslash( $_GET['inv'] ) ) : ''; // phpcs:ignore
		$opens    = array_values( array_filter( $invoices, function ( $i ) {
			return in_array( $i['status'], array( 'open', 'review' ), true );
		} ) );
		$open     = null;
		foreach ( $opens as $i ) {
			if ( $want === $i['uid'] ) {
				$open = $i;
			}
		}
		$open     = $open ? $open : ( $opens ? $opens[0] : null );
		$products = Magen_Cloud_Plans::products();
		$pref     = Magen_Cloud_Detailed::pay_pref( $t );
		$gws      = Magen_Cloud_Gateway::ready();
		usort( $gws, function ( $a, $b ) use ( $pref ) {
			return ( 'gw:' . $b->id() === $pref ) - ( 'gw:' . $a->id() === $pref );
		} );
		?>
		<h1>Plan y facturas</h1>
		<?php if ( isset( $_GET['nuevo'] ) && $open && 'case' === $open['kind'] ) : // phpcs:ignore ?><div class="mc-msg ok">Recibimos tu caso. Paga esta factura y nuestro equipo empieza el análisis.</div><?php endif; ?>
		<?php if ( $open && ! self::can( $t, 'billing' ) ) : ?><div class="mc-msg">Hay una factura por pagar (<?php echo esc_html( $open['number'] . ' · ' . Magen_Cloud::money( $open['total'] ) ); ?>). Pídele al propietario o a un administrador del laboratorio que la pague.</div><?php endif; ?>
		<?php if ( count( $opens ) > 1 && self::can( $t, 'billing' ) ) : ?>
			<div class="mc-card mc-opens"><h3>Facturas por pagar</h3><div class="mc-actions">
			<?php foreach ( $opens as $i ) : ?><a class="mc-btn sm<?php echo $i['uid'] === $open['uid'] ? '' : ' ghost'; ?>" href="<?php echo esc_url( self::url( 'facturas', array( 'inv' => $i['uid'] ) ) ); ?>"><?php echo esc_html( $i['number'] . ' · ' . ( 'case' === $i['kind'] ? 'análisis detallado' : 'plan' ) . ' · ' . Magen_Cloud::money( $i['total'] ) ); ?></a><?php endforeach; ?>
			</div></div>
		<?php endif; ?>
		<?php if ( $open && self::can( $t, 'billing' ) ) : ?>
			<div class="mc-card mc-pay">
				<h3><?php echo 'case' === $open['kind'] ? 'Análisis detallado · ' : ''; ?>Factura <?php echo esc_html( $open['number'] ); ?> · <?php echo esc_html( Magen_Cloud::money( $open['total'] ) ); ?></h3>
				<?php foreach ( (array) $open['items'] as $l ) : ?><p class="mc-line"><?php echo esc_html( $l['text'] ); ?> <b><?php echo esc_html( Magen_Cloud::money( $l['amount'] ) ); ?></b></p><?php endforeach; ?>
				<?php if ( (float) $open['tax'] > 0 ) : ?><p class="mc-line"><?php echo esc_html( Magen_Cloud::setting( 'tax_label' ) ); ?> <b><?php echo esc_html( Magen_Cloud::money( $open['tax'] ) ); ?></b></p><?php endif; ?>
				<?php if ( 'review' === $open['status'] ) : ?>
					<p class="mc-msg ok">Recibimos tu comprobante (<?php echo esc_html( $open['manual']['method_label'] ?? '' ); ?>, ref. <?php echo esc_html( $open['manual']['reference'] ?? '' ); ?>). Lo estamos revisando.</p>
				<?php else : ?>
					<?php if ( ! empty( $open['manual']['reason'] ) ) : ?><p class="mc-msg err">No pudimos verificar el pago anterior: <?php echo esc_html( $open['manual']['reason'] ); ?></p><?php endif; ?>
					<div class="mc-gws">
					<?php foreach ( $gws as $gw ) : ?>
						<form method="post"<?php echo 'gw:' . $gw->id() === $pref ? ' class="mc-pref"' : ''; ?>><?php echo self::nonce( 'pay' ); // phpcs:ignore ?><input type="hidden" name="inv" value="<?php echo esc_attr( $open['uid'] ); ?>"><input type="hidden" name="gw" value="<?php echo esc_attr( $gw->id() ); ?>">
						<button class="mc-gw gw-<?php echo esc_attr( $gw->id() ); ?>"><b><?php echo esc_html( $gw->label() ); ?><?php echo 'gw:' . $gw->id() === $pref ? ' <i class="mc-tag">Tu forma de pago</i>' : ''; ?></b><small><?php echo esc_html( $gw->hint() ); ?><?php echo 'USD' !== $gw->currency() ? ' · ' . esc_html( number_format( $gw->charge_amount( $open['total'] ), 2, ',', '.' ) . ' ' . $gw->currency() ) : ''; ?></small></button></form>
					<?php endforeach; ?>
					</div>
					<?php self::manual_form( $open, $pref ); ?>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( self::can( $t, 'billing' ) ) : ?>
		<div class="mc-plans">
			<?php foreach ( $plans as $k => $p ) : ?>
			<form method="post" class="mc-card mc-plan <?php echo $k === $t['plan'] ? 'cur' : ''; ?>">
				<?php echo self::nonce( 'choose_plan' ); // phpcs:ignore ?><input type="hidden" name="plan" value="<?php echo esc_attr( $k ); ?>">
				<h3><?php echo esc_html( $p['name'] ); ?></h3>
				<b class="mc-big"><?php echo esc_html( Magen_Cloud::money( $p['month'] ) ); ?><small>/mes</small></b>
				<ul>
					<li><?php echo (int) $p['cases']; ?> casos al mes<?php echo (float) $p['extra_case'] > 0 ? ' · adicional ' . esc_html( Magen_Cloud::money( $p['extra_case'] ) ) : ''; ?></li>
					<li><?php echo (int) $p['users']; ?> personas · hasta <?php echo (int) $p['concurrent']; ?> en análisis a la vez</li>
					<li><?php echo esc_html( implode( ', ', array_map( function ( $x ) use ( $products ) { return $products[ $x ] ?? $x; }, (array) $p['products'] ) ) ); ?></li>
					<li><?php echo $p['connector'] ? 'Plugin para tu web' : 'Sin plugin para tu web'; ?> · <?php echo $p['api'] ? 'API' : 'Sin API'; ?></li>
				</ul>
				<select name="interval"><option value="month">Mensual</option><?php if ( (float) $p['year'] > 0 ) : ?><option value="year">Anual · <?php echo esc_html( Magen_Cloud::money( $p['year'] ) ); ?></option><?php endif; ?></select>
				<button class="mc-btn"><?php echo $k === $t['plan'] && 'active' === $t['status'] ? 'Renovar ahora' : 'Elegir'; ?></button>
			</form>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
		<div class="mc-card"><h3>Historial</h3>
		<?php if ( $invoices ) : ?>
			<table class="mc-table"><thead><tr><th>Factura</th><th>Fecha</th><th>Total</th><th>Estado</th><th>Método</th></tr></thead><tbody>
			<?php foreach ( $invoices as $i ) : $gw = Magen_Cloud_Gateway::get( $i['gateway'] ); ?>
				<tr><td><?php echo esc_html( $i['number'] ); ?></td><td><?php echo esc_html( wp_date( 'j M Y', strtotime( $i['created'] . ' UTC' ) ) ); ?></td><td><?php echo esc_html( Magen_Cloud::money( $i['total'] ) ); ?></td><td><span class="mc-pill i-<?php echo esc_attr( $i['status'] ); ?>"><?php echo esc_html( Magen_Cloud_Billing::status_label( $i['status'] ) ); ?></span></td><td><?php echo esc_html( $gw ? $gw->label() : ( $i['manual']['method_label'] ?? '' ) ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
		<?php else : ?><p class="mc-empty">Sin facturas todavía.</p><?php endif; ?>
		</div>
		<?php if ( self::can( $t, 'delete' ) && 'active' === $t['status'] ) : ?>
			<form method="post" class="mc-cancel"><?php echo self::nonce( 'cancel' ); // phpcs:ignore ?><button class="mc-btn ghost"><?php echo empty( $t['cancel_at_end'] ) ? 'Cancelar la renovación' : 'Volver a renovar automáticamente'; ?></button></form>
		<?php endif; ?>
		<?php
	}

	private static function manual_form( $inv, $pref = '' ) {
		$pick = 0 === strpos( $pref, 'manual:' ) ? substr( $pref, 7 ) : '';
		$methods = array_filter( (array) Magen_Cloud::setting( 'manual_methods' ), function ( $m ) {
			return ! empty( $m['active'] );
		} );
		if ( ! $methods ) {
			return;
		}
		$rate = (float) str_replace( ',', '.', (string) Magen_Cloud::setting( 'ves_rate' ) );
		?>
		<details class="mc-manual" <?php echo Magen_Cloud_Gateway::ready() && '' === $pick ? '' : 'open'; ?>>
			<summary>Pagar con <?php echo esc_html( implode( ', ', wp_list_pluck( $methods, 'label' ) ) ); ?></summary>
			<div class="mc-methods">
			<?php foreach ( $methods as $m ) : ?>
				<div class="mc-method"><b><?php echo esc_html( $m['label'] ); ?></b><pre><?php echo esc_html( $m['details'] ); ?></pre>
				<?php if ( 'VES' === ( $m['currency'] ?? '' ) && $rate > 0 ) : ?><p>Monto: <b><?php echo esc_html( number_format( (float) $inv['total'] * $rate, 2, ',', '.' ) ); ?> Bs</b> (tasa <?php echo esc_html( number_format( $rate, 2, ',', '.' ) ); ?>)</p><?php endif; ?></div>
			<?php endforeach; ?>
			</div>
			<form method="post" enctype="multipart/form-data" class="mc-form">
				<?php echo self::nonce( 'manual' ); // phpcs:ignore ?><input type="hidden" name="inv" value="<?php echo esc_attr( $inv['uid'] ); ?>">
				<label>Método<select name="method"><?php foreach ( $methods as $m ) : ?><option value="<?php echo esc_attr( $m['key'] ); ?>" <?php selected( $m['key'], $pick ); ?>><?php echo esc_html( $m['label'] ); ?></option><?php endforeach; ?></select></label>
				<label>Número de referencia<input name="reference" required></label>
				<label>Fecha<input type="date" name="date" required></label>
				<label>Monto pagado (con moneda)<input name="amount" required></label>
				<label>Titular de la cuenta que pagó<input name="holder" required></label>
				<label>Comprobante (imagen o PDF)<input type="file" name="receipt" required accept="image/*,.pdf"></label>
				<button class="mc-btn">Enviar comprobante</button>
			</form>
		</details>
		<?php
	}

	private static function view_equipo( $t ) {
		$roles = Magen_Cloud_Tenants::roles();
		?>
		<h1>Equipo</h1>
		<div class="mc-card"><table class="mc-table"><thead><tr><th>Persona</th><th>Correo</th><th>Rol</th><th></th></tr></thead><tbody>
		<?php foreach ( Magen_Cloud_Tenants::members( (int) $t['id'] ) as $m ) : $u = get_userdata( (int) $m['user_id'] ); if ( ! $u ) { continue; } ?>
			<tr><td><?php echo esc_html( $u->display_name ); ?></td><td><?php echo esc_html( $u->user_email ); ?></td><td><?php echo esc_html( $roles[ $m['role'] ] ?? $m['role'] ); ?></td><td>
			<?php if ( self::can( $t, 'team' ) && 'owner' !== $m['role'] && (int) $m['user_id'] !== get_current_user_id() ) : ?><form method="post"><?php echo self::nonce( 'remove_member' ); // phpcs:ignore ?><input type="hidden" name="user" value="<?php echo (int) $m['user_id']; ?>"><button class="mc-btn sm ghost">Quitar</button></form><?php endif; ?>
			</td></tr>
		<?php endforeach; ?>
		</tbody></table></div>
		<?php if ( self::can( $t, 'team' ) ) : ?>
		<form method="post" class="mc-card mc-form"><h3>Invitar</h3><?php echo self::nonce( 'invite' ); // phpcs:ignore ?>
			<label>Correo<input type="email" name="email" required></label>
			<label>Rol<select name="role"><option value="analyst">Analista (envía casos y ve informes)</option><option value="viewer">Solo lectura</option><option value="admin">Administrador (equipo, facturas y claves)</option></select></label>
			<button class="mc-btn">Enviar invitación</button></form>
		<?php endif; ?>
		<?php
	}

	private static function view_claves( $t ) {
		$keys = Magen_Cloud_Keys::for_tenant( (int) $t['id'] );
		$api  = (bool) Magen_Cloud_Plans::limit( $t, 'api' );
		$con  = (bool) Magen_Cloud_Plans::limit( $t, 'connector' );
		?>
		<h1>API y licencias</h1>
		<p class="mc-sub">Una <b>licencia</b> activa el plugin «MAGEN Conector» en la web de tu laboratorio. Una <b>clave de API</b> conecta tu propio sistema. Guárdalas como una contraseña.</p>
		<div class="mc-card"><table class="mc-table"><thead><tr><th>Nombre</th><th>Tipo</th><th>Clave</th><th>Dominios</th><th>Último uso</th><th></th></tr></thead><tbody>
		<?php foreach ( $keys as $k ) : ?>
			<tr><td><?php echo esc_html( $k['name'] ); ?></td><td><?php echo 'license' === $k['kind'] ? 'Licencia' : 'API'; ?></td><td><code><?php echo esc_html( $k['prefix'] ); ?>…</code></td><td><?php echo esc_html( implode( ', ', (array) $k['domains'] ) ); ?></td><td><?php echo $k['last_used'] ? esc_html( wp_date( 'j M Y H:i', (int) $k['last_used'] ) ) : '—'; ?></td><td class="mc-actions">
			<?php if ( self::can( $t, 'keys' ) ) : ?>
				<?php if ( 'license' === $k['kind'] && $k['domains'] ) : ?><form method="post"><?php echo self::nonce( 'reset_domains' ); // phpcs:ignore ?><input type="hidden" name="key" value="<?php echo (int) $k['id']; ?>"><button class="mc-btn sm ghost">Liberar dominios</button></form><?php endif; ?>
				<form method="post"><?php echo self::nonce( 'revoke_key' ); // phpcs:ignore ?><input type="hidden" name="key" value="<?php echo (int) $k['id']; ?>"><button class="mc-btn sm ghost">Revocar</button></form>
			<?php endif; ?>
			</td></tr>
		<?php endforeach; ?>
		<?php if ( ! $keys ) : ?><tr><td colspan="6" class="mc-empty">Sin claves.</td></tr><?php endif; ?>
		</tbody></table></div>
		<?php if ( self::can( $t, 'keys' ) && ( $api || $con ) ) : ?>
		<form method="post" class="mc-card mc-form"><h3>Nueva clave</h3><?php echo self::nonce( 'new_key' ); // phpcs:ignore ?>
			<label>Nombre (p. ej. «Web del laboratorio»)<input name="name" required></label>
			<label>Tipo<select name="kind"><?php if ( $con ) : ?><option value="license">Licencia del plugin conector</option><?php endif; ?><?php if ( $api ) : ?><option value="api">Clave de API</option><?php endif; ?></select></label>
			<button class="mc-btn">Crear</button></form>
		<?php elseif ( ! $api && ! $con ) : ?><p class="mc-msg">Tu plan no incluye API ni plugin conector. <a href="<?php echo esc_url( self::url( 'facturas' ) ); ?>">Ver planes</a></p><?php endif; ?>
		<div class="mc-card mc-doc"><h3>Cómo usar la API</h3>
<pre>curl -H "Authorization: Bearer mgk_…" <?php echo esc_html( Magen_Cloud::rest_url( 'me' ) ); ?>

curl -H "Authorization: Bearer mgk_…" \
     -F "files[]=@informe.pdf" -F "product=ngs" -F "reference=LAB-123" \
     "<?php echo esc_html( Magen_Cloud::rest_url( 'cases' ) ); ?>"

curl -H "Authorization: Bearer mgk_…" -o informe.pdf \
     "<?php echo esc_html( Magen_Cloud::rest_url( 'cases/ID/report' ) ); ?>"</pre>
		<p>Si pones una URL de aviso en Ajustes, enviamos un POST <code>case.ready</code> firmado: <code>X-Magen-Signature = HMAC-SHA256(X-Magen-Time + "." + cuerpo, secreto)</code>.</p></div>
		<?php
	}

	private static function view_ajustes( $t ) {
		if ( ! self::can( $t, 'settings' ) ) {
			echo '<p class="mc-msg">Solo los administradores de la cuenta pueden cambiar los ajustes.</p>';
			return;
		}
		?>
		<h1>Ajustes</h1>
		<form method="post" class="mc-card mc-form"><?php echo self::nonce( 'settings' ); // phpcs:ignore ?>
			<label>Nombre<input name="name" value="<?php echo esc_attr( $t['name'] ); ?>"></label>
			<label>Correo de facturación<input type="email" name="billing_email" value="<?php echo esc_attr( $t['billing_email'] ); ?>"></label>
			<label>RIF / NIT / RUT / Tax ID<input name="tax_id" value="<?php echo esc_attr( $t['tax_id'] ); ?>"></label>
			<label>País (2 letras)<input name="country" maxlength="2" value="<?php echo esc_attr( $t['country'] ); ?>"></label>
			<label>URL del logo (https)<input name="logo_url" value="<?php echo esc_attr( $t['logo_url'] ); ?>"></label>
			<label>URL de aviso cuando un caso está listo (opcional, https)<input name="webhook_url" value="<?php echo esc_attr( $t['webhook_url'] ); ?>"></label>
			<?php if ( $t['webhook_url'] ) : ?><label class="mc-check"><input type="checkbox" name="new_secret" value="1"> Generar un secreto nuevo para los avisos</label><?php endif; ?>
			<button class="mc-btn">Guardar</button>
		</form>
		<?php
	}
}
