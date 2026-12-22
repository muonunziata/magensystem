<?php
/**
 * Two ways of working with MAGEN (muo, 21-dic):
 *
 * - «Suscripción»: the plan gives so many analyses a month and the laboratory analyzes on its own, opening the
 *   analyzers from its profile (mirror).
 * - «Detallado» (the service MAGEN always had, and the more expensive one): the customer sends the file, ticks on a
 *   checklist everything they want in the report, pays that case, and the MAGEN team analyzes it and delivers the
 *   signed report. A detailed case is paid on its own invoice; once paid it goes into the same queue as the plan's
 *   cases (MAGEN Portal → hub), with the checklist written for the team.
 *
 * The modality and the preferred way to pay are chosen in the profile (app → «Modalidad y pago») and kept in the
 * laboratory's meta (modality, pay_pref). The catalog (studies, report options and prices) is edited in
 * wp-admin → MAGEN Cloud → Servicio detallado.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Detailed {

	const OPTION = 'magen_cloud_catalog';

	public static function init() {
		add_action( 'magen_cloud_invoice_paid', array( __CLASS__, 'on_paid' ) );
	}

	public static function modalities() {
		return array(
			'suscripcion' => 'Suscripción',
			'detallado'   => 'Detallado (por caso)',
		);
	}

	/** Modality of a laboratory: «suscripcion» (default) or «detallado». */
	public static function modality( $t ) {
		$m = isset( $t['meta']['modality'] ) ? (string) $t['meta']['modality'] : '';
		return isset( self::modalities()[ $m ] ) ? $m : 'suscripcion';
	}

	/** Preferred way to pay: «gw:<gateway>» or «manual:<method>», or ''. */
	public static function pay_pref( $t ) {
		return isset( $t['meta']['pay_pref'] ) ? (string) $t['meta']['pay_pref'] : '';
	}

	/** Ways to pay that are on right now: id => array( label, hint ). */
	public static function pay_options() {
		$out = array();
		foreach ( Magen_Cloud_Gateway::ready() as $gw ) {
			$out[ 'gw:' . $gw->id() ] = array( 'label' => $gw->label(), 'hint' => $gw->hint() );
		}
		foreach ( (array) Magen_Cloud::setting( 'manual_methods' ) as $m ) {
			if ( ! empty( $m['active'] ) && ! empty( $m['key'] ) ) {
				$out[ 'manual:' . sanitize_key( $m['key'] ) ] = array( 'label' => $m['label'], 'hint' => 'Pago manual: subes el comprobante y lo verificamos.' );
			}
		}
		return $out;
	}

	public static function pay_label( $pref ) {
		$o = self::pay_options();
		return isset( $o[ $pref ] ) ? $o[ $pref ]['label'] : '';
	}

	public static function save_profile( $t, $modality, $pref ) {
		$meta = (array) $t['meta'];
		if ( isset( self::modalities()[ $modality ] ) ) {
			$meta['modality'] = $modality;
		}
		$meta['pay_pref'] = isset( self::pay_options()[ $pref ] ) ? $pref : '';
		Magen_Cloud_Tenants::update( (int) $t['id'], array( 'meta' => $meta ) );
		Magen_Cloud_DB::audit( 'profile_modality', (int) $t['id'], $meta['modality'] . ' · ' . $meta['pay_pref'] );
	}

	/* ---------- catalog ---------- */

	/** Studies (one per case) and report options (checklist). Prices in USD, orientative until muo sets them. */
	public static function defaults() {
		return array(
			'studies' => array(
				'ngs'       => array( 'label' => 'Secuenciación NGS (panel, exoma o genoma)', 'text' => 'Variantes del informe o del VCF del laboratorio, clasificadas y explicadas.', 'price' => 180, 'product' => 'ngs', 'files' => 'Informe en PDF, VCF o FASTQ', 'active' => 1 ),
				'mlpa'      => array( 'label' => 'MLPA / CNV (deleciones y duplicaciones)', 'text' => 'Ganancias y pérdidas por gen y exón, con su significado clínico.', 'price' => 140, 'product' => 'mlpa', 'files' => 'Informe o datos del MLPA en PDF', 'active' => 1 ),
				'cariotipo' => array( 'label' => 'Cariotipo', 'text' => 'De las fotos de las metafases al cariograma ordenado y la fórmula ISCN.', 'price' => 120, 'product' => 'cariotipo', 'files' => 'Fotos de las metafases (JPG, PNG o WebP) o el informe en PDF', 'active' => 1 ),
				'fit'       => array( 'label' => 'MAGEN Fit (obesidad y metabolismo)', 'text' => 'Lectura de los estudios y plan personalizado por factores.', 'price' => 90, 'product' => 'fit', 'files' => 'Estudios de laboratorio en PDF o fotos', 'active' => 1 ),
			),
			'options' => array(
				array( 'key' => 'ngs_acmg', 'group' => 'ngs', 'label' => 'Clasificación de cada variante (ACMG/AMP)', 'price' => 0, 'included' => 1 ),
				array( 'key' => 'ngs_3d', 'group' => 'ngs', 'label' => 'Proteína en 3D de cada variante', 'price' => 0, 'included' => 1 ),
				array( 'key' => 'ngs_farmacos', 'group' => 'ngs', 'label' => 'Fármacos dirigidos con nivel de evidencia y artículo', 'price' => 0, 'included' => 1 ),
				array( 'key' => 'ngs_alternativos', 'group' => 'ngs', 'label' => 'Fármacos alternativos', 'price' => 0, 'included' => 1 ),
				array( 'key' => 'ngs_onco', 'group' => 'ngs', 'label' => 'Gráficos oncológicos (solo si es cáncer)', 'price' => 15, 'included' => 0 ),
				array( 'key' => 'ngs_pgx', 'group' => 'ngs', 'label' => 'Farmacogenómica: cómo responde a los fármacos', 'price' => 35, 'included' => 0 ),
				array( 'key' => 'ngs_ensayos', 'group' => 'ngs', 'label' => 'Ensayos clínicos abiertos que encajan con el caso', 'price' => 30, 'included' => 0 ),
				array( 'key' => 'ngs_familia', 'group' => 'ngs', 'label' => 'Recomendaciones para familiares (estudio en cascada)', 'price' => 25, 'included' => 0 ),
				array( 'key' => 'mlpa_cnv', 'group' => 'mlpa', 'label' => 'Deleciones y duplicaciones por gen y exón', 'price' => 0, 'included' => 1 ),
				array( 'key' => 'mlpa_grafico', 'group' => 'mlpa', 'label' => 'Gráfico de dosis por sonda', 'price' => 0, 'included' => 1 ),
				array( 'key' => 'mlpa_ngs', 'group' => 'mlpa', 'label' => 'Correlación con el NGS del mismo paciente', 'price' => 30, 'included' => 0 ),
				array( 'key' => 'cario_iscn', 'group' => 'cariotipo', 'label' => 'Cariograma ordenado y fórmula ISCN 2024', 'price' => 0, 'included' => 1 ),
				array( 'key' => 'cario_ideograma', 'group' => 'cariotipo', 'label' => 'Ideograma con las alteraciones marcadas', 'price' => 0, 'included' => 1 ),
				array( 'key' => 'cario_qr', 'group' => 'cariotipo', 'label' => 'Código QR de verificación en el informe', 'price' => 0, 'included' => 1 ),
				array( 'key' => 'cario_genes', 'group' => 'cariotipo', 'label' => 'Genes de las bandas afectadas, con enlaces', 'price' => 20, 'included' => 0 ),
				array( 'key' => 'cario_mosaico', 'group' => 'cariotipo', 'label' => 'Estudio de mosaicismo (más metafases)', 'price' => 30, 'included' => 0 ),
				array( 'key' => 'cario_comparar', 'group' => 'cariotipo', 'label' => 'Comparación con un estudio anterior del paciente', 'price' => 25, 'included' => 0 ),
				array( 'key' => 'fit_plan', 'group' => 'fit', 'label' => 'Plan de 30 días: nutrición, ejercicio y apoyo', 'price' => 0, 'included' => 1 ),
				array( 'key' => 'fit_lab', 'group' => 'fit', 'label' => 'Lectura de los análisis de laboratorio', 'price' => 0, 'included' => 1 ),
				array( 'key' => 'fit_seguimiento', 'group' => 'fit', 'label' => 'Seguimiento mensual con el equipo', 'price' => 40, 'included' => 0 ),
				array( 'key' => 'firma', 'group' => 'all', 'label' => 'Revisión y firma de un especialista', 'price' => 0, 'included' => 1 ),
				array( 'key' => 'paciente', 'group' => 'all', 'label' => 'Versión para el paciente, en lenguaje sencillo', 'price' => 20, 'included' => 0 ),
				array( 'key' => 'ingles', 'group' => 'all', 'label' => 'Informe también en inglés', 'price' => 15, 'included' => 0 ),
				array( 'key' => 'reanalisis', 'group' => 'all', 'label' => 'Reanálisis a los 12 meses con la evidencia nueva', 'price' => 40, 'included' => 0 ),
				array( 'key' => 'reunion', 'group' => 'all', 'label' => 'Reunión de 30 minutos con el especialista', 'price' => 60, 'included' => 0 ),
				array( 'key' => 'urgente', 'group' => 'all', 'label' => 'Entrega urgente (48 horas hábiles)', 'price' => 50, 'included' => 0 ),
			),
		);
	}

	public static function catalog() {
		$c = get_option( self::OPTION, array() );
		$d = self::defaults();
		if ( ! is_array( $c ) || empty( $c['studies'] ) ) {
			return $d;
		}
		$c['options'] = isset( $c['options'] ) && is_array( $c['options'] ) ? $c['options'] : array();
		return $c;
	}

	public static function save_catalog( $c ) {
		update_option( self::OPTION, $c, false );
	}

	public static function studies() {
		return array_filter( self::catalog()['studies'], function ( $s ) {
			return ! empty( $s['active'] );
		} );
	}

	/** Options for a study (its own and the common ones), keyed by option key. */
	public static function options_for( $study ) {
		$out = array();
		foreach ( self::catalog()['options'] as $o ) {
			if ( ! empty( $o['key'] ) && in_array( $o['group'], array( $study, 'all' ), true ) ) {
				$out[ $o['key'] ] = $o;
			}
		}
		return $out;
	}

	public static function min_price() {
		$p = wp_list_pluck( self::studies(), 'price' );
		return $p ? min( array_map( 'floatval', $p ) ) : 0;
	}

	/**
	 * Invoice lines and the checklist for the team.
	 *
	 * @return array|WP_Error array( lines, total, checklist[] )
	 */
	public static function quote( $study, $picked ) {
		$studies = self::studies();
		if ( ! isset( $studies[ $study ] ) ) {
			return new WP_Error( 'study', 'Elige el tipo de estudio.' );
		}
		$s     = $studies[ $study ];
		$lines = array( array( 'text' => 'Análisis detallado · ' . $s['label'], 'amount' => round( (float) $s['price'], 2 ) ) );
		$list  = array();
		foreach ( self::options_for( $study ) as $k => $o ) {
			if ( ! empty( $o['included'] ) ) {
				$list[] = $o['label'] . ' (incluido)';
			} elseif ( in_array( $k, (array) $picked, true ) ) {
				$list[] = $o['label'];
				if ( (float) $o['price'] > 0 ) {
					$lines[] = array( 'text' => $o['label'], 'amount' => round( (float) $o['price'], 2 ) );
				}
			}
		}
		return array( 'lines' => $lines, 'total' => array_sum( wp_list_pluck( $lines, 'amount' ) ), 'checklist' => $list );
	}

	/**
	 * New detailed case: files stored, case waiting for payment, its own invoice.
	 *
	 * @return array|WP_Error array( job, invoice )
	 */
	public static function create( $t, $user_id, $study, $picked, $uploads, $notes, $reference ) {
		$q = self::quote( $study, $picked );
		if ( is_wp_error( $q ) ) {
			return $q;
		}
		if ( $q['total'] <= 0 ) {
			return new WP_Error( 'price', 'Este estudio todavía no tiene precio. Escríbenos.' );
		}
		if ( ! class_exists( 'Magen_Portal_Storage' ) ) {
			return new WP_Error( 'portal', 'El servicio no está listo (falta MAGEN Portal).' );
		}
		$uploads = array_values( array_filter( (array) $uploads, function ( $f ) {
			return is_array( $f ) && ! empty( $f['name'] );
		} ) );
		if ( ! $uploads ) {
			return new WP_Error( 'files', 'Sube al menos un archivo del estudio.' );
		}
		$types = array_merge( Magen_Portal_Storage::report_types(), array( 'jpg', 'jpeg', 'png', 'webp' ) );
		$max   = max( 50, (int) Magen_Cloud::setting( 'detailed_file_mb' ) ) * MB_IN_BYTES;
		$uid   = Magen_Cloud::uid( 32 );
		$files = array();
		foreach ( $uploads as $u ) {
			$f = Magen_Portal_Storage::store_upload( $u, $uid, $types, $max );
			if ( is_wp_error( $f ) ) {
				foreach ( $files as $g ) {
					Magen_Portal_Storage::delete_file( $g['path'] );
				}
				return $f;
			}
			$files[] = $f;
		}
		$s   = self::studies()[ $study ];
		$id  = Magen_Cloud_DB::insert( 'jobs', array(
			'uid'       => $uid,
			'tenant_id' => (int) $t['id'],
			'user_id'   => (int) $user_id,
			'source'    => 'detallado',
			'product'   => sanitize_key( $s['product'] ),
			'reference' => substr( sanitize_text_field( $reference ), 0, 120 ),
			'status'    => 'awaiting_payment',
			'priority'  => in_array( 'urgente', (array) $picked, true ) ? 1 : 10, // «Entrega urgente» goes first in the queue.
			'files'     => $files,
			'notes'     => sanitize_textarea_field( $notes ),
			'options'   => array( 'study' => $study, 'study_label' => $s['label'], 'picked' => array_values( array_map( 'sanitize_key', (array) $picked ) ), 'checklist' => $q['checklist'], 'total' => $q['total'] ),
		) );
		$inv = Magen_Cloud_Billing::create_case( $t, $q['lines'], $uid );
		if ( is_wp_error( $inv ) ) {
			return $inv;
		}
		Magen_Cloud_DB::update( 'jobs', $id, array( 'invoice_id' => (int) $inv['id'] ) );
		Magen_Cloud_DB::audit( 'detailed_created', (int) $t['id'], $uid . ' · ' . $study . ' · ' . Magen_Cloud::money( $q['total'] ) );
		return array( 'job' => Magen_Cloud_DB::get( 'jobs', $id ), 'invoice' => $inv );
	}

	/** A paid case invoice puts its case in the queue. */
	public static function on_paid( $inv ) {
		if ( 'case' !== ( $inv['kind'] ?? '' ) ) {
			return;
		}
		$j = Magen_Cloud_DB::get_by( 'jobs', 'invoice_id', (int) $inv['id'] );
		if ( ! $j || 'awaiting_payment' !== $j['status'] ) {
			return;
		}
		Magen_Cloud_DB::update( 'jobs', $j['id'], array( 'status' => 'queued' ) );
		Magen_Cloud_DB::usage_add( (int) $j['tenant_id'], 'detailed' );
		Magen_Cloud_DB::audit( 'detailed_paid', (int) $j['tenant_id'], $j['uid'] . ' · ' . $inv['number'] );
		Magen_Cloud_Jobs::run_tenant( (int) $j['tenant_id'] );
	}

	/** Text for the team: what the customer asked to have in the report. */
	public static function team_note( $j ) {
		$o = (array) ( $j['options'] ?? array() );
		if ( empty( $o['checklist'] ) ) {
			return '';
		}
		return "ANÁLISIS DETALLADO · " . ( $o['study_label'] ?? '' ) . "\nEl cliente pidió en el informe:\n- " . implode( "\n- ", (array) $o['checklist'] );
	}
}
