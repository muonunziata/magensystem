<?php
/**
 * Languages of the client portal. Spanish is the master text in the code; the other languages live in
 * includes/i18n/{lang}.php as [ Spanish => translation ]. Keys with %s are patterns (sprintf-like).
 *
 * The language follows the page the portal is on (Wakoo's `_wakoo_lang`), so each language page of the
 * site shows the portal in its language. Emails use the language the client last used.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Portal_I18n {

	const LANGS = array( 'es', 'en', 'fr', 'he' );
	const RTL   = array( 'he' );

	private static $forced = null;
	private static $dict   = array();
	private static $rx     = array();

	public static function valid( $l ) {
		$l = strtolower( substr( (string) $l, 0, 2 ) );
		return in_array( $l, self::LANGS, true ) ? $l : '';
	}

	/** Current language: forced (emails) > language of the current page > site locale > Spanish. */
	public static function lang() {
		if ( self::$forced ) {
			return self::$forced;
		}
		if ( ! empty( $_REQUEST['mp_lang'] ) ) { // phpcs:ignore
			$l = self::valid( sanitize_key( wp_unslash( $_REQUEST['mp_lang'] ) ) ); // phpcs:ignore
			if ( $l ) {
				return $l;
			}
		}
		$id = did_action( 'wp' ) ? (int) get_queried_object_id() : 0;
		if ( $id ) {
			$l = self::valid( get_post_meta( $id, '_wakoo_lang', true ) );
			if ( $l ) {
				return $l;
			}
		}
		$l = self::valid( get_locale() );
		return $l ? $l : 'es';
	}

	public static function is_rtl( $l = null ) {
		return in_array( $l ? $l : self::lang(), self::RTL, true );
	}

	/** Run $fn with another language (e.g. an email in the client's language). */
	public static function with_lang( $l, $fn ) {
		$prev         = self::$forced;
		self::$forced = self::valid( $l ) ? self::valid( $l ) : null;
		try {
			return $fn();
		} finally {
			self::$forced = $prev;
		}
	}

	public static function user_lang( $user_id ) {
		$l = self::valid( get_user_meta( (int) $user_id, 'magen_lang', true ) );
		return $l ? $l : 'es';
	}

	public static function remember( $user_id ) {
		if ( $user_id && self::user_lang( $user_id ) !== self::lang() ) {
			update_user_meta( $user_id, 'magen_lang', self::lang() );
		}
	}

	private static function load( $l ) {
		if ( ! isset( self::$dict[ $l ] ) ) {
			$f               = MAGEN_PORTAL_DIR . 'includes/i18n/' . $l . '.php';
			$d               = 'es' !== $l && is_file( $f ) ? include $f : array();
			self::$dict[ $l ] = is_array( $d ) ? $d : array();
			self::$rx[ $l ]   = array();
			foreach ( self::$dict[ $l ] as $k => $v ) {
				if ( false !== strpos( $k, '%s' ) ) {
					$re = '/^' . str_replace( '%s', '(.+?)', preg_quote( $k, '/' ) ) . '$/su';
					self::$rx[ $l ][ $re ] = $v;
				}
			}
		}
		return self::$dict[ $l ];
	}

	/** Translate one string (exact Spanish text, or a %s pattern). Unknown strings stay in Spanish. */
	public static function t( $s, $l = null ) {
		$l = $l ? $l : self::lang();
		if ( 'es' === $l || '' === trim( (string) $s ) ) {
			return $s;
		}
		$d   = self::load( $l );
		$key = trim( preg_replace( '/\s+/u', ' ', (string) $s ) );
		if ( isset( $d[ $key ] ) ) {
			return $d[ $key ];
		}
		foreach ( self::$rx[ $l ] as $re => $to ) {
			if ( preg_match( $re, $key, $m ) ) {
				array_shift( $m );
				$i = 0;
				return preg_replace_callback( '/%s/', function () use ( $m, &$i ) {
					$v = isset( $m[ $i ] ) ? $m[ $i ] : '';
					$i++;
					return self::t( $v ); // Inner parts may be known phrases too (a document title, a status).
				}, $to );
			}
		}
		if ( defined( 'MAGEN_PORTAL_I18N_LOG' ) && MAGEN_PORTAL_I18N_LOG ) {
			error_log( 'MAGEN_I18N_MISSING[' . $l . '] ' . $key ); // phpcs:ignore
		}
		return $s;
	}

	/**
	 * Translate rendered HTML: every text node and the visible attributes (placeholder, title, aria-label, alt,
	 * value of buttons) are looked up whole. Contents of script, style and textarea are left alone.
	 */
	public static function html( $html, $l = null ) {
		$l = $l ? $l : self::lang();
		if ( 'es' === $l || '' === $html ) {
			return $html;
		}
		self::load( $l );
		$parts = preg_split( '/(<[^>]*>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$skip  = '';
		foreach ( $parts as $i => $part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( '<' === $part[0] ) {
				if ( preg_match( '#^<(script|style|textarea)\b#i', $part, $m ) ) {
					$skip = strtolower( $m[1] );
				} elseif ( $skip && preg_match( '#^</' . $skip . '\b#i', $part ) ) {
					$skip = '';
				}
				$parts[ $i ] = preg_replace_callback( '/\b(placeholder|title|aria-label|alt|data-label|data-confirm|data-l)="([^"]*)"/u', function ( $m ) use ( $l ) {
					$v = html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' );
					return $m[1] . '="' . esc_attr( self::t( $v, $l ) ) . '"';
				}, $part );
				continue;
			}
			if ( $skip || '' === trim( $part ) ) {
				continue;
			}
			$plain = html_entity_decode( $part, ENT_QUOTES, 'UTF-8' );
			$tr    = self::t( $plain, $l );
			if ( $tr !== $plain ) {
				preg_match( '/^\s*/u', $part, $lead );
				preg_match( '/\s*$/u', $part, $trail );
				$parts[ $i ] = $lead[0] . esc_html( trim( $tr ) ) . $trail[0];
			}
		}
		return implode( '', $parts );
	}

	/** Strings used by portal.js. */
	public static function js() {
		$keys = array(
			'Los archivos suman %1$s y el máximo es %2$s.',
			'Se cortó la conexión durante la subida. Inténtalo de nuevo.',
			'Seguridad: %s',
			'Muy corta', 'Débil', 'Aceptable', 'Buena', 'Excelente',
			'Usa al menos 8 caracteres, con números y letras.',
		);
		$out = array();
		foreach ( $keys as $k ) {
			$d         = self::load( self::lang() );
			$out[ $k ] = isset( $d[ $k ] ) ? $d[ $k ] : $k;
		}
		return $out;
	}
}
