<?php
/**
 * Plan engine: turns an Informe FIT into a 4-week plan (precision medicine reference, nutrition, exercise, mind)
 * acting as endocrinologist, nutritionist, trainer and psychologist. Every section is a proposal: the team
 * edits it, signs it and only then the patient sees it.
 * Shared file: identical copy in MAGEN Fit and MAGEN Fit Hub.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Engine {

	const VERSION = '1.0';

	private static function n( $p, $k ) {
		return ( isset( $p[ $k ] ) && '' !== $p[ $k ] && is_numeric( $p[ $k ] ) ) ? (float) $p[ $k ] : null;
	}

	private static function yes( $p, $k ) {
		return isset( $p[ $k ] ) && '1' === (string) $p[ $k ];
	}

	public static function age( $p, $at = null ) {
		if ( empty( $p['nacimiento'] ) ) {
			return null;
		}
		$at = $at ? $at : gmdate( 'Y-m-d' );
		$b  = new DateTime( $p['nacimiento'] );
		return (int) $b->diff( new DateTime( $at ) )->y;
	}

	/** Derived indicators. */
	public static function indicators( $p, $at = null ) {
		$h   = self::n( $p, 'talla' );
		$w   = self::n( $p, 'peso' );
		$age = self::age( $p, $at );
		$f   = 'M' !== ( $p['sexo'] ?? 'F' );
		$i   = array( 'edad' => $age, 'mujer' => $f );
		if ( $h && $w ) {
			$m             = $h / 100;
			$i['imc']      = round( $w / ( $m * $m ), 1 );
			$i['ideal']    = round( 22.5 * $m * $m, 1 );
			$i['ajustado'] = round( $i['ideal'] + 0.4 * max( 0, $w - $i['ideal'] ), 1 );
			$i['peso25']   = round( 24.9 * $m * $m, 1 );
			if ( null !== $age ) {
				$i['reposo'] = (int) round( 10 * $w + 6.25 * $h - 5 * $age + ( $f ? -161 : 5 ) );
				$fac         = array( 'sed' => 1.2, 'lig' => 1.375, 'mod' => 1.55, 'act' => 1.725 );
				$i['gasto']  = (int) round( $i['reposo'] * ( $fac[ $p['actividad'] ?? 'sed' ] ?? 1.2 ) );
			}
		}
		$i['clase'] = isset( $i['imc'] ) ? self::bmi_class( $i['imc'] ) : '';
		if ( $h && ( $c = self::n( $p, 'cintura' ) ) ) {
			$i['icc_talla'] = round( $c / $h, 2 );
		}
		if ( ( $c = self::n( $p, 'cintura' ) ) && ( $hp = self::n( $p, 'cadera' ) ) ) {
			$i['icc'] = round( $c / $hp, 2 );
		}
		$g  = self::n( $p, 'glucosa' );
		$in = self::n( $p, 'insulina' );
		if ( $g && $in ) {
			$i['homa'] = round( $g * $in / 405, 1 );
		}
		if ( $g && ( $tg = self::n( $p, 'tg' ) ) ) {
			$i['tyg'] = round( log( $tg * $g / 2 ), 2 );
		}
		$alt = self::n( $p, 'alt' );
		$ast = self::n( $p, 'ast' );
		$plt = self::n( $p, 'plaquetas' );
		if ( $age && $alt && $ast && $plt ) {
			$i['fib4'] = round( $age * $ast / ( $plt * sqrt( $alt ) ), 2 );
		}
		$cr = self::n( $p, 'creatinina' );
		if ( $cr && null !== $age ) {
			$k        = $f ? 0.7 : 0.9;
			$a        = $f ? -0.241 : -0.302;
			$i['tfg'] = (int) round( 142 * pow( min( $cr / $k, 1 ), $a ) * pow( max( $cr / $k, 1 ), -1.2 ) * pow( 0.9938, $age ) * ( $f ? 1.012 : 1 ) );
		}
		$i['sm'] = self::metabolic_syndrome( $p, $f );
		return $i;
	}

	public static function bmi_class( $bmi ) {
		if ( $bmi < 18.5 ) {
			return 'Bajo peso';
		}
		if ( $bmi < 25 ) {
			return 'Peso normal';
		}
		if ( $bmi < 30 ) {
			return 'Sobrepeso';
		}
		if ( $bmi < 35 ) {
			return 'Obesidad grado I';
		}
		if ( $bmi < 40 ) {
			return 'Obesidad grado II';
		}
		return 'Obesidad grado III';
	}

	/** ATP III / harmonized criteria: 3 of 5. */
	private static function metabolic_syndrome( $p, $f ) {
		$c = 0;
		$x = self::n( $p, 'cintura' );
		$c += ( $x && $x >= ( $f ? 88 : 102 ) ) ? 1 : 0;
		$x = self::n( $p, 'tg' );
		$c += ( $x && $x >= 150 ) ? 1 : 0;
		$x = self::n( $p, 'hdl' );
		$c += ( $x && $x < ( $f ? 50 : 40 ) ) ? 1 : 0;
		$s = self::n( $p, 'pas' );
		$d = self::n( $p, 'pad' );
		$c += ( self::yes( $p, 'hta' ) || ( $s && $s >= 130 ) || ( $d && $d >= 85 ) ) ? 1 : 0;
		$x = self::n( $p, 'glucosa' );
		$c += ( ( $x && $x >= 100 ) || in_array( $p['diabetes'] ?? '', array( 'pre', 'dm2' ), true ) ) ? 1 : 0;
		return $c;
	}

	/** Psychological flags used by nutrition, exercise, mind and gamification. */
	public static function flags( $p ) {
		$n = function ( $k ) use ( $p ) {
			return self::n( $p, $k );
		};
		return array(
			'atracon'     => null !== $n( 'bes' ) && $n( 'bes' ) >= 18,
			'atracon_grave' => null !== $n( 'bes' ) && $n( 'bes' ) >= 27,
			'emocional'   => null !== $n( 'tfeq_e' ) && $n( 'tfeq_e' ) >= 50,
			'descontrol'  => null !== $n( 'tfeq_d' ) && $n( 'tfeq_d' ) >= 50,
			'restriccion' => null !== $n( 'tfeq_r' ) && $n( 'tfeq_r' ) >= 60,
			'sueno'       => ( null !== $n( 'psqi' ) && $n( 'psqi' ) > 5 ) || ( null !== $n( 'sueno' ) && $n( 'sueno' ) < 7 ),
			'animo'       => null !== $n( 'phq9' ) && $n( 'phq9' ) >= 10,
			'animo_grave' => null !== $n( 'phq9' ) && $n( 'phq9' ) >= 15,
			'riesgo'      => null !== $n( 'phq9_9' ) && $n( 'phq9_9' ) > 0,
			'ansiedad'    => null !== $n( 'gad7' ) && $n( 'gad7' ) >= 10,
			'autoestima'  => null !== $n( 'rosenberg' ) && $n( 'rosenberg' ) < 26,
			'motivacion_baja' => ( null !== $n( 'motivacion' ) && $n( 'motivacion' ) < 6 ) || in_array( $p['etapa'] ?? '', array( 'pre', 'con' ), true ),
			'tca'         => self::yes( $p, 'tca' ),
		);
	}

	/** Gentle mode: binge eating or eating-disorder history. Smaller deficit, no daily weighing, habits over scale. */
	public static function gentle( $p ) {
		$f = self::flags( $p );
		return $f['atracon'] || $f['tca'];
	}

	/* ===================================================================== */

	public static function build( $p, $start = null ) {
		$start = $start ? $start : ( ! empty( $p['inicio_plan'] ) ? $p['inicio_plan'] : gmdate( 'Y-m-d' ) );
		$end   = gmdate( 'Y-m-d', strtotime( $start . ' +27 days' ) );
		$i     = self::indicators( $p, $start );
		$plan  = array(
			'engine'     => self::VERSION,
			'start'      => $start,
			'end'        => $end,
			'codigo'     => $p['codigo'] ?? '',
			'nombre'     => $p['nombre'] ?? '',
			'indicadores'=> $i,
			'flags'      => self::flags( $p ),
			'suave'      => self::gentle( $p ),
		);
		$plan['hallazgos']   = self::findings( $p, $i );
		$plan['medicina']    = self::medicine( $p, $i );
		$plan['nutricion']   = self::nutrition( $p, $i );
		$plan['ejercicio']   = self::exercise( $p, $i );
		$plan['mente']       = Magen_Fit_Mind::program( $p, $plan['flags'] );
		$plan['objetivos']   = self::goals( $p, $i, $plan );
		$plan['retos']       = self::challenges( $plan );
		$plan['seguimiento'] = self::follow_up( $p, $i, $plan );
		return $plan;
	}

	/* ---------- findings ---------- */

	private static function findings( $p, $i ) {
		$h   = array();
		$add = function ( $tone, $area, $title, $text ) use ( &$h ) {
			$h[] = array( 'tono' => $tone, 'area' => $area, 'titulo' => $title, 'texto' => $text );
		};
		$f = $i['mujer'];
		if ( isset( $i['imc'] ) ) {
			$add( $i['imc'] >= 35 ? 'alto' : ( $i['imc'] >= 30 ? 'medio' : 'info' ), 'Cuerpo', 'IMC ' . self::num( $i['imc'] ) . ' · ' . $i['clase'], 'Peso de referencia saludable (IMC 24,9): ' . self::num( $i['peso25'] ) . ' kg.' );
		}
		if ( isset( $i['icc_talla'] ) ) {
			$add( $i['icc_talla'] >= 0.6 ? 'alto' : ( $i['icc_talla'] >= 0.5 ? 'medio' : 'ok' ), 'Cuerpo', 'Cintura/talla ' . self::num( $i['icc_talla'] ), $i['icc_talla'] >= 0.5 ? 'Grasa abdominal por encima de lo saludable (objetivo < 0,5).' : 'Grasa abdominal en rango.' );
		}
		$g   = self::n( $p, 'glucosa' );
		$a1c = self::n( $p, 'hba1c' );
		if ( 'dm2' === ( $p['diabetes'] ?? '' ) || ( $g && $g >= 126 ) || ( $a1c && $a1c >= 6.5 ) ) {
			$add( 'alto', 'Metabolismo', 'Diabetes tipo 2', 'Glucosa ' . self::num( $g ) . ' mg/dL, HbA1c ' . self::num( $a1c ) . ' %. Prioriza fármacos con beneficio en glucosa y peso.' );
		} elseif ( 'pre' === ( $p['diabetes'] ?? '' ) || ( $g && $g >= 100 ) || ( $a1c && $a1c >= 5.7 ) ) {
			$add( 'medio', 'Metabolismo', 'Prediabetes', 'Glucosa ' . self::num( $g ) . ' mg/dL, HbA1c ' . self::num( $a1c ) . ' %. Perder un 7 % del peso reduce a la mitad el riesgo de diabetes.' );
		}
		if ( isset( $i['homa'] ) && $i['homa'] >= 2.5 ) {
			$add( $i['homa'] >= 4 ? 'alto' : 'medio', 'Metabolismo', 'Resistencia a la insulina (HOMA-IR ' . self::num( $i['homa'] ) . ')', 'Dieta de índice glucémico bajo y entrenamiento de fuerza.' );
		}
		if ( $i['sm'] >= 3 ) {
			$add( 'alto', 'Metabolismo', 'Síndrome metabólico (' . $i['sm'] . ' de 5 criterios)', 'Riesgo cardiovascular aumentado.' );
		}
		$tg = self::n( $p, 'tg' );
		if ( $tg && $tg >= 150 ) {
			$add( $tg >= 500 ? 'alto' : 'medio', 'Lípidos', 'Triglicéridos ' . self::num( $tg ) . ' mg/dL', 'Bajan con menos azúcar, harinas refinadas y alcohol.' );
		}
		$hdl = self::n( $p, 'hdl' );
		if ( $hdl && $hdl < ( $f ? 50 : 40 ) ) {
			$add( 'medio', 'Lípidos', 'HDL bajo (' . self::num( $hdl ) . ' mg/dL)', 'Sube con el ejercicio aeróbico.' );
		}
		$ldl = self::n( $p, 'ldl' );
		if ( $ldl && $ldl >= 160 ) {
			$add( 'medio', 'Lípidos', 'LDL ' . self::num( $ldl ) . ' mg/dL', 'Valorar riesgo cardiovascular global.' );
		}
		$alt = self::n( $p, 'alt' );
		if ( self::yes( $p, 'higado' ) || ( $alt && $alt > ( $f ? 33 : 40 ) ) ) {
			$fib = isset( $i['fib4'] ) ? ' FIB-4 ' . self::num( $i['fib4'] ) . ( $i['fib4'] < 1.3 ? ' (bajo riesgo de fibrosis).' : ( $i['fib4'] > 2.67 ? ' (alto riesgo de fibrosis: hepatología).' : ' (indeterminado: elastografía).' ) ) : '';
			$add( isset( $i['fib4'] ) && $i['fib4'] >= 1.3 ? 'alto' : 'medio', 'Hígado', 'Hígado graso probable', 'ALT ' . self::num( $alt ) . ' U/L.' . $fib );
		}
		$tsh = self::n( $p, 'tsh' );
		if ( $tsh && $tsh > 4.0 ) {
			$add( 'medio', 'Tiroides', 'TSH alta (' . self::num( $tsh ) . ')', 'Revisar con T4 libre; tratar si hay hipotiroidismo.' );
		}
		$vd = self::n( $p, 'vitd' );
		if ( $vd && $vd < 30 ) {
			$add( $vd < 20 ? 'medio' : 'info', 'Vitaminas', ( $vd < 20 ? 'Déficit' : 'Insuficiencia' ) . ' de vitamina D (' . self::num( $vd ) . ' ng/mL)', 'Suplemento según pauta médica y sol 15 min/día.' );
		}
		$ua = self::n( $p, 'acido_urico' );
		if ( $ua && $ua > ( $f ? 6 : 7 ) ) {
			$add( 'medio', 'Metabolismo', 'Ácido úrico alto (' . self::num( $ua ) . ')', 'Menos fructosa, alcohol y vísceras.' );
		}
		$pcr = self::n( $p, 'pcr' );
		if ( $pcr && $pcr >= 3 ) {
			$add( 'info', 'Inflamación', 'PCR ' . self::num( $pcr ) . ' mg/L', 'Inflamación de bajo grado; baja al perder grasa visceral.' );
		}
		$co = self::n( $p, 'cortisol' );
		if ( $co && $co > 1.8 ) {
			$add( 'alto', 'Hormonas', 'Cortisol no suprime (' . self::num( $co ) . ')', 'Descartar síndrome de Cushing antes de seguir.' );
		}
		$b12 = self::n( $p, 'b12' );
		if ( $b12 && $b12 < 300 ) {
			$add( 'info', 'Vitaminas', 'B12 baja (' . self::num( $b12 ) . ')', 'Revisar si toma metformina.' );
		}
		$fe = self::n( $p, 'ferritina' );
		if ( $fe && $fe < 30 ) {
			$add( 'info', 'Vitaminas', 'Ferritina baja (' . self::num( $fe ) . ')', 'Reservas de hierro bajas: cansancio.' );
		}
		$alb = self::n( $p, 'albuminuria' );
		if ( $alb && $alb >= 30 ) {
			$add( 'alto', 'Riñón', 'Albuminuria (' . self::num( $alb ) . ' mg/g)', 'Daño renal temprano: control de tensión y glucosa.' );
		}
		if ( isset( $i['tfg'] ) && $i['tfg'] < 60 ) {
			$add( 'alto', 'Riñón', 'Filtrado ' . $i['tfg'] . ' mL/min', 'Ajustar proteína y dosis de fármacos.' );
		}
		$s = self::n( $p, 'pas' );
		$d = self::n( $p, 'pad' );
		if ( ( $s && $s >= 130 ) || ( $d && $d >= 85 ) ) {
			$add( ( $s >= 140 || $d >= 90 ) ? 'alto' : 'medio', 'Corazón', 'Tensión ' . self::num( $s ) . '/' . self::num( $d ) . ' mmHg', 'Dieta DASH (sodio < 2 g/día).' );
		}
		$sb = self::n( $p, 'stopbang' );
		if ( $sb && $sb >= 3 ) {
			$add( $sb >= 5 ? 'alto' : 'medio', 'Sueño', 'Riesgo de apnea (STOP-BANG ' . (int) $sb . ')', $sb >= 5 ? 'Estudio del sueño.' : 'Valorar estudio del sueño si hay ronquido y somnolencia.' );
		}
		$fl = self::flags( $p );
		if ( $fl['riesgo'] ) {
			$add( 'alto', 'Mente', 'Alerta: ideas de hacerse daño (PHQ-9 p. 9)', 'Contacto del psicólogo en 24 h. El plan no sustituye la atención urgente.' );
		}
		if ( $fl['atracon'] ) {
			$add( $fl['atracon_grave'] ? 'alto' : 'medio', 'Mente', 'Atracones (BES ' . (int) self::n( $p, 'bes' ) . ')', 'Déficit suave, comidas regulares y psicología como prioridad.' );
		}
		if ( $fl['animo'] ) {
			$add( $fl['animo_grave'] ? 'alto' : 'medio', 'Mente', 'Ánimo bajo (PHQ-9 ' . (int) self::n( $p, 'phq9' ) . ')', 'Seguimiento por psicología' . ( $fl['animo_grave'] ? ' y psiquiatría.' : '.' ) );
		}
		if ( $fl['emocional'] ) {
			$add( 'medio', 'Mente', 'Comer emocional (TFEQ ' . (int) self::n( $p, 'tfeq_e' ) . ')', 'Módulo de regulación emocional y «ola del antojo».' );
		}
		if ( $fl['sueno'] ) {
			$add( 'medio', 'Sueño', 'Sueño de mala calidad' . ( null !== self::n( $p, 'psqi' ) ? ' (PSQI ' . (int) self::n( $p, 'psqi' ) . ')' : '' ), 'Dormir mal sube el hambre: higiene del sueño y audio nocturno.' );
		}
		$order = array( 'alto' => 0, 'medio' => 1, 'info' => 2, 'ok' => 3 );
		usort( $h, function ( $a, $b ) use ( $order ) {
			return $order[ $a['tono'] ] <=> $order[ $b['tono'] ];
		} );
		return $h;
	}

	/* ---------- precision medicine (reference for the treating physician) ---------- */

	private static function medicine( $p, $i ) {
		$pos   = in_array( $p['gen_resultado'] ?? '', array( 'pat', 'ppat' ), true );
		$gene  = $p['gen_gen'] ?? '';
		$zyg   = $p['gen_cigosidad'] ?? '';
		$bial  = in_array( $zyg, array( 'hom', 'comp', 'hemi' ), true );
		$bmi   = $i['imc'] ?? 0;
		$preg  = self::yes( $p, 'embarazo' );
		$men2  = self::yes( $p, 'men2' );
		$fl    = self::flags( $p );
		$m     = array( 'genetica' => array(), 'opciones' => array(), 'complementos' => array(), 'derivaciones' => array(), 'contra' => array() );
		$opt   = function ( $drug, $level, $why, $dose, $care = '' ) use ( &$m ) {
			$m['opciones'][] = array( 'farmaco' => $drug, 'nivel' => $level, 'por_que' => $why, 'pauta' => $dose, 'cuidado' => $care );
		};

		// Genetic diagnosis.
		$g = array( 'estado' => 'sin', 'titulo' => '', 'texto' => '' );
		if ( 'pws' === ( $p['gen_mlpa'] ?? '' ) ) {
			$g = array( 'estado' => 'diagnostico', 'titulo' => 'Síndrome de Prader-Willi (15q11-q13)', 'texto' => 'La hiperfagia es biológica: el entorno se controla (despensa cerrada, horarios fijos) y el tratamiento lo lleva endocrinología pediátrica o de adultos con experiencia en el síndrome.' );
			$opt( 'Diazóxido colina de liberación prolongada (Vykat XR)', 'Indicado', 'Aprobado por la FDA (marzo 2025) para la hiperfagia del Prader-Willi desde los 4 años.', 'Según ficha técnica, ajustada por peso.', 'Vigilar glucosa, edemas y retención de líquidos.' );
			$opt( 'Hormona de crecimiento', 'Según edad', 'Mejora composición corporal y fuerza en Prader-Willi.', 'Pauta de endocrinología.', 'Descartar apnea grave antes de iniciar.' );
		} elseif ( self::yes( $p, 'gen_hipotalamica' ) ) {
			$g = array( 'estado' => 'diagnostico', 'titulo' => 'Obesidad hipotalámica adquirida', 'texto' => 'El daño del hipotálamo apaga la vía de la saciedad (melanocortina).' );
			$opt( 'Setmelanotida (Imcivree)', 'Indicado', 'Aprobada por la FDA (marzo 2026) para la obesidad hipotalámica adquirida desde los 4 años: activa directamente el receptor MC4R.', 'Inyección subcutánea diaria con escalada según ficha.', 'Hiperpigmentación, náuseas, reacciones en el punto de inyección; vigilar ánimo.' );
		} elseif ( $pos ) {
			$label = Magen_Fit_Schema::genes()[ $gene ] ?? $gene;
			$var   = trim( ( $p['gen_variante'] ?? '' ) . ( $zyg ? ' · ' . Magen_Fit_Schema::display( 'gen_cigosidad', $zyg ) : '' ) );
			$g     = array( 'estado' => 'diagnostico', 'titulo' => 'Obesidad monogénica: ' . $label, 'texto' => $var );
			switch ( $gene ) {
				case 'POMC':
				case 'PCSK1':
				case 'LEPR':
					if ( $bial ) {
						$g['texto'] .= '. Déficit de la vía leptina-melanocortina con las dos copias afectadas: es la indicación de setmelanotida.';
						$opt( 'Setmelanotida (Imcivree)', 'Indicado', 'Aprobada (FDA y EMA) para el déficit de POMC, PCSK1 o LEPR con variantes bialélicas: sustituye la señal que falta en el receptor MC4R y devuelve la saciedad.', 'Inyección subcutánea diaria; escalada según ficha técnica.', 'Hiperpigmentación, náuseas, erecciones espontáneas; vigilar ánimo.' );
					} else {
						$g['texto'] .= '. Una sola copia afectada: aumenta el riesgo pero no es la indicación aprobada de setmelanotida. Se trata como obesidad común; valorar ensayos clínicos.';
					}
					break;
				case 'LEP':
					if ( $bial ) {
						$g['texto'] .= '. Déficit congénito de leptina: la leptina sérica suele ser muy baja o indetectable.';
						$opt( 'Metreleptina (leptina recombinante)', 'Indicado', 'Sustituye la hormona que falta: normaliza el hambre y el peso en el déficit congénito de leptina.', 'Subcutánea diaria; acceso según país (programa especial o uso fuera de ficha).', 'Anticuerpos neutralizantes; hipoglucemia si usa insulina.' );
					}
					break;
				case 'BBS':
					$g['texto'] .= '. Síndrome de Bardet-Biedl: valorar retina, riñón y polidactilia.';
					$opt( 'Setmelanotida (Imcivree)', 'Indicado', 'Aprobada (FDA y EMA) para la obesidad del síndrome de Bardet-Biedl.', 'Subcutánea diaria; escalada según ficha técnica.', 'Revisión renal y oftalmológica en paralelo.' );
					break;
				case 'MC4R':
					$g['texto'] .= '. Es la causa monogénica más frecuente. Los portadores responden a los agonistas de GLP-1 y a la cirugía bariátrica de forma parecida a los no portadores; la setmelanotida está en ensayos para esta vía.';
					break;
				case 'ALMS1':
					$g['texto'] .= '. Síndrome de Alström: seguimiento cardiaco, visual, auditivo y metabólico.';
					break;
				case 'GNAS':
					$g['texto'] .= '. Seudohipoparatiroidismo: revisar calcio, fósforo, PTH y TSH.';
					break;
				default:
					$g['texto'] .= '. Gen de la vía de la saciedad sin fármaco específico aprobado: tratamiento estándar y valorar ensayos clínicos.';
			}
		} elseif ( 'vus' === ( $p['gen_resultado'] ?? '' ) ) {
			$g = array( 'estado' => 'vus', 'titulo' => 'Variante de significado incierto', 'texto' => 'No cambia el tratamiento. Se reevalúa con el tiempo (ClinVar) y con estudio de familiares.' );
		} elseif ( 'neg' === ( $p['gen_resultado'] ?? '' ) ) {
			$g = array( 'estado' => 'negativo', 'titulo' => 'Panel genético negativo', 'texto' => 'Obesidad de origen poligénico y ambiental: tratamiento estándar con fármacos según el perfil metabólico.' );
		} else {
			$early = ( null !== self::n( $p, 'edad_inicio' ) && self::n( $p, 'edad_inicio' ) < 5 );
			$hyper = (int) ( $p['hiperfagia'] ?? 0 ) >= 2;
			$crit  = $early || $hyper || $bmi >= 40;
			$g     = array( 'estado' => $crit ? 'pedir' : 'sin', 'titulo' => 'Sin estudio genético', 'texto' => $crit ? 'Cumple criterios para el panel de obesidad monogénica (inicio temprano, hiperfagia u obesidad grave): puede cambiar el fármaco.' : 'No hay criterios clínicos fuertes de obesidad monogénica.' );
			// The genetic study is optional: the team may decide to build the plan without it.
			if ( 'no' === ( $p['gen_panel'] ?? '' ) ) {
				$g['titulo'] = 'Plan sin estudio genético';
				$g['texto']  = 'El plan se arma con el laboratorio y las evaluaciones física y psicológica: el fármaco se elige por el perfil metabólico.' . ( $crit ? ' Hay criterios para pedir el panel más adelante (opcional).' : '' );
			}
		}
		if ( ! empty( $p['gen_poligenico'] ) ) {
			$g['poligenico'] = $p['gen_poligenico'];
		}
		$m['genetica'] = $g;

		// Contraindications.
		if ( $preg ) {
			$m['contra'][] = 'Embarazo, lactancia o búsqueda de embarazo: no se usan fármacos para la obesidad.';
		}
		if ( $men2 ) {
			$m['contra'][] = 'Carcinoma medular de tiroides o MEN2: no usar agonistas de GLP-1 ni GIP/GLP-1.';
		}
		if ( self::yes( $p, 'pancreatitis' ) ) {
			$m['contra'][] = 'Pancreatitis previa: precaución con GLP-1.';
		}
		if ( self::yes( $p, 'depresion_tto' ) || $fl['riesgo'] ) {
			$m['contra'][] = 'Depresión o ideas de hacerse daño: evitar naltrexona-bupropión sin control psiquiátrico.';
		}

		// Anti-obesity medication (reference), when indicated and no monogenic drug already covers it.
		$comorb = in_array( $p['diabetes'] ?? '', array( 'pre', 'dm2' ), true ) || self::yes( $p, 'hta' ) || self::yes( $p, 'apnea' ) || self::yes( $p, 'higado' ) || $i['sm'] >= 3;
		$has_specific = (bool) array_filter( $m['opciones'], function ( $o ) {
			return 'Indicado' === $o['nivel'];
		} );
		if ( ! $preg && ( $bmi >= 30 || ( $bmi >= 27 && $comorb ) ) ) {
			$pref = 'MC4R' === $gene && $pos;
			if ( ! $men2 ) {
				$why = $pref ? 'Preferente por la genética: los portadores de variantes en MC4R pierden peso con GLP-1 como los no portadores.' : 'Primera línea actual: pérdida media del 15 % del peso a 68 semanas.';
				$opt( 'Semaglutida 2,4 mg semanal (o semaglutida oral 25 mg diaria)', $has_specific ? 'Alternativa' : ( $pref ? 'Preferente' : 'Primera línea' ), $why . ( 'dm2' === ( $p['diabetes'] ?? '' ) ? ' Beneficio también en glucosa y riesgo cardiovascular.' : '' ), 'Subcutánea: 0,25 mg/semana 4 semanas y subir cada 4 semanas (0,5 · 1 · 1,7 · 2,4 mg) según tolerancia.', 'Náuseas, estreñimiento; hidratación; comer despacio y porciones pequeñas.' . ( self::yes( $p, 'pancreatitis' ) ? ' Antecedente de pancreatitis.' : '' ) );
				$opt( 'Tirzepatida (GIP/GLP-1) semanal', $has_specific ? 'Alternativa' : 'Primera línea', 'La mayor pérdida media de los fármacos actuales (alrededor del 20 % a 72 semanas)' . ( self::yes( $p, 'apnea' ) ? '; además, indicada en apnea del sueño con obesidad.' : '.' ), '2,5 mg/semana 4 semanas y subir 2,5 mg cada 4 semanas hasta 5–15 mg.', 'Igual que GLP-1. Reduce la eficacia de anticonceptivos orales al subir dosis: método de barrera 4 semanas.' );
				$opt( 'Orforglipron (GLP-1 oral, una toma diaria sin ayuno)', 'Alternativa', 'Opción en pastilla si no se desean inyecciones.', 'Escalada según ficha técnica.', 'Efectos digestivos como los GLP-1.' );
			}
			if ( ! self::yes( $p, 'depresion_tto' ) && ! $fl['riesgo'] && ! self::yes( $p, 'hta' ) ) {
				$opt( 'Naltrexona-bupropión', 'Alternativa', 'Útil cuando predominan el antojo y el comer emocional.', 'Escalada de 4 semanas hasta 2 comprimidos cada 12 h.', 'No con opioides, convulsiones ni hipertensión mal controlada; vigilar ánimo.' );
			}
			if ( ! self::yes( $p, 'cardio' ) && ! self::yes( $p, 'hta' ) ) {
				$opt( 'Fentermina-topiramato', 'Alternativa', 'Reduce apetito; pérdida media del 9–10 %.', 'Escalada según ficha técnica.', 'Teratógeno (anticoncepción eficaz); no con glaucoma ni hipertiroidismo.' );
			}
			if ( in_array( $p['diabetes'] ?? '', array( 'pre', 'dm2' ), true ) || self::yes( $p, 'sop' ) ) {
				$opt( 'Metformina', 'Complemento', 'Mejora la resistencia a la insulina' . ( self::yes( $p, 'sop' ) ? ' y el ciclo en el SOP.' : '.' ), '500 mg con la cena y subir a 1.500–2.000 mg/día.', 'Molestias digestivas; controlar B12 cada año.' );
			}
		}
		if ( ! $preg && ( $bmi >= 35 || ( $bmi >= 30 && in_array( $p['diabetes'] ?? '', array( 'dm2' ), true ) ) ) ) {
			$m['derivaciones'][] = 'Cumple criterios de cirugía metabólica (ASMBS/IFSO 2022) si la respuesta al tratamiento no es suficiente a los 6 meses.';
		}

		// Supplements and corrections.
		$vd = self::n( $p, 'vitd' );
		if ( $vd && $vd < 30 ) {
			$m['complementos'][] = array( 'Vitamina D3', $vd < 20 ? 'Pauta de carga según médico y luego mantenimiento (p. ej., 2.000–4.000 UI/día).' : 'Mantenimiento 1.000–2.000 UI/día.', 'Repetir 25-OH vitamina D a los 3 meses.' );
		}
		$b12 = self::n( $p, 'b12' );
		if ( $b12 && $b12 < 300 ) {
			$m['complementos'][] = array( 'Vitamina B12', 'Según médico (oral o intramuscular).', 'Control en 3 meses.' );
		}
		$fe = self::n( $p, 'ferritina' );
		if ( $fe && $fe < 30 ) {
			$m['complementos'][] = array( 'Hierro', 'Según médico, tras estudiar la causa.', 'Ferritina en 3 meses.' );
		}
		$tsh = self::n( $p, 'tsh' );
		if ( $tsh && $tsh > 4 ) {
			$m['derivaciones'][] = 'TSH alta: repetir con T4 libre y anticuerpos; tratar el hipotiroidismo si se confirma.';
		}
		$co = self::n( $p, 'cortisol' );
		if ( $co && $co > 1.8 ) {
			$m['derivaciones'][] = 'Cortisol tras dexametasona > 1,8 µg/dL: estudio de síndrome de Cushing antes de iniciar fármacos.';
		}
		$sb = self::n( $p, 'stopbang' );
		if ( ( $sb && $sb >= 5 ) || ( $sb && $sb >= 3 && self::n( $p, 'cuello' ) >= ( $i['mujer'] ? 35 : 40 ) ) ) {
			$m['derivaciones'][] = 'Estudio del sueño (poligrafía) por riesgo de apnea.';
		}
		if ( isset( $i['fib4'] ) && $i['fib4'] >= 1.3 ) {
			$m['derivaciones'][] = 'FIB-4 ' . self::num( $i['fib4'] ) . ': elastografía hepática' . ( $i['fib4'] > 2.67 ? ' y hepatología.' : '.' );
		}
		if ( self::yes( $p, 'cardio' ) ) {
			$m['derivaciones'][] = 'Cardiología: prueba de esfuerzo antes de subir la intensidad del ejercicio.';
		}
		if ( 'pedir' === $g['estado'] ) {
			$m['derivaciones'][] = 'Solicitar panel NGS de obesidad monogénica (y MLPA/metilación 15q11 si hay rasgos de Prader-Willi).';
		}
		if ( $fl['riesgo'] || $fl['animo_grave'] ) {
			$m['derivaciones'][] = 'Psiquiatría: valoración prioritaria del ánimo.';
		}
		return $m;
	}

	/* ---------- nutrition ---------- */

	private static function nutrition( $p, $i ) {
		$f      = $i['mujer'];
		$gentle = self::gentle( $p );
		$bmi    = $i['imc'] ?? 30;
		$tdee   = $i['gasto'] ?? ( $f ? 1900 : 2400 );
		$def    = $gentle ? 400 : ( $bmi >= 40 ? 750 : 600 );
		$floor  = $f ? 1200 : 1500;
		$kcal   = (int) ( round( max( $floor, $tdee - $def ) / 50 ) * 50 );
		$ir     = ( isset( $i['homa'] ) && $i['homa'] >= 2.5 ) || in_array( $p['diabetes'] ?? '', array( 'pre', 'dm2' ), true ) || self::yes( $p, 'sop' );
		$ckd    = isset( $i['tfg'] ) && $i['tfg'] < 60;
		$adj    = $i['ajustado'] ?? ( self::n( $p, 'peso' ) ?: 80 );
		$prot_g = (int) round( $adj * ( $ckd ? 0.8 : 1.3 ) );
		$fat_p  = $ir ? 0.35 : 0.30;
		$fat_g  = (int) round( $kcal * $fat_p / 9 );
		$carb_g = (int) max( 100, round( ( $kcal - $prot_g * 4 - $fat_g * 9 ) / 4 ) );
		$fibra  = (int) min( 38, max( 25, round( $kcal / 1000 * 14 ) ) );
		$agua   = (int) ( min( 3500, max( 2000, round( $adj * 35 / 250 ) * 250 ) ) );
		$pattern = 'Mediterránea de índice glucémico bajo';
		$rules   = array(
			'Plato MAGEN: la mitad verduras, un cuarto proteína y un cuarto carbohidrato integral o tubérculo.',
			'Proteína en cada comida (' . $prot_g . ' g al día) para proteger el músculo mientras se pierde grasa.',
			'Agua: ' . number_format( $agua / 1000, 1, ',', '' ) . ' L al día. Cero bebidas azucaradas y jugos.',
			'Comer despacio: 20 minutos por comida, cubiertos en la mesa entre bocados.',
		);
		if ( $ir ) {
			$rules[] = 'Resistencia a la insulina: carbohidratos integrales y siempre acompañados de proteína o verdura; nada de harinas refinadas ni azúcar.';
		}
		if ( self::yes( $p, 'hta' ) || ( self::n( $p, 'pas' ) >= 130 ) ) {
			$pattern .= ' con pauta DASH';
			$rules[] = 'Tensión: sodio menos de 2 g al día (sin salero en la mesa, sin embutidos ni sopas de sobre).';
		}
		if ( self::yes( $p, 'higado' ) || ( self::n( $p, 'alt' ) > ( $f ? 33 : 40 ) ) ) {
			$rules[] = 'Hígado graso: cero alcohol y cero fructosa añadida (refrescos, miel, siropes); café sin azúcar permitido.';
		}
		if ( self::n( $p, 'acido_urico' ) > ( $f ? 6 : 7 ) ) {
			$rules[] = 'Ácido úrico: evitar vísceras, mariscos en exceso, cerveza y refrescos.';
		}
		if ( $gentle ) {
			$rules[] = 'Sin alimentos prohibidos: comidas regulares cada 3–4 horas y ningún ayuno. Saltarse comidas dispara los atracones.';
		}
		if ( 'noche' === ( $p['turno'] ?? '' ) || 'rot' === ( $p['turno'] ?? '' ) ) {
			$rules[] = 'Turno de noche: la comida principal antes del turno y una cena ligera de proteína al llegar; evitar picar entre 2 y 5 de la madrugada.';
		}
		if ( self::n( $p, 'alcohol' ) > 0 && ! self::yes( $p, 'higado' ) ) {
			$rules[] = 'Alcohol: este mes, máximo 2 bebidas por semana (aportan calorías y abren el apetito).';
		}
		$dist = array(
			'Desayuno'       => 0.25,
			'Media mañana'   => 0.10,
			'Almuerzo'       => 0.30,
			'Merienda'       => 0.10,
			'Cena'           => 0.25,
		);
		$meals = array();
		foreach ( $dist as $k => $v ) {
			$meals[ $k ] = (int) ( round( $kcal * $v / 10 ) * 10 );
		}
		$extra = (int) round( ( $kcal - 1500 ) / 100 );
		$diet  = $p['patron'] ?? 'omni';
		return array(
			'kcal'         => $kcal,
			'gasto'        => $tdee,
			'deficit'      => $tdee - $kcal,
			'proteina_g'   => $prot_g,
			'grasa_g'      => $fat_g,
			'carbo_g'      => $carb_g,
			'fibra_g'      => $fibra,
			'agua_ml'      => $agua,
			'patron'       => $pattern,
			'reglas'       => $rules,
			'reparto'      => $meals,
			'menu'         => self::menu( $diet, (string) ( $p['no_gusta'] ?? '' ) ),
			'ajuste'       => 0 === $extra ? 'El menú está calculado para tus calorías.' : ( $extra > 0 ? 'El menú base es de 1.500 kcal: añade ' . $extra . ' porción(es) de 100 kcal al día (p. ej., ½ arepa integral, 1 fruta o 1 puñado de frutos secos).' : 'El menú base es de 1.500 kcal: quita ' . abs( $extra ) . ' porción(es) de 100 kcal al día (p. ej., la fruta de la merienda o ½ ración de carbohidrato en la cena).' ),
			'preferir'     => array( 'Verduras de hoja y de colores', 'Legumbres: caraotas, lentejas, garbanzos', preg_match( '/pescado/iu', (string) ( $p['no_gusta'] ?? '' ) ) ? 'Pollo, pavo y legumbres en lugar de pescado' : 'Pescado 3 veces por semana', 'Huevos, pollo, pavo', 'Aguacate y aceite de oliva', 'Frutos secos (un puñado)', 'Avena, arepa integral, batata, yuca en porción', 'Yogur griego natural' ),
			'evitar'       => array( 'Refrescos, jugos y bebidas energéticas', 'Harina blanca, pan dulce, galletas', 'Frituras y empanadas', 'Embutidos y comida rápida', 'Salsas comerciales', 'Alcohol' ),
		);
	}

	/** One-week rotating menu for ~1.500 kcal (portions in household measures). */
	public static function menu( $diet = 'omni', $dislikes = '' ) {
		$days = array( 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo' );
		$omni = array(
			'Desayuno'     => array( '1 arepa integral pequeña con 2 huevos revueltos con tomate y cebolla + café sin azúcar', 'Avena (40 g) cocida en leche descremada con canela y ½ cambur + 1 huevo duro', '2 rebanadas de pan integral con queso blanco bajo en grasa, tomate y aguacate (¼)', 'Yogur griego natural (170 g) con fresas y 1 cda de semillas de chía', 'Tortilla de 2 huevos con espinaca y champiñones + 1 rebanada de pan integral', '1 arepa integral con pollo desmechado y aguacate (¼)', 'Panquecas de avena y huevo (2 pequeñas) con frutos rojos' ),
			'Media mañana' => array( '1 manzana + 10 almendras', '1 yogur griego pequeño', '1 pera + 1 lámina de queso blanco', 'Palitos de zanahoria y pepino con 3 cdas de hummus', '1 taza de lechosa', '1 naranja + 10 maníes sin sal', '1 kiwi + 1 yogur natural' ),
			'Almuerzo'     => array( 'Pechuga a la plancha (120 g) + ½ taza de arroz integral + ensalada grande con aceite de oliva', 'Pescado al horno (150 g) + 1 batata pequeña + vegetales salteados', 'Caraotas (¾ taza) + carne magra mechada (90 g) + ensalada + ¼ de plátano horneado', 'Lentejas guisadas con verduras (1 taza) + ensalada de tomate y pepino', 'Pollo al curry suave (120 g) + ½ taza de quinoa + brócoli', 'Pasticho de calabacín con carne molida magra + ensalada verde', 'Sopa de pollo con verduras y ½ taza de yuca + aguacate (¼)' ),
			'Merienda'     => array( '1 taza de gelatina sin azúcar + 1 lámina de queso', '1 puñado de nueces (15 g)', 'Café con leche descremada + 2 galletas de avena caseras', '1 yogur griego con canela', '1 cambur pequeño', 'Batido de leche descremada con fresas (sin azúcar)', '½ taza de piña + 10 almendras' ),
			'Cena'         => array( 'Crema de auyama + atún al natural (1 lata) con ensalada', 'Omelette de claras con vegetales + 1 rebanada de pan integral', 'Salmón o sardinas (120 g) + vegetales al horno', 'Ensalada grande de pollo, garbanzos (¼ taza) y aguacate', 'Arepa integral pequeña rellena de queso blanco y tomate + ensalada', 'Brochetas de pollo y vegetales + ½ taza de puré de coliflor', 'Pescado a la plancha + ensalada tibia de vegetales' ),
		);
		if ( in_array( $diet, array( 'veg', 'vegano' ), true ) ) {
			$swap = array(
				'pollo desmechado' => 'caraotas guisadas', 'Pechuga a la plancha (120 g)' => 'Tofu a la plancha (150 g)', 'Pescado al horno (150 g)' => 'Hamburguesa de lentejas (2 pequeñas)',
				'carne magra mechada (90 g)' => 'tofu desmechado (100 g)', 'Pollo al curry suave (120 g)' => 'Garbanzos al curry (¾ taza)', 'carne molida magra' => 'soya texturizada', 'Sopa de pollo' => 'Sopa de lentejas',
				'atún al natural (1 lata)' => '½ taza de garbanzos', 'Salmón o sardinas (120 g)' => 'Tempeh o tofu (130 g)', 'pollo, garbanzos (¼ taza)' => 'garbanzos (½ taza)', 'Brochetas de pollo' => 'Brochetas de tofu', 'Pescado a la plancha' => 'Huevos (2) a la plancha',
			);
			foreach ( $omni as $k => $list ) {
				$omni[ $k ] = array_map( function ( $s ) use ( $swap, $diet ) {
					$s = strtr( $s, $swap );
					if ( 'vegano' === $diet ) {
						$s = strtr( $s, array( '2 huevos revueltos' => 'tofu revuelto', 'Huevos (2)' => 'Tofu', 'huevo duro' => 'cucharada de mantequilla de maní', 'leche descremada' => 'bebida de soya sin azúcar', 'Yogur griego natural (170 g)' => 'Yogur de soya natural', 'yogur griego' => 'yogur de soya', 'Yogur griego' => 'Yogur de soya', 'queso blanco bajo en grasa' => 'hummus', 'queso blanco' => 'aguacate', '1 lámina de queso blanco' => '10 almendras', '1 lámina de queso' => '10 almendras', 'Omelette de claras' => 'Tortilla de garbanzo', 'Tortilla de 2 huevos' => 'Tortilla de garbanzo', 'Panquecas de avena y huevo' => 'Panquecas de avena y cambur' ) );
					}
					return $s;
				}, $list );
			}
		}
		// Foods the patient does not eat (Informe FIT «no le gusta»): fish has simple swaps.
		if ( preg_match( '/pescado|marisco|at[uú]n|salm[oó]n|sardina/iu', $dislikes ) ) {
			$fish = array( 'Pescado al horno (150 g)' => 'Pollo al horno (130 g)', 'atún al natural (1 lata)' => 'pollo desmechado (90 g)', 'Salmón o sardinas (120 g)' => 'Pavo o pollo a la plancha (120 g)', 'Pescado a la plancha' => 'Pechuga a la plancha (120 g)' );
			foreach ( $omni as $k => $list ) {
				$omni[ $k ] = array_map( function ( $s ) use ( $fish ) {
					return strtr( $s, $fish );
				}, $list );
			}
		}
		$out = array();
		foreach ( $days as $d => $name ) {
			$row = array( 'dia' => $name );
			foreach ( $omni as $meal => $list ) {
				$row[ $meal ] = $list[ $d ];
			}
			$out[] = $row;
		}
		return $out;
	}

	/* ---------- exercise ---------- */

	private static function exercise( $p, $i ) {
		$age   = $i['edad'] ?? 40;
		$rest  = self::n( $p, 'fc' ) ?: 75;
		$max   = (int) round( 208 - 0.7 * $age );
		$h     = self::n( $p, 'talla' );
		$w     = self::n( $p, 'peso' );
		$m6    = self::n( $p, 'marcha6' );
		$pred  = null;
		if ( $h && $w ) {
			$pred = $i['mujer'] ? 2.11 * $h - 2.29 * $w - 5.78 * $age + 667 : 7.57 * $h - 5.02 * $age - 1.76 * $w - 309;
		}
		$pct   = ( $m6 && $pred ) ? (int) round( 100 * $m6 / $pred ) : null;
		$sts   = self::n( $p, 'silla30' );
		$bmi   = $i['imc'] ?? 30;
		$level = 'medio';
		if ( ( $pct && $pct < 80 ) || ( $sts && $sts < 12 ) || $bmi >= 40 ) {
			$level = 'inicial';
		} elseif ( $pct && $pct >= 100 && $sts && $sts >= 17 ) {
			$level = 'avanzado';
		}
		$joint = ( $p['articular'] ?? 'no' ) !== 'no' && '' !== ( $p['articular'] ?? '' );
		$low   = $joint || $bmi >= 35;
		$pref  = $p['preferencia'] ?? 'caminar';
		$aero  = array(
			'caminar'  => $low ? 'Caminata a paso ligero en terreno plano (o cinta sin inclinación)' : 'Caminata rápida con cuestas suaves',
			'piscina'  => 'Natación suave o aquagym',
			'bici'     => 'Bicicleta estática o de paseo',
			'gimnasio' => $low ? 'Elíptica o bicicleta estática' : 'Elíptica, cinta o remo',
			'casa'     => $low ? 'Cardio de bajo impacto en casa (marcha en el sitio, pasos laterales)' : 'Circuito de cardio en casa',
			'baile'    => $low ? 'Baile de bajo impacto' : 'Baile (bailoterapia)',
		);
		$aero_txt = $aero[ $pref ] ?? $aero['caminar'];
		$z_lo     = (int) round( $rest + ( $max - $rest ) * ( 'inicial' === $level ? 0.40 : 0.50 ) );
		$z_hi     = (int) round( $rest + ( $max - $rest ) * ( 'inicial' === $level ? 0.55 : 0.65 ) );
		$days     = (int) max( 3, min( 6, self::n( $p, 'dias' ) ?: 4 ) );
		$base_min = 'inicial' === $level ? array( 20, 25, 30, 30 ) : ( 'avanzado' === $level ? array( 40, 45, 45, 50 ) : array( 30, 35, 40, 40 ) );
		$avail    = self::n( $p, 'minutos' );
		$steps0   = (int) ( self::n( $p, 'pasos' ) ?: 4000 );
		$knee     = in_array( $p['articular'] ?? '', array( 'rodilla', 'cadera', 'varias' ), true );
		$strength = array(
			array( $knee ? 'Sentadilla a caja alta (rango corto, sin dolor)' : 'Sentadilla a silla', 'Piernas y glúteos' ),
			array( 'Puente de glúteo en el suelo', 'Glúteos y espalda baja' ),
			array( 'Remo con banda elástica', 'Espalda y postura' ),
			array( 'Flexiones en la pared o en la encimera', 'Pecho y brazos' ),
			array( $knee ? 'Peso muerto rumano con mancuernas ligeras (rodilla suave)' : 'Zancada atrás con apoyo', $knee ? 'Cadena posterior' : 'Piernas' ),
			array( 'Plancha inclinada con manos en la mesa (20–30 s)', 'Abdomen profundo' ),
			array( 'Elevación de talones con apoyo', 'Pantorrillas y circulación' ),
			array( 'Paso lateral con banda en los muslos', 'Glúteo medio y estabilidad de rodilla' ),
		);
		$weeks = array();
		for ( $wk = 0; $wk < 4; $wk++ ) {
			$min    = $avail ? (int) min( $avail, $base_min[ $wk ] ) : $base_min[ $wk ];
			$sets   = array( '1–2 series de 12', '2 series de 12', '2–3 series de 10–12', '3 series de 10–12' )[ $wk ];
			$str_n  = ( $wk >= 2 && $days >= 4 ) ? 3 : 2;
			$aer_n  = max( 2, $days - $str_n + ( $days >= 5 ? 0 : 1 ) );
			$plan   = array();
			$names  = array( 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo' );
			$slots  = array( 'F', 'A', 'M', 'F', 'A', 'L', 'D' );
			if ( 3 === $str_n ) {
				$slots = array( 'F', 'A', 'F', 'A', 'F', 'L', 'D' );
			}
			if ( $days <= 3 ) {
				$slots = array( 'F', 'D', 'A', 'D', 'F', 'L', 'D' );
			}
			foreach ( $names as $k => $d ) {
				switch ( $slots[ $k ] ) {
					case 'F':
						$plan[] = array( $d, 'Fuerza', 'Circuito de 8 ejercicios · ' . $sets . ' · descanso 60 s + 10 min de ' . strtolower( $aero_txt ) );
						break;
					case 'A':
						$plan[] = array( $d, 'Cardio', $aero_txt . ' · ' . $min . ' min en zona ' . $z_lo . '–' . $z_hi . ' lpm (puedes hablar, no cantar)' );
						break;
					case 'M':
						$plan[] = array( $d, 'Cardio + movilidad', $aero_txt . ' · ' . max( 20, $min - 10 ) . ' min + 10 min de estiramientos' );
						break;
					case 'L':
						$plan[] = array( $d, 'Activo libre', 'Paseo largo, baile o deporte con la familia · ' . ( $min + 10 ) . ' min' );
						break;
					default:
						$plan[] = array( $d, 'Descanso', 'Descanso activo: 10 min de estiramientos y respiración' );
				}
			}
			$weeks[] = array(
				'semana'   => $wk + 1,
				'enfoque'  => array( 'Adaptación: aprender la técnica sin dolor', 'Constancia: más minutos', 'Fuerza: más series', 'Consolidar y medir' )[ $wk ],
				'pasos'    => (int) min( 10000, round( ( $steps0 + 1000 * ( $wk + 1 ) ) / 500 ) * 500 ),
				'minutos'  => $min,
				'dias'     => $plan,
			);
		}
		$care = array( 'Esfuerzo percibido 4–6 de 10: debes poder hablar.', 'Calentar 5 minutos y estirar al final.' );
		if ( $joint ) {
			$care[] = 'Dolor articular: bajo impacto, sin saltos ni escaleras repetidas; parar si el dolor pasa de 3/10.';
		}
		if ( self::yes( $p, 'cardio' ) ) {
			$care[] = 'Enfermedad cardiaca: prueba de esfuerzo antes de pasar de la semana 1.';
		}
		if ( in_array( $p['diabetes'] ?? '', array( 'dm2', 'dm1' ), true ) ) {
			$care[] = 'Diabetes: llevar algo dulce y medir la glucosa si usa insulina o sulfonilureas.';
		}
		$care[] = 'Con fármacos GLP-1, la fuerza es obligatoria: protege el músculo mientras se pierde peso.';
		return array(
			'nivel'      => $level,
			'bajo_impacto' => $low,
			'fc_max'     => $max,
			'zona'       => array( $z_lo, $z_hi ),
			'marcha_pct' => $pct,
			'marcha_pred'=> $pred ? (int) round( $pred ) : null,
			'aerobico'   => $aero_txt,
			'fuerza'     => $strength,
			'semanas'    => $weeks,
			'cuidados'   => $care,
			'pruebas'    => 'Repetir marcha de 6 minutos, silla 30 s y dinamometría en la semana 4.',
		);
	}

	/* ---------- goals, challenges, follow-up ---------- */

	private static function goals( $p, $i, $plan ) {
		$w      = self::n( $p, 'peso' );
		$gentle = $plan['suave'];
		$lo     = $gentle ? 0.01 : 0.02;
		$hi     = $gentle ? 0.025 : 0.04;
		$g      = array();
		if ( $w ) {
			$g['peso'] = array( round( $w * $lo, 1 ), round( $w * $hi, 1 ), round( $w * ( 1 - $hi ), 1 ), round( $w * ( 1 - $lo ), 1 ) );
			$g['meta3m'] = round( $w * 0.95, 1 );
			$g['meta6m'] = round( $w * 0.90, 1 );
		}
		$c = self::n( $p, 'cintura' );
		if ( $c ) {
			$g['cintura'] = array( 2, 4, $c - 4, $c - 2 );
		}
		$g['pasos']  = end( $plan['ejercicio']['semanas'] )['pasos'];
		$g['habitos'] = array(
			'Registrar el día en MAGEN Fit al menos 24 de 28 días',
			'Comidas del plan: 4 de 5 al día como mínimo',
			'Agua: ' . number_format( $plan['nutricion']['agua_ml'] / 1000, 1, ',', '' ) . ' L al día',
			'Entrenamientos completados: ' . ( count( array_filter( $plan['ejercicio']['semanas'][0]['dias'], function ( $d ) {
				return 'Descanso' !== $d[1];
			} ) ) ) . ' por semana',
			'Audio de mente: 5 días por semana',
			'Dormir 7 horas o más',
		);
		return $g;
	}

	private static function challenges( $plan ) {
		$water = (int) round( $plan['nutricion']['agua_ml'] / 250 );
		return array(
			array( 'semana' => 1, 'titulo' => 'Siete de siete', 'texto' => 'Registra tu día 7 días seguidos.', 'tipo' => 'registro', 'meta' => 7, 'xp' => 70 ),
			array( 'semana' => 2, 'titulo' => 'Hidratación total', 'texto' => 'Toma ' . $water . ' vasos de agua 5 días de la semana.', 'tipo' => 'agua', 'meta' => 5, 'xp' => 60, 'vasos' => $water ),
			array( 'semana' => 3, 'titulo' => 'Fuerza imparable', 'texto' => 'Completa 3 entrenamientos esta semana.', 'tipo' => 'entreno', 'meta' => 3, 'xp' => 80 ),
			array( 'semana' => 4, 'titulo' => 'Mente en calma', 'texto' => 'Escucha tu audio 5 días esta semana.', 'tipo' => 'audio', 'meta' => 5, 'xp' => 80 ),
		);
	}

	private static function follow_up( $p, $i, $plan ) {
		$s   = $plan['start'];
		$d   = function ( $days ) use ( $s ) {
			return gmdate( 'Y-m-d', strtotime( $s . ' +' . $days . ' days' ) );
		};
		$out = array(
			array( $d( 7 ), 'Mensaje o llamada de nutrición: adherencia y hambre' ),
			array( $d( 14 ), 'Control quincenal: peso, cintura, tensión; ajuste de la dosis si hay fármaco' ),
			array( $d( 21 ), 'Sesión de psicología / PNL' ),
			array( $d( 27 ), 'Control mensual: bioimpedancia, pruebas físicas, cuestionarios y plan del mes siguiente' ),
		);
		$labs = array( 'A los 3 meses: glucosa, HbA1c, perfil lipídico, ALT/AST/GGT' );
		if ( self::n( $p, 'vitd' ) && self::n( $p, 'vitd' ) < 30 ) {
			$labs[] = 'Vitamina D a los 3 meses';
		}
		if ( self::n( $p, 'tsh' ) && self::n( $p, 'tsh' ) > 4 ) {
			$labs[] = 'TSH y T4 libre en 6–8 semanas';
		}
		$labs[] = 'Cuestionarios (BES, PHQ-9, GAD-7, TFEQ-R18, PSQI) cada mes; IWQOL-Lite cada 3 meses';
		return array( 'citas' => $out, 'laboratorio' => $labs, 'avisar' => array( 'Dolor abdominal fuerte y persistente (con GLP-1: descartar pancreatitis o vesícula)', 'Vómitos que no dejan comer ni beber', 'Mareo, palpitaciones o dolor en el pecho al entrenar', 'Tristeza intensa o ideas de hacerse daño: llamar hoy al equipo' ) );
	}

	/** Patient-friendly lab cards: value against its healthy range. */
	public static function lab_cards( $p ) {
		$f    = 'M' !== ( $p['sexo'] ?? 'F' );
		$i    = self::indicators( $p );
		$defs = array(
			array( 'glucosa', 'Glucosa en ayunas', 'mg/dL', 70, 99, 60, 140, 0, 'Azúcar en sangre' ),
			array( 'hba1c', 'HbA1c', '%', 4.0, 5.6, 4, 8, 1, 'Azúcar promedio de 3 meses' ),
			array( 'homa', 'Resistencia a la insulina (HOMA-IR)', '', 0.5, 2.5, 0, 6, 1, 'Cuánto le cuesta a tu cuerpo usar la insulina' ),
			array( 'tg', 'Triglicéridos', 'mg/dL', 40, 149, 0, 300, 0, 'Grasa en sangre: bajan con menos azúcar' ),
			array( 'hdl', 'Colesterol HDL', 'mg/dL', $f ? 50 : 40, 90, 20, 100, 0, 'El colesterol «bueno»: sube con el ejercicio' ),
			array( 'ldl', 'Colesterol LDL', 'mg/dL', 50, 129, 30, 220, 0, 'Colesterol que se deposita en arterias' ),
			array( 'alt', 'ALT (hígado)', 'U/L', 7, $f ? 33 : 40, 0, 100, 0, 'Inflamación del hígado' ),
			array( 'vitd', 'Vitamina D', 'ng/mL', 30, 100, 0, 110, 0, 'Huesos, músculo y ánimo' ),
			array( 'pcr', 'PCR ultrasensible', 'mg/L', 0, 2.9, 0, 10, 1, 'Inflamación de bajo grado' ),
			array( 'tsh', 'TSH (tiroides)', 'mUI/L', 0.4, 4.0, 0, 8, 1, 'Función de la tiroides' ),
		);
		$out = array();
		foreach ( $defs as $d ) {
			$v = 'homa' === $d[0] ? ( $i['homa'] ?? null ) : self::n( $p, $d[0] );
			if ( null === $v ) {
				continue;
			}
			$out[] = array( 'k' => $d[0], 'label' => $d[1], 'unit' => $d[2], 'lo' => $d[3], 'hi' => $d[4], 'min' => $d[5], 'max' => $d[6], 'dec' => $d[7], 'nota' => $d[8], 'value' => $v, 'estado' => $v < $d[3] ? 'bajo' : ( $v > $d[4] ? 'alto' : 'ok' ) );
		}
		return $out;
	}

	public static function num( $v, $dec = 1 ) {
		if ( null === $v || '' === $v ) {
			return '—';
		}
		$s = number_format( (float) $v, $dec, ',', '.' );
		return false !== strpos( $s, ',' ) ? rtrim( rtrim( $s, '0' ), ',' ) : $s;
	}
}
