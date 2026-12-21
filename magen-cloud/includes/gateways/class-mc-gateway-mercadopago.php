<?php
/**
 * Mercado Pago Checkout Pro (Argentina, Brasil, Chile, Colombia, México, Perú, Uruguay).
 * Charges in the local currency of the Mercado Pago account, converted from USD with the rate set here.
 * Docs: https://www.mercadopago.com/developers/en/docs/checkout-pro and
 * https://www.mercadopago.com/developers/en/docs/your-integrations/notifications/webhooks (x-signature).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Gateway_MercadoPago extends Magen_Cloud_Gateway {

	const API = 'https://api.mercadopago.com';

	public function id() {
		return 'mercadopago';
	}

	public function label() {
		return 'Mercado Pago';
	}

	public function hint() {
		return 'Tarjetas, saldo de Mercado Pago y medios locales de tu país.';
	}

	public function fields() {
		return array(
			'access_token'   => array( 'Access token (TEST-… o APP_USR-…)', true, 'Mercado Pago → Tus integraciones → Credenciales.' ),
			'webhook_secret' => array( 'Clave secreta de webhooks', true, 'Tus integraciones → Webhooks → Configurar notificaciones: pega la URL de abajo, evento «Pagos», y copia la clave secreta.' ),
			'currency'       => array( 'Moneda de la cuenta (ARS, BRL, CLP, COP, MXN, PEN, UYU)', false, '' ),
			'rate'           => array( 'Tasa: cuánto vale 1 USD en esa moneda', false, 'Actualízala cuando cambie: el cliente paga el total en USD × esta tasa.' ),
		);
	}

	public function required() {
		return array( 'access_token', 'webhook_secret', 'currency', 'rate' );
	}

	private function auth( $extra = array() ) {
		return array_merge( array( 'Authorization' => 'Bearer ' . $this->opt( 'access_token' ), 'Content-Type' => 'application/json' ), $extra );
	}

	public function checkout( $inv, $tenant ) {
		$body = array(
			'items'                => array(
				array(
					'id'          => $inv['number'],
					'title'       => 'MAGEN · ' . $inv['number'],
					'quantity'    => 1,
					'unit_price'  => $this->charge_amount( $inv['total'] ),
					'currency_id' => $this->currency(),
				),
			),
			'external_reference'   => $inv['uid'],
			'notification_url'     => $this->webhook_url(),
			'back_urls'            => array(
				'success' => $this->return_url( $inv ),
				'pending' => $this->return_url( $inv, 'pending' ),
				'failure' => $this->return_url( $inv, 'cancel' ),
			),
			'auto_return'          => 'approved',
			'statement_descriptor' => substr( preg_replace( '/[^A-Za-z0-9 ]/', '', (string) Magen_Cloud::setting( 'company' ) ), 0, 13 ),
		);
		if ( is_email( $tenant['billing_email'] ) ) {
			$body['payer'] = array( 'email' => $tenant['billing_email'] );
		}
		$res = $this->http( 'POST', self::API . '/checkout/preferences', array(
			'headers' => $this->auth( array( 'X-Idempotency-Key' => 'mc-' . $inv['uid'] . '-' . gmdate( 'YmdH' ) ) ),
			'body'    => wp_json_encode( $body ),
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$url = $this->live() ? ( $res['init_point'] ?? '' ) : ( $res['sandbox_init_point'] ?? ( $res['init_point'] ?? '' ) );
		return $url ? $url : new WP_Error( 'mercadopago', 'Mercado Pago no devolvió la página de pago.' );
	}

	/**
	 * x-signature: "ts=…,v1=…", v1 = HMAC-SHA256 of "id:{data.id};request-id:{x-request-id};ts:{ts};".
	 */
	public function verify_signature( $x_signature, $request_id, $data_id, $secret, $tolerance = 300 ) {
		$ts = '';
		$v1 = '';
		foreach ( explode( ',', (string) $x_signature ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 === count( $kv ) ) {
				if ( 'ts' === $kv[0] ) {
					$ts = $kv[1];
				} elseif ( 'v1' === $kv[0] ) {
					$v1 = $kv[1];
				}
			}
		}
		if ( '' === $ts || '' === $v1 || '' === (string) $data_id ) {
			return false;
		}
		$sec = strlen( $ts ) > 11 ? (int) floor( (int) $ts / 1000 ) : (int) $ts; // ts may come in ms.
		if ( abs( time() - $sec ) > $tolerance ) {
			return false;
		}
		$id       = ctype_alnum( (string) $data_id ) ? strtolower( (string) $data_id ) : (string) $data_id;
		$manifest = 'id:' . $id . ';';
		if ( '' !== (string) $request_id ) {
			$manifest .= 'request-id:' . $request_id . ';';
		}
		$manifest .= 'ts:' . $ts . ';';
		return hash_equals( hash_hmac( 'sha256', $manifest, $secret ), $v1 );
	}

	public function webhook( WP_REST_Request $req ) {
		$q       = $req->get_query_params();
		$body    = json_decode( (string) $req->get_body(), true );
		$data_id = isset( $q['data_id'] ) ? $q['data_id'] : ( isset( $q['data.id'] ) ? $q['data.id'] : '' ); // PHP turns data.id into data_id.
		if ( '' === (string) $data_id && is_array( $body ) ) {
			$data_id = (string) ( $body['data']['id'] ?? '' );
		}
		if ( ! $this->verify_signature( self::header( $req, 'x-signature' ), self::header( $req, 'x-request-id' ), $data_id, $this->opt( 'webhook_secret' ) ) ) {
			return new WP_Error( 'signature', 'Firma de Mercado Pago no válida.', array( 'status' => 400 ) );
		}
		$type = isset( $q['type'] ) ? $q['type'] : ( is_array( $body ) ? ( $body['type'] ?? '' ) : '' );
		if ( 'payment' !== $type ) {
			return null;
		}
		// The notification is only a signal: the payment is read back from Mercado Pago.
		return $this->payment( $data_id );
	}

	private function payment( $id ) {
		$id = preg_replace( '/[^0-9]/', '', (string) $id );
		if ( ! $id ) {
			return null;
		}
		$p = $this->http( 'GET', self::API . '/v1/payments/' . $id, array( 'headers' => $this->auth() ) );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		if ( 'approved' !== ( $p['status'] ?? '' ) || empty( $p['external_reference'] ) ) {
			return null;
		}
		return array(
			'event_id'    => 'pay:' . $id,
			'invoice_uid' => sanitize_key( $p['external_reference'] ),
			'ref'         => (string) $id,
			'amount'      => (string) ( $p['transaction_amount'] ?? '' ),
			'currency'    => (string) ( $p['currency_id'] ?? '' ),
			'paid'        => true,
		);
	}

	public function on_return( $inv, $query ) {
		$r = $this->payment( isset( $query['payment_id'] ) ? $query['payment_id'] : ( isset( $query['collection_id'] ) ? $query['collection_id'] : '' ) );
		if ( is_array( $r ) && $r['invoice_uid'] !== $inv['uid'] ) {
			return null;
		}
		return $r;
	}
}
