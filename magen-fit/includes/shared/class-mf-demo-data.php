<?php
/**
 * Fictitious demo patient (MF-FIT-0001) with a full Informe FIT, control visits and 4 weeks of check-ins.
 * Lab: Helixora Diagnostics (fictitious, as in the Magen Fold demos). Every name here is invented.
 * Shared file: identical copy in MAGEN Fit and MAGEN Fit Hub.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Demo_Data {

	const CODE  = 'MF-FIT-0001';
	const START = '2026-11-16';

	public static function profile() {
		return array(
			'codigo' => self::CODE, 'nombre' => 'Valentina Rojas', 'sexo' => 'F', 'nacimiento' => '1992-05-08',
			'ocupacion' => 'Contadora, oficina de 8:00 a 17:00',
			'objetivo' => 'Tener energía para jugar con mi hija y dejar de sentir que la comida me controla',
			'edad_inicio' => 4, 'hiperfagia' => '2', 'familia' => 'Madre con obesidad grado II y diabetes tipo 2. Abuelo materno con obesidad grave desde joven. Sin consanguinidad conocida.',
			'peso_maximo' => 101.2, 'intentos' => "Dieta cetogénica (2021): −9 kg en 3 meses y recuperó 11 kg.\nAyuno intermitente (2023): abandonó por atracones nocturnos.\nNunca tuvo tratamiento médico ni psicológico para el peso.",
			'diabetes' => 'pre', 'hta' => '0', 'apnea' => '0', 'higado' => '1', 'sop' => '0', 'articular' => 'rodilla', 'cardio' => '0', 'embarazo' => '0', 'tca' => '0', 'pancreatitis' => '0', 'men2' => '0', 'depresion_tto' => '0',
			'medicacion' => 'Anticonceptivo oral combinado.', 'alergias' => 'Ninguna conocida', 'bariatrica' => '0',
			'talla' => 164, 'peso' => 98.4, 'cintura' => 104, 'cadera' => 121, 'cuello' => 36, 'grasa' => 44.5, 'musculo' => 29.8, 'visceral' => 12, 'pas' => 134, 'pad' => 86, 'fc' => 82,
			'glucosa' => 104, 'hba1c' => 5.9, 'insulina' => 18.2, 'tg' => 186, 'hdl' => 41, 'ldl' => 128, 'alt' => 48, 'ast' => 36, 'ggt' => 52, 'plaquetas' => 262, 'creatinina' => 0.74, 'acido_urico' => 6.4, 'tsh' => 2.4, 't4l' => 1.2, 'vitd' => 18, 'b12' => 412, 'ferritina' => 46, 'pcr' => 4.8, 'cortisol' => 1.1, 'leptina' => 48.5, 'albuminuria' => 12,
			'gen_panel' => 'panel', 'gen_resultado' => 'pat', 'gen_gen' => 'MC4R', 'gen_variante' => 'NM_005912.3:c.105C>A p.(Tyr35Ter)', 'gen_cigosidad' => 'het', 'gen_mlpa' => 'nr', 'gen_hipotalamica' => '0',
			'gen_poligenico' => 'FTO rs9939609 A/A (riesgo aumentado, efecto pequeño)',
			'gen_notas' => 'Helixora Diagnostics, panel NGS de obesidad monogénica (52 genes), HXD-2026-1187, 10-nov-2026. Variante sin sentido en MC4R, clasificada patogénica (ACMG PVS1, PS4, PM2).',
			'pasos' => 4200, 'marcha6' => 432, 'silla30' => 11, 'dinamometria' => 24, 'flexibilidad' => 4, 'equilibrio' => 18, 'actividad' => 'sed', 'preferencia' => 'baile', 'dias' => 4, 'minutos' => 45,
			'limitaciones' => 'Dolor leve en rodilla derecha al subir escaleras (2/10). Sin lesiones.',
			'bes' => 21, 'phq9' => 8, 'phq9_9' => 0, 'gad7' => 7, 'tfeq_r' => 39, 'tfeq_d' => 66, 'tfeq_e' => 72, 'psqi' => 9, 'rosenberg' => 23, 'motivacion' => 8, 'etapa' => 'prep', 'stopbang' => 2, 'iwqol' => 58,
			'psico_notas' => 'Come de más por la noche tras días de estrés laboral. Creencia: «si no lo hago perfecto, no sirve». Gran recurso: su hija de 6 años y su disciplina en el trabajo.',
			'comidas' => 3, 'patron' => 'omni', 'no_gusta' => 'Hígado, berenjena', 'alergia_alim' => 'Ninguna', 'turno' => 'dia', 'agua' => 1, 'alcohol' => 2, 'azucaradas' => 2, 'sueno' => 6, 'fuera' => 3, 'cocina' => 'Ella misma; su pareja los fines de semana', 'presupuesto' => 'medio',
			'recordatorio' => "Desayuno 7:00: café con azúcar y 2 galletas.\nAlmuerzo 13:00: arroz, pollo frito, refresco.\n17:30: pan dulce.\nCena 21:00: 2 arepas con queso amarillo y jamón; después, chocolate.",
			'endocrino' => 'Dra. Mariana Lugo · Endocrinología (demo)', 'nutricionista' => 'Lic. Daniela Pérez · Nutrición clínica (demo)', 'psicologo' => 'Psic. Andrés Salas · Psicología y PNL (demo)', 'entrenador' => 'Carlos Méndez · Entrenamiento para la pérdida de peso (demo)',
			'inicio_plan' => self::START, 'proxima_cita' => '2026-12-14',
			'mensaje' => '¡Valentina, cuatro semanas de constancia! Mañana hacemos el control del mes y preparamos tu plan 2. Trae tu diario de antojos.',
		);
	}

	public static function visits() {
		return array(
			array( 'date' => '2026-11-14', 'peso' => 98.4, 'cintura' => 104, 'grasa' => 44.5, 'musculo' => 29.8, 'pas' => 134, 'pad' => 86, 'nota' => 'Evaluación inicial' ),
			array( 'date' => '2026-11-30', 'peso' => 96.7, 'cintura' => 102, 'grasa' => 43.8, 'musculo' => 29.7, 'pas' => 128, 'pad' => 83, 'nota' => 'Control quincenal. Semaglutida 0,25 mg bien tolerada.' ),
			array( 'date' => '2026-12-12', 'peso' => 95.3, 'cintura' => 100.5, 'grasa' => 43.0, 'musculo' => 29.8, 'pas' => 124, 'pad' => 80, 'nota' => 'Control previo al mensual.' ),
		);
	}

	/** Physician decisions and notes per section (what the team wrote when validating). */
	public static function notes() {
		return array(
			'medicina'  => "Semaglutida subcutánea 0,25 mg semanal durante 4 semanas; si hay buena tolerancia, 0,5 mg en el mes 2 (escalada hasta 2,4 mg).\nVitamina D3: 50.000 UI semanales por 8 semanas y luego 2.000 UI/día.\nAnticonceptivo oral: sin cambios (semaglutida no interfiere de forma relevante; con tirzepatida habría que añadir método de barrera).\nElastografía hepática no necesaria por ahora (FIB-4 bajo).",
			'nutricion' => 'Cena antes de las 20:00 con proteína; arepa integral pequeña permitida. Sin refrescos: cambiarlos por agua con limón o papelón «cero» los fines de semana. Llevar merienda a la oficina para la crisis de las 17:30.',
			'ejercicio' => 'Le encanta bailar: 2 de las sesiones de cardio pueden ser bailoterapia de bajo impacto. Rodilla: sentadilla a caja alta, sin saltos. Repetir pruebas en la semana 4.',
			'mente'     => 'Trabajar el «todo o nada»: un día malo no borra el progreso. Anclaje con su hija como imagen de logro. Ola del antojo a las 21:00, que es su hora crítica.',
		);
	}

	public static function signs() {
		$p = self::profile();
		return array(
			'medicina'  => array( 'name' => $p['endocrino'], 'at' => '2026-11-15' ),
			'nutricion' => array( 'name' => $p['nutricionista'], 'at' => '2026-11-15' ),
			'ejercicio' => array( 'name' => $p['entrenador'], 'at' => '2026-11-15' ),
			'mente'     => array( 'name' => $p['psicologo'], 'at' => '2026-11-15' ),
		);
	}

	/** 28 days of check-ins, deterministic. Weight drifts from 98.4 to ~95.3 kg. */
	public static function checkins( $until = '2026-12-13' ) {
		mt_srand( 1985 );
		$rows = array();
		$skip = array( '2026-11-22', '2026-12-01' );
		$plan = array( 'F', 'A', 'M', 'F', 'A', 'L', 'D' ); // Mon..Sun as in the engine.
		for ( $d = 0; $d < 28; $d++ ) {
			$day = gmdate( 'Y-m-d', strtotime( self::START . ' +' . $d . ' days' ) );
			if ( $day > $until ) {
				break;
			}
			if ( in_array( $day, $skip, true ) ) {
				continue;
			}
			$dow   = (int) gmdate( 'N', strtotime( $day ) ) - 1;
			$slot  = $plan[ $dow ];
			$prog  = $d / 27;
			$w     = 98.4 - 3.1 * ( 1 - pow( 1 - $prog, 1.3 ) ) + ( mt_rand( -3, 3 ) / 10 );
			$rows[] = array(
				'day'     => $day,
				'weight'  => ( 0 === $d % 2 || $d > 24 ) ? round( $w, 1 ) : null,
				'water'   => min( 12, 8 + (int) round( 3 * $prog ) + mt_rand( -1, 1 ) ),
				'steps'   => (int) ( round( ( 4300 + 4200 * $prog + mt_rand( -700, 900 ) ) / 10 ) * 10 ),
				'meals'   => min( 5, 3 + (int) round( 2 * $prog + mt_rand( -1, 1 ) * 0.4 ) ),
				'workout' => in_array( $slot, array( 'F', 'A', 'M' ), true ) && mt_rand( 0, 9 ) > 1 ? 1 : ( 'L' === $slot ? 1 : 0 ),
				'audio'   => mt_rand( 0, 9 ) > 2 ? 1 : 0,
				'mood'    => min( 5, 3 + (int) round( $prog + mt_rand( 0, 1 ) * 0.6 ) ),
				'sleep'   => round( 6 + 1.2 * $prog + mt_rand( -3, 3 ) / 10, 1 ),
				'note'    => '',
			);
		}
		mt_srand();
		return $rows;
	}
}
