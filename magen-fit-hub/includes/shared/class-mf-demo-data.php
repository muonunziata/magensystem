<?php
/**
 * Fictitious demo patients with a full Informe FIT, control visits and 4 weeks of check-ins:
 * 1 = MF-FIT-0001 (with a genetic study, MC4R) and 2 = MF-FIT-0002 (no genetic study: plan from lab, physical and psychological data).
 * Lab: Helixora Diagnostics (fictitious, as in the Magen Fold demos). Every name here is invented.
 * Shared file: identical copy in MAGEN Fit and MAGEN Fit Hub.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Demo_Data {

	const CODE  = 'MF-FIT-0001';
	const CODE2 = 'MF-FIT-0002';
	const START = '2026-11-16';

	public static function code( $n = 1 ) {
		return 2 === (int) $n ? self::CODE2 : self::CODE;
	}

	public static function profile( $n = 1 ) {
		if ( 2 === (int) $n ) {
			return self::profile2();
		}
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

	public static function visits( $n = 1 ) {
		if ( 2 === (int) $n ) {
			return array(
				array( 'date' => '2026-11-14', 'peso' => 108.6, 'cintura' => 114, 'grasa' => 33.8, 'musculo' => 38.5, 'pas' => 138, 'pad' => 88, 'nota' => 'Evaluación inicial' ),
				array( 'date' => '2026-11-30', 'peso' => 106.4, 'cintura' => 111.5, 'grasa' => 33.0, 'musculo' => 38.6, 'pas' => 132, 'pad' => 85, 'nota' => 'Control quincenal. Tirzepatida 2,5 mg bien tolerada.' ),
				array( 'date' => '2026-12-12', 'peso' => 104.7, 'cintura' => 109.5, 'grasa' => 32.4, 'musculo' => 38.6, 'pas' => 128, 'pad' => 82, 'nota' => 'Control previo al mensual. Ronca menos, según su esposa.' ),
			);
		}
		return array(
			array( 'date' => '2026-11-14', 'peso' => 98.4, 'cintura' => 104, 'grasa' => 44.5, 'musculo' => 29.8, 'pas' => 134, 'pad' => 86, 'nota' => 'Evaluación inicial' ),
			array( 'date' => '2026-11-30', 'peso' => 96.7, 'cintura' => 102, 'grasa' => 43.8, 'musculo' => 29.7, 'pas' => 128, 'pad' => 83, 'nota' => 'Control quincenal. Semaglutida 0,25 mg bien tolerada.' ),
			array( 'date' => '2026-12-12', 'peso' => 95.3, 'cintura' => 100.5, 'grasa' => 43.0, 'musculo' => 29.8, 'pas' => 124, 'pad' => 80, 'nota' => 'Control previo al mensual.' ),
		);
	}

	/** Physician decisions and notes per section (what the team wrote when validating). */
	public static function notes( $n = 1 ) {
		if ( 2 === (int) $n ) {
			return array(
				'medicina'  => "Tirzepatida 2,5 mg semanal durante 4 semanas; luego 5 mg si hay buena tolerancia.\nLosartán 50 mg: sin cambios; controlar tensión en casa 3 veces por semana.\nVitamina D3 2.000 UI/día.\nPolisomnografía para confirmar la apnea (STOP-BANG 6).",
				'nutricion' => 'Lleva almuerzo y merienda en el carro para no picar en la calle. Cena ligera antes de las 20:30. Sodio bajo por la tensión: sin cubitos ni embutidos.',
				'ejercicio' => 'Bicicleta fija en casa 3 días y caminata el fin de semana. Fuerza 2 días. Meta del mes 2: volver al fútbol suave con sus amigos.',
				'mente'     => 'Come rápido y sin hambre real al volver del trabajo: pausa de 3 respiraciones y comer sentado, sin pantalla. Su motivo: su salud y sus hijos.',
			);
		}
		return array(
			'medicina'  => "Semaglutida subcutánea 0,25 mg semanal durante 4 semanas; si hay buena tolerancia, 0,5 mg en el mes 2 (escalada hasta 2,4 mg).\nVitamina D3: 50.000 UI semanales por 8 semanas y luego 2.000 UI/día.\nAnticonceptivo oral: sin cambios (semaglutida no interfiere de forma relevante; con tirzepatida habría que añadir método de barrera).\nElastografía hepática no necesaria por ahora (FIB-4 bajo).",
			'nutricion' => 'Cena antes de las 20:00 con proteína; arepa integral pequeña permitida. Sin refrescos: cambiarlos por agua con limón o papelón «cero» los fines de semana. Llevar merienda a la oficina para la crisis de las 17:30.',
			'ejercicio' => 'Le encanta bailar: 2 de las sesiones de cardio pueden ser bailoterapia de bajo impacto. Rodilla: sentadilla a caja alta, sin saltos. Repetir pruebas en la semana 4.',
			'mente'     => 'Trabajar el «todo o nada»: un día malo no borra el progreso. Anclaje con su hija como imagen de logro. Ola del antojo a las 21:00, que es su hora crítica.',
		);
	}

	public static function signs( $n = 1 ) {
		$p = self::profile( $n );
		return array(
			'medicina'  => array( 'name' => $p['endocrino'], 'at' => '2026-11-15' ),
			'nutricion' => array( 'name' => $p['nutricionista'], 'at' => '2026-11-15' ),
			'ejercicio' => array( 'name' => $p['entrenador'], 'at' => '2026-11-15' ),
			'mente'     => array( 'name' => $p['psicologo'], 'at' => '2026-11-15' ),
		);
	}

	/** 28 days of check-ins, deterministic. Weight drifts from 98.4 to ~95.3 kg. */
	public static function checkins( $until = '2026-12-13', $n = 1 ) {
		$two = 2 === (int) $n;
		mt_srand( $two ? 2026 : 1985 );
		$rows = array();
		$skip = $two ? array( '2026-11-21', '2026-11-28', '2026-12-05' ) : array( '2026-11-22', '2026-12-01' );
		$w0   = $two ? 108.6 : 98.4;
		$loss = $two ? 3.9 : 3.1;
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
			$w     = $w0 - $loss * ( 1 - pow( 1 - $prog, 1.3 ) ) + ( mt_rand( -3, 3 ) / 10 );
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

	/** Second demo: adult-onset obesity, hypertension and sleep apnea, no genetic study (not indicated). */
	private static function profile2() {
		return array(
			'codigo' => self::CODE2, 'nombre' => 'Daniel Gómez', 'sexo' => 'M', 'nacimiento' => '1981-03-22',
			'ocupacion' => 'Gerente de ventas; maneja buena parte del día, horario variable',
			'objetivo' => 'Bajar la tensión, dormir sin roncar y volver a jugar fútbol con mis amigos',
			'edad_inicio' => 28, 'hiperfagia' => '0', 'familia' => 'Padre hipertenso, infarto a los 58 años. Madre con diabetes tipo 2. Nadie con obesidad desde la infancia.',
			'peso_maximo' => 112, 'intentos' => "Gimnasio (2022): −5 kg; lo dejó a los 2 meses por el trabajo.\nNunca tuvo tratamiento médico para el peso.",
			'diabetes' => 'pre', 'hta' => '1', 'apnea' => '1', 'higado' => '1', 'sop' => '0', 'articular' => 'no', 'cardio' => '0', 'embarazo' => '0', 'tca' => '0', 'pancreatitis' => '0', 'men2' => '0', 'depresion_tto' => '0',
			'medicacion' => 'Losartán 50 mg al día.', 'alergias' => 'Ninguna conocida', 'bariatrica' => '0',
			'talla' => 176, 'peso' => 108.6, 'cintura' => 114, 'cadera' => 112, 'cuello' => 44, 'grasa' => 33.8, 'musculo' => 38.5, 'visceral' => 16, 'pas' => 138, 'pad' => 88, 'fc' => 78,
			'glucosa' => 109, 'hba1c' => 6.0, 'insulina' => 21.5, 'tg' => 212, 'hdl' => 36, 'ldl' => 141, 'alt' => 56, 'ast' => 41, 'ggt' => 68, 'plaquetas' => 231, 'creatinina' => 1.02, 'acido_urico' => 7.8, 'tsh' => 1.9, 't4l' => 1.3, 'vitd' => 22, 'b12' => 390, 'ferritina' => 260, 'pcr' => 3.6, 'albuminuria' => 18,
			'gen_panel' => 'no', 'gen_resultado' => 'na', 'gen_gen' => '', 'gen_variante' => '', 'gen_cigosidad' => '', 'gen_mlpa' => 'nr', 'gen_hipotalamica' => '0', 'gen_poligenico' => '',
			'gen_notas' => 'Sin estudio genético: inicio en la edad adulta, sin hiperfagia ni rasgos de síndrome. El plan se arma con el laboratorio y las evaluaciones física y psicológica.',
			'pasos' => 3800, 'marcha6' => 470, 'silla30' => 13, 'dinamometria' => 41, 'flexibilidad' => -2, 'equilibrio' => 22, 'actividad' => 'sed', 'preferencia' => 'bici', 'dias' => 4, 'minutos' => 40,
			'limitaciones' => 'Sin lesiones. Ronca y se levanta cansado.',
			'bes' => 9, 'phq9' => 5, 'phq9_9' => 0, 'gad7' => 6, 'tfeq_r' => 33, 'tfeq_d' => 45, 'tfeq_e' => 38, 'psqi' => 10, 'rosenberg' => 29, 'motivacion' => 7, 'etapa' => 'prep', 'stopbang' => 6, 'iwqol' => 66,
			'psico_notas' => 'Come rápido y tarde por el trabajo; pica en el carro entre visitas. Motivación fuerte: el infarto de su padre y sus dos hijos.',
			'comidas' => 2, 'patron' => 'omni', 'no_gusta' => 'Pescado', 'alergia_alim' => 'Ninguna', 'turno' => 'dia', 'agua' => 0.8, 'alcohol' => 6, 'azucaradas' => 1, 'sueno' => 6, 'fuera' => 6, 'cocina' => 'Su esposa entre semana; él los domingos', 'presupuesto' => 'medio',
			'recordatorio' => "Desayuno: solo café.\n11:00: empanada y malta en la calle.\nAlmuerzo 15:00: pabellón con tajadas.\nCena 21:30: pasta o sándwich, 2 cervezas los fines de semana.",
			'endocrino' => 'Dra. Mariana Lugo · Endocrinología (demo)', 'nutricionista' => 'Lic. Daniela Pérez · Nutrición clínica (demo)', 'psicologo' => 'Psic. Andrés Salas · Psicología y PNL (demo)', 'entrenador' => 'Carlos Méndez · Entrenamiento para la pérdida de peso (demo)',
			'inicio_plan' => self::START, 'proxima_cita' => '2026-12-15',
			'mensaje' => '¡Daniel, casi 4 kg menos y la tensión bajando! El martes hacemos el control del mes y armamos tu plan 2.',
		);
	}
}
