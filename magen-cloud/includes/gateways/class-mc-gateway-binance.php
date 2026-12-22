<?php
/**
 * Binance Pay (merchant API): the customer pays in USDT from the Binance app or by QR.
 * Requests are signed with HMAC-SHA512; webhooks carry an RSA signature checked with the public key
 * that Binance publishes through its certificates API, and the order is always read back before
 * the invoice is marked paid.
 * Docs: https://developers.binance.com/docs/binance-pay/api-common and api-order-create-v3.
 *
 * Without a merchant account, «Binance Pay (USDT)» can still be offered as a manual method (Pay ID + receipt).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Gateway_Binance extends Magen_Cloud_Gateway {

	const API = 'https://bpay.binanceapi.com';

	public function id() {
		return 'binance';
	}

	public function label() {
		return 'Binance Pay';
	}

	public function hint() {
		return 'USDT desde la app de Binance o con el código QR.';
	}

	public function fields() {
		return array(
			'api_key'    => array( 'API key (Certificate SN)', false, 'merchant.binance.com → Developers → API keys.' ),
			'api_secret' => array( 'API secret', true, 'La URL de webhook de abajo se envía con cada orden; también puedes ponerla en el panel de comerciante.' ),
			'currency'   => array( 'Moneda (USDT por defecto)', false, '' ),
		);
	}

	public function required() {
		return array( 'api_key', 'api_secret' );
	}

	public function currency() {
		$c = strtoupper( (string) $this->opt( 'currency' ) );
		return $c ? $c : 'USDT';
	}

	public function charge_amount( $usd ) {
		return round( (float) $usd, 2 ); // USDT ≈ USD.
	}

	/** Headers for a signed request: HMAC-SHA512 of "timestamp\nnonce\nbody\n", upper-case hex. */
	public function sign_headers( $body ) {
		$ts    = (string) (int) round( microtime( true ) * 1000 );
		$nonce = wp_generate_password( 32, false, false );
		return array(
			'Content-Type'              => 'application/json',
			'BinancePay-Timestamp'      => $ts,
			'BinancePay-Nonce'          => $nonce,
			'BinancePay-Certificate-SN' => $this->opt( 'api_key' ),
			'BinancePay-Signature'      => strtoupper( hash_hmac( 'sha512', $ts . "\n" . $nonce . "\n" . $body . "\n", $this->opt( 'api_secret' ) ) ),
		);
	}

	private function api( $path, $data ) {
		$body = wp_json_encode( $data );
		$res  = $this->http( 'POST', self::API . $path, array( 'headers' => $this->sign_headers( $body ), 'body' => $body ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( 'SUCCESS' !== ( $res['status'] ?? '' ) ) {
			return new WP_Error( 'binance', 'Binance Pay: ' . ( $res['errorMessage'] ?? ( $res['code'] ?? 'error' ) ) );
		}
		return $res['data'] ?? array();
	}

	public function checkout( $inv, $tenant ) {
		$res = $this->api( '/binancepay/openapi/v3/order', array(
			'env'             => array( 'terminalType' => 'WEB' ),
			'merchantTradeNo' => $inv['uid'], // letters and digits, ≤ 32.
			'orderAmount'     => $this->charge_amount( $inv['total'] ),
			'currency'        => $this->currency(),
			'description'     => 'MAGEN ' . $inv['number'],
			'goodsDetails'    => array(
				array(
					'goodsType'        => '02',
					'goodsCategory'    => 'Z000',
					'referenceGoodsId' => $inv['number'],
					'goodsName'        => 'MAGEN ' . $inv['number'],
				),
			),
			// Binance accepts only one query parameter in these URLs.
			'returnUrl'       => Magen_Cloud::app_url( array( 'bp' => $inv['uid'] ) ),
			'cancelUrl'       => Magen_Cloud::app_url( array( 'bpc' => $inv['uid'] ) ),
			'webhookUrl'      => $this->webhook_url(),
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return ! empty( $res['checkoutUrl'] ) ? $res['checkoutUrl'] : new WP_Error( 'binance', 'Binance Pay no devolvió la página de pago.' );
	}

	/** Read the order back from Binance (source of truth). */
	private function query( $uid ) {
		$uid = sanitize_key( $uid );
		if ( ! $uid ) {
			return null;
		}
		$o = $this->api( '/binancepay/openapi/v2/order/query', array( 'merchantTradeNo' => $uid ) );
		if ( is_wp_error( $o ) ) {
			return $o;
		}
		if ( 'PAID' !== ( $o['status'] ?? '' ) ) {
			return null;
		}
		return array(
			'event_id'    => 'order:' . ( $o['prepayId'] ?? $uid ),
			'invoice_uid' => $uid,
			'ref'         => (string) ( $o['transactionId'] ?? ( $o['prepayId'] ?? '' ) ),
			'amount'      => (string) ( $o['orderAmount'] ?? '' ),
			'currency'    => (string) ( $o['currency'] ?? '' ),
			'paid'        => true,
		);
	}

	/** Public key for a webhook certificate serial (new and old certificate APIs), cached for a day. */
	private function public_key( $serial, $new ) {
		$path = $new ? '/binancepay/openapi/certificates-new' : '/binancepay/openapi/certificates';
		$key  = 'magen_cloud_bp_cert_' . md5( $path . $serial );
		$pem  = get_transient( $key );
		if ( $pem ) {
			return $pem;
		}
		$list = $this->api( $path, new stdClass() );
		if ( is_wp_error( $list ) ) {
			return $list;
		}
		foreach ( (array) $list as $c ) {
			if ( is_array( $c ) && isset( $c['certSerial'], $c['certPublic'] ) && 0 === strcasecmp( (string) $c['certSerial'], (string) $serial ) ) {
				set_transient( $key, $c['certPublic'], DAY_IN_SECONDS );
				return $c['certPublic'];
			}
		}
		return new WP_Error( 'binance_cert', 'Certificado de Binance Pay no encontrado.' );
	}

	/**
	 * @return bool|WP_Error true = valid, false = invalid, WP_Error = could not be checked.
	 */
	private function verify_webhook( WP_REST_Request $req ) {
		$new    = '' !== self::header( $req, 'BinancePay-Signature-New' );
		$sig    = $new ? self::header( $req, 'BinancePay-Signature-New' ) : self::header( $req, 'BinancePay-Signature' );
		$serial = $new ? self::header( $req, 'BinancePay-Certificate-SN-New' ) : self::header( $req, 'BinancePay-Certificate-SN' );
		$ts     = self::header( $req, 'BinancePay-Timestamp' );
		$nonce  = self::header( $req, 'BinancePay-Nonce' );
		if ( '' === $sig || '' === $serial || '' === $ts || '' === $nonce ) {
			return false;
		}
		$pem = $this->public_key( $serial, $new );
		if ( is_wp_error( $pem ) ) {
			return $pem;
		}
		if ( false === strpos( $pem, 'BEGIN' ) ) {
			$pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split( $pem, 64, "\n" ) . "-----END PUBLIC KEY-----\n";
		}
		$payload = $ts . "\n" . $nonce . "\n" . $req->get_body() . "\n";
		return 1 === openssl_verify( $payload, (string) base64_decode( $sig ), $pem, OPENSSL_ALGO_SHA256 );
	}

	public function webhook( WP_REST_Request $req ) {
		$ok = $this->verify_webhook( $req );
		if ( false === $ok ) {
			return new WP_Error( 'signature', 'Firma de Binance Pay no válida.', array( 'status' => 400 ) );
		}
		if ( is_wp_error( $ok ) ) {
			Magen_Cloud_DB::audit( 'binance_cert', 0, $ok->get_error_message() ); // Still safe: the order is read back below.
		}
		$e = json_decode( (string) $req->get_body(), true );
		if ( ! is_array( $e ) || 'PAY' !== ( $e['bizType'] ?? '' ) || 'PAY_SUCCESS' !== ( $e['bizStatus'] ?? '' ) ) {
			return null;
		}
		$d = is_string( $e['data'] ?? null ) ? json_decode( $e['data'], true ) : ( $e['data'] ?? array() );
		return $this->query( is_array( $d ) ? ( $d['merchantTradeNo'] ?? '' ) : '' );
	}

	/** Binance expects this exact answer from the webhook. */
	public function ack() {
		return array( 'returnCode' => 'SUCCESS', 'returnMessage' => null );
	}

	public function on_return( $inv, $query ) {
		return $this->query( $inv['uid'] );
	}
}
