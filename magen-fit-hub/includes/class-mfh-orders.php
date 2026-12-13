<?php
/**
 * Printable test orders: non-genetic lab order and genetic study order. Blank, or filled with a patient's data,
 * with the tests the MAGEN Fit methodology needs (the Informe FIT laboratory list) and why each one is asked.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Hub_Orders {

	private static function e( $s ) {
		return esc_html( (string) $s );
	}

	/** Lab groups: [title, [schema keys or [label, why, ref]], always?]. */
	private static function lab_groups() {
		return array(
			array( 'Metabolismo de la glucosa', array( 'glucosa', 'hba1c', 'insulina' ) ),
			array( 'Perfil lipídico', array( 'tg', 'hdl', 'ldl', array( 'Colesterol total', 'Con HDL y LDL completa el riesgo cardiovascular.', '< 200' ) ) ),
			array( 'Hígado', array( 'alt', 'ast', 'ggt' ) ),
			array( 'Hematología', array( array( 'Hematología completa (con plaquetas)', 'Las plaquetas entran en el FIB-4; descarta anemia antes de la dieta.', '' ), 'ferritina' ) ),
			array( 'Riñón y metabolismo', array( 'creatinina', 'acido_urico', 'albuminuria' ) ),
			array( 'Tiroides', array( 'tsh', 't4l' ) ),
			array( 'Vitaminas e inflamación', array( 'vitd', 'b12', 'pcr' ) ),
		);
	}

	private static function row( $k, $checked = true ) {
		if ( is_array( $k ) ) {
			list( $label, $why, $ref ) = $k;
			$unit = '';
		} else {
			$f     = Magen_Fit_Schema::fields()[ $k ];
			$label = $f[1];
			$why   = $f[4];
			$ref   = $f[5];
			$unit  = is_array( $f[3] ) ? '' : $f[3];
		}
		return '<tr><td class="ck">' . ( $checked ? '&#9746;' : '&#9744;' ) . '</td><td><b>' . self::e( $label ) . '</b>' . ( $unit ? ' <span class="muted">(' . self::e( $unit ) . ')</span>' : '' ) . '</td><td class="small">' . self::e( $ref ) . '</td><td class="why">' . self::e( $why ) . '</td></tr>';
	}

	private static function cover( $title, $sub, $meta ) {
		$m = '';
		foreach ( $meta as $x ) {
			$m .= '<span>' . self::e( $x ) . '</span>';
		}
		return '<div class="cover ord"><div class="brand"><img src="{LOGO}" alt=""><span>MAGEN <b>FIT</b></span></div><h1>' . self::e( $title ) . '</h1><p>' . self::e( $sub ) . '</p><div class="meta">' . $m . '</div></div>';
	}

	/** Patient block: filled or with lines to write on. */
	private static function patient_block( $pt ) {
		$p   = $pt ? (array) $pt['profile'] : array();
		$i   = $pt ? Magen_Fit_Engine::indicators( $p ) : array();
		$val = function ( $v ) {
			return '' !== (string) $v && null !== $v ? '<b>' . self::e( $v ) . '</b>' : '<span class="blank"></span>';
		};
		$cells = array(
			array( 'Paciente', $pt ? $pt['name'] : '' ),
			array( 'Código', $pt ? $pt['code'] : '' ),
			array( 'Sexo', $pt && ! empty( $p['sexo'] ) ? Magen_Fit_Schema::display( 'sexo', $p['sexo'] ) : '' ),
			array( 'Fecha de nacimiento', $pt && ! empty( $p['nacimiento'] ) ? Magen_Fit_UI::date( $p['nacimiento'] ) . ( null !== ( $i['edad'] ?? null ) ? ' (' . (int) $i['edad'] . ' años)' : '' ) : '' ),
			array( 'Peso / talla', $pt && ! empty( $p['peso'] ) && ! empty( $p['talla'] ) ? Magen_Fit_UI::num( $p['peso'] ) . ' kg · ' . Magen_Fit_UI::num( $p['talla'], 0 ) . ' cm' : '' ),
			array( 'IMC', $pt && isset( $i['imc'] ) ? Magen_Fit_UI::num( $i['imc'] ) . ' · ' . $i['clase'] : '' ),
			array( 'Documento de identidad', '' ),
			array( 'Fecha de la orden', $pt ? Magen_Fit_UI::date( wp_date( 'Y-m-d' ) ) : '' ),
		);
		$o = '<table class="pat">';
		foreach ( array_chunk( $cells, 2 ) as $pair ) {
			$o .= '<tr>';
			foreach ( $pair as $c ) {
				$o .= '<th>' . self::e( $c[0] ) . '</th><td>' . $val( $c[1] ) . '</td>';
			}
			$o .= '</tr>';
		}
		return $o . '</table>';
	}

	private static function physician( $pt ) {
		$name = '';
		if ( $pt ) {
			$plan = Magen_Fit_Hub_DB::current_plan( $pt['id'] );
			$name = $plan['signs']['medicina']['name'] ?? '';
		}
		return '<div class="firm"><div><span class="blank">' . self::e( $name ) . '</span><small>Médico que solicita (nombre)</small></div><div><span class="blank"></span><small>Colegio / matrícula</small></div><div><span class="blank"></span><small>Firma y sello</small></div></div>';
	}

	private static function css() {
		return '<style>.cover.ord{padding:18px 24px;margin-bottom:12px}.cover.ord h1{font-size:19pt;margin-top:12px}
.pat{margin:4px 0 12px}.pat th{width:17%;background:#f3f6fa;font-weight:600;color:#13315c}.pat td{width:33%}
td.ck{width:22px;text-align:center;font-size:11pt;color:#0b2545}.lab{font-size:8.6pt}.lab td,.lab th{padding:3px 6px}.lab td.grp{background:#e6f4f1;font-weight:700;color:#0b2545}.lab td.grp.sus{background:#fdf8ec}.page>h2{margin-top:12px}.pat td,.pat th{padding:4px 7px}.genes{break-inside:avoid}.lab th:nth-child(3){width:15%}.lab td.why{color:#4a5b70;font-size:8.6pt}
.firm{display:grid;grid-template-columns:1.4fr 1fr 1fr;gap:16px;margin-top:16px;break-inside:avoid}.firm .blank{display:block;min-height:26px;border-bottom:1px solid #9fb0c3;font-weight:700;padding-top:8px}.firm small{display:block;color:#66768a;font-size:8.4pt;margin-top:3px}
.genes{display:grid;grid-template-columns:repeat(3,1fr);gap:4px 12px;margin:6px 0 10px;font-size:9.2pt}.genes span:before{content:"\2612  ";color:#0b2545}
.cks{list-style:none;padding:0;margin:4px 0 8px}.cks li{margin:3px 0}.cks li:before{content:"\2610  ";font-size:11pt;color:#0b2545}.cks li.on:before{content:"\2612  "}
.reqg{display:grid;grid-template-columns:repeat(3,1fr);gap:2px 18px}.send .cover.ord{padding:14px 20px;margin-bottom:8px}.send .cover.ord h1{font-size:17pt;margin-top:8px}.send .cover .meta{margin-top:8px}.send h2{margin:10px 0 6px}.send .genes{grid-template-columns:repeat(6,1fr)}.send .firm{margin-top:12px}.send table{margin:6px 0}.reqg h3{margin:8px 0 2px}.req{font-size:9.6pt;margin:2px 0 4px}.req li{margin:2px 0}.cons{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:10px}.cons .blank{display:block;min-height:24px;border-bottom:1px solid #9fb0c3}.cons small{display:block;color:#66768a;font-size:8.4pt;margin-top:3px}</style>';
	}

	/* ---------- non-genetic laboratory ---------- */

	public static function lab( $pt = null ) {
		$p     = $pt ? (array) $pt['profile'] : array();
		$early = isset( $p['edad_inicio'] ) && '' !== $p['edad_inicio'] && (float) $p['edad_inicio'] < 5;
		$hyper = (int) ( $p['hiperfagia'] ?? 0 ) >= 2;
		$o     = self::css() . '<div class="page">' . self::cover( 'Orden de laboratorio', 'Análisis de sangre y orina para el programa MAGEN Fit (control de la obesidad)', array( 'Laboratorio no genético', $pt ? 'Paciente ' . $pt['code'] : 'Orden en blanco' ) );
		$o    .= '<h2>Paciente</h2>' . self::patient_block( $pt );
		$o    .= '<h2>Pruebas solicitadas <small>marcadas con una X</small></h2><table class="lab"><tr><th></th><th>Prueba</th><th>Referencia</th><th>Para qué la usa el plan</th></tr>';
		foreach ( self::lab_groups() as $g ) {
			$o .= '<tr><td colspan="4" class="grp">' . self::e( $g[0] ) . '</td></tr>';
			foreach ( $g[1] as $k ) {
				$o .= self::row( $k );
			}
		}
		$o .= '<tr><td colspan="4" class="grp sus">Solo si hay sospecha clínica (el médico marca)</td></tr>';
		$o .= self::row( 'cortisol', false );
		$o .= self::row( 'leptina', $early || $hyper );
		$o .= self::row( array( 'Prolactina', 'Si hay alteraciones menstruales, galactorrea o uso de antipsicóticos.', '' ), false );
		$o .= self::row( array( 'Testosterona total (hombres) / perfil hormonal (mujeres con SOP)', 'Hipogonadismo y ovario poliquístico se asocian a resistencia a la insulina.', '' ), ! empty( $p['sop'] ) );
		$o .= '</table>';
		$o .= '<h2>Preparación del paciente</h2><ul><li>Ayuno de 10 a 12 horas (puede tomar agua). Extracción entre las 7:00 y las 9:00.</li><li>Sin alcohol 48 horas antes y sin ejercicio intenso 24 horas antes.</li><li>Orina: primera orina de la mañana, para el cociente albúmina/creatinina.</li><li>Si se marca el cortisol: tomar 1 mg de dexametasona a las 23:00 la noche anterior y hacer la extracción a las 8:00.</li><li>Llevar la lista de medicamentos que toma; no suspender ninguno sin indicación médica.</li></ul>';
		$o .= '<div class="box mint small"><b>Diagnóstico de referencia:</b> obesidad (CIE-10 E66.9 / CIE-11 5B81). Evaluación metabólica inicial y control mensual del programa MAGEN Fit. Los resultados se cargan en el Informe FIT; el equipo los revisa y los usa para el plan del mes.</div>';
		$o .= self::physician( $pt );
		$o .= '<div class="foot">' . self::e( Magen_Fit_Core::text( 'clinic' ) ) . ' · Orden válida con la firma del médico. Control: glucosa, HbA1c, perfil lipídico y hepático a los 3 meses; vitamina D a los 3 meses.</div></div>';
		return $o;
	}

	/* ---------- genetic study ---------- */

	public static function genetic( $pt = null ) {
		$p     = $pt ? (array) $pt['profile'] : array();
		$i     = $pt ? Magen_Fit_Engine::indicators( $p ) : array();
		$early = isset( $p['edad_inicio'] ) && '' !== $p['edad_inicio'] && (float) $p['edad_inicio'] < 5;
		$hyper = (int) ( $p['hiperfagia'] ?? 0 ) >= 2;
		$bmi40 = isset( $i['imc'] ) && $i['imc'] >= 40;
		$fam   = $pt && preg_match( '/consangu|obesidad grave|monog/i', (string) ( $p['familia'] ?? '' ) );
		$hyp   = ! empty( $p['gen_hipotalamica'] );
		$genes = Magen_Fit_Schema::genes();
		unset( $genes[''], $genes['OTRO'] );
		$gl = '';
		foreach ( $genes as $g ) {
			$gl .= '<span>' . self::e( $g ) . '</span>';
		}
		foreach ( array( 'CPE', 'DYRK1B', 'MAGEL2 (síndrome de Schaaf-Yang)', 'NR0B2', 'PPARG', 'SEMA3A–G / PLXNA1–4' ) as $g ) {
			$gl .= '<span>' . self::e( $g ) . '</span>';
		}
		$ck = function ( $on, $txt ) {
			return '<li' . ( $on ? ' class="on"' : '' ) . '>' . self::e( $txt ) . '</li>';
		};
		$o  = self::css() . '<div class="page">' . self::cover( 'Orden de estudio genético', 'Panel de obesidad monogénica y sindrómica para el programa MAGEN Fit', array( 'Laboratorio genético', $pt ? 'Paciente ' . $pt['code'] : 'Orden en blanco' ) );
		$o .= '<h2>Paciente</h2>' . self::patient_block( $pt );
		$o .= '<h2>Motivo de la solicitud <small>marque los que aplican</small></h2><ul class="cks">'
			. $ck( $early, 'Obesidad de inicio temprano (antes de los 5 años).' )
			. $ck( $hyper, 'Hiperfagia: hambre intensa e insaciable, búsqueda de comida.' )
			. $ck( $bmi40, 'Obesidad grave (IMC ≥ 40 en adultos o > 3 DE en niños).' )
			. $ck( $fam, 'Consanguinidad o familiares con obesidad grave de inicio temprano.' )
			. $ck( false, 'Rasgos de síndrome: retraso del desarrollo, retinopatía, polidactilia, hipogonadismo o alteraciones endocrinas.' )
			. $ck( $hyp, 'Obesidad hipotalámica (tumor, cirugía o radioterapia de la región hipotalámica).' )
			. $ck( false, 'Mala respuesta a tratamientos previos bien hechos.' ) . '</ul>';
		$o .= '<h2>Estudio solicitado</h2><ul class="cks">'
			. $ck( true, 'Panel NGS de obesidad monogénica y sindrómica (secuenciación de exones y uniones intrón-exón) con análisis de número de copias (CNV), incluida la región 16p11.2 (SH2B1).' )
			. $ck( $hyper && $early, 'MS-MLPA / metilación 15q11-q13 (síndrome de Prader-Willi), si hay hipotonía neonatal, hiperfagia o talla baja.' )
			. $ck( false, 'Microarray cromosómico (CMA), si hay discapacidad intelectual o rasgos dismórficos.' )
			. $ck( false, 'Estudio de familiares (segregación) de una variante ya conocida: gen _____________ variante _____________' ) . '</ul>';
		$o .= '<h3>Genes mínimos del panel</h3><div class="genes">' . $gl . '</div>';
		$o .= '<h2>Muestra e informe</h2><table><tr><th style="width:24%">Muestra</th><td>Sangre periférica en tubo EDTA (lila), 3 a 5 mL, a temperatura ambiente hasta 72 h; o saliva / hisopado bucal en el kit del laboratorio. No requiere ayuno.</td></tr>'
			. '<tr><th>El informe debe traer</th><td>Gen, variante en nomenclatura HGVS (c. y p.), cigosidad, clasificación ACMG/AMP (patogénica, probablemente patogénica o VUS), método, cobertura y genes sin cobertura suficiente. Variantes comunes de riesgo (FTO, MC4R rs17782313) como dato aparte.</td></tr>'
			. '<tr><th>Por qué lo pedimos</th><td>Una variante patogénica en la vía leptina-melanocortina cambia el tratamiento: setmelanotida para POMC, PCSK1 y LEPR con dos copias afectadas y para Bardet-Biedl; metreleptina para el déficit de leptina; y los portadores de MC4R responden a los agonistas de GLP-1. El resultado lo interpreta el médico con asesoramiento genético.</td></tr></table>';
		$o .= '<div class="box keep"><b>Consentimiento informado</b><p class="small">Declaro que me explicaron el propósito del estudio genético, sus posibles resultados (positivo, negativo o de significado incierto), que puede tener información relevante para mis familiares y que mis datos se tratan de forma confidencial según la política de privacidad de Magen Fold.</p><div class="cons"><div><span class="blank"></span><small>Firma del paciente o representante</small></div><div><span class="blank"></span><small>Fecha</small></div></div></div>';
		$o .= self::physician( $pt );
		$o .= '<div class="foot">' . self::e( Magen_Fit_Core::text( 'clinic' ) ) . ' · Orden válida con la firma del médico. El resultado se carga en la sección Genética del Informe FIT.</div></div>';
		return $o;
	}

	/* ---------- versions sent to the laboratory: only the request, no explanations ---------- */

	private static function req_list( $items ) {
		$o = '';
		foreach ( $items as $x ) {
			$o .= '<li' . ( $x[1] ? ' class="on"' : '' ) . '>' . self::e( $x[0] ) . '</li>';
		}
		return '<ul class="cks req">' . $o . '</ul>';
	}

	private static function label_of( $k ) {
		return is_array( $k ) ? $k[0] : Magen_Fit_Schema::fields()[ $k ][1];
	}

	public static function lab_send( $pt = null ) {
		$p     = $pt ? (array) $pt['profile'] : array();
		$early = isset( $p['edad_inicio'] ) && '' !== $p['edad_inicio'] && (float) $p['edad_inicio'] < 5;
		$hyper = (int) ( $p['hiperfagia'] ?? 0 ) >= 2;
		$o     = self::css() . '<div class="page send">' . self::cover( 'Orden de laboratorio', 'Solicitud de análisis clínicos', array( $pt ? 'Paciente ' . $pt['code'] : 'Orden en blanco' ) );
		$o    .= '<h2>Paciente</h2>' . self::patient_block( $pt );
		$o    .= '<h2>Análisis solicitados</h2><div class="reqg">';
		foreach ( self::lab_groups() as $g ) {
			$items = array();
			foreach ( $g[1] as $k ) {
				$items[] = array( self::label_of( $k ), true );
			}
			$o .= '<div><h3>' . self::e( $g[0] ) . '</h3>' . self::req_list( $items ) . '</div>';
		}
		$o .= '<div><h3>Adicionales</h3>' . self::req_list( array(
			array( 'Cortisol tras 1 mg de dexametasona', false ),
			array( 'Leptina', $early || $hyper ),
			array( 'Prolactina', false ),
			array( 'Testosterona total / perfil hormonal', ! empty( $p['sop'] ) ),
		) ) . '</div></div>';
		$o .= '<table class="small"><tr><th style="width:22%">Diagnóstico</th><td>Obesidad (CIE-10 E66.9)</td></tr><tr><th>Muestra</th><td>Sangre en ayunas de 10 a 12 horas; primera orina de la mañana.</td></tr></table>';
		$o .= self::physician( $pt ) . '</div>';
		return $o;
	}

	public static function genetic_send( $pt = null ) {
		$p     = $pt ? (array) $pt['profile'] : array();
		$i     = $pt ? Magen_Fit_Engine::indicators( $p ) : array();
		$early = isset( $p['edad_inicio'] ) && '' !== $p['edad_inicio'] && (float) $p['edad_inicio'] < 5;
		$hyper = (int) ( $p['hiperfagia'] ?? 0 ) >= 2;
		$genes = Magen_Fit_Schema::genes();
		unset( $genes[''], $genes['OTRO'] );
		$gl = '';
		$keys = array_keys( $genes );
		$keys[ array_search( 'BBS', $keys, true ) ] = 'BBS1–BBS21';
		foreach ( array_merge( $keys, array( 'CPE', 'DYRK1B', 'MAGEL2', 'NR0B2', 'PPARG', 'SEMA3A–G', 'PLXNA1–4' ) ) as $g ) {
			$gl .= '<span>' . self::e( $g ) . '</span>';
		}
		$ind = array();
		if ( $pt ) {
			if ( $early ) {
				$ind[] = 'obesidad de inicio temprano';
			}
			if ( $hyper ) {
				$ind[] = 'hiperfagia';
			}
			if ( isset( $i['imc'] ) && $i['imc'] >= 40 ) {
				$ind[] = 'obesidad grave';
			}
		}
		$o  = self::css() . '<div class="page send">' . self::cover( 'Orden de estudio genético', 'Solicitud de estudio molecular', array( $pt ? 'Paciente ' . $pt['code'] : 'Orden en blanco' ) );
		$o .= '<h2>Paciente</h2>' . self::patient_block( $pt );
		$o .= '<table class="small"><tr><th style="width:22%">Diagnóstico</th><td>Obesidad (CIE-10 E66.9)' . ( isset( $i['imc'] ) ? ', IMC ' . self::e( Magen_Fit_UI::num( $i['imc'] ) ) : '' ) . '</td></tr><tr><th>Indicación clínica</th><td>' . ( $ind ? self::e( ucfirst( implode( ', ', $ind ) ) . '.' ) : '<span class="blank"></span>' ) . '</td></tr></table>';
		$o .= '<h2>Estudio solicitado</h2>' . self::req_list( array(
			array( 'Panel NGS de obesidad monogénica y sindrómica, con análisis de CNV (incluida la región 16p11.2)', true ),
			array( 'MS-MLPA / metilación 15q11-q13', $hyper && $early ),
			array( 'Microarray cromosómico (CMA)', false ),
			array( 'Estudio de familiares de variante conocida: gen ____________ variante ____________', false ),
		) );
		$o .= '<h3>Genes</h3><div class="genes">' . $gl . '</div>';
		$o .= '<table class="small"><tr><th style="width:22%">Muestra</th><td>Sangre periférica en EDTA (3–5 mL) o saliva / hisopado bucal.</td></tr><tr><th>Informe</th><td>Variante en HGVS (c. y p.), cigosidad, clasificación ACMG/AMP, método y cobertura.</td></tr></table>';
		$o .= '<div class="cons"><div><span class="blank"></span><small>Consentimiento informado firmado por el paciente</small></div><div><span class="blank"></span><small>Fecha</small></div></div>';
		$o .= self::physician( $pt ) . '</div>';
		return $o;
	}
}
