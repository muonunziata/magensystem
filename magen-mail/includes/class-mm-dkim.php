<?php
/**
 * DKIM made by the plugin: an RSA 2048 key pair generated on the site (private key sealed in the database),
 * the TXT record to publish at the DNS provider, and checks of the published DKIM, SPF and DMARC.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Mail_DKIM {

	const OPT = 'magen_mail_dkim';

	/** Default selector: "magen" on the sender's own site, "magen<label>" on another host (e.g. the hub). */
	public static function default_selector() {
		$host   = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$domain = Magen_Mail::domain_of( Magen_Mail::sender()[1] );
		if ( $host === $domain || '' === $host ) {
			return 'magen';
		}
		$label = preg_replace( '/[^a-z0-9]/', '', explode( '.', $host )[0] );
		return 'magen' . substr( $label ? $label : 'b', 0, 12 );
	}

	public static function get() {
		$k = get_option( self::OPT, array() );
		return is_array( $k ) ? $k : array();
	}

	public static function ensure_key() {
		$k = self::get();
		if ( empty( $k['private'] ) ) {
			return self::generate( self::default_selector() );
		}
		return true;
	}

	/** @return true|WP_Error */
	public static function generate( $selector ) {
		if ( ! function_exists( 'openssl_pkey_new' ) ) {
			return new WP_Error( 'no_openssl', 'El PHP del servidor no tiene OpenSSL: no se puede crear la clave DKIM.' );
		}
		$res = openssl_pkey_new( array( 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'digest_alg' => 'sha256' ) );
		if ( ! $res || ! openssl_pkey_export( $res, $private ) ) {
			return new WP_Error( 'keygen', 'No se pudo crear la clave DKIM (OpenSSL).' );
		}
		$details = openssl_pkey_get_details( $res );
		$public  = trim( preg_replace( '/-----[^-]+-----|\s+/', '', $details['key'] ) );
		update_option( self::OPT, array(
			'selector' => self::clean_selector( $selector ),
			'private'  => Magen_Mail::seal( $private ),
			'public'   => $public,
			'domain'   => Magen_Mail::domain_of( Magen_Mail::sender()[1] ),
			'created'  => time(),
		), false );
		return true;
	}

	public static function clean_selector( $s ) {
		$s = strtolower( preg_replace( '/[^A-Za-z0-9\-]/', '', (string) $s ) );
		return '' === $s ? 'magen' : substr( $s, 0, 40 );
	}

	public static function record_host() {
		return self::get()['selector'] . '._domainkey';
	}

	public static function record_value() {
		return 'v=DKIM1; k=rsa; p=' . ( self::get()['public'] ?? '' );
	}

	/** Signs with the site's key when the From domain is the key's domain. */
	public static function sign( $m, $from ) {
		$k = self::get();
		if ( ! Magen_Mail::settings()['dkim'] || empty( $k['private'] ) || Magen_Mail::domain_of( $from ) !== ( $k['domain'] ?? '' ) ) {
			return;
		}
		$m->DKIM_domain         = $k['domain'];
		$m->DKIM_selector       = $k['selector'];
		$m->DKIM_private_string = Magen_Mail::open( $k['private'] );
		$m->DKIM_passphrase     = '';
		$m->DKIM_identity       = $from;
		$m->DKIM_copyHeaderFields = false;
	}

	/* ------------------------------------------------------------- DNS checks */

	public static function txt( $name ) {
		if ( ! function_exists( 'dns_get_record' ) ) {
			return null;
		}
		$recs = @dns_get_record( $name, DNS_TXT ); // phpcs:ignore
		if ( false === $recs ) {
			return null;
		}
		if ( ! $recs && ! self::dns_works() ) {
			return null; // The server cannot query DNS at all: "unknown", never "missing".
		}
		$out = array();
		foreach ( (array) $recs as $r ) {
			$out[] = isset( $r['entries'] ) ? implode( '', $r['entries'] ) : ( $r['txt'] ?? '' );
		}
		return $out;
	}

	private static $works = null;

	/** True when this server resolves the sender's domain (some hostings block DNS queries from PHP). */
	public static function dns_works() {
		if ( null === self::$works ) {
			$domain      = Magen_Mail::domain_of( Magen_Mail::sender()[1] );
			// A registered domain always has NS records; a resolver that answers A but not NS is filtering.
			$ns          = @dns_get_record( $domain, DNS_NS ); // phpcs:ignore
			self::$works = ! empty( $ns );
		}
		return self::$works;
	}

	/** @return array{state:string,found:string} state: ok | missing | different | unknown */
	public static function check_dkim() {
		$k = self::get();
		$d = $k['domain'] ?? '';
		$t = self::txt( $k['selector'] . '._domainkey.' . $d );
		if ( null === $t ) {
			return array( 'state' => 'unknown', 'found' => '' );
		}
		foreach ( $t as $v ) {
			if ( preg_match( '/p=([A-Za-z0-9+\/=]+)/', str_replace( array( ' ', '"' ), '', $v ), $mm ) ) {
				return array( 'state' => $mm[1] === ( $k['public'] ?? '' ) ? 'ok' : 'different', 'found' => $v );
			}
		}
		return array( 'state' => 'missing', 'found' => '' );
	}

	public static function check_spf( $domain ) {
		$t = self::txt( $domain );
		if ( null === $t ) {
			return array( 'state' => 'unknown', 'found' => '' );
		}
		foreach ( $t as $v ) {
			if ( 0 === stripos( trim( $v ), 'v=spf1' ) ) {
				return array( 'state' => 'ok', 'found' => trim( $v ) );
			}
		}
		return array( 'state' => 'missing', 'found' => '' );
	}

	public static function check_dmarc( $domain ) {
		$t = self::txt( '_dmarc.' . $domain );
		if ( null === $t ) {
			return array( 'state' => 'unknown', 'found' => '' );
		}
		foreach ( $t as $v ) {
			if ( 0 === stripos( trim( $v ), 'v=DMARC1' ) ) {
				return array( 'state' => 'ok', 'found' => trim( $v ) );
			}
		}
		return array( 'state' => 'missing', 'found' => '' );
	}

	/** The IP this server sends from, as seen from outside when possible (for the SPF suggestion). */
	public static function server_ip() {
		$ip = isset( $_SERVER['SERVER_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) : ''; // phpcs:ignore
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
			$res  = $host ? gethostbyname( $host ) : '';
			$ip   = filter_var( $res, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ? $res : '';
		}
		return $ip;
	}

	/** Proposed SPF: keeps what is there and adds this server (ip4) if it is missing. Never more than one SPF record. */
	public static function suggest_spf( $current, $ip ) {
		$current = trim( (string) $current );
		if ( '' === $current ) {
			$current = 'v=spf1 a mx ~all';
		}
		if ( $ip && false === strpos( $current, $ip ) ) {
			$mech    = ( false !== strpos( $ip, ':' ) ? 'ip6:' : 'ip4:' ) . $ip;
			$current = preg_replace( '/\s([~\-?+]all)\s*$/', ' ' . $mech . ' $1', $current, 1, $n );
			if ( ! $n ) {
				$current .= ' ' . $mech . ' ~all';
			}
		}
		return $current;
	}

	public static function suggest_dmarc( $current, $report_to ) {
		if ( '' !== trim( (string) $current ) ) {
			return trim( $current );
		}
		return 'v=DMARC1; p=quarantine; adkim=r; aspf=r; rua=mailto:' . $report_to;
	}
}
