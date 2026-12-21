<?php
/**
 * PayPal Checkout (Orders v2): PayPal balance, cards and local wallets where PayPal offers them.
 * Docs: https://developer.paypal.com/docs/api/orders/v2/ and
 * https://developer.paypal.com/api/rest/webhooks/rest/ (verify-webhook-signature).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Gateway_PayPal extends Magen_Cloud_Gateway {

	public function id() {
		return 'paypal';
	}

	public function label() {
		return 'PayPal';
	}

	public function hint() {
		return 'Saldo de PayPal o tarjeta a través de PayPal.';
	}

	public function fields() {
		return array(
			'client_id'  => array( 'Client ID', false, 'developer.paypal.com → Apps & Credentials (Sandbox o Live según el modo).' ),
			'secret'     => array( 'Secret', true, '' ),
			'webhook_id' => array( 'Webhook ID', false, 'Crea el webhook con la URL de abajo y los eventos CHECKOUT.ORDER.APPROVED y PAYMENT.CAPTURE.COMPLETED; copia aquí su ID.' ),
			'currency'   => array( 'Moneda (USD por defecto)', false, '' ),
			'rate'       => array( 'Tasa por 1 USD (solo si la moneda no es USD)', false, '' ),
		);
	}

	public function required() {
		return array( 'client_id', 'secret', 'webhook_id' );
	}

	private function base() {
		return $this->live() ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
	}

	private function token() {
		$key = 'magen_cloud_pp_' . md5( $this->base() . $this->opt( 'client_id' ) );
		$tok = get_transient( $key );
		if ( $tok ) {
			return $tok;
		}
		$res = $this->http( 'POST', $this->base() . '/v1/oauth2/token', array(
			'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $this->opt( 'client_id' ) . ':' . $this->opt( 'secret' ) ) ),
			'body'    => array( 'grant_type' => 'client_credentials' ),
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( empty( $res['access_token'] ) ) {
			return new WP_Error( 'paypal', 'PayPal no dio acceso. Revisa Client ID y Secret.' );
		}
		set_transient( $key, $res['access_token'], max( 60, (int) ( $res['expires_in'] ?? 3600 ) - 120 ) );
		return $res['access_token'];
	}

	private function api( $method, $path, $json = null, $extra = array() ) {
		$tok = $this->token();
		if ( is_wp_error( $tok ) ) {
			return $tok;
		}
		$args = array( 'headers' => array_merge( array( 'Authorization' => 'Bearer ' . $tok, 'Content-Type' => 'application/json' ), $extra ) );
		if ( null !== $json ) {
			$args['body'] = wp_json_encode( $json );
		}
		return $this->http( $method, $this->base() . $path, $args );
	}

	public function checkout( $inv, $tenant ) {
		$res = $this->api( 'POST', '/v2/checkout/orders', array(
			'intent'         => 'CAPTURE',
			'purchase_units' => array(
				array(
					'reference_id' => $inv['uid'],
					'custom_id'    => $inv['uid'],
					'invoice_id'   => $inv['number'],
					'description'  => 'MAGEN · ' . $inv['number'],
					'amount'       => array( 'currency_code' => $this->currency(), 'value' => number_format( $this->charge_amount( $inv['total'] ), 2, '.', '' ) ),
				),
			),
			'payment_source' => array(
				'paypal' => array(
					'experience_context' => array(
						'brand_name'          => (string) Magen_Cloud::setting( 'company' ),
						'user_action'         => 'PAY_NOW',
						'shipping_preference' => 'NO_SHIPPING',
						'return_url'          => $this->return_url( $inv ),
						'cancel_url'          => $this->return_url( $inv, 'cancel' ),
					),
				),
			),
		), array( 'PayPal-Request-Id' => 'mc-' . $inv['uid'] . '-' . gmdate( 'YmdH' ) ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		foreach ( (array) ( $res['links'] ?? array() ) as $l ) {
			if ( in_array( $l['rel'] ?? '', array( 'payer-action', 'approve' ), true ) ) {
				return $l['href'];
			}
		}
		return new WP_Error( 'paypal', 'PayPal no devolvió la página de pago.' );
	}

	/** Capture an approved order; capturing twice is answered by PayPal with the same result. */
	private function capture( $order_id ) {
		$order_id = preg_replace( '/[^A-Z0-9]/', '', strtoupper( (string) $order_id ) );
		if ( ! $order_id ) {
			return null;
		}
		$res = $this->api( 'POST', '/v2/checkout/orders/' . $order_id . '/capture', new stdClass(), array( 'PayPal-Request-Id' => 'cap-' . $order_id ) );
		if ( is_wp_error( $res ) && false !== strpos( $res->get_error_message(), 'ORDER_ALREADY_CAPTURED' ) ) {
			$res = $this->api( 'GET', '/v2/checkout/orders/' . $order_id );
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$cap = $res['purchase_units'][0]['payments']['captures'][0] ?? null;
		return $cap ? $this->from_capture( $cap ) : null;
	}

	private function from_capture( $cap ) {
		if ( 'COMPLETED' !== ( $cap['status'] ?? '' ) || empty( $cap['custom_id'] ) ) {
			return null;
		}
		return array(
			'event_id'    => 'cap:' . $cap['id'],
			'invoice_uid' => sanitize_key( $cap['custom_id'] ),
			'ref'         => (string) $cap['id'],
			'amount'      => (string) ( $cap['amount']['value'] ?? '' ),
			'currency'    => (string) ( $cap['amount']['currency_code'] ?? '' ),
			'paid'        => true,
		);
	}

	public function webhook( WP_REST_Request $req ) {
		$event = json_decode( (string) $req->get_body(), true );
		if ( ! is_array( $event ) ) {
			return new WP_Error( 'payload', 'Mensaje no válido.', array( 'status' => 400 ) );
		}
		// PayPal checks its own signature for us; the event is used only if it answers SUCCESS.
		$check = $this->api( 'POST', '/v1/notifications/verify-webhook-signature', array(
			'auth_algo'         => self::header( $req, 'PAYPAL-AUTH-ALGO' ),
			'cert_url'          => self::header( $req, 'PAYPAL-CERT-URL' ),
			'transmission_id'   => self::header( $req, 'PAYPAL-TRANSMISSION-ID' ),
			'transmission_sig'  => self::header( $req, 'PAYPAL-TRANSMISSION-SIG' ),
			'transmission_time' => self::header( $req, 'PAYPAL-TRANSMISSION-TIME' ),
			'webhook_id'        => $this->opt( 'webhook_id' ),
			'webhook_event'     => $event,
		) );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		if ( 'SUCCESS' !== ( $check['verification_status'] ?? '' ) ) {
			return new WP_Error( 'signature', 'Firma de PayPal no válida.', array( 'status' => 400 ) );
		}
		$type = $event['event_type'] ?? '';
		if ( 'PAYMENT.CAPTURE.COMPLETED' === $type ) {
			return $this->from_capture( (array) ( $event['resource'] ?? array() ) );
		}
		if ( 'CHECKOUT.ORDER.APPROVED' === $type ) {
			// The customer approved but closed the window before coming back: capture here.
			return $this->capture( $event['resource']['id'] ?? '' );
		}
		return null;
	}

	public function on_return( $inv, $query ) {
		$r = $this->capture( isset( $query['token'] ) ? $query['token'] : '' );
		if ( is_array( $r ) && $r['invoice_uid'] !== $inv['uid'] ) {
			return null;
		}
		return $r;
	}
}
