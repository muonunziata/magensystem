<?php
/**
 * Bridge with MAGEN Portal and MAGEN Admin (same site): the enrollment is a portal request of study «magen_fit»,
 * its payment is reconciled in MAGEN Admin like any other, and once approved the case goes to the MAGEN Fit hub
 * instead of the NGS hub.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Bridge {

	const STUDY = 'magen_fit';

	public static function init() {
		add_filter( 'magen_portal_forward_to_hub', function ( $go, $r ) {
			return self::STUDY === ( $r['study'] ?? '' ) ? false : $go;
		}, 10, 2 );
		add_filter( 'magen_portal_request_link', function ( $link, $r ) {
			if ( self::STUDY === ( $r['study'] ?? '' ) && in_array( $r['status'], array( 'en_analisis', 'listo' ), true ) ) {
				return array( Magen_Fit::url(), 'Abrir MAGEN Fit', true );
			}
			return $link;
		}, 10, 2 );
		add_action( 'magen_portal_payment_approved', array( __CLASS__, 'approved' ) );
		add_action( 'magen_portal_request_kept', array( __CLASS__, 'kept' ), 10, 2 );
	}

	public static function is_fit( $r ) {
		return self::STUDY === ( $r['study'] ?? '' );
	}

	public static function uid( $user_id ) {
		$uid = (string) get_user_meta( $user_id, 'magen_fit_uid', true );
		if ( '' === $uid ) {
			$uid = strtolower( wp_generate_password( 32, false, false ) );
			update_user_meta( $user_id, 'magen_fit_uid', $uid );
		}
		return $uid;
	}

	/** Enrollment form submitted from «Mi MAGEN Fit». Returns array of errors (empty on success). */
	public static function enroll( $user_id ) {
		if ( ! Magen_Fit::portal_ready() ) {
			return array( 'El portal de clientes no está activo en este sitio.' );
		}
		if ( class_exists( 'Magen_Portal_Accounts' ) && Magen_Portal_Accounts::is_pending( $user_id ) ) {
			return array( 'Tu cuenta está en revisión. Te escribiremos en cuanto la aprobemos.' );
		}
		if ( class_exists( 'Magen_Portal_Legal' ) && Magen_Portal_Legal::pending( $user_id ) ) {
			return array( 'Antes de inscribirte acepta la versión actual de los documentos legales en tu portal.' );
		}
		if ( empty( $_POST['authorize'] ) ) { // phpcs:ignore
			return array( 'Confirma que los datos del pago son correctos y que aceptas la política de pagos.' );
		}
		$req = strtolower( wp_generate_password( 32, false, false ) );
		list( $payment, $errors ) = Magen_Portal_Front::take_payment( $req );
		if ( ! $payment ) {
			return $errors ? $errors : array( 'Revisa los datos del pago.' );
		}
		$s  = Magen_Fit::settings();
		$id = Magen_Portal_DB::insert( array(
			'uid'         => $req,
			'user_id'     => $user_id,
			'study'       => self::STUDY,
			'study_label' => $s['study_label'],
			'price'       => trim( $s['price'] . ' ' . $s['currency'] ),
			'status'      => 'pago_verificacion',
			'files'       => array(),
			'notes'       => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '', // phpcs:ignore
			'payment'     => $payment,
			'payments'    => array(),
			'history'     => array( array( 'status' => 'pago_verificacion', 'at' => time(), 'note' => 'MAGEN Fit' ) ),
		) );
		if ( ! $id ) {
			return array( 'No se pudo guardar la inscripción. Inténtalo de nuevo.' );
		}
		$code = sprintf( 'FIT-%s-%05d', gmdate( 'Y' ), $id );
		Magen_Portal_DB::update( $id, array( 'code' => $code ) );
		self::uid( $user_id );
		Magen_Fit_Store::patch( $user_id, array( 'status' => 'pago', 'code' => $code, 'request_id' => $id, 'enrolled' => time() ) );
		$r = Magen_Portal_DB::get( $id );
		Magen_Portal_DB::audit( 'request_created', $id, 'Inscripción MAGEN Fit' );
		Magen_Portal_API::submit( $r, 'created' );
		Magen_Portal_Mail::status_changed( $r );
		return array();
	}

	/** MAGEN Admin approved the payment: open the case in the MAGEN Fit hub. */
	public static function approved( $r ) {
		if ( ! self::is_fit( $r ) ) {
			return;
		}
		$user = (int) $r['user_id'];
		self::uid( $user );
		Magen_Fit_Store::patch( $user, array( 'status' => 'evaluacion', 'code' => $r['code'], 'request_id' => (int) $r['id'] ) );
		Magen_Fit_API::enroll( $user, array( 'paid' => 1, 'request' => array( 'code' => $r['code'], 'price' => $r['price'], 'notes' => $r['notes'], 'method' => $r['payment']['method_label'] ?? '', 'reference' => $r['payment']['reference'] ?? '' ) ) );
	}

	/** Without MAGEN Admin the case goes to the Fit hub right away, with the payment still to be checked there. */
	public static function kept( $r, $type ) {
		if ( ! self::is_fit( $r ) || Magen_Portal::admin_mode() ) {
			return;
		}
		Magen_Fit_API::enroll( (int) $r['user_id'], array( 'paid' => 0, 'request' => array( 'code' => $r['code'], 'price' => $r['price'], 'notes' => $r['notes'], 'method' => $r['payment']['method_label'] ?? '', 'reference' => $r['payment']['reference'] ?? '' ) ) );
	}

	/** First plan published: the portal request is ready (without the generic «informe listo» email). */
	public static function plan_ready( $user_id, $rec ) {
		if ( ! empty( $rec['request_id'] ) && class_exists( 'Magen_Portal_DB' ) ) {
			$r = Magen_Portal_DB::get( (int) $rec['request_id'] );
			if ( $r && 'listo' !== $r['status'] ) {
				Magen_Portal_DB::set_status( $r['id'], 'listo', 'Plan MAGEN Fit publicado' );
			}
		}
		$u = get_userdata( $user_id );
		if ( $u && is_email( $u->user_email ) ) {
			$name = $u->first_name ? $u->first_name : $u->display_name;
			$html = '<p>Hola ' . esc_html( $name ) . ',</p><p>Tu equipo de MAGEN Fit validó tu <strong>plan del mes</strong>: nutrición, rutina, programa de mente y tus primeros retos ya te esperan en tu perfil.</p><p><a href="' . esc_url( Magen_Fit::url() ) . '" style="display:inline-block;background:#3ca297;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Abrir Mi MAGEN Fit</a></p>';
			$html = class_exists( 'Magen_Brand' ) && method_exists( 'Magen_Brand', 'email_html' ) ? Magen_Brand::email_html( $html, '' ) : $html;
			wp_mail( $u->user_email, 'Tu plan MAGEN Fit está listo', $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
		}
	}
}
