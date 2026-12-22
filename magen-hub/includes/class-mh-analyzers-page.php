<?php
/**
 * HTML of the «Analizadores» internal page: analyzers, «Antes y después» (view-only cases), MAGEN Fit demo (static and disconnected) and training videos.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_Analyzers_Page {

	/** Training videos (Spanish). Files go to wp-content/uploads/magen-hub/videos/<file>.mp4 (+ .jpg poster, .vtt captions). */
	public static function videos() {
		return apply_filters( 'magen_hub_analyzer_videos', array(
			array( 'file' => 'ngs-1-cargar-informe', 'title' => '1. Cargar el informe del laboratorio', 'text' => 'Desde la página Analizadores hasta las variantes listas para revisar: subir el PDF, comprobar lo que se leyó y elegir el tipo de estudio.' ),
			array( 'file' => 'ngs-2-resultados-3d', 'title' => '2. Resultados y proteína en 3D', 'text' => 'Qué significa cada resultado, cómo leer la clasificación de las variantes y cómo usar el visor 3D de la proteína.' ),
			array( 'file' => 'ngs-3-informe-final', 'title' => '3. El informe final', 'text' => 'Generar el informe completo y el del paciente, y qué lleva cada parte.' ),
		) );
	}

	/** Program videos of magenfold.com (pedido de muo: «los del home»): uploads/magen-hub/videos/<file>.<lang>.mp4, same files as the website. */
	public static function program_videos() {
		return apply_filters( 'magen_hub_program_videos', array(
			array( 'file' => 'programa-ngs', 'title' => 'Magen Fold NGS en un minuto', 'text' => 'Del archivo de secuenciación al informe clínico: variantes, proteína en 3D, fármacos y nivel de evidencia.' ),
			array( 'file' => 'programa-cariotipo', 'title' => 'Sinapsa · Cariotipo en un minuto', 'text' => 'Del microscopio al cariograma: une las fotos, separa los cromosomas y propone la fórmula ISCN.' ),
		) );
	}

	/**
	 * Every other video MAGEN has (muo, 21-dic: «todos los videos que tenemos, desde MAGEN Fit, los que están en la
	 * página y todo lo demás»). Each group is a folder under uploads/magen-hub/ (zip «videos-biblioteca-*»); a video can
	 * come in several languages (<file>.<lang>.mp4) or in one (<file>.mp4), with an optional <file>.jpg poster.
	 */
	public static function library() {
		return apply_filters( 'magen_hub_video_library', array(
			'web'       => array( 'dir' => 'videos/web', 'title' => 'La web magenfold.com', 'items' => array(
				'quienes-somos' => 'Quiénes somos',
				'video-1'       => 'Cómo trabajamos 1 · Envías',
				'video-2'       => 'Cómo trabajamos 2 · Procesamos',
				'video-3'       => 'Cómo trabajamos 3 · Modelamos',
				'video-4'       => 'Cómo trabajamos 4 · Revisamos',
			) ),
			'instagram' => array( 'dir' => 'videos/instagram', 'title' => 'Reels de Instagram · Magen Fold', 'items' => array(
				'ig-1-una-letra'                  => 'Una letra',
				'ig-2-ningun-paciente-es-igual'   => 'Ningún paciente es igual',
				'ig-3-la-forma-de-la-vida'        => 'La forma de la vida',
				'ig-4-del-dato-a-la-esperanza'    => 'Del dato a la esperanza',
				'ig-5-la-historia-se-escribe-en-adn' => 'La historia se escribe en ADN',
				'ig-6-unete-a-la-mision'          => 'Únete a la misión',
			) ),
			'familias'  => array( 'dir' => 'videos/familias', 'title' => 'Reels de familias (inglés)', 'items' => array(
				'fam-1-what-we-pass-on'      => 'What we pass on',
				'fam-2-more-time-together'   => 'More time together',
				'fam-3-a-new-frontier'       => 'A new frontier',
			) ),
			'mktfit'    => array( 'dir' => 'mktfit', 'title' => 'MAGEN Fit · reels de marketing', 'items' => array(
				'fit-1-no-es-voluntad'       => 'No es voluntad',
				'fit-2-cuatro-especialistas' => 'Cuatro especialistas',
				'fit-3-tu-biologia'          => 'Tu biología',
				'fit-4-cada-dia-cuenta'      => 'Cada día cuenta',
				'fit-5-antes-y-despues'      => 'Antes y después',
			) ),
			'fit'       => array( 'dir' => 'videos/fit', 'title' => 'MAGEN Fit · videos guiados de las pacientes demo', 'items' => array(
				'MF-FIT-0001-porque'   => 'Valentina · Mi porqué',
				'MF-FIT-0001-respira'  => 'Valentina · Respira y suelta',
				'MF-FIT-0001-antojo'   => 'Valentina · La ola del antojo',
				'MF-FIT-0001-dormir'   => 'Valentina · Dormir profundo',
				'MF-FIT-0001-futuro'   => 'Valentina · Mi yo del futuro',
				'MF-FIT-0002-porque'   => 'Daniel · Mi porqué',
				'MF-FIT-0002-respira'  => 'Daniel · Respira y suelta',
				'MF-FIT-0002-despacio' => 'Daniel · Comer con calma',
				'MF-FIT-0002-dormir'   => 'Daniel · Dormir profundo',
				'MF-FIT-0002-futuro'   => 'Daniel · Mi yo del futuro',
			) ),
		) );
	}

	/** One video card: language chips when there are several, and download links. Empty string when no file exists. */
	private static function video_card( $dir, $url, $file, $title, $text = '' ) {
		$have = array();
		foreach ( self::langs() as $l => $ln ) {
			if ( is_file( $dir . $file . '.' . $l . '.mp4' ) ) {
				$have[ $l ] = array( $ln, $url . $file . '.' . $l );
			}
		}
		if ( ! $have && is_file( $dir . $file . '.mp4' ) ) {
			$have[''] = array( '', $url . $file );
		}
		if ( ! $have ) {
			return '';
		}
		$first  = key( $have );
		$base   = $have[ $first ][1];
		$vtt    = function ( $b ) use ( $dir, $url ) { return is_file( $dir . substr( $b, strlen( $url ) ) . '.vtt' ) ? $b . '.vtt' : ''; };
		$pfile  = is_file( $dir . $file . '.jpg' ) ? $file . '.jpg' : ( $first && is_file( $dir . $file . '.' . $first . '.jpg' ) ? $file . '.' . $first . '.jpg' : '' );
		$poster = $pfile ? ' poster="' . esc_url( $url . $pfile ) . '"' : '';
		$h      = '<article class="an-card an-video" data-vid><video controls preload="none" playsinline' . $poster . ' data-vid-player><source src="' . esc_url( $base . '.mp4' ) . '" type="video/mp4">'
			. ( $vtt( $base ) ? '<track kind="subtitles" srclang="' . esc_attr( $first ? $first : 'es' ) . '" label="' . esc_attr( $first ? $have[ $first ][0] : 'Subtítulos' ) . '" src="' . esc_url( $vtt( $base ) ) . '">' : '' )
			. '</video><h2>' . esc_html( $title ) . '</h2>' . ( $text ? '<p>' . esc_html( $text ) . '</p>' : '' );
		if ( count( $have ) > 1 ) {
			$h .= '<div class="an-dl"><span class="an-dl-l">Ver en</span>';
			foreach ( $have as $l => $v ) {
				$h .= '<button type="button" class="an-chip' . ( $l === $first ? ' is-on' : '' ) . '" data-vid-lang="' . esc_attr( $l ) . '" data-src="' . esc_url( $v[1] . '.mp4' ) . '" data-vtt="' . esc_url( $vtt( $v[1] ) ) . '" data-label="' . esc_attr( $v[0] ) . '">' . esc_html( strtoupper( $l ) ) . '</button>';
			}
			$h .= '</div>';
		}
		$h .= '<div class="an-dl"><span class="an-dl-l">' . self::icon( 'down' ) . ' Descargar</span>';
		foreach ( $have as $l => $v ) {
			$h .= '<a class="an-chip an-chip-dl" href="' . esc_url( $v[1] . '.mp4' ) . '" download="' . esc_attr( 'MAGEN-' . $file . ( $l ? '-' . $l : '' ) . '.mp4' ) . '">' . esc_html( $l ? strtoupper( $l ) : 'MP4' ) . '</a>';
		}
		return $h . '</div></article>';
	}

	public static function langs() {
		return array( 'es' => 'Español', 'en' => 'English', 'fr' => 'Français', 'he' => 'עברית' );
	}

	public static function video_dir() {
		$up = wp_upload_dir( null, false );
		return array( trailingslashit( $up['basedir'] ) . 'magen-hub/videos/', trailingslashit( $up['baseurl'] ) . 'magen-hub/videos/' );
	}

	/** MAGEN Fit demo: two static copies that send nothing anywhere (assets/demo-fit/). */
	public static function demos() {
		return array(
			array( 'file' => 'perfil-paciente.html', 'title' => 'Perfil del paciente', 'text' => 'Lo que ve la paciente en su perfil: el día de hoy, su plan del mes, el progreso y los logros, con audios y videos guiados.', 'icon' => 'user' ),
			array( 'file' => 'hub-equipo.html', 'title' => 'Vista interna del hub', 'text' => 'Cómo trabaja el equipo: la ficha de la paciente, sus estudios, el análisis por factor, el plan y la aprobación.', 'icon' => 'grid' ),
		);
	}

	private static function icon( $n ) {
		$p = array(
			'dna'    => '<path d="M7 3c0 6 10 6 10 12s-10 6-10 6M17 3c0 6-10 6-10 12M8 7h8M7.5 17h9M9.5 11h5"/>',
			'chromo' => '<path d="M8 3c-1.5 3-1.5 6 1 9-2.5 3-2.5 6-1 9M16 3c1.5 3 1.5 6-1 9 2.5 3 2.5 6 1 9M9 12h6"/>',
			'user'   => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
			'grid'   => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
			'play'   => '<circle cx="12" cy="12" r="9"/><path d="m10 8 6 4-6 4z"/>',
			'fit'    => '<path d="M20.8 8.6a5 5 0 0 0-8.8-3.2 5 5 0 0 0-8.8 3.2c0 5.4 8.8 11 8.8 11s8.8-5.6 8.8-11z"/><path d="M3.5 12h4l2-3 3 6 2-3h6"/>',
			'arrow'  => '<path d="M5 12h14M13 6l6 6-6 6"/>',
			'close'  => '<path d="M6 6l12 12M18 6 6 18"/>',
			'lock'   => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
			'compare'=> '<rect x="3" y="4" width="7" height="16" rx="1.5"/><rect x="14" y="4" width="7" height="16" rx="1.5"/><path d="M5.5 8h2M5.5 11h2M16.5 8h2M16.5 11h2M16.5 14h2"/>',
			'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
			'left'   => '<path d="M15 6l-6 6 6 6"/>',
			'right'  => '<path d="M9 6l6 6-6 6"/>',
			'plus'   => '<path d="M12 5v14M5 12h14"/>',
			'minus'  => '<path d="M5 12h14"/>',
			'doc'    => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
			'down'   => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
		);
		return '<svg class="an-ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . ( isset( $p[ $n ] ) ? $p[ $n ] : '' ) . '</svg>';
	}

	private static function head( $title ) {
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>' . esc_html( $title ) . ' · MAGEN</title>';
		if ( class_exists( 'Magen_Brand' ) ) {
			method_exists( 'Magen_Brand', 'panel_icons' ) ? Magen_Brand::panel_icons() : Magen_Brand::head_links();
		}
		echo '<link rel="stylesheet" href="' . esc_url( MAGEN_HUB_URL . 'assets/analyzers.css?v=' . MAGEN_HUB_VERSION ) . '">';
		echo '<link rel="stylesheet" href="' . esc_url( MAGEN_HUB_URL . 'assets/analyzers-cloud.css?v=' . MAGEN_HUB_VERSION ) . '"></head>';
	}

	public static function denied() {
		self::head( 'Sin acceso' );
		echo '<body class="an an-center"><div class="an-denied"><img src="' . esc_url( MAGEN_HUB_URL . 'assets/brand/magen-fold-mark.webp' ) . '" alt="Magen Fold"><h1>Esta cuenta no tiene acceso a esta página</h1><p>Es solo para el equipo interno de MAGEN. Pide el rol Interno al administrador.</p><a class="an-btn" href="' . esc_url( wp_logout_url( Magen_Hub_Analyzers::url() ) ) . '">Cambiar de usuario</a></div></body></html>';
	}

	public static function render() {
		$u     = wp_get_current_user();
		$staff = ! Magen_Hub_Analyzers::only( $u );
		$h     = (int) current_time( 'G' );
		$hello = $h < 12 ? 'Buenos días' : ( $h < 19 ? 'Buenas tardes' : 'Buenas noches' );
		self::head( 'Analizadores' );
		?>
<body class="an">
<header class="an-top">
	<a class="an-brand" href="<?php echo esc_url( Magen_Hub_Analyzers::url() ); ?>"><img src="<?php echo esc_url( MAGEN_HUB_URL . 'assets/brand/magen-fold-mark.webp' ); ?>" alt=""><span><strong>MAGEN</strong> Analizadores</span></a>
	<nav class="an-tabs" role="tablist">
		<a href="#analizadores" data-an-tab="analizadores" class="is-on"><?php echo self::icon( 'dna' ); // phpcs:ignore ?><span>Analizadores</span></a>
		<a href="#antes-despues" data-an-tab="antes-despues"><?php echo self::icon( 'compare' ); // phpcs:ignore ?><span>Antes y después</span></a>
		<a href="#demo-fit" data-an-tab="demo-fit"><?php echo self::icon( 'fit' ); // phpcs:ignore ?><span>Demo MAGEN Fit</span></a>
		<a href="#videos" data-an-tab="videos"><?php echo self::icon( 'play' ); // phpcs:ignore ?><span>Videos</span></a>
		<?php if ( Magen_Hub_Docs::can_see( $u ) ) : ?><a href="#documentos" data-an-tab="documentos"><?php echo self::icon( 'doc' ); // phpcs:ignore ?><span>Documentos</span></a><?php endif; ?>
	</nav>
	<div class="an-user">
		<?php echo method_exists( 'Magen_Brand', 'site_link' ) ? Magen_Brand::site_link( 'an-site' ) : '<a class="magen-site-link an-site" href="https://magenfold.com/" target="_blank" rel="noopener"><span>magenfold.com</span></a>'; // phpcs:ignore ?>
		<?php if ( class_exists( 'Magen_Hub_MktFit' ) && user_can( $u, Magen_Hub_MktFit::CAP ) ) : ?><a href="<?php echo esc_url( Magen_Hub_MktFit::url() ); ?>">MKT Fit</a><?php endif; ?>
		<?php if ( $staff && Magen_Hub::can() ) : ?><a href="<?php echo esc_url( Magen_Hub_Console::url( array( 'v' => 'analizadores' ) ) ); ?>">MAGEN Hub</a><?php endif; ?>
		<span class="an-avatar"><?php echo esc_html( strtoupper( mb_substr( $u->display_name, 0, 1 ) ) ); ?></span>
		<span class="an-who"><strong><?php echo esc_html( $u->display_name ); ?></strong><a href="<?php echo esc_url( wp_logout_url( Magen_Hub_Analyzers::url() ) ); ?>">Salir</a></span>
	</div>
</header>
<main class="an-main">
	<section class="an-hero">
		<h1><?php echo esc_html( $hello . ', ' . $u->display_name ); ?></h1>
		<p>Aquí están las herramientas de MAGEN a las que tienes acceso. Todo lo que hagas queda dentro de este sitio privado.</p>
	</section>

	<section class="an-panel is-on" id="analizadores" data-an-panel="analizadores">
		<div class="an-grid">
		<?php foreach ( Magen_Hub_Analyzers::analyzers() as $k => $a ) : ?>
			<?php $ok = ! empty( $a['active'] ) && ! empty( $a['url'] ); ?>
			<article class="an-card an-tool<?php echo $ok ? '' : ' is-off'; ?>">
				<span class="an-card-ico an-<?php echo esc_attr( $k ); ?>"><?php echo self::icon( $a['icon'] ); // phpcs:ignore ?></span>
				<h2><?php echo esc_html( $a['name'] ); ?> <small><?php echo esc_html( $a['brand'] ); ?></small></h2>
				<p><?php echo esc_html( $a['text'] ); ?></p>
				<?php if ( $ok ) : ?>
					<a class="an-btn" href="<?php echo esc_url( $a['url'] ); ?>">Abrir el analizador <?php echo self::icon( 'arrow' ); // phpcs:ignore ?></a>
				<?php else : ?>
					<span class="an-soon"><?php echo self::icon( 'lock' ); // phpcs:ignore ?> <?php echo esc_html( $staff ? 'No está instalado en este sitio. Instálalo o indica su dirección en MAGEN Hub → Ajustes.' : 'Todavía no está disponible.' ); ?></span>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
		</div>
		<p class="an-note">Los analizadores son herramientas de apoyo. El resultado lo revisa y firma un profesional.</p>
	</section>

	<?php $cases = Magen_Hub_Cases::all(); ?>
	<section class="an-panel" id="antes-despues" data-an-panel="antes-despues">
		<div class="an-intro"><h2>Antes y después del analizador NGS</h2><p>A la izquierda, el informe tal como llega del laboratorio; a la derecha, lo que entrega Magen Fold con ese mismo informe. Los casos son solo para ver en pantalla: no se descargan ni se imprimen.</p></div>
		<?php if ( $cases ) : ?>
		<div class="an-cs-tools">
			<label class="an-cs-search"><?php echo self::icon( 'search' ); // phpcs:ignore ?><input type="search" placeholder="Buscar por enfermedad, gen o código" data-cs-q aria-label="Buscar caso"></label>
			<div class="an-seg" role="group" aria-label="Tipo de caso">
				<button type="button" class="is-on" data-cs-group="">Todos <b><?php echo count( $cases ); ?></b></button>
				<button type="button" data-cs-group="clinico">Clínicos <b><?php echo count( wp_list_filter( $cases, array( 'group' => 'clinico' ) ) ); ?></b></button>
				<button type="button" data-cs-group="prueba">De prueba <b><?php echo count( wp_list_filter( $cases, array( 'group' => 'prueba' ) ) ); ?></b></button>
			</div>
		</div>
		<ol class="an-cs-list" data-cs-list>
		<?php foreach ( $cases as $i => $c ) : ?>
			<li class="an-cs" data-cs-i="<?php echo (int) $i; ?>" data-cs-group-of="<?php echo esc_attr( $c['group'] ); ?>" data-cs-text="<?php echo esc_attr( strtolower( remove_accents( $c['code'] . ' ' . $c['title'] . ' ' . $c['gene'] . ' ' . $c['study'] . ' ' . $c['result'] ) ) ); ?>">
				<button type="button" data-cs-open="<?php echo (int) $i; ?>">
					<span class="an-cs-code"><?php echo esc_html( $c['code'] ); ?><em><?php echo 'clinico' === $c['group'] ? 'Caso clínico anonimizado' : 'Caso de prueba'; ?></em></span>
					<span class="an-cs-main"><strong><?php echo esc_html( $c['title'] ); ?><?php if ( $c['gene'] ) : ?> <i><?php echo esc_html( $c['gene'] ); ?></i><?php endif; ?></strong><small><?php echo esc_html( $c['study'] ); ?></small><span class="an-cs-res"><?php echo esc_html( $c['result'] ); ?></span></span>
					<span class="an-cs-go"><?php echo self::icon( 'compare' ); // phpcs:ignore ?><span>Ver antes y después</span></span>
				</button>
			</li>
		<?php endforeach; ?>
		</ol>
		<p class="an-note" data-cs-empty hidden>Ningún caso coincide con la búsqueda.</p>
		<script type="application/json" id="an-cs-data"><?php echo wp_json_encode( array( 'cases' => $cases, 'src' => add_query_arg( array( 'caso' => '__C__', 'pag' => '__P__' ), Magen_Hub_Analyzers::url() ), 'mark' => 'MAGEN · ' . $u->display_name . ' · ' . wp_date( 'd/m/Y' ) . ' · solo lectura' ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); ?></script>
		<?php else : ?>
		<div class="an-card an-cs-none"><span class="an-card-ico"><?php echo self::icon( 'compare' ); // phpcs:ignore ?></span><h2>Todavía no hay casos cargados</h2><p><?php echo esc_html( $staff ? 'Súbelos en MAGEN Hub → Analizadores → Casos «Antes y después» (paquete casos-antes-despues.zip).' : 'Pronto vas a ver aquí los casos.' ); ?></p></div>
		<?php endif; ?>
	</section>

	<section class="an-panel" id="demo-fit" data-an-panel="demo-fit">
		<div class="an-intro"><h2>Demo de MAGEN Fit</h2><p>Una copia para mirar y tocar: puedes pulsar las pestañas, abrir las tarjetas y reproducir el contenido, pero no está conectada a nada y no guarda ni envía datos. La paciente es ficticia.</p></div>
		<div class="an-grid">
		<?php foreach ( self::demos() as $d ) : ?>
			<article class="an-card">
				<span class="an-card-ico an-fit"><?php echo self::icon( $d['icon'] ); // phpcs:ignore ?></span>
				<h2><?php echo esc_html( $d['title'] ); ?></h2>
				<p><?php echo esc_html( $d['text'] ); ?></p>
				<button type="button" class="an-btn" data-an-demo="<?php echo esc_url( MAGEN_HUB_URL . 'assets/demo-fit/' . $d['file'] . '?v=' . MAGEN_HUB_VERSION ); ?>" data-an-title="<?php echo esc_attr( $d['title'] ); ?>">Abrir la demo <?php echo self::icon( 'arrow' ); // phpcs:ignore ?></button>
			</article>
		<?php endforeach; ?>
		</div>
	</section>

	<section class="an-panel" id="videos" data-an-panel="videos">
		<div class="an-intro"><h2>Videos</h2><p>Todos los videos de MAGEN: los programas, el analizador NGS paso a paso, la web magenfold.com, los reels de Instagram y los de MAGEN Fit. Puedes verlos aquí o descargarlos.</p></div>
		<?php
		list( $vdir, $vurl ) = self::video_dir();
		$missing             = array();
		?>
		<h3 class="an-sub">Los programas en un minuto (los de magenfold.com)</h3>
		<div class="an-videos">
		<?php
		foreach ( self::program_videos() as $pv ) :
			$have = array();
			foreach ( self::langs() as $l => $ln ) {
				if ( is_file( $vdir . $pv['file'] . '.' . $l . '.mp4' ) ) {
					$have[ $l ] = $ln;
				} else {
					$missing[] = $pv['file'] . '.' . $l . '.mp4';
				}
			}
			$first = $have ? key( $have ) : '';
			?>
			<article class="an-card an-video" data-vid>
				<?php if ( $have ) : ?>
					<video controls preload="none" playsinline<?php echo is_file( $vdir . $pv['file'] . '.jpg' ) ? ' poster="' . esc_url( $vurl . $pv['file'] . '.jpg' ) . '"' : ''; ?> data-vid-player>
						<source src="<?php echo esc_url( $vurl . $pv['file'] . '.' . $first . '.mp4' ); ?>" type="video/mp4">
						<?php if ( is_file( $vdir . $pv['file'] . '.' . $first . '.vtt' ) ) : ?><track kind="subtitles" srclang="<?php echo esc_attr( $first ); ?>" label="<?php echo esc_attr( $have[ $first ] ); ?>" src="<?php echo esc_url( $vurl . $pv['file'] . '.' . $first . '.vtt' ); ?>"><?php endif; ?>
					</video>
				<?php else : ?>
					<div class="an-video-empty"><?php echo self::icon( 'play' ); // phpcs:ignore ?><span>Video pendiente de subir</span></div>
				<?php endif; ?>
				<h2><?php echo esc_html( $pv['title'] ); ?></h2>
				<p><?php echo esc_html( $pv['text'] ); ?></p>
				<?php if ( $have ) : ?>
				<div class="an-dl">
					<span class="an-dl-l">Ver en</span>
					<?php foreach ( $have as $l => $ln ) : ?>
						<button type="button" class="an-chip<?php echo $l === $first ? ' is-on' : ''; ?>" data-vid-lang="<?php echo esc_attr( $l ); ?>" data-src="<?php echo esc_url( $vurl . $pv['file'] . '.' . $l . '.mp4' ); ?>" data-vtt="<?php echo is_file( $vdir . $pv['file'] . '.' . $l . '.vtt' ) ? esc_url( $vurl . $pv['file'] . '.' . $l . '.vtt' ) : ''; ?>" data-label="<?php echo esc_attr( $ln ); ?>"><?php echo esc_html( strtoupper( $l ) ); ?></button>
					<?php endforeach; ?>
				</div>
				<div class="an-dl">
					<span class="an-dl-l"><?php echo self::icon( 'down' ); // phpcs:ignore ?> Descargar</span>
					<?php foreach ( $have as $l => $ln ) : ?>
						<a class="an-chip an-chip-dl" href="<?php echo esc_url( $vurl . $pv['file'] . '.' . $l . '.mp4' ); ?>" download="<?php echo esc_attr( 'MAGEN-' . $pv['file'] . '-' . $l . '.mp4' ); ?>" title="<?php echo esc_attr( 'Descargar el video en ' . $ln ); ?>"><?php echo esc_html( strtoupper( $l ) ); ?></a>
					<?php endforeach; ?>
				</div>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
		</div>
		<h3 class="an-sub">El analizador NGS paso a paso</h3>
		<div class="an-videos">
		<?php
		foreach ( self::videos() as $v ) :
			$has = is_file( $vdir . $v['file'] . '.mp4' );
			if ( ! $has ) {
				$missing[] = $v['file'] . '.mp4';
			}
			?>
			<article class="an-card an-video">
				<?php if ( $has ) : ?>
					<video controls preload="none" playsinline<?php echo is_file( $vdir . $v['file'] . '.jpg' ) ? ' poster="' . esc_url( $vurl . $v['file'] . '.jpg' ) . '"' : ''; ?>>
						<source src="<?php echo esc_url( $vurl . $v['file'] . '.mp4' ); ?>" type="video/mp4">
						<?php if ( is_file( $vdir . $v['file'] . '.vtt' ) ) : ?><track kind="subtitles" srclang="es" label="Español" src="<?php echo esc_url( $vurl . $v['file'] . '.vtt' ); ?>"><?php endif; ?>
					</video>
				<?php else : ?>
					<div class="an-video-empty"><?php echo self::icon( 'play' ); // phpcs:ignore ?><span>Video pendiente de subir</span></div>
				<?php endif; ?>
				<h2><?php echo esc_html( $v['title'] ); ?></h2>
				<p><?php echo esc_html( $v['text'] ); ?></p>
				<?php if ( $has ) : ?><div class="an-dl"><a class="an-chip an-chip-dl" href="<?php echo esc_url( $vurl . $v['file'] . '.mp4' ); ?>" download="<?php echo esc_attr( 'MAGEN-' . $v['file'] . '.mp4' ); ?>"><?php echo self::icon( 'down' ); // phpcs:ignore ?>&nbsp;Descargar</a></div><?php endif; ?>
			</article>
		<?php endforeach; ?>
		</div>
		<?php
		$up    = wp_upload_dir( null, false );
		$empty = array();
		foreach ( self::library() as $g ) :
			$gdir  = trailingslashit( $up['basedir'] ) . 'magen-hub/' . trailingslashit( $g['dir'] );
			$gurl  = trailingslashit( $up['baseurl'] ) . 'magen-hub/' . trailingslashit( $g['dir'] );
			$cards = '';
			foreach ( $g['items'] as $file => $title ) {
				$cards .= self::video_card( $gdir, $gurl, $file, $title );
			}
			if ( '' === $cards ) {
				$empty[] = 'magen-hub/' . $g['dir'] . '/';
				continue;
			}
			?>
			<h3 class="an-sub"><?php echo esc_html( $g['title'] ); ?></h3>
			<div class="an-videos"><?php echo $cards; // phpcs:ignore -- escaped in video_card() ?></div>
		<?php endforeach; ?>
		<?php if ( $empty && $staff ) : ?>
			<p class="an-note">Para el equipo: faltan por subir los videos de <?php echo esc_html( implode( ', ', $empty ) ); ?> (descomprime los zips «videos-biblioteca» dentro de <code>wp-content/uploads/</code>).</p>
		<?php endif; ?>
		<?php if ( $missing && $staff ) : ?>
			<p class="an-note">Para el equipo: sube <?php echo esc_html( implode( ', ', $missing ) ); ?> (con su .jpg y .vtt) a <code>wp-content/uploads/magen-hub/videos/</code>.</p>
		<?php endif; ?>
	</section>
	<?php if ( Magen_Hub_Docs::can_see( $u ) ) : ?>
	<section class="an-panel" id="documentos" data-an-panel="documentos">
		<div class="an-intro"><h2>Documentos internos</h2><p>Solo para socios y abogados de MAGEN. Son confidenciales: no los reenvíes ni los publiques. Cada descarga queda registrada con tu usuario.</p></div>
		<?php $docs = Magen_Hub_Docs::all(); ?>
		<?php if ( $docs ) : ?>
		<div class="an-grid">
			<?php foreach ( $docs as $d ) : ?>
			<article class="an-card">
				<span class="an-card-ico"><?php echo self::icon( 'doc' ); // phpcs:ignore ?></span>
				<h2><?php echo esc_html( $d['title'] ); ?> <small><?php echo esc_html( strtoupper( $d['ext'] ) ); ?></small></h2>
				<p><?php echo esc_html( size_format( $d['size'] ) . ' · actualizado el ' . wp_date( 'd/m/Y', $d['time'] ) ); ?></p>
				<a class="an-btn" href="<?php echo esc_url( Magen_Hub_Docs::url( $d['name'] ) ); ?>" download><?php echo self::icon( 'down' ); // phpcs:ignore ?> Descargar</a>
			</article>
			<?php endforeach; ?>
		</div>
		<?php else : ?>
			<p class="an-note">Todavía no hay documentos. El administrador los sube en MAGEN Hub → Analizadores.</p>
		<?php endif; ?>
	</section>
	<?php endif; ?>
</main>
<div class="an-modal" hidden data-an-modal>
	<div class="an-modal-bar"><strong data-an-modal-title></strong><span class="an-modal-tag">Demo · desconectada</span><button type="button" data-an-close aria-label="Cerrar"><?php echo self::icon( 'close' ); // phpcs:ignore ?></button></div>
	<iframe title="Demo MAGEN Fit" data-an-frame sandbox="allow-scripts allow-popups" referrerpolicy="no-referrer"></iframe>
</div>
<div class="an-cmp" hidden data-cmp role="dialog" aria-modal="true" aria-label="Antes y después">
	<div class="an-cmp-bar">
		<button type="button" class="an-cmp-nav" data-cmp-prev aria-label="Caso anterior"><?php echo self::icon( 'left' ); // phpcs:ignore ?></button>
		<div class="an-cmp-title"><strong data-cmp-title></strong><small data-cmp-sub></small></div>
		<button type="button" class="an-cmp-nav" data-cmp-next aria-label="Caso siguiente"><?php echo self::icon( 'right' ); // phpcs:ignore ?></button>
		<div class="an-cmp-zoom"><button type="button" data-cmp-zoom="-1" aria-label="Alejar"><?php echo self::icon( 'minus' ); // phpcs:ignore ?></button><span data-cmp-zoom-l>100%</span><button type="button" data-cmp-zoom="1" aria-label="Acercar"><?php echo self::icon( 'plus' ); // phpcs:ignore ?></button></div>
		<span class="an-modal-tag">Solo lectura</span>
		<button type="button" class="an-cmp-x" data-cmp-close aria-label="Cerrar"><?php echo self::icon( 'close' ); // phpcs:ignore ?></button>
	</div>
	<div class="an-seg an-cmp-side" role="group" aria-label="Qué informe ver"><button type="button" class="is-on" data-cmp-side="before">Antes</button><button type="button" data-cmp-side="after">Después</button></div>
	<div class="an-cmp-body" data-cmp-body>
		<section class="an-cmp-col is-before" data-cmp-col="before">
			<header><span class="an-cmp-badge">Antes</span><strong>Informe del laboratorio</strong></header>
			<div class="an-cmp-pages" data-cmp-pages="before"></div>
		</section>
		<section class="an-cmp-col is-after" data-cmp-col="after">
			<header><span class="an-cmp-badge">Después</span><strong>Magen Fold</strong>
				<span class="an-seg an-seg-sm" data-cmp-kind><button type="button" data-cmp-v="completo">Completo</button><button type="button" data-cmp-v="paciente">Paciente</button></span>
				<span class="an-seg an-seg-sm" data-cmp-lang><button type="button" data-cmp-l="es">ES</button><button type="button" data-cmp-l="en">EN</button></span>
			</header>
			<div class="an-cmp-pages" data-cmp-pages="after"></div>
		</section>
	</div>
</div>
<script src="<?php echo esc_url( MAGEN_HUB_URL . 'assets/analyzers.js?v=' . MAGEN_HUB_VERSION ); ?>"></script>
<script src="<?php echo esc_url( MAGEN_HUB_URL . 'assets/analyzers-cloud.js?v=' . MAGEN_HUB_VERSION ); ?>"></script>
<?php if ( class_exists( 'Magen_Security' ) ) { Magen_Security::idle_script(); } ?>
</body>
</html>
		<?php
	}
}
