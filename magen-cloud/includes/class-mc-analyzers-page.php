<?php
/**
 * «Analizadores» page of magenfold.com (magenfold.com/analizadores/): the same page as the hub's internal
 * «Analizadores» (same look, same tabs), for the people of a customer laboratory, plus:
 *
 * - «Carga de documento»: choose the analyzer, drop the lab report or the metaphase photos and go straight into the
 *   analyzer with the document already loaded (it uses one analysis, like any document loaded in the analyzer).
 *   The files stay in the browser (IndexedDB of this site) until the analyzer page, opened through the mirror,
 *   picks them up.
 * - «Videos» with a download button: the training videos and the program videos in every language.
 *
 * The analyzers open through the mirror (Magen_Cloud_Mirror): the browser never sees the hub. The «Antes y después»
 * cases live on the hub and are fetched server side with a signed permit; their pages are view-only images.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Analyzers_Page {

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'maybe_render' ), 1 );
	}

	public static function slug() {
		$s = trim( (string) Magen_Cloud::setting( 'analyzers_slug' ), '/' );
		return '' !== $s ? $s : 'analizadores';
	}

	public static function url( $args = array() ) {
		$url = home_url( '/' . self::slug() . '/' );
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	private static function is_request() {
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( $home && 0 === strpos( $path, $home ) ) {
			$path = trim( substr( $path, strlen( $home ) ), '/' );
		}
		return self::slug() === $path || isset( $_GET['magen_cloud_analizadores'] ); // phpcs:ignore
	}

	public static function maybe_render() {
		if ( ! self::is_request() ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			$login = class_exists( 'Magen_Portal' ) && method_exists( 'Magen_Portal', 'portal_url' ) ? Magen_Portal::portal_url() : wp_login_url( self::url() );
			wp_safe_redirect( add_query_arg( 'redirect_to', rawurlencode( self::url() ), $login ) );
			exit;
		}
		$t = Magen_Cloud_App::pick_tenant( Magen_Cloud_Tenants::of_user( get_current_user_id() ) );
		if ( ! $t ) {
			wp_safe_redirect( Magen_Cloud::app_url() ); // No laboratory yet: create it first.
			exit;
		}
		nocache_headers();
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( isset( $_GET['caso'], $_GET['pag'] ) ) { // phpcs:ignore
			self::case_page( $t );
		}
		self::render( $t );
		exit;
	}

	/* ---------- data ---------- */

	/** Training videos (Spanish). Files: wp-content/uploads/magen-cloud/videos/<file>.mp4 (+ .jpg poster, .vtt captions). */
	public static function videos() {
		return apply_filters( 'magen_cloud_analyzer_videos', array(
			array( 'file' => 'ngs-1-cargar-informe', 'title' => '1. Cargar el informe del laboratorio', 'text' => 'Desde la página Analizadores hasta las variantes listas para revisar: subir el PDF, comprobar lo que se leyó y elegir el tipo de estudio.' ),
			array( 'file' => 'ngs-2-resultados-3d', 'title' => '2. Resultados y proteína en 3D', 'text' => 'Qué significa cada resultado, cómo leer la clasificación de las variantes y cómo usar el visor 3D de la proteína.' ),
			array( 'file' => 'ngs-3-informe-final', 'title' => '3. El informe final', 'text' => 'Generar el informe completo y el del paciente, y qué lleva cada parte.' ),
		) );
	}

	/** Program videos of the website (same files as the NGS and cariotipo pages): uploads/magen-fold/videos/<file>.<lang>.mp4 */
	public static function program_videos() {
		return apply_filters( 'magen_cloud_program_videos', array(
			array( 'file' => 'programa-ngs', 'title' => 'Magen Fold NGS en un minuto', 'text' => 'Del archivo de secuenciación al informe clínico: variantes, proteína en 3D, fármacos y nivel de evidencia.' ),
			array( 'file' => 'programa-cariotipo', 'title' => 'Sinapsa · Cariotipo en un minuto', 'text' => 'Del microscopio al cariograma: une las fotos, separa los cromosomas y propone la fórmula ISCN.' ),
		) );
	}

	public static function langs() {
		return array( 'es' => 'Español', 'en' => 'English', 'fr' => 'Français', 'he' => 'עברית' );
	}

	private static function dir( $sub ) {
		$up = wp_upload_dir( null, false );
		return array( trailingslashit( $up['basedir'] ) . $sub, trailingslashit( $up['baseurl'] ) . $sub );
	}

	/** MAGEN Fit demo: static copies that send nothing anywhere (assets/demo-fit/, same files as on the hub). */
	public static function demos() {
		return array(
			array( 'file' => 'perfil-paciente.html', 'title' => 'Perfil del paciente', 'text' => 'Lo que ve la paciente en su perfil: el día de hoy, su plan del mes, el progreso y los logros, con audios y videos guiados.', 'icon' => 'user' ),
			array( 'file' => 'hub-equipo.html', 'title' => 'Vista interna del equipo', 'text' => 'Cómo trabaja el equipo: la ficha de la paciente, sus estudios, el análisis por factor, el plan y la aprobación.', 'icon' => 'grid' ),
		);
	}

	/** Upload settings per analyzer for the «Carga de documento» tab. */
	private static function upload_kinds() {
		return apply_filters( 'magen_cloud_upload_kinds', array(
			'ngs'       => array( 'label' => 'NGS', 'accept' => '.pdf,.txt,.vcf,.vcf.gz,.tsv,.csv', 'multiple' => false, 'hint' => 'El informe del laboratorio en PDF, o el archivo de variantes (VCF, TXT, TSV). Un documento por análisis.' ),
			'cariotipo' => array( 'label' => 'Cariotipo', 'accept' => 'image/*', 'multiple' => true, 'hint' => 'Las fotos de la metafase (JPG, PNG o TIFF). Puedes elegir varias: todas juntas son un análisis.' ),
		) );
	}

	/** «Antes y después» cases from the hub (cached for 10 minutes). */
	private static function cases( $t ) {
		$c = get_transient( 'magen_cloud_cases' );
		if ( is_array( $c ) ) {
			return $c;
		}
		$res = Magen_Cloud_Mirror::hub_get( $t, 'magen_mirror_cases=list', 15 );
		if ( is_wp_error( $res ) || 200 !== (int) $res[0] ) {
			return array();
		}
		$j = json_decode( $res[2], true );
		$c = is_array( $j ) && isset( $j['cases'] ) && is_array( $j['cases'] ) ? $j['cases'] : array();
		set_transient( 'magen_cloud_cases', $c, 10 * MINUTE_IN_SECONDS );
		return $c;
	}

	/** One view-only page of a case, fetched from the hub. Only for the page script (X-Magen-Case header). */
	private static function case_page( $t ) {
		$id = sanitize_key( wp_unslash( $_GET['caso'] ) ); // phpcs:ignore
		$f  = sanitize_file_name( wp_unslash( $_GET['pag'] ) ); // phpcs:ignore
		if ( empty( $_SERVER['HTTP_X_MAGEN_CASE'] ) || ! preg_match( '/^[a-z0-9][a-z0-9-]{0,39}$/', $id ) || ! preg_match( '/^[a-z0-9][a-z0-9-]{0,39}\.webp$/', $f ) ) {
			status_header( 404 );
			exit;
		}
		$res = Magen_Cloud_Mirror::hub_get( $t, http_build_query( array( 'magen_mirror_cases' => 'img', 'caso' => $id, 'pag' => $f ) ), 30 );
		if ( is_wp_error( $res ) || 200 !== (int) $res[0] || 0 !== strpos( $res[2], 'RIFF' ) ) {
			status_header( 404 );
			exit;
		}
		header( 'Content-Type: image/webp' );
		header( 'Content-Length: ' . strlen( $res[2] ) );
		header( 'Content-Disposition: inline' );
		header( 'Cache-Control: private, no-store' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $res[2]; // phpcs:ignore -- WebP image.
		exit;
	}

	/* ---------- page ---------- */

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
			'upload' => '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/>',
			'file'   => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>',
			'down'   => '<path d="M12 4v12M7 11l5 5 5-5"/><path d="M5 20h14"/>',
		);
		return '<svg class="an-ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . ( isset( $p[ $n ] ) ? $p[ $n ] : '' ) . '</svg>';
	}

	private static function open_form( $app, $label, $disabled, $attr = '' ) {
		return '<form method="post" action="' . esc_url( Magen_Cloud::app_url() ) . '"' . $attr . '><input type="hidden" name="mc_action" value="open_app">' . wp_nonce_field( 'mc_open_app', '_mc', false, false ) . '<input type="hidden" name="app" value="' . esc_attr( $app ) . '"><button class="an-btn"' . ( $disabled ? ' disabled' : '' ) . '>' . esc_html( $label ) . ' ' . self::icon( 'arrow' ) . '</button></form>';
	}

	private static function render( $t ) {
		$u       = wp_get_current_user();
		$staff   = Magen_Cloud::can_manage();
		$h       = (int) current_time( 'G' );
		$hello   = $h < 12 ? 'Buenos días' : ( $h < 19 ? 'Buenas tardes' : 'Buenas noches' );
		$bal     = Magen_Cloud_Credits::balance( $t );
		$can     = Magen_Cloud_Tenants::role_can( $t['member_role'], 'cases' );
		$usable  = Magen_Cloud_Tenants::can_use( $t );
		$why     = ! $usable ? (string) Magen_Cloud_Tenants::why_blocked( $t ) : ( ! $can ? 'Tu rol en el laboratorio solo permite ver.' : ( 0 === $bal ? 'Tu laboratorio no tiene análisis disponibles. ' . ( 'auto' === Magen_Cloud_Credits::mode( $t ) ? 'Se recargan con el próximo período pagado.' : 'Pide una recarga al equipo MAGEN.' ) : '' ) );
		$blocked = '' !== $why || ! Magen_Cloud_Mirror::ready();
		$apps    = Magen_Cloud_Mirror::apps();
		$icons   = array( 'ngs' => 'dna', 'cariotipo' => 'chromo' );
		$brands  = array( 'ngs' => 'Magen Fold', 'cariotipo' => 'Sinapsa' );
		$v       = MAGEN_CLOUD_VERSION;
		$mark    = MAGEN_CLOUD_URL . 'assets/brand/magen-fold-mark.webp';
		header( 'Content-Type: text/html; charset=utf-8' );
		?><!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>Analizadores · MAGEN</title>
<?php if ( class_exists( 'Magen_Brand' ) ) { method_exists( 'Magen_Brand', 'panel_icons' ) ? Magen_Brand::panel_icons() : Magen_Brand::head_links(); } ?>
<link rel="stylesheet" href="<?php echo esc_url( MAGEN_CLOUD_URL . 'assets/analyzers.css?v=' . $v ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( MAGEN_CLOUD_URL . 'assets/analyzers-cloud.css?v=' . $v ); ?>">
</head>
<body class="an">
<header class="an-top">
	<a class="an-brand" href="<?php echo esc_url( self::url() ); ?>"><img src="<?php echo esc_url( $mark ); ?>" alt=""><span><strong>MAGEN</strong> Analizadores</span></a>
	<nav class="an-tabs" role="tablist">
		<a href="#analizadores" data-an-tab="analizadores" class="is-on"><?php echo self::icon( 'dna' ); // phpcs:ignore ?><span>Analizadores</span></a>
		<a href="#carga" data-an-tab="carga"><?php echo self::icon( 'upload' ); // phpcs:ignore ?><span>Carga de documento</span></a>
		<a href="#antes-despues" data-an-tab="antes-despues"><?php echo self::icon( 'compare' ); // phpcs:ignore ?><span>Antes y después</span></a>
		<a href="#demo-fit" data-an-tab="demo-fit"><?php echo self::icon( 'fit' ); // phpcs:ignore ?><span>Demo MAGEN Fit</span></a>
		<a href="#videos" data-an-tab="videos"><?php echo self::icon( 'play' ); // phpcs:ignore ?><span>Videos</span></a>
	</nav>
	<div class="an-user">
		<?php echo class_exists( 'Magen_Brand' ) && method_exists( 'Magen_Brand', 'site_link' ) ? Magen_Brand::site_link( 'an-site' ) : '<a class="magen-site-link an-site" href="' . esc_url( home_url( '/' ) ) . '"><span>magenfold.com</span></a>'; // phpcs:ignore ?>
		<a href="<?php echo esc_url( Magen_Cloud::app_url() ); ?>">Mi cuenta</a>
		<span class="an-avatar"><?php echo esc_html( strtoupper( mb_substr( $u->display_name, 0, 1 ) ) ); ?></span>
		<span class="an-who"><strong><?php echo esc_html( $u->display_name ); ?></strong><a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">Salir</a></span>
	</div>
</header>
<main class="an-main">
	<section class="an-hero">
		<h1><?php echo esc_html( $hello . ', ' . $u->display_name ); ?></h1>
		<p>Aquí están las herramientas de MAGEN de <?php echo esc_html( $t['name'] ); ?>. <span class="an-credit"><?php echo $bal < 0 ? 'Análisis sin límite en tu plan.' : 'Quedan <b>' . (int) $bal . '</b> análisis.'; // phpcs:ignore ?></span> Abrir un analizador no gasta: cada documento que cargas usa un análisis.</p>
		<?php if ( $why ) : ?><p class="an-warn"><?php echo esc_html( $why ); ?> <a href="<?php echo esc_url( Magen_Cloud::app_url( array( 'v' => 'facturas' ) ) ); ?>">Ver plan y facturas</a></p><?php endif; ?>
	</section>

	<section class="an-panel is-on" id="analizadores" data-an-panel="analizadores">
		<div class="an-grid">
		<?php foreach ( $apps as $k => $a ) : ?>
			<?php $ok = Magen_Cloud_Mirror::app_allowed( $t, $k ); ?>
			<article class="an-card an-tool<?php echo $ok ? '' : ' is-off'; ?>">
				<span class="an-card-ico an-<?php echo esc_attr( $k ); ?>"><?php echo self::icon( $icons[ $k ] ?? 'grid' ); // phpcs:ignore ?></span>
				<h2><?php echo esc_html( $a['name'] ); ?> <small><?php echo esc_html( $brands[ $k ] ?? 'MAGEN' ); ?></small></h2>
				<p><?php echo esc_html( $a['text'] ); ?></p>
				<?php if ( $ok ) : ?>
					<?php echo self::open_form( $k, 'Abrir el analizador', $blocked ); // phpcs:ignore ?>
				<?php else : ?>
					<span class="an-soon"><?php echo self::icon( 'lock' ); // phpcs:ignore ?> Tu plan no lo incluye. <a href="<?php echo esc_url( Magen_Cloud::app_url( array( 'v' => 'facturas' ) ) ); ?>">Ver planes</a></span>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
		</div>
		<?php if ( ! Magen_Cloud_Mirror::ready() ) : ?><p class="an-note">Los analizadores aún no están conectados. <?php echo $staff ? 'Configúralo en MAGEN Cloud → Ajustes → «Espejo de los analizadores».' : 'Avisa al equipo MAGEN.'; ?></p><?php endif; ?>
		<p class="an-note">Los analizadores son herramientas de apoyo. El resultado lo revisa y firma un profesional.</p>
	</section>

	<section class="an-panel" id="carga" data-an-panel="carga">
		<div class="an-intro"><h2>Carga de documento</h2><p>Elige el analizador, sube el documento y entras directo al analizador con el documento ya cargado. Cada documento cargado usa un análisis.</p></div>
		<?php
		$kinds = array();
		foreach ( self::upload_kinds() as $k => $u_k ) {
			if ( isset( $apps[ $k ] ) && Magen_Cloud_Mirror::app_allowed( $t, $k ) ) {
				$kinds[ $k ] = $u_k;
			}
		}
		?>
		<?php if ( $kinds ) : ?>
		<div class="an-card an-up" data-up>
			<div class="an-seg" role="group" aria-label="Analizador">
			<?php $first = true; foreach ( $kinds as $k => $u_k ) : ?>
				<button type="button" class="<?php echo $first ? 'is-on' : ''; ?>" data-up-app="<?php echo esc_attr( $k ); ?>" data-accept="<?php echo esc_attr( $u_k['accept'] ); ?>" data-multiple="<?php echo $u_k['multiple'] ? '1' : ''; ?>" data-hint="<?php echo esc_attr( $u_k['hint'] ); ?>"><?php echo self::icon( $icons[ $k ] ?? 'grid' ); // phpcs:ignore ?> <?php echo esc_html( $apps[ $k ]['name'] ); ?></button>
			<?php $first = false; endforeach; ?>
			</div>
			<label class="an-drop" data-up-drop>
				<input type="file" data-up-file<?php echo $blocked ? ' disabled' : ''; ?>>
				<span class="an-drop-ico"><?php echo self::icon( 'upload' ); // phpcs:ignore ?></span>
				<strong>Arrastra aquí el documento o haz clic para elegirlo</strong>
				<small data-up-hint></small>
			</label>
			<ul class="an-up-list" data-up-list hidden></ul>
			<div class="an-up-go">
				<button type="button" class="an-btn" data-up-go disabled>Analizar este documento <?php echo self::icon( 'arrow' ); // phpcs:ignore ?></button>
				<span class="an-up-msg" data-up-msg><?php echo $blocked ? esc_html( $why ? $why : 'Los analizadores aún no están conectados.' ) : ( $bal < 0 ? 'Tu plan tiene análisis sin límite.' : 'Se usará 1 de tus ' . (int) $bal . ' análisis.' ); ?></span>
			</div>
			<?php foreach ( $kinds as $k => $u_k ) : ?>
				<?php echo self::open_form( $k, 'Abrir', $blocked, ' hidden data-up-form="' . esc_attr( $k ) . '"' ); // phpcs:ignore ?>
			<?php endforeach; ?>
		</div>
		<p class="an-note">El documento no sale de tu navegador hasta que el analizador lo abre. ¿Prefieres que lo analice el equipo MAGEN? <a href="<?php echo esc_url( Magen_Cloud::app_url( array( 'v' => 'casos' ) ) ); ?>">Envíalo como caso desde tu cuenta</a>.</p>
		<?php else : ?>
		<div class="an-card an-cs-none"><span class="an-card-ico"><?php echo self::icon( 'lock' ); // phpcs:ignore ?></span><h2>Tu plan no incluye analizadores</h2><p><a href="<?php echo esc_url( Magen_Cloud::app_url( array( 'v' => 'facturas' ) ) ); ?>">Ver planes</a></p></div>
		<?php endif; ?>
	</section>

	<?php $cases = self::cases( $t ); ?>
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
		<script type="application/json" id="an-cs-data"><?php echo wp_json_encode( array( 'cases' => $cases, 'src' => self::url( array( 'caso' => '__C__', 'pag' => '__P__' ) ), 'mark' => 'MAGEN · ' . $u->display_name . ' · ' . wp_date( 'd/m/Y' ) . ' · solo lectura' ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); ?></script>
		<?php else : ?>
		<div class="an-card an-cs-none"><span class="an-card-ico"><?php echo self::icon( 'compare' ); // phpcs:ignore ?></span><h2>Todavía no hay casos para ver</h2><p><?php echo esc_html( $staff ? 'Los casos se cargan en el hub (MAGEN Hub → Analizadores → Casos «Antes y después») y llegan aquí por el espejo.' : 'Pronto vas a ver aquí los casos.' ); ?></p></div>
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
				<button type="button" class="an-btn" data-an-demo="<?php echo esc_url( MAGEN_CLOUD_URL . 'assets/demo-fit/' . $d['file'] . '?v=' . $v ); ?>" data-an-title="<?php echo esc_attr( $d['title'] ); ?>">Abrir la demo <?php echo self::icon( 'arrow' ); // phpcs:ignore ?></button>
			</article>
		<?php endforeach; ?>
		</div>
	</section>

	<section class="an-panel" id="videos" data-an-panel="videos">
		<div class="an-intro"><h2>Videos</h2><p>Cómo funcionan los programas y el flujo de trabajo del analizador NGS paso a paso. Puedes verlos aquí o descargarlos.</p></div>
		<?php
		list( $pdir, $purl ) = self::dir( 'magen-fold/videos/' );
		list( $vdir, $vurl ) = self::dir( 'magen-cloud/videos/' );
		$missing             = array();
		?>
		<h3 class="an-sub">Los programas en un minuto</h3>
		<div class="an-videos">
		<?php
		foreach ( self::program_videos() as $pv ) :
			$have = array();
			foreach ( self::langs() as $l => $ln ) {
				if ( is_file( $pdir . $pv['file'] . '.' . $l . '.mp4' ) ) {
					$have[ $l ] = $ln;
				} else {
					$missing[] = 'magen-fold/videos/' . $pv['file'] . '.' . $l . '.mp4';
				}
			}
			$first = $have ? key( $have ) : '';
			?>
			<article class="an-card an-video" data-vid>
				<?php if ( $have ) : ?>
					<video controls preload="none" playsinline<?php echo is_file( $pdir . $pv['file'] . '.jpg' ) ? ' poster="' . esc_url( $purl . $pv['file'] . '.jpg' ) . '"' : ''; ?> data-vid-player>
						<source src="<?php echo esc_url( $purl . $pv['file'] . '.' . $first . '.mp4' ); ?>" type="video/mp4">
						<?php if ( is_file( $pdir . $pv['file'] . '.' . $first . '.vtt' ) ) : ?><track kind="subtitles" srclang="<?php echo esc_attr( $first ); ?>" label="<?php echo esc_attr( $have[ $first ] ); ?>" src="<?php echo esc_url( $purl . $pv['file'] . '.' . $first . '.vtt' ); ?>"><?php endif; ?>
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
						<button type="button" class="an-chip<?php echo $l === $first ? ' is-on' : ''; ?>" data-vid-lang="<?php echo esc_attr( $l ); ?>" data-src="<?php echo esc_url( $purl . $pv['file'] . '.' . $l . '.mp4' ); ?>" data-vtt="<?php echo is_file( $pdir . $pv['file'] . '.' . $l . '.vtt' ) ? esc_url( $purl . $pv['file'] . '.' . $l . '.vtt' ) : ''; ?>" data-label="<?php echo esc_attr( $ln ); ?>"><?php echo esc_html( strtoupper( $l ) ); ?></button>
					<?php endforeach; ?>
				</div>
				<div class="an-dl">
					<span class="an-dl-l"><?php echo self::icon( 'down' ); // phpcs:ignore ?> Descargar</span>
					<?php foreach ( $have as $l => $ln ) : ?>
						<a class="an-chip an-chip-dl" href="<?php echo esc_url( $purl . $pv['file'] . '.' . $l . '.mp4' ); ?>" download="<?php echo esc_attr( 'MAGEN-' . $pv['file'] . '-' . $l . '.mp4' ); ?>" title="<?php echo esc_attr( 'Descargar el video en ' . $ln ); ?>"><?php echo esc_html( strtoupper( $l ) ); ?></a>
					<?php endforeach; ?>
				</div>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
		</div>

		<h3 class="an-sub">El analizador NGS paso a paso</h3>
		<div class="an-videos">
		<?php
		foreach ( self::videos() as $tv ) :
			$has = is_file( $vdir . $tv['file'] . '.mp4' );
			if ( ! $has ) {
				$missing[] = 'magen-cloud/videos/' . $tv['file'] . '.mp4';
			}
			?>
			<article class="an-card an-video">
				<?php if ( $has ) : ?>
					<video controls preload="none" playsinline<?php echo is_file( $vdir . $tv['file'] . '.jpg' ) ? ' poster="' . esc_url( $vurl . $tv['file'] . '.jpg' ) . '"' : ''; ?>>
						<source src="<?php echo esc_url( $vurl . $tv['file'] . '.mp4' ); ?>" type="video/mp4">
						<?php if ( is_file( $vdir . $tv['file'] . '.vtt' ) ) : ?><track kind="subtitles" srclang="es" label="Español" src="<?php echo esc_url( $vurl . $tv['file'] . '.vtt' ); ?>"><?php endif; ?>
					</video>
				<?php else : ?>
					<div class="an-video-empty"><?php echo self::icon( 'play' ); // phpcs:ignore ?><span>Video pendiente de subir</span></div>
				<?php endif; ?>
				<h2><?php echo esc_html( $tv['title'] ); ?></h2>
				<p><?php echo esc_html( $tv['text'] ); ?></p>
				<?php if ( $has ) : ?>
				<div class="an-dl"><span class="an-dl-l"><?php echo self::icon( 'down' ); // phpcs:ignore ?> Descargar</span><a class="an-chip an-chip-dl" href="<?php echo esc_url( $vurl . $tv['file'] . '.mp4' ); ?>" download="<?php echo esc_attr( 'MAGEN-' . $tv['file'] . '.mp4' ); ?>">Video (MP4)</a><?php if ( is_file( $vdir . $tv['file'] . '.vtt' ) ) : ?><a class="an-chip an-chip-dl" href="<?php echo esc_url( $vurl . $tv['file'] . '.vtt' ); ?>" download="<?php echo esc_attr( 'MAGEN-' . $tv['file'] . '.vtt' ); ?>">Subtítulos</a><?php endif; ?></div>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
		</div>
		<?php if ( $missing && $staff ) : ?>
			<p class="an-note">Para el equipo: faltan <?php echo esc_html( implode( ', ', $missing ) ); ?> en <code>wp-content/uploads/</code> (cada video con su .jpg y .vtt).</p>
		<?php endif; ?>
	</section>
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
<script src="<?php echo esc_url( MAGEN_CLOUD_URL . 'assets/analyzers.js?v=' . $v ); ?>"></script>
<script src="<?php echo esc_url( MAGEN_CLOUD_URL . 'assets/analyzers-cloud.js?v=' . $v ); ?>"></script>
</body>
</html>
		<?php
	}
}
