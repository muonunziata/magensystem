<?php
/**
 * Mind program: 4 weekly modules (motivational interviewing, CBT-based eating work, NLP anchoring and reframing,
 * guided relaxation and visualization) plus the scripts of the guided audios. It is motivational support,
 * not a medical or psychiatric treatment.
 * Shared file: identical copy in MAGEN Fit and MAGEN Fit Hub.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Mind {

	public static function program( $p, $fl ) {
		$name = trim( (string) ( $p['nombre'] ?? '' ) );
		$name = $name ? strtok( $name, ' ' ) : '';
		$why  = trim( (string) ( $p['objetivo'] ?? '' ) );
		$w2   = $fl['atracon'] ? array(
			'titulo'   => 'Romper el ciclo del atracón',
			'objetivo' => 'Comer regular cada 3–4 horas, sin alimentos prohibidos, y tener un plan para el momento del impulso.',
			'tecnica'  => 'Terapia cognitivo-conductual para el atracón: registro de comidas sin juicio, comidas regulares y plan de 4 pasos (parar, respirar, nombrar la emoción, elegir una acción).',
			'tarea'    => 'Cada vez que aparezca el impulso: abre el audio «La ola del antojo» y anota del 1 al 10 cuánto bajó.',
			'audio'    => 'ola',
		) : array(
			'titulo'   => 'Hambre real o hambre emocional',
			'objetivo' => 'Distinguir el hambre del cuerpo del antojo emocional y dejar pasar el antojo sin pelear con él.',
			'tecnica'  => 'Escala de hambre del 1 al 10 antes de comer y «surfear el antojo» (mindfulness): el impulso sube, llega a su pico y baja en 10–20 minutos.',
			'tarea'    => 'Antes de cada comida, puntúa tu hambre. Si es menor de 4 y aun así quieres comer, abre «La ola del antojo».',
			'audio'    => 'ola',
		);
		$weeks = array(
			array(
				'semana'   => 1,
				'titulo'   => 'Mi porqué y mi ancla',
				'objetivo' => 'Conectar con el motivo profundo del cambio y crear un ancla de motivación.',
				'tecnica'  => 'Entrevista motivacional (valores y regla de motivación) y anclaje de PNL: revivir un logro pasado y asociarlo a un gesto (pulgar e índice juntos).',
				'tarea'    => 'Escribe tu porqué en una frase y léelo cada mañana. Activa tu ancla antes de comer y antes de entrenar.',
				'audio'    => 'porque',
			),
			array_merge( array( 'semana' => 2 ), $w2 ),
			array(
				'semana'   => 3,
				'titulo'   => 'Mi diálogo interno',
				'objetivo' => 'Cambiar las frases que sabotean por frases que empujan.',
				'tecnica'  => 'Reencuadre de PNL y reestructuración cognitiva: «no puedo» → «estoy aprendiendo»; cambiar las submodalidades del antojo (hacer la imagen pequeña, lejana y en blanco y negro).',
				'tarea'    => 'Atrapa 3 frases negativas al día, escríbelas y reescríbelas. Practica la imagen del antojo que se aleja.',
				'audio'    => $fl['sueno'] ? 'sueno' : 'calma',
			),
			array(
				'semana'   => 4,
				'titulo'   => 'Mi nueva identidad',
				'objetivo' => 'Verse ya como la persona que cuida su cuerpo y preparar el plan ante recaídas.',
				'tecnica'  => 'Visualización del yo futuro (línea del tiempo de PNL) y relajación guiada con sugestiones positivas (autohipnosis).',
				'tarea'    => 'Escucha «Mi yo del futuro» 5 noches. Escribe tu plan si un día sale mal: qué harás al día siguiente.',
				'audio'    => 'futuro',
			),
		);
		$daily = array(
			'Al despertar: lee tu porqué y di tu afirmación del día.',
			'Antes de comer: tres respiraciones lentas y puntúa tu hambre del 1 al 10.',
			'Al terminar el día: anota una cosa que hiciste bien (no importa lo pequeña).',
		);
		if ( $fl['sueno'] ) {
			$daily[] = 'Higiene del sueño: misma hora para dormir, pantallas fuera 1 hora antes, audio «Calma para dormir».';
		}
		$alerts = array();
		if ( $fl['riesgo'] ) {
			$alerts[] = 'Ideas de hacerse daño en el PHQ-9: el psicólogo contacta al paciente en 24 horas y valora derivación urgente. El programa de PNL y relajación no sustituye esa atención.';
		}
		if ( $fl['animo_grave'] ) {
			$alerts[] = 'Depresión moderada-grave: psicoterapia y valoración psiquiátrica antes de cargar objetivos exigentes.';
		}
		if ( $fl['atracon_grave'] ) {
			$alerts[] = 'Trastorno por atracón grave: terapia cognitivo-conductual específica como prioridad.';
		}
		if ( $fl['tca'] ) {
			$alerts[] = 'Antecedente de trastorno alimentario: pesaje solo en consulta, sin conteo estricto de calorías para el paciente.';
		}
		$aff = array(
			'Cada decisión pequeña cuenta y hoy elijo cuidarme.',
			'Mi cuerpo merece respeto, movimiento y buena comida.',
			'No busco perfección: busco constancia.',
			'Siento el hambre, la escucho y elijo con calma.',
			'Soy capaz de hacer cosas difíciles.',
			'Cada día me parezco más a la persona que quiero ser.',
			'Si un día sale mal, mañana vuelvo a empezar sin culpa.',
		);
		if ( $why ) {
			array_unshift( $aff, 'Lo hago por esto: ' . rtrim( $why, '.' ) . '.' );
		}
		return array(
			'semanas'      => $weeks,
			'diario'       => $daily,
			'afirmaciones' => $aff,
			'audios'       => self::audios( $name, $why ),
			'alertas'      => $alerts,
			'enfoque'      => 'Apoyo motivacional basado en entrevista motivacional, terapia cognitivo-conductual, mindfulness y técnicas de PNL (anclaje, reencuadre, visualización). La relajación guiada y la autohipnosis se usan como herramientas de calma y motivación, no como tratamiento médico.',
		);
	}

	/**
	 * Guided audio scripts. «[p]» marks a pause; the player reads them with the browser's voice (no external service).
	 */
	public static function audios( $name = '', $why = '' ) {
		$n   = $name ? $name . ', ' : '';
		$why = $why ? rtrim( $why, '.' ) : 'sentirte bien en tu cuerpo, con energía y salud';
		return array(
			'porque' => array(
				'titulo'  => 'Mi porqué',
				'minutos' => 6,
				'momento' => 'Por la mañana',
				'texto'   => $n . 'busca un lugar cómodo y cierra los ojos si te sientes bien así. [p] Respira profundo por la nariz, contando hasta cuatro. [p] Suelta el aire despacio, contando hasta seis. [p] Otra vez. [p] Y una más, dejando caer los hombros. [p] Ahora piensa en tu porqué: ' . $why . '. [p] Imagina cómo se ve tu vida cuando lo consigues. ¿Dónde estás? ¿Qué llevas puesto? ¿Quién está contigo? [p] Haz esa imagen más grande, más brillante, más cercana. [p] Escucha los sonidos de ese momento. Siente en el pecho la satisfacción de haberlo logrado. [p] Cuando esa sensación esté en su punto más alto, junta suavemente el pulgar y el índice. [p] Mantén el gesto mientras respiras esa emoción. [p] Suelta los dedos. [p] Esta es tu ancla. Cada vez que juntes el pulgar y el índice, esa fuerza volverá contigo: antes de comer, antes de entrenar, cuando dudes. [p] Respira una vez más y abre los ojos cuando quieras. Hoy es un buen día para empezar.',
			),
			'ola' => array(
				'titulo'  => 'La ola del antojo',
				'minutos' => 8,
				'momento' => 'Cuando aparezca el impulso de comer sin hambre',
				'texto'   => $n . 'si estás aquí es porque apareció un antojo. Está bien. No tienes que pelear con él. [p] Siéntate y apoya los pies en el suelo. [p] Respira lento. [p] Ahora observa el antojo como si fuera una ola en el mar. ¿Dónde lo sientes en el cuerpo? ¿En la boca, en el estómago, en el pecho? [p] Ponle un número del uno al diez. [p] Las olas suben, llegan a su punto más alto y después bajan. Siempre bajan. [p] Respira y deja que la ola suba. No haces nada, solo miras. [p] Imagina la comida que deseas y haz esa imagen más pequeña. Aléjala. Quítale el color, déjala en blanco y negro. [p] Fíjate cómo cambia la fuerza del deseo. [p] Pregúntate con cariño: ¿qué necesito de verdad ahora? ¿Descanso? ¿Compañía? ¿Calma? [p] Respira otra vez. Mira la ola: ya empezó a bajar. [p] Ponle un número otra vez. [p] Lo que acabas de hacer es entrenar tu mente. Cada ola que dejas pasar te hace más fuerte. Junta el pulgar y el índice y regálate una palabra amable.',
			),
			'calma' => array(
				'titulo'  => 'Calma y visualización',
				'minutos' => 10,
				'momento' => 'Por la tarde o tras un día difícil',
				'texto'   => $n . 'vamos a soltar la tensión del día. [p] Aprieta fuerte los puños durante cinco segundos… y suelta. [p] Nota la diferencia entre tensión y calma. [p] Ahora eleva los hombros hacia las orejas… y suelta. [p] Aprieta la cara… y suelta. [p] Siente cómo el cuerpo se vuelve pesado y tranquilo. [p] Imagina que bajas una escalera de diez escalones. Con cada escalón te relajas más. Diez… nueve… ocho… [p] siete… seis… cinco… [p] cuatro… tres… dos… uno. [p] Llegas a un lugar donde te sientes a salvo. [p] En este lugar escuchas a tu mente decir frases nuevas: «Estoy aprendiendo». «Elijo con calma». «Mi cuerpo me lo agradece». [p] Repite cada frase por dentro. [p] Ahora sube despacio la escalera, sabiendo que esta calma va contigo. Uno, dos, tres… respira… y abre los ojos.',
			),
			'sueno' => array(
				'titulo'  => 'Calma para dormir',
				'minutos' => 12,
				'momento' => 'En la cama, con la luz apagada',
				'texto'   => $n . 'es hora de descansar. Dormir bien también te ayuda a bajar de peso, porque calma el hambre de mañana. [p] Acuéstate boca arriba y deja los brazos a los lados. [p] Inhala en cuatro tiempos, retén en siete, exhala en ocho. [p] Otra vez. [p] Lleva la atención a los pies y deja que se aflojen. [p] Sube a las piernas, a la cadera, al abdomen… todo se suelta. [p] El pecho sube y baja solo. [p] Los hombros, los brazos, las manos… pesados y tibios. [p] La cara se relaja, la mandíbula se suelta. [p] Imagina que flotas en agua tibia, sostenido, sin esfuerzo. [p] Cada respiración te lleva más hondo en el descanso. [p] Hoy hiciste lo suficiente. Mañana será otro día para cuidarte. [p] Deja que el sueño llegue solo.',
			),
			'futuro' => array(
				'titulo'  => 'Mi yo del futuro',
				'minutos' => 12,
				'momento' => 'Por la noche, 5 días de la semana',
				'texto'   => $n . 'acomódate y cierra los ojos. [p] Respira profundo tres veces y con cada exhalación deja que el cuerpo se haga más pesado. [p] Imagina una línea que sale de ti y va hacia el futuro. [p] Camina por esa línea: un mes… tres meses… seis meses. [p] Detente aquí, seis meses adelante. Ves a tu yo del futuro. [p] Mira cómo se mueve con ligereza, cómo sonríe, qué ropa lleva. Escucha cómo habla de sí mismo. [p] Acércate. Ese futuro yo te mira con orgullo y te dice: «Gracias por no rendirte en los días difíciles». [p] Pregúntale qué hizo para llegar ahí. Escucha la respuesta. [p] Ahora entra en ese cuerpo. Mira a través de sus ojos. Siente la energía, la respiración fácil, la confianza. [p] Junta el pulgar y el índice para guardar esta sensación. [p] Vuelve despacio por la línea del tiempo hasta hoy, trayendo contigo esa certeza: cada día, con cada elección, te acercas. [p] Respira y abre los ojos cuando estés listo.',
			),
		);
	}
}
