<?php
/**
 * Private REST API (signed with HMAC) and outbox with retries towards MAGEN Hub.
 *
 * Portal → Hub:  POST magen-hub/v1/requests   (new request / new payment proof)
 *                GET  magen-hub/v1/config     (payment methods and study types)
 * Hub → Portal:  POST magen-portal/v1/events  (status change, delivered report, files received, config)
 *                GET  magen-portal/v1/file/{uid}/{fid}   (the hub downloads the study files)
 *                GET  magen-portal/v1/ping
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Portal_API {

	const NS = 'magen-portal/v1';
	const MAX_ATTEMPTS = 20;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'magen_portal_outbox', array( __CLASS__, 'process_outbox' ) );
		add_action( 'magen_portal_config_refresh', array( __CLASS__, 'refresh_config' ) );
	}

	public static function auth( WP_REST_Request $req ) {
		// WordPress calls the permission check again for the Allow header after the callback; the nonce is
		// single-use, so the first result is reused for the same request instead of logging a false replay.
		static $done = array();
		$k = spl_object_hash( $req );
		if ( isset( $done[ $k ] ) ) {
			return $done[ $k ];
		}
		$s  = Magen_Portal::settings();
		$ok = Magen_Portal_Signer::verify( $req, $s['shared_secret'], $s['allowed_ips'] );
		if ( is_wp_error( $ok ) ) {
			Magen_Portal_DB::audit( 'api_denied', 0, $ok->get_error_code() . ' ' . $req->get_route() );
		}
		$done[ $k ] = $ok;
		return $ok;
	}

	public static function routes() {
		register_rest_route( self::NS, '/ping', array(
			'methods'             => 'GET',
			'callback'            => function () {
				return array( 'ok' => true, 'app' => 'magen-portal', 'version' => MAGEN_PORTAL_VERSION, 'time' => time() );
			},
			'permission_callback' => array( __CLASS__, 'auth' ),
		) );
		register_rest_route( self::NS, '/file/(?P<uid>[a-z0-9]{8,40})/(?P<fid>[a-z0-9]{6,40})', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'serve_file' ),
			'permission_callback' => array( __CLASS__, 'auth' ),
		) );
		register_rest_route( self::NS, '/events', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'event' ),
			'permission_callback' => array( __CLASS__, 'auth' ),
		) );
	}

	/** The hub pulls each study file (streamed, so large FASTQ files work). */
	public static function serve_file( WP_REST_Request $req ) {
		$r = Magen_Portal_DB::get_by_uid( $req['uid'] );
		if ( ! $r ) {
			return new WP_Error( 'not_found', 'Solicitud no encontrada.', array( 'status' => 404 ) );
		}
		foreach ( $r['files'] as $f ) {
			if ( $f['id'] === $req['fid'] ) {
				if ( ! empty( $f['deleted'] ) || ! is_file( Magen_Portal_Storage::abs( $f['path'] ) ) ) {
					return new WP_Error( 'gone', 'Archivo ya borrado del portal.', array( 'status' => 410 ) );
				}
				Magen_Portal_DB::audit( 'hub_pull', $r['id'], $f['name'] );
				header( 'X-Magen-Sha256: ' . $f['sha256'] );
				Magen_Portal_Storage::send_file( Magen_Portal_Storage::abs( $f['path'] ), $f['name'] );
			}
		}
		return new WP_Error( 'not_found', 'Archivo no encontrado.', array( 'status' => 404 ) );
	}

	public static function event( WP_REST_Request $req ) {
		$p    = json_decode( (string) $req->get_body(), true );
		$type = is_array( $p ) && isset( $p['type'] ) ? $p['type'] : '';
		if ( 'config' === $type ) {
			self::save_config( $p );
			return array( 'ok' => true );
		}
		if ( 'client' === $type ) {
			return Magen_Portal_Accounts::apply( $p );
		}
		$r = ! empty( $p['uid'] ) ? Magen_Portal_DB::get_by_uid( sanitize_key( $p['uid'] ) ) : null;
		if ( ! $r ) {
			return new WP_Error( 'not_found', 'Solicitud no encontrada.', array( 'status' => 404 ) );
		}
		if ( 'files_received' === $type ) {
			$files = $r['files'];
			foreach ( $files as $i => $f ) {
				$files[ $i ]['pulled'] = time();
			}
			Magen_Portal_DB::update( $r['id'], array( 'files' => $files ) );
			if ( Magen_Portal::setting( 'delete_after_pull' ) ) {
				Magen_Portal_Storage::delete_raw( Magen_Portal_DB::get( $r['id'] ), 'deleted_after_transfer' );
			}
			return array( 'ok' => true );
		}
		if ( 'status' !== $type ) {
			return new WP_Error( 'bad_type', 'Tipo de evento desconocido.', array( 'status' => 400 ) );
		}
		$status = isset( $p['status'] ) ? sanitize_key( $p['status'] ) : '';
		if ( ! array_key_exists( $status, Magen_Portal::statuses() ) ) {
			return new WP_Error( 'bad_status', 'Estado no válido.', array( 'status' => 400 ) );
		}
		$data = array( 'reason' => isset( $p['reason'] ) ? sanitize_textarea_field( $p['reason'] ) : '' );
		if ( ! empty( $p['report_pull'] ) && ! empty( $p['report_sha256'] ) && ( empty( $r['report']['sha256'] ) || ! hash_equals( (string) $r['report']['sha256'], (string) $p['report_sha256'] ) ) ) {
			$name = ! empty( $p['report_name'] ) ? $p['report_name'] : 'informe-' . $r['code'] . '.pdf';
			$file = self::pull_report( $r, (string) $p['report_sha256'], $name );
			if ( is_wp_error( $file ) ) {
				// 502 makes the hub keep the message and try again later; the status is not changed meanwhile.
				Magen_Portal_DB::audit( 'report_pull_failed', $r['id'], $file->get_error_message() );
				return new WP_Error( 'report_pull', 'No se pudo descargar el informe del hub: ' . $file->get_error_message(), array( 'status' => 502 ) );
			}
			if ( ! empty( $r['report']['path'] ) ) {
				Magen_Portal_Storage::delete_file( $r['report']['path'] );
			}
			$data['report'] = $file;
			Magen_Portal_DB::audit( 'report_received', $r['id'], $file['name'] );
		} elseif ( ! empty( $p['report_b64'] ) ) { // MAGEN Hub 1.0.0 sent the PDF inside the message.
			$bytes = base64_decode( (string) $p['report_b64'], true );
			if ( false === $bytes || 0 !== strpos( $bytes, '%PDF' ) ) {
				return new WP_Error( 'bad_report', 'El informe no es un PDF.', array( 'status' => 400 ) );
			}
			if ( ! empty( $p['report_sha256'] ) && ! hash_equals( (string) $p['report_sha256'], hash( 'sha256', $bytes ) ) ) {
				return new WP_Error( 'bad_hash', 'El informe llegó dañado.', array( 'status' => 400 ) );
			}
			$name = ! empty( $p['report_name'] ) ? $p['report_name'] : 'informe-' . $r['code'] . '.pdf';
			$file = Magen_Portal_Storage::store_bytes( $bytes, $name, $r['uid'] );
			if ( is_wp_error( $file ) ) {
				return new WP_Error( 'store', $file->get_error_message(), array( 'status' => 500 ) );
			}
			if ( ! empty( $r['report']['path'] ) ) {
				Magen_Portal_Storage::delete_file( $r['report']['path'] );
			}
			$data['report'] = $file;
			Magen_Portal_DB::audit( 'report_received', $r['id'], $file['name'] );
		}
		// 3D structures of the report (MAGEN Hub 1.5.0+): pulled one by one, kept when the fingerprint is the same.
		if ( isset( $p['proteins'] ) && is_array( $p['proteins'] ) && ( ! empty( $data['report'] ) || ! empty( $r['report']['path'] ) ) ) {
			$rep  = ! empty( $data['report'] ) ? $data['report'] : $r['report'];
			$prot = self::sync_proteins( $r, (array) $p['proteins'], isset( $r['report']['proteins'] ) ? (array) $r['report']['proteins'] : array() );
			if ( is_wp_error( $prot ) ) {
				Magen_Portal_DB::audit( 'structure_pull_failed', $r['id'], $prot->get_error_message() );
				return new WP_Error( 'structure_pull', 'No se pudo descargar la estructura 3D del hub: ' . $prot->get_error_message(), array( 'status' => 502 ) );
			}
			$rep['proteins'] = $prot;
			$data['report']  = $rep;
		}
		$changed = $status !== $r['status'] || ! empty( $data['report'] ) || $data['reason'] !== (string) $r['reason'];
		Magen_Portal_DB::update( $r['id'], $data );
		if ( $changed ) {
			Magen_Portal_DB::set_status( $r['id'], $status, $data['reason'] );
			Magen_Portal_DB::audit( 'status_' . $status, $r['id'], 'Desde MAGEN Hub' );
			Magen_Portal_Mail::status_changed( Magen_Portal_DB::get( $r['id'] ) );
		}
		return array( 'ok' => true );
	}

	/** Bring the report's 3D structures in line with the hub's list. */
	private static function sync_proteins( $r, $list, $old ) {
		$keep = array();
		foreach ( $old as $o ) {
			$keep[ $o['sha256'] ] = $o;
		}
		$out = array();
		foreach ( array_slice( $list, 0, 6 ) as $it ) {
			$sha = strtolower( (string) ( isset( $it['sha256'] ) ? $it['sha256'] : '' ) );
			if ( ! preg_match( '/^[a-f0-9]{64}$/', $sha ) ) {
				continue;
			}
			$marks = array();
			foreach ( (array) ( isset( $it['marks'] ) ? $it['marks'] : array() ) as $m ) {
				$marks[] = array( 'res' => absint( $m['res'] ), 'label' => sanitize_text_field( (string) $m['label'] ) );
			}
			$meta = array(
				'uniprot' => sanitize_text_field( (string) $it['uniprot'] ),
				'gene'    => sanitize_text_field( (string) $it['gene'] ),
				'name'    => sanitize_text_field( (string) $it['name'] ),
				'length'  => absint( $it['length'] ),
				'plddt'   => null === $it['plddt'] ? null : (float) $it['plddt'],
				'marks'   => array_slice( $marks, 0, 12 ),
			);
			if ( isset( $keep[ $sha ] ) && is_file( Magen_Portal_Storage::abs( $keep[ $sha ]['path'] ) ) ) {
				$out[] = array_merge( $keep[ $sha ], $meta );
				unset( $keep[ $sha ] );
				continue;
			}
			$file = self::pull_file( $r, '/magen-hub/v1/structure/' . $r['uid'] . '/' . absint( $it['i'] ), $sha, 'ATOM' );
			if ( is_wp_error( $file ) ) {
				foreach ( $out as $o ) { // Do not leave half a set behind: the hub will send it again.
					if ( empty( $keep[ $o['sha256'] ] ) ) {
						Magen_Portal_Storage::delete_file( $o['path'] );
					}
				}
				return $file;
			}
			$out[] = array_merge( $meta, $file );
		}
		foreach ( $keep as $o ) {
			Magen_Portal_Storage::delete_file( $o['path'] );
		}
		return $out;
	}

	/** Signed GET from the hub, streamed to the private folder, checked by prefix and fingerprint. */
	private static function pull_file( $r, $route, $sha256, $prefix ) {
		$s   = Magen_Portal::settings();
		$dir = Magen_Portal_Storage::dir() . '/' . preg_replace( '/[^a-z0-9]/', '', $r['uid'] );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'dir', 'No se pudo preparar la carpeta privada.' );
		}
		$dest = $dir . '/' . strtolower( wp_generate_password( 16, false, false ) ) . '.bin';
		$res  = wp_remote_get( add_query_arg( 'rest_route', $route, trailingslashit( $s['hub_url'] ) ), array(
			'timeout'  => 120,
			'stream'   => true,
			'filename' => $dest,
			'headers'  => Magen_Portal_Signer::headers( $s['shared_secret'], 'GET', $route, '' ),
		) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			@unlink( $dest );
			return is_wp_error( $res ) ? $res : new WP_Error( 'http', 'HTTP ' . (int) wp_remote_retrieve_response_code( $res ) );
		}
		if ( $prefix !== (string) @file_get_contents( $dest, false, null, 0, strlen( $prefix ) ) || ! hash_equals( $sha256, hash_file( 'sha256', $dest ) ) ) {
			@unlink( $dest );
			return new WP_Error( 'hash', 'El archivo llegó incompleto o dañado.' );
		}
		@chmod( $dest, 0640 );
		return array( 'sha256' => $sha256, 'size' => filesize( $dest ), 'path' => Magen_Portal_Storage::rel( $dest ), 'at' => time() );
	}

	/** Download the final report from the hub (signed, streamed to the private folder) and check it. */
	public static function pull_report( $r, $sha256, $name ) {
		$s = Magen_Portal::settings();
		if ( ! $s['hub_url'] || ! $s['shared_secret'] ) {
			return new WP_Error( 'cfg', 'Falta la URL del hub o la clave compartida.' );
		}
		$dir = Magen_Portal_Storage::dir() . '/' . preg_replace( '/[^a-z0-9]/', '', $r['uid'] );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'dir', 'No se pudo preparar la carpeta privada.' );
		}
		$id    = strtolower( wp_generate_password( 16, false, false ) );
		$dest  = $dir . '/' . $id . '.bin';
		$route = '/magen-hub/v1/report/' . $r['uid'];
		$res   = wp_remote_get( add_query_arg( 'rest_route', $route, trailingslashit( $s['hub_url'] ) ), array(
			'timeout'  => 300,
			'stream'   => true,
			'filename' => $dest,
			'headers'  => Magen_Portal_Signer::headers( $s['shared_secret'], 'GET', $route, '' ),
		) );
		if ( is_wp_error( $res ) ) {
			@unlink( $dest );
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code ) {
			$body = @file_get_contents( $dest, false, null, 0, 2000 );
			@unlink( $dest );
			$j = json_decode( (string) $body, true );
			return new WP_Error( 'http', 'HTTP ' . $code . ( isset( $j['message'] ) ? ': ' . $j['message'] : '' ) );
		}
		if ( '%PDF' !== (string) @file_get_contents( $dest, false, null, 0, 4 ) ) {
			@unlink( $dest );
			return new WP_Error( 'pdf', 'El informe recibido no es un PDF.' );
		}
		$sha = hash_file( 'sha256', $dest );
		if ( ! hash_equals( $sha256, $sha ) ) {
			@unlink( $dest );
			return new WP_Error( 'hash', 'El informe llegó incompleto o dañado (huella distinta).' );
		}
		@chmod( $dest, 0640 );
		$name = sanitize_file_name( $name );
		return array(
			'id'     => $id,
			'name'   => $name,
			'ext'    => Magen_Portal_Storage::ext_of( $name ),
			'size'   => filesize( $dest ),
			'sha256' => $sha,
			'path'   => Magen_Portal_Storage::rel( $dest ),
			'at'     => time(),
		);
	}

	/* ---------- config from the hub ---------- */

	public static function save_config( $p ) {
		$clean = array( 'methods' => array(), 'studies' => array(), 'fetched' => time() );
		foreach ( (array) ( isset( $p['methods'] ) ? $p['methods'] : array() ) as $m ) {
			if ( empty( $m['key'] ) || empty( $m['label'] ) ) {
				continue;
			}
			$clean['methods'][] = array(
				'key'     => sanitize_key( $m['key'] ),
				'label'   => sanitize_text_field( $m['label'] ),
				'details' => sanitize_textarea_field( isset( $m['details'] ) ? $m['details'] : '' ),
			);
		}
		foreach ( (array) ( isset( $p['studies'] ) ? $p['studies'] : array() ) as $s ) {
			if ( empty( $s['key'] ) || empty( $s['label'] ) ) {
				continue;
			}
			$clean['studies'][] = array(
				'key'         => sanitize_key( $s['key'] ),
				'label'       => sanitize_text_field( $s['label'] ),
				'price'       => sanitize_text_field( isset( $s['price'] ) ? $s['price'] : '' ),
				'currency'    => sanitize_text_field( isset( $s['currency'] ) ? $s['currency'] : '' ),
				'description' => sanitize_textarea_field( isset( $s['description'] ) ? $s['description'] : '' ),
			);
		}
		update_option( 'magen_portal_remote_config', $clean, false );
	}

	public static function refresh_config() {
		$s = Magen_Portal::settings();
		if ( ! $s['hub_url'] || ! $s['shared_secret'] ) {
			return new WP_Error( 'cfg', 'Falta la URL del hub o la clave compartida.' );
		}
		list( $code, $data, $err ) = Magen_Portal_Signer::request( $s['hub_url'], $s['shared_secret'], 'GET', '/magen-hub/v1/config', null, array( 'timeout' => 10 ) );
		if ( $err || ! is_array( $data ) ) {
			return new WP_Error( 'cfg', $err ? $err : 'Respuesta vacía del hub.' );
		}
		self::save_config( $data );
		return true;
	}

	/* ---------- outbox ---------- */

	/**
	 * Queue a signed message. $attach maps a payload key to a private file whose bytes are added (base64) when sending.
	 */
	public static function enqueue( $route, $payload, $attach = array() ) {
		global $wpdb;
		if ( $attach ) {
			$payload['_attach'] = $attach;
		}
		$wpdb->insert( Magen_Portal_DB::t( 'outbox' ), array(
			'route'    => $route,
			'payload'  => wp_json_encode( $payload ),
			'attempts' => 0,
			'next_try' => 0,
			'status'   => 'pending',
			'created'  => current_time( 'mysql', true ),
		) );
		self::process_outbox( 5 );
	}

	public static function process_outbox( $limit = 30 ) {
		global $wpdb;
		$s = Magen_Portal::settings();
		if ( ! $s['hub_url'] || ! $s['shared_secret'] ) {
			return;
		}
		if ( get_transient( 'magen_portal_outbox_lock' ) ) {
			return;
		}
		set_transient( 'magen_portal_outbox_lock', 1, 120 );
		$t    = Magen_Portal_DB::t( 'outbox' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE status = 'pending' ORDER BY id ASC LIMIT %d", is_numeric( $limit ) ? (int) $limit : 30 ), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			if ( (int) $row['next_try'] > time() ) {
				break; // keep order: wait for the oldest message
			}
			$ok = self::send_row( $row, $s );
			if ( ! $ok ) {
				break;
			}
		}
		delete_transient( 'magen_portal_outbox_lock' );
	}

	public static function send_row( $row, $s = null ) {
		global $wpdb;
		$s       = $s ? $s : Magen_Portal::settings();
		$t       = Magen_Portal_DB::t( 'outbox' );
		$payload = json_decode( (string) $row['payload'], true );
		if ( ! empty( $payload['_attach'] ) ) {
			foreach ( (array) $payload['_attach'] as $key => $rel ) {
				$path = Magen_Portal_Storage::abs( $rel );
				if ( is_file( $path ) ) {
					$payload[ $key ] = base64_encode( (string) file_get_contents( $path ) );
				}
			}
			unset( $payload['_attach'] );
		}
		list( $code, $data, $err ) = Magen_Portal_Signer::request( $s['hub_url'], $s['shared_secret'], 'POST', $row['route'], $payload, array( 'timeout' => 45 ) );
		$attempts = (int) $row['attempts'] + 1;
		if ( '' === $err ) {
			$wpdb->update( $t, array( 'status' => 'sent', 'attempts' => $attempts, 'last_error' => '' ), array( 'id' => $row['id'] ) );
			return true;
		}
		$permanent = $code >= 400 && $code < 500 && 401 !== $code && 403 !== $code && 429 !== $code;
		$wpdb->update( $t, array(
			'status'     => ( $permanent || $attempts >= self::MAX_ATTEMPTS ) ? 'failed' : 'pending',
			'attempts'   => $attempts,
			'next_try'   => time() + min( 6 * HOUR_IN_SECONDS, 60 * pow( 2, $attempts - 1 ) ),
			'last_error' => $err,
		), array( 'id' => $row['id'] ) );
		return $permanent; // a permanent error must not block the queue
	}

	/** Client data sent to the hub (registration and every request). */
	public static function client_payload( $user_id ) {
		$u = get_userdata( (int) $user_id );
		return array(
			'portal_user_id' => (int) $user_id,
			'name'           => $u ? trim( $u->first_name . ' ' . $u->last_name ) : '',
			'email'          => $u ? $u->user_email : '',
			'phone'          => $u ? get_user_meta( $u->ID, 'magen_phone', true ) : '',
			'document'       => $u ? trim( Magen_Portal_Crypto::doc_label( Magen_Portal_Crypto::document( $u->ID )['type'] ) . ' ' . Magen_Portal_Crypto::document( $u->ID )['number'] ) : '',
			'consent_at'     => $u ? (int) get_user_meta( $u->ID, 'magen_consent_at', true ) : 0,
			'legal'          => $u ? Magen_Portal_Legal::summary( $u->ID ) : array(),
			'lang'           => $u ? Magen_Portal_I18n::user_lang( $u->ID ) : 'es',
			'state'          => $u ? Magen_Portal_Accounts::state( $u->ID ) : '',
		);
	}

	/** A new request or receipt: straight to the hub, or (with MAGEN Admin) held here until the payment is approved. */
	public static function submit( $r, $type ) {
		if ( Magen_Portal::admin_mode() ) {
			Magen_Portal_DB::audit( 'payment_held', $r['id'], 'Pago para revisar en MAGEN Admin' );
			do_action( 'magen_portal_payment_submitted', $r, $type );
			return;
		}
		self::push_request( $r, $type );
	}

	/** MAGEN Admin approved the payment: the client sees «En análisis» and the paid case goes to the operational hub. */
	public static function approve_payment( $r ) {
		if ( ! in_array( $r['status'], array( 'pago_verificacion', 'pago_rechazado' ), true ) ) {
			return false;
		}
		$p           = (array) $r['payment'];
		$p['result'] = 'aprobado';
		$p['by']     = get_current_user_id();
		$p['at_rev'] = time();
		Magen_Portal_DB::update( $r['id'], array( 'payment' => $p, 'reason' => '' ) );
		Magen_Portal_DB::set_status( $r['id'], 'en_analisis', 'Pago aprobado' );
		Magen_Portal_DB::audit( 'payment_approved', $r['id'], ( $p['method_label'] ?? '' ) . ' ' . ( $p['reference'] ?? '' ) );
		$r                = Magen_Portal_DB::get( $r['id'] );
		$payload          = self::request_payload( $r, 'created' );
		$payload['approved']   = 1;
		$payload['admin_mode'] = 1;
		// Programs with their own hub (MAGEN Fit) take the paid case through magen_portal_payment_approved.
		if ( apply_filters( 'magen_portal_forward_to_hub', true, $r ) ) {
			self::enqueue( '/magen-hub/v1/requests', $payload );
		}
		Magen_Portal_Mail::status_changed( $r );
		do_action( 'magen_portal_payment_approved', $r );
		return true;
	}

	public static function reject_payment( $r, $reason ) {
		if ( 'pago_verificacion' !== $r['status'] ) {
			return false;
		}
		$p           = (array) $r['payment'];
		$p['result'] = 'rechazado';
		$p['by']     = get_current_user_id();
		$p['at_rev'] = time();
		Magen_Portal_DB::update( $r['id'], array( 'payment' => $p, 'reason' => $reason ) );
		Magen_Portal_DB::set_status( $r['id'], 'pago_rechazado', $reason );
		Magen_Portal_DB::audit( 'payment_rejected', $r['id'], $reason );
		Magen_Portal_Mail::status_changed( Magen_Portal_DB::get( $r['id'] ) );
		return true;
	}

	/** Client account changed in MAGEN Admin: the hub updates (or removes) its copy. */
	public static function push_account( $op, $user_id, $delete_files ) {
		self::enqueue( '/magen-hub/v1/clients', array( 'type' => 'account', 'op' => $op, 'portal_user_id' => (int) $user_id, 'delete_files' => $delete_files ? 1 : 0 ) );
	}

	/** Payload describing a request (without private paths). */
	public static function request_payload( $r, $type ) {
		$u     = get_userdata( (int) $r['user_id'] );
		$files = array();
		foreach ( $r['files'] as $f ) {
			$files[] = array( 'id' => $f['id'], 'name' => $f['name'], 'ext' => $f['ext'], 'size' => $f['size'], 'sha256' => $f['sha256'] );
		}
		$pay = $r['payment'];
		$rec = isset( $pay['receipt'] ) ? $pay['receipt'] : array();
		unset( $pay['receipt'] );
		$pay['receipt_name']   = isset( $rec['name'] ) ? $rec['name'] : '';
		$pay['receipt_sha256'] = isset( $rec['sha256'] ) ? $rec['sha256'] : '';
		return array(
			'type'    => $type,
			'request' => array(
				'uid'         => $r['uid'],
				'code'        => $r['code'],
				'study'       => $r['study'],
				'study_label' => $r['study_label'],
				'price'       => $r['price'],
				'notes'       => $r['notes'],
				'files'       => $files,
				'payment'     => $pay,
				'created'     => strtotime( $r['created'] . ' UTC' ),
			),
			'client'  => self::client_payload( (int) $r['user_id'] ),
		);
	}

	public static function push_request( $r, $type ) {
		if ( ! apply_filters( 'magen_portal_forward_to_hub', true, $r ) ) {
			do_action( 'magen_portal_request_kept', $r, $type );
			return;
		}
		$attach = array();
		if ( ! empty( $r['payment']['receipt']['path'] ) ) {
			$attach['receipt_b64'] = $r['payment']['receipt']['path'];
		}
		self::enqueue( '/magen-hub/v1/requests', self::request_payload( $r, $type ), $attach );
	}
}
