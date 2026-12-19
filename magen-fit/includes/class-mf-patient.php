<?php
/**
 * «Mi MAGEN Fit»: the patient's own page (/mi-fit/). Enrollment, waiting states and the dashboard with
 * daily check-in, progress charts, the validated plan, guided audios, challenges, levels and badges.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Patient {

	private static $errors = array();

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 1 );
		add_action( 'wp_ajax_magen_fit_checkin', array( __CLASS__, 'ajax_checkin' ) );
		add_action( 'wp_ajax_magen_fit_demo_checkin', array( __CLASS__, 'ajax_demo_checkin' ) );
		add_action( 'wp_ajax_nopriv_magen_fit_demo_checkin', array( __CLASS__, 'ajax_demo_checkin' ) );
		add_filter( 'login_redirect', function ( $to, $requested ) {
			return ( $requested && 0 === strpos( $requested, Magen_Fit::url() ) ) ? $requested : $to;
		}, 20, 2 );
	}

	private static function is_request() {
		$path = wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore
		return trim( (string) $path, '/' ) === trim( (string) wp_parse_url( Magen_Fit::url(), PHP_URL_PATH ), '/' );
	}

	/** Who is looked at: the patient, or (for administrators) ?paciente=ID as a preview. */
	private static function subject() {
		$id = get_current_user_id();
		if ( isset( $_GET['paciente'] ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore
			$id = absint( $_GET['paciente'] ); // phpcs:ignore
		}
		return $id;
	}

	public static function maybe_render() {
		if ( ! self::is_request() ) {
			return;
		}
		status_header( 200 );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( isset( $_GET['demo'] ) && Magen_Fit::setting( 'demo_public' ) ) { // phpcs:ignore
			self::render_demo();
			exit;
		}
		if ( ! is_user_logged_in() ) {
			$login = class_exists( 'Magen_Portal' ) ? Magen_Portal::portal_url( array( 'redirect_to' => Magen_Fit::url() ) ) : wp_login_url( Magen_Fit::url() );
			self::landing( $login );
			exit;
		}
		$uid = self::subject();
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['magen_fit_enroll'] ) ) { // phpcs:ignore
			check_admin_referer( 'magen_fit_enroll' );
			self::$errors = Magen_Fit_Bridge::enroll( get_current_user_id() );
			if ( ! self::$errors ) {
				wp_safe_redirect( Magen_Fit::url( array( 'mf' => 'inscrito' ) ) );
				exit;
			}
		}
		$rec = Magen_Fit_Store::get( $uid );
		if ( isset( $_GET['imprimir'] ) && ! empty( $rec['plan'] ) ) { // phpcs:ignore
			Magen_Fit_Print::doc( 'Plan mensual FIT ' . ( $rec['code'] ?? '' ), Magen_Fit_Print::plan( $rec['plan'], $rec['plan']['notas'] ?? array(), $rec['signs'] ?? array(), 'paciente', (int) ( $rec['month'] ?? 1 ) ), Magen_Fit::logo(), ! empty( $_GET['auto'] ) ); // phpcs:ignore
			exit;
		}
		$status = $rec['status'] ?? '';
		if ( 'activo' === $status && ! empty( $rec['plan'] ) ) {
			self::page( 'Mi MAGEN Fit', self::dashboard( $uid, $rec ), true, $uid, $rec );
		} elseif ( in_array( $status, array( 'pago', 'evaluacion', 'pausado' ), true ) ) {
			self::page( 'Mi MAGEN Fit', self::waiting( $status, $rec ), false, $uid, $rec );
		} else {
			self::page( 'Únete a MAGEN Fit', self::enroll_view(), false, $uid, $rec );
		}
		exit;
	}

	/* ---------- layout ---------- */

	private static function page( $title, $body, $app, $uid, $rec, $demo = false ) {
		$u = $demo ? null : get_userdata( $uid );
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#0b2545">
<title><?php echo esc_html( $title ); ?> · Magen Fold</title>
<?php Magen_Fit::head_icons(); ?>
<link rel="stylesheet" href="<?php echo esc_url( MAGEN_FIT_URL . 'assets/fit.css?v=' . MAGEN_FIT_VERSION ); ?>">
<?php if ( ! $app && class_exists( 'Magen_Portal' ) ) : ?>
<link rel="stylesheet" href="<?php echo esc_url( MAGEN_PORTAL_URL . 'assets/portal.css?v=' . MAGEN_PORTAL_VERSION ); ?>">
<?php endif; ?>
</head>
<body class="mf<?php echo $app ? ' mf-app' : ''; ?>">
<header class="mf-top">
	<a class="mf-brand" href="<?php echo esc_url( Magen_Fit::url() ); ?>"><img src="<?php echo esc_url( Magen_Fit::logo() ); ?>" alt=""><span>MAGEN <b>FIT</b></span></a>
	<?php if ( $app ) : ?>
	<nav class="mf-tabs" role="tablist">
		<a href="#hoy" data-tab="hoy" class="is-on"><?php echo Magen_Fit_UI::icon( 'home' ); // phpcs:ignore ?><span>Hoy</span></a>
		<a href="#plan" data-tab="plan"><?php echo Magen_Fit_UI::icon( 'plate' ); // phpcs:ignore ?><span>Mi plan</span></a>
		<a href="#progreso" data-tab="progreso"><?php echo Magen_Fit_UI::icon( 'chart' ); // phpcs:ignore ?><span>Progreso</span></a>
		<a href="#logros" data-tab="logros"><?php echo Magen_Fit_UI::icon( 'trophy' ); // phpcs:ignore ?><span>Logros</span></a>
	</nav>
	<?php endif; ?>
	<?php if ( $demo ) : ?>
	<div class="mf-who mf-who-demo">
		<?php echo method_exists( 'Magen_Brand', 'site_link' ) ? Magen_Brand::site_link( 'mf-ghost mf-site', false ) : '<a class="magen-site-link mf-ghost mf-site" href="https://magenfold.com/"><span>magenfold.com</span></a>'; // phpcs:ignore ?>
		<span class="mf-demo-tag">Demo · datos ficticios</span>
		<a class="mf-btn mf-btn-sm" href="<?php echo esc_url( Magen_Fit::url() ); ?>">Quiero mi plan</a>
	</div>
	<?php else : ?>
	<div class="mf-who">
		<?php echo method_exists( 'Magen_Brand', 'site_link' ) ? Magen_Brand::site_link( 'mf-ghost mf-site', false ) : '<a class="magen-site-link mf-ghost mf-site" href="https://magenfold.com/"><span>magenfold.com</span></a>'; // phpcs:ignore ?>
		<?php if ( class_exists( 'Magen_Portal' ) ) : ?><a class="mf-ghost mf-portal" href="<?php echo esc_url( Magen_Portal::portal_url() ); ?>">Portal</a><?php endif; ?>
		<span class="mf-avatar" title="<?php echo esc_attr( $u ? $u->display_name : '' ); ?>"><?php echo esc_html( $u ? strtoupper( mb_substr( $u->first_name ?: $u->display_name, 0, 1 ) ) : '' ); ?></span>
		<a class="mf-ghost" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>" title="Salir"><?php echo Magen_Fit_UI::icon( 'logout' ); // phpcs:ignore ?></a>
	</div>
	<?php endif; ?>
</header>
<main class="mf-main"><?php echo $body; // phpcs:ignore ?></main>
<?php if ( $app ) : ?>
<script src="<?php echo esc_url( MAGEN_FIT_URL . 'assets/hypno.js?v=' . MAGEN_FIT_VERSION ); ?>"></script>
<script src="<?php echo esc_url( MAGEN_FIT_URL . 'assets/fit.js?v=' . MAGEN_FIT_VERSION ); ?>"></script>
<?php elseif ( class_exists( 'Magen_Portal' ) ) : ?>
<script src="<?php echo esc_url( MAGEN_PORTAL_URL . 'assets/portal.js?v=' . MAGEN_PORTAL_VERSION ); ?>"></script>
<?php endif; ?>
<?php if ( class_exists( 'Magen_Security' ) && method_exists( 'Magen_Security', 'idle_script' ) ) { Magen_Security::idle_script(); } ?>
</body>
</html>
		<?php
	}

	/* ---------- not logged in / enrollment ---------- */

	private static function pitch() {
		$items = array(
			array( 'dna', 'Tu genética', 'Panel de obesidad monogénica: si hay una causa, hay un fármaco de precisión para ella.' ),
			array( 'flask', 'Tu laboratorio', 'Metabolismo, hígado, tiroides, vitaminas e inflamación para tratar las causas.' ),
			array( 'run', 'Tu cuerpo', 'Composición corporal, fuerza y capacidad aeróbica: una rutina segura que progresa.' ),
			array( 'brain', 'Tu mente', 'Hambre emocional, ánimo y sueño, con PNL, relajación guiada y retos que motivan.' ),
		);
		$o = '<div class="mf-pitch">';
		foreach ( $items as $i ) {
			$o .= '<div>' . Magen_Fit_UI::icon( $i[0] ) . '<b>' . esc_html( $i[1] ) . '</b><span>' . esc_html( $i[2] ) . '</span></div>';
		}
		return $o . '</div>';
	}

	private static function hero( $title, $text ) {
		return '<section class="mf-hero"><div><span class="mf-kicker">Programa de control de la obesidad</span><h1>' . esc_html( $title ) . '</h1><p>' . esc_html( $text ) . '</p></div><div class="mf-hero-art" aria-hidden="true"><span></span><span></span><span></span></div></section>';
	}

	private static function landing( $login ) {
		$body = self::hero( 'Un plan mensual hecho para tu biología', 'Endocrinólogo, nutricionista, psicólogo y entrenador estudian tu caso y validan cada mes tu plan: medicina de precisión, alimentación, rutina física y mente.' )
			. self::pitch() . '<div class="mf-center"><a class="mf-btn mf-btn-lg" href="' . esc_url( $login ) . '">Entrar o crear mi cuenta</a>' . ( Magen_Fit::setting( 'demo_public' ) ? ' <a class="mf-btn mf-btn-lg mf-btn-ghost" href="' . esc_url( Magen_Fit::url( array( 'demo' => 1 ) ) ) . '">Ver un perfil demo</a> <a class="mf-btn mf-btn-lg mf-btn-ghost" href="' . esc_url( Magen_Fit::url( array( 'demo' => 2 ) ) ) . '">Demo sin genética</a>' : '' ) . '</div>';
		self::page( 'MAGEN Fit', $body, false, 0, array() );
	}

	private static function enroll_view() {
		$o = self::hero( 'Empieza MAGEN Fit', 'Te inscribes aquí; cuando confirmemos el pago, el equipo te cita para la evaluación (laboratorio, genética, pruebas físicas y cuestionarios) y en pocos días tienes tu plan del mes validado.' ) . self::pitch();
		if ( isset( $_GET['mf'] ) ) { // phpcs:ignore
			return $o;
		}
		if ( ! Magen_Fit::portal_ready() ) {
			return $o . '<div class="mf-card mf-note">La inscripción se abre desde el portal de clientes de Magen Fold.</div>';
		}
		$cfg = Magen_Portal::remote_config();
		if ( ! $cfg['methods'] ) {
			return $o . '<div class="mf-card mf-note">Estamos preparando los métodos de pago. Vuelve a intentarlo más tarde.</div>';
		}
		if ( Magen_Portal_Legal::pending( get_current_user_id() ) ) {
			return $o . '<div class="mf-card mf-note">Antes de inscribirte, acepta la versión actual de los documentos legales en tu <a href="' . esc_url( Magen_Portal::portal_url() ) . '">portal</a>.</div>';
		}
		$s   = Magen_Fit::settings();
		$err = '';
		foreach ( self::$errors as $e ) {
			$err .= '<li>' . esc_html( $e ) . '</li>';
		}
		ob_start();
		?>
		<div class="mp-wrap mf-enroll">
		<?php echo $err ? '<div class="mp-notice mp-error"><ul>' . $err . '</ul></div>' : ''; // phpcs:ignore ?>
		<form method="post" enctype="multipart/form-data" class="mp-card mp-request" data-upload="1">
			<h2>Inscripción · <?php echo esc_html( $s['study_label'] ); ?></h2>
			<?php if ( $s['price'] ) : ?><p class="mf-price"><b><?php echo esc_html( $s['price'] . ' ' . $s['currency'] ); ?></b> por mes</p><?php endif; ?>
			<?php wp_nonce_field( 'magen_fit_enroll' ); ?>
			<input type="hidden" name="magen_fit_enroll" value="1">
			<fieldset>
				<legend>Para empezar</legend>
				<label>¿Qué quieres lograr? <span class="mp-opt">(opcional)</span><textarea name="notes" rows="3" placeholder="Por ejemplo: tener energía, dejar de comer por ansiedad, bajar la glucosa…"><?php echo isset( $_POST['notes'] ) ? esc_textarea( wp_unslash( $_POST['notes'] ) ) : ''; // phpcs:ignore ?></textarea></label>
			</fieldset>
			<?php echo Magen_Portal_Front::payment_fields(); // phpcs:ignore ?>
			<label class="mp-check"><input type="checkbox" name="authorize" value="1" required> <span>Los datos del pago son correctos y conozco la <a href="<?php echo esc_url( Magen_Portal::legal_url( 'pagos' ) ); ?>" target="_blank" rel="noopener">política de pagos y reembolsos</a>. Entiendo que el plan lo valida un equipo profesional y que las metas dependen de cada persona.</span></label>
			<button class="mp-btn" type="submit">Inscribirme</button>
		</form>
		</div>
		<?php
		return $o . ob_get_clean();
	}

	private static function waiting( $status, $rec ) {
		$steps = array( 'pago' => 'Pago en verificación', 'evaluacion' => 'Evaluación con el equipo', 'plan' => 'Tu plan del mes' );
		$cur   = 'pago' === $status ? 0 : 1;
		$o     = self::hero( 'pago' === $status ? 'Estamos verificando tu pago' : ( 'pausado' === $status ? 'Tu programa está en pausa' : 'Tu evaluación está en marcha' ), 'pago' === $status ? 'Te escribiremos en cuanto lo confirmemos. Mientras, revisa qué estudios vas a necesitar.' : 'El equipo te contactará para la cita. Estos son los estudios de tu evaluación: con ellos se arma tu plan.' );
		$o    .= '<ol class="mf-steps">';
		$i     = 0;
		foreach ( $steps as $s ) {
			$o .= '<li class="' . ( $i < $cur ? 'is-done' : ( $i === $cur ? 'is-on' : '' ) ) . '"><b>' . ( $i + 1 ) . '</b>' . esc_html( $s ) . '</li>';
			$i++;
		}
		$o .= '</ol>';
		$o .= '<div class="mf-grid2"><div class="mf-card"><h3>' . Magen_Fit_UI::icon( 'flask' ) . ' Laboratorio en ayunas</h3><p class="mf-muted">Glucosa, HbA1c, insulina, perfil lipídico, ALT, AST, GGT, plaquetas, creatinina, ácido úrico, TSH y T4 libre, vitamina D, B12, ferritina, PCR ultrasensible y orina (albúmina/creatinina). Si el médico lo pide: cortisol tras dexametasona y leptina.</p></div>'
			. '<div class="mf-card"><h3>' . Magen_Fit_UI::icon( 'dna' ) . ' Genética</h3><p class="mf-muted">Si tu obesidad empezó en la infancia, hay hambre muy intensa o antecedentes familiares, el panel de obesidad monogénica (sangre o saliva) puede cambiar tu tratamiento.</p></div>'
			. '<div class="mf-card"><h3>' . Magen_Fit_UI::icon( 'run' ) . ' Pruebas físicas</h3><p class="mf-muted">Bioimpedancia, cintura y cadera, tensión, marcha de 6 minutos, levantarse de la silla en 30 segundos y fuerza de la mano. Ven con ropa cómoda.</p></div>'
			. '<div class="mf-card"><h3>' . Magen_Fit_UI::icon( 'brain' ) . ' Cuestionarios</h3><p class="mf-muted">Atracones, ánimo, ansiedad, conducta alimentaria, sueño, autoestima y motivación. Son breves y confidenciales.</p></div></div>';
		return $o;
	}

	/* ---------- dashboard ---------- */

	public static function data( $uid, $rec ) {
		$plan  = $rec['plan'];
		$rows  = Magen_Fit_Store::checkins( $uid );
		$w0    = $rec['start_weight'] ?? null;
		$visits = (array) ( $rec['visits'] ?? array() );
		if ( null === $w0 && $visits ) {
			$w0 = (float) $visits[0]['peso'];
		}
		$today = self::today( $plan );
		$game  = Magen_Fit_Game::state( $rows, $plan, $w0, $today );
		$u     = get_userdata( $uid );
		$pp    = Magen_Fit_UI::patient_plan( $plan, $plan['notas'] ?? array() );
		$pp['mente']['audios'] = $plan['mente']['audios'];
		$pp['mente']['videos'] = self::videos_of( $plan, $u ? ( $u->first_name ?: $u->display_name ) : '' );
		return array(
			'videos_mp4' => self::mp4s( $rec['code'] ?? '', $pp['mente']['videos'] ),
			'audios_mp3' => self::mp3s( $rec['code'] ?? '', $pp['mente']['audios'] ),
			'ajax'     => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'magen_fit_checkin' ),
			'readonly' => $uid !== get_current_user_id(),
			'today'    => $today,
			'name'     => $u ? ( $u->first_name ?: $u->display_name ) : '',
			'code'     => $rec['code'] ?? '',
			'month'    => (int) ( $rec['month'] ?? 1 ),
			'plan'     => $pp,
			'game'     => $game,
			'rows'     => $rows,
			'visits'   => $visits,
			'start_weight' => $w0,
			'labs'     => (array) ( $rec['labs'] ?? array() ),
			'team'     => (array) ( $rec['team'] ?? array() ),
			'message'  => (string) ( $rec['message'] ?? '' ),
			'next'     => (string) ( $rec['next_appt'] ?? '' ),
			'print'    => Magen_Fit::url( array_filter( array( 'imprimir' => 1, 'paciente' => $uid !== get_current_user_id() ? $uid : null ) ) ),
			'stepgoal' => Magen_Fit_Game::step_goal( $plan, $today ),
		);
	}

	/** The five guided videos of the plan; plans published before 1.3.0 get them from their flags. */
	private static function videos_of( $plan, $name ) {
		if ( ! empty( $plan['mente']['videos'] ) ) {
			return $plan['mente']['videos'];
		}
		return Magen_Fit_Mind::videos( array( 'nombre' => $name ), (array) ( $plan['flags'] ?? array() ) );
	}

	/**
	 * Narrated MP4 versions, when they were uploaded to wp-content/uploads/magen-fit/videos/<code>-<id>.mp4.
	 * Without them the profile plays the live version (same visuals, browser voice).
	 */
	private static function mp4s( $code, $videos ) {
		$out  = array();
		$code = preg_replace( '/[^A-Za-z0-9-]/', '', (string) $code );
		if ( ! $code ) {
			return $out;
		}
		$up = wp_upload_dir();
		foreach ( (array) $videos as $v ) {
			$file = 'magen-fit/videos/' . $code . '-' . sanitize_key( $v['id'] ) . '.mp4';
			if ( is_readable( trailingslashit( $up['basedir'] ) . $file ) ) {
				$out[ $v['id'] ] = trailingslashit( $up['baseurl'] ) . $file;
			}
		}
		return $out;
	}

	/**
	 * Narrated audios rendered with the warm voice and the enveloping soundscape (herramientas/audios-fit):
	 * wp-content/uploads/magen-fit/audios/<CODE>-<key>.mp3 plus its caption timeline <CODE>-<key>.json.
	 * Without them the player uses the browser voice and the live soundscape.
	 */
	private static function mp3s( $code, $audios ) {
		$out  = array();
		$code = preg_replace( '/[^A-Za-z0-9-]/', '', (string) $code );
		if ( ! $code ) {
			return $out;
		}
		$up = wp_upload_dir();
		foreach ( array_keys( (array) $audios ) as $key ) {
			$file = 'magen-fit/audios/' . $code . '-' . sanitize_key( $key );
			$path = trailingslashit( $up['basedir'] ) . $file;
			if ( ! is_readable( $path . '.mp3' ) ) {
				continue;
			}
			$tl = is_readable( $path . '.json' ) ? json_decode( (string) file_get_contents( $path . '.json' ), true ) : null; // phpcs:ignore
			$out[ $key ] = array(
				'src'   => trailingslashit( $up['baseurl'] ) . $file . '.mp3',
				'lines' => is_array( $tl ) && isset( $tl['lines'] ) ? $tl['lines'] : array(),
				'min'   => is_array( $tl ) && ! empty( $tl['total'] ) ? max( 1, (int) round( $tl['total'] / 60 ) ) : 0,
			);
		}
		return $out;
	}

	/** «Today» for the demo can be pinned with the user meta magen_fit_today (screenshots); real patients use the date. */
	private static function today( $plan ) {
		$pin = (string) get_user_meta( self::subject(), 'magen_fit_today', true );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $pin ) ? $pin : wp_date( 'Y-m-d' );
	}

	private static function dashboard( $uid, $rec ) {
		$d = self::data( $uid, $rec );
		return '<div id="mf-root" class="mf-root" aria-live="polite"><noscript>Activa JavaScript para usar MAGEN Fit.</noscript></div><script id="mf-data" type="application/json">' . wp_json_encode( $d, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>';
	}

	/* ---------- open demo (no account, nothing is saved) ---------- */

	const DEMO_TODAY = '2026-12-13';

	/** Which open demo: 1 = Valentina (with genetic study), 2 = Daniel (without genetic study). */
	private static function demo_n() {
		$v = isset( $_REQUEST['demo'] ) ? sanitize_key( wp_unslash( $_REQUEST['demo'] ) ) : '1'; // phpcs:ignore
		return '2' === $v ? 2 : 1;
	}

	/** The demo patient built in memory from the shared demo data: same profile as the demo account. */
	private static function demo_rec() {
		static $cache = array();
		$n = self::demo_n();
		if ( ! isset( $cache[ $n ] ) ) {
			$p             = Magen_Fit_Demo_Data::profile( $n );
			$plan          = Magen_Fit_Engine::build( $p, Magen_Fit_Demo_Data::START );
			$plan['notas'] = Magen_Fit_Demo_Data::notes( $n );
			$cache[ $n ]   = array(
				'n'            => $n,
				'name'         => strtok( $p['nombre'], ' ' ),
				'status'       => 'activo',
				'code'         => $p['codigo'],
				'month'        => 1,
				'plan'         => $plan,
				'signs'        => Magen_Fit_Demo_Data::signs( $n ),
				'start_weight' => (float) $p['peso'],
				'labs'         => Magen_Fit_Engine::lab_cards( $p ),
				'team'         => array( 'Endocrinología' => $p['endocrino'], 'Nutrición' => $p['nutricionista'], 'Psicología y PNL' => $p['psicologo'], 'Entrenamiento' => $p['entrenador'] ),
				'visits'       => Magen_Fit_Demo_Data::visits( $n ),
				'message'      => $p['mensaje'],
				'next_appt'    => $p['proxima_cita'],
				'rows'         => Magen_Fit_Demo_Data::checkins( '2026-12-12', $n ),
			);
		}
		return $cache[ $n ];
	}

	private static function render_demo() {
		$rec = self::demo_rec();
		if ( isset( $_GET['imprimir'] ) ) { // phpcs:ignore
			Magen_Fit_Print::doc( 'Plan mensual FIT ' . $rec['code'] . ' (demo)', Magen_Fit_Print::plan( $rec['plan'], $rec['plan']['notas'], $rec['signs'], 'paciente', 1 ), Magen_Fit::logo(), ! empty( $_GET['auto'] ) ); // phpcs:ignore
			return;
		}
		$plan = $rec['plan'];
		$pp   = Magen_Fit_UI::patient_plan( $plan, $plan['notas'] );
		$pp['mente']['audios'] = $plan['mente']['audios'];
		$pp['mente']['videos'] = self::videos_of( $plan, $rec['name'] );
		$d = array(
			'videos_mp4'   => self::mp4s( $rec['code'], $pp['mente']['videos'] ),
			'audios_mp3'   => self::mp3s( $rec['code'], $pp['mente']['audios'] ),
			'ajax'         => admin_url( 'admin-ajax.php' ),
			'nonce'        => '',
			'demo'         => $rec['n'],
			'readonly'     => false,
			'today'        => self::DEMO_TODAY,
			'name'         => $rec['name'],
			'code'         => $rec['code'],
			'month'        => 1,
			'plan'         => $pp,
			'game'         => Magen_Fit_Game::state( $rec['rows'], $plan, $rec['start_weight'], self::DEMO_TODAY ),
			'rows'         => $rec['rows'],
			'visits'       => $rec['visits'],
			'start_weight' => $rec['start_weight'],
			'labs'         => $rec['labs'],
			'team'         => $rec['team'],
			'message'      => $rec['message'],
			'next'         => $rec['next_appt'],
			'print'        => Magen_Fit::url( array( 'demo' => $rec['n'], 'imprimir' => 1 ) ),
			'other'        => Magen_Fit::url( array( 'demo' => 2 === $rec['n'] ? 1 : 2 ) ),
			'stepgoal'     => Magen_Fit_Game::step_goal( $plan, self::DEMO_TODAY ),
		);
		$body = '<div class="mf-demo-bar">' . Magen_Fit_UI::icon( 'sparkle' ) . '<span><b>Perfil demo abierto.</b> ' . esc_html( 2 === $rec['n'] ? 'Daniel es un paciente ficticio, con un plan hecho sin estudio genético.' : 'Valentina es una paciente ficticia, con un plan que incluye su estudio genético.' ) . ' Toca todo; nada se guarda.</span><a href="' . esc_url( $d['other'] ) . '">' . esc_html( 2 === $rec['n'] ? 'Ver la demo de Valentina' : 'Ver la demo sin genética' ) . '</a></div>'
			. '<div id="mf-root" class="mf-root" aria-live="polite"><noscript>Activa JavaScript para ver MAGEN Fit.</noscript></div><script id="mf-data" type="application/json">' . wp_json_encode( $d, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>';
		self::page( 'Demo · MAGEN Fit', $body, true, 0, $rec, true );
	}

	/** Demo check-in: the XP, badges and level are worked out as if the day were saved, but nothing is written. */
	public static function ajax_demo_checkin() {
		if ( ! Magen_Fit::setting( 'demo_public' ) ) {
			wp_send_json_error( array( 'message' => 'La demo no está abierta.' ), 403 );
		}
		$rec  = self::demo_rec();
		$num  = function ( $k ) {
			$v = isset( $_POST[ $k ] ) ? str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ) : ''; // phpcs:ignore
			return is_numeric( $v ) ? $v + 0 : '';
		};
		$w    = $num( 'weight' );
		$row  = array(
			'day'     => self::DEMO_TODAY,
			'weight'  => ( '' !== $w && $w > 30 && $w < 400 ) ? $w : null,
			'water'   => min( 30, (int) $num( 'water' ) ),
			'steps'   => min( 80000, (int) $num( 'steps' ) ),
			'meals'   => min( 5, (int) $num( 'meals' ) ),
			'workout' => ! empty( $_POST['workout'] ), // phpcs:ignore
			'audio'   => ! empty( $_POST['audio'] ), // phpcs:ignore
			'mood'    => min( 5, (int) $num( 'mood' ) ),
			'sleep'   => min( 16, (float) $num( 'sleep' ) ),
			'note'    => '',
		);
		$rows   = $rec['rows'];
		$before = Magen_Fit_Game::state( $rows, $rec['plan'], $rec['start_weight'], self::DEMO_TODAY );
		$rows[] = $row;
		$after  = Magen_Fit_Game::state( $rows, $rec['plan'], $rec['start_weight'], self::DEMO_TODAY );
		$had    = wp_list_pluck( array_filter( $before['insignias'], function ( $b ) {
			return $b['fecha'];
		} ), 'key' );
		$new    = array();
		foreach ( $after['insignias'] as $b ) {
			if ( $b['fecha'] && ! in_array( $b['key'], $had, true ) ) {
				$new[] = $b;
			}
		}
		wp_send_json_success( array( 'game' => $after, 'rows' => $rows, 'gained' => $after['xp'] - $before['xp'], 'levelup' => $after['nivel'] > $before['nivel'], 'badges' => $new, 'demo' => true ) );
	}

	/* ---------- check-in ---------- */

	public static function ajax_checkin() {
		check_ajax_referer( 'magen_fit_checkin', 'nonce' );
		$uid = get_current_user_id();
		$rec = Magen_Fit_Store::get( $uid );
		if ( ! $uid || empty( $rec['plan'] ) || 'activo' !== ( $rec['status'] ?? '' ) ) {
			wp_send_json_error( array( 'message' => 'Tu plan no está activo.' ), 403 );
		}
		$today = self::today( $rec['plan'] );
		$day   = isset( $_POST['day'] ) ? sanitize_text_field( wp_unslash( $_POST['day'] ) ) : $today;
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) || $day > $today || $day < gmdate( 'Y-m-d', strtotime( $today . ' -2 days' ) ) ) {
			wp_send_json_error( array( 'message' => 'Solo puedes registrar hoy o los dos días anteriores.' ), 400 );
		}
		$num    = function ( $k ) {
			$v = isset( $_POST[ $k ] ) ? str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ) : ''; // phpcs:ignore
			return is_numeric( $v ) ? $v + 0 : '';
		};
		$before = Magen_Fit_Game::state( Magen_Fit_Store::checkins( $uid ), $rec['plan'], $rec['start_weight'] ?? null, $today );
		$weight = $num( 'weight' );
		$row    = Magen_Fit_Store::put_checkin( $uid, array(
			'day'     => $day,
			'weight'  => ( '' !== $weight && $weight > 30 && $weight < 400 ) ? $weight : null,
			'water'   => (int) $num( 'water' ),
			'steps'   => (int) $num( 'steps' ),
			'meals'   => (int) $num( 'meals' ),
			'workout' => ! empty( $_POST['workout'] ), // phpcs:ignore
			'audio'   => ! empty( $_POST['audio'] ), // phpcs:ignore
			'mood'    => (int) $num( 'mood' ),
			'sleep'   => (float) $num( 'sleep' ),
			'note'    => isset( $_POST['note'] ) ? wp_unslash( $_POST['note'] ) : '', // phpcs:ignore
		) );
		Magen_Fit_API::push_checkin( $uid, $row );
		$rows  = Magen_Fit_Store::checkins( $uid );
		$after = Magen_Fit_Game::state( $rows, $rec['plan'], $rec['start_weight'] ?? null, $today );
		$new   = array();
		$had   = wp_list_pluck( array_filter( $before['insignias'], function ( $b ) {
			return $b['fecha'];
		} ), 'key' );
		foreach ( $after['insignias'] as $b ) {
			if ( $b['fecha'] && ! in_array( $b['key'], $had, true ) ) {
				$new[] = $b;
			}
		}
		wp_send_json_success( array(
			'game'   => $after,
			'rows'   => $rows,
			'gained' => $after['xp'] - $before['xp'],
			'levelup'=> $after['nivel'] > $before['nivel'],
			'badges' => $new,
		) );
	}
}
