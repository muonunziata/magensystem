<?php
/**
 * HTML of the «MKT Fit» internal page: MAGEN Fit marketing for specialists and the general public, the two demos
 * (static and disconnected, from assets/demo-fit/) and the Instagram reels with their copy.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_MktFit_Page {

	/** Instagram reels (Spanish, 1080×1920). Files go to wp-content/uploads/magen-hub/mktfit/<file>.mp4 (+ .jpg cover). */
	public static function reels() {
		return apply_filters( 'magen_hub_mktfit_reels', array(
			array(
				'file'  => 'fit-1-no-es-voluntad',
				'title' => 'No es falta de voluntad',
				'text'  => 'La obesidad es una enfermedad crónica y compleja: genes, hormonas, sueño y emociones. MAGEN Fit empieza por entender.',
				'copy'  => "La obesidad no es falta de voluntad. 💙\n\nEs una enfermedad crónica y compleja, en la que influyen los genes, las hormonas, el sueño y las emociones. Por eso MAGEN Fit empieza por entender a cada persona, sin culpa y con un equipo de especialistas a su lado.\n\nUn antes y un después en el control de la obesidad.\n👉 magenfold.com\n\n#MAGENFit #MagenFold #Obesidad #MedicinaDePrecision #SaludMetabolica #Bienestar #SinCulpa",
			),
			array(
				'file'  => 'fit-2-cuatro-especialistas',
				'title' => 'Cuatro especialistas, un solo plan',
				'text'  => 'Endocrinólogo, nutricionista, psicólogo y entrenador estudian el mismo caso y aprueban cada mes el plan.',
				'copy'  => "Tu cuerpo, tu mente y tu biología no van por separado. Tu tratamiento, tampoco. 🩺🥗🧠🏃\n\nEn MAGEN Fit, un endocrinólogo, una nutricionista, un psicólogo y un entrenador trabajan sobre el mismo caso. Cada mes revisan y aprueban el plan: nada llega al paciente sin su firma.\n\n👉 magenfold.com\n\n#MAGENFit #MagenFold #Obesidad #EquipoMultidisciplinario #Nutricion #Psicologia #Entrenamiento",
			),
			array(
				'file'  => 'fit-3-tu-biologia',
				'title' => 'Un plan hecho con tu biología',
				'text'  => 'Tecnología médica: lectura automática de los estudios y, si hace falta, panel genético para buscar la causa.',
				'copy'  => "Cada análisis de sangre cuenta una parte de tu historia. 🧬\n\nMAGEN Fit lee los estudios del laboratorio y ordena cada valor para que el equipo decida mejor y más rápido. Si hace falta, un panel genético busca causas que antes nadie veía.\n\nMedicina de precisión para el control de la obesidad.\n👉 magenfold.com\n\n#MAGENFit #MagenFold #MedicinaDePrecision #Genetica #TecnologiaMedica #Obesidad",
			),
			array(
				'file'  => 'fit-4-cada-dia-cuenta',
				'title' => 'Cada día cuenta',
				'text'  => 'Estilo de vida: agua, pasos, comida hecha en casa, sueño y calma; el perfil celebra cada logro.',
				'copy'  => "El cambio no llega de golpe. Llega cada día. 🌱\n\nUn vaso de agua. Una caminata. Una comida hecha en casa. Dormir bien y respirar con calma. En tu perfil de MAGEN Fit ves tus metas del día, tus rachas y tus logros… y cada logro se celebra.\n\n👉 magenfold.com\n\n#MAGENFit #MagenFold #EstiloDeVida #HabitosSaludables #Bienestar #Obesidad",
			),
			array(
				'file'  => 'fit-5-antes-y-despues',
				'title' => 'Un antes y un después',
				'text'  => 'Para especialistas y para todos: de la dieta igual para todos a un plan con datos, equipo y seguimiento.',
				'copy'  => "Antes, el tratamiento de la obesidad era casi igual para todos. Ahora, la genética, el laboratorio, el cuerpo y la mente se analizan juntos. ✨\n\nLos especialistas ganan tiempo y precisión, y el paciente ya no está solo entre consulta y consulta. Metas reales, medidas cada mes.\n\nMAGEN Fit: un antes y un después.\n👉 magenfold.com\n\n#MAGENFit #MagenFold #Obesidad #MedicinaDePrecision #Endocrinologia #Nutricion #Salud",
			),
		) );
	}

	/** The two fictitious demo patients, as static copies that send nothing anywhere (assets/demo-fit/). */
	public static function demos() {
		return array(
			array(
				'code'    => 'MF-FIT-0001',
				'name'    => 'Valentina Rojas',
				'tag'     => 'Con estudio genético',
				'text'    => 'El panel NGS de obesidad monogénica encontró una variante en MC4R. El plan une medicina de precisión, alimentación, rutina física y un apoyo psicológico en modo suave para el hambre emocional.',
				'facts'   => array( 'Genética, laboratorio, físico y psicológico', 'Variante MC4R (panel de 52 genes)', 'Plan del mes aprobado por los 4 especialistas' ),
				'patient' => 'perfil-paciente.html',
				'team'    => 'hub-p1-resumen.html',
			),
			array(
				'code'    => 'MF-FIT-0002',
				'name'    => 'Daniel Gómez',
				'tag'     => 'Sin estudio genético',
				'text'    => 'Sin panel genético, el plan sale del laboratorio, la evaluación física y los cuestionarios psicológicos. Ideal para mostrar que MAGEN Fit funciona desde la primera consulta.',
				'facts'   => array( 'Laboratorio, físico y psicológico', 'Tensión arterial y sueño como focos del mes', 'Casi 4 kg menos en el primer mes' ),
				'patient' => 'perfil-paciente-2.html',
				'team'    => 'hub-p2-resumen.html',
			),
		);
	}

	private static function icon( $n ) {
		$p = array(
			'home'    => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/>',
			'steth'   => '<path d="M6 3v6a5 5 0 0 0 10 0V3"/><path d="M11 14v2a5 5 0 0 0 10 0v-3"/><circle cx="21" cy="11" r="2"/>',
			'people'  => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><circle cx="17.5" cy="9" r="2.5"/><path d="M16 14.2a5 5 0 0 1 6 4.8"/>',
			'grid'    => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
			'play'    => '<circle cx="12" cy="12" r="9"/><path d="m10 8 6 4-6 4z"/>',
			'dna'     => '<path d="M7 3c0 6 10 6 10 12s-10 6-10 6M17 3c0 6-10 6-10 12M8 7h8M7.5 17h9M9.5 11h5"/>',
			'flask'   => '<path d="M9 3h6M10 3v6L4.5 19a1.5 1.5 0 0 0 1.3 2h12.4a1.5 1.5 0 0 0 1.3-2L14 9V3"/><path d="M7 15h10"/>',
			'run'     => '<circle cx="14" cy="4.5" r="2"/><path d="M7 21l3-6 3 2v5M6 12l3-3 4 1 3 3 3 1M10 9l-1 5"/>',
			'brain'   => '<path d="M9 4a3 3 0 0 0-3 3 3 3 0 0 0-2 5 3 3 0 0 0 2 5 3 3 0 0 0 3 3h1V4z"/><path d="M15 4a3 3 0 0 1 3 3 3 3 0 0 1 2 5 3 3 0 0 1-2 5 3 3 0 0 1-3 3h-1V4z"/>',
			'doc'     => '<path d="M14 3H6v18h12V7z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>',
			'scan'    => '<path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><path d="M4 12h16"/>',
			'pill'    => '<rect x="3" y="8" width="18" height="8" rx="4" transform="rotate(-35 12 12)"/><path d="M9.5 8.5l5 7"/>',
			'sign'    => '<path d="M3 17c3-3 5-8 7-8s-1 8 2 8 3-4 5-4 2 3 4 3"/><path d="M3 21h18"/>',
			'chart'   => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
			'check'   => '<path d="M4 12l5 5L20 6"/>',
			'x'       => '<path d="M6 6l12 12M18 6 6 18"/>',
			'arrow'   => '<path d="M5 12h14M13 6l6 6-6 6"/>',
			'close'   => '<path d="M6 6l12 12M18 6 6 18"/>',
			'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
			'heart'   => '<path d="M20.8 8.6a5 5 0 0 0-8.8-3.2 5 5 0 0 0-8.8 3.2c0 5.4 8.8 11 8.8 11s8.8-5.6 8.8-11z"/><path d="M3.5 12h4l2-3 3 6 2-3h6"/>',
			'phone'   => '<rect x="6" y="2.5" width="12" height="19" rx="2.5"/><path d="M11 18.5h2"/>',
			'sound'   => '<path d="M4 9v6h4l5 4V5L8 9z"/><path d="M16.5 8.5a5 5 0 0 1 0 7M19 6a8.5 8.5 0 0 1 0 12"/>',
			'trophy'  => '<path d="M8 4h8v5a4 4 0 0 1-8 0z"/><path d="M8 6H5a3 3 0 0 0 3 4M16 6h3a3 3 0 0 1-3 4M12 13v4M8 21h8M10 17h4"/>',
			'moon'    => '<path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/>',
			'drop'    => '<path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11z"/>',
			'clock'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'target'  => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/>',
			'download'=> '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
			'copy'    => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/>',
			'lock'    => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
		);
		return '<svg class="mk-ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . ( isset( $p[ $n ] ) ? $p[ $n ] : '' ) . '</svg>';
	}

	private static function head( $title ) {
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><meta name="theme-color" content="#0b2545"><title>' . esc_html( $title ) . ' · MAGEN</title>';
		if ( class_exists( 'Magen_Brand' ) ) {
			method_exists( 'Magen_Brand', 'panel_icons' ) ? Magen_Brand::panel_icons() : Magen_Brand::head_links();
		}
		echo '<link rel="stylesheet" href="' . esc_url( MAGEN_HUB_URL . 'assets/mktfit.css?v=' . MAGEN_HUB_VERSION ) . '"></head>';
	}

	public static function denied() {
		self::head( 'Sin acceso' );
		echo '<body class="mk mk-center"><div class="mk-denied"><img src="' . esc_url( MAGEN_HUB_URL . 'assets/brand/magen-fold-mark.webp' ) . '" alt="Magen Fold"><h1>Esta cuenta no tiene acceso a MKT Fit</h1><p>Pide acceso al administrador de MAGEN.</p><a class="mk-btn" href="' . esc_url( wp_logout_url( Magen_Hub_MktFit::url() ) ) . '">Cambiar de usuario</a></div></body></html>';
	}

	/** One feature card. */
	private static function card( $icon, $title, $text, $class = '' ) {
		return '<article class="mk-card ' . esc_attr( $class ) . '"><span class="mk-card-ico">' . self::icon( $icon ) . '</span><h3>' . esc_html( $title ) . '</h3><p>' . esc_html( $text ) . '</p></article>';
	}

	public static function render() {
		$u     = wp_get_current_user();
		$staff = ! Magen_Hub_MktFit::only( $u );
		$demo  = MAGEN_HUB_URL . 'assets/demo-fit/';
		self::head( 'MKT Fit' );
		?>
<body class="mk">
<header class="mk-top">
	<a class="mk-brand" href="<?php echo esc_url( Magen_Hub_MktFit::url() ); ?>"><img src="<?php echo esc_url( MAGEN_HUB_URL . 'assets/brand/magen-fold-mark.webp' ); ?>" alt=""><span><strong>MAGEN</strong> <b>FIT</b></span></a>
	<nav class="mk-tabs" role="tablist" aria-label="Secciones">
		<a href="#portada" data-mk-tab="portada" class="is-on"><?php echo self::icon( 'home' ); // phpcs:ignore ?><span>Portada</span></a>
		<a href="#especialistas" data-mk-tab="especialistas"><?php echo self::icon( 'steth' ); // phpcs:ignore ?><span>Especialistas</span></a>
		<a href="#pacientes" data-mk-tab="pacientes"><?php echo self::icon( 'people' ); // phpcs:ignore ?><span>Para todos</span></a>
		<a href="#demos" data-mk-tab="demos"><?php echo self::icon( 'grid' ); // phpcs:ignore ?><span>Demos</span></a>
		<a href="#reels" data-mk-tab="reels"><?php echo self::icon( 'play' ); // phpcs:ignore ?><span>Reels</span></a>
	</nav>
	<div class="mk-user">
		<?php echo method_exists( 'Magen_Brand', 'site_link' ) ? Magen_Brand::site_link( 'mk-site' ) : '<a class="magen-site-link mk-site" href="https://magenfold.com/" target="_blank" rel="noopener"><span>magenfold.com</span></a>'; // phpcs:ignore ?>
		<?php if ( Magen_Hub_Analyzers::can_enter( $u ) ) : ?><a href="<?php echo esc_url( Magen_Hub_Analyzers::url() ); ?>">Analizadores</a><?php endif; ?>
		<?php if ( $staff && Magen_Hub::can() ) : ?><a href="<?php echo esc_url( Magen_Hub_Console::url( array( 'v' => 'analizadores' ) ) . '#mktfit' ); ?>">MAGEN Hub</a><?php endif; ?>
		<span class="mk-avatar"><?php echo esc_html( strtoupper( mb_substr( $u->display_name, 0, 1 ) ) ); ?></span>
		<span class="mk-who"><strong><?php echo esc_html( $u->display_name ); ?></strong><a href="<?php echo esc_url( wp_logout_url( Magen_Hub_MktFit::url() ) ); ?>">Salir</a></span>
	</div>
</header>
<main>

<!-- Portada -->
<section class="mk-panel is-on" id="portada" data-mk-panel="portada">
	<div class="mk-hero">
		<div class="mk-hero-in">
			<div class="mk-hero-copy">
				<span class="mk-kicker">MAGEN Fit · Control de la obesidad con medicina de precisión</span>
				<h1>Un antes y un después en el tratamiento de la <em>obesidad</em></h1>
				<p>MAGEN Fit une la genética, el laboratorio, el cuerpo y la mente de cada paciente en un plan mensual que validan cuatro especialistas. Se acabó la dieta igual para todos: cada decisión se apoya en los datos de la propia persona.</p>
				<div class="mk-cta">
					<button type="button" class="mk-btn mk-btn-lg" data-mk-go="demos">Ver los dos demos <?php echo self::icon( 'arrow' ); // phpcs:ignore ?></button>
					<button type="button" class="mk-btn mk-btn-lg mk-btn-ghost" data-mk-go="especialistas">Por qué es para especialistas</button>
				</div>
			</div>
			<div class="mk-hero-art" aria-hidden="true">
				<span class="mk-ring mk-r1"></span><span class="mk-ring mk-r2"></span><span class="mk-ring mk-r3"></span>
				<div class="mk-float mk-f1"><?php echo self::icon( 'dna' ); // phpcs:ignore ?><span><b>Genética</b>Causa encontrada: MC4R</span></div>
				<div class="mk-float mk-f2"><?php echo self::icon( 'sign' ); // phpcs:ignore ?><span><b>Plan aprobado</b>4 de 4 firmas</span></div>
				<div class="mk-float mk-f3"><b>Hoy · 5 de 6</b><i><s style="width:83%"></s></i><em>Racha de 26 días</em></div>
			</div>
		</div>
	</div>

	<div class="mk-wrap">
		<section class="mk-stats" aria-label="La obesidad en cifras">
			<div><strong>1.100 millones</strong><span>de personas vivían con obesidad en el mundo en 2024</span></div>
			<div><strong>×2</strong><span>la obesidad en adultos se ha más que duplicado desde 1990</span></div>
			<div><strong>3 billones USD</strong><span>al año podría costar en 2030 si no se actúa</span></div>
			<div><strong>4 especialistas</strong><span>validan cada plan mensual de MAGEN Fit</span></div>
		</section>
		<p class="mk-source">Cifras de la Organización Mundial de la Salud, nota descriptiva «Obesidad y sobrepeso». La OMS la define como una enfermedad crónica y compleja.</p>

		<section class="mk-block">
			<div class="mk-intro"><span class="mk-kicker">El cambio</span><h2>El antes y el después</h2><p>Lo que cambia para el paciente y para el equipo cuando la obesidad se trata con datos, con método y en equipo.</p></div>
			<div class="mk-vs">
				<div class="mk-vs-col mk-before">
					<h3><?php echo self::icon( 'x' ); // phpcs:ignore ?> Antes</h3>
					<ul>
						<li>La misma dieta para todos.</li>
						<li>Se trata el peso, no la causa.</li>
						<li>Cada especialista por su lado, con su propia historia clínica.</li>
						<li>Los análisis del laboratorio se pasan a mano.</li>
						<li>El paciente, solo entre consulta y consulta.</li>
						<li>Motivación que se apaga a las pocas semanas.</li>
					</ul>
				</div>
				<div class="mk-vs-col mk-after">
					<h3><?php echo self::icon( 'check' ); // phpcs:ignore ?> Con MAGEN Fit</h3>
					<ul>
						<li>Un plan hecho con la biología de cada persona.</li>
						<li>Se buscan las causas: genes, hormonas, metabolismo, sueño y emociones.</li>
						<li>Endocrinólogo, nutricionista, psicólogo y entrenador sobre el mismo caso.</li>
						<li>El sistema lee los PDF del laboratorio y propone los valores.</li>
						<li>Acompañamiento diario con misiones, audios y videos guiados.</li>
						<li>Progreso visible: rachas, niveles y logros, medidos cada mes.</li>
					</ul>
				</div>
			</div>
		</section>

		<section class="mk-block">
			<div class="mk-intro"><span class="mk-kicker">Cuatro pilares</span><h2>Todo lo que pesa en el peso</h2></div>
			<div class="mk-grid4">
				<?php
				echo self::card( 'dna', 'Genética', 'Panel de obesidad monogénica: si hay una causa genética, el plan la tiene en cuenta. Es opcional.' ); // phpcs:ignore
				echo self::card( 'flask', 'Laboratorio', 'Metabolismo, glucosa e insulina, lípidos, hígado, tiroides, vitaminas e inflamación.' ); // phpcs:ignore
				echo self::card( 'run', 'Cuerpo', 'Composición corporal, fuerza y capacidad aeróbica para una rutina segura que progresa.' ); // phpcs:ignore
				echo self::card( 'brain', 'Mente', 'Hambre emocional, ánimo, ansiedad y sueño, con apoyo psicológico, relajación guiada y PNL.' ); // phpcs:ignore
				?>
			</div>
		</section>

		<section class="mk-block">
			<div class="mk-intro"><span class="mk-kicker">Cómo funciona</span><h2>De los estudios al plan, en cinco pasos</h2></div>
			<ol class="mk-steps">
				<li><b>1</b><div><h3>Evaluación</h3><p>Laboratorio, pruebas físicas, cuestionarios psicológicos y, si se elige, el panel genético.</p></div></li>
				<li><b>2</b><div><h3>Lectura automática</h3><p>Se suben los PDF del laboratorio; el sistema propone cada valor y el equipo lo confirma.</p></div></li>
				<li><b>3</b><div><h3>Informe FIT</h3><p>Qué se encontró, qué pruebas faltan y por qué, con órdenes listas para enviar.</p></div></li>
				<li><b>4</b><div><h3>Plan del mes</h3><p>Medicina de precisión, alimentación, rutina física y mente. Lo aprueban los cuatro especialistas.</p></div></li>
				<li><b>5</b><div><h3>En el perfil del paciente</h3><p>Hoy, Mi plan, Progreso y Logros, con audios y videos guiados. Cada mes se mide y se ajusta.</p></div></li>
			</ol>
		</section>

		<section class="mk-band">
			<div><h2>Míralo funcionando</h2><p>Dos pacientes ficticios, uno con estudio genético y otro sin él: el perfil del paciente y la vista del especialista, para tocar sin miedo.</p></div>
			<button type="button" class="mk-btn mk-btn-lg mk-btn-light" data-mk-go="demos">Abrir los demos <?php echo self::icon( 'arrow' ); // phpcs:ignore ?></button>
		</section>
	</div>
</section>

<!-- Especialistas -->
<section class="mk-panel" id="especialistas" data-mk-panel="especialistas">
	<div class="mk-wrap">
		<div class="mk-head">
			<span class="mk-kicker">Para especialistas</span>
			<h1>Una herramienta clínica, no una app de dietas</h1>
			<p>MAGEN Fit ordena el trabajo del equipo que trata la obesidad: lee los estudios, señala lo que falta, propone el plan con la evidencia a la vista y deja la decisión donde tiene que estar, en manos del profesional.</p>
		</div>
		<div class="mk-grid4 mk-grid-feat">
			<?php
			echo self::card( 'scan', 'Lectura automática de estudios', 'Los PDF del laboratorio se leen en el navegador; el sistema propone cada valor y nada pasa al informe sin que el equipo lo confirme.' ); // phpcs:ignore
			echo self::card( 'doc', 'Informe FIT', 'Qué pruebas pedir y por qué, con la orden de laboratorio y la de genética: una explicada para el paciente y otra solo con lo solicitado para el laboratorio.' ); // phpcs:ignore
			echo self::card( 'dna', 'Panel de obesidad monogénica', 'Cuando hay una variante en genes como MC4R, LEPR, POMC o PCSK1, el plan la tiene en cuenta y señala las opciones de precisión.' ); // phpcs:ignore
			echo self::card( 'grid', 'Análisis por factor', 'Laboratorio, físico y psicológico, cada uno con su análisis a la izquierda y el plan del mes a la derecha.' ); // phpcs:ignore
			echo self::card( 'pill', 'Medicina de precisión', 'Opciones farmacológicas como referencia para el médico tratante, con su pauta según ficha técnica y los efectos que hay que vigilar.' ); // phpcs:ignore
			echo self::card( 'sign', 'Aprobación con firmas', 'Endocrinólogo, nutricionista, psicólogo y entrenador firman el plan. Hasta entonces, el paciente no lo ve.' ); // phpcs:ignore
			echo self::card( 'chart', 'Seguimiento real', 'Registro diario del paciente: peso, agua, pasos, comidas, entrenamiento, ánimo y sueño, con la adherencia de cada semana.' ); // phpcs:ignore
			echo self::card( 'target', 'Con o sin genética', 'Sin panel genético, el plan sale del laboratorio, la evaluación física y los cuestionarios. Se puede empezar desde la primera consulta.' ); // phpcs:ignore
			?>
		</div>

		<section class="mk-block">
			<div class="mk-intro"><span class="mk-kicker">Por qué marca un antes y un después</span><h2>Lo que gana el equipo</h2></div>
			<div class="mk-grid3">
				<div class="mk-why"><?php echo self::icon( 'clock' ); // phpcs:ignore ?><h3>Tiempo</h3><p>El sistema lee, ordena y propone. La consulta se dedica a decidir y a hablar con el paciente, no a transcribir resultados.</p></div>
				<div class="mk-why"><?php echo self::icon( 'target' ); // phpcs:ignore ?><h3>Precisión</h3><p>Se trata la causa cuando se conoce: genética, hormonas, metabolismo, sueño o emociones. Cada recomendación muestra de dónde sale.</p></div>
				<div class="mk-why"><?php echo self::icon( 'people' ); // phpcs:ignore ?><h3>Continuidad</h3><p>Un solo caso para los cuatro especialistas, y un paciente que no se queda solo entre consultas: el plan lo acompaña todos los días.</p></div>
			</div>
		</section>

		<section class="mk-block mk-flow">
			<div class="mk-intro"><span class="mk-kicker">El flujo del equipo</span><h2>Así trabaja el hub de MAGEN Fit</h2></div>
			<div class="mk-flow-row">
				<div><b>Estudios</b><span>subida privada, uno por uno</span></div><i><?php echo self::icon( 'arrow' ); // phpcs:ignore ?></i>
				<div><b>Valores</b><span>propuestos y confirmados</span></div><i><?php echo self::icon( 'arrow' ); // phpcs:ignore ?></i>
				<div><b>Informe FIT</b><span>hallazgos y órdenes</span></div><i><?php echo self::icon( 'arrow' ); // phpcs:ignore ?></i>
				<div><b>Plan del mes</b><span>por factor</span></div><i><?php echo self::icon( 'arrow' ); // phpcs:ignore ?></i>
				<div><b>Aprobación</b><span>4 firmas</span></div><i><?php echo self::icon( 'arrow' ); // phpcs:ignore ?></i>
				<div><b>Perfil</b><span>el paciente lo vive</span></div>
			</div>
			<div class="mk-center-row"><button type="button" class="mk-btn" data-mk-open="<?php echo esc_url( $demo . 'hub-equipo.html?v=' . MAGEN_HUB_VERSION ); ?>" data-mk-title="Vista del especialista · MAGEN Fit Hub">Recorrer la vista del especialista <?php echo self::icon( 'arrow' ); // phpcs:ignore ?></button></div>
		</section>
		<p class="mk-note">MAGEN Fit es una herramienta de apoyo. El diagnóstico, la prescripción y el plan final son siempre del profesional que trata al paciente.</p>
	</div>
</section>

<!-- Para todos -->
<section class="mk-panel" id="pacientes" data-mk-panel="pacientes">
	<div class="mk-wrap">
		<div class="mk-head">
			<span class="mk-kicker">Para el público en general</span>
			<h1>No es falta de voluntad</h1>
			<p>La obesidad es una enfermedad crónica en la que influyen los genes, las hormonas, el sueño y las emociones. Por eso MAGEN Fit no empieza con una dieta: empieza por entender a cada persona y le pone un equipo al lado.</p>
		</div>
		<div class="mk-split">
			<div class="mk-phone" aria-hidden="true">
				<div class="mk-phone-in">
					<div class="mk-ph-top"><b>Hoy</b><span>Martes</span></div>
					<div class="mk-ph-ring"><svg viewBox="0 0 120 120"><circle cx="60" cy="60" r="50"/><circle cx="60" cy="60" r="50" class="mk-ph-arc"/></svg><span><b>5/6</b>metas</span></div>
					<ul class="mk-ph-list">
						<li class="ok"><?php echo self::icon( 'drop' ); // phpcs:ignore ?>Agua · 2 litros</li>
						<li class="ok"><?php echo self::icon( 'run' ); // phpcs:ignore ?>8.000 pasos</li>
						<li class="ok"><?php echo self::icon( 'flask' ); // phpcs:ignore ?>Comidas del plan</li>
						<li><?php echo self::icon( 'sound' ); // phpcs:ignore ?>Audio de calma</li>
					</ul>
					<div class="mk-ph-level"><span><?php echo self::icon( 'trophy' ); // phpcs:ignore ?></span><div><b>Nivel 5 · Fuerza</b><i><s style="width:84%"></s></i><em>Racha de 26 días</em></div></div>
				</div>
			</div>
			<div class="mk-list">
				<div><?php echo self::icon( 'phone' ); // phpcs:ignore ?><span><b>Tu plan, en tu bolsillo</b>Metas del día, tu plan del mes, tu progreso y tus logros, en cuatro pestañas simples.</span></div>
				<div><?php echo self::icon( 'sound' ); // phpcs:ignore ?><span><b>Audios y videos guiados</b>Relajación, sueño y motivación, preparados según tu análisis y narrados con calma.</span></div>
				<div><?php echo self::icon( 'people' ); // phpcs:ignore ?><span><b>Un equipo detrás de ti</b>Endocrinólogo, nutricionista, psicólogo y entrenador revisan tu caso cada mes.</span></div>
				<div><?php echo self::icon( 'trophy' ); // phpcs:ignore ?><span><b>Cada logro se celebra</b>Rachas, niveles e insignias que hacen visible el esfuerzo de cada día.</span></div>
				<div><?php echo self::icon( 'target' ); // phpcs:ignore ?><span><b>Metas reales, sin promesas mágicas</b>Medimos el avance cada mes y ajustamos el plan. Paso a paso, sin culpa.</span></div>
			</div>
		</div>

		<section class="mk-block">
			<div class="mk-intro"><span class="mk-kicker">Estilo de vida</span><h2>Pequeños hábitos que suman</h2><p>Lo que MAGEN Fit acompaña cada día, siempre dentro del plan que aprueba el equipo.</p></div>
			<div class="mk-grid4">
				<?php
				echo self::card( 'drop', 'Agua', 'Una meta diaria sencilla, y una de las primeras rachas que se consiguen.', 'mk-soft' ); // phpcs:ignore
				echo self::card( 'run', 'Movimiento', 'Pasos y una rutina que empieza donde estás y avanza contigo, con un entrenador.', 'mk-soft' ); // phpcs:ignore
				echo self::card( 'heart', 'Comida real', 'Un plan de alimentación hecho para ti, con comidas que se pueden preparar en casa.', 'mk-soft' ); // phpcs:ignore
				echo self::card( 'moon', 'Descanso y calma', 'Dormir bien y bajar el estrés también son tratamiento: para eso están los audios guiados.', 'mk-soft' ); // phpcs:ignore
				?>
			</div>
		</section>
		<section class="mk-band">
			<div><h2>Mira lo que ve un paciente</h2><p>El perfil de Valentina y el de Daniel, con su día, su plan, su progreso y sus logros.</p></div>
			<button type="button" class="mk-btn mk-btn-lg mk-btn-light" data-mk-go="demos">Ver los perfiles <?php echo self::icon( 'arrow' ); // phpcs:ignore ?></button>
		</section>
		<p class="mk-note">MAGEN Fit no sustituye la consulta médica. Los resultados dependen de cada persona y se revisan con el equipo.</p>
	</div>
</section>

<!-- Demos -->
<section class="mk-panel" id="demos" data-mk-panel="demos">
	<div class="mk-wrap">
		<div class="mk-head">
			<span class="mk-kicker">Los dos demos</span>
			<h1>Tócalo todo: no se guarda nada</h1>
			<p>Copias para mirar y tocar: se pueden pulsar las pestañas, abrir las tarjetas y reproducir el contenido, pero no están conectadas a nada y no envían datos. Los pacientes son ficticios.</p>
		</div>
		<div class="mk-demos">
		<?php foreach ( self::demos() as $i => $d ) : ?>
			<article class="mk-demo mk-demo-<?php echo (int) $i + 1; ?>">
				<header>
					<span class="mk-demo-avatar"><?php echo esc_html( mb_substr( $d['name'], 0, 1 ) ); ?></span>
					<div><span class="mk-demo-tag"><?php echo esc_html( $d['tag'] ); ?></span><h2><?php echo esc_html( $d['name'] ); ?></h2><small><?php echo esc_html( $d['code'] ); ?> · paciente ficticio</small></div>
				</header>
				<p><?php echo esc_html( $d['text'] ); ?></p>
				<ul><?php foreach ( $d['facts'] as $f ) : ?><li><?php echo self::icon( 'check' ); // phpcs:ignore ?><?php echo esc_html( $f ); ?></li><?php endforeach; ?></ul>
				<div class="mk-demo-btns">
					<button type="button" class="mk-btn" data-mk-open="<?php echo esc_url( $demo . $d['patient'] . '?v=' . MAGEN_HUB_VERSION ); ?>" data-mk-title="<?php echo esc_attr( 'Perfil de ' . $d['name'] ); ?>"><?php echo self::icon( 'user' ); // phpcs:ignore ?> Perfil del paciente</button>
					<button type="button" class="mk-btn mk-btn-ghost" data-mk-open="<?php echo esc_url( $demo . $d['team'] . '?v=' . MAGEN_HUB_VERSION ); ?>" data-mk-title="<?php echo esc_attr( $d['name'] . ' · vista del especialista' ); ?>"><?php echo self::icon( 'steth' ); // phpcs:ignore ?> Vista del especialista</button>
				</div>
			</article>
		<?php endforeach; ?>
		</div>
		<p class="mk-note">Consejo para presentar: abre primero el perfil del paciente (lo que vive cada día) y después la vista del especialista (cómo se llegó a ese plan).</p>
	</div>
</section>

<!-- Reels -->
<section class="mk-panel" id="reels" data-mk-panel="reels">
	<div class="mk-wrap">
		<div class="mk-head">
			<span class="mk-kicker">Instagram</span>
			<h1>Cinco reels de MAGEN Fit</h1>
			<p>Videos verticales en español sobre salud, tecnología médica y estilo de vida, con su texto para la publicación. Descárgalos y publícalos tal cual.</p>
		</div>
		<div class="mk-reels">
		<?php
		list( $rdir, $rurl ) = Magen_Hub_MktFit::reel_dir();
		$missing             = array();
		foreach ( self::reels() as $k => $r ) :
			$has = is_file( $rdir . $r['file'] . '.mp4' );
			if ( ! $has ) {
				$missing[] = $r['file'] . '.mp4';
			}
			?>
			<article class="mk-reel">
				<div class="mk-reel-media">
				<?php if ( $has ) : ?>
					<video controls preload="none" playsinline<?php echo is_file( $rdir . $r['file'] . '.jpg' ) ? ' poster="' . esc_url( $rurl . $r['file'] . '.jpg' ) . '"' : ''; ?>><source src="<?php echo esc_url( $rurl . $r['file'] . '.mp4' ); ?>" type="video/mp4"></video>
				<?php else : ?>
					<div class="mk-reel-empty"><?php echo self::icon( 'play' ); // phpcs:ignore ?><span>Reel pendiente de subir</span></div>
				<?php endif; ?>
				</div>
				<div class="mk-reel-body">
					<span class="mk-reel-n"><?php echo (int) $k + 1; ?></span>
					<h2><?php echo esc_html( $r['title'] ); ?></h2>
					<p><?php echo esc_html( $r['text'] ); ?></p>
					<details><summary>Texto para la publicación</summary><pre data-mk-copy-src><?php echo esc_html( $r['copy'] ); ?></pre></details>
					<div class="mk-reel-btns">
						<?php if ( $has ) : ?><a class="mk-btn mk-btn-sm" href="<?php echo esc_url( Magen_Hub_MktFit::url( array( 'descargar' => $r['file'] ) ) ); ?>"><?php echo self::icon( 'download' ); // phpcs:ignore ?> Descargar</a><?php endif; ?>
						<button type="button" class="mk-btn mk-btn-sm mk-btn-ghost" data-mk-copy><?php echo self::icon( 'copy' ); // phpcs:ignore ?> <span>Copiar texto</span></button>
					</div>
				</div>
			</article>
		<?php endforeach; ?>
		</div>
		<?php if ( $missing && $staff ) : ?>
			<p class="mk-note">Para el equipo: sube <?php echo esc_html( implode( ', ', $missing ) ); ?> (con su portada .jpg) a <code>wp-content/uploads/magen-hub/mktfit/</code>.</p>
		<?php endif; ?>
	</div>
</section>
</main>
<footer class="mk-foot"><span>MAGEN Fit · Magen Fold</span><span>Página interna de marketing · no se indexa</span></footer>
<div class="mk-modal" hidden data-mk-modal role="dialog" aria-modal="true">
	<div class="mk-modal-bar"><strong data-mk-modal-title></strong><span class="mk-modal-tag">Demo · desconectada</span><button type="button" data-mk-close aria-label="Cerrar"><?php echo self::icon( 'close' ); // phpcs:ignore ?></button></div>
	<iframe title="Demo MAGEN Fit" data-mk-frame sandbox="allow-scripts allow-popups" referrerpolicy="no-referrer"></iframe>
</div>
<script src="<?php echo esc_url( MAGEN_HUB_URL . 'assets/mktfit.js?v=' . MAGEN_HUB_VERSION ); ?>"></script>
<?php if ( class_exists( 'Magen_Security' ) ) { Magen_Security::idle_script(); } ?>
</body>
</html>
		<?php
	}
}
