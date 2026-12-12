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

	public static function wrap( $inner ) {
		$site    = esc_html( get_bloginfo( 'name' ) );
		$support = (string) Magen_Portal::setting( 'support_text' );
		return '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#1c2533;line-height:1.5">'
			. '<div style="border-bottom:3px solid #14a37f;padding:12px 0;margin-bottom:16px;font-weight:bold;color:#0b3a75;font-size:18px">' . $site . '</div>'
			. $inner
			. ( $support ? '<p style="color:#5b6575;font-size:13px">' . esc_html( $support ) . '</p>' : '' )
			. '<p style="color:#8a93a3;font-size:12px">Este correo es automático. Por privacidad no incluye resultados ni archivos.</p></div>';
	}

	public static function send( $to, $subject, $html ) {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$from    = (string) Magen_Portal::setting( 'mail_from' );
		if ( is_email( $from ) ) {
			$headers[] = 'From: ' . wp_specialchars_decode( (string) Magen_Portal::setting( 'mail_from_name' ) ) . ' <' . $from . '>';
		}
		return wp_mail( $to, $subject, $html, $headers );
	}
}
