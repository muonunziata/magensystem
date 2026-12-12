<?php
/**
 * Encryption at rest for sensitive client data (identity document) with libsodium (secretbox).
 * The key comes from wp-config.php: MAGEN_PORTAL_KEY if defined, otherwise derived from AUTH_KEY.
 * Changing AUTH_KEY without defining MAGEN_PORTAL_KEY makes stored documents unreadable.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Portal_Crypto {

	const PREFIX = 'enc1:';

	private static function key() {
		$seed = defined( 'MAGEN_PORTAL_KEY' ) && MAGEN_PORTAL_KEY ? MAGEN_PORTAL_KEY : ( defined( 'AUTH_KEY' ) ? AUTH_KEY : wp_salt( 'auth' ) );
		return hash( 'sha256', 'magen-portal|' . $seed, true );
	}

	public static function available() {
		return function_exists( 'sodium_crypto_secretbox' );
	}

	public static function encrypt( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain || ! self::available() ) {
			return $plain;
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return self::PREFIX . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) );
	}

	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( 0 !== strpos( $stored, self::PREFIX ) || ! self::available() ) {
			return $stored; // Plain value saved before encryption existed.
		}
		$raw   = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true );
		$nonce = substr( (string) $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$box   = substr( (string) $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain = $raw ? sodium_crypto_secretbox_open( $box, $nonce, self::key() ) : false;
		return false === $plain ? '' : $plain;
	}

	/** Identity document of a client: array( type, number ). */
	public static function document( $user_id ) {
		return array(
			'type'   => (string) get_user_meta( $user_id, 'magen_document_type', true ),
			'number' => self::decrypt( get_user_meta( $user_id, 'magen_document', true ) ),
		);
	}

	public static function save_document( $user_id, $type, $number ) {
		update_user_meta( $user_id, 'magen_document_type', in_array( $type, array( 'cedula', 'pasaporte' ), true ) ? $type : 'cedula' );
		update_user_meta( $user_id, 'magen_document', self::encrypt( $number ) );
	}

	public static function doc_label( $type ) {
		return 'pasaporte' === $type ? 'Pasaporte' : 'Cédula / ID';
	}
}
