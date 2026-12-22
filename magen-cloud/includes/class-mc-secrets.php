<?php
/**
 * Gateway keys. A constant in wp-config.php always wins (MAGEN_CLOUD_<GATEWAY>_<FIELD>, e.g.
 * MAGEN_CLOUD_STRIPE_SECRET_KEY); otherwise the value typed in the settings is kept encrypted with libsodium.
 * No key ever ships in the code.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Secrets {

	const PREFIX = 'enc1:';
	const OPTION = 'magen_cloud_gateways';

	private static function key() {
		$seed = defined( 'MAGEN_CLOUD_KEY' ) && MAGEN_CLOUD_KEY ? MAGEN_CLOUD_KEY : ( defined( 'AUTH_KEY' ) ? AUTH_KEY : wp_salt( 'auth' ) );
		return hash( 'sha256', 'magen-cloud|' . $seed, true );
	}

	public static function encrypt( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain || ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return $plain;
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return self::PREFIX . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) );
	}

	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( 0 !== strpos( $stored, self::PREFIX ) || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return $stored;
		}
		$raw   = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true );
		$nonce = substr( (string) $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain = $raw ? sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, self::key() ) : false;
		return false === $plain ? '' : $plain;
	}

	public static function constant_name( $gateway, $field ) {
		return 'MAGEN_CLOUD_' . strtoupper( preg_replace( '/[^a-z0-9]+/i', '_', $gateway . '_' . $field ) );
	}

	public static function from_constant( $gateway, $field ) {
		$c = self::constant_name( $gateway, $field );
		return defined( $c ) ? (string) constant( $c ) : null;
	}

	/** Stored config of one gateway (secrets still encrypted). */
	public static function raw( $gateway ) {
		$all = get_option( self::OPTION, array() );
		return isset( $all[ $gateway ] ) && is_array( $all[ $gateway ] ) ? $all[ $gateway ] : array();
	}

	public static function get( $gateway, $field ) {
		$c = self::from_constant( $gateway, $field );
		if ( null !== $c ) {
			return $c;
		}
		$raw = self::raw( $gateway );
		return isset( $raw[ $field ] ) ? self::decrypt( $raw[ $field ] ) : '';
	}

	/**
	 * Save one gateway's settings. Secret fields left empty keep the stored value.
	 *
	 * @param array $values field => value.
	 * @param array $secret Names of the secret fields.
	 */
	public static function save( $gateway, $values, $secret ) {
		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		$cur = isset( $all[ $gateway ] ) && is_array( $all[ $gateway ] ) ? $all[ $gateway ] : array();
		foreach ( $values as $k => $v ) {
			$v = trim( (string) $v );
			if ( in_array( $k, $secret, true ) ) {
				if ( '' === $v ) {
					continue;
				}
				if ( '-' === $v ) { // A single dash clears a stored secret.
					unset( $cur[ $k ] );
					continue;
				}
				$cur[ $k ] = self::encrypt( $v );
			} else {
				$cur[ $k ] = $v;
			}
		}
		$all[ $gateway ] = $cur;
		update_option( self::OPTION, $all, false );
	}

	/** Shows only the end of a secret, for the settings screen. */
	public static function mask( $v ) {
		$v = (string) $v;
		return '' === $v ? '' : '••••' . substr( $v, -4 );
	}
}
