<?php
/**
 * Reads the values of a study (lab, genetics, physical, psychological report) from the text of its PDF and maps
 * them to Informe FIT fields. The text is extracted in the browser with the bundled PDF reader; this class only
 * parses it. Nothing is saved here: the team reviews the proposal and confirms it.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Hub_Reader {

	const N = '([+\-−]?\d{1,3}(?:\.\d{3})+(?![\d,])|[+\-−]?\d+(?:[.,]\d+)?)';

	/** Gap between a label and its value: no digits, but anything in brackets (units, abbreviations) is skipped. */
	const GAP = '(?:\([^)]*\)|\[[^\]]*\]|\([^\d)]*|\b[a-z]+\d+[a-z0-9]*\b\)?|[^\d(\[])*?';

	/** Schema sections each study type fills. */
	public static function sections_for( $type ) {
		$m = array(
			'laboratorio' => array( 'laboratorio', 'paciente' ),
			'genetica'    => array( 'genetica', 'paciente' ),
			'fisica'      => array( 'antropometria', 'fisico', 'paciente' ),
			'psicologica' => array( 'psicologia', 'paciente' ),
		);
		return $m[ $type ] ?? array( 'laboratorio', 'genetica', 'antropometria', 'fisico', 'psicologia', 'paciente' );
	}

	/** key => [label regex, min, max, look at next line too]. Text is lower case and without accents. */
	private static function rules() {
		return array(
			// Laboratory.
			'glucosa'     => array( '(?:glucosa|glicemia|glucemia|glucose)(?: en ayunas| basal| plasmatica| serica| pre-?prandial| fasting)?', 40, 600 ),
			'hba1c'       => array( '(?:hemoglobina glicosilada|hemoglobina glicada|hemoglobina a1c|hba1c|\ba1c\b)', 3, 20 ),
			'insulina'    => array( 'insulina(?: en ayunas| basal| serica)?', 0.5, 300 ),
			'tg'          => array( '(?:trigliceridos|triglycerides)', 20, 3000 ),
			'hdl'         => array( '(?<!no-)(?<!no )(?:colesterol )?hdl(?:-?c)?', 10, 150 ),
			'ldl'         => array( '(?:colesterol )?ldl(?:-?c)?', 10, 400 ),
			'alt'         => array( '(?:\balt\b|\btgp\b|alanina aminotransferasa)', 3, 1000 ),
			'ast'         => array( '(?:\bast\b|\btgo\b|aspartato aminotransferasa)', 3, 1000 ),
			'ggt'         => array( '(?:\bggt\b|gamma ?-?gt\b|gamma ?glutamil ?transferasa|gamma ?glutamil ?transpeptidasa)', 3, 2000 ),
			'plaquetas'   => array( '(?:plaquetas|recuento de plaquetas|platelets|\bplt\b)', 20, 2000000 ),
			'creatinina'  => array( '(?<!\/)(?<!\/ )(?:creatinina|creatinine)(?! en orina)(?!\s*\/)(?: serica| en sangre)?', 0.2, 1500 ),
			'acido_urico' => array( '(?:acido urico|uric acid)', 1, 20 ),
			'tsh'         => array( '\btsh\b', 0.01, 100 ),
			't4l'         => array( '(?:t4 libre|\bft4\b|free t4|tiroxina libre)', 0.1, 10 ),
			'vitd'        => array( '(?:25-?oh vitamina d|25-?hidroxi ?vitamina d|vitamina d(?: total)?(?: 25-?oh)?|25-?oh-?d\b)', 3, 250 ),
			'b12'         => array( '(?:vitamina b12|cobalamina)', 50, 3000 ),
			'ferritina'   => array( '(?:ferritina|ferritin)', 1, 5000 ),
			'pcr'         => array( '(?:\bpcr\b|proteina c reactiva)(?: ultrasensible| us\b| hs\b| de alta sensibilidad)?', 0, 300 ),
			'cortisol'    => array( 'cortisol[^\d]*(?:tras|post|despues de)\s*1\s*mg\s*de\s*dexametasona', 0, 50 ),
			'leptina'     => array( 'leptina', 0, 300 ),
			'albuminuria' => array( '(?:cociente albumina\/creatinina(?: en orina)?|albumina\/creatinina|microalbuminuria)', 0, 3000 ),
			// Body.
			'peso'        => array( '\bpeso\b(?! maximo)(?: actual| corporal)?', 25, 400 ),
			'talla'       => array( '(?:\btalla\b|estatura)', 100, 230, true ),
			'cintura'     => array( '(?:perimetro de )?\bcintura\b(?!\s*\/)', 40, 250 ),
			'cadera'      => array( '(?<!\/)(?:perimetro de )?\bcadera\b', 50, 250 ),
			'cuello'      => array( '(?:perimetro de )?\bcuello\b', 20, 70 ),
			'grasa'       => array( '(?:grasa corporal|porcentaje de grasa|% de grasa)', 3, 75 ),
			'musculo'     => array( '(?:masa muscular(?: esqueletica)?|masa magra)', 5, 120 ),
			'visceral'    => array( 'grasa visceral(?: nivel)?', 1, 60 ),
			'fc'          => array( 'frecuencia cardiaca(?: en reposo)?', 35, 160 ),
			'marcha6'     => array( '(?:marcha de 6 minutos|caminata de 6 minutos|\b6mwt\b|prueba de marcha)', 50, 1000 ),
			'silla30'     => array( '(?:levantarse de la silla(?: en)? 30 ?s(?:egundos)?|sentarse y levantarse(?: 30 ?s)?|chair stand)', 0, 60 ),
			'dinamometria'=> array( '(?:dinamometria(?: de mano)?|fuerza de prension)', 3, 90 ),
			'flexibilidad'=> array( '(?:flexibilidad|sit and reach)', -40, 60 ),
			'equilibrio'  => array( '(?:equilibrio monopodal|equilibrio sobre un pie|equilibrio)', 0, 300 ),
			// Psychology.
			'bes'         => array( '\bbes\b', 0, 46 ),
			'phq9_9'      => array( 'phq-?9 (?:item|pregunta|reactivo) 9', 0, 3 ),
			'phq9'        => array( 'phq-?9(?! (?:item|pregunta|reactivo))', 0, 27 ),
			'gad7'        => array( 'gad-?7', 0, 21 ),
			'tfeq_r'      => array( 'tfeq(?:-?r ?18)? restriccion(?: cognitiva)?', 0, 100 ),
			'tfeq_d'      => array( 'tfeq(?:-?r ?18)? descontrol(?: alimentario| al comer)?', 0, 100 ),
			'tfeq_e'      => array( 'tfeq(?:-?r ?18)? comer(?: emocional)?', 0, 100 ),
			'psqi'        => array( '\bpsqi\b', 0, 21 ),
			'rosenberg'   => array( 'rosenberg', 0, 40 ),
			'stopbang'    => array( 'stop-?bang', 0, 8 ),
			'iwqol'       => array( 'iwqol(?:-?lite)?', 0, 100 ),
			'motivacion'  => array( 'motivacion(?: para el cambio)?', 0, 10 ),
		);
	}

	public static function norm( $s ) {
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		$s = strtr( $s, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'à' => 'a', 'è' => 'e', 'ò' => 'o', '·' => ' ', '–' => '-', '—' => '-', ' ' => ' ', ' ' => ' ' ) );
		// Subset fonts can map symbols to private-use code points: between letters or digits it was a hyphen or a
		// similar joiner (PHQ-9, c.105C>A); anywhere else it is dropped.
		$s = preg_replace( '/(?<=[a-z0-9])[\x{E000}-\x{F8FF}](?=[a-z0-9])/u', '-', $s );
		// Glued to a number after a space it was a sign (+ or −) that cannot be told apart: marked «±» for review.
		$s = preg_replace( '/(?<=^|\s)[\x{E000}-\x{F8FF}](?=\d)/u', '±', $s );
		$s = preg_replace( '/[\x{E000}-\x{F8FF}]/u', ' ', $s );
		return trim( preg_replace( '/[ \t]+/', ' ', $s ) );
	}

	public static function num( $s ) {
		$s = str_replace( '−', '-', $s );
		if ( preg_match( '/^[+\-]?\d{1,3}(?:\.\d{3})+$/', $s ) ) {
			$s = str_replace( '.', '', $s );
		}
		return (float) str_replace( ',', '.', $s );
	}

	/**
	 * Parses the text. Returns key => value (raw schema value: number, option key, Y-m-d date or text).
	 */
	/** Fields whose sign was unreadable in the last parse (the team checks them against the PDF). */
	public static $unsure = array();

	public static function parse( $text, $type = '' ) {
		self::$unsure = array();
		$lines = array_values( array_filter( array_map( array( __CLASS__, 'norm' ), preg_split( '/\r\n|\r|\n/', (string) $text ) ), 'strlen' ) );
		$secs  = self::sections_for( $type );
		$want  = array();
		foreach ( Magen_Fit_Schema::fields() as $k => $f ) {
			if ( in_array( $f[0], $secs, true ) ) {
				$want[ $k ] = true;
			}
		}
		$out = array();
		foreach ( self::rules() as $k => $r ) {
			if ( empty( $want[ $k ] ) ) {
				continue;
			}
			foreach ( $lines as $n => $line ) {
				if ( ! preg_match( '/' . $r[0] . '/u', $line, $m, PREG_OFFSET_CAPTURE ) ) {
					continue;
				}
				$rest = substr( $line, $m[0][1] + strlen( $m[0][0] ) );
				$sign = preg_match( '/^[^\d]*±/u', $rest );
				$rest = str_replace( '±', '', $rest );
				$v    = null;
				if ( preg_match( '/^' . self::GAP . self::N . '(.*)$/u', $rest, $x ) ) {
					$v    = self::num( $x[1] );
					$unit = $x[2];
				} elseif ( ! empty( $r[3] ) && isset( $lines[ $n + 1 ] ) && preg_match( '/^' . self::GAP . self::N . '(.*)$/u', $lines[ $n + 1 ], $x ) ) {
					$v    = self::num( $x[1] );
					$unit = $x[2];
				}
				if ( null === $v ) {
					continue;
				}
				$v = self::convert( $k, $v, $unit );
				if ( $v >= $r[1] && $v <= $r[2] ) {
					$out[ $k ] = $v;
					if ( $sign && $r[1] < 0 ) {
						self::$unsure[ $k ] = true;
					}
					break;
				}
			}
		}
		$all = implode( "\n", $lines );
		self::specials( $all, $lines, $want, $out );
		return $out;
	}

	/** SI units to the units of the Informe FIT. */
	private static function convert( $k, $v, $unit ) {
		$u = substr( trim( $unit ), 0, 14 );
		if ( 0 === strpos( $u, 'mmol/l' ) ) {
			$f = array( 'glucosa' => 18.016, 'tg' => 88.57, 'hdl' => 38.67, 'ldl' => 38.67 );
			if ( isset( $f[ $k ] ) ) {
				return round( $v * $f[ $k ], 1 );
			}
		}
		if ( 'hba1c' === $k && 0 === strpos( $u, 'mmol/mol' ) ) {
			return round( $v / 10.929 + 2.15, 1 );
		}
		if ( 'creatinina' === $k && ( 0 === strpos( $u, 'umol' ) || 0 === strpos( $u, 'µmol' ) ) ) {
			return round( $v / 88.4, 2 );
		}
		if ( 'acido_urico' === $k && ( 0 === strpos( $u, 'umol' ) || 0 === strpos( $u, 'µmol' ) ) ) {
			return round( $v / 59.48, 1 );
		}
		if ( 'vitd' === $k && 0 === strpos( $u, 'nmol' ) ) {
			return round( $v / 2.496, 1 );
		}
		if ( 'plaquetas' === $k && $v >= 1000 ) {
			return round( $v / 1000 );
		}
		if ( 'talla' === $k && $v < 3 ) {
			return round( $v * 100 );
		}
		return $v;
	}

	private static function specials( $all, $lines, $want, &$out ) {
		// Patient.
		if ( ! empty( $want['sexo'] ) && preg_match( '/\b(femenino|masculino|mujer|hombre)\b/u', $all, $m ) ) {
			$out['sexo'] = in_array( $m[1], array( 'femenino', 'mujer' ), true ) ? 'F' : 'M';
		}
		if ( ! empty( $want['nacimiento'] ) ) {
			foreach ( $lines as $n => $l ) {
				if ( false === strpos( $l, 'nacimiento' ) ) {
					continue;
				}
				foreach ( array( $l, $lines[ $n + 1 ] ?? '' ) as $c ) {
					if ( preg_match_all( '/\b(\d{1,2})[\/.-](\d{1,2})[\/.-](19\d\d|20\d\d)\b/', $c, $mm, PREG_SET_ORDER ) ) {
						$d = end( $mm );
						$out['nacimiento'] = sprintf( '%04d-%02d-%02d', $d[3], $d[2], $d[1] );
						break 2;
					}
				}
			}
		}
		// Blood pressure: 134/86 mmHg.
		if ( ! empty( $want['pas'] ) && preg_match( '/\b(\d{2,3})\s*\/\s*(\d{2,3})\s*mm ?hg/u', $all, $m ) && $m[1] >= 70 && $m[1] <= 260 ) {
			$out['pas'] = (int) $m[1];
			$out['pad'] = (int) $m[2];
		}
		if ( ! empty( $want['fc'] ) && ! isset( $out['fc'] ) ) {
			foreach ( $lines as $l ) {
				if ( preg_match( '/^(\d{2,3})\s*lpm\b/u', $l, $m ) && $m[1] >= 35 && $m[1] <= 160 ) {
					$out['fc'] = (int) $m[1];
					break;
				}
			}
		}
		if ( ! empty( $want['pasos'] ) ) {
			if ( preg_match( '/\b(\d{1,2}\.\d{3}|\d{3,5})\s*pasos/u', $all, $m ) ) {
				$out['pasos'] = (int) str_replace( '.', '', $m[1] );
			} else {
				foreach ( $lines as $n => $l ) {
					if ( $n && preg_match( '/^pasos\b/u', $l ) && preg_match( '/\b(\d{1,2}\.\d{3})\b/u', $lines[ $n - 1 ], $m ) ) {
						$out['pasos'] = (int) str_replace( '.', '', $m[1] );
						break;
					}
				}
			}
		}
		if ( ! empty( $want['etapa'] ) && preg_match( '/\b(precontemplacion|contemplacion|preparacion|accion|mantenimiento)\b[^\n]{0,4}\(?prochaska\)?|etapa de cambio[^\n]*?\b(precontemplacion|contemplacion|preparacion|accion|mantenimiento)\b/u', $all, $m ) ) {
			$e = $m[1] ? $m[1] : $m[2];
			$out['etapa'] = array( 'precontemplacion' => 'pre', 'contemplacion' => 'con', 'preparacion' => 'prep', 'accion' => 'acc', 'mantenimiento' => 'man' )[ $e ];
		}
		if ( ! empty( $want['tca'] ) && preg_match( '/\bsin tca\b/u', $all ) ) {
			$out['tca'] = '0';
		}
		// Genetics.
		if ( empty( $want['gen_resultado'] ) ) {
			return;
		}
		if ( preg_match( '/\bexoma\b/u', $all ) ) {
			$out['gen_panel'] = 'exoma';
		} elseif ( preg_match( '/\bpanel\b/u', $all ) ) {
			$out['gen_panel'] = 'panel';
		}
		$genes = array_diff( array_keys( Magen_Fit_Schema::genes() ), array( '', 'OTRO', 'BBS' ) );
		$vline = '';
		foreach ( $lines as $n => $l ) {
			if ( preg_match( '/\bc\.[-*]?\d+[^\s]*/u', $l ) ) {
				$vline = $l;
				break;
			}
		}
		if ( $vline ) {
			$raw = '';
			foreach ( preg_split( '/\r\n|\n/', $all ) as $l ) {
				if ( $l === $vline ) {
					$raw = $l;
				}
			}
			if ( preg_match( '/\b(' . implode( '|', array_map( 'strtolower', $genes ) ) . ')\b/u', $vline, $g ) ) {
				$out['gen_gen'] = strtoupper( $g[1] );
			} elseif ( preg_match( '/\bbbs\d+\b/u', $vline ) ) {
				$out['gen_gen'] = 'BBS';
			} elseif ( preg_match( '/^([a-z0-9]{2,8})\b/u', $vline ) ) {
				$out['gen_gen'] = 'OTRO';
			}
			// Some PDFs lose symbols when read (c.105CA, p.Tyr35Ter)): put them back.
			$vline = preg_replace( '/\bc\.([-*]?\d+(?:[+-]\d+)?)([acgt])\s?[->]?\s?([acgt])\b/u', 'c.$1$2>$3', $vline );
			$vline = preg_replace( '/\bp\.\s?\(?\s?([a-z]{3}\d+[a-z*=]{0,4}(?:fs\*?\d*)?)\)?/u', 'p.($1)', $vline );
			if ( preg_match( '/(nm_\d+(?:\.\d+)?)?\s*:?\s*(c\.[^\s]+)(?:\s+(p\.\(?[a-z0-9*=_]+\)?))?/iu', $vline, $v ) ) {
				$out['gen_variante'] = trim( ( $v[1] ? strtoupper( substr( $v[1], 0, 2 ) ) . substr( $v[1], 2 ) . ':' : '' ) . self::hgvs_case( $v[2] ) . ( ! empty( $v[3] ) ? ' ' . self::hgvs_case( $v[3] ) : '' ) );
			}
			$z = array( 'heterocigota compuesta' => 'comp', 'heterocigoto compuesto' => 'comp', 'hemicigot' => 'hemi', 'homocigot' => 'hom', 'heterocigot' => 'het', 'heterocigosis' => 'het', 'homocigosis' => 'hom' );
			foreach ( $z as $w => $c ) {
				if ( false !== strpos( $vline, $w ) ) {
					$out['gen_cigosidad'] = $c;
					break;
				}
			}
			if ( preg_match( '/probablemente patogenica|likely pathogenic/u', $vline ) ) {
				$out['gen_resultado'] = 'ppat';
			} elseif ( preg_match( '/patogenica|pathogenic/u', $vline ) ) {
				$out['gen_resultado'] = 'pat';
			} elseif ( preg_match( '/significado incierto|\bvus\b|incierta/u', $vline ) ) {
				$out['gen_resultado'] = 'vus';
			}
		}
		if ( empty( $out['gen_resultado'] ) && preg_match( '/resultado:?\s*(negativo|no se detectaron|no se identificaron)/u', $all ) ) {
			$out['gen_resultado'] = 'neg';
		}
		if ( preg_match( '/no se realizo mlpa|mlpa:? no realizad/u', $all ) ) {
			$out['gen_mlpa'] = 'nr';
		} elseif ( preg_match( '/(?:15q11|prader).{0,60}(?:compatible|positiv|alterad)/u', $all ) ) {
			$out['gen_mlpa'] = 'pws';
		}
		if ( preg_match( '/\b(fto|mc4r|tmem18|gnpda2)\s+(rs\d+)\s+([acgt])\s*\/\s*([acgt])\b/u', $all, $p ) ) {
			$out['gen_poligenico'] = strtoupper( $p[1] ) . ' ' . $p[2] . ' ' . strtoupper( $p[3] . '/' . $p[4] );
		}
	}

	/** Restores the usual case of an HGVS string after the text was lower-cased: c.105C>A, p.(Tyr35Ter). */
	private static function hgvs_case( $s ) {
		if ( 0 === strpos( $s, 'c.' ) ) {
			return 'c.' . strtoupper( substr( $s, 2 ) );
		}
		return preg_replace_callback( '/[a-z]{3}/', function ( $m ) {
			return ucfirst( $m[0] );
		}, $s );
	}

	/** Proposal for the review screen: key, label, unit, current and found values (shown). */
	public static function proposal( $found, $profile ) {
		$fields = Magen_Fit_Schema::fields();
		$rows   = array();
		foreach ( $found as $k => $v ) {
			if ( ! isset( $fields[ $k ] ) ) {
				continue;
			}
			$f   = $fields[ $k ];
			$cur = $profile[ $k ] ?? '';
			$rows[] = array(
				'key'     => $k,
				'section' => Magen_Fit_Schema::sections()[ $f[0] ][0],
				'label'   => $f[1],
				'unit'    => is_array( $f[3] ) ? '' : $f[3],
				'value'   => (string) $v,
				'shown'   => Magen_Fit_Schema::display( $k, $v ),
				'current' => '' === (string) $cur ? '' : Magen_Fit_Schema::display( $k, $cur ),
				'sign'    => ! empty( self::$unsure[ $k ] ),
				'same'    => (string) $cur === (string) $v || ( is_numeric( $cur ) && is_numeric( $v ) && abs( $cur - $v ) < 0.0001 ),
			);
		}
		return $rows;
	}
}
