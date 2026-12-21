<?php
/**
 * Base of the card/wallet gateways. Each gateway only knows how to (1) open a hosted checkout for an
 * invoice and (2) confirm, from a signed webhook or the return page, that the invoice was paid.
 * The connector pattern follows open-source payment orchestrators (Hyperswitch, Kill Bill plugins):
 * one small class per provider behind a common interface, provider state never trusted without
 * checking it against the provider's API or signature.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Magen_Cloud_Gateway {

	/** @var Magen_Cloud_Gateway[] */
	private static $all = null;

	abstract public function id();

	abstract public function label();

	/** Short text for the customer under the button. */
	abstract public function hint();

	/**
	 * Settings fields: key => array( label, secret (bool), help ).
	 */
	abstract public function fields();

	/** Fields that must be filled for the gateway to work. */
	abstract public function required();

	/**
	 * Open the provider's checkout.
	 *
	 * @return string|WP_Error URL to send the customer to.
	 */
	abstract public function checkout( $inv, $tenant );

	/**
	 * Verify a webhook. Returns null for events that do not pay anything.
	 *
	 * @return array|null|WP_Error array( event_id, invoice_uid, ref, amount, currency, paid ).
	 */
	abstract public function webhook( WP_REST_Request $req );

	/**
	 * Customer came back from the checkout: confirm with the provider (the webhook may arrive later).
	 *
	 * @return array|null|WP_Error Same shape as webhook().
	 */
	public function on_return( $inv, $query ) {
		return null;
	}

	/* ---------- registry ---------- */

	/** @return Magen_Cloud_Gateway[] */
	public static function all() {
		if ( null === self::$all ) {
			$list = apply_filters( 'magen_cloud_gateways', array(
				new Magen_Cloud_Gateway_Stripe(),
				new Magen_Cloud_Gateway_PayPal(),
				new Magen_Cloud_Gateway_MercadoPago(),
				new Magen_Cloud_Gateway_Binance(),
			) );
			self::$all = array();
			foreach ( $list as $g ) {
				if ( $g instanceof self ) {
					self::$all[ $g->id() ] = $g;
				}
			}
		}
		return self::$all;
	}

	/** @return Magen_Cloud_Gateway|null */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/** Gateways switched on and with their keys. */
	public static function ready() {
		return array_filter( self::all(), function ( $g ) {
			return $g->is_ready();
		} );
	}

	/* ---------- config ---------- */

	public function opt( $field ) {
		return Magen_Cloud_Secrets::get( $this->id(), $field );
	}

	public function enabled() {
		return '1' === (string) $this->opt( 'enabled' );
	}

	public function is_ready() {
		if ( ! $this->enabled() ) {
			return false;
		}
		foreach ( $this->required() as $f ) {
			if ( '' === (string) $this->opt( $f ) ) {
				return false;
			}
		}
		return true;
	}

	public function live() {
		return 'live' === Magen_Cloud::setting( 'gateway_mode' );
	}

	/** Currency charged by this gateway and its rate per 1 USD (e.g. ARS for Mercado Pago Argentina). */
	public function currency() {
		$c = strtoupper( (string) $this->opt( 'currency' ) );
		return $c ? $c : 'USD';
	}

	public function rate() {
		$r = (float) str_replace( ',', '.', (string) $this->opt( 'rate' ) );
		return $r > 0 ? $r : 1.0;
	}

	/** Amount of an invoice in this gateway's currency. */
	public function charge_amount( $usd ) {
		$decimals = in_array( $this->currency(), array( 'CLP', 'COP', 'PYG', 'JPY' ), true ) ? 0 : 2;
		return round( (float) $usd * ( 'USD' === $this->currency() ? 1 : $this->rate() ), $decimals );
	}

	/** Expected amount for a payment report, or null when it cannot be checked. */
	public static function amount_for( $gateway_id, $usd, $currency ) {
		$g = self::get( $gateway_id );
		if ( ! $g || strtoupper( $currency ) !== $g->currency() && ! ( 'USDT' === strtoupper( $currency ) && 'binance' === $gateway_id ) ) {
			return null;
		}
		return $g->charge_amount( $usd );
	}

	public function webhook_url() {
		return Magen_Cloud::rest_url( 'webhook/' . $this->id() );
	}

	public function return_url( $inv, $result = 'ok' ) {
		return Magen_Cloud::app_url( array( 'v' => 'pago', 'gw' => $this->id(), 'inv' => $inv['uid'], 'r' => $result ) );
	}

	/** JSON request to the provider. */
	protected function http( $method, $url, $args = array() ) {
		$args = wp_parse_args( $args, array( 'timeout' => 25, 'headers' => array() ) );
		$args['method']                  = $method;
		$args['headers']['User-Agent']   = 'MAGEN-Cloud/' . MAGEN_CLOUD_VERSION . ' (+' . home_url( '/' ) . ')';
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = is_array( $body ) ? wp_json_encode( $body ) : (string) wp_remote_retrieve_body( $res );
			return new WP_Error( 'gateway_http', sprintf( '%s respondió %d: %s', $this->label(), $code, substr( $msg, 0, 300 ) ) );
		}
		return is_array( $body ) ? $body : array();
	}

	/** Raw header value, case-insensitive. */
	protected static function header( WP_REST_Request $req, $name ) {
		$v = $req->get_header( str_replace( '-', '_', strtolower( $name ) ) );
		return null === $v ? '' : (string) $v;
	}

	/* ---------- shared handling ---------- */

	/**
	 * Apply a verified payment report once (webhook retries and the return page may report the same payment).
	 */
	public static function settle( $gw, $report ) {
		global $wpdb;
		if ( ! is_array( $report ) || empty( $report['paid'] ) || empty( $report['invoice_uid'] ) ) {
			return 'ignored';
		}
		// Keyed by the provider's payment id, so the webhook and the return page settle it only once.
		$event = '' !== (string) $report['ref'] ? 'pay:' . (string) $report['ref'] : (string) $report['event_id'];
		$quiet = $wpdb->suppress_errors( true ); // A duplicate key here is the expected answer to a retry.
		$ok    = $wpdb->insert( Magen_Cloud_DB::t( 'events' ), array(
			'gateway'     => $gw->id(),
			'event_id'    => substr( $event, 0, 190 ),
			'invoice_uid' => (string) $report['invoice_uid'],
			'result'      => 'paid',
			'created'     => Magen_Cloud_DB::now(),
		) );
		$wpdb->suppress_errors( $quiet );
		if ( ! $ok ) {
			return 'duplicate';
		}
		$inv = Magen_Cloud_Billing::get_by_uid( $report['invoice_uid'] );
		$res = Magen_Cloud_Billing::mark_paid( $inv, $gw->id(), (string) $report['ref'], isset( $report['amount'] ) ? (string) $report['amount'] : '', isset( $report['currency'] ) ? (string) $report['currency'] : '' );
		if ( is_wp_error( $res ) ) {
			$wpdb->update( Magen_Cloud_DB::t( 'events' ), array( 'result' => $res->get_error_code() ), array( 'gateway' => $gw->id(), 'event_id' => substr( $event, 0, 190 ) ) );
			return $res->get_error_code();
		}
		return 'paid';
	}
}
