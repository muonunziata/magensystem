<?php
/**
 * Client emails on every status change.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Portal_Mail {

	/** Sent in the language the client uses on the portal. */
	public static function status_changed( $r ) {
		$user = get_userdata( (int) $r['user_id'] );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return;
		}
		Magen_Portal_I18n::with_lang( Magen_Portal_I18n::user_lang( $user->ID ), function () use ( $r, $user ) {
			self::compose( $r, $user );
		} );
	}

	private static function compose( $r, $user ) {
		$t    = array( 'Magen_Portal_I18n', 't' );
		$name = $user->first_name ? $user->first_name : $user->display_name;
		$link = Magen_Portal::portal_url( array( 'solicitud' => $r['id'] ) );
		$code = $r['code'];
		$b    = '<strong>' . esc_html( $code ) . '</strong>';
		$st   = '<strong>' . esc_html( $t( $r['study_label'] ) ) . '</strong>';
		switch ( $r['status'] ) {
			case 'pago_verificacion':
				if ( ! empty( $r['payments'] ) ) {
					$subject = sprintf( $t( 'Recibimos tu nuevo comprobante de la solicitud %s' ), $code );
					$body    = '<p>' . sprintf( $t( 'Recibimos tu nuevo comprobante de pago de la solicitud %s. Lo verificaremos de inmediato y te avisaremos.' ), $b ) . '</p>';
					break;
				}
				$subject = sprintf( $t( 'Recibimos tu solicitud %s' ), $code );
				$body    = '<p>' . sprintf( $t( 'Recibimos tu solicitud %s.' ), $b ) . '</p><p>' . esc_html( $t( 'Estamos verificando tu pago. Te escribiremos en cuanto lo confirmemos.' ) ) . '</p>';
				break;
			case 'pago_rechazado':
				$subject = sprintf( $t( 'Tu pago de la solicitud %s necesita revisión' ), $code );
				$body    = '<p>' . esc_html( $t( 'No pudimos confirmar tu pago todavía. Revisa los datos del comprobante o sube uno nuevo y lo verificaremos de inmediato.' ) ) . '</p>';
				if ( ! empty( $r['reason'] ) ) {
					$body .= '<p><strong>' . esc_html( $t( 'Detalle:' ) ) . '</strong> ' . esc_html( $r['reason'] ) . '</p>';
				}
				$body .= '<p>' . esc_html( $t( 'Tus archivos del estudio ya están con nosotros: no hace falta volver a subirlos.' ) ) . '</p>';
				break;
			case 'en_analisis':
				$subject = sprintf( $t( 'Pago confirmado: tu solicitud %s está en análisis' ), $code );
				$body    = '<p>' . sprintf( $t( 'Confirmamos tu pago. Tu solicitud %s ya está en análisis.' ), $b ) . '</p><p>' . esc_html( $t( 'Te avisaremos cuando el informe esté listo.' ) ) . '</p>';
				break;
			case 'listo':
				$subject = sprintf( $t( 'Tu informe %s está listo' ), $code );
				$body    = '<p>' . esc_html( $t( 'Tu informe ya está disponible en tu perfil.' ) ) . '</p><p>' . esc_html( $t( 'Por seguridad, el archivo se descarga solo desde tu cuenta.' ) ) . '</p>';
				break;
			default:
				$subject = sprintf( $t( 'Novedades de tu solicitud %s' ), $code );
				$body    = '<p>' . sprintf( $t( 'Tu solicitud cambió a: %s.' ), '<strong>' . esc_html( $t( Magen_Portal::status_label( $r['status'] ) ) ) . '</strong>' ) . '</p>';
		}
		unset( $st );
		$html = self::wrap( '<p>' . sprintf( esc_html( $t( 'Hola %s,' ) ), esc_html( $name ) ) . '</p>' . $body . '<p><a href="' . esc_url( $link ) . '" style="display:inline-block;background:#0b3a75;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">' . esc_html( $t( 'Ver mi solicitud' ) ) . '</a></p>' );
		$rtl  = Magen_Portal_I18n::is_rtl();
		$html = Magen_Portal_I18n::html( $rtl ? '<div dir="rtl">' . $html . '</div>' : $html );
		self::send( $user->user_email, $subject, $html );
	}

	/** Branded HTML email (table layout and inline styles, for Gmail, Outlook and phones). */
	public static function wrap( $inner ) {
		$t       = array( 'Magen_Portal_I18n', 't' );
		$support = (string) Magen_Portal::setting( 'support_text' );
		$logo    = MAGEN_PORTAL_URL . 'assets/brand/magen-fold-logo-email.png';
		$home    = home_url( '/' );
		$host    = wp_parse_url( $home, PHP_URL_HOST );
		// Buttons inside $inner use the old dark blue: bring them to the brand colour.
		$inner = str_replace( 'background:#0b3a75;color:#fff;padding:10px 18px;border-radius:8px;', 'background:#2A6698;background-image:linear-gradient(90deg,#2A6698,#3CA297);color:#ffffff;padding:13px 26px;border-radius:10px;font-weight:bold;', $inner );
		return '<!doctype html><html><body style="margin:0;padding:0;background:#eef3f8">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef3f8;padding:28px 12px"><tr><td align="center">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 10px 30px rgba(11,37,69,.08)">'
			. '<tr><td style="height:5px;background:#2A6698;background-image:linear-gradient(90deg,#2A6698,#3CA297);font-size:0;line-height:0">&nbsp;</td></tr>'
			. '<tr><td align="center" style="padding:26px 24px 6px"><a href="' . esc_url( $home ) . '"><img src="' . esc_url( $logo ) . '" width="110" alt="Magen Fold" style="display:block;border:0;width:110px;height:auto"></a></td></tr>'
			. '<tr><td style="padding:12px 34px 26px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1c2533">' . $inner
			. ( $support ? '<p style="color:#5b6575;font-size:13px">' . esc_html( $support ) . '</p>' : '' ) . '</td></tr>'
			. '<tr><td style="padding:16px 34px 22px;background:#f6f9fc;border-top:1px solid #e3eaf2;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.5;color:#8a93a3;text-align:center">'
			. esc_html( call_user_func( $t, 'Este correo es automático. Por privacidad no incluye resultados ni archivos.' ) ) . '<br>'
			. '<a href="' . esc_url( $home ) . '" style="color:#2A6698;text-decoration:none;font-weight:bold">Magen Fold</a> · ' . esc_html( (string) $host )
			. '</td></tr></table></td></tr></table></body></html>';
	}

	/** Sender: the portal settings, otherwise "Magen Fold" <no-reply@(site domain)>. Never WordPress. */
	public static function sender() {
		$name = trim( wp_specialchars_decode( (string) Magen_Portal::setting( 'mail_from_name' ) ) );
		if ( '' === $name || 'WordPress' === $name ) {
			$name = 'Magen Fold';
		}
		$from = (string) Magen_Portal::setting( 'mail_from' );
		if ( ! is_email( $from ) ) {
			$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			$from = 'no-reply@' . $host;
		}
		return array( $name, $from );
	}

	public static function send( $to, $subject, $html ) {
		list( $name, $from ) = self::sender();
		$headers = array( 'Content-Type: text/html; charset=UTF-8', 'From: ' . $name . ' <' . $from . '>' );
		return wp_mail( $to, $subject, $html, $headers );
	}
}
