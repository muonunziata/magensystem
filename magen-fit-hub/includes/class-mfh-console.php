<?php
/**
 * MAGEN Fit Hub console: front-end panel at its own address (default /fit-hub/), same look as MAGEN Admin.
 * Patients, Informe FIT form, follow-up, monthly plan (generate → each specialist signs → publish), print documents.
 * Every write goes through admin-post with a nonce and is written to the audit log.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Hub_Console {

	const VIEWS = array( 'resumen', 'pacientes', 'paciente', 'documentos', 'ajustes' );

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'maybe_render' ), 1 );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 30, 3 );
		add_action( 'admin_bar_menu', function ( $bar ) {
			if ( current_user_can( Magen_Fit_Hub::CAP ) ) {
				$bar->add_node( array( 'id' => 'magen-fit-hub', 'title' => 'MAGEN Fit Hub', 'href' => Magen_Fit_Hub_Console::url() ) );
			}
		}, 81 );
		add_action( 'admin_menu', function () {
			add_menu_page( 'MAGEN Fit Hub', 'MAGEN Fit Hub', Magen_Fit_Hub::CAP, 'magen-fit-hub', '__return_null', 'dashicons-heart', 57 );
		} );
		add_action( 'admin_init', function () {
			if ( isset( $_GET['page'] ) && 'magen-fit-hub' === $_GET['page'] ) { // phpcs:ignore
				wp_safe_redirect( Magen_Fit_Hub_Console::url() );
				exit;
			}
			if ( ! wp_doing_ajax() && ! current_user_can( 'edit_posts' ) && current_user_can( Magen_Fit_Hub::CAP ) && false === strpos( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), 'admin-post.php' ) ) { // phpcs:ignore
				wp_safe_redirect( Magen_Fit_Hub_Console::url() );
				exit;
			}
		} );
		add_filter( 'show_admin_bar', function ( $show ) {
			return ( current_user_can( Magen_Fit_Hub::CAP ) && ! current_user_can( 'edit_posts' ) ) ? false : $show;
		} );
		foreach ( array( 'patient_new', 'informe', 'followup', 'status', 'delete', 'plan_new', 'plan_regen', 'notes', 'sign', 'unsign', 'publish', 'settings', 'ping', 'demo', 'upload', 'file_delete', 'autofill', 'nogen' ) as $a ) {
			add_action( 'admin_post_mfh_' . $a, array( __CLASS__, 'do_' . $a ) );
		}
		add_action( 'wp_ajax_mfh_read', array( __CLASS__, 'ajax_read' ) );
	}

	public static function slug() {
		$s = sanitize_title( (string) Magen_Fit_Hub::setting( 'slug' ) );
		return '' !== $s ? $s : 'fit-hub';
	}

	public static function url( $args = array() ) {
		$base = home_url( '/' . self::slug() . '/' );
		return $args ? add_query_arg( $args, $base ) : $base;
	}

	private static function is_request() {
		$path = wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path = '/' . trim( substr( (string) $path, strlen( rtrim( (string) $home, '/' ) ) ), '/' );
		return '/' . self::slug() === $path;
	}

	public static function login_redirect( $to, $requested, $user ) {
		if ( $requested && 0 === strpos( $requested, self::url() ) ) {
			return $requested;
		}
		if ( $user instanceof WP_User && user_can( $user, Magen_Fit_Hub::CAP ) && ! user_can( $user, 'edit_posts' ) ) {
			return self::url();
		}
		return $to;
	}

	private static function g( $k, $def = '' ) {
		return isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : $def; // phpcs:ignore
	}

	private static function here() {
		$a = array();
		foreach ( array( 'v', 'id', 'tab', 'st', 's' ) as $k ) {
			if ( '' !== self::g( $k ) ) {
				$a[ $k ] = self::g( $k );
			}
		}
		return self::url( $a );
	}

	public static function maybe_render() {
		if ( ! self::is_request() ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::here() ) );
			exit;
		}
		if ( ! current_user_can( Magen_Fit_Hub::CAP ) ) {
			status_header( 403 );
			self::page( 'Sin acceso', '<div class="hc-card"><div class="hc-empty"><h2>Esta cuenta no tiene acceso a MAGEN Fit Hub</h2><p>Pide al administrador que te asigne el rol de tu especialidad.</p><p><a class="hc-btn" href="' . esc_url( wp_logout_url( self::url() ) ) . '">Cambiar de usuario</a></p></div></div>', '' );
			exit;
		}
		$v = sanitize_key( self::g( 'v', 'resumen' ) );
		if ( 'imprimir' === $v ) {
			self::print_doc();
			exit;
		}
		if ( 'archivo' === $v ) {
			self::serve_file();
			exit;
		}
		$v = in_array( $v, self::VIEWS, true ) ? $v : 'resumen';
		if ( 'ajustes' === $v && ! current_user_can( 'manage_options' ) ) {
			$v = 'resumen';
		}
		$titles = array( 'resumen' => 'Resumen', 'pacientes' => 'Pacientes', 'paciente' => 'Paciente', 'documentos' => 'Documentos y metodología', 'ajustes' => 'Ajustes' );
		self::page( $titles[ $v ], call_user_func( array( __CLASS__, 'view_' . $v ) ), $v );
		exit;
	}

	/* ---------- layout ---------- */

	private static function page( $title, $body, $view ) {
		$u    = wp_get_current_user();
		$nav  = array(
			array( 'resumen', 'Resumen', 'grid', 0 ),
			array( 'pacientes', 'Pacientes', 'users', count( Magen_Fit_Hub_DB::patients( 'evaluacion' ) ) ),
			array( 'documentos', 'Documentos', 'file', 0 ),
		);
		if ( current_user_can( 'manage_options' ) ) {
			$nav[] = array( 'ajustes', 'Ajustes', 'cog', 0 );
		}
		$msg = '';
		if ( '' !== self::g( 'mfh_msg' ) ) {
			$msg = '<div class="hc-toast ' . ( '1' === self::g( 'mfh_ok' ) ? 'is-ok' : 'is-err' ) . '" role="status">' . esc_html( self::g( 'mfh_msg' ) ) . '</div>';
		}
		$role = '';
		foreach ( Magen_Fit_Hub::roles() as $k => $r ) {
			if ( in_array( $k, (array) $u->roles, true ) ) {
				$role = $r[0];
			}
		}
		$role = current_user_can( 'manage_options' ) ? 'Administrador' : str_replace( ' (MAGEN Fit)', '', $role );
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title ); ?> · MAGEN Fit Hub</title>
<?php if ( class_exists( 'Magen_Brand' ) ) { method_exists( 'Magen_Brand', 'panel_icons' ) ? Magen_Brand::panel_icons() : Magen_Brand::head_links(); } ?>
<link rel="stylesheet" href="<?php echo esc_url( MAGEN_FIT_HUB_URL . 'assets/console.css?v=' . MAGEN_FIT_HUB_VERSION ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( MAGEN_FIT_HUB_URL . 'assets/fit-hub.css?v=' . MAGEN_FIT_HUB_VERSION ); ?>">
</head>
<body class="hc mfh">
<div class="hc-app">
	<aside class="hc-side" id="hc-side">
		<a class="hc-brand" href="<?php echo esc_url( self::url() ); ?>"><span class="hc-logo hc-logo-img"><img src="<?php echo esc_url( Magen_Fit_Hub::logo() ); ?>" alt="Magen Fold"></span><span><strong>MAGEN</strong> Fit Hub</span></a>
		<nav class="hc-nav">
			<?php foreach ( $nav as $n ) : ?>
				<a class="<?php echo ( $view === $n[0] || ( 'paciente' === $view && 'pacientes' === $n[0] ) ) ? 'is-on' : ''; ?>" href="<?php echo esc_url( self::url( 'resumen' === $n[0] ? array() : array( 'v' => $n[0] ) ) ); ?>"><?php echo self::icon( $n[2] ); // phpcs:ignore ?><span><?php echo esc_html( $n[1] ); ?></span><?php echo $n[3] ? '<b class="hc-count">' . (int) $n[3] . '</b>' : ''; ?></a>
			<?php endforeach; ?>
		</nav>
		<div class="hc-side-foot">
			<?php echo method_exists( 'Magen_Brand', 'site_link' ) ? Magen_Brand::site_link() : '<a class="magen-site-link" href="https://magenfold.com/" target="_blank" rel="noopener"><span>magenfold.com</span></a>'; // phpcs:ignore ?>
			<div class="hc-user"><span class="hc-avatar"><?php echo esc_html( strtoupper( mb_substr( $u->display_name, 0, 1 ) ) ); ?></span><span><strong><?php echo esc_html( $u->display_name ); ?></strong><small class="mfh-role"><?php echo esc_html( $role ); ?></small><a href="<?php echo esc_url( wp_logout_url( self::url() ) ); ?>">Salir</a></span></div>
		</div>
	</aside>
	<main class="hc-main">
		<header class="hc-top">
			<button class="hc-burger" type="button" data-hc-menu aria-label="Menú"><?php echo self::icon( 'menu' ); // phpcs:ignore ?></button>
			<h1><?php echo esc_html( $title ); ?></h1>
			<form class="hc-search" method="get" action="<?php echo esc_url( self::url() ); ?>">
				<input type="hidden" name="v" value="pacientes">
				<?php echo self::icon( 'search' ); // phpcs:ignore ?><input type="search" name="s" placeholder="Buscar paciente por nombre, código o correo" value="<?php echo esc_attr( self::g( 's' ) ); ?>">
			</form>
			<span class="hc-date"><?php echo esc_html( Magen_Fit_UI::date( wp_date( 'Y-m-d' ), true ) ); ?></span>
		</header>
		<?php echo $msg; // phpcs:ignore ?>
		<div class="hc-content"><?php echo $body; // phpcs:ignore ?></div>
	</main>
</div>
<script src="<?php echo esc_url( MAGEN_FIT_HUB_URL . 'assets/console.js?v=' . MAGEN_FIT_HUB_VERSION ); ?>"></script>
<?php if ( 'paciente' === self::g( 'v' ) ) : ?>
<script>window.MFH_READER = <?php echo wp_json_encode( array( 'lib' => MAGEN_FIT_HUB_URL . 'assets/vendor/pdfjs/pdf.min.js?v=' . MAGEN_FIT_HUB_VERSION, 'worker' => MAGEN_FIT_HUB_URL . 'assets/vendor/pdfjs/pdf.worker.min.js?v=' . MAGEN_FIT_HUB_VERSION, 'ajax' => admin_url( 'admin-ajax.php' ), 'post' => admin_url( 'admin-post.php' ), 'nonce' => wp_create_nonce( 'mfh_autofill' ), 'back' => self::url( array( 'v' => 'paciente', 'id' => (int) self::g( 'id' ), 'tab' => 'informe' ) ) ) ); ?>;</script>
<script src="<?php echo esc_url( MAGEN_FIT_HUB_URL . 'assets/reader.js?v=' . MAGEN_FIT_HUB_VERSION ); ?>"></script>
<?php endif; ?>
<?php if ( class_exists( 'Magen_Security' ) ) { Magen_Security::idle_script(); } ?>
</body>
</html>
		<?php
	}

	/* ---------- helpers ---------- */

	public static function icon( $n ) {
		$p = array(
			'grid'   => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
			'users'  => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 3.5a4 4 0 0 1 0 9M22 21a7 7 0 0 0-4-6.3"/>',
			'file'   => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/>',
			'cog'    => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
			'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
			'menu'   => '<path d="M3 6h18M3 12h18M3 18h18"/>',
			'check'  => '<path d="M20 6 9 17l-5-5"/>',
			'dna'    => '<path d="M7 3c0 6 10 6 10 12s-10 6-10 6M17 3c0 6-10 6-10 12M17 21c0-2-1-3.5-2.5-4.5M9 6h6M9 18h6M8 10.5h8"/>',
			'alert'  => '<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>',
			'clock'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'heart'  => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21.2l8.8-8.8a5.5 5.5 0 0 0 0-7.8z"/>',
			'scale'  => '<rect x="3" y="3" width="18" height="18" rx="4"/><path d="M8 9a5 5 0 0 1 8 0l-3 3"/>',
			'pen'    => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
			'send'   => '<path d="M22 2 11 13M22 2l-7 20-4-9-9-4z"/>',
			'print'  => '<path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
			'plus'   => '<path d="M12 5v14M5 12h14"/>',
			'flame'  => '<path d="M12 22c4 0 7-3 7-7 0-5-5-7-5-12-3 2-5 5-5 8-1-1-2-2-2-4-2 2-2 5-2 8 0 4 3 7 7 7z"/>',
		);
		return '<svg class="hc-ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . ( $p[ $n ] ?? '' ) . '</svg>';
	}

	public static function statuses() {
		return array(
			'evaluacion' => array( 'En evaluación', 'warn' ),
			'activo'     => array( 'En plan', 'ok' ),
			'pausado'    => array( 'En pausa', 'mute' ),
			'alta'       => array( 'Alta', 'mute' ),
		);
	}

	private static function pill( $s ) {
		$m = self::statuses();
		$x = $m[ $s ] ?? array( $s, '' );
		return '<span class="hc-pill ' . esc_attr( $x[1] ) . '">' . esc_html( $x[0] ) . '</span>';
	}

	private static function plan_pill( $plan ) {
		if ( ! $plan ) {
			return '<span class="hc-pill mute">Sin plan</span>';
		}
		$m = array( 'borrador' => array( 'Por validar', 'warn' ), 'validado' => array( 'Validado, por publicar', 'warn' ), 'publicado' => array( 'Publicado', 'ok' ) );
		$x = $m[ $plan['status'] ] ?? array( $plan['status'], '' );
		return '<span class="hc-pill ' . $x[1] . '">Mes ' . (int) $plan['month'] . ' · ' . esc_html( $x[0] ) . '</span>';
	}

	private static function kpi( $label, $value, $icon, $tone, $href, $sub ) {
		$tag = $href ? 'a' : 'div';
		return '<' . $tag . ' class="hc-kpi hc-' . $tone . '"' . ( $href ? ' href="' . esc_url( $href ) . '"' : '' ) . '><span class="hc-kpi-ico">' . self::icon( $icon ) . '</span><span class="hc-kpi-n">' . $value . '</span><span class="hc-kpi-l">' . esc_html( $label ) . '</span><span class="hc-kpi-s">' . esc_html( $sub ) . '</span></' . $tag . '>';
	}

	private static function form_open( $action, $extra = array(), $confirm = '' ) {
		$h = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $confirm ? ' data-hc-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
		$h .= '<input type="hidden" name="action" value="mfh_' . esc_attr( $action ) . '">' . wp_nonce_field( 'mfh_' . $action, '_wpnonce', true, false );
		$h .= '<input type="hidden" name="_back" value="' . esc_attr( self::here() ) . '">';
		foreach ( $extra as $k => $v ) {
			$h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		return $h;
	}

	/** Adherence of the last 7 days (share of days with a check-in) and last weight. */
	private static function adherence( $rows ) {
		$days = array();
		foreach ( $rows as $r ) {
			$days[ $r['day'] ] = $r;
		}
		$ref = $rows ? max( array_keys( $days ) ) : '';
		$n   = 0;
		for ( $i = 0; $i < 7 && $ref; $i++ ) {
			if ( isset( $days[ gmdate( 'Y-m-d', strtotime( $ref . " -$i day" ) ) ] ) ) {
				$n++;
			}
		}
		$w = null;
		foreach ( array_reverse( $rows ) as $r ) {
			if ( ! empty( $r['weight'] ) ) {
				$w = (float) $r['weight'];
				break;
			}
		}
		return array( 'pct' => $rows ? (int) round( $n / 7 * 100 ) : null, 'last' => $ref, 'weight' => $w );
	}

	/* ---------- views ---------- */

	private static function view_resumen() {
		$all     = Magen_Fit_Hub_DB::patients();
		$active  = array_filter( $all, function ( $p ) { return 'activo' === $p['status']; } );
		$eval    = array_filter( $all, function ( $p ) { return 'evaluacion' === $p['status']; } );
		$pending = array();
		$alerts  = array();
		$adh     = array();
		$lost    = 0;
		foreach ( $all as $p ) {
			$plan = Magen_Fit_Hub_DB::current_plan( $p['id'] );
			if ( $plan && 'publicado' !== $plan['status'] ) {
				$pending[] = array( $p, $plan );
			}
			$f = Magen_Fit_Engine::flags( $p['profile'] );
			if ( $f['riesgo'] || $f['animo_grave'] || $f['atracon_grave'] ) {
				$alerts[] = array( $p, $f['riesgo'] ? 'PHQ-9 ítem 9 positivo: valoración psicológica prioritaria' : ( $f['animo_grave'] ? 'PHQ-9 ≥ 15: ánimo muy bajo' : 'BES ≥ 27: atracón grave' ) );
			}
			if ( 'activo' === $p['status'] ) {
				$a = self::adherence( Magen_Fit_Hub_DB::checkins( $p['id'] ) );
				if ( null !== $a['pct'] ) {
					$adh[] = $a['pct'];
				}
				$sw = (float) ( $p['profile']['peso'] ?? 0 );
				if ( $sw && $a['weight'] ) {
					$lost += $sw - $a['weight'];
				}
			}
		}
		$out  = '<section class="hc-kpis mfh-kpis">';
		$out .= self::kpi( 'Pacientes en plan', count( $active ), 'heart', 'green', self::url( array( 'v' => 'pacientes', 'st' => 'activo' ) ), 'Con plan publicado' );
		$out .= self::kpi( 'En evaluación', count( $eval ), 'clock', 'amber', self::url( array( 'v' => 'pacientes', 'st' => 'evaluacion' ) ), 'Cargar su Informe FIT' );
		$out .= self::kpi( 'Planes por validar', count( $pending ), 'pen', 'blue', '', 'Esperan firmas del equipo' );
		$out .= self::kpi( 'Constancia 7 días', $adh ? (int) round( array_sum( $adh ) / count( $adh ) ) . ' %' : '—', 'flame', 'teal', '', 'Días con registro, media' );
		$out .= self::kpi( 'Kg perdidos', esc_html( number_format_i18n( max( 0, $lost ), 1 ) ), 'scale', 'navy', '', 'Suma de pacientes en plan' );
		$out .= '</section>';

		$li = '';
		foreach ( array_slice( $pending, 0, 8 ) as $x ) {
			$signed = count( array_filter( (array) $x[1]['signs'] ) );
			$li    .= '<li><a href="' . esc_url( self::url( array( 'v' => 'paciente', 'id' => $x[0]['id'], 'tab' => 'plan' ) ) ) . '"><span class="hc-q-main"><b>' . esc_html( $x[0]['code'] ) . '</b> ' . esc_html( $x[0]['name'] ) . '<small>Mes ' . (int) $x[1]['month'] . ' · ' . $signed . ' de 4 firmas</small></span><span class="mfh-sigdots">' . self::sig_dots( $x[1]['signs'] ) . '</span></a></li>';
		}
		$cards  = '<div class="hc-card"><div class="hc-card-h"><h2>Planes por validar</h2></div>' . ( $li ? '<ul class="hc-queue">' . $li . '</ul>' : '<div class="hc-empty-row">No hay planes esperando firmas.</div>' ) . '</div>';
		$li     = '';
		foreach ( $alerts as $x ) {
			$li .= '<li><a href="' . esc_url( self::url( array( 'v' => 'paciente', 'id' => $x[0]['id'] ) ) ) . '"><span class="hc-q-main"><b>' . esc_html( $x[0]['code'] ) . '</b> ' . esc_html( $x[0]['name'] ) . '<small>' . esc_html( $x[1] ) . '</small></span><span class="hc-q-age mfh-alert">' . self::icon( 'alert' ) . '</span></a></li>';
		}
		$cards .= '<div class="hc-card"><div class="hc-card-h"><h2>Alertas clínicas</h2></div>' . ( $li ? '<ul class="hc-queue">' . $li . '</ul>' : '<div class="hc-empty-row">Sin alertas del cribado psicológico.</div>' ) . '</div>';
		$li     = '';
		foreach ( array_slice( array_values( $eval ), 0, 8 ) as $p ) {
			$li .= '<li><a href="' . esc_url( self::url( array( 'v' => 'paciente', 'id' => $p['id'], 'tab' => 'informe' ) ) ) . '"><span class="hc-q-main"><b>' . esc_html( $p['code'] ) . '</b> ' . esc_html( $p['name'] ) . '<small>' . ( $p['paid'] ? 'Pago aprobado' : 'Pago por verificar' ) . ' · ' . self::filled( $p['profile'] ) . ' % del Informe FIT</small></span><span class="hc-q-age">' . self::icon( 'clock' ) . esc_html( human_time_diff( strtotime( $p['created'] . ' UTC' ) ) ) . '</span></a></li>';
		}
		$cards .= '<div class="hc-card"><div class="hc-card-h"><h2>Evaluaciones abiertas</h2><a href="' . esc_url( self::url( array( 'v' => 'pacientes', 'st' => 'evaluacion' ) ) ) . '">Ver todas</a></div>' . ( $li ? '<ul class="hc-queue">' . $li . '</ul>' : '<div class="hc-empty-row">No hay pacientes en evaluación.</div>' ) . '</div>';
		$cards .= '<div class="hc-card"><div class="hc-card-h"><h2>Cómo trabaja el equipo</h2></div><ol class="mfh-steps">'
			. '<li><b>Pago aprobado en MAGEN Admin.</b> El paciente llega aquí solo.</li>'
			. '<li><b>Evaluación.</b> Laboratorio, genética, pruebas físicas y tests psicológicos. Se cargan en el Informe FIT.</li>'
			. '<li><b>Plan del mes.</b> El motor propone medicina, nutrición, rutina y programa mental.</li>'
			. '<li><b>Validación.</b> Endocrinología, nutrición, entrenamiento y psicología revisan, ajustan y firman su parte.</li>'
			. '<li><b>Publicación.</b> El plan aparece en el perfil del paciente, con retos y audios.</li>'
			. '<li><b>Seguimiento.</b> Registros diarios, controles y nuevo plan cada mes.</li></ol></div>';
		return $out . '<section class="hc-grid2">' . $cards . '</section>';
	}

	private static function sig_dots( $signs ) {
		$o = '';
		foreach ( Magen_Fit_Core::sections() as $k => $s ) {
			$o .= '<i class="' . ( ! empty( $signs[ $k ] ) ? 'on' : '' ) . '" title="' . esc_attr( $s[1] ) . '"></i>';
		}
		return $o;
	}

	/** Share of Informe FIT fields loaded. */
	private static function filled( $profile ) {
		$f = Magen_Fit_Schema::fields();
		$n = 0;
		foreach ( $f as $k => $x ) {
			if ( isset( $profile[ $k ] ) && '' !== $profile[ $k ] && null !== $profile[ $k ] ) {
				$n++;
			}
		}
		return (int) round( $n / max( 1, count( $f ) ) * 100 );
	}

	private static function view_pacientes() {
		$st   = sanitize_key( self::g( 'st' ) );
		$rows = Magen_Fit_Hub_DB::patients( $st, self::g( 's' ) );
		$tabs = '<nav class="hc-tabs"><a class="' . ( '' === $st ? 'is-on' : '' ) . '" href="' . esc_url( self::url( array( 'v' => 'pacientes' ) ) ) . '">Todos</a>';
		foreach ( self::statuses() as $k => $x ) {
			$tabs .= '<a class="' . ( $k === $st ? 'is-on' : '' ) . '" href="' . esc_url( self::url( array( 'v' => 'pacientes', 'st' => $k ) ) ) . '">' . esc_html( $x[0] ) . '</a>';
		}
		$tabs .= '</nav>';
		$tr = '';
		foreach ( $rows as $p ) {
			$i    = Magen_Fit_Engine::indicators( $p['profile'] );
			$plan = Magen_Fit_Hub_DB::current_plan( $p['id'] );
			$a    = self::adherence( Magen_Fit_Hub_DB::checkins( $p['id'] ) );
			$sw   = (float) ( $p['profile']['peso'] ?? 0 );
			$tr  .= '<tr data-href="' . esc_url( self::url( array( 'v' => 'paciente', 'id' => $p['id'] ) ) ) . '"><td><b>' . esc_html( $p['code'] ) . '</b></td><td>' . esc_html( $p['name'] ) . '<small class="hc-muted mfh-block">' . esc_html( $p['email'] ) . '</small></td><td>' . self::pill( $p['status'] ) . '</td><td>' . ( isset( $i['imc'] ) ? esc_html( number_format_i18n( $i['imc'], 1 ) ) : '—' ) . '</td><td>' . ( $sw && $a['weight'] ? '<b class="mfh-down">' . esc_html( number_format_i18n( $a['weight'] - $sw, 1 ) ) . ' kg</b>' : '—' ) . '</td><td>' . ( null === $a['pct'] ? '—' : '<span class="mfh-bar"><i style="width:' . (int) $a['pct'] . '%"></i></span> ' . (int) $a['pct'] . ' %' ) . '</td><td>' . self::plan_pill( $plan ) . '</td><td><a class="hc-btn hc-btn-sm hc-btn-ghost" href="' . esc_url( self::url( array( 'v' => 'paciente', 'id' => $p['id'] ) ) ) . '">Abrir</a></td></tr>';
		}
		$table = '<div class="hc-card hc-card-flush"><div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Código</th><th>Paciente</th><th>Estado</th><th>IMC</th><th>Cambio de peso</th><th>Constancia 7 días</th><th>Plan</th><th></th></tr></thead><tbody>' . ( $tr ? $tr : '<tr><td colspan="8" class="hc-empty-row">No hay pacientes con este filtro.</td></tr>' ) . '</tbody></table></div></div>';
		$new   = '<div class="hc-card"><div class="hc-card-h"><h2>Paciente presencial</h2></div><p class="hc-muted">Los pacientes que pagan en MAGEN Admin llegan solos. Usa esto solo para un paciente que se atiende sin el portal.</p>' . self::form_open( 'patient_new' ) . '<div class="mfh-form"><label>Nombre<input name="name" required></label><label>Correo<input type="email" name="email"></label><label>Teléfono<input name="phone"></label><button class="hc-btn" type="submit">' . self::icon( 'plus' ) . ' Crear y cargar Informe FIT</button></div></form></div>';
		return $tabs . $table . $new;
	}

	private static function view_paciente() {
		$pt = Magen_Fit_Hub_DB::patient( (int) self::g( 'id' ) );
		if ( ! $pt ) {
			return '<div class="hc-card"><div class="hc-empty"><h2>Paciente no encontrado</h2><p><a class="hc-btn" href="' . esc_url( self::url( array( 'v' => 'pacientes' ) ) ) . '">Volver a pacientes</a></p></div></div>';
		}
		$tab  = sanitize_key( self::g( 'tab', 'resumen' ) );
		$tabs = array( 'resumen' => 'Resumen', 'estudios' => 'Estudios (' . count( (array) $pt['files'] ) . ')', 'informe' => 'Informe FIT', 'laboratorio' => 'Laboratorio', 'fisico' => 'Físico', 'psicologico' => 'Psicológico', 'completo' => 'Plan completo', 'plan' => 'Aprobación', 'seguimiento' => 'Seguimiento', 'historial' => 'Historial' );
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'resumen';
		$plan = Magen_Fit_Hub_DB::current_plan( $pt['id'] );
		$i    = Magen_Fit_Engine::indicators( $pt['profile'] );
		$head = '<div class="hc-card mfh-head"><div class="mfh-id"><span class="mfh-av">' . esc_html( strtoupper( mb_substr( $pt['name'], 0, 1 ) ) ) . '</span><div><h2>' . esc_html( $pt['name'] ) . '</h2><p class="hc-muted">' . esc_html( $pt['code'] ) . ( $pt['email'] ? ' · ' . esc_html( $pt['email'] ) : '' ) . ( isset( $i['edad'] ) && null !== $i['edad'] ? ' · ' . (int) $i['edad'] . ' años' : '' ) . '</p></div></div><div class="mfh-head-r">' . self::pill( $pt['status'] ) . self::plan_pill( $plan ) . ( $pt['paid'] ? '<span class="hc-pill ok">Pago aprobado</span>' : '<span class="hc-pill warn">Pago por verificar</span>' ) . '</div></div>';
		$nav  = '<nav class="hc-tabs">';
		foreach ( $tabs as $k => $l ) {
			$nav .= '<a class="' . ( $k === $tab ? 'is-on' : '' ) . '" href="' . esc_url( self::url( array( 'v' => 'paciente', 'id' => $pt['id'], 'tab' => $k ) ) ) . '">' . esc_html( $l ) . '</a>';
		}
		$nav .= '</nav>';
		return $head . self::stepper( $pt, $plan, $tab ) . $nav . call_user_func( array( __CLASS__, 'tab_' . $tab ), $pt, $plan, $i );
	}

	/** What the analyzer still needs: required studies and core data of the Informe FIT. */
	public static function readiness( $pt ) {
		$have = wp_list_pluck( array_values( (array) $pt['files'] ), 'type' );
		$p    = $pt['profile'];
		$miss_files = array();
		$miss_data  = array();
		$nogen      = self::no_genetics( $p );
		$need       = $nogen ? array( 'laboratorio', 'fisica', 'psicologica' ) : array( 'laboratorio', 'genetica', 'fisica', 'psicologica' );
		foreach ( $need as $k ) {
			$t = self::file_types()[ $k ];
			if ( ! in_array( $k, $have, true ) ) {
				$miss_files[] = $t[0];
			}
		}
		$core = array( 'sexo' => 'sexo', 'nacimiento' => 'fecha de nacimiento', 'talla' => 'talla', 'peso' => 'peso', 'glucosa' => 'glucosa', 'hba1c' => 'HbA1c', 'tg' => 'triglicéridos', 'hdl' => 'HDL', 'alt' => 'ALT', 'gen_resultado' => 'resultado genético', 'marcha6' => 'marcha de 6 minutos', 'bes' => 'BES', 'phq9' => 'PHQ-9' );
		if ( $nogen ) {
			unset( $core['gen_resultado'] );
		}
		foreach ( $core as $k => $l ) {
			if ( ! isset( $p[ $k ] ) || '' === $p[ $k ] || null === $p[ $k ] ) {
				$miss_data[] = $l;
			}
		}
		$basic = isset( $p['sexo'], $p['nacimiento'], $p['talla'], $p['peso'] ) && '' !== $p['sexo'] && '' !== $p['nacimiento'] && '' !== $p['talla'] && '' !== $p['peso'];
		return array( 'files' => $miss_files, 'data' => $miss_data, 'basic' => $basic, 'need' => count( $need ), 'nogen' => $nogen );
	}

	/** The analysis can run without a genetic study: the team marks it on the Estudios tab (gen_panel = no). */
	public static function no_genetics( $p ) {
		return 'no' === ( $p['gen_panel'] ?? '' );
	}

	/** The guided flow: studies → data into the analyzer → plan → specialists' approval → patient's profile. */
	private static function stepper( $pt, $plan, $tab ) {
		$r      = self::readiness( $pt );
		$signed = $plan ? count( array_filter( (array) $plan['signs'] ) ) : 0;
		$pub    = $plan && 'publicado' === $plan['status'];
		$steps  = array(
			array( 'estudios', 'Estudios', ( $r['need'] - count( $r['files'] ) ) . ' de ' . $r['need'] . ' subidos' . ( $r['nogen'] ? ' · sin genética' : '' ), ! $r['files'] ),
			array( 'informe', 'Datos al analizador', $r['data'] ? 'Faltan ' . count( $r['data'] ) . ' datos clave' : 'Informe FIT completo', ! $r['data'] ),
			array( $plan ? 'completo' : 'plan', 'Plan del analizador', $plan ? 'Mes ' . (int) $plan['month'] . ' generado' : 'Sin generar', (bool) $plan ),
			array( 'plan', 'Aprobación del equipo', $signed . ' de 4 especialistas', $plan && 4 === $signed ),
			array( 'completo', 'En el perfil del paciente', $pub ? 'Publicado' : 'Pendiente', $pub ),
		);
		$cur = 0;
		foreach ( $steps as $n => $st ) {
			if ( ! $st[3] ) {
				$cur = $n;
				break;
			}
			$cur = $n + 1;
		}
		$o = '<ol class="mfh-flow">';
		foreach ( $steps as $n => $st ) {
			$o .= '<li class="' . ( $st[3] ? 'is-done' : ( $n === $cur ? 'is-cur' : '' ) ) . '"><a href="' . esc_url( self::url( array( 'v' => 'paciente', 'id' => $pt['id'], 'tab' => $st[0] ) ) ) . '"><b>' . ( $st[3] ? self::icon( 'check' ) : ( $n + 1 ) ) . '</b><span>' . esc_html( $st[1] ) . '<small>' . esc_html( $st[2] ) . '</small></span></a></li>';
		}
		return $o . '</ol>';
	}

	private static function tab_resumen( $pt, $plan, $i ) {
		$p    = $pt['profile'];
		$rows = Magen_Fit_Hub_DB::checkins( $pt['id'] );
		$a    = self::adherence( $rows );
		$out  = '<section class="hc-kpis mfh-kpis">';
		$out .= self::kpi( 'IMC', isset( $i['imc'] ) ? esc_html( number_format_i18n( $i['imc'], 1 ) ) : '—', 'scale', 'navy', '', $i['clase'] ? $i['clase'] : 'Falta peso y talla' );
		$out .= self::kpi( 'Peso inicial', isset( $p['peso'] ) && '' !== $p['peso'] ? esc_html( number_format_i18n( (float) $p['peso'], 1 ) ) . ' kg' : '—', 'scale', 'blue', '', $a['weight'] ? 'Último registro ' . number_format_i18n( $a['weight'], 1 ) . ' kg' : 'Sin registros diarios' );
		$out .= self::kpi( 'HOMA-IR', isset( $i['homa'] ) ? esc_html( number_format_i18n( $i['homa'], 1 ) ) : '—', 'heart', isset( $i['homa'] ) && $i['homa'] >= 2.5 ? 'amber' : 'teal', '', 'Resistencia a la insulina ≥ 2,5' );
		$out .= self::kpi( 'Constancia 7 días', null === $a['pct'] ? '—' : $a['pct'] . ' %', 'flame', 'green', '', $a['last'] ? 'Último registro ' . Magen_Fit_UI::date( $a['last'] ) : 'Todavía sin registros' );
		$out .= '</section>';
		$chart = self::weight_chart( $pt, $rows, $plan );
		$find  = '';
		$data  = $plan ? $plan['data'] : ( self::filled( $p ) > 30 ? Magen_Fit_Engine::build( $p ) : array() );
		foreach ( (array) ( $data['hallazgos'] ?? array() ) as $h ) {
			$find .= '<li class="mfh-f-' . esc_attr( $h['tono'] ) . '"><span>' . esc_html( $h['area'] ) . '</span><b>' . esc_html( $h['titulo'] ) . '</b><small>' . esc_html( $h['texto'] ) . '</small></li>';
		}
		$cards  = '<div class="hc-card"><div class="hc-card-h"><h2>Evolución del peso</h2></div>' . $chart . '</div>';
		$cards .= '<div class="hc-card"><div class="hc-card-h"><h2>Hallazgos del Informe FIT</h2><a href="' . esc_url( self::url( array( 'v' => 'paciente', 'id' => $pt['id'], 'tab' => 'informe' ) ) ) . '">Editar informe</a></div>' . ( $find ? '<ul class="mfh-findings">' . $find . '</ul>' : '<div class="hc-empty-row">Carga el Informe FIT para ver los hallazgos.</div>' ) . '</div>';
		$fl     = Magen_Fit_Engine::flags( $p );
		$psy    = '';
		foreach ( array( 'bes' => array( 'Atracón (BES)', 46, 18 ), 'phq9' => array( 'Ánimo (PHQ-9)', 27, 10 ), 'gad7' => array( 'Ansiedad (GAD-7)', 21, 10 ), 'tfeq_e' => array( 'Comer emocional (TFEQ)', 100, 50 ), 'psqi' => array( 'Sueño (PSQI)', 21, 6 ), 'stopbang' => array( 'Apnea (STOP-BANG)', 8, 3 ) ) as $k => $x ) {
			if ( ! isset( $p[ $k ] ) || '' === $p[ $k ] ) {
				continue;
			}
			$v    = (float) $p[ $k ];
			$psy .= '<div class="mfh-meter' . ( $v >= $x[2] ? ' is-hi' : '' ) . '"><span>' . esc_html( $x[0] ) . '</span><span class="mfh-bar"><i style="width:' . min( 100, round( $v / $x[1] * 100 ) ) . '%"></i><em style="left:' . round( $x[2] / $x[1] * 100 ) . '%"></em></span><b>' . esc_html( Magen_Fit_UI::num( $v, 0 ) ) . '</b></div>';
		}
		$cards .= '<div class="hc-card"><div class="hc-card-h"><h2>Cribado psicológico</h2>' . ( Magen_Fit_Engine::gentle( $p ) ? '<span class="hc-pill warn">Modo suave</span>' : '' ) . '</div>' . ( $psy ? $psy . ( $fl['riesgo'] ? '<p class="mfh-warn">' . self::icon( 'alert' ) . ' Ítem 9 del PHQ-9 positivo: valoración psicológica antes de publicar el plan.</p>' : '' ) : '<div class="hc-empty-row">Sin tests cargados.</div>' ) . '</div>';
		$team   = '';
		foreach ( Magen_Fit_Core::sections() as $k => $s ) {
			$sig   = $plan['signs'][ $k ] ?? null;
			$team .= '<li><span class="hc-q-main"><b>' . esc_html( $s[0] ) . '</b><small>' . esc_html( $sig ? 'Firmado por ' . $sig['name'] . ' · ' . Magen_Fit_UI::date( $sig['at'] ) : 'Sin firmar' ) . '</small></span>' . ( $sig ? '<span class="hc-pill ok">' . self::icon( 'check' ) . '</span>' : '<span class="hc-pill mute">—</span>' ) . '</li>';
		}
		$cards .= '<div class="hc-card"><div class="hc-card-h"><h2>Validación del plan</h2><a href="' . esc_url( self::url( array( 'v' => 'paciente', 'id' => $pt['id'], 'tab' => 'plan' ) ) ) . '">Ir al plan</a></div><ul class="hc-queue mfh-static">' . $team . '</ul></div>';
		return $out . '<section class="hc-grid2">' . $cards . '</section>';
	}

	/** Inline SVG: visits and daily weights. */
	private static function weight_chart( $pt, $rows, $plan ) {
		$pts = array();
		foreach ( (array) $pt['visits'] as $v ) {
			if ( ! empty( $v['peso'] ) ) {
				$pts[ $v['date'] ] = (float) $v['peso'];
			}
		}
		foreach ( $rows as $r ) {
			if ( ! empty( $r['weight'] ) ) {
				$pts[ $r['day'] ] = (float) $r['weight'];
			}
		}
		if ( count( $pts ) < 2 ) {
			return '<div class="hc-empty-row">El gráfico aparece con dos pesos (controles o registros diarios).</div>';
		}
		ksort( $pts );
		$d0   = strtotime( array_key_first( $pts ) );
		$d1   = max( strtotime( array_key_last( $pts ) ), $d0 + DAY_IN_SECONDS );
		$lo   = floor( min( $pts ) - 1 );
		$hi   = ceil( max( $pts ) + 1 );
		$goal = $plan['data']['objetivos']['peso'] ?? null;
		if ( $goal ) {
			$lo = min( $lo, floor( $goal[2] - 1 ) );
		}
		$x    = function ( $d ) use ( $d0, $d1 ) {
			return round( 30 + ( strtotime( $d ) - $d0 ) / ( $d1 - $d0 ) * 460, 1 );
		};
		$y    = function ( $w ) use ( $lo, $hi ) {
			return round( 10 + ( $hi - $w ) / max( 1, $hi - $lo ) * 150, 1 );
		};
		$svg  = '<svg class="mfh-chart" viewBox="0 0 500 180" role="img" aria-label="Evolución del peso">';
		for ( $g = $lo; $g <= $hi; $g += max( 1, round( ( $hi - $lo ) / 4 ) ) ) {
			$svg .= '<line x1="30" x2="490" y1="' . $y( $g ) . '" y2="' . $y( $g ) . '" class="grid"/><text x="2" y="' . ( $y( $g ) + 4 ) . '">' . (int) $g . '</text>';
		}
		if ( $goal ) {
			$svg .= '<rect x="30" width="460" y="' . $y( $goal[3] ) . '" height="' . max( 2, $y( $goal[2] ) - $y( $goal[3] ) ) . '" class="goal"><title>Meta del mes</title></rect>';
		}
		$line = '';
		foreach ( $pts as $d => $w ) {
			$line .= ( $line ? ' L' : 'M' ) . $x( $d ) . ' ' . $y( $w );
		}
		$svg .= '<path d="' . $line . '" class="ln"/>';
		foreach ( (array) $pt['visits'] as $v ) {
			if ( ! empty( $v['peso'] ) ) {
				$svg .= '<circle cx="' . $x( $v['date'] ) . '" cy="' . $y( (float) $v['peso'] ) . '" r="4.5" class="vis"><title>' . esc_html( Magen_Fit_UI::date( $v['date'] ) . ' · ' . $v['peso'] . ' kg · ' . ( $v['nota'] ?? '' ) ) . '</title></circle>';
			}
		}
		$svg .= '<text x="30" y="176">' . esc_html( Magen_Fit_UI::date( array_key_first( $pts ) ) ) . '</text><text x="490" y="176" text-anchor="end">' . esc_html( Magen_Fit_UI::date( array_key_last( $pts ) ) ) . '</text></svg>';
		return $svg . '<p class="hc-muted mfh-legend"><i class="ln"></i> Peso diario <i class="vis"></i> Control en consulta' . ( $goal ? ' <i class="goal"></i> Meta del mes' : '' ) . '</p>';
	}

	/* ---------- factor views: analysis + plan for lab, physical and psychological ---------- */

	private static function li( $items ) {
		$o = '';
		foreach ( (array) $items as $x ) {
			$o .= '<li>' . $x . '</li>';
		}
		return $o ? '<ul class="mfh-list">' . $o . '</ul>' : '';
	}

	private static function findings_of( $data, $areas ) {
		$o = '';
		foreach ( (array) ( $data['hallazgos'] ?? array() ) as $h ) {
			if ( in_array( $h['area'], $areas, true ) ) {
				$o .= '<li class="mfh-f-' . esc_attr( $h['tono'] ) . '"><span>' . esc_html( $h['area'] ) . '</span><b>' . esc_html( $h['titulo'] ) . '</b><small>' . esc_html( $h['texto'] ) . '</small></li>';
			}
		}
		return $o ? '<ul class="mfh-findings">' . $o . '</ul>' : '<p class="hc-muted">Sin hallazgos en esta área.</p>';
	}

	/** Header of a factor: its study, who signs its plan, and the approval state. */
	private static function factor_head( $pt, $plan, $title, $file_type, $secs, $intro ) {
		$file = null;
		foreach ( (array) $pt['files'] as $k => $f ) {
			if ( $f['type'] === $file_type ) {
				$file = array( $k, $f );
			}
		}
		$sig = '';
		foreach ( $secs as $sk ) {
			$s    = Magen_Fit_Core::sections()[ $sk ];
			$g    = $plan['signs'][ $sk ] ?? null;
			$sig .= $g ? '<span class="hc-pill ok">' . self::icon( 'check' ) . ' ' . esc_html( $s[1] ) . ': ' . esc_html( $g['name'] ) . '</span>' : '<span class="hc-pill warn">' . esc_html( $s[1] ) . ': por aprobar</span>';
		}
		return '<div class="hc-card mfh-fhead"><div><h2>' . esc_html( $title ) . '</h2><p class="hc-muted">' . esc_html( $intro ) . '</p></div><div class="mfh-fhead-r">'
			. ( $file ? '<a class="hc-btn hc-btn-sm hc-btn-ghost" target="_blank" href="' . esc_url( self::url( array( 'v' => 'archivo', 'id' => $pt['id'], 'f' => $file[0] ) ) ) . '">' . self::icon( 'file' ) . ' Ver estudio</a>' : '<a class="hc-btn hc-btn-sm hc-btn-ghost" href="' . esc_url( self::url( array( 'v' => 'paciente', 'id' => $pt['id'], 'tab' => 'estudios' ) ) ) . '">Subir estudio</a>' )
			. ( $plan ? $sig : '' ) . '</div></div>';
	}

	private static function no_plan( $pt ) {
		return '<div class="hc-card"><div class="hc-empty-row">El analizador todavía no generó el plan. <a href="' . esc_url( self::url( array( 'v' => 'paciente', 'id' => $pt['id'], 'tab' => 'plan' ) ) ) . '">Generarlo</a></div></div>';
	}

	private static function notes_box( $plan, $secs ) {
		$o = '';
		foreach ( $secs as $sk ) {
			if ( ! empty( $plan['notes'][ $sk ] ) ) {
				$o .= '<div class="mfh-notebox"><b>Indicación de ' . esc_html( mb_strtolower( Magen_Fit_Core::sections()[ $sk ][1] ) ) . '</b>' . nl2br( esc_html( $plan['notes'][ $sk ] ) ) . '</div>';
			}
		}
		return $o;
	}

	private static function two( $ana, $plan_html ) {
		return '<section class="mfh-two"><div class="mfh-col"><h3 class="mfh-colh"><span>1</span> Análisis</h3>' . $ana . '</div><div class="mfh-col"><h3 class="mfh-colh is-plan"><span>2</span> Plan del mes</h3>' . $plan_html . '</div></section>';
	}

	private static function tab_laboratorio( $pt, $plan, $i ) {
		$p    = $pt['profile'];
		$data = $plan ? $plan['data'] : ( self::readiness( $pt )['basic'] ? Magen_Fit_Engine::build( $p ) : array() );
		$rows = '';
		foreach ( Magen_Fit_Engine::lab_cards( $p ) as $c ) {
			$st    = $c['estado'];
			$pct   = max( 0, min( 100, ( $c['value'] - $c['min'] ) / max( 0.0001, $c['max'] - $c['min'] ) * 100 ) );
			$lo    = max( 0, min( 100, ( $c['lo'] - $c['min'] ) / max( 0.0001, $c['max'] - $c['min'] ) * 100 ) );
			$hi    = max( 0, min( 100, ( $c['hi'] - $c['min'] ) / max( 0.0001, $c['max'] - $c['min'] ) * 100 ) );
			$rows .= '<tr><td><b>' . esc_html( $c['label'] ) . '</b><small>' . esc_html( $c['nota'] ) . '</small></td><td class="mfh-v mfh-' . esc_attr( $st ) . '">' . esc_html( Magen_Fit_UI::num( $c['value'], $c['dec'] ) ) . ' <small>' . esc_html( $c['unit'] ) . '</small></td><td><span class="mfh-range"><i class="ok" style="left:' . round( $lo ) . '%;width:' . round( $hi - $lo ) . '%"></i><em class="mfh-' . esc_attr( $st ) . '" style="left:' . round( $pct ) . '%"></em></span><small>' . esc_html( Magen_Fit_UI::num( $c['lo'], $c['dec'] ) . '–' . Magen_Fit_UI::num( $c['hi'], $c['dec'] ) ) . '</small></td></tr>';
		}
		$idx = '';
		foreach ( array( 'homa' => array( 'HOMA-IR', '< 2,5', 2.5 ), 'tyg' => array( 'Índice TyG', '< 8,5', 8.5 ), 'fib4' => array( 'FIB-4 (fibrosis)', '< 1,3', 1.3 ), 'tfg' => array( 'TFG (riñón)', '> 90', null ), 'sm' => array( 'Síndrome metabólico', '< 3 de 5', 3 ) ) as $k => $x ) {
			if ( isset( $i[ $k ] ) && ( 'sm' !== $k || $rows ) ) {
				$bad  = null !== $x[2] ? $i[ $k ] >= $x[2] : $i[ $k ] < 90;
				$idx .= '<div class="mfh-idx' . ( $bad ? ' is-bad' : '' ) . '"><b>' . esc_html( 'sm' === $k ? $i[ $k ] . ' de 5' : Magen_Fit_UI::num( $i[ $k ], 'tfg' === $k ? 0 : 2 ) ) . '</b><span>' . esc_html( $x[0] ) . '</span><small>' . esc_html( $x[1] ) . '</small></div>';
			}
		}
		$gen = $data['medicina']['genetica'] ?? array();
		$ana = '<div class="hc-card"><div class="hc-card-h"><h2>Resultados</h2></div>' . ( $rows ? '<div class="hc-table-wrap"><table class="hc-table mfh-labt"><tbody>' . $rows . '</tbody></table></div>' : '<div class="hc-empty-row">Carga el laboratorio en el Informe FIT.</div>' ) . '</div>'
			. ( $idx ? '<div class="hc-card"><div class="hc-card-h"><h2>Índices que calcula el analizador</h2></div><div class="mfh-idxs">' . $idx . '</div></div>' : '' )
			. '<div class="hc-card"><div class="hc-card-h"><h2>Genética</h2></div>' . ( ! empty( $gen['titulo'] ) ? '<div class="mfh-gen mfh-gen-' . esc_attr( $gen['estado'] ?? '' ) . '"><b>' . esc_html( $gen['titulo'] ) . '</b><p>' . esc_html( $gen['texto'] ?? '' ) . '</p>' . ( ! empty( $gen['poligenico'] ) ? '<small>Variante de riesgo: ' . esc_html( $gen['poligenico'] ) . '</small>' : '' ) . '</div>' : '<p class="hc-muted">Sin panel genético cargado.</p>' ) . '</div>'
			. '<div class="hc-card"><div class="hc-card-h"><h2>Interpretación</h2></div>' . self::findings_of( $data, array( 'Metabolismo', 'Lípidos', 'Hígado', 'Riñón', 'Vitaminas', 'Inflamación', 'Hormonas', 'Corazón', 'Genética' ) ) . '</div>';
		if ( ! $plan ) {
			return self::factor_head( $pt, $plan, 'Laboratorio y genética', 'laboratorio', array( 'medicina', 'nutricion' ), ( self::no_genetics( $p ) ? 'Lo que dicen la sangre y la orina (análisis sin estudio genético), y qué hace el plan con eso.' : 'Lo que dicen la sangre, la orina y el panel genético, y qué hace el plan con eso.' ) ) . self::two( $ana, self::no_plan( $pt ) );
		}
		$m   = $data['medicina'];
		$n   = $data['nutricion'];
		$med = '';
		foreach ( (array) $m['opciones'] as $x ) {
			$med .= '<div class="mfh-drug"><div><span class="hc-pill ' . ( 'Preferente' === $x['nivel'] ? 'ok' : 'mute' ) . '">' . esc_html( $x['nivel'] ) . '</span> <b>' . esc_html( $x['farmaco'] ) . '</b></div><p>' . esc_html( $x['por_que'] ) . '</p><small><b>Pauta:</b> ' . esc_html( $x['pauta'] ) . ' · <b>Cuidado:</b> ' . esc_html( $x['cuidado'] ) . '</small></div>';
		}
		$comp = array();
		foreach ( (array) $m['complementos'] as $c ) {
			$comp[] = '<b>' . esc_html( $c[0] ) . '</b>: ' . esc_html( $c[1] ) . ' <span class="hc-muted">' . esc_html( $c[2] ?? '' ) . '</span>';
		}
		$plan_html = '<div class="hc-card"><div class="hc-card-h"><h2>Medicina de precisión</h2><span class="hc-muted mfh-small">referencia para el médico</span></div>' . $med
			. ( $comp ? '<h4 class="mfh-h4">Suplementos</h4>' . self::li( $comp ) : '' )
			. ( $m['contra'] ? '<h4 class="mfh-h4">Contraindicaciones</h4>' . self::li( array_map( 'esc_html', $m['contra'] ) ) : '' )
			. ( $m['derivaciones'] ? '<h4 class="mfh-h4">Derivaciones</h4>' . self::li( array_map( 'esc_html', $m['derivaciones'] ) ) : '' ) . self::notes_box( $plan, array( 'medicina' ) ) . '</div>';
		$plan_html .= '<div class="hc-card"><div class="hc-card-h"><h2>Nutrición</h2><span class="hc-muted mfh-small">' . esc_html( $n['patron'] ) . '</span></div><div class="mfh-macros"><div><b>' . esc_html( number_format_i18n( $n['kcal'] ) ) . '</b><span>kcal/día</span></div><div><b>' . (int) $n['proteina_g'] . ' g</b><span>proteína</span></div><div><b>' . (int) $n['carbo_g'] . ' g</b><span>carbohidratos</span></div><div><b>' . (int) $n['grasa_g'] . ' g</b><span>grasa</span></div><div><b>' . esc_html( number_format_i18n( $n['agua_ml'] / 1000, 1 ) ) . ' L</b><span>agua</span></div></div>'
			. self::li( array_map( 'esc_html', array_slice( $n['reglas'], 0, 6 ) ) ) . self::notes_box( $plan, array( 'nutricion' ) ) . '</div>';
		$plan_html .= '<div class="hc-card"><div class="hc-card-h"><h2>Laboratorio de control</h2></div>' . self::li( array_map( 'esc_html', $data['seguimiento']['laboratorio'] ) ) . '</div>';
		return self::factor_head( $pt, $plan, 'Laboratorio y genética', 'laboratorio', array( 'medicina', 'nutricion' ), ( self::no_genetics( $p ) ? 'Lo que dicen la sangre y la orina (análisis sin estudio genético), y qué hace el plan con eso.' : 'Lo que dicen la sangre, la orina y el panel genético, y qué hace el plan con eso.' ) ) . self::two( $ana, $plan_html );
	}

	private static function tab_fisico( $pt, $plan, $i ) {
		$p    = $pt['profile'];
		$data = $plan ? $plan['data'] : ( self::readiness( $pt )['basic'] ? Magen_Fit_Engine::build( $p ) : array() );
		$d    = function ( $k ) use ( $p ) {
			return Magen_Fit_Schema::display( $k, $p[ $k ] ?? '' );
		};
		$body = array(
			array( 'IMC', isset( $i['imc'] ) ? Magen_Fit_UI::num( $i['imc'] ) . ' · ' . $i['clase'] : '—', isset( $i['imc'] ) && $i['imc'] >= 30 ),
			array( 'Peso', $d( 'peso' ), false ), array( 'Cintura', $d( 'cintura' ), false ),
			array( 'Cintura/talla', isset( $i['icc_talla'] ) ? Magen_Fit_UI::num( $i['icc_talla'], 2 ) . ' (objetivo < 0,5)' : '—', isset( $i['icc_talla'] ) && $i['icc_talla'] >= 0.5 ),
			array( 'Grasa corporal', $d( 'grasa' ), false ), array( 'Masa muscular', $d( 'musculo' ), false ), array( 'Grasa visceral', $d( 'visceral' ), false ),
			array( 'Presión arterial', ( $p['pas'] ?? '' ) ? $p['pas'] . '/' . ( $p['pad'] ?? '' ) . ' mmHg' : '—', ( (float) ( $p['pas'] ?? 0 ) ) >= 130 ),
		);
		$t1 = '';
		foreach ( $body as $b ) {
			$t1 .= '<div class="mfh-kv' . ( $b[2] ? ' is-bad' : '' ) . '"><span>' . esc_html( $b[0] ) . '</span><b>' . esc_html( $b[1] ) . '</b></div>';
		}
		$e    = $data['ejercicio'] ?? array();
		$test = array(
			array( 'Marcha de 6 minutos', $d( 'marcha6' ), isset( $e['marcha_pct'] ) ? $e['marcha_pct'] . ' % de lo esperado (' . $e['marcha_pred'] . ' m)' : '', $e['marcha_pct'] ?? null ),
			array( 'Levantarse de la silla 30 s', $d( 'silla30' ), 'Esperado 12–17', isset( $p['silla30'] ) && '' !== $p['silla30'] ? min( 100, $p['silla30'] / 15 * 100 ) : null ),
			array( 'Dinamometría de mano', $d( 'dinamometria' ), ( 'M' === ( $p['sexo'] ?? '' ) ? 'Referencia ≥ 40 kg' : 'Referencia ≥ 27 kg' ), isset( $p['dinamometria'] ) && '' !== $p['dinamometria'] ? min( 100, $p['dinamometria'] / ( 'M' === ( $p['sexo'] ?? '' ) ? 40 : 27 ) * 100 ) : null ),
			array( 'Flexibilidad', $d( 'flexibilidad' ), 'Referencia +6 a +15 cm', null ),
			array( 'Equilibrio monopodal', $d( 'equilibrio' ), 'Referencia ≥ 30 s', isset( $p['equilibrio'] ) && '' !== $p['equilibrio'] ? min( 100, $p['equilibrio'] / 30 * 100 ) : null ),
			array( 'Pasos al día', $d( 'pasos' ), 'Meta 8.000+', isset( $p['pasos'] ) && '' !== $p['pasos'] ? min( 100, $p['pasos'] / 8000 * 100 ) : null ),
		);
		$t2 = '';
		foreach ( $test as $x ) {
			$t2 .= '<tr><td><b>' . esc_html( $x[0] ) . '</b><small>' . esc_html( $x[2] ) . '</small></td><td class="mfh-v">' . esc_html( $x[1] ) . '</td><td>' . ( null !== $x[3] ? '<span class="mfh-bar mfh-bar-w"><i style="width:' . round( $x[3] ) . '%"></i></span>' : '' ) . '</td></tr>';
		}
		$ana = '<div class="hc-card"><div class="hc-card-h"><h2>Cuerpo y composición</h2></div><div class="mfh-kvs">' . $t1 . '</div></div>'
			. '<div class="hc-card"><div class="hc-card-h"><h2>Pruebas funcionales</h2></div><div class="hc-table-wrap"><table class="hc-table mfh-labt"><tbody>' . $t2 . '</tbody></table></div>' . ( ! empty( $p['limitaciones'] ) ? '<div class="mfh-notebox"><b>Limitaciones</b>' . esc_html( $p['limitaciones'] ) . '</div>' : '' ) . '</div>'
			. '<div class="hc-card"><div class="hc-card-h"><h2>Interpretación</h2></div>' . self::findings_of( $data, array( 'Cuerpo', 'Corazón' ) ) . '</div>';
		$head = self::factor_head( $pt, $plan, 'Evaluación física', 'fisica', array( 'ejercicio' ), 'De dónde parte el cuerpo y la rutina segura que progresa cada semana.' );
		if ( ! $plan ) {
			return $head . self::two( $ana, self::no_plan( $pt ) );
		}
		$o     = $data['objetivos'];
		$weeks = '';
		foreach ( $e['semanas'] as $w ) {
			$days = '';
			foreach ( $w['dias'] as $dd ) {
				$days .= '<li><b>' . esc_html( mb_substr( $dd[0], 0, 3 ) ) . '</b><span class="mfh-dt mfh-dt-' . esc_attr( sanitize_title( $dd[1] ) ) . '">' . esc_html( $dd[1] ) . '</span><small>' . esc_html( $dd[2] ) . '</small></li>';
			}
			$weeks .= '<details class="mfh-week"' . ( 1 === (int) $w['semana'] ? ' open' : '' ) . '><summary><b>Semana ' . (int) $w['semana'] . '</b> ' . esc_html( $w['enfoque'] ) . '<span class="hc-muted"> · ' . esc_html( number_format_i18n( $w['pasos'] ) ) . ' pasos</span></summary><ul class="mfh-days">' . $days . '</ul></details>';
		}
		$fu = array();
		foreach ( $e['fuerza'] as $f ) {
			$fu[] = '<b>' . esc_html( $f[0] ) . '</b> <span class="hc-muted">' . esc_html( $f[1] ) . '</span>';
		}
		$plan_html = '<div class="hc-card"><div class="hc-card-h"><h2>Rutina física</h2><span class="hc-muted mfh-small">nivel ' . esc_html( $e['nivel'] ) . ( $e['bajo_impacto'] ? ', bajo impacto' : '' ) . '</span></div><div class="mfh-macros"><div><b>' . (int) $e['zona'][0] . '–' . (int) $e['zona'][1] . '</b><span>lpm (zona)</span></div><div><b>' . (int) $e['fc_max'] . '</b><span>FC máx.</span></div><div><b>' . esc_html( number_format_i18n( $o['pasos'] ) ) . '</b><span>pasos meta</span></div><div><b>' . esc_html( $e['aerobico'] ) . '</b><span>aeróbico</span></div></div>' . $weeks . '</div>'
			. '<div class="hc-card"><div class="hc-card-h"><h2>Fuerza</h2></div>' . self::li( $fu ) . '<h4 class="mfh-h4">Cuidados</h4>' . self::li( array_map( 'esc_html', $e['cuidados'] ) ) . '<p class="hc-muted mfh-small">' . esc_html( $e['pruebas'] ) . '</p>' . self::notes_box( $plan, array( 'ejercicio' ) ) . '</div>'
			. '<div class="hc-card"><div class="hc-card-h"><h2>Metas del mes</h2></div><div class="mfh-kvs"><div class="mfh-kv"><span>Peso</span><b>−' . esc_html( Magen_Fit_UI::num( $o['peso'][0] ) . ' a −' . Magen_Fit_UI::num( $o['peso'][1] ) ) . ' kg</b></div><div class="mfh-kv"><span>Cintura</span><b>−' . esc_html( $o['cintura'][0] . ' a −' . $o['cintura'][1] ) . ' cm</b></div><div class="mfh-kv"><span>A 3 meses</span><b>' . esc_html( Magen_Fit_UI::num( $o['meta3m'] ) ) . ' kg</b></div><div class="mfh-kv"><span>A 6 meses</span><b>' . esc_html( Magen_Fit_UI::num( $o['meta6m'] ) ) . ' kg</b></div></div><p class="hc-muted mfh-small">Metas de trabajo con seguimiento, no promesas.</p></div>';
		return $head . self::two( $ana, $plan_html );
	}

	private static function tab_psicologico( $pt, $plan, $i ) {
		$p    = $pt['profile'];
		$data = $plan ? $plan['data'] : ( self::readiness( $pt )['basic'] ? Magen_Fit_Engine::build( $p ) : array() );
		$tests = array(
			'bes'       => array( 'BES · atracones', 46, 18, '≥ 18 moderado · ≥ 27 grave' ),
			'phq9'      => array( 'PHQ-9 · ánimo', 27, 10, '≥ 10 moderado' ),
			'gad7'      => array( 'GAD-7 · ansiedad', 21, 10, '≥ 10 moderada' ),
			'tfeq_e'    => array( 'TFEQ · comer emocional', 100, 50, '≥ 50 alto' ),
			'tfeq_d'    => array( 'TFEQ · descontrol', 100, 50, '≥ 50 alto' ),
			'tfeq_r'    => array( 'TFEQ · restricción', 100, 60, '≥ 60 alta' ),
			'psqi'      => array( 'PSQI · sueño', 21, 6, '> 5 mala calidad' ),
			'stopbang'  => array( 'STOP-BANG · apnea', 8, 3, '≥ 3 riesgo' ),
		);
		$rows = '';
		foreach ( $tests as $k => $x ) {
			if ( ! isset( $p[ $k ] ) || '' === $p[ $k ] ) {
				continue;
			}
			$v     = (float) $p[ $k ];
			$rows .= '<div class="mfh-meter' . ( $v >= $x[2] ? ' is-hi' : '' ) . '"><span>' . esc_html( $x[0] ) . '<small>' . esc_html( $x[3] ) . '</small></span><span class="mfh-bar"><i style="width:' . min( 100, round( $v / $x[1] * 100 ) ) . '%"></i><em style="left:' . round( $x[2] / $x[1] * 100 ) . '%"></em></span><b>' . esc_html( Magen_Fit_UI::num( $v, 0 ) ) . '</b></div>';
		}
		$d   = function ( $k ) use ( $p ) {
			return Magen_Fit_Schema::display( $k, $p[ $k ] ?? '' );
		};
		$fl  = Magen_Fit_Engine::flags( $p );
		$ana = '<div class="hc-card"><div class="hc-card-h"><h2>Cuestionarios</h2>' . ( Magen_Fit_Engine::gentle( $p ) ? '<span class="hc-pill warn">Modo suave</span>' : '' ) . '</div>' . ( $rows ? $rows : '<div class="hc-empty-row">Carga los cuestionarios en el Informe FIT.</div>' )
			. ( $fl['riesgo'] ? '<p class="mfh-warn">' . self::icon( 'alert' ) . ' PHQ-9 ítem 9 positivo: valoración psicológica antes de publicar.</p>' : '' ) . '</div>'
			. '<div class="hc-card"><div class="hc-card-h"><h2>Recursos y motivación</h2></div><div class="mfh-kvs"><div class="mfh-kv' . ( $fl['autoestima'] ? ' is-bad' : '' ) . '"><span>Autoestima (Rosenberg)</span><b>' . esc_html( $d( 'rosenberg' ) ) . '</b></div><div class="mfh-kv"><span>Calidad de vida (IWQOL)</span><b>' . esc_html( $d( 'iwqol' ) ) . '</b></div><div class="mfh-kv"><span>Motivación</span><b>' . esc_html( $d( 'motivacion' ) ) . '</b></div><div class="mfh-kv"><span>Etapa de cambio</span><b>' . esc_html( $d( 'etapa' ) ) . '</b></div></div>'
			. ( ! empty( $p['objetivo'] ) ? '<div class="mfh-notebox"><b>Su porqué</b>«' . esc_html( $p['objetivo'] ) . '»</div>' : '' ) . ( ! empty( $p['psico_notas'] ) ? '<div class="mfh-notebox"><b>Entrevista</b>' . esc_html( $p['psico_notas'] ) . '</div>' : '' ) . '</div>'
			. '<div class="hc-card"><div class="hc-card-h"><h2>Interpretación</h2></div>' . self::findings_of( $data, array( 'Mente', 'Sueño' ) ) . '</div>';
		$head = self::factor_head( $pt, $plan, 'Evaluación psicológica', 'psicologica', array( 'mente' ), 'Conducta alimentaria, ánimo, sueño y motivación, y el programa mental del mes.' );
		if ( ! $plan ) {
			return $head . self::two( $ana, self::no_plan( $pt ) );
		}
		$mi = $data['mente'];
		$wk = '';
		foreach ( $mi['semanas'] as $w ) {
			$wk .= '<div class="mfh-mweek"><span>Semana ' . (int) $w['semana'] . '</span><b>' . esc_html( $w['titulo'] ) . '</b><p>' . esc_html( $w['objetivo'] ) . '</p><small><b>Técnica:</b> ' . esc_html( $w['tecnica'] ) . '</small><small><b>Tarea:</b> ' . esc_html( $w['tarea'] ) . '</small></div>';
		}
		$au = array();
		foreach ( $mi['audios'] as $a ) {
			$au[] = '<b>' . esc_html( $a['titulo'] ) . '</b> <span class="hc-muted">' . (int) $a['minutos'] . ' min · ' . esc_html( $a['momento'] ) . '</span>';
		}
		$vi = array();
		$vv = ! empty( $mi['videos'] ) ? $mi['videos'] : Magen_Fit_Mind::videos( (array) $pt['profile'], (array) ( $data['flags'] ?? array() ) );
		$vn = array( 'breath' => 'círculo que respira', 'tunnel' => 'túnel en espiral', 'waves' => 'olas lentas', 'stars' => 'cielo de estrellas', 'mandala' => 'mandala giratoria' );
		foreach ( $vv as $v ) {
			$vi[] = '<b>' . esc_html( $v['titulo'] ) . '</b> <span class="hc-muted">' . esc_html( $vn[ $v['visual'] ] ?? $v['visual'] ) . ' · ondas de ' . (int) $v['hz'] . ' Hz</span><br><small>' . esc_html( $v['por'] ) . '</small>';
		}
		$re = array();
		foreach ( (array) $data['retos'] as $r ) {
			$re[] = '<b>Semana ' . (int) $r['semana'] . ': ' . esc_html( $r['titulo'] ) . '</b> <span class="hc-muted">' . esc_html( $r['texto'] ) . ' · +' . (int) $r['xp'] . ' XP</span>';
		}
		$plan_html = '<div class="hc-card"><div class="hc-card-h"><h2>Programa mental de 4 semanas</h2></div><p class="hc-muted mfh-small">' . esc_html( $mi['enfoque'] ) . '</p>' . $wk . ( $mi['alertas'] ? '<h4 class="mfh-h4">Alertas para el equipo</h4>' . self::li( array_map( 'esc_html', $mi['alertas'] ) ) : '' ) . self::notes_box( $plan, array( 'mente' ) ) . '</div>'
			. '<div class="hc-card"><div class="hc-card-h"><h2>Audios guiados (PNL y relajación)</h2></div>' . self::li( $au ) . '<h4 class="mfh-h4">Diario</h4>' . self::li( array_map( 'esc_html', $mi['diario'] ) ) . '</div>'
			. '<div class="hc-card"><div class="hc-card-h"><h2>Videos guiados hipnóticos (5)</h2></div><p class="hc-muted mfh-small">Hechos con su análisis: motivo, conducta alimentaria, sueño y ánimo. Imágenes lentas sin destellos, voz guiada y sonido relajante con ondas binaurales suaves. Apoyo motivacional, no tratamiento.</p>' . self::li( $vi ) . '</div>'
			. '<div class="hc-card"><div class="hc-card-h"><h2>Retos y afirmaciones</h2></div><h4 class="mfh-h4">Retos semanales</h4>' . self::li( $re ) . '<h4 class="mfh-h4">Afirmaciones</h4>' . self::li( array_map( function ( $x ) { return '«' . esc_html( $x ) . '»'; }, array_slice( $mi['afirmaciones'], 0, 4 ) ) ) . '</div>';
		return $head . self::two( $ana, $plan_html );
	}

	/** Exactly what the patient will have in the profile once the specialists approve and it is published. */
	private static function tab_completo( $pt, $plan, $i ) {
		if ( ! $plan ) {
			return self::no_plan( $pt );
		}
		$pub   = 'publicado' === $plan['status'];
		$signs = count( array_filter( (array) $plan['signs'] ) );
		$bar   = '<div class="hc-card mfh-planbar"><div><h2>Plan completo · mes ' . (int) $plan['month'] . '</h2><p class="hc-muted">' . ( $pub ? 'Esto es lo que el paciente tiene en su perfil desde el ' . esc_html( get_date_from_gmt( (string) $plan['published'], 'd/m/Y' ) ) . '.' : 'Esto es lo que verá el paciente en su perfil cuando los especialistas aprueben (' . $signs . ' de 4) y se publique.' ) . ' En el perfil se suma el dashboard diario: misiones, progreso, audios y logros.</p></div><div class="mfh-planbar-r">'
			. ( $pub ? '<span class="hc-pill ok">' . self::icon( 'check' ) . ' En su perfil</span>' : '<a class="hc-btn hc-btn-sm" href="' . esc_url( self::url( array( 'v' => 'paciente', 'id' => $pt['id'], 'tab' => 'plan' ) ) ) . '">Ir a la aprobación</a>' )
			. '<a class="hc-btn hc-btn-sm hc-btn-ghost" target="_blank" href="' . esc_url( self::url( array( 'v' => 'imprimir', 'doc' => 'plan_paciente', 'id' => $pt['id'] ) ) ) . '">' . self::icon( 'print' ) . ' Abrir aparte</a></div></div>';
		return $bar . '<div class="hc-card mfh-preview"><iframe src="' . esc_url( self::url( array( 'v' => 'imprimir', 'doc' => 'plan_paciente', 'id' => $pt['id'], 'embed' => 1 ) ) ) . '" title="Plan completo del paciente" onload="try{var d=this.contentWindow.document,b=d.querySelector(\'.bar\');if(b){b.remove();}this.style.height=(d.documentElement.scrollHeight+20)+\'px\';}catch(e){}"></iframe></div>';
	}

	/* ---------- studies (source reports of each patient) ---------- */

	public static function file_types() {
		return array(
			'laboratorio' => array( 'Laboratorio', 'Sangre y orina: glucosa, HbA1c, insulina, lípidos, hígado, riñón, tiroides, vitaminas, inflamación.', 'laboratorio' ),
			'genetica'    => array( 'Genética', 'Panel de obesidad monogénica (MC4R, LEPR, POMC, PCSK1, BBS…).', 'genetica' ),
			'fisica'      => array( 'Evaluación física', 'Antropometría, bioimpedancia, marcha de 6 minutos, fuerza y movilidad.', 'antropometria' ),
			'psicologica' => array( 'Evaluación psicológica', 'BES, PHQ-9, GAD-7, TFEQ-R18, PSQI, Rosenberg, STOP-BANG, IWQOL-Lite.', 'psicologia' ),
			'otro'        => array( 'Otro estudio', 'Ecografía, polisomnografía, informes previos…', '' ),
		);
	}

	private static function file_dir() {
		$up  = wp_upload_dir();
		$key = get_option( 'magen_fit_hub_files_key' );
		if ( ! $key ) {
			$key = strtolower( wp_generate_password( 20, false, false ) );
			update_option( 'magen_fit_hub_files_key', $key );
		}
		$dir = trailingslashit( $up['basedir'] ) . 'magen-fit-hub-' . $key;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
			file_put_contents( $dir . '/index.php', "<?php // Silence.\n" ); // phpcs:ignore
			file_put_contents( $dir . '/web.config', '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' ); // phpcs:ignore
		}
		return $dir;
	}

	private static function file_path( $f ) {
		if ( ! empty( $f['demo'] ) ) {
			$n = sanitize_key( $f['demo'] );
			return MAGEN_FIT_HUB_DIR . 'assets/demo/' . $n . '.pdf';
		}
		return self::file_dir() . '/' . preg_replace( '/[^a-z0-9]/', '', (string) $f['store'] ) . '.bin';
	}

	private static function tab_estudios( $pt, $plan, $i ) {
		$types = self::file_types();
		$have  = array();
		$cards = '';
		foreach ( (array) $pt['files'] as $k => $f ) {
			$t       = $types[ $f['type'] ] ?? $types['otro'];
			$have[]  = $f['type'];
			$url     = self::url( array( 'v' => 'archivo', 'id' => $pt['id'], 'f' => $k ) );
			$loaded  = $t[2] && self::sec_count( $t[2], $pt['profile'] ) !== '0 de ' . count( Magen_Fit_Schema::of( $t[2] ) );
			$cards  .= '<div class="hc-card mfh-study"><div class="mfh-study-h"><span class="mfh-study-ico">' . self::icon( 'file' ) . '</span><div><b>' . esc_html( $t[0] ) . '</b><small>' . esc_html( $f['name'] ) . '</small></div>' . ( $loaded ? '<span class="hc-pill ok">' . self::icon( 'check' ) . ' En el Informe FIT</span>' : '<span class="hc-pill warn">Por cargar</span>' ) . '</div>'
				. '<p class="hc-muted mfh-small">' . esc_html( ( $f['date'] ? Magen_Fit_UI::date( $f['date'] ) . ' · ' : '' ) . ( $f['note'] ?? '' ) ) . '</p>'
				. ( ! empty( $f['demo'] ) && is_readable( MAGEN_FIT_HUB_DIR . 'assets/demo/' . sanitize_key( $f['demo'] ) . '.jpg' ) ? '<a href="' . esc_url( $url ) . '" target="_blank" class="mfh-study-thumb"><img src="' . esc_url( MAGEN_FIT_HUB_URL . 'assets/demo/' . sanitize_key( $f['demo'] ) . '.jpg' ) . '" alt="' . esc_attr( $t[0] ) . '" loading="lazy"></a>' : ( 'application/pdf' === ( $f['mime'] ?? '' ) ? '<iframe class="mfh-study-pdf" src="' . esc_url( $url ) . '#view=FitH&toolbar=0" title="' . esc_attr( $t[0] ) . '" loading="lazy"></iframe>' : '<img class="mfh-study-img" src="' . esc_url( $url ) . '" alt="">' ) )
				. '<div class="mfh-part-a">' . ( 'application/pdf' === ( $f['mime'] ?? '' ) ? '<button type="button" class="hc-btn hc-btn-sm mfh-read" data-url="' . esc_url( $url ) . '" data-type="' . esc_attr( $f['type'] ) . '" data-id="' . (int) $pt['id'] . '" data-file="' . esc_attr( $k ) . '"' . ( self::g( 'leer' ) === $k ? ' data-auto="1"' : '' ) . '>' . self::icon( 'search' ) . ' Leer valores</button>' : '' ) . '<a class="hc-btn hc-btn-sm hc-btn-ghost" target="_blank" href="' . esc_url( $url ) . '">Abrir</a>'
				. ( $t[2] ? '<a class="hc-btn hc-btn-sm hc-btn-ghost" href="' . esc_url( self::url( array( 'v' => 'paciente', 'id' => $pt['id'], 'tab' => 'informe' ) ) . '#sec-' . $t[2] ) . '">Pasar al Informe FIT</a>' : '' ) . '</div>'
				. ( empty( $f['demo'] ) ? self::form_open( 'file_delete', array( 'id' => $pt['id'], 'f' => $k ), 'Se borra este estudio del hub. ¿Continuar?' ) . '<button class="hc-link-bad mfh-small" type="submit">Borrar</button></form>' : '' )
				. '</div>';
		}
		$miss  = array();
		$nogen = self::no_genetics( $pt['profile'] );
		foreach ( $nogen ? array( 'laboratorio', 'fisica', 'psicologica' ) : array( 'laboratorio', 'genetica', 'fisica', 'psicologica' ) as $k ) {
			if ( ! in_array( $k, $have, true ) ) {
				$miss[] = $types[ $k ][0];
			}
		}
		$opts = '';
		foreach ( $types as $k => $t ) {
			$opts .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $t[0] ) . '</option>';
		}
		$ord = '';
		foreach ( array( 'orden_lab_envio' => 'Orden de laboratorio', 'orden_gen_envio' => 'Orden genética', 'orden_lab' => 'Laboratorio explicada', 'orden_gen' => 'Genética explicada' ) as $dk => $dl ) {
			if ( $nogen && false !== strpos( $dk, 'gen' ) ) {
				continue;
			}
			$ord .= '<a class="hc-btn hc-btn-sm hc-btn-ghost" target="_blank" href="' . esc_url( self::url( array( 'v' => 'imprimir', 'doc' => $dk, 'id' => $pt['id'] ) ) ) . '">' . self::icon( 'file' ) . ' ' . esc_html( $dl ) . '</a>';
		}
		$gen  = '<div class="hc-card mfh-nogen' . ( $nogen ? ' is-off' : '' ) . '"><div><b>' . self::icon( 'dna' ) . ' Estudio genético: ' . ( $nogen ? 'sin estudio' : 'incluido' ) . '</b><p class="hc-muted mfh-small">' . ( $nogen
			? 'El analizador arma el plan con el laboratorio y las evaluaciones física y psicológica. Si más adelante llega un panel genético, se vuelve a incluir y se regenera el plan.'
			: 'Es opcional. Si el paciente no tiene panel genético (por ejemplo, obesidad de inicio adulto sin hiperfagia ni rasgos de síndrome), el análisis se hace igual sin él.' ) . '</p></div>'
			. self::form_open( 'nogen', array( 'id' => $pt['id'], 'nogen' => $nogen ? '0' : '1' ) ) . '<button class="hc-btn hc-btn-sm' . ( $nogen ? '' : ' hc-btn-ghost' ) . '" type="submit">' . ( $nogen ? 'Incluir estudio genético' : 'Analizar sin estudio genético' ) . '</button></form></div>';
		$up  = $gen . '<div class="hc-card mfh-orders"><div><b>Órdenes para el paciente</b><p class="hc-muted mfh-small">' . ( $nogen ? 'La primera es la que se envía al laboratorio; la «explicada» lleva para qué sirve cada prueba.' : 'Las dos primeras son las que se envían al laboratorio; las «explicadas» llevan para qué sirve cada prueba.' ) . ' Salen con sus datos y el médico las firma.</p></div><div class="mfh-orders-b">' . $ord . '</div></div>';
		$up .= '<div class="hc-card"><div class="hc-card-h"><h2>Subir un estudio</h2>' . ( $miss ? '<span class="hc-pill warn">Faltan: ' . esc_html( implode( ', ', $miss ) ) . '</span>' : '<span class="hc-pill ok">Evaluación completa</span>' ) . '</div>';
		$up .= '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mfh_upload">' . wp_nonce_field( 'mfh_upload', '_wpnonce', true, false ) . '<input type="hidden" name="_back" value="' . esc_attr( self::here() ) . '"><input type="hidden" name="id" value="' . (int) $pt['id'] . '">';
		$up .= '<div class="mfh-form mfh-form-4"><label>Tipo<select name="type">' . $opts . '</select></label><label>Fecha del estudio<input type="date" name="date" value="' . esc_attr( gmdate( 'Y-m-d' ) ) . '"></label><label>Nota<input name="note" placeholder="Laboratorio, médico…"></label><label>Archivo (PDF o imagen, 15 MB)<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp" required></label></div><p><button class="hc-btn" type="submit">Subir estudio</button></p></form>';
		$up .= '<p class="hc-muted mfh-small">Los archivos quedan en una carpeta privada del sitio; solo el equipo los abre desde aquí y cada apertura queda en la auditoría.</p></div>';
		return $up . ( $cards ? '<section class="mfh-studies">' . $cards . '</section>' : '<div class="hc-card"><div class="hc-empty-row">Todavía no hay estudios. Sube el laboratorio, la genética, la evaluación física y la psicológica.</div></div>' );
	}

	private static function serve_file() {
		$pt = Magen_Fit_Hub_DB::patient( (int) self::g( 'id' ) );
		$k  = self::g( 'f' );
		$f  = $pt ? ( $pt['files'][ $k ] ?? null ) : null;
		$path = $f ? self::file_path( $f ) : '';
		if ( ! $f || ! is_readable( $path ) ) {
			status_header( 404 );
			wp_die( 'Estudio no encontrado.' );
		}
		Magen_Fit_Hub_DB::audit( 'file_view', $pt['id'], $f['name'] );
		header( 'Content-Type: ' . ( in_array( $f['mime'], array( 'application/pdf', 'image/jpeg', 'image/png', 'image/webp' ), true ) ? $f['mime'] : 'application/octet-stream' ) );
		header( 'Content-Disposition: inline; filename="' . rawurlencode( $f['name'] ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: private, no-store' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore
	}

	public static function do_upload() {
		self::guard( 'upload' );
		$pt   = self::post_patient();
		$type = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) ); // phpcs:ignore
		$type = isset( self::file_types()[ $type ] ) ? $type : 'otro';
		$file = $_FILES['file'] ?? null; // phpcs:ignore
		if ( ! $file || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			self::back( 'No llegó el archivo. Revisa el tamaño máximo del hosting.', false );
		}
		if ( $file['size'] > 15 * MB_IN_BYTES ) {
			self::back( 'El archivo pasa de 15 MB.', false );
		}
		$head = (string) file_get_contents( $file['tmp_name'], false, null, 0, 12 ); // phpcs:ignore
		$mime = 0 === strpos( $head, '%PDF' ) ? 'application/pdf' : ( 0 === strpos( $head, "\xFF\xD8\xFF" ) ? 'image/jpeg' : ( 0 === strpos( $head, "\x89PNG" ) ? 'image/png' : ( 'RIFF' === substr( $head, 0, 4 ) && 'WEBP' === substr( $head, 8, 4 ) ? 'image/webp' : '' ) ) );
		if ( ! $mime ) {
			self::back( 'Solo PDF o imagen (JPG, PNG, WebP).', false );
		}
		$store = strtolower( wp_generate_password( 32, false, false ) );
		if ( ! move_uploaded_file( $file['tmp_name'], self::file_dir() . '/' . $store . '.bin' ) ) {
			self::back( 'No se pudo guardar el archivo.', false );
		}
		$files   = (array) $pt['files'];
		$k       = 'f' . substr( $store, 0, 10 );
		$date    = sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) ); // phpcs:ignore
		$files[ $k ] = array(
			'type'  => $type,
			'name'  => sanitize_file_name( wp_unslash( $file['name'] ) ),
			'mime'  => $mime,
			'store' => $store,
			'date'  => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '',
			'note'  => sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) ), // phpcs:ignore
			'by'    => get_current_user_id(),
			'at'    => time(),
		);
		Magen_Fit_Hub_DB::save_patient( array( 'files' => $files ), $pt['id'] );
		Magen_Fit_Hub_DB::audit( 'upload', $pt['id'], self::file_types()[ $type ][0] . ' · ' . $files[ $k ]['name'] );
		if ( 'application/pdf' === $mime ) {
			$back = isset( $_POST['_back'] ) ? esc_url_raw( wp_unslash( $_POST['_back'] ) ) : self::url( array( 'v' => 'paciente', 'id' => $pt['id'], 'tab' => 'estudios' ) ); // phpcs:ignore
			self::back( 'Estudio subido. El lector está buscando sus valores para el Informe FIT.', true, add_query_arg( 'leer', $k, $back ) );
		}
		self::back( 'Estudio subido. Las imágenes no se leen solas: pasa sus valores al Informe FIT.' );
	}

	/** Marks the analysis as done without (or again with) a genetic study, and refreshes an unsigned draft plan. */
	public static function do_nogen() {
		self::guard( 'nogen' );
		$pt  = self::post_patient();
		$p   = (array) $pt['profile'];
		$off = '1' === sanitize_key( wp_unslash( $_POST['nogen'] ?? '' ) ); // phpcs:ignore
		if ( $off ) {
			if ( 'no' !== ( $p['gen_panel'] ?? '' ) ) {
				// Keep what was loaded, so switching back restores it.
				update_option( 'mfh_gen_prev_' . (int) $pt['id'], array( $p['gen_panel'] ?? '', $p['gen_resultado'] ?? '' ), false );
			}
			$p['gen_panel']     = 'no';
			$p['gen_resultado'] = 'na';
		} else {
			$prev               = (array) get_option( 'mfh_gen_prev_' . (int) $pt['id'], array( '', '' ) );
			$p['gen_panel']     = (string) ( $prev[0] ?? '' );
			$p['gen_resultado'] = (string) ( $prev[1] ?? '' );
			delete_option( 'mfh_gen_prev_' . (int) $pt['id'] );
		}
		Magen_Fit_Hub_DB::save_patient( array( 'profile' => $p ), $pt['id'] );
		$plan = Magen_Fit_Hub_DB::current_plan( $pt['id'] );
		if ( $plan && 'publicado' !== $plan['status'] && ! array_filter( (array) $plan['signs'] ) ) {
			Magen_Fit_Hub_DB::save_plan( array( 'data' => Magen_Fit_Engine::build( $p, $plan['start'] ) ), $plan['id'] );
		}
		Magen_Fit_Hub_DB::audit( 'nogen', $pt['id'], $off ? 'Sin estudio genético' : 'Con estudio genético' );
		self::back( $off ? 'Listo: el análisis se hace sin estudio genético.' : 'El estudio genético vuelve a pedirse para el análisis.' );
	}

	public static function do_file_delete() {
		self::guard( 'file_delete' );
		$pt    = self::post_patient();
		$files = (array) $pt['files'];
		$k     = sanitize_key( wp_unslash( $_POST['f'] ?? '' ) ); // phpcs:ignore
		if ( isset( $files[ $k ] ) && empty( $files[ $k ]['demo'] ) ) {
			wp_delete_file( self::file_path( $files[ $k ] ) );
			Magen_Fit_Hub_DB::audit( 'file_delete', $pt['id'], $files[ $k ]['name'] );
			unset( $files[ $k ] );
			Magen_Fit_Hub_DB::save_patient( array( 'files' => $files ), $pt['id'] );
		}
		self::back( 'Estudio borrado.' );
	}

	private static function tab_informe( $pt, $plan, $i ) {
		$p    = $pt['profile'];
		$html = self::form_open( 'informe', array( 'id' => $pt['id'] ) );
		$html .= '<div class="mfh-informe-bar"><span>' . self::filled( $p ) . ' % cargado. Cada dato explica por qué se pide (pasa el ratón o mira la nota).</span><a class="hc-btn hc-btn-ghost hc-btn-sm" target="_blank" href="' . esc_url( self::url( array( 'v' => 'imprimir', 'doc' => 'informe', 'id' => $pt['id'] ) ) ) . '">' . self::icon( 'print' ) . ' Informe FIT en PDF</a><button class="hc-btn hc-btn-sm" type="submit">Guardar Informe FIT</button></div>';
		foreach ( Magen_Fit_Schema::sections() as $sk => $s ) {
			$html .= '<details id="sec-' . esc_attr( $sk ) . '" class="hc-card mfh-sec"' . ( in_array( $sk, array( 'paciente', 'antropometria', 'laboratorio' ), true ) ? ' open' : '' ) . '><summary><h2>' . esc_html( $s[0] ) . '</h2><span class="hc-muted">' . esc_html( self::sec_count( $sk, $p ) ) . '</span></summary><div class="mfh-fields">';
			foreach ( Magen_Fit_Schema::of( $sk ) as $k => $f ) {
				$v     = $p[ $k ] ?? '';
				$wide  = 'textarea' === $f[2] ? ' mfh-wide' : '';
				$unit  = ( 'number' === $f[2] && is_string( $f[3] ) && '' !== $f[3] ) ? '<em>' . esc_html( $f[3] ) . '</em>' : '';
				$html .= '<label class="mfh-field' . $wide . '" title="' . esc_attr( $f[4] ) . '"><span>' . esc_html( $f[1] ) . $unit . '</span>';
				if ( 'select' === $f[2] || 'bool' === $f[2] ) {
					$html .= '<select name="p[' . esc_attr( $k ) . ']"><option value="">—</option>';
					foreach ( (array) $f[3] as $ov => $ol ) {
						$html .= '<option value="' . esc_attr( $ov ) . '"' . selected( (string) $v, (string) $ov, false ) . '>' . esc_html( $ol ) . '</option>';
					}
					$html .= '</select>';
				} elseif ( 'textarea' === $f[2] ) {
					$html .= '<textarea name="p[' . esc_attr( $k ) . ']" rows="3">' . esc_textarea( (string) $v ) . '</textarea>';
				} else {
					$type  = 'number' === $f[2] ? 'text" inputmode="decimal' : ( 'date' === $f[2] ? 'date' : 'text' );
					$html .= '<input type="' . $type . '" name="p[' . esc_attr( $k ) . ']" value="' . esc_attr( (string) $v ) . '">';
				}
				$html .= '<small>' . esc_html( $f[4] ) . ( $f[5] ? ' <b>Ref.: ' . esc_html( $f[5] ) . '</b>' : '' ) . '</small></label>';
			}
			$html .= '</div></details>';
		}
		$html .= '<div class="mfh-informe-bar is-bottom"><label class="mfh-check"><input type="checkbox" name="regen" value="1"' . ( $plan && 'publicado' !== $plan['status'] ? ' checked' : '' ) . '> Actualizar también el plan en borrador con estos datos (borra sus firmas)</label><button class="hc-btn" type="submit">Guardar Informe FIT</button></div></form>';
		return $html;
	}

	private static function sec_count( $sk, $p ) {
		$t = 0;
		$n = 0;
		foreach ( Magen_Fit_Schema::of( $sk ) as $k => $f ) {
			$t++;
			if ( isset( $p[ $k ] ) && '' !== $p[ $k ] ) {
				$n++;
			}
		}
		return $n . ' de ' . $t;
	}

	private static function tab_plan( $pt, $plan, $i ) {
		$id = $pt['id'];
		if ( ! $plan ) {
			$r    = self::readiness( $pt );
			$warn = '';
			if ( $r['files'] ) {
				$warn .= '<li>Estudios por subir: ' . esc_html( implode( ', ', $r['files'] ) ) . '.</li>';
			}
			if ( $r['data'] ) {
				$warn .= '<li>Datos por cargar en el Informe FIT: ' . esc_html( implode( ', ', $r['data'] ) ) . '.</li>';
			}
			return '<div class="hc-card"><div class="hc-empty"><h2>El analizador arma el plan del mes</h2><p>Con los estudios cargados uno por uno en el Informe FIT, el analizador aplica la metodología MAGEN Fit y propone medicina, nutrición, rutina física y programa mental. Después cada especialista lo revisa y lo aprueba, y el plan aparece en el perfil del paciente.</p>'
				. ( $warn ? '<ul class="mfh-missing">' . $warn . '</ul>' : '<p class="mfh-ok">' . self::icon( 'check' ) . ' Están los cuatro estudios y los datos clave.</p>' )
				. self::form_open( 'plan_new', array( 'id' => $id ) ) . '<p><label>Inicio del plan <input type="date" name="start" value="' . esc_attr( $pt['profile']['inicio_plan'] ?? gmdate( 'Y-m-d' ) ) . '"></label> <button class="hc-btn" type="submit"' . ( $r['basic'] ? '' : ' disabled title="Faltan sexo, fecha de nacimiento, talla o peso"' ) . '>' . self::icon( 'plus' ) . ' Generar plan del mes 1</button></p></form>'
				. ( $warn && $r['basic'] ? '<p class="hc-muted mfh-small">Puedes generarlo ya: el analizador usa lo que haya y marca lo que falta; lo ideal es tener todo.</p>' : '' ) . '</div></div>';
		}
		$d      = $plan['data'];
		$signs  = (array) $plan['signs'];
		$all    = count( array_filter( $signs ) ) === count( Magen_Fit_Core::sections() );
		$pub    = 'publicado' === $plan['status'];
		$n      = $d['nutricion'];
		$e      = $d['ejercicio'];
		$o      = $d['objetivos'];
		$bar    = '<div class="hc-card mfh-planbar"><div><h2>Plan del mes ' . (int) $plan['month'] . '</h2><p class="hc-muted">' . esc_html( Magen_Fit_UI::date( $d['start'], true ) . ' → ' . Magen_Fit_UI::date( $d['end'], true ) ) . ' · ' . ( $pub ? 'Publicado el ' . esc_html( get_date_from_gmt( (string) $plan['published'], 'd/m/Y H:i' ) ) : count( array_filter( $signs ) ) . ' de 4 firmas' ) . ( ! empty( $d['suave'] ) ? ' · <b>modo suave</b> (atracón o TCA)' : '' ) . '</p></div><div class="mfh-planbar-r">';
		$bar   .= '<a class="hc-btn hc-btn-ghost hc-btn-sm" target="_blank" href="' . esc_url( self::url( array( 'v' => 'imprimir', 'doc' => 'plan', 'id' => $id ) ) ) . '">' . self::icon( 'print' ) . ' PDF del equipo</a>';
		$bar   .= '<a class="hc-btn hc-btn-ghost hc-btn-sm" target="_blank" href="' . esc_url( self::url( array( 'v' => 'imprimir', 'doc' => 'plan_paciente', 'id' => $id ) ) ) . '">' . self::icon( 'print' ) . ' PDF del paciente</a>';
		if ( ! $pub ) {
			$bar .= self::form_open( 'plan_regen', array( 'id' => $id, 'plan' => $plan['id'] ), 'Se vuelve a calcular el plan con el Informe FIT actual y se borran las firmas. Las notas se conservan. ¿Continuar?' ) . '<button class="hc-btn hc-btn-ghost hc-btn-sm" type="submit">Recalcular</button></form>';
			$bar .= self::form_open( 'publish', array( 'id' => $id, 'plan' => $plan['id'] ), 'Los cuatro especialistas aprobaron. El plan aparecerá en el perfil del paciente. ¿Publicar?' ) . '<button class="hc-btn hc-btn-ok hc-btn-sm" type="submit"' . ( $all ? '' : ' disabled title="Faltan firmas"' ) . '>' . self::icon( 'send' ) . ' Publicar en su perfil</button></form>';
		} else {
			$bar .= self::form_open( 'plan_new', array( 'id' => $id ) ) . '<button class="hc-btn hc-btn-sm" type="submit">' . self::icon( 'plus' ) . ' Preparar mes ' . ( (int) $plan['month'] + 1 ) . '</button></form>';
		}
		$bar .= '</div></div>';
		$kp   = '<section class="hc-kpis mfh-kpis">';
		$kp  .= self::kpi( 'Calorías al día', esc_html( number_format_i18n( $n['kcal'] ) ), 'flame', 'teal', '', 'Gasto ' . number_format_i18n( $n['gasto'] ) . ' · déficit ' . $n['deficit'] );
		$kp  .= self::kpi( 'Proteína', (int) $n['proteina_g'] . ' g', 'heart', 'green', '', 'Grasa ' . (int) $n['grasa_g'] . ' g · carbohidratos ' . (int) $n['carbo_g'] . ' g' );
		$kp  .= self::kpi( 'Meta del mes', esc_html( Magen_Fit_UI::num( $o['peso'][0] ) . '–' . Magen_Fit_UI::num( $o['peso'][1] ) ) . ' kg', 'scale', 'blue', '', 'Zona ' . Magen_Fit_UI::num( $o['peso'][2] ) . '–' . Magen_Fit_UI::num( $o['peso'][3] ) . ' kg' );
		$kp  .= self::kpi( 'Pasos al día', esc_html( number_format_i18n( $o['pasos'] ) ), 'clock', 'navy', '', 'Zona FC ' . $e['zona'][0] . '–' . $e['zona'][1] . ' lpm' );
		$kp  .= '</section>';
		$secs = '';
		foreach ( Magen_Fit_Core::sections() as $k => $s ) {
			$sig   = $signs[ $k ] ?? null;
			$can   = current_user_can( $s[2] );
			$secs .= '<div class="hc-card mfh-part' . ( $sig ? ' is-signed' : '' ) . '"><div class="hc-card-h"><h2>' . esc_html( $s[0] ) . '</h2>' . ( $sig ? '<span class="hc-pill ok">' . self::icon( 'check' ) . ' ' . esc_html( $sig['name'] ) . '</span>' : '<span class="hc-pill warn">Firma: ' . esc_html( $s[1] ) . '</span>' ) . '</div>';
			$secs .= '<div class="mfh-sum">' . self::summary( $k, $d ) . '</div>';
			$secs .= self::form_open( 'notes', array( 'id' => $id, 'plan' => $plan['id'], 'sec' => $k ) ) . '<label class="mfh-note"><span>Indicaciones y ajustes de ' . esc_html( mb_strtolower( $s[1] ) ) . ' (salen en el PDF y en el perfil)</span><textarea name="note" rows="4"' . ( $pub || ! $can ? ' readonly' : '' ) . '>' . esc_textarea( (string) ( $plan['notes'][ $k ] ?? '' ) ) . '</textarea></label>';
			if ( ! $pub && $can ) {
				$secs .= '<div class="mfh-part-a"><button class="hc-btn hc-btn-ghost hc-btn-sm" type="submit">Guardar nota' . ( $sig ? ' (quita la firma)' : '' ) . '</button></div>';
			}
			$secs .= '</form>';
			if ( ! $pub && $can ) {
				$secs .= '<div class="mfh-part-a">' . ( $sig
					? self::form_open( 'unsign', array( 'id' => $id, 'plan' => $plan['id'], 'sec' => $k ) ) . '<button class="hc-btn hc-btn-ghost hc-btn-sm" type="submit">Retirar firma</button></form>'
					: self::form_open( 'sign', array( 'id' => $id, 'plan' => $plan['id'], 'sec' => $k ), 'Firmas la parte de ' . $s[0] . ' como ' . wp_get_current_user()->display_name . '. ¿Confirmas que la revisaste?' ) . '<button class="hc-btn hc-btn-ok hc-btn-sm" type="submit">' . self::icon( 'pen' ) . ' Aprobar y firmar</button></form>' ) . '</div>';
			} elseif ( ! $pub ) {
				$secs .= '<p class="hc-muted mfh-small">Solo ' . esc_html( mb_strtolower( $s[1] ) ) . ' edita y firma esta parte.</p>';
			}
			$secs .= '</div>';
		}
		return $bar . $kp . '<section class="hc-grid2">' . $secs . '</section>';
	}

	/** Short reading of each plan part for the reviewer. */
	private static function summary( $k, $d ) {
		$li = function ( $items ) {
			$o = '';
			foreach ( (array) $items as $x ) {
				$o .= '<li>' . $x . '</li>';
			}
			return '<ul>' . $o . '</ul>';
		};
		if ( 'medicina' === $k ) {
			$m = $d['medicina'];
			$o = array();
			if ( ! empty( $m['genetica']['titulo'] ) ) {
				$o[] = '<b>' . esc_html( $m['genetica']['titulo'] ) . '</b>';
			}
			foreach ( array_slice( (array) $m['opciones'], 0, 5 ) as $x ) {
				$o[] = '<span class="hc-pill ' . ( 'Preferente' === $x['nivel'] ? 'ok' : 'mute' ) . '">' . esc_html( $x['nivel'] ) . '</span> ' . esc_html( $x['farmaco'] );
			}
			foreach ( (array) $m['contra'] as $c ) {
				$o[] = '<span class="mfh-red">' . esc_html( $c ) . '</span>';
			}
			return $li( $o ) . '<p class="hc-muted mfh-small">Referencia para el médico tratante, que decide el uso y la dosis.</p>';
		}
		if ( 'nutricion' === $k ) {
			$n = $d['nutricion'];
			return $li( array( '<b>' . esc_html( $n['patron'] ) . '</b>', esc_html( number_format_i18n( $n['kcal'] ) . ' kcal · fibra ' . $n['fibra_g'] . ' g · agua ' . number_format_i18n( $n['agua_ml'] / 1000, 1 ) . ' L' ), esc_html( $n['reglas'][0] ?? '' ), 'Menú de 7 días con 5 comidas y cambios equivalentes.' ) );
		}
		if ( 'ejercicio' === $k ) {
			$e = $d['ejercicio'];
			$o = array( '<b>Nivel ' . esc_html( $e['nivel'] ) . ( $e['bajo_impacto'] ? ', bajo impacto' : '' ) . '</b> · aeróbico: ' . esc_html( $e['aerobico'] ) );
			foreach ( $e['semanas'] as $w ) {
				$o[] = 'Semana ' . (int) $w['semana'] . ': ' . esc_html( $w['enfoque'] ) . ' (' . number_format_i18n( $w['pasos'] ) . ' pasos)';
			}
			return $li( $o );
		}
		$mi = $d['mente'];
		$o  = array();
		foreach ( $mi['semanas'] as $w ) {
			$o[] = 'Semana ' . (int) $w['semana'] . ': <b>' . esc_html( $w['titulo'] ) . '</b>';
		}
		foreach ( (array) $mi['alertas'] as $a ) {
			$o[] = '<span class="mfh-red">' . esc_html( $a ) . '</span>';
		}
		return $li( $o ) . '<p class="hc-muted mfh-small">' . count( (array) $mi['audios'] ) . ' audios guiados. Apoyo motivacional, no sustituye la terapia.</p>';
	}

	private static function tab_seguimiento( $pt, $plan, $i ) {
		$rows  = Magen_Fit_Hub_DB::checkins( $pt['id'] );
		$vis   = '';
		foreach ( array_reverse( (array) $pt['visits'] ) as $v ) {
			$vis .= '<tr><td>' . esc_html( Magen_Fit_UI::date( $v['date'] ) ) . '</td><td>' . esc_html( $v['peso'] ?? '' ) . '</td><td>' . esc_html( $v['cintura'] ?? '' ) . '</td><td>' . esc_html( $v['grasa'] ?? '' ) . '</td><td>' . esc_html( $v['musculo'] ?? '' ) . '</td><td>' . esc_html( ( $v['pas'] ?? '' ) . ( ! empty( $v['pad'] ) ? '/' . $v['pad'] : '' ) ) . '</td><td>' . esc_html( $v['nota'] ?? '' ) . '</td></tr>';
		}
		$out  = '<section class="hc-grid2"><div class="hc-card"><div class="hc-card-h"><h2>Control en consulta</h2></div>' . self::form_open( 'followup', array( 'id' => $pt['id'] ) );
		$out .= '<div class="mfh-form mfh-form-4"><label>Fecha<input type="date" name="v[date]" value="' . esc_attr( gmdate( 'Y-m-d' ) ) . '"></label><label>Peso (kg)<input name="v[peso]" inputmode="decimal"></label><label>Cintura (cm)<input name="v[cintura]" inputmode="decimal"></label><label>Grasa (%)<input name="v[grasa]" inputmode="decimal"></label><label>Músculo (%)<input name="v[musculo]" inputmode="decimal"></label><label>PAS<input name="v[pas]" inputmode="numeric"></label><label>PAD<input name="v[pad]" inputmode="numeric"></label><label>Nota<input name="v[nota]"></label></div>';
		$out .= '<div class="mfh-form"><label>Próxima cita<input type="date" name="next_appt" value="' . esc_attr( $pt['next_appt'] ) . '"></label><label class="mfh-wide">Mensaje del equipo en el perfil del paciente<textarea name="message" rows="3">' . esc_textarea( (string) $pt['message'] ) . '</textarea></label><button class="hc-btn" type="submit">Guardar y enviar al perfil</button></div></form></div>';
		$out .= '<div class="hc-card"><div class="hc-card-h"><h2>Controles anteriores</h2></div><div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Fecha</th><th>Peso</th><th>Cintura</th><th>Grasa</th><th>Músculo</th><th>PA</th><th>Nota</th></tr></thead><tbody>' . ( $vis ? $vis : '<tr><td colspan="7" class="hc-empty-row">Sin controles todavía.</td></tr>' ) . '</tbody></table></div></div></section>';
		$tr   = '';
		$moods = array( '', '😣', '😕', '😐', '🙂', '😄' );
		foreach ( array_slice( array_reverse( $rows ), 0, 28 ) as $r ) {
			$tr .= '<tr><td>' . esc_html( Magen_Fit_UI::date( $r['day'] ) ) . '</td><td>' . ( $r['weight'] ? esc_html( number_format_i18n( (float) $r['weight'], 1 ) ) : '—' ) . '</td><td>' . (int) $r['water'] . '</td><td>' . esc_html( number_format_i18n( (int) $r['steps'] ) ) . '</td><td>' . (int) $r['meals'] . '/5</td><td>' . ( $r['workout'] ? '✓' : '—' ) . '</td><td>' . ( $r['audio'] ? '✓' : '—' ) . '</td><td>' . esc_html( $moods[ (int) $r['mood'] ] ?? '' ) . '</td><td>' . esc_html( $r['sleep'] ? Magen_Fit_UI::num( $r['sleep'] ) . ' h' : '—' ) . '</td><td>' . esc_html( $r['note'] ?? '' ) . '</td></tr>';
		}
		$out .= '<div class="hc-card hc-card-flush"><div class="hc-card-h mfh-pad"><h2>Registros diarios del paciente</h2><span class="hc-muted">' . count( $rows ) . ' días</span></div><div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Día</th><th>Peso</th><th>Vasos</th><th>Pasos</th><th>Comidas</th><th>Rutina</th><th>Audio</th><th>Ánimo</th><th>Sueño</th><th>Nota</th></tr></thead><tbody>' . ( $tr ? $tr : '<tr><td colspan="10" class="hc-empty-row">El paciente todavía no registró días.</td></tr>' ) . '</tbody></table></div></div>';
		return $out;
	}

	private static function tab_historial( $pt, $plan, $i ) {
		$tr = '';
		foreach ( Magen_Fit_Hub_DB::plans( $pt['id'] ) as $p ) {
			$tr .= '<tr><td>Mes ' . (int) $p['month'] . '</td><td>' . esc_html( Magen_Fit_UI::date( $p['start'] ) ) . '</td><td>' . self::plan_pill( $p ) . '</td><td>' . count( array_filter( (array) $p['signs'] ) ) . ' de 4</td><td><a target="_blank" href="' . esc_url( self::url( array( 'v' => 'imprimir', 'doc' => 'plan', 'id' => $pt['id'], 'plan' => $p['id'] ) ) ) . '">PDF</a></td></tr>';
		}
		$feed = '';
		foreach ( Magen_Fit_Hub_DB::audit_rows( $pt['id'] ) as $a ) {
			$u     = $a['user_id'] ? get_userdata( $a['user_id'] ) : null;
			$feed .= '<li><span class="hc-dot"></span><div><b>' . esc_html( self::action_label( $a['action'] ) ) . '</b> <span class="hc-muted">' . esc_html( mb_substr( (string) $a['detail'], 0, 120 ) ) . '</span><small>' . esc_html( get_date_from_gmt( $a['at'], 'd/m/Y H:i' ) . ' · ' . ( $u ? $u->display_name : 'sistema' ) ) . '</small></div></li>';
		}
		$st = '';
		foreach ( self::statuses() as $k => $x ) {
			$st .= '<option value="' . esc_attr( $k ) . '"' . selected( $pt['status'], $k, false ) . '>' . esc_html( $x[0] ) . '</option>';
		}
		$adm = '<div class="hc-card"><div class="hc-card-h"><h2>Estado del paciente</h2></div>' . self::form_open( 'status', array( 'id' => $pt['id'] ) ) . '<div class="mfh-form"><label>Estado<select name="status">' . $st . '</select></label><button class="hc-btn" type="submit">Cambiar estado</button></div></form>';
		if ( current_user_can( 'manage_options' ) ) {
			$adm .= self::form_open( 'delete', array( 'id' => $pt['id'] ), 'Se borran del hub el paciente, sus planes y registros. No se puede deshacer. ¿Continuar?' ) . '<p><button class="hc-btn hc-btn-bad hc-btn-sm" type="submit">Borrar del hub</button></p></form>';
		}
		$adm .= '</div>';
		return '<section class="hc-grid2"><div class="hc-card hc-card-flush"><div class="hc-card-h mfh-pad"><h2>Planes</h2></div><div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Plan</th><th>Inicio</th><th>Estado</th><th>Firmas</th><th></th></tr></thead><tbody>' . ( $tr ? $tr : '<tr><td colspan="5" class="hc-empty-row">Sin planes.</td></tr>' ) . '</tbody></table></div></div>' . $adm . '</section><div class="hc-card"><div class="hc-card-h"><h2>Auditoría</h2></div><ul class="hc-feed">' . ( $feed ? $feed : '<li class="hc-muted">Sin actividad.</li>' ) . '</ul></div>';
	}

	private static function action_label( $a ) {
		$m = array(
			'enroll'        => 'Inscripción desde el portal',
			'enroll_update' => 'Datos actualizados desde el portal',
			'patient_new'   => 'Paciente presencial creado',
			'informe'       => 'Informe FIT guardado',
			'plan_new'      => 'Plan generado',
			'plan_regen'    => 'Plan recalculado',
			'notes'         => 'Nota del plan',
			'sign'          => 'Parte firmada',
			'unsign'        => 'Firma retirada',
			'publish'       => 'Plan publicado al paciente',
			'followup'      => 'Control y mensaje',
			'status'        => 'Estado cambiado',
			'demo'          => 'Paciente demo',
			'upload'        => 'Estudio subido',
			'read'          => 'Estudio leído',
			'autofill'      => 'Valores al Informe FIT',
			'nogen'         => 'Estudio genético (opcional)',
			'file_delete'   => 'Estudio borrado',
			'file_view'     => 'Estudio abierto',
		);
		return $m[ $a ] ?? str_replace( '_', ' ', $a );
	}

	private static function view_documentos() {
		$docs = array(
			array( 'metodologia', 'Metodología MAGEN Fit', 'Cómo se evalúa, cómo se arma el plan mensual, quién valida cada parte y en qué guías se basa.' ),
			array( 'informe_blank', 'Informe FIT en blanco', 'Todas las pruebas y datos que se piden, con su para qué: laboratorio, genética, físicas y psicológicas.' ),
			array( 'orden_lab', 'Orden de laboratorio (no genético)', 'Análisis de sangre y orina que pide la metodología, con la preparación del paciente y la firma del médico.' ),
			array( 'orden_gen', 'Orden de estudio genético', 'Panel de obesidad monogénica y sindrómica con CNV, motivo de la solicitud, muestra y consentimiento informado.' ),
			array( 'orden_lab_envio', 'Orden de laboratorio · para enviar', 'Solo los análisis solicitados, sin explicaciones: la que se manda al laboratorio.' ),
			array( 'orden_gen_envio', 'Orden genética · para enviar', 'Solo el estudio y los genes solicitados, sin explicaciones: la que se manda al laboratorio genético.' ),
		);
		$o = '<section class="mfh-docs">';
		foreach ( $docs as $d ) {
			$o .= '<a class="hc-card mfh-doc" target="_blank" href="' . esc_url( self::url( array( 'v' => 'imprimir', 'doc' => $d[0] ) ) ) . '">' . self::icon( 'file' ) . '<b>' . esc_html( $d[1] ) . '</b><span>' . esc_html( $d[2] ) . '</span><em>Abrir e imprimir en PDF</em></a>';
		}
		foreach ( array( 1, 2 ) as $n ) {
			$code = Magen_Fit_Demo_Data::code( $n );
			$demo = Magen_Fit_Hub_DB::patients( '', $code );
			if ( ! $demo ) {
				continue;
			}
			$list = 2 === $n
				? array( array( 'orden_lab_envio', 'Orden de laboratorio demo 2 (para enviar)' ), array( 'informe', 'Informe FIT demo 2 · sin genética' ), array( 'plan', 'Plan mensual demo 2 (equipo)' ), array( 'plan_paciente', 'Plan mensual demo 2 (paciente)' ) )
				: array( array( 'orden_lab_envio', 'Orden de laboratorio demo (para enviar)' ), array( 'orden_gen_envio', 'Orden genética demo (para enviar)' ), array( 'orden_lab', 'Orden de laboratorio demo (explicada)' ), array( 'orden_gen', 'Orden genética demo (explicada)' ), array( 'informe', 'Informe FIT del paciente demo' ), array( 'plan', 'Plan mensual demo (equipo)' ), array( 'plan_paciente', 'Plan mensual demo (paciente)' ) );
			foreach ( $list as $d ) {
				$o .= '<a class="hc-card mfh-doc" target="_blank" href="' . esc_url( self::url( array( 'v' => 'imprimir', 'doc' => $d[0], 'id' => $demo[0]['id'] ) ) ) . '">' . self::icon( 'file' ) . '<b>' . esc_html( $d[1] ) . '</b><span>' . esc_html( $code ) . ' · datos ficticios</span><em>Abrir e imprimir en PDF</em></a>';
			}
		}
		return $o . '</section>';
	}

	private static function view_ajustes() {
		$s   = Magen_Fit_Hub::settings();
		$box = Magen_Fit_Hub_DB::t( 'outbox' );
		global $wpdb;
		$pend = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $box WHERE status = 'pending'" ); // phpcs:ignore
		$fail = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $box WHERE status = 'failed'" ); // phpcs:ignore
		$o    = '<section class="hc-grid2"><div class="hc-card"><div class="hc-card-h"><h2>Conexión con MAGEN Fit</h2></div>' . self::form_open( 'settings' );
		$o   .= '<div class="mfh-form"><label class="mfh-wide">Dirección del sitio con MAGEN Fit (portal)<input type="url" name="s[portal_url]" value="' . esc_attr( $s['portal_url'] ) . '" placeholder="https://magenfold.com"></label>';
		$o   .= '<label class="mfh-wide">Clave compartida (la misma en los dos sitios, mínimo 32 caracteres)<input type="text" name="s[secret]" value="' . esc_attr( $s['secret'] ) . '" autocomplete="off"></label>';
		$o   .= '<label>Dirección del panel<input name="s[slug]" value="' . esc_attr( $s['slug'] ) . '"></label><label>Avisos al equipo (correos)<input name="s[notify_email]" value="' . esc_attr( $s['notify_email'] ) . '"></label>';
		$o   .= '<button class="hc-btn" type="submit">Guardar ajustes</button></div></form>';
		$o   .= '<p class="hc-muted">Mensajes por enviar: ' . $pend . ' · fallidos: ' . $fail . '.</p>' . self::form_open( 'ping' ) . '<button class="hc-btn hc-btn-ghost" type="submit">Probar conexión</button></form></div>';
		$o   .= '<div class="hc-card"><div class="hc-card-h"><h2>Pacientes demo</h2></div><p>Crea o reinicia los dos pacientes ficticios: ' . esc_html( Magen_Fit_Demo_Data::CODE ) . ' (con estudio genético, cuatro estudios) y ' . esc_html( Magen_Fit_Demo_Data::CODE2 ) . ' (sin estudio genético, tres estudios). Cada uno trae su Informe FIT completo, controles, cuatro semanas de registros y el plan del mes 1 firmado y publicado. Sirven para formar al equipo y para mostrar el servicio.</p>' . self::form_open( 'demo', array(), 'Se crean o reinician los pacientes demo. ¿Continuar?' ) . '<button class="hc-btn" type="submit">Crear pacientes demo</button></form>';
		$o   .= '<h3 class="hc-h3">Roles del equipo</h3><ul class="mfh-roles">';
		foreach ( Magen_Fit_Hub::roles() as $k => $r ) {
			$o .= '<li><b>' . esc_html( str_replace( ' (MAGEN Fit)', '', $r[0] ) ) . '</b> <span class="hc-muted">' . esc_html( $r[1] ? 'firma ' . implode( ', ', array_map( function ( $c ) { return str_replace( 'magen_fit_sign_', '', $c ); }, $r[1] ) ) : 'gestiona pacientes, no firma' ) . '</span></li>';
		}
		$o .= '</ul><p class="hc-muted">Se asignan en Usuarios del panel de administración.</p></div></section>';
		return $o;
	}

	/* ---------- print ---------- */

	private static function print_doc() {
		$doc = sanitize_key( self::g( 'doc' ) );
		$pt  = (int) self::g( 'id' ) ? Magen_Fit_Hub_DB::patient( (int) self::g( 'id' ) ) : null;
		$logo = Magen_Fit_Hub::logo();
		if ( 'metodologia' === $doc ) {
			Magen_Fit_Print::doc( 'Metodología MAGEN Fit', Magen_Fit_Print::methodology(), $logo );
			return;
		}
		if ( 'informe_blank' === $doc ) {
			Magen_Fit_Print::doc( 'Informe FIT', Magen_Fit_Print::informe( null ), $logo );
			return;
		}
		if ( in_array( $doc, array( 'orden_lab', 'orden_gen', 'orden_lab_envio', 'orden_gen_envio' ), true ) ) {
			$lab  = 0 === strpos( $doc, 'orden_lab' );
			$send = '_envio' === substr( $doc, -6 );
			$fn   = ( $lab ? 'lab' : 'genetic' ) . ( $send ? '_send' : '' );
			Magen_Fit_Print::doc( ( $lab ? 'Orden de laboratorio' : 'Orden de estudio genético' ) . ( $pt ? ' · ' . $pt['code'] : '' ), Magen_Fit_Hub_Orders::$fn( $pt ), $logo );
			return;
		}
		if ( ! $pt ) {
			wp_die( 'Paciente no encontrado.' );
		}
		if ( 'informe' === $doc ) {
			Magen_Fit_Print::doc( 'Informe FIT · ' . $pt['code'], Magen_Fit_Print::informe( $pt['profile'], $pt['code'] ), $logo );
			return;
		}
		$plan = (int) self::g( 'plan' ) ? Magen_Fit_Hub_DB::plan( (int) self::g( 'plan' ) ) : Magen_Fit_Hub_DB::current_plan( $pt['id'] );
		if ( ! $plan || (int) $plan['patient_id'] !== (int) $pt['id'] ) {
			wp_die( 'Este paciente no tiene plan.' );
		}
		$aud = 'plan_paciente' === $doc ? 'paciente' : 'equipo';
		Magen_Fit_Print::doc( 'Plan MAGEN Fit · ' . $pt['code'] . ' · mes ' . $plan['month'], Magen_Fit_Print::plan( $plan['data'], $plan['notes'], $plan['signs'], $aud, (int) $plan['month'] ), $logo );
	}

	/* ---------- actions ---------- */

	private static function guard( $action, $cap = null ) {
		if ( ! current_user_can( $cap ? $cap : Magen_Fit_Hub::CAP ) || ! check_admin_referer( 'mfh_' . $action ) ) {
			wp_die( 'Sin permiso.' );
		}
	}

	private static function back( $msg, $ok = true, $to = '' ) {
		$to = $to ? $to : ( isset( $_POST['_back'] ) ? esc_url_raw( wp_unslash( $_POST['_back'] ) ) : self::url() ); // phpcs:ignore
		if ( 0 !== strpos( $to, self::url() ) ) {
			$to = self::url();
		}
		wp_safe_redirect( add_query_arg( array( 'mfh_msg' => rawurlencode( $msg ), 'mfh_ok' => $ok ? '1' : '0' ), remove_query_arg( array( 'mfh_msg', 'mfh_ok' ), $to ) ) );
		exit;
	}

	private static function post_patient() {
		$pt = Magen_Fit_Hub_DB::patient( isset( $_POST['id'] ) ? (int) $_POST['id'] : 0 ); // phpcs:ignore
		if ( ! $pt ) {
			self::back( 'Paciente no encontrado.', false, self::url( array( 'v' => 'pacientes' ) ) );
		}
		return $pt;
	}

	private static function post_plan( $pt ) {
		$plan = Magen_Fit_Hub_DB::plan( isset( $_POST['plan'] ) ? (int) $_POST['plan'] : 0 ); // phpcs:ignore
		if ( ! $plan || (int) $plan['patient_id'] !== (int) $pt['id'] ) {
			self::back( 'Plan no encontrado.', false );
		}
		return $plan;
	}

	private static function next_code() {
		$n = count( Magen_Fit_Hub_DB::patients() ) + 1;
		do {
			$code = 'FIT-P-' . str_pad( (string) $n, 4, '0', STR_PAD_LEFT );
			$n++;
		} while ( Magen_Fit_Hub_DB::patients( '', $code ) );
		return $code;
	}

	public static function do_patient_new() {
		self::guard( 'patient_new' );
		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ); // phpcs:ignore
		if ( '' === $name ) {
			self::back( 'Escribe el nombre.', false );
		}
		$code = self::next_code();
		$id   = Magen_Fit_Hub_DB::save_patient( array(
			'uid'     => 'local' . wp_generate_password( 20, false, false ),
			'code'    => $code,
			'name'    => $name,
			'email'   => sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ), // phpcs:ignore
			'phone'   => sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ), // phpcs:ignore
			'status'  => 'evaluacion',
			'paid'    => 1,
			'request' => array( 'origen' => 'presencial' ),
			'profile' => array( 'codigo' => $code, 'nombre' => $name ),
			'visits'  => array(),
		) );
		Magen_Fit_Hub_DB::audit( 'patient_new', $id, $code );
		self::back( 'Paciente ' . $code . ' creado. Carga su Informe FIT.', true, self::url( array( 'v' => 'paciente', 'id' => $id, 'tab' => 'informe' ) ) );
	}

	public static function do_informe() {
		self::guard( 'informe' );
		$pt   = self::post_patient();
		$in   = isset( $_POST['p'] ) && is_array( $_POST['p'] ) ? $_POST['p'] : array(); // phpcs:ignore -- sanitized by the schema.
		$prof = array_merge( $pt['profile'], Magen_Fit_Schema::sanitize( $in ) );
		Magen_Fit_Hub_DB::save_patient( array( 'profile' => $prof, 'name' => $prof['nombre'] ? $prof['nombre'] : $pt['name'] ), $pt['id'] );
		Magen_Fit_Hub_DB::audit( 'informe', $pt['id'], self::filled( $prof ) . ' % cargado' );
		$msg  = 'Informe FIT guardado.';
		$plan = Magen_Fit_Hub_DB::current_plan( $pt['id'] );
		if ( ! empty( $_POST['regen'] ) && $plan && 'publicado' !== $plan['status'] ) { // phpcs:ignore
			Magen_Fit_Hub_DB::save_plan( array( 'data' => Magen_Fit_Engine::build( $prof, $plan['start'] ), 'signs' => array(), 'status' => 'borrador' ), $plan['id'] );
			Magen_Fit_Hub_DB::audit( 'plan_regen', $pt['id'], 'Mes ' . $plan['month'] . ' tras editar el Informe FIT' );
			$msg .= ' El plan en borrador se recalculó y espera nuevas firmas.';
		}
		$f = Magen_Fit_Engine::flags( $prof );
		if ( $f['riesgo'] ) {
			Magen_Fit_Hub::notify( 'Alerta clínica ' . $pt['code'], 'El ítem 9 del PHQ-9 es positivo. Valoración psicológica prioritaria.', array( 'v' => 'paciente', 'id' => $pt['id'] ) );
		}
		self::back( $msg );
	}

	/** Parses the text of a study PDF (read in the browser) and returns the proposal to review. */
	public static function ajax_read() {
		if ( ! current_user_can( Magen_Fit_Hub::CAP ) || ! check_ajax_referer( 'mfh_autofill', '_wpnonce', false ) ) {
			wp_send_json_error( 'Sin permiso.', 403 );
		}
		$pt = Magen_Fit_Hub_DB::patient( isset( $_POST['id'] ) ? (int) $_POST['id'] : 0 ); // phpcs:ignore
		if ( ! $pt ) {
			wp_send_json_error( 'Paciente no encontrado.' );
		}
		$type  = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) ); // phpcs:ignore
		$text  = substr( (string) wp_unslash( $_POST['text'] ?? '' ), 0, 200000 ); // phpcs:ignore -- only parsed with regular expressions, never output.
		$found = Magen_Fit_Hub_Reader::parse( $text, $type );
		$plan  = Magen_Fit_Hub_DB::current_plan( $pt['id'] );
		Magen_Fit_Hub_DB::audit( 'read', $pt['id'], count( $found ) . ' valores leídos · ' . ( self::file_types()[ $type ][0] ?? $type ) );
		wp_send_json_success( array(
			'rows' => Magen_Fit_Hub_Reader::proposal( $found, (array) $pt['profile'] ),
			'plan' => $plan && 'publicado' !== $plan['status'],
		) );
	}

	/** Saves the values the team confirmed into the Informe FIT. */
	public static function do_autofill() {
		self::guard( 'autofill' );
		$pt   = self::post_patient();
		$in   = isset( $_POST['v'] ) && is_array( $_POST['v'] ) ? array_map( 'strval', $_POST['v'] ) : array(); // phpcs:ignore -- sanitized by the schema.
		$vals = Magen_Fit_Schema::sanitize( $in );
		$vals = array_filter( $vals, function ( $v ) {
			return '' !== $v;
		} );
		if ( ! $vals ) {
			self::back( 'No se marcó ningún valor.', false );
		}
		$prof = array_merge( (array) $pt['profile'], $vals );
		Magen_Fit_Hub_DB::save_patient( array( 'profile' => $prof ), $pt['id'] );
		Magen_Fit_Hub_DB::audit( 'autofill', $pt['id'], count( $vals ) . ' valores del estudio al Informe FIT' );
		$msg  = count( $vals ) . ' valores pasaron al Informe FIT. Revísalos y completa lo que falte.';
		$plan = Magen_Fit_Hub_DB::current_plan( $pt['id'] );
		if ( ! empty( $_POST['regen'] ) && $plan && 'publicado' !== $plan['status'] ) { // phpcs:ignore
			Magen_Fit_Hub_DB::save_plan( array( 'data' => Magen_Fit_Engine::build( $prof, $plan['start'] ), 'signs' => array(), 'status' => 'borrador' ), $plan['id'] );
			Magen_Fit_Hub_DB::audit( 'plan_regen', $pt['id'], 'Mes ' . $plan['month'] . ' tras leer un estudio' );
			$msg .= ' El plan en borrador se recalculó y espera nuevas firmas.';
		}
		$f = Magen_Fit_Engine::flags( $prof );
		if ( $f['riesgo'] ) {
			Magen_Fit_Hub::notify( 'Alerta clínica ' . $pt['code'], 'El ítem 9 del PHQ-9 es positivo. Valoración psicológica prioritaria.', array( 'v' => 'paciente', 'id' => $pt['id'] ) );
		}
		self::back( $msg );
	}

	public static function do_plan_new() {
		self::guard( 'plan_new' );
		$pt   = self::post_patient();
		$last = Magen_Fit_Hub_DB::current_plan( $pt['id'] );
		if ( $last && 'publicado' !== $last['status'] ) {
			self::back( 'Ya hay un plan en preparación.', false, self::url( array( 'v' => 'paciente', 'id' => $pt['id'], 'tab' => 'plan' ) ) );
		}
		$start = isset( $_POST['start'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $_POST['start'] ) ? (string) $_POST['start'] : ''; // phpcs:ignore
		if ( $last ) {
			$start = gmdate( 'Y-m-d', strtotime( $last['data']['end'] . ' +1 day' ) );
		}
		if ( ! self::readiness( $pt )['basic'] ) {
			self::back( 'Antes carga en el Informe FIT el sexo, la fecha de nacimiento, la talla y el peso.', false, self::url( array( 'v' => 'paciente', 'id' => $pt['id'], 'tab' => 'informe' ) ) );
		}
		$prof  = $pt['profile'];
		$month = $last ? (int) $last['month'] + 1 : 1;
		if ( $last ) {
			// The new month starts from the latest weight and waist measured.
			$rows = Magen_Fit_Hub_DB::checkins( $pt['id'] );
			$a    = self::adherence( $rows );
			$vis  = (array) $pt['visits'];
			$lv   = $vis ? end( $vis ) : array();
			if ( ! empty( $lv['peso'] ) ) {
				$prof['peso'] = (float) $lv['peso'];
			} elseif ( $a['weight'] ) {
				$prof['peso'] = $a['weight'];
			}
			if ( ! empty( $lv['cintura'] ) ) {
				$prof['cintura'] = (float) $lv['cintura'];
			}
		}
		$data = Magen_Fit_Engine::build( $prof, $start ? $start : null );
		$id   = Magen_Fit_Hub_DB::save_plan( array( 'patient_id' => $pt['id'], 'month' => $month, 'start' => $data['start'], 'status' => 'borrador', 'data' => $data, 'notes' => $last ? $last['notes'] : array(), 'signs' => array() ) );
		Magen_Fit_Hub_DB::audit( 'plan_new', $pt['id'], 'Mes ' . $month . ' desde ' . $data['start'] );
		Magen_Fit_Hub::notify( 'Plan por validar ' . $pt['code'], 'El plan del mes ' . $month . ' espera la revisión y firma de cada especialista.', array( 'v' => 'paciente', 'id' => $pt['id'], 'tab' => 'plan' ) );
		self::back( 'Plan del mes ' . $month . ' generado. Falta que cada especialista lo revise y firme.', true, self::url( array( 'v' => 'paciente', 'id' => $pt['id'], 'tab' => 'plan' ) ) );
	}

	public static function do_plan_regen() {
		self::guard( 'plan_regen' );
		$pt   = self::post_patient();
		$plan = self::post_plan( $pt );
		if ( 'publicado' === $plan['status'] ) {
			self::back( 'Un plan publicado no se recalcula: prepara el mes siguiente.', false );
		}
		Magen_Fit_Hub_DB::save_plan( array( 'data' => Magen_Fit_Engine::build( $pt['profile'], $plan['start'] ), 'signs' => array(), 'status' => 'borrador' ), $plan['id'] );
		Magen_Fit_Hub_DB::audit( 'plan_regen', $pt['id'], 'Mes ' . $plan['month'] );
		self::back( 'Plan recalculado. Las firmas se borraron.' );
	}

	public static function do_notes() {
		self::guard( 'notes' );
		$pt   = self::post_patient();
		$plan = self::post_plan( $pt );
		$sec  = sanitize_key( wp_unslash( $_POST['sec'] ?? '' ) ); // phpcs:ignore
		$secs = Magen_Fit_Core::sections();
		if ( ! isset( $secs[ $sec ] ) || ! current_user_can( $secs[ $sec ][2] ) || 'publicado' === $plan['status'] ) {
			self::back( 'Esta parte no la puedes editar.', false );
		}
		$notes         = (array) $plan['notes'];
		$notes[ $sec ] = sanitize_textarea_field( wp_unslash( $_POST['note'] ?? '' ) ); // phpcs:ignore
		$signs         = (array) $plan['signs'];
		unset( $signs[ $sec ] );
		Magen_Fit_Hub_DB::save_plan( array( 'notes' => $notes, 'signs' => $signs, 'status' => 'borrador' ), $plan['id'] );
		Magen_Fit_Hub_DB::audit( 'notes', $pt['id'], $secs[ $sec ][0] );
		self::back( 'Nota guardada. Firma de nuevo esta parte cuando esté lista.' );
	}

	public static function do_sign() {
		self::guard( 'sign' );
		$pt   = self::post_patient();
		$plan = self::post_plan( $pt );
		$sec  = sanitize_key( wp_unslash( $_POST['sec'] ?? '' ) ); // phpcs:ignore
		$secs = Magen_Fit_Core::sections();
		if ( ! isset( $secs[ $sec ] ) || ! current_user_can( $secs[ $sec ][2] ) || 'publicado' === $plan['status'] ) {
			self::back( 'Esta parte no la puedes firmar.', false );
		}
		$signs         = (array) $plan['signs'];
		$signs[ $sec ] = array( 'name' => wp_get_current_user()->display_name, 'user' => get_current_user_id(), 'at' => wp_date( 'Y-m-d' ) );
		$all           = count( array_filter( $signs ) ) === count( $secs );
		Magen_Fit_Hub_DB::save_plan( array( 'signs' => $signs, 'status' => $all ? 'validado' : 'borrador' ), $plan['id'] );
		Magen_Fit_Hub_DB::audit( 'sign', $pt['id'], $secs[ $sec ][0] . ' · mes ' . $plan['month'] );
		self::back( $all ? 'Las cuatro partes están firmadas: ya puedes publicar el plan.' : 'Parte firmada.' );
	}

	public static function do_unsign() {
		self::guard( 'unsign' );
		$pt   = self::post_patient();
		$plan = self::post_plan( $pt );
		$sec  = sanitize_key( wp_unslash( $_POST['sec'] ?? '' ) ); // phpcs:ignore
		$secs = Magen_Fit_Core::sections();
		if ( ! isset( $secs[ $sec ] ) || ! current_user_can( $secs[ $sec ][2] ) || 'publicado' === $plan['status'] ) {
			self::back( 'Esta firma no la puedes retirar.', false );
		}
		$signs = (array) $plan['signs'];
		unset( $signs[ $sec ] );
		Magen_Fit_Hub_DB::save_plan( array( 'signs' => $signs, 'status' => 'borrador' ), $plan['id'] );
		Magen_Fit_Hub_DB::audit( 'unsign', $pt['id'], $secs[ $sec ][0] );
		self::back( 'Firma retirada.' );
	}

	public static function do_publish() {
		self::guard( 'publish' );
		$pt   = self::post_patient();
		$plan = self::post_plan( $pt );
		if ( count( array_filter( (array) $plan['signs'] ) ) !== count( Magen_Fit_Core::sections() ) ) {
			self::back( 'Faltan firmas: cada especialista valida su parte antes de publicar.', false );
		}
		$f = Magen_Fit_Engine::flags( $pt['profile'] );
		if ( $f['riesgo'] && empty( $plan['notes']['mente'] ) ) {
			self::back( 'PHQ-9 ítem 9 positivo: psicología debe dejar su nota de valoración antes de publicar.', false );
		}
		Magen_Fit_Hub_DB::save_plan( array( 'status' => 'publicado', 'published' => current_time( 'mysql', true ) ), $plan['id'] );
		$plan = Magen_Fit_Hub_DB::plan( $plan['id'] );
		Magen_Fit_Hub_DB::save_patient( array( 'status' => 'activo' ), $pt['id'] );
		$pt = Magen_Fit_Hub_DB::patient( $pt['id'] );
		$sent = 0 !== strpos( $pt['uid'], 'local' );
		if ( $sent ) {
			Magen_Fit_Hub_API::push_plan( $pt, $plan );
		}
		Magen_Fit_Hub_DB::audit( 'publish', $pt['id'], 'Mes ' . $plan['month'] );
		self::back( $sent ? 'Plan publicado: se envía al perfil del paciente.' : 'Plan publicado. Paciente presencial: entrégale el PDF del paciente.' );
	}

	public static function do_followup() {
		self::guard( 'followup' );
		$pt  = self::post_patient();
		$v   = isset( $_POST['v'] ) && is_array( $_POST['v'] ) ? wp_unslash( $_POST['v'] ) : array(); // phpcs:ignore
		$vis = (array) $pt['visits'];
		$row = array( 'date' => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $v['date'] ?? '' ) ) ? $v['date'] : gmdate( 'Y-m-d' ) );
		$has = false;
		foreach ( array( 'peso', 'cintura', 'grasa', 'musculo', 'pas', 'pad' ) as $k ) {
			$x = str_replace( ',', '.', trim( (string) ( $v[ $k ] ?? '' ) ) );
			if ( is_numeric( $x ) ) {
				$row[ $k ] = $x + 0;
				$has       = true;
			}
		}
		$row['nota'] = sanitize_text_field( (string) ( $v['nota'] ?? '' ) );
		if ( $has ) {
			$vis = array_values( array_filter( $vis, function ( $x ) use ( $row ) {
				return $x['date'] !== $row['date'];
			} ) );
			$vis[] = $row;
			usort( $vis, function ( $a, $b ) {
				return strcmp( $a['date'], $b['date'] );
			} );
		}
		$next = isset( $_POST['next_appt'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $_POST['next_appt'] ) ? (string) $_POST['next_appt'] : ''; // phpcs:ignore
		Magen_Fit_Hub_DB::save_patient( array( 'visits' => $vis, 'next_appt' => $next, 'message' => sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) ) ), $pt['id'] ); // phpcs:ignore
		$pt = Magen_Fit_Hub_DB::patient( $pt['id'] );
		if ( 0 !== strpos( $pt['uid'], 'local' ) ) {
			Magen_Fit_Hub_API::push_update( $pt );
		}
		Magen_Fit_Hub_DB::audit( 'followup', $pt['id'], $has ? 'Control ' . $row['date'] : 'Mensaje y cita' );
		self::back( 'Seguimiento guardado y enviado al perfil.' );
	}

	public static function do_status() {
		self::guard( 'status' );
		$pt = self::post_patient();
		$st = sanitize_key( wp_unslash( $_POST['status'] ?? '' ) ); // phpcs:ignore
		if ( ! isset( self::statuses()[ $st ] ) ) {
			self::back( 'Estado no válido.', false );
		}
		Magen_Fit_Hub_DB::save_patient( array( 'status' => $st ), $pt['id'] );
		if ( 0 !== strpos( $pt['uid'], 'local' ) && in_array( $st, array( 'pausado', 'activo' ), true ) && Magen_Fit_Hub_DB::published_plan( $pt['id'] ) ) {
			Magen_Fit_Hub_API::enqueue( array( 'type' => 'account', 'uid' => $pt['uid'], 'op' => 'pausado' === $st ? 'pausar' : 'activar' ) );
		}
		Magen_Fit_Hub_DB::audit( 'status', $pt['id'], self::statuses()[ $st ][0] );
		self::back( 'Estado cambiado.' );
	}

	public static function do_delete() {
		self::guard( 'delete', 'manage_options' );
		$pt = self::post_patient();
		foreach ( (array) $pt['files'] as $f ) {
			if ( empty( $f['demo'] ) ) {
				wp_delete_file( self::file_path( $f ) );
			}
		}
		Magen_Fit_Hub_DB::delete_patient( $pt['id'] );
		Magen_Fit_Hub_DB::audit( 'delete', 0, $pt['code'] );
		self::back( 'Paciente borrado del hub.', true, self::url( array( 'v' => 'pacientes' ) ) );
	}

	public static function do_settings() {
		self::guard( 'settings', 'manage_options' );
		$in  = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? wp_unslash( $_POST['s'] ) : array(); // phpcs:ignore
		$s   = Magen_Fit_Hub::settings();
		$s['portal_url']   = esc_url_raw( trim( (string) ( $in['portal_url'] ?? '' ) ) );
		$s['secret']       = preg_replace( '/\s+/', '', (string) ( $in['secret'] ?? '' ) );
		$s['slug']         = sanitize_title( (string) ( $in['slug'] ?? '' ) ) ? sanitize_title( (string) $in['slug'] ) : 'fit-hub';
		$s['notify_email'] = implode( ',', array_filter( array_map( 'sanitize_email', explode( ',', (string) ( $in['notify_email'] ?? '' ) ) ) ) );
		update_option( 'magen_fit_hub_settings', $s );
		Magen_Fit_Hub_DB::audit( 'settings', 0, '' );
		self::back( strlen( $s['secret'] ) < 32 ? 'Guardado. Ojo: la clave compartida debe tener al menos 32 caracteres.' : 'Ajustes guardados.', strlen( $s['secret'] ) >= 32, self::url( array( 'v' => 'ajustes' ) ) );
	}

	public static function do_ping() {
		self::guard( 'ping', 'manage_options' );
		$r = Magen_Fit_Hub_API::ping();
		self::back( is_wp_error( $r ) ? 'Sin conexión: ' . $r->get_error_message() : 'Conexión correcta con ' . ( $r['app'] ?? 'MAGEN Fit' ) . ' ' . ( $r['version'] ?? '' ) . '.', ! is_wp_error( $r ) );
	}

	public static function do_demo() {
		self::guard( 'demo', 'manage_options' );
		$id = self::create_demo( 1 );
		self::create_demo( 2 );
		self::back( 'Pacientes demo listas (con y sin estudio genético), con su plan del mes 1 publicado.', true, self::url( array( 'v' => 'paciente', 'id' => $id ) ) );
	}

	/** Studies of each demo patient: type => array( asset, file name, date, note ). Demo 2 has no genetic study. */
	private static function demo_files( $n ) {
		if ( 2 === (int) $n ) {
			return array(
				'laboratorio' => array( 'laboratorio-2', 'Laboratorio Helixora HXD-2026-1203.pdf', '2026-11-13', 'Helixora Diagnostics (ficticio)' ),
				'fisica'      => array( 'fisica-2', 'Evaluación física MAGEN Fit.pdf', '2026-11-16', 'Carlos Méndez (demo)' ),
				'psicologica' => array( 'psicologica-2', 'Evaluación psicológica MAGEN Fit.pdf', '2026-11-15', 'Psic. Andrés Salas (demo)' ),
			);
		}
		return array(
			'laboratorio' => array( 'laboratorio', 'Laboratorio Helixora HXD-2026-1186.pdf', '2026-11-11', 'Helixora Diagnostics (ficticio)' ),
			'genetica'    => array( 'genetica', 'Panel genético Helixora HXD-2026-1187.pdf', '2026-11-24', 'MC4R patogénica, heterocigota' ),
			'fisica'      => array( 'fisica', 'Evaluación física MAGEN Fit.pdf', '2026-11-14', 'Carlos Méndez (demo)' ),
			'psicologica' => array( 'psicologica', 'Evaluación psicológica MAGEN Fit.pdf', '2026-11-13', 'Psic. Andrés Salas (demo)' ),
		);
	}

	/**
	 * Demo patient with a signed and published month-1 plan. Local only: nothing is sent to the portal.
	 * 1 = MF-FIT-0001 (with genetic study), 2 = MF-FIT-0002 (without genetic study).
	 */
	public static function create_demo( $n = 1 ) {
		$n    = 2 === (int) $n ? 2 : 1;
		$code = Magen_Fit_Demo_Data::code( $n );
		$p    = Magen_Fit_Demo_Data::profile( $n );
		$old  = Magen_Fit_Hub_DB::patients( '', $code );
		if ( $old ) {
			Magen_Fit_Hub_DB::delete_patient( $old[0]['id'] );
		}
		// On the same site as MAGEN Fit the hub demo 1 is the demo account: same uid, so its check-ins arrive here.
		$uid = 'localdemo' . ( 2 === $n ? '2' : '' ) . substr( md5( home_url() ), 0, 12 );
		if ( 1 === $n ) {
			$user = get_user_by( 'login', 'demo.fit' );
			if ( $user && get_user_meta( $user->ID, 'magen_fit_uid', true ) ) {
				$uid = (string) get_user_meta( $user->ID, 'magen_fit_uid', true );
			}
		}
		$files = array();
		foreach ( self::demo_files( $n ) as $k => $f ) {
			$files[ 'demo' . $k ] = array( 'type' => $k, 'name' => $code . ' ' . $f[1], 'mime' => 'application/pdf', 'demo' => $f[0], 'date' => $f[2], 'note' => $f[3], 'by' => 0, 'at' => strtotime( $f[2] ) );
		}
		$id = Magen_Fit_Hub_DB::save_patient( array(
			'uid'       => $uid,
			'files'     => $files,
			'code'      => $p['codigo'],
			'name'      => $p['nombre'],
			'email'     => ( 2 === $n ? 'demo2.fit' : 'demo.fit' ) . '@magenfold.invalid',
			'phone'     => '',
			'status'    => 'activo',
			'paid'      => 1,
			'request'   => array( 'origen' => 'demo' ),
			'profile'   => $p,
			'visits'    => Magen_Fit_Demo_Data::visits( $n ),
			'message'   => $p['mensaje'],
			'next_appt' => $p['proxima_cita'],
		) );
		$data = Magen_Fit_Engine::build( $p, Magen_Fit_Demo_Data::START );
		Magen_Fit_Hub_DB::save_plan( array( 'patient_id' => $id, 'month' => 1, 'start' => $data['start'], 'status' => 'publicado', 'data' => $data, 'notes' => Magen_Fit_Demo_Data::notes( $n ), 'signs' => Magen_Fit_Demo_Data::signs( $n ), 'published' => '2026-11-15 22:00:00' ) );
		foreach ( Magen_Fit_Demo_Data::checkins( '2026-12-12', $n ) as $row ) {
			Magen_Fit_Hub_DB::put_checkin( $id, $row );
		}
		Magen_Fit_Hub_DB::audit( 'demo', $id, $code );
		return $id;
	}
}
