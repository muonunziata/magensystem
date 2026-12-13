<?php
/**
 * Informe FIT: every data point the team loads for a patient, with its unit, reference and why it is asked.
 * The staff form, the printable Informe FIT and the plan engine all read this single list.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Schema {

	/** Monogenic obesity genes (leptin–melanocortin pathway and syndromes) offered in the genetics section. */
	public static function genes() {
		return array(
			''       => '—',
			'MC4R'   => 'MC4R (receptor de melanocortina 4)',
			'POMC'   => 'POMC (proopiomelanocortina)',
			'PCSK1'  => 'PCSK1 (proconvertasa 1)',
			'LEPR'   => 'LEPR (receptor de leptina)',
			'LEP'    => 'LEP (leptina)',
			'BBS'    => 'BBS1–BBS21 (síndrome de Bardet-Biedl)',
			'ALMS1'  => 'ALMS1 (síndrome de Alström)',
			'SH2B1'  => 'SH2B1',
			'SIM1'   => 'SIM1',
			'NTRK2'  => 'NTRK2',
			'KSR2'   => 'KSR2',
			'ADCY3'  => 'ADCY3',
			'MRAP2'  => 'MRAP2',
			'PHIP'   => 'PHIP',
			'GNAS'   => 'GNAS (seudohipoparatiroidismo 1A)',
			'OTRO'   => 'Otro gen del panel',
		);
	}

	public static function sections() {
		return array(
			'paciente'     => array( 'Paciente e historia del peso', 'user' ),
			'clinica'      => array( 'Historia clínica', 'clinic' ),
			'antropometria'=> array( 'Antropometría y composición corporal', 'ruler' ),
			'laboratorio'  => array( 'Laboratorio (no genético)', 'flask' ),
			'genetica'     => array( 'Genética', 'dna' ),
			'fisico'       => array( 'Evaluación física', 'run' ),
			'psicologia'   => array( 'Evaluación psicológica', 'brain' ),
			'habitos'      => array( 'Hábitos y preferencias de alimentación', 'apple' ),
			'equipo'       => array( 'Equipo y seguimiento', 'team' ),
		);
	}

	/**
	 * Fields: key => [section, label, type, unit-or-options, why, reference].
	 * Types: text, number, select, bool, date, textarea.
	 */
	public static function fields() {
		$yn  = array( '0' => 'No', '1' => 'Sí' );
		return array(
			// Patient.
			'codigo'          => array( 'paciente', 'Código del paciente', 'text', '', 'Identifica el caso en informes y PDF sin mostrar el nombre.', '' ),
			'nombre'          => array( 'paciente', 'Nombre', 'text', '', 'Personaliza el perfil y los mensajes de motivación.', '' ),
			'sexo'            => array( 'paciente', 'Sexo biológico', 'select', array( 'F' => 'Femenino', 'M' => 'Masculino' ), 'Cambia el gasto energético, los rangos de laboratorio y de grasa corporal.', '' ),
			'nacimiento'      => array( 'paciente', 'Fecha de nacimiento', 'date', '', 'La edad entra en el gasto energético, la frecuencia cardiaca máxima y las pruebas físicas.', '' ),
			'ocupacion'       => array( 'paciente', 'Ocupación y horario', 'text', '', 'Ajusta horarios de comidas, entrenamiento y audios.', '' ),
			'objetivo'        => array( 'paciente', 'Objetivo del paciente, en sus palabras', 'textarea', '', 'Es el ancla del programa de motivación («mi porqué»).', '' ),
			'edad_inicio'     => array( 'paciente', 'Edad de inicio de la obesidad', 'number', 'años', 'Inicio antes de los 5 años orienta a obesidad monogénica y justifica el panel genético.', '< 5 años: sospecha monogénica' ),
			'hiperfagia'      => array( 'paciente', 'Hambre intensa e insaciable (hiperfagia)', 'select', array( '0' => 'No', '1' => 'Leve', '2' => 'Moderada', '3' => 'Grave' ), 'La hiperfagia es la señal clave de un defecto en la vía leptina-melanocortina.', '' ),
			'familia'         => array( 'paciente', 'Antecedentes familiares (obesidad, diabetes, consanguinidad)', 'textarea', '', 'Orienta la herencia y el riesgo metabólico.', '' ),
			'peso_maximo'     => array( 'paciente', 'Peso máximo alcanzado', 'number', 'kg', 'Mide la carga de la enfermedad y el riesgo de rebote.', '' ),
			'intentos'        => array( 'paciente', 'Tratamientos y dietas previas, y qué pasó', 'textarea', '', 'Evita repetir lo que no funcionó y detecta el efecto rebote.', '' ),
			// Clinical history.
			'diabetes'        => array( 'clinica', 'Diabetes', 'select', array( 'no' => 'No', 'pre' => 'Prediabetes', 'dm2' => 'Diabetes tipo 2', 'dm1' => 'Diabetes tipo 1' ), 'Cambia la elección de fármacos, el reparto de carbohidratos y la vigilancia de hipoglucemias.', '' ),
			'hta'             => array( 'clinica', 'Hipertensión arterial', 'bool', $yn, 'Pide dieta DASH (sodio < 2 g) y cuidado con fármacos que suben la tensión.', '' ),
			'apnea'           => array( 'clinica', 'Apnea del sueño', 'bool', $yn, 'Empeora el hambre y el cansancio; tirzepatida tiene indicación en apnea con obesidad.', '' ),
			'higado'          => array( 'clinica', 'Hígado graso (MASLD)', 'bool', $yn, 'Pide dieta mediterránea, cero alcohol y fructosa añadida, y seguimiento con FIB-4.', '' ),
			'sop'             => array( 'clinica', 'Síndrome de ovario poliquístico', 'bool', $yn, 'Se asocia a resistencia a la insulina; cambia objetivos y fármacos.', '' ),
			'articular'       => array( 'clinica', 'Dolor articular', 'select', array( 'no' => 'No', 'rodilla' => 'Rodilla', 'cadera' => 'Cadera', 'espalda' => 'Espalda', 'varias' => 'Varias' ), 'El entrenamiento pasa a bajo impacto y se cambian los ejercicios.', '' ),
			'cardio'          => array( 'clinica', 'Enfermedad cardiovascular conocida', 'bool', $yn, 'Exige prueba de esfuerzo antes de entrenar a intensidad moderada-alta.', '' ),
			'embarazo'        => array( 'clinica', 'Embarazo, lactancia o búsqueda de embarazo', 'bool', $yn, 'Contraindica los fármacos para la obesidad y cambia el plan de dieta.', '' ),
			'tca'             => array( 'clinica', 'Antecedente de trastorno de la conducta alimentaria', 'bool', $yn, 'Pide un déficit suave, sin pesarse a diario y con psicología como prioridad.', '' ),
			'pancreatitis'    => array( 'clinica', 'Antecedente de pancreatitis', 'bool', $yn, 'Precaución con los agonistas de GLP-1.', '' ),
			'men2'            => array( 'clinica', 'Carcinoma medular de tiroides o MEN2 (personal o familiar)', 'bool', $yn, 'Contraindica los agonistas de GLP-1 y GIP/GLP-1.', '' ),
			'depresion_tto'   => array( 'clinica', 'Depresión en tratamiento o ideas suicidas previas', 'bool', $yn, 'Evita naltrexona-bupropión sin control psiquiátrico y prioriza psicología.', '' ),
			'medicacion'      => array( 'clinica', 'Medicación actual', 'textarea', '', 'Algunos fármacos engordan (antipsicóticos, corticoides, insulina); hay interacciones.', '' ),
			'alergias'        => array( 'clinica', 'Alergias a medicamentos', 'text', '', 'Seguridad de la prescripción.', '' ),
			'bariatrica'      => array( 'clinica', 'Cirugía bariátrica previa', 'bool', $yn, 'Cambia la suplementación y la tolerancia de la dieta.', '' ),
			// Anthropometry.
			'talla'           => array( 'antropometria', 'Talla', 'number', 'cm', 'Con el peso da el IMC y el peso ideal.', '' ),
			'peso'            => array( 'antropometria', 'Peso', 'number', 'kg', 'Base del IMC, del gasto energético y del objetivo mensual.', '' ),
			'cintura'         => array( 'antropometria', 'Perímetro de cintura', 'number', 'cm', 'Mide la grasa abdominal, que marca el riesgo metabólico mejor que el peso.', 'M < 80 · H < 94' ),
			'cadera'          => array( 'antropometria', 'Perímetro de cadera', 'number', 'cm', 'Índice cintura-cadera.', '' ),
			'cuello'          => array( 'antropometria', 'Perímetro de cuello', 'number', 'cm', 'Cribado de apnea del sueño.', 'M < 35 · H < 40' ),
			'grasa'           => array( 'antropometria', 'Grasa corporal (bioimpedancia)', 'number', '%', 'El objetivo es perder grasa, no músculo.', 'M 21–33 · H 8–20' ),
			'musculo'         => array( 'antropometria', 'Masa muscular', 'number', 'kg', 'Se protege con proteína y fuerza; vigila la sarcopenia.', '' ),
			'visceral'        => array( 'antropometria', 'Grasa visceral (nivel)', 'number', '', 'Riesgo cardiometabólico.', '1–12' ),
			'pas'             => array( 'antropometria', 'Tensión sistólica', 'number', 'mmHg', 'Riesgo cardiovascular y elección de fármacos.', '< 130' ),
			'pad'             => array( 'antropometria', 'Tensión diastólica', 'number', 'mmHg', 'Riesgo cardiovascular.', '< 85' ),
			'fc'              => array( 'antropometria', 'Frecuencia cardiaca en reposo', 'number', 'lpm', 'Forma física y zonas de entrenamiento.', '60–80' ),
			// Labs.
			'glucosa'         => array( 'laboratorio', 'Glucosa en ayunas', 'number', 'mg/dL', 'Detecta prediabetes y diabetes.', '70–99' ),
			'hba1c'           => array( 'laboratorio', 'Hemoglobina glicada (HbA1c)', 'number', '%', 'Glucosa media de 3 meses.', '< 5,7' ),
			'insulina'        => array( 'laboratorio', 'Insulina en ayunas', 'number', 'µU/mL', 'Con la glucosa da el HOMA-IR (resistencia a la insulina).', '2–20' ),
			'tg'              => array( 'laboratorio', 'Triglicéridos', 'number', 'mg/dL', 'Riesgo metabólico; bajan con menos azúcar y alcohol.', '< 150' ),
			'hdl'             => array( 'laboratorio', 'Colesterol HDL', 'number', 'mg/dL', 'Sube con el ejercicio.', 'M > 50 · H > 40' ),
			'ldl'             => array( 'laboratorio', 'Colesterol LDL', 'number', 'mg/dL', 'Riesgo cardiovascular.', '< 130' ),
			'alt'             => array( 'laboratorio', 'ALT (TGP)', 'number', 'U/L', 'Hígado graso.', 'M < 33 · H < 40' ),
			'ast'             => array( 'laboratorio', 'AST (TGO)', 'number', 'U/L', 'Con ALT y plaquetas da el FIB-4 (fibrosis hepática).', '< 35' ),
			'ggt'             => array( 'laboratorio', 'GGT', 'number', 'U/L', 'Hígado graso y alcohol.', '< 40' ),
			'plaquetas'       => array( 'laboratorio', 'Plaquetas', 'number', 'mil/µL', 'Necesario para el FIB-4.', '150–400' ),
			'creatinina'      => array( 'laboratorio', 'Creatinina', 'number', 'mg/dL', 'Función renal: dosis de fármacos y cantidad de proteína.', 'M 0,5–1,1 · H 0,7–1,3' ),
			'acido_urico'     => array( 'laboratorio', 'Ácido úrico', 'number', 'mg/dL', 'Gota y riesgo metabólico; pide menos purinas y fructosa.', 'M < 6 · H < 7' ),
			'tsh'             => array( 'laboratorio', 'TSH', 'number', 'mUI/L', 'Descarta hipotiroidismo como causa del aumento de peso.', '0,4–4,0' ),
			't4l'             => array( 'laboratorio', 'T4 libre', 'number', 'ng/dL', 'Confirma la función tiroidea.', '0,8–1,8' ),
			'vitd'            => array( 'laboratorio', 'Vitamina D (25-OH)', 'number', 'ng/mL', 'Suele estar baja en la obesidad; se corrige con suplemento.', '30–100' ),
			'b12'             => array( 'laboratorio', 'Vitamina B12', 'number', 'pg/mL', 'Baja con metformina y tras cirugía bariátrica.', '> 300' ),
			'ferritina'       => array( 'laboratorio', 'Ferritina', 'number', 'ng/mL', 'Reservas de hierro (cansancio) e inflamación.', '30–300' ),
			'pcr'             => array( 'laboratorio', 'PCR ultrasensible', 'number', 'mg/L', 'Inflamación de bajo grado ligada a la grasa visceral.', '< 3' ),
			'cortisol'        => array( 'laboratorio', 'Cortisol tras 1 mg de dexametasona', 'number', 'µg/dL', 'Descarta síndrome de Cushing cuando hay sospecha.', '< 1,8' ),
			'leptina'         => array( 'laboratorio', 'Leptina', 'number', 'ng/mL', 'Muy baja o indetectable sugiere déficit de leptina (gen LEP).', 'según IMC' ),
			'albuminuria'     => array( 'laboratorio', 'Cociente albúmina/creatinina en orina', 'number', 'mg/g', 'Daño renal temprano por diabetes o tensión alta.', '< 30' ),
			// Genetics.
			'gen_panel'       => array( 'genetica', 'Prueba realizada', 'select', array( 'no' => 'No realizada', 'panel' => 'Panel NGS de obesidad monogénica', 'exoma' => 'Exoma', 'mlpa' => 'Solo MLPA / metilación 15q11-q13' ), 'El panel busca variantes en los genes de la vía leptina-melanocortina y de los síndromes con obesidad.', '' ),
			'gen_resultado'   => array( 'genetica', 'Resultado', 'select', array( 'na' => 'No disponible', 'neg' => 'Negativo', 'pat' => 'Variante patogénica', 'ppat' => 'Variante probablemente patogénica', 'vus' => 'Variante de significado incierto (VUS)' ), 'Solo las variantes patogénicas o probablemente patogénicas cambian el tratamiento.', '' ),
			'gen_gen'         => array( 'genetica', 'Gen', 'select', self::genes(), 'Cada gen tiene su opción de medicina de precisión.', '' ),
			'gen_variante'    => array( 'genetica', 'Variante (HGVS)', 'text', '', 'Permite comprobarla en ClinVar y en las guías.', 'p. ej. c.105C>A p.(Tyr35Ter)' ),
			'gen_cigosidad'   => array( 'genetica', 'Cigosidad', 'select', array( '' => '—', 'het' => 'Heterocigota', 'hom' => 'Homocigota', 'comp' => 'Heterocigota compuesta', 'hemi' => 'Hemicigota' ), 'Los déficits de POMC, PCSK1, LEPR y LEP necesitan las dos copias afectadas para la indicación.', '' ),
			'gen_mlpa'        => array( 'genetica', 'MLPA / metilación 15q11-q13', 'select', array( 'nr' => 'No realizado', 'normal' => 'Normal', 'pws' => 'Compatible con Prader-Willi' ), 'Confirma el síndrome de Prader-Willi, que tiene tratamiento propio para la hiperfagia.', '' ),
			'gen_hipotalamica'=> array( 'genetica', 'Obesidad hipotalámica adquirida (tumor, cirugía o radioterapia)', 'bool', $yn, 'Desde 2026 tiene indicación de setmelanotida en EE. UU.', '' ),
			'gen_poligenico'  => array( 'genetica', 'Riesgo poligénico / variantes comunes (FTO, etc.)', 'text', '', 'Contexto: explica la susceptibilidad, no cambia el fármaco.', '' ),
			'gen_notas'       => array( 'genetica', 'Notas del informe genético', 'textarea', '', 'Laboratorio, fecha y método.', '' ),
			// Physical.
			'pasos'           => array( 'fisico', 'Pasos diarios de base (media de 7 días)', 'number', 'pasos', 'Punto de partida del objetivo de pasos.', '' ),
			'marcha6'         => array( 'fisico', 'Prueba de marcha de 6 minutos', 'number', 'm', 'Capacidad aeróbica; se compara con lo esperado para su edad, talla y peso.', '' ),
			'silla30'         => array( 'fisico', 'Levantarse de la silla en 30 s', 'number', 'repeticiones', 'Fuerza de piernas y riesgo de sarcopenia.', 'adulto 12–17' ),
			'dinamometria'    => array( 'fisico', 'Fuerza de prensión (mano dominante)', 'number', 'kg', 'Fuerza general; bajo valor = sarcopenia.', 'M > 16 · H > 27' ),
			'flexibilidad'    => array( 'fisico', 'Flexibilidad (sentado, alcanzar)', 'number', 'cm', 'Movilidad y prevención de lesiones.', '' ),
			'equilibrio'      => array( 'fisico', 'Equilibrio sobre un pie', 'number', 's', 'Seguridad de los ejercicios de pie.', '> 30' ),
			'actividad'       => array( 'fisico', 'Nivel de actividad', 'select', array( 'sed' => 'Sedentario', 'lig' => 'Ligero (1–3 días)', 'mod' => 'Moderado (3–5 días)', 'act' => 'Activo (6–7 días)' ), 'Factor de actividad del gasto energético.', '' ),
			'preferencia'     => array( 'fisico', 'Actividad que prefiere', 'select', array( 'caminar' => 'Caminar', 'piscina' => 'Piscina', 'bici' => 'Bicicleta', 'gimnasio' => 'Gimnasio', 'casa' => 'En casa', 'baile' => 'Baile' ), 'Lo que gusta se mantiene: mejora la adherencia.', '' ),
			'dias'            => array( 'fisico', 'Días disponibles por semana', 'number', 'días', 'Reparte la rutina.', '3–6' ),
			'minutos'         => array( 'fisico', 'Minutos disponibles por día', 'number', 'min', 'Duración de las sesiones.', '' ),
			'limitaciones'    => array( 'fisico', 'Limitaciones o lesiones', 'textarea', '', 'Ejercicios que se cambian o evitan.', '' ),
			// Psychology.
			'bes'             => array( 'psicologia', 'Escala de atracones (BES)', 'number', '0–46', 'Detecta el trastorno por atracón, que cambia toda la estrategia.', '≤ 17 sin atracón · 18–26 moderado · ≥ 27 grave' ),
			'phq9'            => array( 'psicologia', 'Depresión (PHQ-9)', 'number', '0–27', 'La depresión frena la adherencia y algunos fármacos están contraindicados.', '< 5 mínima · 5–9 leve · 10–14 moderada · ≥ 15 grave' ),
			'phq9_9'          => array( 'psicologia', 'PHQ-9, pregunta 9 (ideas de hacerse daño)', 'number', '0–3', 'Cualquier valor mayor que 0 activa la alerta al equipo.', '0' ),
			'gad7'            => array( 'psicologia', 'Ansiedad (GAD-7)', 'number', '0–21', 'La ansiedad alimenta el comer emocional.', '< 5 mínima · 5–9 leve · 10–14 moderada · ≥ 15 grave' ),
			'tfeq_r'          => array( 'psicologia', 'TFEQ-R18: restricción cognitiva', 'number', '0–100', 'Mucha restricción rígida predice atracones.', '' ),
			'tfeq_d'          => array( 'psicologia', 'TFEQ-R18: descontrol al comer', 'number', '0–100', 'Comer sin poder parar: pide estructura de comidas.', '' ),
			'tfeq_e'          => array( 'psicologia', 'TFEQ-R18: comer emocional', 'number', '0–100', 'Comer por emociones: pide el módulo de regulación emocional.', '' ),
			'psqi'            => array( 'psicologia', 'Calidad del sueño (Pittsburgh, PSQI)', 'number', '0–21', 'Dormir mal sube el hambre (grelina) y el antojo.', '≤ 5 buena' ),
			'rosenberg'       => array( 'psicologia', 'Autoestima (Rosenberg)', 'number', '10–40', 'La autoestima sostiene el cambio de identidad.', '≥ 26 normal' ),
			'motivacion'      => array( 'psicologia', 'Motivación para el cambio', 'number', '0–10', 'Regla de motivación: guía la entrevista motivacional.', '' ),
			'etapa'           => array( 'psicologia', 'Etapa de cambio (Prochaska)', 'select', array( 'pre' => 'Precontemplación', 'con' => 'Contemplación', 'prep' => 'Preparación', 'acc' => 'Acción', 'man' => 'Mantenimiento' ), 'Cada etapa pide un enfoque distinto.', '' ),
			'stopbang'        => array( 'psicologia', 'STOP-BANG (apnea del sueño)', 'number', '0–8', 'Cribado de apnea: ≥ 5 deriva a estudio del sueño.', '0–2 bajo · 3–4 intermedio · ≥ 5 alto' ),
			'iwqol'           => array( 'psicologia', 'Calidad de vida por el peso (IWQOL-Lite)', 'number', '0–100', 'Mide el impacto del peso en la vida; se repite cada 3 meses.', '100 = sin impacto' ),
			'psico_notas'     => array( 'psicologia', 'Notas de psicología', 'textarea', '', 'Creencias, desencadenantes y recursos del paciente.', '' ),
			// Habits.
			'comidas'         => array( 'habitos', 'Comidas al día', 'number', '', 'Estructura de horarios.', '' ),
			'patron'          => array( 'habitos', 'Tipo de alimentación', 'select', array( 'omni' => 'Omnívora', 'veg' => 'Vegetariana', 'vegano' => 'Vegana', 'singluten' => 'Sin gluten' ), 'Menú adaptado.', '' ),
			'no_gusta'        => array( 'habitos', 'Alimentos que no come o no le gustan', 'text', '', 'Se quitan del menú.', '' ),
			'alergia_alim'    => array( 'habitos', 'Alergias o intolerancias alimentarias', 'text', '', 'Seguridad del menú.', '' ),
			'turno'           => array( 'habitos', 'Horario de trabajo', 'select', array( 'dia' => 'Diurno', 'noche' => 'Nocturno', 'rot' => 'Rotativo' ), 'Cambia los horarios de comida y sueño.', '' ),
			'agua'            => array( 'habitos', 'Agua al día', 'number', 'L', 'Hidratación y control del hambre.', '' ),
			'alcohol'         => array( 'habitos', 'Alcohol', 'number', 'bebidas/semana', 'Calorías vacías y apetito; hígado graso.', '' ),
			'azucaradas'      => array( 'habitos', 'Bebidas azucaradas', 'number', 'vasos/día', 'Primer cambio con más impacto.', '0' ),
			'sueno'           => array( 'habitos', 'Horas de sueño', 'number', 'h', 'Menos de 7 h sube el hambre.', '7–9' ),
			'fuera'           => array( 'habitos', 'Comidas fuera de casa', 'number', 'veces/semana', 'Estrategias para restaurantes.', '' ),
			'cocina'          => array( 'habitos', '¿Quién cocina?', 'text', '', 'Implica a la familia en el plan.', '' ),
			'presupuesto'     => array( 'habitos', 'Presupuesto para la comida', 'select', array( 'bajo' => 'Bajo', 'medio' => 'Medio', 'alto' => 'Alto' ), 'Menú posible para el paciente.', '' ),
			'recordatorio'    => array( 'habitos', 'Recordatorio de 24 horas', 'textarea', '', 'Qué come de verdad un día normal.', '' ),
			// Team.
			'endocrino'       => array( 'equipo', 'Endocrinólogo/a (nombre y registro)', 'text', '', 'Firma la parte médica del plan.', '' ),
			'nutricionista'   => array( 'equipo', 'Nutricionista (nombre y registro)', 'text', '', 'Firma la dieta.', '' ),
			'psicologo'       => array( 'equipo', 'Psicólogo/a (nombre y registro)', 'text', '', 'Firma el programa mental.', '' ),
			'entrenador'      => array( 'equipo', 'Entrenador/a (nombre y certificación)', 'text', '', 'Firma la rutina física.', '' ),
			'inicio_plan'     => array( 'equipo', 'Inicio del plan mensual', 'date', '', 'El plan cubre 4 semanas desde esta fecha.', '' ),
			'proxima_cita'    => array( 'equipo', 'Próxima cita de control', 'date', '', 'Aparece en el perfil del paciente.', '' ),
			'mensaje'         => array( 'equipo', 'Mensaje del equipo para el paciente', 'textarea', '', 'Se ve en su perfil.', '' ),
		);
	}

	/** Fields of one section. */
	public static function of( $section ) {
		return array_filter( self::fields(), function ( $f ) use ( $section ) {
			return $f[0] === $section;
		} );
	}

	/** Clean a submitted profile against the schema. */
	public static function sanitize( $in ) {
		$out = array();
		foreach ( self::fields() as $k => $f ) {
			if ( ! isset( $in[ $k ] ) ) {
				continue;
			}
			$v = is_string( $in[ $k ] ) ? wp_unslash( $in[ $k ] ) : '';
			if ( 'number' === $f[2] ) {
				$v = str_replace( ',', '.', trim( $v ) );
				$out[ $k ] = is_numeric( $v ) ? $v + 0 : '';
			} elseif ( 'textarea' === $f[2] ) {
				$out[ $k ] = sanitize_textarea_field( $v );
			} elseif ( 'date' === $f[2] ) {
				$out[ $k ] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
			} elseif ( in_array( $f[2], array( 'select', 'bool' ), true ) ) {
				$out[ $k ] = array_key_exists( $v, (array) $f[3] ) ? $v : '';
			} else {
				$out[ $k ] = sanitize_text_field( $v );
			}
		}
		return $out;
	}

	/** Human value of a field (option label, number with unit). */
	public static function display( $k, $v ) {
		$f = self::fields()[ $k ] ?? null;
		if ( ! $f || '' === $v || null === $v ) {
			return '—';
		}
		if ( in_array( $f[2], array( 'select', 'bool' ), true ) ) {
			return (string) ( $f[3][ $v ] ?? $v );
		}
		if ( 'number' === $f[2] ) {
			$n = rtrim( rtrim( number_format( (float) $v, 2, ',', '.' ), '0' ), ',' );
			return $n . ( $f[3] && ! preg_match( '/^\d/', $f[3] ) ? ' ' . $f[3] : '' );
		}
		if ( 'date' === $f[2] ) {
			return Magen_Fit_UI::date( $v );
		}
		return (string) $v;
	}
}
