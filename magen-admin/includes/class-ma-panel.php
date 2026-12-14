<?php
/**
 * MAGEN Admin panel: front-end dashboard at its own address (default /administracion/), WordPress login.
 * Each area shows only to its role; RRHH, team and settings only to WordPress administrators.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Admin_Panel {

	const VIEWS = array( 'resumen', 'clientes', 'cliente', 'pagos', 'contabilidad', 'rrhh', 'equipo', 'ajustes' );

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'maybe_render' ), 1 );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 30, 3 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 80 );
		add_action( 'admin_menu', function () {
			add_menu_page( 'MAGEN Admin', 'MAGEN Admin', 'magen_adm_access', 'magen-admin', function () {
				echo '<div class="wrap"><h1>MAGEN Admin</h1><p><a class="button button-primary" href="' . esc_url( Magen_Admin_Panel::url() ) . '">Abrir el panel</a></p></div>';
			}, 'dashicons-building', 56 );
		} );
		add_action( 'admin_init', function () {
			if ( isset( $_GET['page'] ) && 'magen-admin' === $_GET['page'] ) { // phpcs:ignore
				wp_safe_redirect( Magen_Admin_Panel::url() );
				exit;
			}
			// Team members (area roles) use the panel, not wp-admin.
			if ( ! wp_doing_ajax() && ! current_user_can( 'edit_posts' ) && current_user_can( 'magen_adm_access' ) && false === strpos( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), 'admin-post.php' ) ) { // phpcs:ignore
				wp_safe_redirect( Magen_Admin_Panel::url() );
				exit;
			}
		} );
		add_filter( 'show_admin_bar', function ( $show ) {
			return ( current_user_can( 'magen_adm_access' ) && ! current_user_can( 'edit_posts' ) ) ? false : $show;
		} );
	}

	public static function slug() {
		$s = sanitize_title( (string) Magen_Admin::setting( 'slug' ) );
		return '' !== $s ? $s : 'administracion';
	}

	public static function url( $args = array() ) {
		$base = home_url( '/' . self::slug() . '/' );
		return $args ? add_query_arg( $args, $base ) : $base;
	}

	private static function is_panel_request() {
		$path = wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path = '/' . trim( substr( (string) $path, strlen( rtrim( (string) $home, '/' ) ) ), '/' );
		return '/' . self::slug() === $path;
	}

	public static function login_redirect( $to, $requested, $user ) {
		if ( $requested && 0 === strpos( $requested, self::url() ) ) {
			return $requested;
		}
		if ( $user instanceof WP_User && user_can( $user, 'magen_adm_access' ) && ! user_can( $user, 'edit_posts' ) ) {
			return self::url();
		}
		return $to;
	}

	public static function admin_bar( $bar ) {
		if ( current_user_can( 'magen_adm_access' ) ) {
			$bar->add_node( array( 'id' => 'magen-admin-panel', 'title' => 'MAGEN Admin', 'href' => self::url() ) );
		}
	}

	public static function here() {
		$a = array();
		foreach ( array( 'v', 'id', 'tab', 'state', 's', 'period', 'emp' ) as $k ) {
			if ( isset( $_GET[ $k ] ) && '' !== $_GET[ $k ] ) { // phpcs:ignore
				$a[ $k ] = sanitize_text_field( wp_unslash( $_GET[ $k ] ) ); // phpcs:ignore
			}
		}
		return self::url( $a );
	}

	private static function g( $k, $def = '' ) {
		return isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : $def; // phpcs:ignore
	}

	public static function maybe_render() {
		if ( ! self::is_panel_request() ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::here() ) );
			exit;
		}
		if ( ! current_user_can( 'magen_adm_access' ) && ! current_user_can( 'manage_options' ) ) {
			status_header( 403 );
			self::page( 'Sin acceso', '<div class="hc-card"><div class="hc-empty"><h2>Esta cuenta no tiene acceso a MAGEN Admin</h2><p>Pide al administrador que te asigne el rol de tu área.</p><p><a class="hc-btn" href="' . esc_url( wp_logout_url( self::url() ) ) . '">Cambiar de usuario</a></p></div></div>', '' );
			exit;
		}
		$v = sanitize_key( self::g( 'v', 'resumen' ) );
		$v = in_array( $v, self::VIEWS, true ) ? $v : 'resumen';
		if ( ! Magen_Admin::can( $v ) ) {
			status_header( 403 );
			self::page( 'Sin acceso', '<div class="hc-card"><div class="hc-empty"><h2>Esta área no es de tu rol</h2><p>' . ( in_array( $v, array( 'rrhh', 'equipo', 'ajustes' ), true ) ? 'Solo el administrador entra aquí.' : 'Pide al administrador que te dé acceso.' ) . '</p></div></div>', '' );
			exit;
		}
		$titles = array(
			'resumen'      => 'Resumen',
			'clientes'     => 'Clientes',
			'cliente'      => 'Cliente',
			'pagos'        => 'Pagos',
			'contabilidad' => 'Contabilidad',
			'rrhh'         => 'Recursos humanos',
			'equipo'       => 'Equipo y roles',
			'ajustes'      => 'Ajustes',
		);
		self::page( $titles[ $v ], call_user_func( array( __CLASS__, 'view_' . $v ) ), $v );
		exit;
	}

	/* ---------- layout ---------- */

	private static function page( $title, $body, $view ) {
		$u       = wp_get_current_user();
		$pend_u  = count( self::clients( 'pendiente' ) );
		$pend_p  = count( Magen_Portal_DB::query( array( 'status' => 'pago_verificacion' ) ) );
		$nav     = array(
			array( 'resumen', 'Resumen', 'grid', 0 ),
			array( 'clientes', 'Clientes', 'users', $pend_u ),
			array( 'pagos', 'Pagos', 'wallet', $pend_p ),
			array( 'contabilidad', 'Contabilidad', 'chart', 0 ),
			array( 'rrhh', 'Recursos humanos', 'id', 0 ),
			array( 'equipo', 'Equipo y roles', 'shield', 0 ),
			array( 'ajustes', 'Ajustes', 'cog', 0 ),
		);
		$msg = '';
		if ( isset( $_GET['ma_msg'] ) ) { // phpcs:ignore
			$ok  = '1' === self::g( 'ma_ok' );
			$msg = '<div class="hc-toast ' . ( $ok ? 'is-ok' : 'is-err' ) . '" role="status">' . esc_html( self::g( 'ma_msg' ) ) . '</div>';
		}
		$role = Magen_Admin_Roles::role_of( $u );
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title ); ?> · MAGEN Admin</title>
<?php if ( class_exists( 'Magen_Brand' ) ) { method_exists( 'Magen_Brand', 'panel_icons' ) ? Magen_Brand::panel_icons() : Magen_Brand::head_links(); } ?>
<link rel="stylesheet" href="<?php echo esc_url( MAGEN_ADMIN_URL . 'assets/panel.css?v=' . MAGEN_ADMIN_VERSION ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( MAGEN_ADMIN_URL . 'assets/admin.css?v=' . MAGEN_ADMIN_VERSION ); ?>">
</head>
<body class="hc ma">
<div class="hc-app">
	<aside class="hc-side" id="hc-side">
		<a class="hc-brand" href="<?php echo esc_url( self::url() ); ?>"><span class="hc-logo hc-logo-img"><img src="<?php echo esc_url( MAGEN_PORTAL_URL . 'assets/brand/magen-fold-mark.webp' ); ?>" alt="Magen Fold"></span><span><strong>MAGEN</strong> Admin</span></a>
		<nav class="hc-nav">
			<?php foreach ( $nav as $n ) : ?>
				<?php if ( ! Magen_Admin::can( $n[0] ) ) { continue; } ?>
				<a class="<?php echo ( $view === $n[0] || ( 'cliente' === $view && 'clientes' === $n[0] ) ) ? 'is-on' : ''; ?>" href="<?php echo esc_url( self::url( 'resumen' === $n[0] ? array() : array( 'v' => $n[0] ) ) ); ?>"><?php echo self::icon( $n[2] ); // phpcs:ignore ?><span><?php echo esc_html( $n[1] ); ?></span><?php echo $n[3] ? '<b class="hc-count">' . (int) $n[3] . '</b>' : ''; ?></a>
			<?php endforeach; ?>
		</nav>
		<div class="hc-side-foot">
			<?php echo method_exists( 'Magen_Brand', 'site_link' ) ? Magen_Brand::site_link() : '<a class="magen-site-link" href="https://magenfold.com/" target="_blank" rel="noopener"><span>magenfold.com</span></a>'; // phpcs:ignore ?>
			<a href="<?php echo esc_url( Magen_Portal::portal_url() ); ?>" target="_blank" rel="noopener"><?php echo self::icon( 'globe' ); // phpcs:ignore ?><span>Portal de clientes</span></a>
			<div class="hc-user"><span class="hc-avatar"><?php echo esc_html( strtoupper( mb_substr( $u->display_name, 0, 1 ) ) ); ?></span><span><strong><?php echo esc_html( $u->display_name ); ?></strong><small class="ma-role"><?php echo esc_html( current_user_can( 'manage_options' ) ? 'Administrador' : ( $role ? Magen_Admin_Roles::roles()[ $role ][0] : '' ) ); ?></small><a href="<?php echo esc_url( wp_logout_url( self::url() ) ); ?>">Salir</a></span></div>
		</div>
	</aside>
	<main class="hc-main">
		<header class="hc-top">
			<button class="hc-burger" type="button" data-hc-menu aria-label="Menú"><?php echo self::icon( 'menu' ); // phpcs:ignore ?></button>
			<h1><?php echo esc_html( $title ); ?></h1>
			<?php if ( Magen_Admin::can( 'clientes' ) ) : ?>
			<form class="hc-search" method="get" action="<?php echo esc_url( self::url() ); ?>">
				<input type="hidden" name="v" value="clientes">
				<?php echo self::icon( 'search' ); // phpcs:ignore ?><input type="search" name="s" placeholder="Buscar cliente por nombre, correo o documento" value="<?php echo esc_attr( self::g( 's' ) ); ?>">
			</form>
			<?php endif; ?>
			<span class="hc-date"><?php echo esc_html( wp_date( 'j F Y' ) ); ?></span>
		</header>
		<?php echo $msg; // phpcs:ignore ?>
		<div class="hc-content"><?php echo $body; // phpcs:ignore ?></div>
	</main>
</div>
<script src="<?php echo esc_url( MAGEN_ADMIN_URL . 'assets/panel.js?v=' . MAGEN_ADMIN_VERSION ); ?>"></script>
<?php if ( class_exists( 'Magen_Security' ) ) { Magen_Security::idle_script(); } ?>
</body>
</html>
		<?php
	}

	/* ---------- helpers ---------- */

	public static function icon( $n ) {
		$p = array(
			'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
			'wallet'   => '<rect x="2" y="6" width="20" height="14" rx="2"/><path d="M2 10h20M16 15h2"/>',
			'users'    => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 3.5a4 4 0 0 1 0 9M22 21a7 7 0 0 0-4-6.3"/>',
			'chart'    => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/>',
			'id'       => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="11" r="2.5"/><path d="M5.5 17a3.5 3.5 0 0 1 7 0M15 9h3M15 13h3"/>',
			'shield'   => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
			'cog'      => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
			'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
			'menu'     => '<path d="M3 6h18M3 12h18M3 18h18"/>',
			'building' => '<path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16M16 9h2a2 2 0 0 1 2 2v10M2 21h20M8 7h4M8 11h4M8 15h4"/>',
			'globe'    => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
			'check'    => '<path d="M20 6 9 17l-5-5"/>',
			'alert'    => '<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>',
			'file'     => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/>',
			'back'     => '<path d="M15 18l-6-6 6-6"/>',
			'up'       => '<path d="M12 19V5M5 12l7-7 7 7"/>',
			'down'     => '<path d="M12 5v14M19 12l-7 7-7-7"/>',
			'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'download' => '<path d="M12 3v12M7 10l5 5 5-5M5 21h14"/>',
		);
		return '<svg class="hc-ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . ( $p[ $n ] ?? '' ) . '</svg>';
	}

	private static function money( $n, $cur = 'USD' ) {
		return ( 'VES' === $cur ? 'Bs ' : ( 'EUR' === $cur ? '€ ' : '$ ' ) ) . number_format_i18n( (float) $n, 2 ) . ( in_array( $cur, array( 'USD', 'VES', 'EUR' ), true ) ? '' : ' ' . $cur );
	}

	private static function badge( $status ) {
		$l = Magen_Portal::statuses();
		return '<span class="hc-badge hc-st-' . esc_attr( $status ) . '">' . esc_html( $l[ $status ] ?? $status ) . '</span>';
	}

	private static function state_badge( $s ) {
		$m = array( '' => array( 'Activo', 'ok' ), 'pendiente' => array( 'Por aprobar', 'warn' ), 'suspendido' => array( 'Suspendido', 'bad' ), 'anonimizado' => array( 'Anonimizado', 'mute' ) );
		$x = $m[ $s ] ?? array( $s, '' );
		return '<span class="hc-pill ' . $x[1] . '">' . esc_html( $x[0] ) . '</span>';
	}

	private static function ago( $ts ) {
		return $ts ? sprintf( 'hace %s', human_time_diff( (int) $ts, time() ) ) : '';
	}

	private static function lang_flag( $l ) {
		return $l ? '<span class="hc-lang">' . esc_html( strtoupper( $l ) ) . '</span>' : '';
	}

	/** Portal clients (role magen_cliente) with their state, optionally filtered. */
	private static function clients( $state = null, $search = '' ) {
		$args = array( 'role' => Magen_Portal::ROLE, 'orderby' => 'registered', 'order' => 'DESC', 'number' => 1000 );
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_email', 'display_name', 'user_login' );
		}
		$users = get_users( $args );
		if ( null === $state ) {
			return $users;
		}
		return array_values( array_filter( $users, function ( $u ) use ( $state ) {
			return Magen_Portal_Accounts::state( $u->ID ) === $state;
		} ) );
	}

	private static function client_name( $user_id ) {
		$u = get_userdata( (int) $user_id );
		return $u ? $u->display_name : 'Cuenta borrada';
	}

	private static function norm_ref( $ref ) {
		return ltrim( preg_replace( '/[^A-Z0-9]/', '', strtoupper( (string) $ref ) ), '0' );
	}

	/** Other requests that used the same payment reference. */
	private static function duplicates( $r ) {
		$ref = self::norm_ref( $r['payment']['reference'] ?? '' );
		if ( strlen( $ref ) < 4 ) {
			return array();
		}
		$out = array();
		foreach ( Magen_Portal_DB::query() as $o ) {
			if ( (int) $o['id'] === (int) $r['id'] ) {
				continue;
			}
			$refs = array( $o['payment']['reference'] ?? '' );
			foreach ( (array) $o['payments'] as $op ) {
				$refs[] = $op['reference'] ?? '';
			}
			foreach ( $refs as $x ) {
				if ( self::norm_ref( $x ) === $ref ) {
					$out[] = $o['code'];
					break;
				}
			}
		}
		return $out;
	}

	private static function kpi( $label, $value, $icon, $tone, $href, $sub ) {
		$tag = $href ? 'a' : 'div';
		return '<' . $tag . ' class="hc-kpi hc-' . $tone . '"' . ( $href ? ' href="' . esc_url( $href ) . '"' : '' ) . '><span class="hc-kpi-ico">' . self::icon( $icon ) . '</span><span class="hc-kpi-n">' . $value . '</span><span class="hc-kpi-l">' . esc_html( $label ) . '</span><span class="hc-kpi-s">' . esc_html( $sub ) . '</span></' . $tag . '>';
	}

	/* ---------- views ---------- */

	private static function view_resumen() {
		$out    = '';
		$kpis   = '';
		$period = wp_date( 'Y-m' );
		if ( Magen_Admin::can( 'clientes' ) ) {
			$kpis .= self::kpi( 'Registros por aprobar', count( self::clients( 'pendiente' ) ), 'users', 'amber', self::url( array( 'v' => 'clientes', 'state' => 'pendiente' ) ), Magen_Admin::setting( 'approve_accounts' ) ? 'Clientes nuevos esperando' : 'Aprobación manual apagada' );
			$kpis .= self::kpi( 'Clientes', count( self::clients() ), 'users', 'teal', self::url( array( 'v' => 'clientes' ) ), 'Con cuenta en el portal' );
		}
		if ( Magen_Admin::can( 'pagos' ) ) {
			$kpis .= self::kpi( 'Pagos por conciliar', count( Magen_Portal_DB::query( array( 'status' => 'pago_verificacion' ) ) ), 'wallet', 'amber', self::url( array( 'v' => 'pagos' ) ), 'Comprobantes por revisar' );
			$kpis .= self::kpi( 'En análisis', count( Magen_Portal_DB::query( array( 'status' => 'en_analisis' ) ) ), 'clock', 'blue', '', 'Pagados, en el hub operativo' );
		}
		if ( Magen_Admin::can( 'contabilidad' ) ) {
			$t     = Magen_Admin_DB::totals( $period );
			$kpis .= self::kpi( 'Ingresos del mes', esc_html( self::money( $t['ingreso'] ) ), 'up', 'green', self::url( array( 'v' => 'contabilidad' ) ), wp_date( 'F Y' ) );
			$kpis .= self::kpi( 'Gastos del mes', esc_html( self::money( $t['gasto'] ) ), 'down', 'red', self::url( array( 'v' => 'contabilidad', 'tab' => 'gasto' ) ), 'Resultado ' . self::money( $t['ingreso'] - $t['gasto'] ) );
			$rate  = Magen_Admin_DB::rate_for( wp_date( 'Y-m-d' ) );
			$kpis .= self::kpi( 'Tasa Bs/USD', $rate ? esc_html( number_format_i18n( $rate, 2 ) ) : '—', 'chart', 'navy', self::url( array( 'v' => 'contabilidad' ) ), $rate ? 'Última registrada' : 'Regístrala en Contabilidad' );
		}
		if ( current_user_can( 'manage_options' ) ) {
			$kpis .= self::kpi( 'Empleados activos', count( Magen_Admin_DB::employees( 'activo' ) ), 'id', 'navy', self::url( array( 'v' => 'rrhh' ) ), 'Recursos humanos' );
		}
		$out .= '<section class="hc-kpis ma-kpis">' . $kpis . '</section>';

		$cards = '';
		if ( Magen_Admin::can( 'clientes' ) ) {
			$li = '';
			foreach ( array_slice( self::clients( 'pendiente' ), 0, 6 ) as $u ) {
				$li .= '<li><a href="' . esc_url( self::url( array( 'v' => 'cliente', 'id' => $u->ID ) ) ) . '"><span class="hc-q-main"><b>' . esc_html( $u->display_name ) . '</b><small>' . esc_html( $u->user_email ) . '</small></span><span class="hc-q-age">' . self::icon( 'clock' ) . esc_html( self::ago( strtotime( $u->user_registered . ' UTC' ) ) ) . '</span></a></li>';
			}
			$cards .= '<div class="hc-card"><div class="hc-card-h"><h2>Registros por aprobar</h2><a href="' . esc_url( self::url( array( 'v' => 'clientes', 'state' => 'pendiente' ) ) ) . '">Ver todos</a></div>' . ( $li ? '<ul class="hc-queue">' . $li . '</ul>' : '<div class="hc-empty-row">No hay registros esperando.</div>' ) . '</div>';
		}
		if ( Magen_Admin::can( 'pagos' ) ) {
			$li = '';
			foreach ( array_slice( Magen_Portal_DB::query( array( 'status' => 'pago_verificacion' ) ), 0, 6 ) as $r ) {
				$li .= '<li><a href="' . esc_url( self::url( array( 'v' => 'pagos' ) ) . '#p' . $r['id'] ) . '"><span class="hc-q-main"><b>' . esc_html( $r['code'] ) . '</b> ' . esc_html( self::client_name( $r['user_id'] ) ) . '<small>' . esc_html( ( $r['payment']['method_label'] ?? '' ) . ' · ' . ( $r['payment']['amount'] ?? '' ) . ' · ref. ' . ( $r['payment']['reference'] ?? '' ) ) . '</small></span><span class="hc-q-age">' . self::icon( 'clock' ) . esc_html( self::ago( strtotime( $r['updated'] . ' UTC' ) ) ) . '</span></a></li>';
			}
			$cards .= '<div class="hc-card"><div class="hc-card-h"><h2>Pagos por conciliar</h2><a href="' . esc_url( self::url( array( 'v' => 'pagos' ) ) ) . '">Ver todos</a></div>' . ( $li ? '<ul class="hc-queue">' . $li . '</ul>' : '<div class="hc-empty-row">No hay pagos esperando revisión.</div>' ) . '</div>';
		}
		if ( Magen_Admin::can( 'contabilidad' ) ) {
			// Last 6 months income vs expenses.
			$bars = '';
			$max  = 1;
			$rows = array();
			for ( $i = 5; $i >= 0; $i-- ) {
				$p        = wp_date( 'Y-m', strtotime( wp_date( 'Y-m-01' ) . " -$i month" ) );
				$t        = Magen_Admin_DB::totals( $p );
				$rows[ $p ] = $t;
				$max      = max( $max, $t['ingreso'], $t['gasto'] );
			}
			$x = 0;
			foreach ( $rows as $p => $t ) {
				$hi    = $t['ingreso'] ? max( 3, round( $t['ingreso'] / $max * 100 ) ) : 1;
				$hg    = $t['gasto'] ? max( 3, round( $t['gasto'] / $max * 100 ) ) : 1;
				$bars .= '<rect class="in" x="' . ( $x * 50 + 8 ) . '" y="' . ( 100 - $hi ) . '" width="15" height="' . $hi . '" rx="2"><title>' . esc_html( $p . ' ingresos ' . self::money( $t['ingreso'] ) ) . '</title></rect><rect class="out" x="' . ( $x * 50 + 26 ) . '" y="' . ( 100 - $hg ) . '" width="15" height="' . $hg . '" rx="2"><title>' . esc_html( $p . ' gastos ' . self::money( $t['gasto'] ) ) . '</title></rect>';
				$x++;
			}
			$labels = '';
			foreach ( array_keys( $rows ) as $p ) {
				$labels .= '<span>' . esc_html( wp_date( 'M', strtotime( $p . '-01' ) ) ) . '</span>';
			}
			$cards .= '<div class="hc-card"><div class="hc-card-h"><h2>Ingresos y gastos</h2><span class="ma-legend"><i class="in"></i>Ingresos <i class="out"></i>Gastos</span></div><svg class="hc-chart ma-chart" viewBox="0 0 300 100" preserveAspectRatio="none" role="img" aria-label="Ingresos y gastos de los últimos 6 meses">' . $bars . '</svg><div class="ma-chart-x">' . $labels . '</div></div>';
		}
		$feed = '';
		foreach ( Magen_Portal_DB::audit_rows( 0, 40 ) as $a ) {
			if ( 0 !== strpos( $a['action'], 'adm_' ) && ! in_array( $a['action'], array( 'payment_approved', 'payment_rejected', 'register', 'payment_held', 'verify_ok', 'account_approved', 'account_suspended', 'account_deleted', 'account_anonymized' ), true ) ) {
				continue;
			}
			$u     = $a['user_id'] ? get_userdata( $a['user_id'] ) : null;
			$feed .= '<li><span class="hc-dot"></span><div><b>' . esc_html( self::action_label( $a['action'] ) ) . '</b> <span class="hc-muted">' . esc_html( mb_substr( (string) $a['detail'], 0, 90 ) ) . '</span><small>' . esc_html( get_date_from_gmt( $a['at'], 'd/m H:i' ) . ' · ' . ( $u ? $u->display_name : 'sistema' ) ) . '</small></div></li>';
			if ( substr_count( $feed, '<li>' ) >= 10 ) {
				break;
			}
		}
		$cards .= '<div class="hc-card"><div class="hc-card-h"><h2>Actividad reciente</h2></div><ul class="hc-feed">' . ( $feed ? $feed : '<li class="hc-muted">Sin actividad todavía.</li>' ) . '</ul></div>';
		$out   .= '<section class="hc-grid2">' . $cards . '</section>';
		return $out;
	}

	private static function action_label( $a ) {
		$m = array(
			'register'           => 'Registro nuevo',
			'verify_ok'          => 'Correo confirmado',
			'payment_held'       => 'Comprobante recibido',
			'payment_approved'   => 'Pago aprobado',
			'payment_rejected'   => 'Pago no verificado',
			'account_approved'   => 'Registro aprobado',
			'account_suspended'  => 'Cliente suspendido',
			'account_restored'   => 'Cliente reactivado',
			'account_anonymized' => 'Cliente anonimizado',
			'account_deleted'    => 'Cliente eliminado',
			'adm_ledger_add'     => 'Movimiento contable',
			'adm_ledger_delete'  => 'Movimiento borrado',
			'adm_rate'           => 'Tasa Bs/USD',
			'adm_close'          => 'Mes cerrado',
			'adm_reopen'         => 'Mes reabierto',
			'adm_import_payments' => 'Pagos importados',
			'adm_emp_save'       => 'Ficha de empleado',
			'adm_leave_add'      => 'Vacaciones o permiso',
			'adm_leave_delete'   => 'Permiso borrado',
			'adm_payroll_save'   => 'Nómina guardada',
			'adm_payroll_pay'    => 'Nómina pagada',
			'adm_team_add'       => 'Usuario del equipo creado',
			'adm_team_role'      => 'Rol cambiado',
			'adm_settings'       => 'Ajustes',
		);
		return $m[ $a ] ?? str_replace( '_', ' ', $a );
	}

	/* ----- clients ----- */

	private static function account_controls( $single = false ) {
		$opts = '<option value="">' . ( $single ? 'Elige una acción…' : 'Acción para los marcados…' ) . '</option>';
		foreach ( Magen_Admin_Actions::allowed_account_ops() as $k => $o ) {
			$opts .= '<option value="' . esc_attr( $k ) . '" data-word="' . esc_attr( $o[2] ) . '">' . esc_html( $o[0] ) . '</option>';
		}
		return '<div class="hc-acct"><select name="op" data-hc-op required>' . $opts . '</select>'
			. '<input type="text" name="note" placeholder="Motivo interno (opcional, queda en la auditoría)">'
			. '<label class="hc-acct-files" hidden><input type="checkbox" name="delete_files" value="1" checked> Borrar también sus archivos (originales, comprobantes e informe)</label>'
			. '<label class="hc-acct-word" hidden>Para confirmar escribe <b data-hc-word></b> <input type="text" name="confirm_word" autocomplete="off"></label>'
			. '<button class="hc-btn hc-btn-sm">Aplicar</button></div>'
			. '<p class="hc-acct-help hc-muted"><b>Aprobar</b>: el cliente recibe un correo y ya puede enviar solicitudes. <b>Rechazar</b>: se le avisa y se borra la cuenta. <b>Suspender</b>: no puede entrar; se puede reactivar. <b>Anonimizar</b>: borra sus datos personales y archivos y conserva códigos, pagos y la aceptación legal. <b>Eliminar</b>: borra todo, también el registro legal. Los cambios llegan también al hub operativo.</p>';
	}

	private static function view_clientes() {
		$q     = self::g( 's' );
		$st    = sanitize_key( self::g( 'state', 'todos' ) );
		$all   = self::clients( null, $q );
		$count = array( 'todos' => count( $all ), 'pendiente' => 0, 'activo' => 0, 'suspendido' => 0, 'anonimizado' => 0 );
		$state = array();
		foreach ( $all as $u ) {
			$s                = Magen_Portal_Accounts::state( $u->ID );
			$state[ $u->ID ]  = $s;
			$k                = '' === $s ? 'activo' : $s;
			$count[ $k ]      = ( $count[ $k ] ?? 0 ) + 1;
		}
		$rows = 'todos' === $st ? $all : array_values( array_filter( $all, function ( $u ) use ( $st, $state ) {
			return ( 'activo' === $st ? '' : $st ) === $state[ $u->ID ];
		} ) );
		$tabs = '<nav class="hc-tabs">';
		foreach ( array( 'todos' => 'Todos', 'pendiente' => 'Por aprobar', 'activo' => 'Activos', 'suspendido' => 'Suspendidos', 'anonimizado' => 'Anonimizados' ) as $k => $l ) {
			$tabs .= '<a class="' . ( $st === $k ? 'is-on' : '' ) . '" href="' . esc_url( self::url( array_filter( array( 'v' => 'clientes', 'state' => 'todos' === $k ? '' : $k, 's' => $q ) ) ) ) . '">' . esc_html( $l ) . ' <b>' . (int) $count[ $k ] . '</b></a>';
		}
		$tabs .= '</nav>';
		$out = $tabs . ( $q ? '<p class="hc-intro">Resultados para «' . esc_html( $q ) . '» · <a href="' . esc_url( self::url( array( 'v' => 'clientes' ) ) ) . '">ver todos</a></p>' : '' );
		if ( ! $rows ) {
			return $out . '<div class="hc-card"><div class="hc-empty-row">No hay clientes aquí.</div></div>';
		}
		$out .= Magen_Admin_Actions::form_open( 'accounts', 'class="hc-accounts"' ) . '<div class="hc-card hc-card-flush"><div class="hc-bulkbar">' . self::account_controls() . '</div><div class="hc-table-wrap"><table class="hc-table"><thead><tr><th class="hc-cb"><input type="checkbox" data-hc-all aria-label="Marcar todos"></th><th>Cliente</th><th>Estado</th><th>Teléfono</th><th>Documento</th><th>Idioma</th><th>Solicitudes</th><th>Registro</th></tr></thead><tbody>';
		foreach ( $rows as $u ) {
			$link = self::url( array( 'v' => 'cliente', 'id' => $u->ID ) );
			$n    = count( Magen_Portal_DB::for_user( $u->ID ) );
			$out .= '<tr data-href="' . esc_url( $link ) . '"><td class="hc-cb"><input type="checkbox" name="user_ids[]" value="' . (int) $u->ID . '" aria-label="Marcar"></td><td><a href="' . esc_url( $link ) . '"><b>' . esc_html( $u->display_name ) . '</b></a><small>' . esc_html( $u->user_email ) . '</small></td><td>' . self::state_badge( $state[ $u->ID ] ) . '</td><td>' . esc_html( get_user_meta( $u->ID, 'magen_phone', true ) ) . '</td><td>' . esc_html( Magen_Portal_Crypto::document( $u->ID )['number'] ?: '—' ) . '</td><td>' . self::lang_flag( get_user_meta( $u->ID, 'magen_lang', true ) ) . '</td><td>' . (int) $n . '</td><td>' . esc_html( get_date_from_gmt( $u->user_registered, 'd/m/Y' ) ) . '<small>' . esc_html( self::ago( strtotime( $u->user_registered . ' UTC' ) ) ) . '</small></td></tr>';
		}
		return $out . '</tbody></table></div></div></form>';
	}

	private static function view_cliente() {
		$u = get_userdata( absint( self::g( 'id' ) ) );
		$back = '<a class="hc-back" href="' . esc_url( self::url( array( 'v' => 'clientes' ) ) ) . '">' . self::icon( 'back' ) . 'Clientes</a>';
		if ( ! $u || ! in_array( Magen_Portal::ROLE, (array) $u->roles, true ) ) {
			return $back . '<div class="hc-card"><div class="hc-empty"><h2>Cliente no encontrado</h2><p>Puede que se haya eliminado.</p></div></div>';
		}
		$state = Magen_Portal_Accounts::state( $u->ID );
		$legal = '';
		foreach ( (array) get_user_meta( $u->ID, 'magen_legal', true ) as $k => $l ) {
			$legal .= '<li>' . esc_html( $k . ' v' . ( $l['version'] ?? '' ) . ' · ' . wp_date( 'd/m/Y H:i', (int) ( $l['at'] ?? 0 ) ) . ' · ' . strtoupper( (string) ( $l['lang'] ?? '' ) ) . ' · IP ' . ( $l['ip'] ?? '' ) ) . '</li>';
		}
		$reqs = '';
		foreach ( Magen_Portal_DB::for_user( $u->ID ) as $r ) {
			$reqs .= '<tr><td><b>' . esc_html( $r['code'] ) . '</b></td><td>' . esc_html( $r['study_label'] ) . '</td><td>' . esc_html( ( $r['payment']['method_label'] ?? '' ) . ' · ' . ( $r['payment']['amount'] ?? '' ) ) . '<small>Ref. ' . esc_html( $r['payment']['reference'] ?? '' ) . '</small></td><td>' . self::badge( $r['status'] ) . '</td><td>' . esc_html( get_date_from_gmt( $r['created'], 'd/m/Y' ) ) . '</td></tr>';
		}
		$hist = '';
		foreach ( Magen_Portal_DB::audit_rows( 0, 300 ) as $a ) {
			if ( 0 === strpos( $a['action'], 'account_' ) && preg_match( '/^Usuario #' . (int) $u->ID . '\b/', (string) $a['detail'] ) ) {
				$by    = $a['user_id'] ? get_userdata( $a['user_id'] ) : null;
				$hist .= '<li><span class="hc-dot"></span><div><b>' . esc_html( self::action_label( $a['action'] ) ) . '</b> <span class="hc-muted">' . esc_html( $a['detail'] ) . '</span><small>' . esc_html( get_date_from_gmt( $a['at'], 'd/m/Y H:i' ) . ' · ' . ( $by ? $by->display_name : 'sistema' ) ) . '</small></div></li>';
			}
		}
		$out  = $back . '<div class="hc-dhead"><div><h2>' . esc_html( $u->display_name ) . ' ' . self::state_badge( $state ) . ' ' . self::lang_flag( get_user_meta( $u->ID, 'magen_lang', true ) ) . '</h2><p class="hc-muted">' . esc_html( $u->user_email . ' · registrado el ' . get_date_from_gmt( $u->user_registered, 'd/m/Y H:i' ) ) . '</p></div></div>';
		$out .= '<section class="hc-grid2"><div class="hc-card"><div class="hc-card-h"><h2>Datos</h2></div><dl class="hc-dl"><dt>Correo</dt><dd>' . esc_html( $u->user_email ) . '</dd><dt>Teléfono</dt><dd>' . esc_html( get_user_meta( $u->ID, 'magen_phone', true ) ?: '—' ) . '</dd><dt>Documento</dt><dd>' . esc_html( ( $doc = Magen_Portal_Crypto::document( $u->ID ) )['number'] ? Magen_Portal_Crypto::doc_label( $doc['type'] ) . ' ' . $doc['number'] : '—' ) . '</dd><dt>Correo confirmado</dt><dd>' . ( Magen_Portal_Accounts::unverified( $u->ID ) ? '<b class="hc-warn">todavía no</b>' : 'sí' ) . '</dd><dt>Legal aceptado</dt><dd>' . ( $legal ? '<ul class="hc-mini">' . $legal . '</ul>' : '—' ) . '</dd></dl></div>';
		$out .= '<div class="hc-card hc-danger"><div class="hc-card-h"><h2>Acceso y eliminación</h2></div>' . Magen_Admin_Actions::form_open( 'accounts', 'class="hc-accounts"' ) . '<input type="hidden" name="user_ids[]" value="' . (int) $u->ID . '"><input type="hidden" name="_ma_list" value="' . esc_attr( self::url( array( 'v' => 'clientes' ) ) ) . '">' . self::account_controls( true ) . '</form></div></section>';
		$out .= '<div class="hc-card hc-card-flush"><div class="hc-card-h hc-pad"><h2>Solicitudes</h2></div>' . ( $reqs ? '<div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Solicitud</th><th>Estudio</th><th>Pago</th><th>Estado</th><th>Fecha</th></tr></thead><tbody>' . $reqs . '</tbody></table></div>' : '<div class="hc-empty-row">Sin solicitudes.</div>' ) . '</div>';
		$out .= '<div class="hc-card"><div class="hc-card-h"><h2>Historial de la cuenta</h2></div><ul class="hc-feed">' . ( $hist ? $hist : '<li class="hc-muted">Sin cambios de acceso.</li>' ) . '</ul></div>';
		return $out;
	}

	/* ----- payments ----- */

	private static function view_pagos() {
		$tab   = sanitize_key( self::g( 'tab', 'conciliar' ) );
		$can   = current_user_can( 'magen_adm_pagos' ) || current_user_can( 'manage_options' );
		$pend  = Magen_Portal_DB::query( array( 'status' => 'pago_verificacion' ) );
		$appr  = array_merge( Magen_Portal_DB::query( array( 'status' => 'en_analisis' ) ), Magen_Portal_DB::query( array( 'status' => 'listo' ) ) );
		$rej   = Magen_Portal_DB::query( array( 'status' => 'pago_rechazado' ) );
		$tabs  = '<nav class="hc-tabs">';
		foreach ( array( 'conciliar' => array( 'Por conciliar', count( $pend ) ), 'aprobados' => array( 'Aprobados', count( $appr ) ), 'rechazados' => array( 'No verificados', count( $rej ) ) ) as $k => $l ) {
			$tabs .= '<a class="' . ( $tab === $k ? 'is-on' : '' ) . '" href="' . esc_url( self::url( array( 'v' => 'pagos', 'tab' => $k ) ) ) . '">' . esc_html( $l[0] ) . ' <b>' . (int) $l[1] . '</b></a>';
		}
		$tabs .= '</nav>';
		$exp   = wp_nonce_url( add_query_arg( array( 'action' => 'magen_admin_export', 'kind' => 'pagos', 'period' => wp_date( 'Y-m' ) ), admin_url( 'admin-post.php' ) ), 'magen_admin_export' );
		$out   = '<div class="hc-row-between">' . $tabs . ( Magen_Admin::can( 'contabilidad' ) ? '<a class="hc-btn hc-btn-ghost hc-btn-sm" href="' . esc_url( $exp ) . '">' . self::icon( 'download' ) . 'Pagos del mes (Excel)</a>' : '' ) . '</div>';
		if ( 'conciliar' === $tab ) {
			if ( ! $pend ) {
				return $out . '<div class="hc-card"><div class="hc-empty"><span class="hc-empty-ico">' . self::icon( 'check' ) . '</span><h2>Todo conciliado</h2><p>No hay pagos esperando revisión.</p></div></div>';
			}
			$out .= '<p class="hc-intro">Compara cada comprobante con tu banco o plataforma. Al aprobar, el cliente ve «En análisis», recibe un correo, el caso pasa al hub operativo y el ingreso queda en contabilidad.</p><div class="hc-paycards">';
			foreach ( $pend as $r ) {
				$p    = (array) $r['payment'];
				$dups = self::duplicates( $r );
				$img  = '<div class="hc-receipt hc-receipt-none">Sin comprobante</div>';
				if ( ! empty( $p['receipt']['path'] ) ) {
					$link = Magen_Portal_Storage::link( $r['id'], 'receipt' );
					$img  = 'pdf' === ( $p['receipt']['ext'] ?? '' ) ? '<a class="hc-receipt hc-receipt-pdf" target="_blank" href="' . esc_url( $link ) . '">' . self::icon( 'file' ) . 'Comprobante PDF</a>' : '<a class="hc-receipt" target="_blank" href="' . esc_url( $link ) . '"><img loading="lazy" src="' . esc_url( $link ) . '" alt="Comprobante"></a>';
				}
				$u    = get_userdata( (int) $r['user_id'] );
				$out .= '<article class="hc-paycard' . ( $dups ? ' has-dup' : '' ) . '" id="p' . (int) $r['id'] . '">' . $img . '<div class="hc-paycard-b"><div class="hc-paycard-h"><b>' . esc_html( $r['code'] ) . '</b>' . ( $u ? self::lang_flag( get_user_meta( $u->ID, 'magen_lang', true ) ) : '' ) . '<span class="hc-muted">' . esc_html( self::ago( strtotime( $r['updated'] . ' UTC' ) ) ) . '</span></div>'
					. '<p class="hc-paycard-c">' . ( $u ? '<a href="' . esc_url( self::url( array( 'v' => 'cliente', 'id' => $u->ID ) ) ) . '">' . esc_html( $u->display_name ) . '</a>' : 'Cuenta borrada' ) . '</p>'
					. '<dl class="hc-dl hc-dl-tight"><dt>Método</dt><dd>' . esc_html( $p['method_label'] ?? '' ) . '</dd><dt>Referencia</dt><dd><code>' . esc_html( $p['reference'] ?? '' ) . '</code></dd><dt>Monto</dt><dd><b>' . esc_html( $p['amount'] ?? '' ) . '</b> <span class="hc-muted">precio ' . esc_html( $r['price'] ) . '</span></dd><dt>Fecha</dt><dd>' . esc_html( $p['date'] ?? '' ) . '</dd><dt>Banco / titular</dt><dd>' . esc_html( trim( ( $p['bank'] ?? '' ) . ' · ' . ( $p['holder'] ?? '' ), ' ·' ) ) . '</dd>' . ( $r['payments'] ? '<dt>Intentos</dt><dd>' . ( count( $r['payments'] ) + 1 ) . '.º comprobante</dd>' : '' ) . '</dl>'
					. ( $dups ? '<p class="hc-dup">' . self::icon( 'alert' ) . 'Referencia ya usada en ' . esc_html( implode( ', ', $dups ) ) . '</p>' : '' );
				if ( $can ) {
					$out .= '<div class="hc-actions">' . Magen_Admin_Actions::form_open( 'pay_approve', $dups ? 'data-hc-confirm="La referencia aparece en otra solicitud. ¿Aprobar de todos modos?"' : '' ) . '<input type="hidden" name="request_id" value="' . (int) $r['id'] . '"><button class="hc-btn hc-btn-ok">' . self::icon( 'check' ) . 'Aprobar pago</button></form>'
						. '<details class="hc-reject"><summary class="hc-btn hc-btn-ghost">No verificado…</summary>' . Magen_Admin_Actions::form_open( 'pay_reject' ) . '<input type="hidden" name="request_id" value="' . (int) $r['id'] . '"><label>Motivo para el cliente<span class="hc-muted">Lo verá en su perfil y en el correo. Escríbelo en su idioma.</span><textarea name="reason" rows="3" required placeholder="Ej.: la referencia no aparece en nuestra cuenta / el monto no coincide."></textarea></label><button class="hc-btn hc-btn-bad">Marcar como no verificado</button></form></details></div>';
				}
				$out .= '</div></article>';
			}
			return $out . '</div>';
		}
		$rows = 'aprobados' === $tab ? $appr : $rej;
		usort( $rows, function ( $a, $b ) {
			return (int) ( $b['payment']['at_rev'] ?? 0 ) - (int) ( $a['payment']['at_rev'] ?? 0 );
		} );
		if ( ! $rows ) {
			return $out . '<div class="hc-card"><div class="hc-empty-row">No hay pagos aquí.</div></div>';
		}
		$out .= '<div class="hc-card hc-card-flush"><div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Solicitud</th><th>Cliente</th><th>Método</th><th>Referencia</th><th>Monto</th><th>Revisado</th><th>Estado</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$p    = (array) $r['payment'];
			$by   = ! empty( $p['by'] ) ? get_userdata( (int) $p['by'] ) : null;
			$out .= '<tr><td><b>' . esc_html( $r['code'] ) . '</b></td><td>' . esc_html( self::client_name( $r['user_id'] ) ) . '</td><td>' . esc_html( $p['method_label'] ?? '' ) . '</td><td><code>' . esc_html( $p['reference'] ?? '' ) . '</code></td><td><b>' . esc_html( $p['amount'] ?? '' ) . '</b></td><td>' . esc_html( ! empty( $p['at_rev'] ) ? wp_date( 'd/m/Y H:i', (int) $p['at_rev'] ) : '—' ) . '<small>' . esc_html( $by ? $by->display_name : '' ) . '</small></td><td>' . self::badge( $r['status'] ) . ( 'pago_rechazado' === $r['status'] ? '<small>' . esc_html( $r['reason'] ) . '</small>' : '' ) . '</td></tr>';
		}
		return $out . '</tbody></table></div></div>';
	}

	/* ----- accounting ----- */

	private static function view_contabilidad() {
		$period = sanitize_text_field( self::g( 'period', wp_date( 'Y-m' ) ) );
		$period = preg_match( '/^\d{4}-\d{2}$/', $period ) ? $period : wp_date( 'Y-m' );
		$tab    = sanitize_key( self::g( 'tab' ) );
		$closed = Magen_Admin_DB::is_closed( $period . '-01' );
		$t      = Magen_Admin_DB::totals( $period );
		$prev   = wp_date( 'Y-m', strtotime( $period . '-01 -1 month' ) );
		$next   = wp_date( 'Y-m', strtotime( $period . '-01 +1 month' ) );
		$rate   = Magen_Admin_DB::rate_for( wp_date( 'Y-m-d' ) );
		$exp    = function ( $kind ) use ( $period ) {
			return wp_nonce_url( add_query_arg( array( 'action' => 'magen_admin_export', 'kind' => $kind, 'period' => $period ), admin_url( 'admin-post.php' ) ), 'magen_admin_export' );
		};
		$out  = '<div class="hc-row-between"><div class="ma-period"><a class="hc-btn hc-btn-ghost hc-btn-sm" href="' . esc_url( self::url( array( 'v' => 'contabilidad', 'period' => $prev ) ) ) . '">‹</a><b>' . esc_html( ucfirst( wp_date( 'F Y', strtotime( $period . '-01' ) ) ) ) . '</b><a class="hc-btn hc-btn-ghost hc-btn-sm" href="' . esc_url( self::url( array( 'v' => 'contabilidad', 'period' => $next ) ) ) . '">›</a>' . ( $closed ? '<span class="hc-pill mute">Mes cerrado</span>' : '<span class="hc-pill ok">Abierto</span>' ) . '</div>'
			. '<div class="hc-actions ma-noshift"><a class="hc-btn hc-btn-ghost hc-btn-sm" href="' . esc_url( $exp( 'libro' ) ) . '">' . self::icon( 'download' ) . 'Libro del mes (Excel)</a></div></div>';
		$out .= '<section class="hc-kpis hc-kpis-4">' . self::kpi( 'Ingresos', esc_html( self::money( $t['ingreso'] ) ), 'up', 'green', self::url( array( 'v' => 'contabilidad', 'period' => $period, 'tab' => 'ingreso' ) ), 'En dólares' )
			. self::kpi( 'Gastos', esc_html( self::money( $t['gasto'] ) ), 'down', 'red', self::url( array( 'v' => 'contabilidad', 'period' => $period, 'tab' => 'gasto' ) ), 'En dólares' )
			. self::kpi( 'Resultado', esc_html( self::money( $t['ingreso'] - $t['gasto'] ) ), 'chart', $t['ingreso'] >= $t['gasto'] ? 'teal' : 'red', '', $rate ? 'Bs ' . number_format_i18n( ( $t['ingreso'] - $t['gasto'] ) * $rate, 2 ) . ' a la tasa de hoy' : 'Sin tasa registrada' )
			. self::kpi( 'Tasa Bs/USD', $rate ? esc_html( number_format_i18n( $rate, 2 ) ) : '—', 'chart', 'navy', '', 'Última registrada' ) . '</section>';

		// Movements.
		$rows = Magen_Admin_DB::movements( $period, in_array( $tab, array( 'ingreso', 'gasto' ), true ) ? $tab : '' );
		$tabs = '<nav class="hc-tabs">';
		foreach ( array( '' => 'Todos', 'ingreso' => 'Ingresos', 'gasto' => 'Gastos' ) as $k => $l ) {
			$tabs .= '<a class="' . ( $tab === $k ? 'is-on' : '' ) . '" href="' . esc_url( self::url( array_filter( array( 'v' => 'contabilidad', 'period' => $period, 'tab' => $k ) ) ) ) . '">' . esc_html( $l ) . '</a>';
		}
		$tabs .= '</nav>';
		$tbl = '';
		foreach ( $rows as $m ) {
			$del  = ( ! $closed && 'pago' !== $m['source'] && 'nomina' !== $m['source'] ) ? Magen_Admin_Actions::form_open( 'ledger_delete', 'data-hc-confirm="¿Borrar este movimiento?"' ) . '<input type="hidden" name="id" value="' . (int) $m['id'] . '"><button class="hc-link-bad">Borrar</button></form>' : '';
			$tbl .= '<tr><td>' . esc_html( wp_date( 'd/m', strtotime( $m['day'] ) ) ) . '</td><td><span class="hc-pill ' . ( 'ingreso' === $m['type'] ? 'ok' : 'bad' ) . '">' . esc_html( ucfirst( $m['type'] ) ) . '</span></td><td>' . esc_html( $m['category'] ) . '</td><td>' . esc_html( $m['description'] ) . '<small>' . esc_html( trim( $m['method'] . ( $m['reference'] ? ' · ref. ' . $m['reference'] : '' ), ' ·' ) ) . '</small></td><td class="ma-num">' . esc_html( self::money( $m['amount'], $m['currency'] ) ) . ( 'VES' === $m['currency'] ? '<small>tasa ' . esc_html( number_format_i18n( (float) $m['rate'], 2 ) ) . '</small>' : '' ) . '</td><td class="ma-num"><b class="' . ( 'gasto' === $m['type'] ? 'ma-neg' : '' ) . '">' . esc_html( ( 'gasto' === $m['type'] ? '−' : '' ) . self::money( $m['amount_usd'] ) ) . '</b></td><td>' . esc_html( array( 'pago' => 'Pago aprobado', 'nomina' => 'Nómina', 'manual' => 'Manual' )[ $m['source'] ] ?? $m['source'] ) . '</td><td>' . $del . '</td></tr>';
		}
		$mov = '<div class="hc-card hc-card-flush"><div class="hc-card-h hc-pad"><h2>Movimientos</h2>' . $tabs . '</div>' . ( $tbl ? '<div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Día</th><th>Tipo</th><th>Categoría</th><th>Descripción</th><th>Monto</th><th>En USD</th><th>Origen</th><th></th></tr></thead><tbody>' . $tbl . '</tbody></table></div>' : '<div class="hc-empty-row">Sin movimientos este mes.</div>' ) . '</div>';

		// New movement form.
		$catopts = function ( $type ) {
			$o = '';
			foreach ( Magen_Admin::cats( $type ) as $c ) {
				$o .= '<option>' . esc_html( $c ) . '</option>';
			}
			return $o;
		};
		$form = $closed ? '<div class="hc-card"><p class="hc-muted">Este mes está cerrado. Para registrar algo, elige un mes abierto' . ( current_user_can( 'manage_options' ) ? ' o reábrelo abajo' : '' ) . '.</p></div>'
			: '<div class="hc-card"><div class="hc-card-h"><h2>Registrar movimiento</h2></div>' . Magen_Admin_Actions::form_open( 'ledger_add', 'class="ma-form"' )
			. '<div class="ma-seg"><label><input type="radio" name="type" value="gasto" checked data-ma-type> Gasto</label><label><input type="radio" name="type" value="ingreso" data-ma-type> Ingreso</label></div>'
			. '<label>Fecha<input type="date" name="day" value="' . esc_attr( min( wp_date( 'Y-m-d' ), wp_date( 'Y-m-t', strtotime( $period . '-01' ) ) ) ) . '" min="' . esc_attr( $period . '-01' ) . '" max="' . esc_attr( wp_date( 'Y-m-t', strtotime( $period . '-01' ) ) ) . '" required></label>'
			. '<label>Categoría<select name="category" data-ma-cat-gasto>' . $catopts( 'gasto' ) . '</select><select name="category" data-ma-cat-ingreso hidden disabled>' . $catopts( 'ingreso' ) . '</select></label>'
			. '<label class="ma-wide">Descripción<input type="text" name="description" required placeholder="Ej.: Hosting de diciembre"></label>'
			. '<label>Monto<input type="text" name="amount" inputmode="decimal" required placeholder="0,00"></label>'
			. '<label>Moneda<select name="currency"><option>USD</option><option value="VES">Bs (VES)</option><option>USDT</option><option>EUR</option></select></label>'
			. '<label>Método<input type="text" name="method" placeholder="Zelle, transferencia…"></label>'
			. '<label>Referencia<input type="text" name="reference"></label>'
			. '<button class="hc-btn">Guardar movimiento</button><p class="hc-muted ma-wide">Los pagos aprobados en «Pagos» y la nómina pagada se registran solos. Los montos en bolívares se pasan a dólares con la tasa de ese día.</p></form></div>';

		// Rate + categories + closing.
		$rates = '';
		foreach ( Magen_Admin_DB::rates( 6 ) as $r ) {
			$rates .= '<li>' . esc_html( wp_date( 'd/m/Y', strtotime( $r['day'] ) ) ) . ' <b>' . esc_html( number_format_i18n( (float) $r['rate'], 2 ) ) . '</b> <span class="hc-muted">' . esc_html( $r['note'] ) . '</span></li>';
		}
		$rate_card = '<div class="hc-card"><div class="hc-card-h"><h2>Tasa Bs/USD</h2></div>' . Magen_Admin_Actions::form_open( 'rate_save', 'class="ma-form ma-form-inline"' ) . '<label>Fecha<input type="date" name="day" value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '"></label><label>Bs por 1 USD<input type="text" name="rate" inputmode="decimal" required placeholder="Ej.: 52,30"></label><label>Fuente<input type="text" name="note" placeholder="BCV, Binance…"></label><button class="hc-btn hc-btn-sm">Guardar tasa</button></form>' . ( $rates ? '<ul class="hc-mini ma-rates">' . $rates . '</ul>' : '' ) . '</div>';
		$cats = '';
		arsort( $t['cats'] );
		foreach ( $t['cats'] as $k => $v ) {
			list( $type, $cat ) = explode( '|', $k, 2 );
			$base               = 'ingreso' === $type ? max( 0.01, $t['ingreso'] ) : max( 0.01, $t['gasto'] );
			$cats              .= '<li><span>' . esc_html( $cat ) . '</span><span class="ma-bar"><i class="' . ( 'ingreso' === $type ? 'in' : 'out' ) . '" style="width:' . round( $v / $base * 100 ) . '%"></i></span><b>' . esc_html( self::money( $v ) ) . '</b></li>';
		}
		$close = '';
		if ( ! $closed && $period < wp_date( 'Y-m' ) ) {
			$close = Magen_Admin_Actions::form_open( 'close_month', 'data-hc-confirm="Al cerrar el mes ya no se pueden agregar, cambiar ni borrar sus movimientos. ¿Cerrar ' . esc_attr( $period ) . '?"' ) . '<input type="hidden" name="period" value="' . esc_attr( $period ) . '"><button class="hc-btn hc-btn-sm">Cerrar ' . esc_html( $period ) . '</button></form>';
		} elseif ( $closed && current_user_can( 'manage_options' ) ) {
			$close = Magen_Admin_Actions::form_open( 'reopen_month', 'data-hc-confirm="¿Reabrir ' . esc_attr( $period ) . '?"' ) . '<input type="hidden" name="period" value="' . esc_attr( $period ) . '"><button class="hc-btn hc-btn-ghost hc-btn-sm">Reabrir ' . esc_html( $period ) . '</button></form>';
		} elseif ( ! $closed ) {
			$close = '<p class="hc-muted">El mes en curso se cierra cuando termine.</p>';
		}
		$side = '<div class="hc-card"><div class="hc-card-h"><h2>Por categoría</h2></div>' . ( $cats ? '<ul class="ma-cats">' . $cats . '</ul>' : '<div class="hc-empty-row">Sin datos.</div>' ) . '<h3 class="hc-h3">Cierre mensual</h3>' . $close
			. '<h3 class="hc-h3">Pagos anteriores</h3>' . Magen_Admin_Actions::form_open( 'import_payments' ) . '<button class="hc-btn hc-btn-ghost hc-btn-sm">Registrar pagos aprobados que falten</button></form></div>';
		return $out . $mov . '<section class="hc-grid2">' . $form . '<div class="ma-stack">' . $rate_card . $side . '</div></section>';
	}

	/* ----- HR (administrators only) ----- */

	private static function view_rrhh() {
		$tab    = sanitize_key( self::g( 'tab', 'personal' ) );
		$period = sanitize_text_field( self::g( 'period', wp_date( 'Y-m' ) ) );
		$period = preg_match( '/^\d{4}-\d{2}$/', $period ) ? $period : wp_date( 'Y-m' );
		$tabs   = '<nav class="hc-tabs">';
		foreach ( array( 'personal' => 'Personal', 'vacaciones' => 'Vacaciones y permisos', 'nomina' => 'Nómina' ) as $k => $l ) {
			$tabs .= '<a class="' . ( $tab === $k ? 'is-on' : '' ) . '" href="' . esc_url( self::url( array( 'v' => 'rrhh', 'tab' => $k ) ) ) . '">' . esc_html( $l ) . '</a>';
		}
		$tabs .= '</nav><p class="hc-intro">Solo el administrador ve este módulo.</p>';
		$emps  = Magen_Admin_DB::employees();
		$year  = (int) wp_date( 'Y' );
		if ( 'vacaciones' === $tab ) {
			$opts = '';
			foreach ( $emps as $e ) {
				if ( 'activo' === $e['status'] ) {
					$opts .= '<option value="' . (int) $e['id'] . '">' . esc_html( $e['name'] ) . '</option>';
				}
			}
			$bal = '';
			foreach ( $emps as $e ) {
				if ( 'activo' !== $e['status'] ) {
					continue;
				}
				$used = Magen_Admin_DB::vacation_used( $e['id'], $year );
				$pct  = $e['vacation_days'] ? min( 100, round( $used / $e['vacation_days'] * 100 ) ) : 0;
				$bal .= '<li><span>' . esc_html( $e['name'] ) . '</span><span class="ma-bar"><i class="in" style="width:' . $pct . '%"></i></span><b>' . (int) $used . ' / ' . (int) $e['vacation_days'] . '</b></li>';
			}
			$list = '';
			foreach ( Magen_Admin_DB::leaves() as $l ) {
				$list .= '<tr><td>' . esc_html( $l['name'] ) . '</td><td>' . esc_html( ucfirst( $l['type'] ) ) . '</td><td>' . esc_html( wp_date( 'd/m/Y', strtotime( $l['date_from'] ) ) . ' → ' . wp_date( 'd/m/Y', strtotime( $l['date_to'] ) ) ) . '</td><td>' . (int) $l['days'] . '</td><td>' . esc_html( $l['note'] ) . '</td><td>' . Magen_Admin_Actions::form_open( 'leave_delete', 'data-hc-confirm="¿Borrar este registro?"' ) . '<input type="hidden" name="id" value="' . (int) $l['id'] . '"><button class="hc-link-bad">Borrar</button></form></td></tr>';
			}
			$form = $opts ? Magen_Admin_Actions::form_open( 'leave_add', 'class="ma-form"' ) . '<label class="ma-wide">Empleado<select name="employee_id">' . $opts . '</select></label><label>Tipo<select name="type"><option value="vacaciones">Vacaciones</option><option value="permiso">Permiso</option><option value="reposo">Reposo médico</option></select></label><label>Desde<input type="date" name="date_from" required></label><label>Hasta<input type="date" name="date_to" required></label><label class="ma-wide">Nota<input type="text" name="note"></label><button class="hc-btn">Registrar</button><p class="hc-muted ma-wide">Se cuentan los días hábiles (lunes a viernes).</p></form>' : '<p class="hc-muted">Primero agrega personal.</p>';
			return $tabs . '<section class="hc-grid2"><div class="hc-card"><div class="hc-card-h"><h2>Registrar vacaciones o permiso</h2></div>' . $form . '</div><div class="hc-card"><div class="hc-card-h"><h2>Vacaciones usadas en ' . $year . '</h2></div>' . ( $bal ? '<ul class="ma-cats">' . $bal . '</ul>' : '<div class="hc-empty-row">Sin personal activo.</div>' ) . '</div></section>'
				. '<div class="hc-card hc-card-flush"><div class="hc-card-h hc-pad"><h2>Historial</h2></div>' . ( $list ? '<div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Empleado</th><th>Tipo</th><th>Fechas</th><th>Días</th><th>Nota</th><th></th></tr></thead><tbody>' . $list . '</tbody></table></div>' : '<div class="hc-empty-row">Sin registros.</div>' ) . '</div>';
		}
		if ( 'nomina' === $tab ) {
			$have   = Magen_Admin_DB::payroll( $period );
			$closed = Magen_Admin_DB::is_closed( $period . '-01' );
			$rows   = '';
			$tot    = array();
			foreach ( $emps as $e ) {
				if ( 'activo' !== $e['status'] && ! isset( $have[ (int) $e['id'] ] ) ) {
					continue;
				}
				$p     = $have[ (int) $e['id'] ] ?? null;
				$paid  = $p && ! empty( $p['paid_at'] );
				$base  = $p ? $p['base'] : $e['salary'];
				$dis   = $paid || $closed ? ' disabled' : '';
				$net   = $p ? (float) $p['net'] : (float) $e['salary'];
				$tot[ $e['currency'] ] = ( $tot[ $e['currency'] ] ?? 0 ) + $net;
				$rows .= '<tr><td><b>' . esc_html( $e['name'] ) . '</b><small>' . esc_html( $e['position'] ) . '</small></td><td>' . esc_html( $e['currency'] ) . '</td><td><input class="ma-in" type="text" inputmode="decimal" name="rows[' . (int) $e['id'] . '][base]" value="' . esc_attr( number_format( (float) $base, 2, ',', '' ) ) . '"' . $dis . '></td><td><input class="ma-in" type="text" inputmode="decimal" name="rows[' . (int) $e['id'] . '][bonus]" value="' . esc_attr( number_format( (float) ( $p['bonus'] ?? 0 ), 2, ',', '' ) ) . '"' . $dis . '></td><td><input class="ma-in" type="text" inputmode="decimal" name="rows[' . (int) $e['id'] . '][deductions]" value="' . esc_attr( number_format( (float) ( $p['deductions'] ?? 0 ), 2, ',', '' ) ) . '"' . $dis . '></td><td class="ma-num"><b>' . esc_html( self::money( $net, $e['currency'] ) ) . '</b></td><td>' . ( $paid ? '<span class="hc-pill ok">Pagado</span>' : ( $p ? '<span class="hc-pill warn">Por pagar</span>' : '<span class="hc-pill">Sin guardar</span>' ) ) . '</td></tr>';
			}
			$sum = '';
			foreach ( $tot as $c => $v ) {
				$sum .= '<b>' . esc_html( self::money( $v, $c ) ) . '</b> ';
			}
			$prev = wp_date( 'Y-m', strtotime( $period . '-01 -1 month' ) );
			$next = wp_date( 'Y-m', strtotime( $period . '-01 +1 month' ) );
			$head = '<div class="ma-period"><a class="hc-btn hc-btn-ghost hc-btn-sm" href="' . esc_url( self::url( array( 'v' => 'rrhh', 'tab' => 'nomina', 'period' => $prev ) ) ) . '">‹</a><b>Nómina de ' . esc_html( wp_date( 'F Y', strtotime( $period . '-01' ) ) ) . '</b><a class="hc-btn hc-btn-ghost hc-btn-sm" href="' . esc_url( self::url( array( 'v' => 'rrhh', 'tab' => 'nomina', 'period' => $next ) ) ) . '">›</a>' . ( $closed ? '<span class="hc-pill mute">Mes cerrado</span>' : '' ) . '</div>';
			if ( ! $rows ) {
				return $tabs . $head . '<div class="hc-card"><div class="hc-empty-row">Sin personal activo.</div></div>';
			}
			return $tabs . $head . '<div class="hc-card hc-card-flush">' . Magen_Admin_Actions::form_open( 'payroll_save' ) . '<input type="hidden" name="period" value="' . esc_attr( $period ) . '"><div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Empleado</th><th>Moneda</th><th>Sueldo base</th><th>Bonos</th><th>Deducciones</th><th>Neto</th><th>Estado</th></tr></thead><tbody>' . $rows . '</tbody></table></div><div class="hc-actions hc-pad ma-pb"><span>Total neto: ' . $sum . '</span>' . ( $closed ? '' : '<button class="hc-btn hc-btn-ghost">Guardar nómina</button>' ) . '</div></form>'
				. ( $closed ? '' : '<div class="hc-pad ma-pb">' . Magen_Admin_Actions::form_open( 'payroll_pay', 'data-hc-confirm="Se registrará cada pago guardado como gasto «Nómina» en contabilidad. ¿Continuar?"' ) . '<input type="hidden" name="period" value="' . esc_attr( $period ) . '"><button class="hc-btn hc-btn-ok">' . self::icon( 'check' ) . 'Marcar como pagada y registrar el gasto</button></form></div>' ) . '</div>';
		}
		// Staff list + form.
		$eid  = absint( self::g( 'emp' ) );
		$e    = $eid ? Magen_Admin_DB::employee( $eid ) : null;
		$e    = $e ? $e : array( 'id' => 0, 'name' => '', 'document' => '', 'position' => '', 'area' => '', 'email' => '', 'phone' => '', 'start_date' => wp_date( 'Y-m-d' ), 'salary' => '', 'currency' => 'USD', 'vacation_days' => 15, 'status' => 'activo', 'notes' => '' );
		$list = '';
		foreach ( $emps as $x ) {
			$list .= '<tr data-href="' . esc_url( self::url( array( 'v' => 'rrhh', 'emp' => $x['id'] ) ) ) . '"><td><a href="' . esc_url( self::url( array( 'v' => 'rrhh', 'emp' => $x['id'] ) ) ) . '"><b>' . esc_html( $x['name'] ) . '</b></a><small>' . esc_html( $x['email'] ) . '</small></td><td>' . esc_html( $x['position'] ) . '<small>' . esc_html( $x['area'] ) . '</small></td><td>' . esc_html( $x['start_date'] ? wp_date( 'd/m/Y', strtotime( $x['start_date'] ) ) : '—' ) . '</td><td class="ma-num">' . esc_html( self::money( $x['salary'], $x['currency'] ) ) . '</td><td>' . ( 'activo' === $x['status'] ? '<span class="hc-pill ok">Activo</span>' : '<span class="hc-pill mute">Inactivo</span>' ) . '</td></tr>';
		}
		$cur  = '';
		foreach ( array( 'USD', 'VES', 'USDT', 'EUR' ) as $c ) {
			$cur .= '<option' . selected( $e['currency'], $c, false ) . '>' . $c . '</option>';
		}
		$form = Magen_Admin_Actions::form_open( 'emp_save', 'class="ma-form"' ) . '<input type="hidden" name="id" value="' . (int) $e['id'] . '">'
			. '<label class="ma-wide">Nombre completo<input type="text" name="name" value="' . esc_attr( $e['name'] ) . '" required></label>'
			. '<label>Cédula / documento<input type="text" name="document" value="' . esc_attr( $e['document'] ) . '"></label>'
			. '<label>Cargo<input type="text" name="position" value="' . esc_attr( $e['position'] ) . '"></label>'
			. '<label>Área<input type="text" name="area" value="' . esc_attr( $e['area'] ) . '" placeholder="Pagos, análisis, publicidad…"></label>'
			. '<label>Fecha de ingreso<input type="date" name="start_date" value="' . esc_attr( (string) $e['start_date'] ) . '"></label>'
			. '<label>Correo<input type="email" name="email" value="' . esc_attr( $e['email'] ) . '"></label>'
			. '<label>Teléfono<input type="text" name="phone" value="' . esc_attr( $e['phone'] ) . '"></label>'
			. '<label>Sueldo mensual<input type="text" inputmode="decimal" name="salary" value="' . esc_attr( '' === $e['salary'] ? '' : number_format( (float) $e['salary'], 2, ',', '' ) ) . '"></label>'
			. '<label>Moneda<select name="currency">' . $cur . '</select></label>'
			. '<label>Días de vacaciones al año<input type="number" min="0" name="vacation_days" value="' . (int) $e['vacation_days'] . '"></label>'
			. '<label>Estado<select name="status"><option value="activo"' . selected( $e['status'], 'activo', false ) . '>Activo</option><option value="inactivo"' . selected( $e['status'], 'inactivo', false ) . '>Inactivo</option></select></label>'
			. '<label class="ma-wide">Notas<textarea name="notes" rows="2">' . esc_textarea( (string) $e['notes'] ) . '</textarea></label>'
			. '<button class="hc-btn">' . ( $e['id'] ? 'Guardar cambios' : 'Agregar al personal' ) . '</button>' . ( $e['id'] ? ' <a href="' . esc_url( self::url( array( 'v' => 'rrhh' ) ) ) . '">Nuevo empleado</a>' : '' ) . '</form>';
		return $tabs . '<section class="hc-grid2"><div class="hc-card hc-card-flush"><div class="hc-card-h hc-pad"><h2>Personal (' . count( $emps ) . ')</h2></div>' . ( $list ? '<div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Nombre</th><th>Cargo</th><th>Ingreso</th><th>Sueldo</th><th>Estado</th></tr></thead><tbody>' . $list . '</tbody></table></div>' : '<div class="hc-empty-row">Todavía no hay fichas.</div>' ) . '</div>'
			. '<div class="hc-card"><div class="hc-card-h"><h2>' . ( $e['id'] ? 'Ficha de ' . esc_html( $e['name'] ) : 'Nueva ficha' ) . '</h2></div>' . $form . '</div></section>';
	}

	/* ----- team and roles (administrators only) ----- */

	private static function view_equipo() {
		$roles = Magen_Admin_Roles::roles();
		$ropts = function ( $cur ) use ( $roles ) {
			$o = '';
			foreach ( $roles as $k => $r ) {
				$o .= '<option value="' . esc_attr( $k ) . '"' . selected( $cur, $k, false ) . '>' . esc_html( $r[0] ) . '</option>';
			}
			return $o;
		};
		$cards = '';
		foreach ( $roles as $k => $r ) {
			$cards .= '<div class="ma-role-card"><b>' . esc_html( $r[0] ) . '</b><span>' . esc_html( $r[2] ) . '</span></div>';
		}
		$cards .= '<div class="ma-role-card is-admin"><b>Administrador</b><span>Todo, más Recursos humanos, Equipo y roles, y Ajustes. Solo él crea usuarios y asigna roles.</span></div>';
		$rows   = '';
		foreach ( Magen_Admin_Roles::team() as $u ) {
			$rows .= '<tr><td><b>' . esc_html( $u->display_name ) . '</b><small>' . esc_html( $u->user_email ) . '</small></td><td>' . Magen_Admin_Actions::form_open( 'team_role', 'class="ma-inline-form"' ) . '<input type="hidden" name="user_id" value="' . (int) $u->ID . '"><select name="role">' . $ropts( Magen_Admin_Roles::role_of( $u ) ) . '<option value="none">— Quitar acceso —</option></select><button class="hc-btn hc-btn-sm hc-btn-ghost">Cambiar</button></form></td><td>' . esc_html( get_date_from_gmt( $u->user_registered, 'd/m/Y' ) ) . '</td></tr>';
		}
		$form = Magen_Admin_Actions::form_open( 'team_add', 'class="ma-form"' ) . '<label class="ma-wide">Nombre<input type="text" name="name" required></label><label class="ma-wide">Correo<input type="email" name="email" required></label><label class="ma-wide">Rol<select name="role">' . $ropts( 'magen_pagos' ) . '</select></label><button class="hc-btn">Crear usuario</button><p class="hc-muted ma-wide">Le llega un correo para elegir su contraseña. Entra en ' . esc_html( self::url() ) . ' y solo ve su área.</p></form>';
		return '<section class="ma-roles">' . $cards . '</section><section class="hc-grid2"><div class="hc-card hc-card-flush"><div class="hc-card-h hc-pad"><h2>Equipo</h2></div>' . ( $rows ? '<div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Usuario</th><th>Rol</th><th>Desde</th></tr></thead><tbody>' . $rows . '</tbody></table></div>' : '<div class="hc-empty-row">Todavía no hay usuarios del equipo.</div>' ) . '</div><div class="hc-card"><div class="hc-card-h"><h2>Nuevo usuario del equipo</h2></div>' . $form . '</div></section>';
	}

	private static function view_ajustes() {
		$s = Magen_Admin::settings();
		return '<div class="hc-card">' . Magen_Admin_Actions::form_open( 'settings_save', 'class="ma-form"' )
			. '<label class="ma-check ma-wide"><input type="checkbox" name="approve_accounts" value="1"' . checked( ! empty( $s['approve_accounts'] ), true, false ) . '> Aprobar a mano cada registro nuevo (hasta aprobarlo, el cliente entra pero no puede enviar solicitudes)</label>'
			. '<label class="ma-wide">Correo(s) que reciben avisos de registros y pagos<input type="text" name="notify_email" value="' . esc_attr( $s['notify_email'] ) . '"></label>'
			. '<label class="ma-wide">Dirección del panel<span class="ma-prefix"><code>' . esc_html( home_url( '/' ) ) . '</code><input type="text" name="slug" value="' . esc_attr( self::slug() ) . '"></span></label>'
			. '<label>Categorías de ingresos (una por línea)<textarea name="income_cats" rows="6">' . esc_textarea( $s['income_cats'] ) . '</textarea></label>'
			. '<label>Categorías de gastos (una por línea)<textarea name="expense_cats" rows="6">' . esc_textarea( $s['expense_cats'] ) . '</textarea></label>'
			. '<button class="hc-btn">Guardar ajustes</button></form></div>'
			. '<div class="hc-card"><div class="hc-card-h"><h2>Cómo encaja con los otros plugins</h2></div><p>Este sitio: <b>MAGEN Portal</b> (clientes) + <b>MAGEN Admin</b> (este panel). Los pagos se revisan aquí; al aprobarlos, el caso viaja firmado al <b>hub operativo</b> (MAGEN Hub, en el otro sitio), que solo ve casos pagados y devuelve el informe al perfil del cliente.</p></div>';
	}
}
