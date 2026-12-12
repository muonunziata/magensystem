<?php
/**
 * Private REST API (signed with HMAC), outbox with retries towards the portal, and staff notifications.
 *
 * Portal → Hub:  GET  magen-hub/v1/ping
 *                GET  magen-hub/v1/config
 *                POST magen-hub/v1/requests   {type: created|payment, request, client, receipt_b64}
 * Hub → Portal:  POST magen-portal/v1/events   (status, report, files_received, config)
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_API {

	const NS           = 'magen-hub/v1';
	const MAX_ATTEMPTS = 20;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'magen_hub_outbox', array( __CLASS__, 'process_outbox' ) );
	}

	public static function auth( WP_REST_Request $req ) {
		// WordPress calls the permission check again for the Allow header after the callback; the nonce is
		// single-use, so the first result is reused for the same request instead of logging a false replay.
		static $done = array();
		$k = spl_object_hash( $req );
		if ( isset( $done[ $k ] ) ) {
			return $done[ $k ];
		}
		$s  = Magen_Hub::settings();
		$ok = Magen_Hub_Signer::verify( $req, $s['shared_secret'], $s['allowed_ips'] );
		if ( is_wp_error( $ok ) ) {
			Magen_Hub_DB::audit( 'api_denied', 0, $ok->get_error_code() . ' ' . $req->get_route() );
		}
		$done[ $k ] = $ok;
		return $ok;
	}

	public static function routes() {
		register_rest_route( self::NS, '/ping', array(
			'methods'             => 'GET',
			'callback'            => function () {
				return array( 'ok' => true, 'app' => 'magen-hub', 'version' => MAGEN_HUB_VERSION, 'time' => time() );
			},
			'permission_callback' => array( __CLASS__, 'auth' ),
		) );
		register_rest_route( self::NS, '/config', array(
			'methods'             => 'GET',
			'callback'            => function () {
				return Magen_Hub::public_config();
			},
			'permission_callback' => array( __CLASS__, 'auth' ),
		) );
		register_rest_route( self::NS, '/report/(?P<uid>[a-z0-9]{8,40})', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'serve_report' ),
			'permission_callback' => array( __CLASS__, 'auth' ),
		) );
		register_rest_route( self::NS, '/structure/(?P<uid>[a-z0-9]{8,40})/(?P<i>\d{1,2})', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'serve_structure' ),
			'permission_callback' => array( __CLASS__, 'auth' ),
		) );
		register_rest_route( self::NS, '/requests', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'receive' ),
			'permission_callback' => array( __CLASS__, 'auth' ),
		) );
		register_rest_route( self::NS, '/clients', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'receive_client' ),
			'permission_callback' => array( __CLASS__, 'auth' ),
		) );
	}

	/** MAGEN Admin (on the portal site) changed a client account: update or remove the hub copy, without echoing back. */
	public static function receive_client( WP_REST_Request $req ) {
		global $wpdb;
		$p = json_decode( (string) $req->get_body(), true );
		if ( ! is_array( $p ) || empty( $p['portal_user_id'] ) || 'account' !== ( $p['type'] ?? '' ) ) {
			return new WP_Error( 'bad_payload', 'Datos incompletos.', array( 'status' => 400 ) );
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Magen_Hub_DB::t( 'clients' ) . ' WHERE portal_user_id = %d', (int) $p['portal_user_id'] ) );
		$c  = $id ? Magen_Hub_DB::client( $id ) : null;
		if ( $c ) {
			Magen_Hub_Clients::apply( $c, sanitize_key( (string) $p['op'] ), ! empty( $p['delete_files'] ), 'desde MAGEN Admin', false );
		}
		return array( 'ok' => true );
	}
	/**
	 * The portal downloads the final report from here (signed GET, streamed). Sending it inside the POST body
	 * failed on hosts whose post_max_size or firewall drops large requests.
	 */
	public static function serve_report( WP_REST_Request $req ) {
		$r = Magen_Hub_DB::get_by_uid( $req['uid'] );
		if ( ! $r || empty( $r['report']['path'] ) || ! is_file( Magen_Hub_Storage::abs( $r['report']['path'] ) ) ) {
			return new WP_Error( 'not_found', 'Informe no encontrado.', array( 'status' => 404 ) );
		}
		Magen_Hub_DB::audit( 'report_pulled', $r['id'], $r['report']['name'] );
		header( 'X-Magen-Sha256: ' . $r['report']['sha256'] );
		Magen_Hub_Storage::send_file( Magen_Hub_Storage::abs( $r['report']['path'] ), $r['report']['name'] );
		exit;
	}

	/** A 3D structure of the report (trimmed PDB), pulled by the portal like the PDF. */
	public static function serve_structure( WP_REST_Request $req ) {
		$r = Magen_Hub_DB::get_by_uid( $req['uid'] );
		$i = (int) $req['i'];
		$p = $r && isset( $r['report']['proteins'][ $i ] ) ? $r['report']['proteins'][ $i ] : null;
		if ( ! $p || ! is_file( Magen_Hub_Storage::abs( $p['path'] ) ) ) {
			return new WP_Error( 'not_found', 'Estructura no encontrada.', array( 'status' => 404 ) );
		}
		header( 'X-Magen-Sha256: ' . $p['sha256'] );
		Magen_Hub_Storage::send_file( Magen_Hub_Storage::abs( $p['path'] ), strtolower( $p['uniprot'] ) . '.pdb' );
		exit;
	}

	private static function clean_payment( $p ) {
		$out = array();
		foreach ( array( 'method', 'method_label', 'reference', 'date', 'amount', 'bank', 'holder', 'receipt_name', 'receipt_sha256' ) as $k ) {
			$out[ $k ] = isset( $p[ $k ] ) ? sanitize_text_field( (string) $p[ $k ] ) : '';
		}
		$out['at'] = isset( $p['at'] ) ? (int) $p['at'] : time();
		return $out;
	}

	public static function receive( WP_REST_Request $req ) {
		$p = json_decode( (string) $req->get_body(), true );
		if ( ! is_array( $p ) || empty( $p['request']['uid'] ) || empty( $p['client'] ) ) {
			return new WP_Error( 'bad_payload', 'Datos incompletos.', array( 'status' => 400 ) );
		}
		$type = isset( $p['type'] ) ? $p['type'] : 'created';
		$in   = $p['request'];
		$uid  = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $in['uid'] ) );
		if ( strlen( $uid ) < 8 ) {
			return new WP_Error( 'bad_uid', 'Identificador no válido.', array( 'status' => 400 ) );
		}
		if ( ! empty( $p['admin_mode'] ) && empty( Magen_Hub::setting( 'operational_only' ) ) ) {
			$s                     = Magen_Hub::settings();
			$s['operational_only'] = 1; // Payments are now reviewed in MAGEN Admin on the portal site.
			update_option( 'magen_hub_settings', $s );
		}
		$client_id = Magen_Hub_DB::upsert_client( $p['client'] );
		$payment   = self::clean_payment( isset( $in['payment'] ) ? (array) $in['payment'] : array() );

		// Receipt image travels inside the message.
		if ( ! empty( $p['receipt_b64'] ) ) {
			$bytes = base64_decode( (string) $p['receipt_b64'], true );
			if ( false !== $bytes && strlen( $bytes ) < 20 * MB_IN_BYTES ) {
				if ( $payment['receipt_sha256'] && ! hash_equals( $payment['receipt_sha256'], hash( 'sha256', $bytes ) ) ) {
					return new WP_Error( 'bad_hash', 'El comprobante llegó dañado.', array( 'status' => 400 ) );
				}
				$rec = Magen_Hub_Storage::store_bytes( $bytes, $payment['receipt_name'] ? $payment['receipt_name'] : 'comprobante', $uid );
				if ( ! is_wp_error( $rec ) ) {
					$payment['receipt'] = $rec;
				}
			}
		}

		$existing = Magen_Hub_DB::get_by_uid( $uid );
		$approved = ! empty( $p['approved'] );
		if ( $approved && $existing ) {
			// Case that reached the hub before MAGEN Admin: approved there, so it moves on to analysis here.
			if ( in_array( $existing['status'], array( 'pago_verificacion', 'pago_rechazado' ), true ) ) {
				$payment['result'] = 'aprobado';
				Magen_Hub_DB::update( $existing['id'], array( 'payment' => $payment, 'reason' => '' ) );
				Magen_Hub_DB::set_status( $existing['id'], 'en_analisis', 'Pago aprobado en MAGEN Admin' );
				Magen_Hub_Storage::schedule_pull();
			}
			return array( 'ok' => true, 'id' => (int) $existing['id'] );
		}
		if ( 'created' === $type && $existing ) {
			return array( 'ok' => true, 'duplicate' => true, 'id' => (int) $existing['id'] );
		}
		if ( 'payment' === $type && $existing ) {
			if ( ! empty( $existing['payment']['receipt_sha256'] ) && $existing['payment']['receipt_sha256'] === $payment['receipt_sha256'] && $existing['payment']['reference'] === $payment['reference'] ) {
				return array( 'ok' => true, 'duplicate' => true );
			}
			$old   = $existing['payments'];
			$prev  = $existing['payment'];
			$prev['result'] = isset( $prev['result'] ) ? $prev['result'] : 'rechazado';
			$prev['reason'] = $existing['reason'];
			$old[] = $prev;
			Magen_Hub_DB::update( $existing['id'], array(
				'payment'    => $payment,
				'payments'   => $old,
				'reason'     => '',
				'pay_ref'    => Magen_Hub_DB::norm_ref( $payment['reference'] ),
				'pay_method' => $payment['method'],
			) );
			Magen_Hub_DB::set_status( $existing['id'], 'pago_verificacion', 'Nuevo comprobante del cliente' );
			Magen_Hub_DB::audit( 'payment_received', $existing['id'], $payment['method_label'] . ' ' . $payment['reference'] );
			self::notify_staff( Magen_Hub_DB::get( $existing['id'] ), 'payment' );
			return array( 'ok' => true, 'id' => (int) $existing['id'] );
		}

		$files = array();
		foreach ( (array) ( isset( $in['files'] ) ? $in['files'] : array() ) as $f ) {
			$fid = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $f['id'] ) );
			if ( ! $fid ) {
				continue;
			}
			$files[] = array(
				'id'       => $fid,
				'name'     => sanitize_file_name( (string) $f['name'] ),
				'ext'      => sanitize_text_field( (string) $f['ext'] ),
				'size'     => (int) $f['size'],
				'sha256'   => preg_replace( '/[^a-f0-9]/', '', (string) $f['sha256'] ),
				'path'     => '',
				'pulled'   => 0,
				'attempts' => 0,
			);
		}
		$id = Magen_Hub_DB::insert( array(
			'uid'         => $uid,
			'code'        => sanitize_text_field( (string) $in['code'] ),
			'client_id'   => $client_id,
			'study'       => sanitize_key( (string) $in['study'] ),
			'study_label' => sanitize_text_field( (string) $in['study_label'] ),
			'price'       => sanitize_text_field( (string) $in['price'] ),
			'status'      => $approved ? 'en_analisis' : 'pago_verificacion',
			'pay_ref'     => Magen_Hub_DB::norm_ref( $payment['reference'] ),
			'pay_method'  => $payment['method'],
			'files'       => $files,
			'notes'       => sanitize_textarea_field( isset( $in['notes'] ) ? (string) $in['notes'] : '' ),
			'payment'     => $payment,
			'payments'    => array(),
			'history'     => $approved
				? array( array( 'status' => 'en_analisis', 'at' => time(), 'note' => 'Pagada y aprobada en MAGEN Admin' ) )
				: array( array( 'status' => 'pago_verificacion', 'at' => time(), 'note' => 'Recibida desde el portal' ) ),
		) );
		if ( ! $id ) {
			return new WP_Error( 'db', 'No se pudo guardar la solicitud.', array( 'status' => 500 ) );
		}
		Magen_Hub_DB::audit( 'request_received', $id, count( $files ) . ' archivo(s)' );
		self::notify_staff( Magen_Hub_DB::get( $id ), 'created' );
		Magen_Hub_Storage::schedule_pull();
		return array( 'ok' => true, 'id' => $id );
	}

	/* ---------- notifications ---------- */

	public static function notify_staff( $r, $what ) {
		$to = array_filter( array_map( 'trim', explode( ',', (string) Magen_Hub::setting( 'notify_email' ) ) ), 'is_email' );
		if ( ! $to || ! $r ) {
			return;
		}
		$client  = Magen_Hub_DB::client( $r['client_id'] );
		$link    = admin_url( 'admin.php?page=magen-hub&view=' . (int) $r['id'] );
		$subject = 'created' === $what ? sprintf( '[MAGEN Hub] Nueva solicitud %s', $r['code'] ) : sprintf( '[MAGEN Hub] Nuevo comprobante en %s', $r['code'] );
		$dups    = Magen_Hub_DB::duplicates( $r );
		$body    = '<p>' . ( 'created' === $what ? 'Llegó una nueva solicitud desde el portal.' : 'El cliente envió un nuevo comprobante de pago.' ) . '</p>'
			. '<ul><li><strong>Solicitud:</strong> ' . esc_html( $r['code'] ) . '</li>'
			. '<li><strong>Cliente:</strong> ' . esc_html( $client ? $client['name'] : '' ) . '</li>'
			. '<li><strong>Estudio:</strong> ' . esc_html( $r['study_label'] ) . '</li>'
			. '<li><strong>Pago:</strong> ' . esc_html( $r['payment']['method_label'] . ' · ref. ' . $r['payment']['reference'] . ' · ' . $r['payment']['amount'] ) . '</li></ul>'
			. ( $dups ? '<p style="color:#a00"><strong>Atención:</strong> esa referencia ya aparece en otra solicitud.</p>' : '' )
			. '<p><a href="' . esc_url( $link ) . '">Revisar en MAGEN Hub</a></p>';
		wp_mail( $to, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/* ---------- outbox ---------- */

	public static function enqueue( $route, $payload, $attach = array() ) {
		global $wpdb;
		if ( $attach ) {
			$payload['_attach'] = $attach;
		}
		$wpdb->insert( Magen_Hub_DB::t( 'outbox' ), array(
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
		$s = Magen_Hub::settings();
		if ( ! $s['portal_url'] || ! $s['shared_secret'] || get_transient( 'magen_hub_outbox_lock' ) ) {
			return;
		}
		set_transient( 'magen_hub_outbox_lock', 1, 120 );
		$t    = Magen_Hub_DB::t( 'outbox' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE status = 'pending' ORDER BY id ASC LIMIT %d", is_numeric( $limit ) ? (int) $limit : 30 ), ARRAY_A ); // phpcs:ignore
		foreach ( (array) $rows as $row ) {
			if ( (int) $row['next_try'] > time() ) {
				break;
			}
			if ( ! self::send_row( $row, $s ) ) {
				break;
			}
		}
		delete_transient( 'magen_hub_outbox_lock' );
	}

	public static function send_row( $row, $s ) {
		global $wpdb;
		$t       = Magen_Hub_DB::t( 'outbox' );
		$payload = json_decode( (string) $row['payload'], true );
		if ( isset( $payload['_attach']['report_b64'] ) ) { // Queued by 1.0.0: switch to the pull format.
			unset( $payload['_attach']['report_b64'] );
			$payload['report_pull'] = 1;
		}
		if ( ! empty( $payload['_attach'] ) ) {
			foreach ( (array) $payload['_attach'] as $key => $rel ) {
				$path = Magen_Hub_Storage::abs( $rel );
				if ( is_file( $path ) ) {
					$payload[ $key ] = base64_encode( (string) file_get_contents( $path ) );
				}
			}
			unset( $payload['_attach'] );
		}
		list( $code, $data, $err ) = Magen_Hub_Signer::request( $s['portal_url'], $s['shared_secret'], 'POST', $row['route'], $payload, array( 'timeout' => 60 ) );
		$attempts = (int) $row['attempts'] + 1;
		if ( '' === $err ) {
			$wpdb->update( $t, array( 'status' => 'sent', 'attempts' => $attempts, 'last_error' => '' ), array( 'id' => $row['id'] ) );
			return true;
		}
		$permanent = $code >= 400 && $code < 500 && ! in_array( $code, array( 401, 403, 408, 429 ), true );
		$wpdb->update( $t, array(
			'status'     => ( $permanent || $attempts >= self::MAX_ATTEMPTS ) ? 'failed' : 'pending',
			'attempts'   => $attempts,
			'next_try'   => time() + min( 6 * HOUR_IN_SECONDS, 60 * pow( 2, $attempts - 1 ) ),
			'last_error' => $err,
		), array( 'id' => $row['id'] ) );
		return $permanent;
	}

	/** Tell the portal about a status change (and attach the final report when there is one). */
	public static function push_status( $r, $with_report = false ) {
		$payload = array( 'type' => 'status', 'uid' => $r['uid'], 'status' => $r['status'], 'reason' => (string) $r['reason'] );
		if ( $with_report && ! empty( $r['report']['path'] ) ) {
			// Small message only: the portal pulls the PDF from /magen-hub/v1/report/{uid}.
			$payload['report_pull']   = 1;
			$payload['report_name']   = $r['report']['name'];
			$payload['report_sha256'] = $r['report']['sha256'];
			$payload['report_size']   = (int) ( isset( $r['report']['size'] ) ? $r['report']['size'] : 0 );
			$payload['proteins']      = Magen_Hub_Protein::public_list( $r ); // Pulled from /structure/{uid}/{i}.
		}
		self::enqueue( '/magen-portal/v1/events', $payload );
	}

	public static function push_config() {
		$s = Magen_Hub::settings();
		if ( $s['portal_url'] && $s['shared_secret'] ) {
			self::enqueue( '/magen-portal/v1/events', array_merge( array( 'type' => 'config' ), Magen_Hub::public_config() ) );
		}
	}
}
