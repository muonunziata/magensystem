<?php
/**
 * Client accounts managed from MAGEN Hub: suspend, restore, anonymize (keeps the legal and accounting record)
 * and delete (with or without the case files). Orders arrive as signed events from the hub.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Portal_Accounts {

	const META = 'magen_account_state'; // '' (active), 'pendiente', 'suspendido', 'anonimizado'.

	const VERIFY_HOURS = 48;

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_verify' ), 1 );
		add_filter( 'wp_authenticate_user', array( __CLASS__, 'block_login' ), 20 );
		add_action( 'init', array( __CLASS__, 'kick_out' ), 5 );
	}

	public static function state( $user_id ) {
		return (string) get_user_meta( $user_id, self::META, true );
	}

	public static function is_pending( $user_id ) {
		return 'pendiente' === self::state( $user_id );
	}

	/** Pending accounts may sign in (to see that they are under review); suspended and anonymized ones may not. */
	private static function blocked( $user_id ) {
		return in_array( self::state( $user_id ), array( 'suspendido', 'anonimizado' ), true );
	}

	public static function block_login( $user ) {
		if ( $user instanceof WP_User && self::blocked( $user->ID ) ) {
			return new WP_Error( 'magen_suspended', Magen_Portal_I18n::t( 'Esta cuenta está suspendida. Escríbenos si crees que es un error.' ) );
		}
		if ( $user instanceof WP_User && self::unverified( $user->ID ) ) {
			return new WP_Error( 'magen_unverified', Magen_Portal_I18n::t( 'Confirma tu correo antes de entrar: abre el enlace que te enviamos.' ) );
		}
		return $user;
	}

	/* ---------- email confirmation ---------- */

	/** Only accounts created with confirmation pending are blocked; older accounts have no flag. */
	public static function unverified( $user_id ) {
		return '0' === (string) get_user_meta( $user_id, 'magen_email_verified', true );
	}

	public static function start_email_check( $user_id ) {
		$user  = get_userdata( $user_id );
		$token = wp_generate_password( 40, false, false );
		update_user_meta( $user_id, 'magen_email_verified', '0' );
		update_user_meta( $user_id, 'magen_verify', array( 'hash' => wp_hash_password( $token ), 'exp' => time() + self::VERIFY_HOURS * HOUR_IN_SECONDS ) );
		$link = add_query_arg( 'magen_verify', $user_id . '.' . $token, Magen_Portal::portal_url() );
		Magen_Portal_DB::audit( 'verify_sent', 0, 'Usuario #' . $user_id );
		Magen_Portal_I18n::with_lang( Magen_Portal_I18n::user_lang( $user_id ), function () use ( $user, $link ) {
			$t    = array( 'Magen_Portal_I18n', 't' );
			$html = Magen_Portal_Mail::wrap( '<p>' . sprintf( esc_html( call_user_func( $t, 'Hola %s,' ) ), esc_html( $user->first_name ? $user->first_name : $user->display_name ) ) . '</p><p>' . esc_html( call_user_func( $t, 'Confirma tu correo para activar tu cuenta. El enlace vale 48 horas.' ) ) . '</p>'
				. '<p><a href="' . esc_url( $link ) . '" style="display:inline-block;background:#0b3a75;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">' . esc_html( call_user_func( $t, 'Confirmar mi correo' ) ) . '</a></p><p style="color:#5b6575;font-size:13px">' . esc_html( call_user_func( $t, 'Si no creaste esta cuenta, ignora este correo.' ) ) . '</p>' );
			$html = Magen_Portal_I18n::html( Magen_Portal_I18n::is_rtl() ? '<div dir="rtl">' . $html . '</div>' : $html );
			Magen_Portal_Mail::send( $user->user_email, call_user_func( $t, 'Confirma tu correo' ), $html );
		} );
	}

	public static function maybe_verify() {
		if ( empty( $_GET['magen_verify'] ) ) { // phpcs:ignore
			return;
		}
		$raw   = sanitize_text_field( wp_unslash( $_GET['magen_verify'] ) ); // phpcs:ignore
		$parts = explode( '.', $raw, 2 );
		$id    = absint( $parts[0] );
		$v     = $id ? get_user_meta( $id, 'magen_verify', true ) : null;
		$ok    = 2 === count( $parts ) && is_array( $v ) && time() < (int) $v['exp'] && wp_check_password( $parts[1], $v['hash'] ) && ! self::blocked( $id );
		if ( ! $ok ) {
			if ( $id && ! self::unverified( $id ) && get_userdata( $id ) ) {
				wp_safe_redirect( Magen_Portal::portal_url() ); // Already confirmed (link opened twice).
				exit;
			}
			Magen_Portal_DB::audit( 'verify_failed', 0, 'Usuario #' . $id );
			wp_safe_redirect( Magen_Portal::portal_url( array( 'mp_msg' => 'enlace' ) ) );
			exit;
		}
		update_user_meta( $id, 'magen_email_verified', '1' );
		delete_user_meta( $id, 'magen_verify' );
		Magen_Portal_DB::audit( 'verify_ok', 0, 'Usuario #' . $id );
		wp_set_current_user( $id );
		wp_set_auth_cookie( $id, false, is_ssl() );
		do_action( 'magen_portal_registered', $id );
		wp_safe_redirect( Magen_Portal::portal_url( array( 'mp_msg' => 'verificado' ) ) );
		exit;
	}

	/** A suspended client that still had a session open is signed out on the next page. */
	public static function kick_out() {
		$id = get_current_user_id();
		if ( $id && self::blocked( $id ) ) {
			wp_destroy_current_session();
			wp_clear_auth_cookie();
			wp_set_current_user( 0 );
		}
	}

	/** Never touch staff accounts from the hub. */
	private static function is_client( $user ) {
		return $user && ! user_can( $user, 'edit_posts' ) && ! user_can( $user, 'manage_options' );
	}

	/**
	 * Apply an order from the hub. Payload: op, portal_user_id, delete_files.
	 *
	 * @return array|WP_Error
	 */
	public static function apply( $p ) {
		$src  = isset( $p['source'] ) ? sanitize_text_field( $p['source'] ) : 'desde MAGEN Hub';
		$id   = isset( $p['portal_user_id'] ) ? absint( $p['portal_user_id'] ) : 0;
		$op   = isset( $p['op'] ) ? sanitize_key( $p['op'] ) : '';
		$user = $id ? get_userdata( $id ) : null;
		if ( ! $user ) {
			// Already gone (deleted here or never existed): nothing to do, and the hub must not retry.
			return array( 'ok' => true, 'missing' => true );
		}
		if ( ! self::is_client( $user ) ) {
			return new WP_Error( 'staff', 'Esa cuenta es de un administrador o editor del sitio y no se cambia desde el hub.', array( 'status' => 409 ) );
		}
		switch ( $op ) {
			case 'suspend':
				update_user_meta( $id, self::META, 'suspendido' );
				self::end_sessions( $id );
				Magen_Portal_DB::audit( 'account_suspended', 0, 'Usuario #' . $id . ' · ' . $src );
				break;
			case 'restore':
				if ( 'anonimizado' === self::state( $id ) ) {
					return new WP_Error( 'anonymized', 'Una cuenta anonimizada no se puede reactivar.', array( 'status' => 409 ) );
				}
				delete_user_meta( $id, self::META );
				Magen_Portal_DB::audit( 'account_restored', 0, 'Usuario #' . $id . ' · ' . $src );
				break;
			case 'approve':
				delete_user_meta( $id, self::META );
				Magen_Portal_DB::audit( 'account_approved', 0, 'Usuario #' . $id . ' · ' . $src );
				self::mail( $user, 'Tu cuenta fue aprobada', 'Ya revisamos tu registro. Puedes entrar al portal y enviar tu solicitud cuando quieras.', true );
				break;
			case 'reject':
				self::mail( $user, 'No pudimos aprobar tu cuenta', 'Revisamos tu registro y no pudimos aprobarlo. Si crees que es un error, responde a este correo.', false );
				self::delete( $user, true, $src );
				break;
			case 'anonymize':
				self::anonymize( $user, $src );
				break;
			case 'delete':
				self::delete( $user, ! empty( $p['delete_files'] ), $src );
				break;
			default:
				return new WP_Error( 'bad_op', 'Operación desconocida.', array( 'status' => 400 ) );
		}
		return array( 'ok' => true );
	}

	/** Short email in the client's language. */
	private static function mail( $user, $subject, $text, $with_link ) {
		Magen_Portal_I18n::with_lang( Magen_Portal_I18n::user_lang( $user->ID ), function () use ( $user, $subject, $text, $with_link ) {
			$t    = array( 'Magen_Portal_I18n', 't' );
			$name = $user->first_name ? $user->first_name : $user->display_name;
			$html = Magen_Portal_Mail::wrap( '<p>' . sprintf( esc_html( call_user_func( $t, 'Hola %s,' ) ), esc_html( $name ) ) . '</p><p>' . esc_html( call_user_func( $t, $text ) ) . '</p>'
				. ( $with_link ? '<p><a href="' . esc_url( Magen_Portal::portal_url() ) . '" style="display:inline-block;background:#0b3a75;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">' . esc_html( call_user_func( $t, 'Ir a mi perfil' ) ) . '</a></p>' : '' ) );
			$html = Magen_Portal_I18n::html( Magen_Portal_I18n::is_rtl() ? '<div dir="rtl">' . $html . '</div>' : $html );
			Magen_Portal_Mail::send( $user->user_email, call_user_func( $t, $subject ), $html );
		} );
	}

	private static function end_sessions( $id ) {
		if ( class_exists( 'WP_Session_Tokens' ) ) {
			WP_Session_Tokens::get_instance( $id )->destroy_all();
		}
	}

	/** Delete every stored file of a request (originals, receipts, report) and return the request with the paths emptied. */
	public static function purge_files( $r ) {
		$files = (array) $r['files'];
		foreach ( $files as $i => $f ) {
			Magen_Portal_Storage::delete_file( isset( $f['path'] ) ? $f['path'] : '' );
			$files[ $i ]['path']    = '';
			$files[ $i ]['deleted'] = empty( $f['deleted'] ) ? time() : $f['deleted'];
		}
		$pay = (array) $r['payment'];
		if ( ! empty( $pay['receipt']['path'] ) ) {
			Magen_Portal_Storage::delete_file( $pay['receipt']['path'] );
			$pay['receipt']['path'] = '';
		}
		$pays = (array) $r['payments'];
		foreach ( $pays as $i => $op ) {
			if ( ! empty( $op['receipt']['path'] ) ) {
				Magen_Portal_Storage::delete_file( $op['receipt']['path'] );
				$pays[ $i ]['receipt']['path'] = '';
			}
		}
		$rep = (array) $r['report'];
		if ( ! empty( $rep['path'] ) ) {
			Magen_Portal_Storage::delete_file( $rep['path'] );
			$rep['path'] = '';
		}
		foreach ( (array) ( isset( $rep['proteins'] ) ? $rep['proteins'] : array() ) as $pr ) {
			Magen_Portal_Storage::delete_file( $pr['path'] );
		}
		$rep['proteins'] = array();
		$dir = trailingslashit( Magen_Portal_Storage::dir() ) . preg_replace( '/[^a-z0-9]/', '', (string) $r['uid'] );
		if ( is_dir( $dir ) ) {
			foreach ( (array) glob( $dir . '/*' ) as $left ) {
				if ( is_file( $left ) && 'index.php' === basename( $left ) ) {
					@unlink( $left ); // phpcs:ignore
				}
			}
			@rmdir( $dir ); // phpcs:ignore
		}
		$r['files']    = $files;
		$r['payment']  = $pay;
		$r['payments'] = $pays;
		$r['report']   = $rep;
		return $r;
	}

	/** Remove personal data; keep codes, amounts, references, dates, statuses and the legal acceptance (versions, hashes, dates). */
	private static function anonymize( $user, $src = 'desde MAGEN Hub' ) {
		global $wpdb;
		$id = (int) $user->ID;
		foreach ( Magen_Portal_DB::for_user( $id ) as $r ) {
			$r     = self::purge_files( $r );
			$files = $r['files'];
			foreach ( $files as $i => $f ) {
				$files[ $i ]['name'] = 'archivo-' . ( $i + 1 ) . ( ! empty( $f['ext'] ) ? '.' . $f['ext'] : '' );
			}
			$pay = $r['payment'];
			unset( $pay['holder'] );
			$pays = $r['payments'];
			foreach ( $pays as $i => $op ) {
				unset( $pays[ $i ]['holder'] );
			}
			$rep = $r['report'];
			if ( ! empty( $rep['name'] ) ) {
				$rep['name'] = 'informe-' . $r['code'] . '.pdf';
			}
			Magen_Portal_DB::update( $r['id'], array( 'files' => $files, 'payment' => $pay, 'payments' => $pays, 'report' => $rep, 'notes' => '' ) );
		}
		// Legal record: keep what was accepted and when; mask the IP and drop the browser.
		$acc = get_user_meta( $id, 'magen_legal', true );
		if ( is_array( $acc ) ) {
			foreach ( $acc as $k => $a ) {
				$acc[ $k ]['ip'] = self::mask_ip( isset( $a['ip'] ) ? $a['ip'] : '' );
				unset( $acc[ $k ]['ua'] );
			}
			update_user_meta( $id, 'magen_legal', $acc );
		}
		$log = get_user_meta( $id, 'magen_legal_log', true );
		if ( is_array( $log ) ) {
			foreach ( $log as $i => $l ) {
				$log[ $i ]['ip'] = self::mask_ip( isset( $l['ip'] ) ? $l['ip'] : '' );
			}
			update_user_meta( $id, 'magen_legal_log', $log );
		}
		foreach ( array( 'magen_phone', 'magen_document', 'magen_document_type', 'first_name', 'last_name', 'nickname', 'description' ) as $m ) {
			delete_user_meta( $id, $m );
		}
		$anon = 'anon-' . $id . '@anonimizado.invalid';
		$wpdb->update( $wpdb->users, array( 'user_login' => 'anon-' . $id, 'user_nicename' => 'anon-' . $id, 'user_email' => $anon, 'display_name' => 'Cliente anonimizado #' . $id, 'user_url' => '', 'user_pass' => wp_hash_password( wp_generate_password( 40, true, true ) ) ), array( 'ID' => $id ) );
		clean_user_cache( $id );
		update_user_meta( $id, self::META, 'anonimizado' );
		self::end_sessions( $id );
		Magen_Portal_DB::audit( 'account_anonymized', 0, 'Usuario #' . $id . ' · ' . $src );
	}

	private static function mask_ip( $ip ) {
		if ( false !== strpos( $ip, ':' ) ) {
			return implode( ':', array_slice( explode( ':', $ip ), 0, 3 ) ) . '::';
		}
		return preg_replace( '/\.\d+$/', '.0', $ip );
	}

	private static function delete( $user, $delete_files, $src = 'desde MAGEN Hub' ) {
		global $wpdb;
		$id   = (int) $user->ID;
		$kept = 0;
		foreach ( Magen_Portal_DB::for_user( $id ) as $r ) {
			if ( $delete_files ) {
				self::purge_files( $r );
			} else {
				$kept++;
			}
			$wpdb->delete( Magen_Portal_DB::t( 'requests' ), array( 'id' => $r['id'] ) );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $id );
		Magen_Portal_DB::audit( 'account_deleted', 0, 'Usuario #' . $id . ' · ' . $src . ' · ' . ( $delete_files ? 'archivos borrados' : $kept . ' carpeta(s) de archivos conservadas' ) );
	}
}
