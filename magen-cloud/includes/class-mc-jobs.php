<?php
/**
 * Case queue with per-customer limits. A customer that uploads 500 cases at once waits in its own
 * line (plan «concurrent») and never slows down the others. Each dispatched case becomes a paid
 * request in MAGEN Portal, which forwards it to the hidden hub through the signed channel.
 *
 * States: queued → processing → done; retry (with growing waits) → dead after 5 failures.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Jobs {

	const MAX_ATTEMPTS = 5;

	public static function statuses() {
		return array(
			'awaiting_payment' => 'Esperando el pago',
			'queued'     => 'En cola',
			'processing' => 'En análisis',
			'done'       => 'Listo',
			'retry'      => 'Reintentando',
			'failed'     => 'Cancelado',
			'dead'       => 'Error: revisión manual',
		);
	}

	public static function status_label( $s ) {
		$a = self::statuses();
		return isset( $a[ $s ] ) ? $a[ $s ] : $s;
	}

	public static function get_by_uid( $tenant_id, $uid ) {
		$j = Magen_Cloud_DB::get_by( 'jobs', 'uid', sanitize_key( $uid ) );
		return $j && (int) $j['tenant_id'] === (int) $tenant_id ? $j : null;
	}

	/**
	 * New case from the app, the API or the connector.
	 *
	 * @param array $uploads Files in $_FILES shape (one array per file).
	 * @return array|WP_Error The job.
	 */
	public static function create( $t, $user_id, $source, $product, $uploads, $notes = '', $reference = '' ) {
		if ( ! Magen_Cloud_Tenants::can_use( $t ) ) {
			return new WP_Error( 'mc_blocked', Magen_Cloud_Tenants::why_blocked( $t ), array( 'status' => 402 ) );
		}
		$products = (array) Magen_Cloud_Plans::limit( $t, 'products' );
		$product  = sanitize_key( $product ? $product : 'ngs' );
		if ( ! in_array( $product, $products, true ) ) {
			return new WP_Error( 'mc_product', 'Tu plan no incluye este análisis.', array( 'status' => 403 ) );
		}
		$left = Magen_Cloud_Tenants::cases_left( $t );
		if ( 0 === $left && ( 'trialing' === $t['status'] || ! (float) Magen_Cloud_Plans::limit( $t, 'extra_case' ) ) ) {
			return new WP_Error( 'mc_quota', 'Llegaste al límite de casos de tu plan este mes. Sube de plan para seguir.', array( 'status' => 402 ) );
		}
		if ( ! class_exists( 'Magen_Portal_Storage' ) ) {
			return new WP_Error( 'mc_portal', 'El servicio no está listo (falta MAGEN Portal).', array( 'status' => 503 ) );
		}
		$uploads = array_values( array_filter( (array) $uploads, function ( $f ) {
			return is_array( $f ) && ! empty( $f['name'] );
		} ) );
		if ( ! $uploads ) {
			return new WP_Error( 'mc_files', 'Sube al menos un archivo del estudio (PDF, VCF o FASTQ).', array( 'status' => 400 ) );
		}
		$max = max( 1, (int) Magen_Cloud_Plans::limit( $t, 'file_mb' ) ) * MB_IN_BYTES;
		$uid = Magen_Cloud::uid( 32 );
		$out = array();
		foreach ( $uploads as $u ) {
			$f = Magen_Portal_Storage::store_upload( $u, $uid, Magen_Portal_Storage::report_types(), $max );
			if ( is_wp_error( $f ) ) {
				foreach ( $out as $g ) {
					Magen_Portal_Storage::delete_file( $g['path'] );
				}
				$f->add_data( array( 'status' => 400 ) );
				return $f;
			}
			$out[] = $f;
		}
		$id = Magen_Cloud_DB::insert( 'jobs', array(
			'uid'       => $uid,
			'tenant_id' => (int) $t['id'],
			'user_id'   => (int) $user_id,
			'source'    => sanitize_key( $source ),
			'product'   => $product,
			'reference' => substr( sanitize_text_field( $reference ), 0, 120 ),
			'status'    => 'queued',
			'files'     => $out,
			'notes'     => sanitize_textarea_field( $notes ),
		) );
		Magen_Cloud_DB::usage_add( (int) $t['id'], 'cases' );
		if ( 0 === $left ) {
			// Over the plan: billed at extra_case on the next renewal invoice.
			Magen_Cloud_DB::usage_add( (int) $t['id'], 'extra_cases' );
			Magen_Cloud_DB::usage_add( (int) $t['id'], 'extra_unbilled', 1, '0000-00' );
		}
		Magen_Cloud_DB::audit( 'case_created', (int) $t['id'], $uid . ' · ' . $source . ' · ' . count( $out ) . ' archivo(s)' );
		self::run_tenant( (int) $t['id'] );
		return Magen_Cloud_DB::get( 'jobs', $id );
	}

	/** Cron, every minute: sync running cases with the portal and start queued ones within each plan's limit. */
	public static function tick() {
		global $wpdb;
		$ids = $wpdb->get_col( 'SELECT DISTINCT tenant_id FROM ' . Magen_Cloud_DB::t( 'jobs' ) . " WHERE status IN ('queued','processing','retry') OR (status = 'done' AND notified = 0)" ); // phpcs:ignore
		foreach ( (array) $ids as $tid ) {
			self::run_tenant( (int) $tid );
		}
	}

	public static function run_tenant( $tenant_id ) {
		$t = Magen_Cloud_Tenants::get( $tenant_id );
		if ( ! $t ) {
			return;
		}
		$running = 0;
		foreach ( Magen_Cloud_DB::for_tenant( 'jobs', $tenant_id, 500, "AND (status = 'processing' OR (status = 'done' AND notified = 0))" ) as $j ) {
			if ( 'processing' === $j['status'] ) {
				$running += self::sync( $j ) ? 0 : 1;
			} else {
				self::notify( $t, $j );
			}
		}
		// Queued cases of the plan wait until the account is paid again; detailed cases are already paid.
		$only_paid = Magen_Cloud_Tenants::can_use( $t ) ? '' : " AND source = 'detallado'";
		$slots = max( 1, (int) Magen_Cloud_Plans::limit( $t, 'concurrent' ) ) - $running;
		if ( $slots <= 0 ) {
			return;
		}
		global $wpdb;
		$next = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Magen_Cloud_DB::t( 'jobs' ) . " WHERE tenant_id = %d AND (status = 'queued' OR (status = 'retry' AND next_try <= %d))" . $only_paid . ' ORDER BY priority ASC, id ASC LIMIT %d', $tenant_id, time(), $slots ), ARRAY_A ); // phpcs:ignore
		foreach ( (array) $next as $j ) {
			self::dispatch( Magen_Cloud_DB::decode( $j ), $t );
		}
	}

	/** Hand the case to MAGEN Portal as an already-paid request (the plan pays it). */
	private static function dispatch( $j, $t ) {
		if ( ! class_exists( 'Magen_Portal_API' ) || ! class_exists( 'Magen_Portal_DB' ) ) {
			return self::fail( $j, 'MAGEN Portal no está activo.' );
		}
		$cfg   = Magen_Portal::remote_config();
		$study = array( 'key' => $j['product'], 'label' => '' );
		foreach ( (array) $cfg['studies'] as $s ) {
			$study = $s;
			break;
		}
		$label = Magen_Cloud_Plans::products();
		$label = isset( $label[ $j['product'] ] ) ? $label[ $j['product'] ] : $j['product'];
		$user  = (int) $j['user_id'];
		if ( ! $user ) {
			$owner = Magen_Cloud_Tenants::members( (int) $t['id'] );
			$user  = $owner ? (int) $owner[0]['user_id'] : 0;
		}
		$detail   = 'detallado' === $j['source'];
		$inv      = $detail && ! empty( $j['invoice_id'] ) ? Magen_Cloud_Billing::get( (int) $j['invoice_id'] ) : null;
		$existing = Magen_Portal_DB::get_by_uid( $j['uid'] );
		$rid      = $existing ? (int) $existing['id'] : Magen_Portal_DB::insert( array(
			'uid'         => $j['uid'],
			'user_id'     => $user,
			'study'       => $study['key'],
			'study_label' => $detail ? 'MAGEN Cloud · Detallado · ' . ( $j['options']['study_label'] ?? $label ) : 'MAGEN Cloud · ' . $label,
			'price'       => $detail ? Magen_Cloud::money( $inv ? $inv['total'] : ( $j['options']['total'] ?? 0 ) ) : 'Plan ' . $t['plan'],
			'status'      => 'pago_verificacion',
			'files'       => $j['files'],
			'notes'       => trim( $t['code'] . ' · ' . $t['name'] . ( $j['reference'] ? ' · Ref. ' . $j['reference'] : '' ) . "\n" . ( $detail ? Magen_Cloud_Detailed::team_note( $j ) . "\n" : '' ) . $j['notes'] ),
			'payment'     => array(
				'method'       => 'magen_cloud',
				'method_label' => $detail ? 'MAGEN Cloud · pago por caso' : 'Plan MAGEN Cloud',
				'reference'    => $detail && $inv ? $inv['number'] . ' · ' . $inv['gateway'] . ' ' . $inv['gateway_ref'] : $t['code'] . '-' . $j['uid'],
				'date'         => gmdate( 'Y-m-d' ),
				'amount'       => $detail && $inv ? Magen_Cloud::money( $inv['total'] ) : 'Incluido en el plan',
				'bank'         => '',
				'holder'       => $t['name'],
				'at'           => time(),
			),
			'payments'    => array(),
			'history'     => array( array( 'status' => 'pago_verificacion', 'at' => time(), 'note' => 'MAGEN Cloud' ) ),
		) );
		if ( ! $rid ) {
			return self::fail( $j, 'No se pudo crear la solicitud en el portal.' );
		}
		if ( ! $existing ) {
			Magen_Portal_DB::update( $rid, array( 'code' => sprintf( 'MAG-%s-%05d', gmdate( 'Y' ), $rid ) ) );
		}
		$r = Magen_Portal_DB::get( $rid );
		if ( 'pago_verificacion' === $r['status'] ) {
			Magen_Portal_DB::audit( 'request_created', $rid, 'MAGEN Cloud ' . $t['code'] );
			Magen_Portal_API::approve_payment( $r ); // Queues the signed message to the hub (the portal retries it).
		}
		Magen_Cloud_DB::update( 'jobs', $j['id'], array( 'status' => 'processing', 'portal_request_id' => $rid, 'attempts' => (int) $j['attempts'] + 1, 'last_error' => '' ) );
		Magen_Cloud_DB::audit( 'case_dispatched', (int) $t['id'], $j['uid'] . ' → ' . $r['code'] );
		return true;
	}

	private static function fail( $j, $msg ) {
		$n    = (int) $j['attempts'] + 1;
		$dead = $n >= self::MAX_ATTEMPTS;
		Magen_Cloud_DB::update( 'jobs', $j['id'], array(
			'status'     => $dead ? 'dead' : 'retry',
			'attempts'   => $n,
			'next_try'   => time() + min( 3600, 60 * ( 2 ** $n ) ),
			'last_error' => $msg,
		) );
		Magen_Cloud_DB::audit( $dead ? 'case_dead' : 'case_retry', (int) $j['tenant_id'], $j['uid'] . ' · ' . $msg );
		return false;
	}

	/** Read the portal request; returns true when the case left «processing». */
	private static function sync( $j ) {
		if ( ! class_exists( 'Magen_Portal_DB' ) || ! $j['portal_request_id'] ) {
			return false;
		}
		$r = Magen_Portal_DB::get( (int) $j['portal_request_id'] );
		if ( ! $r ) {
			return false;
		}
		if ( 'listo' === $r['status'] && ! empty( $r['report']['path'] ) ) {
			Magen_Cloud_DB::update( 'jobs', $j['id'], array( 'status' => 'done' ) );
			Magen_Cloud_DB::audit( 'case_done', (int) $j['tenant_id'], $j['uid'] );
			return true;
		}
		if ( 'cancelado' === $r['status'] ) {
			Magen_Cloud_DB::update( 'jobs', $j['id'], array( 'status' => 'failed', 'last_error' => (string) $r['reason'] ) );
			return true;
		}
		return false;
	}

	/** Report of a finished case (portal file record) or null. */
	public static function report( $j ) {
		if ( 'done' !== $j['status'] || ! class_exists( 'Magen_Portal_DB' ) ) {
			return null;
		}
		$r = Magen_Portal_DB::get( (int) $j['portal_request_id'] );
		return $r && ! empty( $r['report']['path'] ) ? $r['report'] : null;
	}

	/** Public view of a case for the app, the API and the connector (no file paths). */
	public static function public_view( $j ) {
		$code = '';
		if ( $j['portal_request_id'] && class_exists( 'Magen_Portal_DB' ) ) {
			$r    = Magen_Portal_DB::get( (int) $j['portal_request_id'] );
			$code = $r ? $r['code'] : '';
		}
		return array(
			'id'           => $j['uid'],
			'code'         => $code,
			'reference'    => $j['reference'],
			'product'      => $j['product'],
			'status'       => $j['status'],
			'status_label' => self::status_label( $j['status'] ),
			'files'        => array_map( function ( $f ) {
				return array( 'name' => $f['name'], 'size' => (int) $f['size'] );
			}, (array) $j['files'] ),
			'report_ready' => 'done' === $j['status'],
			'created'      => mysql2date( 'c', $j['created'] . ' UTC', false ),
			'updated'      => mysql2date( 'c', $j['updated'] . ' UTC', false ),
		);
	}

	/** Signed POST to the customer's own system when a case is ready (optional). */
	private static function notify( $t, $j ) {
		if ( empty( $t['webhook_url'] ) || 0 !== strpos( $t['webhook_url'], 'https://' ) ) {
			Magen_Cloud_DB::update( 'jobs', $j['id'], array( 'notified' => 1 ) );
			return;
		}
		$body = wp_json_encode( array( 'event' => 'case.ready', 'case' => self::public_view( $j ), 'sent' => time() ) );
		$sec  = Magen_Cloud_Secrets::decrypt( $t['webhook_secret'] );
		$ts   = (string) time();
		$res  = wp_remote_post( $t['webhook_url'], array(
			'timeout' => 10,
			'headers' => array(
				'Content-Type'      => 'application/json',
				'X-Magen-Time'      => $ts,
				'X-Magen-Signature' => hash_hmac( 'sha256', $ts . '.' . $body, $sec ),
			),
			'body'    => $body,
		) );
		$ok = ! is_wp_error( $res ) && wp_remote_retrieve_response_code( $res ) < 300;
		if ( $ok || (int) $j['attempts'] > 8 ) {
			Magen_Cloud_DB::update( 'jobs', $j['id'], array( 'notified' => 1 ) );
		} else {
			Magen_Cloud_DB::update( 'jobs', $j['id'], array( 'attempts' => (int) $j['attempts'] + 1 ) );
		}
		Magen_Cloud_DB::audit( $ok ? 'webhook_sent' : 'webhook_failed', (int) $t['id'], $j['uid'] );
	}
}
