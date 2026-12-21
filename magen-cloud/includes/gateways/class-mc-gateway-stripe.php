<?php
/**
 * Stripe: hosted Checkout Session (cards, Apple Pay, Google Pay…) and signed webhooks.
 * Docs: https://docs.stripe.com/api/checkout/sessions and https://docs.stripe.com/webhooks#verify-manually
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Gateway_Stripe extends Magen_Cloud_Gateway {

	const API = 'https://api.stripe.com/v1/';

	public function id() {
		return 'stripe';
	}

	public function label() {
		return 'Tarjeta (Stripe)';
	}

	public function hint() {
		return 'Visa, Mastercard, American Express, Apple Pay y Google Pay.';
	}

	public function fields() {
		return array(
			'secret_key'     => array( 'Clave secreta (sk_test_… o sk_live_…)', true, 'Stripe → Developers → API keys. Usa una clave restringida si puedes.' ),
			'webhook_secret' => array( 'Secreto del webhook (whsec_…)', true, 'Stripe → Developers → Webhooks → añade la URL de abajo con los eventos checkout.session.completed y checkout.session.async_payment_succeeded.' ),
			'currency'       => array( 'Moneda (USD por defecto)', false, '' ),
			'rate'           => array( 'Tasa por 1 USD (solo si la moneda no es USD)', false, '' ),
		);
	}

	public function required() {
		return array( 'secret_key', 'webhook_secret' );
	}

	private function auth() {
		return array( 'Authorization' => 'Bearer ' . $this->opt( 'secret_key' ) );
	}

	private function minor( $amount ) {
		return in_array( $this->currency(), array( 'CLP', 'JPY', 'PYG', 'VND', 'KRW' ), true ) ? (int) round( $amount ) : (int) round( $amount * 100 );
	}

	public function checkout( $inv, $tenant ) {
		$amount = $this->charge_amount( $inv['total'] );
		$body   = array(
			'mode'                => 'payment',
			'client_reference_id' => $inv['uid'],
			'success_url'         => $this->return_url( $inv ) . '&cs={CHECKOUT_SESSION_ID}',
			'cancel_url'          => $this->return_url( $inv, 'cancel' ),
			'metadata'            => array( 'invoice_uid' => $inv['uid'], 'tenant' => $tenant['code'] ),
			'payment_intent_data' => array( 'metadata' => array( 'invoice_uid' => $inv['uid'] ), 'description' => $inv['number'] ),
			'line_items'          => array(
				array(
					'quantity'   => 1,
					'price_data' => array(
						'currency'     => strtolower( $this->currency() ),
						'unit_amount'  => $this->minor( $amount ),
						'product_data' => array( 'name' => 'MAGEN · ' . $inv['number'] ),
					),
				),
			),
		);
		if ( is_email( $tenant['billing_email'] ) ) {
			$body['customer_email'] = $tenant['billing_email'];
		}
		$res = $this->http( 'POST', self::API . 'checkout/sessions', array(
			'headers' => $this->auth() + array( 'Idempotency-Key' => 'mc-' . $inv['uid'] . '-' . gmdate( 'YmdH' ) ),
			'body'    => $body, // WordPress form-encodes nested arrays the way Stripe expects.
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return isset( $res['url'] ) ? $res['url'] : new WP_Error( 'stripe', 'Stripe no devolvió la página de pago.' );
	}

	/** Check the Stripe-Signature header (HMAC-SHA256 of "t.payload", 5 minutes of tolerance). */
	public function verify_signature( $payload, $header, $secret, $tolerance = 300 ) {
		$t   = '';
		$sig = array();
		foreach ( explode( ',', (string) $header ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 === count( $kv ) ) {
				if ( 't' === $kv[0] ) {
					$t = $kv[1];
				} elseif ( 'v1' === $kv[0] ) {
					$sig[] = $kv[1];
				}
			}
		}
		if ( ! ctype_digit( $t ) || ! $sig || abs( time() - (int) $t ) > $tolerance ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $t . '.' . $payload, $secret );
		foreach ( $sig as $s ) {
			if ( hash_equals( $expected, $s ) ) {
				return true;
			}
		}
		return false;
	}

	public function webhook( WP_REST_Request $req ) {
		$payload = (string) $req->get_body();
		if ( ! $this->verify_signature( $payload, self::header( $req, 'Stripe-Signature' ), $this->opt( 'webhook_secret' ) ) ) {
			return new WP_Error( 'signature', 'Firma de Stripe no válida.', array( 'status' => 400 ) );
		}
		$e = json_decode( $payload, true );
		if ( ! is_array( $e ) || ! in_array( $e['type'] ?? '', array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' ), true ) ) {
			return null;
		}
		return $this->report( $e['data']['object'] ?? array(), (string) ( $e['id'] ?? '' ) );
	}

	private function report( $s, $event_id ) {
		$uid = $s['metadata']['invoice_uid'] ?? ( $s['client_reference_id'] ?? '' );
		if ( ! $uid || 'paid' !== ( $s['payment_status'] ?? '' ) ) {
			return null;
		}
		$factor = in_array( $this->currency(), array( 'CLP', 'JPY', 'PYG', 'VND', 'KRW' ), true ) ? 1 : 100;
		return array(
			'event_id'    => $event_id ? $event_id : 'cs:' . ( $s['id'] ?? '' ),
			'invoice_uid' => $uid,
			'ref'         => (string) ( $s['payment_intent'] ?? $s['id'] ?? '' ),
			'amount'      => (string) ( (int) ( $s['amount_total'] ?? 0 ) / $factor ),
			'currency'    => strtoupper( (string) ( $s['currency'] ?? '' ) ),
			'paid'        => true,
		);
	}

	public function on_return( $inv, $query ) {
		$cs = isset( $query['cs'] ) ? preg_replace( '/[^A-Za-z0-9_]/', '', (string) $query['cs'] ) : '';
		if ( 0 !== strpos( $cs, 'cs_' ) ) {
			return null;
		}
		$s = $this->http( 'GET', self::API . 'checkout/sessions/' . rawurlencode( $cs ), array( 'headers' => $this->auth() ) );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		$r = $this->report( $s, '' );
		return $r && $r['invoice_uid'] === $inv['uid'] ? $r : null;
	}
}
