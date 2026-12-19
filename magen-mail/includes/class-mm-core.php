<?php
/**
 * MAGEN Mail core: sender, branded layout and the last touch on every wp_mail().
 * Methods: php (the server itself) or smtp (corporate mailbox). DKIM signature made by the plugin; no outside service.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Mail {

	const OPT  = 'magen_mail';
	const NAME = 'Magen Fold';

	public static function init() {
		Magen_Mail_Log::maybe_upgrade();
		if ( empty( Magen_Mail_DKIM::get()['private'] ) && get_option( 'magen_mail_keygen_tried' ) !== MAGEN_MAIL_VERSION ) {
			update_option( 'magen_mail_keygen_tried', MAGEN_MAIL_VERSION, false );
			Magen_Mail_DKIM::ensure_key(); // Also when the plugin was activated without its activation hook.
		}
		add_filter( 'wp_mail_from', array( __CLASS__, 'mail_from' ), 99 );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'mail_name' ), 99 );
		add_filter( 'wp_mail', array( __CLASS__, 'mail_args' ), 99 );
		add_action( 'phpmailer_init', array( __CLASS__, 'smtp' ), 5 );
		add_action( 'phpmailer_init', array( __CLASS__, 'finish_mail' ), 90 );
		add_action( 'wp_mail_succeeded', array( 'Magen_Mail_Log', 'ok' ) );
		add_action( 'wp_mail_failed', array( 'Magen_Mail_Log', 'fail' ) );
		add_action( 'magen_mail_purge', array( 'Magen_Mail_Log', 'purge' ) );
		// WordPress's own update notices name WordPress in every line: they are not sent.
		foreach ( array( 'auto_core_update_send_email', 'auto_plugin_update_send_email', 'auto_theme_update_send_email', 'send_core_update_notification_email' ) as $f ) {
			add_filter( $f, '__return_false' );
		}
		Magen_Mail_Admin::init();
	}

	/* ---------------------------------------------------------------- settings */

	public static function defaults() {
		return array(
			'from_name' => self::NAME,
			'from'      => 'info@magenfold.com', // Corporate mailbox (muo, 12-dic).
			'reply_to'  => '',
			'method'    => 'php',  // php | smtp
			// SMTP.
			'host'      => '',
			'port'      => 465,
			'secure'    => 'ssl',
			'user'      => '',
			'pass'      => '',     // Sealed.
			'dkim'      => 1,
			'log_days'  => 90,
		);
	}

	public static function settings() {
		$s = get_option( self::OPT, array() );
		$s = is_array( $s ) ? $s : array();
		if ( ! isset( $s['method'] ) && ! empty( $s['smtp'] ) ) { // Settings saved by Portal/Hub ≤ 1.5.4 / 1.4.4.
			$s['method'] = 'smtp';
		}
		return wp_parse_args( $s, self::defaults() );
	}

	/* ------------------------------------------------------- secret encryption */

	/** Same key as Magen_Security, so secrets saved there still open here. */
	private static function key() {
		$base = defined( 'MAGEN_PORTAL_KEY' ) ? MAGEN_PORTAL_KEY : ( defined( 'AUTH_KEY' ) ? AUTH_KEY : wp_salt( 'auth' ) );
		return hash( 'sha256', 'magen-security|' . $base, true );
	}

	public static function seal( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain || 0 === strpos( $plain, 'enc1:' ) || ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return $plain;
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return 'enc1:' . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) );
	}

	public static function open( $value ) {
		$value = (string) $value;
		if ( 0 !== strpos( $value, 'enc1:' ) ) {
			return $value;
		}
		$raw = base64_decode( substr( $value, 5 ), true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$out = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );
		return false === $out ? '' : $out;
	}

	/* ------------------------------------------------------------------ sender */

	public static function domain_of( $email ) {
		$d = strrchr( (string) $email, '@' );
		return $d ? strtolower( substr( $d, 1 ) ) : '';
	}

	/** [name, address]. */
	public static function sender() {
		$s    = self::settings();
		$name = trim( (string) $s['from_name'] );
		$from = (string) $s['from'];
		if ( '' === $name || 'WordPress' === $name ) {
			$name = self::NAME;
		}
		if ( ! is_email( $from ) ) {
			$from = 'no-reply@' . preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		}
		return array( $name, $from );
	}

	public static function reply_to() {
		$r = (string) self::settings()['reply_to'];
		return is_email( $r ) ? $r : self::sender()[1];
	}

	/** Every email leaves from the MAGEN sender; a plugin asking for another address of the same domain keeps it. */
	public static function mail_from( $from ) {
		$mine = self::sender()[1];
		if ( is_email( $from ) && self::domain_of( $from ) === self::domain_of( $mine ) && 0 !== stripos( $from, 'wordpress@' ) ) {
			return $from;
		}
		return $mine;
	}

	public static function mail_name( $name ) {
		$name = self::debrand( trim( (string) $name ) );
		return ( '' === $name || self::NAME === $name ) ? self::sender()[0] : $name;
	}

	public static function debrand( $text ) {
		return preg_replace( '/(?<![\w.\/@-])WordPress(?![\w.\/-])/', self::NAME, (string) $text );
	}

	/** Subject without "WordPress", and Reply-To on every email. */
	public static function mail_args( $args ) {
		$args['subject'] = self::debrand( $args['subject'] );
		$headers         = self::header_lines( $args['headers'] );
		$has             = false;
		foreach ( $headers as $h ) {
			if ( 0 === stripos( ltrim( $h ), 'reply-to:' ) ) {
				$has = true;
			}
		}
		if ( ! $has ) {
			$headers[] = 'Reply-To: ' . self::sender()[0] . ' <' . self::reply_to() . '>';
		}
		$args['headers'] = $headers;
		return $args;
	}

	public static function header_lines( $headers ) {
		if ( is_array( $headers ) ) {
			return array_values( array_filter( array_map( 'strval', $headers ) ) );
		}
		return array_values( array_filter( explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) ) ) );
	}

	/* ------------------------------------------------------------------ layout */

	public static function email_html( $inner, $note = '' ) {
		// Logo and name always lead to the public website, also from the hidden hub (pedido de muo, 14-dic).
		$home  = method_exists( 'Magen_Brand', 'site_url' ) ? Magen_Brand::site_url() : 'https://magenfold.com/';
		$host  = preg_replace( '/^www\./', '', (string) wp_parse_url( $home, PHP_URL_HOST ) );
		$foot  = 'Este correo es automático. Por privacidad no incluye resultados ni archivos.';
		$foot  = class_exists( 'Magen_Portal_I18n' ) ? Magen_Portal_I18n::t( $foot ) : $foot;
		$addr  = self::reply_to();
		$inner = str_replace( 'background:#0b3a75;color:#fff;padding:10px 18px;border-radius:8px;', 'background:#2A6698;background-image:linear-gradient(90deg,#2A6698,#3CA297);color:#ffffff;padding:13px 26px;border-radius:10px;font-weight:bold;', $inner );
		return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="x-apple-disable-message-reformatting"></head><body style="margin:0;padding:0;background:#eef3f8" data-magen-mail="1">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef3f8;padding:28px 12px"><tr><td align="center">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;background:#ffffff;border-radius:16px;overflow:hidden">'
			. '<tr><td style="height:5px;background:#2A6698;background-image:linear-gradient(90deg,#2A6698,#3CA297);font-size:0;line-height:0">&nbsp;</td></tr>'
			. '<tr><td align="center" style="padding:26px 24px 6px"><a href="' . esc_url( $home ) . '"><img src="' . esc_url( MAGEN_MAIL_URL . 'assets/magen-fold-logo-email.png' ) . '" width="110" alt="Magen Fold" style="display:block;border:0;width:110px;height:auto"></a></td></tr>'
			. '<tr><td style="padding:12px 34px 26px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1c2533">' . $inner
			. ( $note ? '<p style="color:#5b6575;font-size:13px">' . esc_html( $note ) . '</p>' : '' ) . '</td></tr>'
			. '<tr><td style="padding:16px 34px 22px;background:#f6f9fc;border-top:1px solid #e3eaf2;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.5;color:#8a93a3;text-align:center">'
			. esc_html( $foot ) . '<br><a href="' . esc_url( $home ) . '" style="color:#2A6698;text-decoration:none;font-weight:bold">' . esc_html( self::NAME ) . '</a> · ' . esc_html( $host ) . ' · <a href="mailto:' . esc_attr( $addr ) . '" style="color:#8a93a3">' . esc_html( $addr ) . '</a>'
			. '</td></tr></table></td></tr></table></body></html>';
	}

	public static function text_to_html( $text ) {
		$text = str_replace( "\r\n", "\n", trim( self::debrand( $text ) ) );
		$out  = '';
		foreach ( preg_split( '/\n{2,}/', $text ) as $p ) {
			$p    = esc_html( $p );
			$p    = preg_replace( '#&lt;(https?://[^\s&]+)&gt;#', '$1', $p );
			$p    = preg_replace_callback( '#https?://[^\s<]+#', function ( $m ) {
				$url = html_entity_decode( $m[0] );
				return '<a href="' . esc_url( $url ) . '" style="color:#2A6698;word-break:break-all">' . esc_html( $url ) . '</a>';
			}, $p );
			$out .= '<p style="margin:0 0 14px">' . nl2br( $p ) . '</p>';
		}
		return $out;
	}

	public static function html_to_text( $html ) {
		$html = preg_replace( '#<(head|style|script)\b.*?</\1>#is', '', $html );
		$html = preg_replace( '#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', '$2 ($1)', $html );
		$html = preg_replace( '#<(br|/p|/tr|/h[1-6]|/li)[^>]*>#i', "\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( "/[ \t]+\n/", "\n", $text );
		return trim( preg_replace( "/\n{3,}/", "\n\n", $text ) );
	}

	/** Any body → [branded html, plain text]. Already branded bodies are kept. */
	public static function build( $body, $is_html ) {
		$body = (string) $body;
		if ( false !== strpos( $body, 'data-magen-mail' ) ) {
			return array( $body, self::html_to_text( $body ) );
		}
		if ( $is_html || preg_match( '/<(p|div|table|br|a|strong|html)\b/i', $body ) ) {
			$inner = preg_replace( '#^.*?<body[^>]*>|</body>.*$#is', '', $body );
			$html  = self::email_html( self::debrand( $inner ) );
			return array( $html, self::html_to_text( $html ) );
		}
		return array( self::email_html( self::text_to_html( $body ) ), self::debrand( $body ) );
	}

	/* --------------------------------------------------------- php / smtp path */

	public static function smtp( $m ) {
		$s = self::settings();
		if ( 'smtp' !== $s['method'] || '' === $s['host'] ) {
			return;
		}
		$m->isSMTP();
		$m->Host        = $s['host'];
		$m->Port        = (int) $s['port'];
		$m->SMTPSecure  = in_array( $s['secure'], array( 'ssl', 'tls' ), true ) ? $s['secure'] : '';
		$m->SMTPAutoTLS = 'none' !== $s['secure'];
		$m->SMTPAuth    = '' !== $s['user'];
		$m->Username    = $s['user'];
		$m->Password    = self::open( $s['pass'] );
		$m->Timeout     = 15;
	}

	/** Branded HTML + text version, envelope sender = From (SPF alignment, no "via server"), no X-Mailer. */
	public static function finish_mail( $m ) {
		$addr        = is_email( $m->From ) ? $m->From : self::sender()[1];
		$m->Sender   = $addr;
		$m->XMailer  = ' ';
		$m->Hostname = self::domain_of( $addr );
		$m->FromName = self::mail_name( $m->FromName );
		list( $html, $text ) = self::build( $m->Body, 'text/html' === $m->ContentType );
		$m->isHTML( true );
		$m->CharSet = 'UTF-8';
		$m->Body    = $html;
		$m->AltBody = $text;
		Magen_Mail_DKIM::sign( $m, $addr );
	}
}
