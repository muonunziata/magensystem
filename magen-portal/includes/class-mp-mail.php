<?php
/**
 * Client emails on every status change.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Portal_Mail {

	public static function status_changed( $r ) {
		$user = get_userdata( (int) $r['user_id'] );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return;
		}
		$name = $user->first_name ? $user->first_name : $user->display_name;
		$link = Magen_Portal::portal_url( array( 'solicitud' => $r['id'] ) );
		$code = $r['code'];
		switch ( $r['status'] ) {
			case 'pago_verificacion':
				if ( ! empty( $r['payments'] ) ) {
					$subject = sprintf( 'Recibimos tu nuevo comprobante de la solicitud %s', $code );
					$body    = '<p>Recibimos tu nuevo comprobante de pago de la solicitud <strong>' . esc_html( $code ) . '</strong>. Lo verificaremos de inmediato y te avisaremos.</p>';
					break;
				}
				$subject = sprintf( 'Recibimos tu solicitud %s', $code );
				$body    = '<p>Recibimos tu solicitud <strong>' . esc_html( $code ) . '</strong> (' . esc_html( $r['study_label'] ) . ').</p><p>Estamos verificando tu pago. Te escribiremos en cuanto lo confirmemos.</p>';
				break;
			case 'pago_rechazado':
				$subject = sprintf( 'Tu pago de la solicitud %s necesita revisión', $code );
				$body    = '<p>No pudimos confirmar tu pago todavía. Revisa los datos del comprobante o sube uno nuevo y lo verificaremos de inmediato.</p>';
				if ( ! empty( $r['reason'] ) ) {
					$body .= '<p><strong>Detalle:</strong> ' . esc_html( $r['reason'] ) . '</p>';
				}
				$body .= '<p>Tus archivos del estudio ya están con nosotros: no hace falta volver a subirlos.</p>';
				break;
			case 'en_analisis':
				$subject = sprintf( 'Pago confirmado: tu solicitud %s está en análisis', $code );
				$body    = '<p>Confirmamos tu pago. Tu estudio <strong>' . esc_html( $r['study_label'] ) . '</strong> ya está en análisis.</p><p>Te avisaremos cuando el informe esté listo.</p>';
				break;
			case 'listo':
				$subject = sprintf( 'Tu informe %s está listo', $code );
				$body    = '<p>Tu informe ya está disponible en tu perfil.</p><p>Por seguridad, el archivo se descarga solo desde tu cuenta.</p>';
				break;
			default:
				$subject = sprintf( 'Novedades de tu solicitud %s', $code );
				$body    = '<p>Tu solicitud cambió a: <strong>' . esc_html( Magen_Portal::status_label( $r['status'] ) ) . '</strong>.</p>';
		}
		$html = self::wrap( '<p>Hola ' . esc_html( $name ) . ',</p>' . $body . '<p><a href="' . esc_url( $link ) . '" style="display:inline-block;background:#0b3a75;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Ver mi solicitud</a></p>' );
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
