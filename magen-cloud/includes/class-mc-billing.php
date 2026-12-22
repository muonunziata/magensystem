<?php
/**
 * Invoices and the billing cycle. Every payment method (card gateways and manual transfers) pays an
 * invoice; a paid invoice activates or renews the plan. Idea taken from open-source billing systems
 * (Kill Bill, Lago): the invoice is the single source of truth and gateways only report «paid».
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Billing {

	public static function statuses() {
		return array(
			'open'   => 'Por pagar',
			'review' => 'Pago en revisión',
			'paid'   => 'Pagada',
			'void'   => 'Anulada',
		);
	}

	public static function status_label( $s ) {
		$a = self::statuses();
		return isset( $a[ $s ] ) ? $a[ $s ] : $s;
	}

	public static function get( $id ) {
		return Magen_Cloud_DB::get( 'invoices', $id );
	}

	public static function get_by_uid( $uid ) {
		return Magen_Cloud_DB::get_by( 'invoices', 'uid', sanitize_key( $uid ) );
	}

	/**
	 * New invoice for a plan. Kinds: new (first plan), change (another plan), renewal.
	 *
	 * @return array|WP_Error
	 */
	public static function create( $tenant_id, $plan_key, $interval, $kind = 'renewal' ) {
		$plan = Magen_Cloud_Plans::get( $plan_key );
		if ( ! $plan ) {
			return new WP_Error( 'plan', 'Plan no válido.' );
		}
		$interval = 'year' === $interval ? 'year' : 'month';
		$subtotal = round( Magen_Cloud_Plans::price( $plan_key, $interval ), 2 );
		if ( $subtotal <= 0 ) {
			return new WP_Error( 'free', 'Este plan no se cobra.' );
		}
		// One open invoice per tenant: a new one replaces the previous unpaid one.
		foreach ( Magen_Cloud_DB::for_tenant( 'invoices', $tenant_id, 20, "AND status = 'open' AND kind <> 'case'" ) as $old ) {
			Magen_Cloud_DB::update( 'invoices', $old['id'], array( 'status' => 'void' ) );
			foreach ( (array) $old['items'] as $l ) {
				if ( ! empty( $l['extra'] ) ) {
					Magen_Cloud_DB::usage_add( $tenant_id, 'extra_unbilled', (int) $l['extra'], '0000-00' );
				}
			}
		}
		$lines = array( array( 'text' => sprintf( 'Plan %s (%s)', $plan['name'], 'year' === $interval ? 'anual' : 'mensual' ), 'amount' => $subtotal ) );
		$extra = 'renewal' === $kind ? Magen_Cloud_DB::usage_get( $tenant_id, 'extra_unbilled', '0000-00' ) : 0;
		$t     = Magen_Cloud_Tenants::get( $tenant_id );
		$each  = $t ? (float) Magen_Cloud_Plans::limit( $t, 'extra_case' ) : 0;
		if ( $extra > 0 && $each > 0 ) {
			$lines[]   = array( 'text' => sprintf( '%d caso(s) adicional(es) × %s', $extra, Magen_Cloud::money( $each ) ), 'amount' => round( $extra * $each, 2 ), 'extra' => $extra );
			$subtotal += round( $extra * $each, 2 );
			Magen_Cloud_DB::usage_add( $tenant_id, 'extra_unbilled', -$extra, '0000-00' );
		}
		$rate = (float) Magen_Cloud::setting( 'tax_rate' );
		$tax  = round( $subtotal * $rate / 100, 2 );
		$id   = Magen_Cloud_DB::insert( 'invoices', array(
			'uid'              => Magen_Cloud::uid( 24 ),
			'tenant_id'        => (int) $tenant_id,
			'kind'             => $kind,
			'plan'             => $plan_key,
			'billing_interval' => $interval,
			'subtotal'         => $subtotal,
			'tax'              => $tax,
			'total'            => $subtotal + $tax,
			'currency'         => 'USD',
			'status'           => 'open',
			'due'              => time() + max( 1, (int) Magen_Cloud::setting( 'invoice_days' ) ) * DAY_IN_SECONDS,
			'items'            => $lines,
			'manual'           => array(),
		) );
		Magen_Cloud_DB::update( 'invoices', $id, array( 'number' => sprintf( 'MC-%s-%05d', gmdate( 'Y' ), $id ) ) );
		$inv = self::get( $id );
		Magen_Cloud_DB::audit( 'invoice_created', $tenant_id, $inv['number'] . ' ' . Magen_Cloud::money( $inv['total'] ) );
		self::mail_tenant( $tenant_id, 'Nueva factura ' . $inv['number'], sprintf( "Tienes una factura de %s por el plan %s.\nPágala aquí: %s", Magen_Cloud::money( $inv['total'] ), $plan['name'], Magen_Cloud::app_url( array( 'v' => 'facturas' ) ) ) );
		return $inv;
	}

	/**
	 * Invoice of one detailed case (Magen_Cloud_Detailed). It lives beside the plan invoices and never replaces them.
	 *
	 * @return array|WP_Error
	 */
	public static function create_case( $t, $lines, $job_uid ) {
		$subtotal = round( array_sum( wp_list_pluck( $lines, 'amount' ) ), 2 );
		$tax      = round( $subtotal * (float) Magen_Cloud::setting( 'tax_rate' ) / 100, 2 );
		$id       = Magen_Cloud_DB::insert( 'invoices', array(
			'uid'       => Magen_Cloud::uid( 24 ),
			'tenant_id' => (int) $t['id'],
			'kind'      => 'case',
			'plan'      => '',
			'subtotal'  => $subtotal,
			'tax'       => $tax,
			'total'     => $subtotal + $tax,
			'currency'  => 'USD',
			'status'    => 'open',
			'due'       => time() + max( 1, (int) Magen_Cloud::setting( 'invoice_days' ) ) * DAY_IN_SECONDS,
			'items'     => $lines,
			'manual'    => array( 'job' => $job_uid ),
		) );
		if ( ! $id ) {
			return new WP_Error( 'invoice', 'No se pudo crear la factura del caso.' );
		}
		Magen_Cloud_DB::update( 'invoices', $id, array( 'number' => sprintf( 'MC-%s-%05d', gmdate( 'Y' ), $id ) ) );
		$inv = self::get( $id );
		Magen_Cloud_DB::audit( 'invoice_created', (int) $t['id'], $inv['number'] . ' ' . Magen_Cloud::money( $inv['total'] ) . ' · caso detallado' );
		self::mail_tenant( (int) $t['id'], 'Factura del análisis detallado ' . $inv['number'], sprintf( "Recibimos tu caso. Cuando pagues %s, nuestro equipo empieza el análisis.\nPágala aquí: %s", Magen_Cloud::money( $inv['total'] ), Magen_Cloud::app_url( array( 'v' => 'facturas', 'inv' => $inv['uid'] ) ) ) );
		return $inv;
	}

	/**
	 * Mark an invoice paid. Idempotent: a second call (webhook retry) does nothing.
	 *
	 * @param string $amount   Amount actually received (checked against the total when given).
	 * @param string $currency Currency of that amount.
	 * @return true|WP_Error
	 */
	public static function mark_paid( $inv, $gateway, $ref, $amount = '', $currency = '' ) {
		if ( ! $inv ) {
			return new WP_Error( 'not_found', 'Factura no encontrada.' );
		}
		if ( 'paid' === $inv['status'] ) {
			return true;
		}
		if ( 'void' === $inv['status'] && 'manual' !== $gateway ) {
			// Paid after being replaced: still honour the money and log it for review.
			Magen_Cloud_DB::audit( 'invoice_paid_void', (int) $inv['tenant_id'], $inv['number'] );
		}
		if ( '' !== (string) $amount && '' !== (string) $currency ) {
			$expected = Magen_Cloud_Gateway::amount_for( $gateway, (float) $inv['total'], $currency );
			if ( null !== $expected && (float) $amount + 0.01 < $expected ) {
				Magen_Cloud_DB::audit( 'invoice_amount_low', (int) $inv['tenant_id'], sprintf( '%s: %s %s recibido, %s esperado', $inv['number'], $amount, $currency, $expected ) );
				return new WP_Error( 'amount', 'El monto recibido no cubre la factura.' );
			}
		}
		Magen_Cloud_DB::update( 'invoices', $inv['id'], array(
			'status'      => 'paid',
			'gateway'     => $gateway,
			'gateway_ref' => substr( (string) $ref, 0, 190 ),
			'paid_amount' => trim( $amount . ' ' . $currency ),
			'paid_at'     => time(),
		) );
		$inv = self::get( $inv['id'] );
		Magen_Cloud_DB::audit( 'invoice_paid', (int) $inv['tenant_id'], $inv['number'] . ' · ' . $gateway . ' ' . $ref );
		Magen_Cloud_Tenants::apply_paid_invoice( $inv );
		self::to_ledger( $inv );
		self::mail_tenant( (int) $inv['tenant_id'], 'Pago recibido ' . $inv['number'], sprintf( "Recibimos tu pago de %s. Gracias.\n%s", Magen_Cloud::money( $inv['total'] ), Magen_Cloud::app_url( array( 'v' => 'facturas' ) ) ) );
		do_action( 'magen_cloud_invoice_paid', $inv );
		return true;
	}

	/** Income line in MAGEN Admin's accounting, when it is installed. */
	private static function to_ledger( $inv ) {
		if ( ! class_exists( 'Magen_Admin_DB' ) || ! method_exists( 'Magen_Admin_DB', 'add_movement' ) ) {
			return;
		}
		$t   = Magen_Cloud_Tenants::get( (int) $inv['tenant_id'] );
		$gw  = Magen_Cloud_Gateway::get( $inv['gateway'] );
		$day = wp_date( 'Y-m-d' );
		Magen_Admin_DB::add_movement( array(
			'day'         => $day,
			'type'        => 'ingreso',
			'category'    => 'case' === $inv['kind'] ? 'Análisis detallados MAGEN Cloud' : 'Suscripciones MAGEN Cloud',
			'description' => $inv['number'] . ' · ' . ( $t ? $t['name'] : '' ),
			'amount'      => (float) $inv['total'],
			'currency'    => $inv['currency'],
			'method'      => $gw ? $gw->label() : ( isset( $inv['manual']['method_label'] ) ? $inv['manual']['method_label'] : $inv['gateway'] ),
			'reference'   => $inv['gateway_ref'],
			'request_id'  => 0,
			'source'      => 'cloud',
		) );
	}

	/** The customer reports a manual payment (Pago Móvil, transfer, Zelle…) with its receipt. */
	public static function submit_manual( $inv, $data, $receipt = null ) {
		$methods = array();
		foreach ( (array) Magen_Cloud::setting( 'manual_methods' ) as $m ) {
			if ( ! empty( $m['active'] ) ) {
				$methods[ $m['key'] ] = $m;
			}
		}
		$key = sanitize_key( isset( $data['method'] ) ? $data['method'] : '' );
		if ( ! isset( $methods[ $key ] ) ) {
			return new WP_Error( 'method', 'Elige el método de pago.' );
		}
		$ref = sanitize_text_field( isset( $data['reference'] ) ? $data['reference'] : '' );
		if ( '' === $ref ) {
			return new WP_Error( 'ref', 'Escribe el número de referencia.' );
		}
		if ( self::reference_used( $key, $ref, (int) $inv['id'] ) ) {
			return new WP_Error( 'dup', 'Esa referencia ya se usó en otro pago. Revísala o escríbenos.' );
		}
		$manual = array(
			'method'       => $key,
			'method_label' => $methods[ $key ]['label'],
			'reference'    => $ref,
			'date'         => sanitize_text_field( isset( $data['date'] ) ? $data['date'] : '' ),
			'amount'       => sanitize_text_field( isset( $data['amount'] ) ? $data['amount'] : '' ),
			'holder'       => sanitize_text_field( isset( $data['holder'] ) ? $data['holder'] : '' ),
			'at'           => time(),
			'by'           => get_current_user_id(),
		);
		if ( $receipt && class_exists( 'Magen_Portal_Storage' ) ) {
			$f = Magen_Portal_Storage::store_upload( $receipt, 'cloud' . $inv['uid'], Magen_Portal_Storage::receipt_types(), 15 * MB_IN_BYTES );
			if ( is_wp_error( $f ) ) {
				return $f;
			}
			$manual['receipt'] = $f;
		}
		Magen_Cloud_DB::update( 'invoices', $inv['id'], array( 'status' => 'review', 'manual' => $manual, 'gateway' => 'manual' ) );
		Magen_Cloud_DB::audit( 'manual_payment', (int) $inv['tenant_id'], $inv['number'] . ' · ' . $manual['method_label'] . ' ' . $ref );
		$to = (string) Magen_Cloud::setting( 'notify_email' );
		if ( is_email( $to ) ) {
			wp_mail( $to, 'Pago manual por revisar ' . $inv['number'], sprintf( "%s %s, referencia %s.\n%s", $manual['method_label'], $manual['amount'], $ref, admin_url( 'admin.php?page=magen-cloud-invoices' ) ) );
		}
		return true;
	}

	private static function reference_used( $method, $ref, $except_id ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( '"reference":' . wp_json_encode( $ref ) ) . '%';
		$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT manual FROM ' . Magen_Cloud_DB::t( 'invoices' ) . ' WHERE id <> %d AND manual LIKE %s', $except_id, $like ) ); // phpcs:ignore
		foreach ( $rows as $m ) {
			$m = json_decode( (string) $m, true );
			if ( is_array( $m ) && isset( $m['method'] ) && $m['method'] === $method ) {
				return true;
			}
		}
		return false;
	}

	public static function reject_manual( $inv, $reason ) {
		$m           = (array) $inv['manual'];
		$m['result'] = 'rechazado';
		$m['reason'] = $reason;
		Magen_Cloud_DB::update( 'invoices', $inv['id'], array( 'status' => 'open', 'manual' => $m, 'gateway' => '' ) );
		Magen_Cloud_DB::audit( 'manual_rejected', (int) $inv['tenant_id'], $inv['number'] . ' · ' . $reason );
		self::mail_tenant( (int) $inv['tenant_id'], 'No pudimos verificar tu pago ' . $inv['number'], "Motivo: $reason\nPuedes enviar otro comprobante desde " . Magen_Cloud::app_url( array( 'v' => 'facturas' ) ) );
	}

	/**
	 * Daily: renewal invoices a few days before the end, past_due after the end, suspended after the grace days.
	 */
	public static function daily() {
		global $wpdb;
		$rows  = $wpdb->get_results( 'SELECT * FROM ' . Magen_Cloud_DB::t( 'tenants' ) . " WHERE status IN ('trialing','active','past_due')", ARRAY_A ); // phpcs:ignore
		$ahead = max( 1, (int) Magen_Cloud::setting( 'invoice_days' ) ) * DAY_IN_SECONDS;
		$grace = max( 0, (int) Magen_Cloud::setting( 'grace_days' ) ) * DAY_IN_SECONDS;
		foreach ( (array) $rows as $t ) {
			$t   = Magen_Cloud_DB::decode( $t );
			$end = (int) $t['period_end'];
			if ( 'trialing' === $t['status'] ) {
				if ( $end < time() ) {
					self::set_and_mail( $t, 'suspended', 'Terminó la prueba. Elige un plan para seguir enviando casos.' );
				}
				continue;
			}
			if ( ! empty( $t['cancel_at_end'] ) && $end < time() ) {
				self::set_and_mail( $t, 'canceled', 'La suscripción terminó como pediste.' );
				continue;
			}
			$open = Magen_Cloud_DB::for_tenant( 'invoices', (int) $t['id'], 1, "AND status IN ('open','review') AND kind <> 'case'" );
			// A paid renewal moves period_end forward, so this fires once per period.
			if ( empty( $t['cancel_at_end'] ) && ! $open && $end - $ahead < time() && Magen_Cloud_Plans::price( $t['plan'], $t['billing_interval'] ) > 0 ) {
				self::create( (int) $t['id'], $t['plan'], $t['billing_interval'], 'renewal' );
			}
			if ( 'active' === $t['status'] && $end < time() ) {
				self::set_and_mail( $t, 'past_due', 'Tu plan venció. Tienes unos días para pagar sin perder el acceso.' );
			} elseif ( 'past_due' === $t['status'] && $end + $grace < time() ) {
				self::set_and_mail( $t, 'suspended', 'La cuenta quedó suspendida por falta de pago. Los casos guardados siguen disponibles.' );
			}
		}
	}

	private static function set_and_mail( $t, $status, $msg ) {
		Magen_Cloud_Tenants::set_status( (int) $t['id'], $status, $msg );
		self::mail_tenant( (int) $t['id'], 'MAGEN: ' . Magen_Cloud_Tenants::status_label( $status ), $msg . "\n" . Magen_Cloud::app_url( array( 'v' => 'facturas' ) ) );
	}

	/** Mail the billing address and the owners/admins of a tenant. MAGEN Mail signs it when active. */
	public static function mail_tenant( $tenant_id, $subject, $body ) {
		$t = Magen_Cloud_Tenants::get( $tenant_id );
		if ( ! $t ) {
			return;
		}
		$to = array();
		if ( is_email( $t['billing_email'] ) ) {
			$to[] = $t['billing_email'];
		}
		foreach ( Magen_Cloud_Tenants::members( $tenant_id ) as $m ) {
			if ( in_array( $m['role'], array( 'owner', 'admin' ), true ) ) {
				$u = get_userdata( (int) $m['user_id'] );
				if ( $u ) {
					$to[] = $u->user_email;
				}
			}
		}
		if ( $to ) {
			wp_mail( array_unique( $to ), $subject, $body );
		}
	}
}
