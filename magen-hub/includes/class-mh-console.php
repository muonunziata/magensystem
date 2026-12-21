<?php
/**
 * MAGEN Hub console: a front-end dashboard at its own address (default /hub/) for the team, outside wp-admin.
 * Sign-in is the normal WordPress login; only administrators and MAGEN operators get in.
 * Every action posts to the same admin-post handlers as wp-admin (same nonces, audit and messages).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_Console {

	const VIEWS = array( 'resumen', 'solicitudes', 'pagos', 'analisis', 'solicitud', 'clientes', 'cliente', 'envios', 'auditoria', 'analizadores' );

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'maybe_render' ), 1 );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 20, 3 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 80 );
	}

	public static function slug() {
		$s = sanitize_title( (string) Magen_Hub::setting( 'console_slug' ) );
		return '' !== $s ? $s : 'hub';
	}

	public static function url( $args = array() ) {
		$base = home_url( '/' . self::slug() . '/' );
		return $args ? add_query_arg( $args, $base ) : $base;
	}

	/** Where admin-post actions may send the user back to: this console, or another MAGEN panel (filter). */
	public static function back_ok( $url ) {
		foreach ( apply_filters( 'magen_hub_back_prefixes', array( self::url() ) ) as $pre ) {
			if ( $pre && 0 === strpos( $url, $pre ) ) {
				return true;
			}
		}
		return false;
	}

	/** True when the request path is the console address (works with any permalink setting, no rewrite flush). */
	private static function is_console_request() {
		if ( isset( $_GET['magen_hub_console'] ) ) { // phpcs:ignore
			return true;
		}
		$path = wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path = '/' . trim( substr( (string) $path, strlen( rtrim( (string) $home, '/' ) ) ), '/' );
		return '/' . self::slug() === $path;
	}

	public static function login_redirect( $to, $requested, $user ) {
		if ( $requested && 0 === strpos( $requested, self::url() ) ) {
			return $requested;
		}
		return $to;
	}

	public static function admin_bar( $bar ) {
		if ( Magen_Hub::can() ) {
			$bar->add_node( array( 'id' => 'magen-hub-console', 'title' => 'MAGEN Hub', 'href' => self::url() ) );
		}
	}

	public static function maybe_render() {
		if ( ! self::is_console_request() ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url( self::current_args() ) ) );
			exit;
		}
		if ( ! Magen_Hub::can() ) {
			status_header( 403 );
			self::page( 'Sin acceso', '<div class="hc-empty"><h2>Esta cuenta no tiene acceso al hub</h2><p>Entra con un usuario administrador o con un operador de MAGEN.</p><p><a class="hc-btn" href="' . esc_url( wp_logout_url( self::url() ) ) . '">Cambiar de usuario</a></p></div>', '' );
			exit;
		}
		$v = isset( $_GET['v'] ) ? sanitize_key( $_GET['v'] ) : 'resumen'; // phpcs:ignore
		$v = in_array( $v, self::VIEWS, true ) ? $v : 'resumen';
		if ( Magen_Hub::operational_only() && 'pagos' === $v ) {
			$v = 'analisis';
		}
		$titles = array(
			'resumen'     => 'Resumen',
			'solicitudes' => 'Solicitudes',
			'pagos'       => 'Pagos por conciliar',
			'analisis'    => 'En análisis',
			'solicitud'   => 'Solicitud',
			'clientes'    => 'Clientes',
			'cliente'     => 'Cliente',
			'envios'      => 'Cola de envíos al portal',
			'auditoria'   => 'Auditoría',
			'analizadores' => 'Analizadores y MKT Fit: accesos y conexiones',
		);
		$body = call_user_func( array( __CLASS__, 'view_' . $v ) );
		self::page( $titles[ $v ], $body, $v );
		exit;
	}

	private static function current_args() {
		$a = array();
		foreach ( array( 'v', 'id', 'status', 's', 'client_id' ) as $k ) {
			if ( isset( $_GET[ $k ] ) && '' !== $_GET[ $k ] ) { // phpcs:ignore
				$a[ $k ] = sanitize_text_field( wp_unslash( $_GET[ $k ] ) ); // phpcs:ignore
			}
		}
		return $a;
	}

	private static function here() {
		return self::url( self::current_args() );
	}

	/* ---------- layout ---------- */

	private static function page( $title, $body, $view ) {
		$u        = wp_get_current_user();
		$pending  = Magen_Hub_DB::count_status( 'pago_verificacion' );
		$analysis = Magen_Hub_DB::count_status( 'en_analisis' );
		$failed   = self::outbox_counts();
		$nav      = array(
			array( 'resumen', 'Resumen', 'grid', 0 ),
			Magen_Hub::operational_only() ? null : array( 'pagos', 'Pagos por conciliar', 'wallet', $pending ),
			array( 'analisis', 'En análisis', 'flask', $analysis ),
			array( 'solicitudes', 'Todas las solicitudes', 'list', 0 ),
			array( 'clientes', 'Clientes', 'users', 0 ),
			array( 'envios', 'Cola de envíos', 'send', $failed['pending'] + $failed['failed'] ),
			array( 'analizadores', 'Analizadores', 'dna', 0 ),
			array( 'auditoria', 'Auditoría', 'shield', 0 ),
		);
		$msg = '';
		// Messages for the MKT Fit block are shown inside it: the page jumps there and a toast up top goes unseen.
		if ( isset( $_GET['magen_msg'] ) && 'mktfit' !== ( $_GET['magen_box'] ?? '' ) ) { // phpcs:ignore
			$ok  = isset( $_GET['magen_ok'] ) && '1' === $_GET['magen_ok']; // phpcs:ignore
			$msg = '<div class="hc-toast ' . ( $ok ? 'is-ok' : 'is-err' ) . '" role="status">' . esc_html( sanitize_text_field( wp_unslash( $_GET['magen_msg'] ) ) ) . '</div>'; // phpcs:ignore
		}
		$ana = Magen_Hub_NGS::analyzer_url();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title ); ?> · MAGEN Hub</title>
<?php if ( class_exists( 'Magen_Brand' ) ) { method_exists( 'Magen_Brand', 'panel_icons' ) ? Magen_Brand::panel_icons() : Magen_Brand::head_links(); } ?>
<link rel="stylesheet" href="<?php echo esc_url( MAGEN_HUB_URL . 'assets/console.css?v=' . MAGEN_HUB_VERSION ); ?>">
</head>
<body class="hc">
<div class="hc-app">
	<aside class="hc-side" id="hc-side">
		<a class="hc-brand" href="<?php echo esc_url( self::url() ); ?>"><span class="hc-logo hc-logo-img"><img src="<?php echo esc_url( MAGEN_HUB_URL . 'assets/brand/magen-fold-mark.webp' ); ?>" alt="Magen Fold"></span><span><strong>MAGEN</strong> Hub</span></a>
		<nav class="hc-nav">
			<?php foreach ( array_filter( $nav ) as $n ) : ?>
				<a class="<?php echo ( $view === $n[0] || ( 'solicitud' === $view && 'solicitudes' === $n[0] ) || ( 'cliente' === $view && 'clientes' === $n[0] ) ) ? 'is-on' : ''; ?>" href="<?php echo esc_url( self::url( 'resumen' === $n[0] ? array() : array( 'v' => $n[0] ) ) ); ?>"><?php echo self::icon( $n[2] ); // phpcs:ignore ?><span><?php echo esc_html( $n[1] ); ?></span><?php echo $n[3] ? '<b class="hc-count">' . (int) $n[3] . '</b>' : ''; ?></a>
			<?php endforeach; ?>
		</nav>
		<div class="hc-side-foot">
			<?php echo method_exists( 'Magen_Brand', 'site_link' ) ? Magen_Brand::site_link() : '<a class="magen-site-link" href="https://magenfold.com/" target="_blank" rel="noopener"><span>magenfold.com</span></a>'; // phpcs:ignore ?>
			<?php if ( $ana ) : ?><a href="<?php echo esc_url( $ana ); ?>" target="_blank" rel="noopener"><?php echo self::icon( 'flask' ); // phpcs:ignore ?><span>Analizador NGS</span></a><?php endif; ?>
			<?php if ( current_user_can( 'manage_options' ) ) : ?><a href="<?php echo esc_url( admin_url( 'admin.php?page=magen-hub-settings' ) ); ?>"><?php echo self::icon( 'cog' ); // phpcs:ignore ?><span>Ajustes</span></a><?php endif; ?>
			<div class="hc-user"><span class="hc-avatar"><?php echo esc_html( strtoupper( mb_substr( $u->display_name, 0, 1 ) ) ); ?></span><span><strong><?php echo esc_html( $u->display_name ); ?></strong><a href="<?php echo esc_url( wp_logout_url( self::url() ) ); ?>">Salir</a></span></div>
		</div>
	</aside>
	<main class="hc-main">
		<header class="hc-top">
			<button class="hc-burger" type="button" data-hc-menu aria-label="Menú"><?php echo self::icon( 'menu' ); // phpcs:ignore ?></button>
			<h1><?php echo esc_html( $title ); ?></h1>
			<form class="hc-search" method="get" action="<?php echo esc_url( self::url() ); ?>">
				<input type="hidden" name="v" value="solicitudes">
				<?php echo self::icon( 'search' ); // phpcs:ignore ?><input type="search" name="s" placeholder="Buscar código, cliente, correo o referencia" value="<?php echo esc_attr( isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '' ); // phpcs:ignore ?>">
			</form>
			<span class="hc-date"><?php echo esc_html( wp_date( 'j F Y' ) ); ?></span>
		</header>
		<?php echo $msg; // phpcs:ignore ?>
		<div class="hc-content"><?php echo $body; // phpcs:ignore ?></div>
	</main>
</div>
<script src="<?php echo esc_url( MAGEN_HUB_URL . 'assets/console.js?v=' . MAGEN_HUB_VERSION ); ?>"></script>
<?php if ( class_exists( 'Magen_Security' ) ) { Magen_Security::idle_script(); } ?>
</body>
</html>
		<?php
	}

	/* ---------- helpers ---------- */

	private static function icon( $n ) {
		$p = array(
			'grid'   => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
			'wallet' => '<rect x="2" y="6" width="20" height="14" rx="2"/><path d="M2 10h20M16 15h2"/>',
			'flask'  => '<path d="M9 3h6M10 3v6L4.5 18.5A2 2 0 0 0 6.2 21h11.6a2 2 0 0 0 1.7-2.5L14 9V3"/><path d="M7 15h10"/>',
			'list'   => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
			'users'  => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 3.5a4 4 0 0 1 0 9M22 21a7 7 0 0 0-4-6.3"/>',
			'send'   => '<path d="M22 2 11 13M22 2l-7 20-4-9-9-4z"/>',
			'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
			'cog'    => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
			'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
			'menu'   => '<path d="M3 6h18M3 12h18M3 18h18"/>',
			'dna'    => '<path d="M7 3c0 6 10 6 10 12s-10 6-10 6M17 3c0 6-10 6-10 12M8 7h8M7.5 17h9M9.5 11h5"/>',
			'alert'  => '<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>',
			'check'  => '<path d="M20 6 9 17l-5-5"/>',
			'clock'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'file'   => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/>',
			'back'   => '<path d="M15 18l-6-6 6-6"/>',
		);
		return '<svg class="hc-ico" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . ( isset( $p[ $n ] ) ? $p[ $n ] : '' ) . '</svg>';
	}

	private static function badge( $status ) {
		return '<span class="hc-badge hc-st-' . esc_attr( $status ) . '">' . esc_html( Magen_Hub::status_label( $status ) ) . '</span>';
	}

	private static function dt( $mysql_gmt, $fmt = 'd/m/Y H:i' ) {
		return $mysql_gmt ? get_date_from_gmt( $mysql_gmt, $fmt ) : '';
	}

	private static function ago( $mysql_gmt ) {
		$t = strtotime( $mysql_gmt . ' UTC' );
		return $t ? sprintf( 'hace %s', human_time_diff( $t, time() ) ) : '';
	}

	private static function lang_flag( $l ) {
		$n = array( 'es' => 'ES', 'en' => 'EN', 'fr' => 'FR', 'he' => 'HE' );
		return $l && isset( $n[ $l ] ) ? '<span class="hc-lang" title="Idioma del cliente: escríbele en este idioma">' . $n[ $l ] . '</span>' : '';
	}

	/** Same admin-post handlers as wp-admin; _mh_back brings the user back to this console page. */
	private static function form( $action, $r, $inner, $confirm = '', $multipart = false, $class = '' ) {
		return '<form class="' . esc_attr( $class ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $multipart ? ' enctype="multipart/form-data"' : '' ) . ( $confirm ? ' data-hc-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>'
			. '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">'
			. ( $r ? '<input type="hidden" name="request_id" value="' . (int) $r['id'] . '">' . wp_nonce_field( $action . '_' . (int) $r['id'], '_wpnonce', true, false ) : wp_nonce_field( $action, '_wpnonce', true, false ) )
			. '<input type="hidden" name="_mh_back" value="' . esc_attr( self::here() ) . '">' . $inner . '</form>';
	}

	private static function outbox_counts() {
		global $wpdb;
		$t   = Magen_Hub_DB::t( 'outbox' );
		$out = array( 'pending' => 0, 'failed' => 0, 'sent' => 0 );
		foreach ( (array) $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM $t GROUP BY status", ARRAY_A ) as $row ) { // phpcs:ignore
			$out[ $row['status'] ] = (int) $row['n'];
		}
		return $out;
	}

	private static function req_link( $r ) {
		return self::url( array( 'v' => 'solicitud', 'id' => $r['id'] ) );
	}

	private static function rows_table( $rows, $empty ) {
		if ( ! $rows ) {
			return '<div class="hc-empty-row">' . esc_html( $empty ) . '</div>';
		}
		$h = '<div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Solicitud</th><th>Cliente</th><th>Estudio</th><th>Pago</th><th>Estado</th><th>Recibida</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$dups = 'pago_verificacion' === $r['status'] ? Magen_Hub_DB::duplicates( $r ) : array();
			$h   .= '<tr data-href="' . esc_url( self::req_link( $r ) ) . '">'
				. '<td><a href="' . esc_url( self::req_link( $r ) ) . '"><strong>' . esc_html( $r['code'] ) . '</strong></a></td>'
				. '<td>' . esc_html( $r['client_name'] ) . '<small>' . esc_html( $r['client_email'] ) . '</small></td>'
				. '<td>' . esc_html( $r['study_label'] ) . '<small>' . esc_html( $r['price'] ) . '</small></td>'
				. '<td>' . esc_html( ( $r['payment']['method_label'] ?? '' ) . ' · ' . ( $r['payment']['amount'] ?? '' ) ) . '<small>Ref. ' . esc_html( $r['payment']['reference'] ?? '' ) . ( $dups ? ' <b class="hc-warn">referencia repetida</b>' : '' ) . '</small></td>'
				. '<td>' . self::badge( $r['status'] ) . '</td>'
				. '<td>' . esc_html( self::dt( $r['created'], 'd/m/Y' ) ) . '<small>' . esc_html( self::ago( $r['created'] ) ) . '</small></td></tr>';
		}
		return $h . '</tbody></table></div>';
	}

	/* ---------- views ---------- */

	private static function view_resumen() {
		global $wpdb;
		$t      = Magen_Hub_DB::t( 'requests' );
		$counts = array();
		foreach ( (array) $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM $t GROUP BY status", ARRAY_A ) as $row ) { // phpcs:ignore
			$counts[ $row['status'] ] = (int) $row['n'];
		}
		$total   = array_sum( $counts );
		$month   = gmdate( 'Y-m-01 00:00:00' );
		$in_mon  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE created >= %s", $month ) ); // phpcs:ignore
		$ready_m = 0;
		foreach ( Magen_Hub_DB::query( array( 'status' => 'listo' ) ) as $r ) {
			if ( ! empty( $r['report']['at'] ) && (int) $r['report']['at'] >= strtotime( $month . ' UTC' ) ) {
				$ready_m++;
			}
		}
		$clients = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Magen_Hub_DB::t( 'clients' ) ); // phpcs:ignore
		$ob      = self::outbox_counts();

		// Requests per day, last 30 days.
		$days = array();
		for ( $i = 29; $i >= 0; $i-- ) {
			$days[ gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = 0;
		}
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT created FROM $t WHERE created >= %s", gmdate( 'Y-m-d 00:00:00', time() - 29 * DAY_IN_SECONDS ) ) ) as $c ) { // phpcs:ignore
			$d = substr( get_date_from_gmt( $c, 'Y-m-d' ), 0, 10 );
			if ( isset( $days[ $d ] ) ) {
				$days[ $d ]++;
			}
		}
		$max   = max( 1, max( $days ) );
		$bars  = '';
		$i     = 0;
		foreach ( $days as $d => $n ) {
			$h     = $n ? max( 4, round( $n / $max * 100 ) ) : 2;
			$bars .= '<rect x="' . ( $i * 10 + 1 ) . '" y="' . ( 100 - $h ) . '" width="8" height="' . $h . '" rx="2" class="' . ( $n ? 'on' : '' ) . '"><title>' . esc_html( wp_date( 'd/m', strtotime( $d ) ) . ': ' . $n ) . '</title></rect>';
			$i++;
		}

		$kpi = function ( $label, $n, $icon, $tone, $href, $sub ) {
			return '<a class="hc-kpi hc-' . $tone . '" href="' . esc_url( $href ) . '"><span class="hc-kpi-ico">' . self::icon( $icon ) . '</span><span class="hc-kpi-n">' . (int) $n . '</span><span class="hc-kpi-l">' . esc_html( $label ) . '</span><span class="hc-kpi-s">' . esc_html( $sub ) . '</span></a>';
		};
		$op_only = Magen_Hub::operational_only();
		$out     = '<section class="hc-kpis' . ( $op_only ? ' hc-kpis-4' : '' ) . '">';
		$out    .= $op_only ? '' : $kpi( 'Pagos por conciliar', $counts['pago_verificacion'] ?? 0, 'wallet', 'amber', self::url( array( 'v' => 'pagos' ) ), 'Esperan tu revisión' );
		$out .= $kpi( 'En análisis', $counts['en_analisis'] ?? 0, 'flask', 'blue', self::url( array( 'v' => 'analisis' ) ), 'Pago aprobado, falta el informe' );
		$out .= $kpi( 'Informes entregados', $ready_m, 'check', 'green', self::url( array( 'v' => 'solicitudes', 'status' => 'listo' ) ), 'Este mes' );
		$out .= $kpi( 'Solicitudes', $in_mon, 'list', 'navy', self::url( array( 'v' => 'solicitudes' ) ), 'Este mes · ' . $total . ' en total' );
		$out .= $kpi( 'Clientes', $clients, 'users', 'teal', self::url( array( 'v' => 'clientes' ) ), 'Con cuenta en el portal' );
		$out .= '</section>';

		// Pipeline by status.
		$order = array( 'pago_verificacion', 'pago_rechazado', 'en_analisis', 'listo', 'cancelado' );
		$pipe  = '<div class="hc-pipe">';
		foreach ( $order as $st ) {
			$n = $counts[ $st ] ?? 0;
			if ( $n ) {
				$pipe .= '<span class="hc-st-' . esc_attr( $st ) . '" style="flex:' . $n . '" title="' . esc_attr( Magen_Hub::status_label( $st ) . ': ' . $n ) . '"></span>';
			}
		}
		$pipe .= $total ? '' : '<span class="hc-pipe-empty"></span>';
		$pipe .= '</div><ul class="hc-legend">';
		foreach ( $order as $st ) {
			$pipe .= '<li><i class="hc-st-' . esc_attr( $st ) . '"></i>' . esc_html( Magen_Hub::status_label( $st ) ) . ' <b>' . (int) ( $counts[ $st ] ?? 0 ) . '</b></li>';
		}
		$pipe .= '</ul>';

		$out .= '<section class="hc-grid2">';
		$out .= '<div class="hc-card"><div class="hc-card-h"><h2>Solicitudes por estado</h2></div>' . $pipe . '</div>';
		$out .= '<div class="hc-card"><div class="hc-card-h"><h2>Solicitudes recibidas</h2><span class="hc-muted">últimos 30 días</span></div><svg class="hc-chart" viewBox="0 0 300 100" preserveAspectRatio="none" role="img" aria-label="Solicitudes por día">' . $bars . '</svg><div class="hc-chart-x"><span>' . esc_html( wp_date( 'd/m', time() - 29 * DAY_IN_SECONDS ) ) . '</span><span>hoy</span></div></div>';
		$out .= '</section>';

		// Work queues.
		$pend = array_slice( Magen_Hub_DB::query( array( 'status' => 'pago_verificacion' ) ), 0, 6 );
		$ana  = array_slice( Magen_Hub_DB::query( array( 'status' => 'en_analisis' ) ), 0, 6 );
		$out .= '<section class="hc-grid2">';
		$out .= $op_only
			? '<div class="hc-card"><div class="hc-card-h"><h2>Informes entregados</h2><a href="' . esc_url( self::url( array( 'v' => 'solicitudes', 'status' => 'listo' ) ) ) . '">Ver todos</a></div>' . self::queue( array_slice( Magen_Hub_DB::query( array( 'status' => 'listo' ) ), 0, 6 ), 'ana', 'Todavía no hay informes entregados.' ) . '</div>'
			: '<div class="hc-card"><div class="hc-card-h"><h2>Pagos por conciliar</h2><a href="' . esc_url( self::url( array( 'v' => 'pagos' ) ) ) . '">Ver todos</a></div>' . self::queue( $pend, 'pay', 'No hay pagos esperando revisión.' ) . '</div>';
		$out .= '<div class="hc-card"><div class="hc-card-h"><h2>Esperan informe</h2><a href="' . esc_url( self::url( array( 'v' => 'analisis' ) ) ) . '">Ver todos</a></div>' . self::queue( $ana, 'ana', 'No hay estudios en análisis.' ) . '</div>';
		$out .= '</section>';

		// Activity + delivery health.
		$feed = '';
		foreach ( Magen_Hub_DB::audit_rows( array(), 12 ) as $a ) {
			if ( 0 === strpos( $a['action'], 'view_' ) || 0 === strpos( $a['action'], 'download' ) ) {
				continue;
			}
			$u     = $a['user_id'] ? get_userdata( $a['user_id'] ) : null;
			$feed .= '<li><span class="hc-dot"></span><div><b>' . esc_html( self::action_label( $a['action'] ) ) . '</b> <span class="hc-muted">' . esc_html( $a['detail'] ) . '</span><small>' . esc_html( self::dt( $a['at'], 'd/m H:i' ) . ' · ' . ( $u ? $u->display_name : 'sistema' ) ) . '</small></div></li>';
		}
		$health = $ob['failed'] || $ob['pending']
			? '<div class="hc-health is-bad">' . self::icon( 'alert' ) . '<div><b>' . (int) ( $ob['pending'] + $ob['failed'] ) . ' envío(s) al portal sin entregar</b><span>Revisa la cola y pulsa «Reintentar ahora».</span></div><a class="hc-btn hc-btn-sm" href="' . esc_url( self::url( array( 'v' => 'envios' ) ) ) . '">Abrir cola</a></div>'
			: '<div class="hc-health is-ok">' . self::icon( 'check' ) . '<div><b>Conexión con el portal al día</b><span>' . (int) $ob['sent'] . ' mensajes entregados.</span></div></div>';
		$out .= '<section class="hc-grid2"><div class="hc-card"><div class="hc-card-h"><h2>Actividad reciente</h2><a href="' . esc_url( self::url( array( 'v' => 'auditoria' ) ) ) . '">Auditoría</a></div><ul class="hc-feed">' . ( $feed ? $feed : '<li class="hc-muted">Sin actividad todavía.</li>' ) . '</ul></div>'
			. '<div class="hc-card"><div class="hc-card-h"><h2>Entrega al portal</h2></div>' . $health . self::config_summary() . '</div></section>';
		return $out;
	}

	private static function config_summary() {
		$s   = Magen_Hub::settings();
		$out = '<dl class="hc-dl">';
		$out .= '<dt>Portal de clientes</dt><dd>' . ( $s['portal_url'] ? '<a href="' . esc_url( $s['portal_url'] ) . '" target="_blank" rel="noopener">' . esc_html( preg_replace( '#^https?://#', '', $s['portal_url'] ) ) . '</a>' : '<b class="hc-warn">sin conectar</b>' ) . '</dd>';
		$out .= '<dt>Métodos de pago activos</dt><dd>' . (int) count( array_filter( (array) $s['methods'], function ( $m ) { return ! empty( $m['active'] ); } ) ) . '</dd>';
		$out .= '<dt>Analizador NGS</dt><dd>' . ( Magen_Hub_NGS::analyzer_url() ? 'conectado' : '<b class="hc-warn">no encontrado</b>' ) . '</dd>';
		return $out . '</dl>';
	}

	private static function queue( $rows, $kind, $empty ) {
		if ( ! $rows ) {
			return '<div class="hc-empty-row">' . esc_html( $empty ) . '</div>';
		}
		$h = '<ul class="hc-queue">';
		foreach ( $rows as $r ) {
			$extra = 'pay' === $kind
				? esc_html( ( $r['payment']['method_label'] ?? '' ) . ' · ' . ( $r['payment']['amount'] ?? '' ) . ' · ref. ' . ( $r['payment']['reference'] ?? '' ) ) . ( Magen_Hub_DB::duplicates( $r ) ? ' <b class="hc-warn">repetida</b>' : '' )
				: esc_html( $r['study_label'] );
			$h .= '<li><a href="' . esc_url( self::req_link( $r ) ) . '"><span class="hc-q-main"><b>' . esc_html( $r['code'] ) . '</b> ' . esc_html( $r['client_name'] ) . '<small>' . $extra . '</small></span><span class="hc-q-age">' . self::icon( 'clock' ) . esc_html( self::ago( 'pay' === $kind ? $r['updated'] : $r['updated'] ) ) . '</span></a></li>';
		}
		return $h . '</ul>';
	}

	private static function action_label( $a ) {
		$m = array(
			'request_received'  => 'Solicitud recibida',
			'request_created'   => 'Solicitud recibida',
			'payment_received'  => 'Comprobante nuevo',
			'payment_approved'  => 'Pago aprobado',
			'payment_rejected'  => 'Pago no verificado',
			'report_sent'       => 'Informe enviado',
			'report_pulled'     => 'Informe descargado por el portal',
			'files_pulled'      => 'Archivos recibidos',
			'file_pulled'       => 'Archivo recibido',
			'manual_delete'     => 'Archivos borrados',
			'api_denied'        => 'Acceso denegado a la API',
			'ngs_open'          => 'Abierto en el analizador',
			'analyzer_open'     => 'Abierto en el analizador',
			'view_request'      => 'Ficha consultada',
			'view_receipt'      => 'Comprobante visto',
			'view_report'       => 'Informe visto',
			'view_file'         => 'Archivo visto',
			'download_file'     => 'Archivo descargado',
			'pull_ok'           => 'Archivo recibido del portal',
			'pull_error'        => 'Error al traer un archivo',
			'client_suspended'  => 'Cliente suspendido',
			'client_restored'   => 'Cliente reactivado',
			'client_anonymized' => 'Cliente anonimizado',
			'client_deleted'    => 'Cliente eliminado',
			'an_login'          => 'Analizadores: inició sesión',
			'an_logout'         => 'Analizadores: cerró sesión',
			'an_page'           => 'Analizadores: entró a la página',
			'an_open'           => 'Analizadores: abrió un analizador',
			'an_case'           => 'Analizadores: miró un caso antes y después',
			'an_doc'            => 'Analizadores: descargó un documento interno',
			'cases_upload'      => 'Antes y después: casos cargados',
			'cases_clear'       => 'Antes y después: casos borrados',
			'an_granted'        => 'Analizadores: acceso dado',
			'an_revoked'        => 'Analizadores: acceso quitado',
			'an_reset'          => 'Analizadores: enlace de contraseña',
			'mk_login'          => 'MKT Fit: inició sesión',
			'mk_logout'         => 'MKT Fit: cerró sesión',
			'mk_page'           => 'MKT Fit: entró a la página',
			'mk_download'       => 'MKT Fit: descargó un reel',
			'mk_granted'        => 'MKT Fit: acceso dado',
			'mk_revoked'        => 'MKT Fit: acceso quitado',
			'mk_reset'          => 'MKT Fit: enlace de contraseña',
			'mk_reels'          => 'MKT Fit: reels subidos',
		);
		return isset( $m[ $a ] ) ? $m[ $a ] : str_replace( '_', ' ', $a );
	}

	private static function list_view( $status, $intro ) {
		$f = array( 'status' => $status );
		foreach ( array( 's', 'client_id' ) as $k ) {
			$f[ $k ] = isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore
		}
		$rows = Magen_Hub_DB::query( $f );
		if ( Magen_Hub::operational_only() ) {
			$rows = array_values( array_filter( $rows, function ( $r ) {
				return in_array( $r['status'], array( 'en_analisis', 'listo' ), true );
			} ) );
		}
		return ( $intro ? '<p class="hc-intro">' . esc_html( $intro ) . '</p>' : '' ) . '<div class="hc-card hc-card-flush">' . self::rows_table( $rows, 'No hay solicitudes aquí.' ) . '</div>';
	}

	private static function view_solicitudes() {
		$cur  = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : ''; // phpcs:ignore
		$tabs = '<nav class="hc-tabs"><a class="' . ( '' === $cur ? 'is-on' : '' ) . '" href="' . esc_url( self::url( array( 'v' => 'solicitudes' ) ) ) . '">Todas</a>';
		foreach ( Magen_Hub::statuses() as $k => $l ) {
			if ( Magen_Hub::operational_only() && ! in_array( $k, array( 'en_analisis', 'listo' ), true ) ) {
				continue;
			}
			$n     = Magen_Hub_DB::count_status( $k );
			$tabs .= '<a class="' . ( $cur === $k ? 'is-on' : '' ) . '" href="' . esc_url( self::url( array( 'v' => 'solicitudes', 'status' => $k ) ) ) . '">' . esc_html( $l ) . ' <b>' . (int) $n . '</b></a>';
		}
		$tabs .= '</nav>';
		$cid   = isset( $_GET['client_id'] ) ? absint( $_GET['client_id'] ) : 0; // phpcs:ignore
		$cl    = $cid ? Magen_Hub_DB::client( $cid ) : null;
		$note  = $cl ? '<p class="hc-intro">Solicitudes de <b>' . esc_html( $cl['name'] ) . '</b> · ' . esc_html( $cl['email'] ) . ' · <a href="' . esc_url( self::url( array( 'v' => 'solicitudes' ) ) ) . '">ver todas</a></p>' : '';
		return $tabs . $note . self::list_view( $cur, '' );
	}

	private static function view_pagos() {
		$rows = Magen_Hub_DB::query( array( 'status' => 'pago_verificacion' ) );
		if ( ! $rows ) {
			return '<div class="hc-card"><div class="hc-empty"><span class="hc-empty-ico">' . self::icon( 'check' ) . '</span><h2>Todo conciliado</h2><p>No hay pagos esperando revisión.</p></div></div>';
		}
		$out = '<p class="hc-intro">Compara cada comprobante con tu banco o plataforma. Al aprobar, el cliente ve «En análisis» y recibe un correo; si no aparece el pago, márcalo como no verificado con un motivo.</p><div class="hc-paycards">';
		foreach ( $rows as $r ) {
			$p    = $r['payment'];
			$dups = Magen_Hub_DB::duplicates( $r );
			$img  = '';
			if ( ! empty( $p['receipt']['path'] ) ) {
				$u   = Magen_Hub_Storage::admin_url( $r['id'], 'receipt', '', true );
				$img = 'pdf' === ( $p['receipt']['ext'] ?? '' ) ? '<a class="hc-receipt hc-receipt-pdf" target="_blank" href="' . esc_url( $u ) . '">' . self::icon( 'file' ) . 'Comprobante PDF</a>' : '<a class="hc-receipt" target="_blank" href="' . esc_url( $u ) . '"><img loading="lazy" src="' . esc_url( $u ) . '" alt="Comprobante"></a>';
			}
			$cl   = Magen_Hub_DB::client( $r['client_id'] );
			$out .= '<article class="hc-paycard' . ( $dups ? ' has-dup' : '' ) . '">' . $img . '<div class="hc-paycard-b"><div class="hc-paycard-h"><a href="' . esc_url( self::req_link( $r ) ) . '"><b>' . esc_html( $r['code'] ) . '</b></a>' . self::lang_flag( $cl['lang'] ?? '' ) . '<span class="hc-muted">' . esc_html( self::ago( $r['updated'] ) ) . '</span></div>'
				. '<p class="hc-paycard-c">' . esc_html( $r['client_name'] ) . '</p>'
				. '<dl class="hc-dl hc-dl-tight"><dt>Método</dt><dd>' . esc_html( $p['method_label'] ?? '' ) . '</dd><dt>Referencia</dt><dd><code>' . esc_html( $p['reference'] ?? '' ) . '</code></dd><dt>Monto</dt><dd><b>' . esc_html( $p['amount'] ?? '' ) . '</b> <span class="hc-muted">precio ' . esc_html( $r['price'] ) . '</span></dd><dt>Fecha</dt><dd>' . esc_html( $p['date'] ?? '' ) . '</dd><dt>Banco / titular</dt><dd>' . esc_html( trim( ( $p['bank'] ?? '' ) . ' · ' . ( $p['holder'] ?? '' ), ' ·' ) ) . '</dd></dl>'
				. ( $dups ? '<p class="hc-dup">' . self::icon( 'alert' ) . 'Referencia ya usada en ' . esc_html( implode( ', ', wp_list_pluck( $dups, 'code' ) ) ) . '</p>' : '' )
				. '<div class="hc-actions">' . self::form( 'magen_hub_approve', $r, '<button class="hc-btn hc-btn-ok">' . self::icon( 'check' ) . 'Aprobar pago</button>', $dups ? 'La referencia aparece en otra solicitud. ¿Aprobar de todos modos?' : '' )
				. '<a class="hc-btn hc-btn-ghost" href="' . esc_url( self::req_link( $r ) . '#rechazo' ) . '">No verificado…</a></div></div></article>';
		}
		return $out . '</div>';
	}

	private static function view_analisis() {
		return self::list_view( 'en_analisis', 'Pagos aprobados. Abre los archivos en el analizador NGS y sube el informe final en la ficha de cada solicitud.' );
	}

	private static function view_solicitud() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore
		$r  = Magen_Hub_DB::get( $id );
		if ( ! $r ) {
			return '<div class="hc-card"><div class="hc-empty"><h2>Solicitud no encontrada</h2></div></div>';
		}
		if ( Magen_Hub::operational_only() && ! in_array( $r['status'], array( 'en_analisis', 'listo' ), true ) && ! current_user_can( Magen_Hub::payment_cap() ) ) {
			return '<div class="hc-card"><div class="hc-empty"><h2>' . esc_html( $r['code'] ) . ' todavía no está pagada</h2><p>El pago se revisa en MAGEN Admin (sitio del portal). Cuando se apruebe, la solicitud aparece aquí en «En análisis».</p></div></div>';
		}
		Magen_Hub_DB::audit( 'view_request', $r['id'] );
		$c        = Magen_Hub_DB::client( $r['client_id'] );
		$p        = $r['payment'];
		$dups     = Magen_Hub_DB::duplicates( $r );
		$approved = in_array( $r['status'], array( 'en_analisis', 'listo' ), true );
		$ana_url  = Magen_Hub_NGS::analyzer_url();

		$steps = array( 'pago_verificacion' => 'Pago', 'en_analisis' => 'Análisis', 'listo' => 'Informe entregado' );
		$idx   = array( 'pago_verificacion' => 0, 'pago_rechazado' => 0, 'en_analisis' => 1, 'listo' => 2, 'cancelado' => -1 );
		$cur   = $idx[ $r['status'] ] ?? 0;
		$track = '<ol class="hc-track">';
		$i     = 0;
		foreach ( $steps as $k => $l ) {
			$cls    = $i < $cur || 'listo' === $r['status'] ? 'is-done' : ( $i === $cur ? ( 'pago_rechazado' === $r['status'] ? 'is-bad' : 'is-cur' ) : '' );
			$track .= '<li class="' . $cls . '"><span>' . ( 'is-done' === $cls ? self::icon( 'check' ) : ( $i + 1 ) ) . '</span>' . esc_html( $l ) . '</li>';
			$i++;
		}
		$track .= '</ol>';

		$out  = '<a class="hc-back" href="' . esc_url( self::url( array( 'v' => 'solicitudes' ) ) ) . '">' . self::icon( 'back' ) . 'Solicitudes</a>';
		$out .= '<div class="hc-dhead"><div><h2>' . esc_html( $r['code'] ) . ' ' . self::badge( $r['status'] ) . '</h2><p class="hc-muted">' . esc_html( $r['study_label'] . ' · ' . $r['price'] . ' · recibida ' . self::dt( $r['created'] ) ) . '</p></div>' . $track . '</div>';

		// Payment card.
		$pay = '<div class="hc-card"><div class="hc-card-h"><h2>Pago</h2>' . ( ! empty( $p['result'] ) ? '<span class="hc-pill ' . ( 'aprobado' === $p['result'] ? 'ok' : 'bad' ) . '">' . ( 'aprobado' === $p['result'] ? 'Aprobado' : 'No verificado' ) . '</span>' : '' ) . '</div><div class="hc-paygrid">';
		if ( ! empty( $p['receipt']['path'] ) ) {
			$u    = Magen_Hub_Storage::admin_url( $r['id'], 'receipt', '', true );
			$pay .= 'pdf' === ( $p['receipt']['ext'] ?? '' ) ? '<a class="hc-receipt hc-receipt-pdf" target="_blank" href="' . esc_url( $u ) . '">' . self::icon( 'file' ) . 'Ver comprobante (PDF)</a>' : '<a class="hc-receipt" target="_blank" href="' . esc_url( $u ) . '"><img src="' . esc_url( $u ) . '" alt="Comprobante"></a>';
		} else {
			$pay .= '<div class="hc-receipt hc-receipt-none">Sin comprobante</div>';
		}
		$by   = ! empty( $p['by'] ) ? get_userdata( (int) $p['by'] ) : null;
		$pay .= '<dl class="hc-dl"><dt>Método</dt><dd>' . esc_html( $p['method_label'] ?? '' ) . '</dd><dt>Referencia</dt><dd><code>' . esc_html( $p['reference'] ?? '' ) . '</code></dd><dt>Fecha</dt><dd>' . esc_html( $p['date'] ?? '' ) . '</dd><dt>Monto</dt><dd><b>' . esc_html( $p['amount'] ?? '' ) . '</b> <span class="hc-muted">precio ' . esc_html( $r['price'] ) . '</span></dd><dt>Banco de origen</dt><dd>' . esc_html( ( $p['bank'] ?? '' ) ? $p['bank'] : '—' ) . '</dd><dt>Titular</dt><dd>' . esc_html( $p['holder'] ?? '' ) . '</dd>'
			. ( ! empty( $p['result'] ) ? '<dt>Revisión</dt><dd>' . esc_html( ( $by ? $by->display_name : '' ) . ( ! empty( $p['at_rev'] ) ? ' · ' . wp_date( 'd/m/Y H:i', (int) $p['at_rev'] ) : '' ) ) . '</dd>' : '' ) . '</dl></div>';
		if ( $dups ) {
			$links = array();
			foreach ( $dups as $d ) {
				$links[] = '<a href="' . esc_url( self::url( array( 'v' => 'solicitud', 'id' => $d['request_id'] ) ) ) . '">' . esc_html( $d['code'] ) . '</a> (' . esc_html( $d['client_name'] . ( $d['current'] ? '' : ', comprobante anterior' ) ) . ')';
			}
			$pay .= '<p class="hc-dup">' . self::icon( 'alert' ) . '<span><b>Referencia repetida.</b> Ya se usó en ' . implode( ', ', $links ) . '.</span></p>';
		}
		if ( in_array( $r['status'], array( 'pago_verificacion', 'pago_rechazado' ), true ) ) {
			$pay .= '<div class="hc-actions">' . self::form( 'magen_hub_approve', $r, '<button class="hc-btn hc-btn-ok">' . self::icon( 'check' ) . 'Aprobar pago</button>', $dups ? 'La referencia aparece en otra solicitud. ¿Aprobar de todos modos?' : '' ) . '</div>';
			if ( 'pago_verificacion' === $r['status'] ) {
				$pay .= '<details class="hc-reject" id="rechazo"><summary class="hc-btn hc-btn-ghost">No verificado…</summary>' . self::form( 'magen_hub_reject', $r, '<label>Motivo para el cliente ' . self::lang_flag( $c['lang'] ?? '' ) . '<span class="hc-muted">Lo verá en su perfil y en el correo. Escríbelo en su idioma.</span><textarea name="reason" rows="3" required placeholder="Ej.: la referencia no aparece en nuestra cuenta / el monto no coincide con el precio."></textarea></label><button class="hc-btn hc-btn-bad">Marcar como no verificado</button>' ) . '</details>';
			}
		}
		if ( $r['payments'] ) {
			$pay .= '<h3 class="hc-h3">Comprobantes anteriores</h3><ul class="hc-mini">';
			foreach ( $r['payments'] as $i => $op ) {
				$pay .= '<li>' . esc_html( ( $op['method_label'] ?? '' ) . ' · ref. ' . ( $op['reference'] ?? '' ) . ' · ' . ( $op['amount'] ?? '' ) . ' · ' . ( $op['date'] ?? '' ) ) . ( ! empty( $op['receipt']['path'] ) ? ' · <a target="_blank" href="' . esc_url( Magen_Hub_Storage::admin_url( $r['id'], 'receipt', '', true, $i ) ) . '">ver</a>' : '' ) . '</li>';
			}
			$pay .= '</ul>';
		}
		$pay .= '</div>';

		// Client card.
		$cli = '<div class="hc-card"><div class="hc-card-h"><h2>Cliente</h2>' . self::lang_flag( $c['lang'] ?? '' ) . '</div>';
		if ( $c ) {
			$legal = '';
			foreach ( (array) $c['legal'] as $k => $l ) {
				$legal .= '<li>' . esc_html( $k . ' v' . $l['version'] . ' · ' . wp_date( 'd/m/Y', (int) $l['at'] ) ) . '</li>';
			}
			$cli .= '<dl class="hc-dl"><dt>Nombre</dt><dd><b>' . esc_html( $c['name'] ) . '</b></dd><dt>Correo</dt><dd><a href="mailto:' . esc_attr( $c['email'] ) . '">' . esc_html( $c['email'] ) . '</a></dd><dt>Teléfono</dt><dd>' . esc_html( $c['phone'] ) . '</dd><dt>Documento</dt><dd>' . esc_html( $c['document'] ? Magen_Security::open( $c['document'] ) : '—' ) . '</dd><dt>Legal aceptado</dt><dd>' . ( $legal ? '<ul class="hc-mini">' . $legal . '</ul>' : '—' ) . '</dd></dl>'
				. '<p><a href="' . esc_url( self::url( array( 'v' => 'cliente', 'id' => $c['id'] ) ) ) . '">Ficha del cliente y todas sus solicitudes</a></p>';
		}
		if ( $r['notes'] ) {
			$cli .= '<h3 class="hc-h3">Notas del cliente</h3><p class="hc-note">' . nl2br( esc_html( $r['notes'] ) ) . '</p>';
		}
		$cli .= '</div>';

		// Files and analysis.
		$files = '<div class="hc-card' . ( $approved ? '' : ' is-locked' ) . '"><div class="hc-card-h"><h2>Archivos y análisis</h2>' . ( $approved ? '' : '<span class="hc-pill">Se habilita al aprobar el pago</span>' ) . '</div><ul class="hc-files">';
		foreach ( $r['files'] as $f ) {
			$state = ! empty( $f['deleted'] ) ? 'borrado el ' . wp_date( 'd/m/Y', (int) $f['deleted'] ) : ( ! empty( $f['pulled'] ) ? 'recibido' : 'por recibir del portal' . ( ! empty( $f['error'] ) ? ' · ' . $f['error'] : '' ) );
			$files .= '<li><span class="hc-file-ico">' . self::icon( 'file' ) . '</span><span class="hc-file-n"><b>' . esc_html( $f['name'] ) . '</b><small>' . esc_html( size_format( (int) $f['size'] ) . ' · ' . $state ) . '</small></span><span class="hc-file-a">';
			if ( $approved && ! empty( $f['pulled'] ) && empty( $f['deleted'] ) ) {
				if ( Magen_Hub_NGS::supported( $f['ext'] ) && $ana_url ) {
					$files .= '<a class="hc-btn hc-btn-sm" target="_blank" href="' . esc_url( Magen_Hub_NGS::open_url( $r['id'], $f['id'] ) ) . '">' . self::icon( 'flask' ) . 'Abrir en el analizador</a>';
				} elseif ( ! Magen_Hub_NGS::supported( $f['ext'] ) ) {
					$files .= '<span class="hc-muted" title="El analizador lee PDF y VCF. Un FASTQ necesita antes la llamada de variantes.">FASTQ: necesita llamada de variantes</span>';
				}
				$files .= '<a class="hc-btn hc-btn-sm hc-btn-ghost" href="' . esc_url( Magen_Hub_Storage::admin_url( $r['id'], 'file', $f['id'] ) ) . '">Descargar</a>';
			}
			$files .= '</span></li>';
		}
		$files .= '</ul><div class="hc-actions">';
		if ( array_filter( $r['files'], function ( $x ) { return empty( $x['pulled'] ) && empty( $x['deleted'] ); } ) ) {
			$files .= self::form( 'magen_hub_pull', $r, '<button class="hc-btn hc-btn-ghost hc-btn-sm">Traer archivos del portal ahora</button>' );
		}
		if ( array_filter( $r['files'], function ( $x ) { return ! empty( $x['pulled'] ) && empty( $x['deleted'] ); } ) ) {
			$files .= self::form( 'magen_hub_delete_raw', $r, '<button class="hc-link-bad">Borrar archivos originales del hub</button>', '¿Borrar los archivos originales de este caso? El informe final se conserva.' );
		}
		$files .= '</div></div>';

		// Final report.
		$rep = '<div class="hc-card' . ( $approved ? '' : ' is-locked' ) . '"><div class="hc-card-h"><h2>Informe final</h2></div>';
		if ( ! empty( $r['report']['path'] ) ) {
			$rep .= '<p class="hc-sent">' . self::icon( 'check' ) . '<span>Enviado: <a href="' . esc_url( Magen_Hub_Storage::admin_url( $r['id'], 'report' ) ) . '">' . esc_html( $r['report']['name'] ) . '</a><small>' . esc_html( size_format( (int) $r['report']['size'] ) . ' · ' . wp_date( 'd/m/Y H:i', (int) $r['report']['at'] ) ) . '</small></span></p>';
			if ( ! empty( $r['report']['proteins'] ) ) {
				$rep .= '<p class="hc-muted">Proteínas en 3D: ' . esc_html( implode( ' · ', array_map( function ( $p ) { return ( $p['gene'] ? $p['gene'] : $p['uniprot'] ) . ( $p['marks'] ? ' (' . implode( ', ', wp_list_pluck( $p['marks'], 'label' ) ) . ')' : '' ); }, $r['report']['proteins'] ) ) ) . '</p>';
			}
		}
		if ( $approved ) {
			$rep .= self::form( 'magen_hub_report', $r, '<label class="hc-drop"><input type="file" name="report" accept="application/pdf,.pdf"' . ( empty( $r['report']['path'] ) ? ' required' : '' ) . '><span>' . self::icon( 'file' ) . '<b>Arrastra aquí el PDF del informe</b> o pulsa para elegirlo</span><em class="hc-drop-name"></em></label>' . Magen_Hub_Admin::protein_field( $r, 'hc-prot' ) . '<button class="hc-btn">' . ( empty( $r['report']['path'] ) ? 'Enviar informe al cliente' : 'Actualizar y reenviar' ) . '</button><p class="hc-muted">El PDF y las proteínas en 3D aparecen en la página de resultado del cliente y se le avisa por correo.' . ( empty( $r['report']['path'] ) ? '' : ' Sin PDF nuevo se conserva el anterior.' ) . '</p>', 'Se enviará el informe al cliente. ¿Continuar?', true );
		} else {
			$rep .= '<p class="hc-muted">Disponible cuando el pago esté aprobado.</p>';
		}
		$rep .= '</div>';

		// History and audit.
		$hist = '';
		foreach ( array_reverse( $r['history'] ) as $h ) {
			$by    = ! empty( $h['by'] ) ? get_userdata( (int) $h['by'] ) : null;
			$hist .= '<li><span class="hc-dot hc-st-' . esc_attr( $h['status'] ) . '"></span><div><b>' . esc_html( Magen_Hub::status_label( $h['status'] ) ) . '</b>' . ( ! empty( $h['note'] ) ? ' <span class="hc-muted">' . esc_html( $h['note'] ) . '</span>' : '' ) . '<small>' . esc_html( wp_date( 'd/m/Y H:i', (int) $h['at'] ) . ( $by ? ' · ' . $by->display_name : '' ) ) . '</small></div></li>';
		}
		$aud = '';
		foreach ( Magen_Hub_DB::audit_rows( array( 'request_id' => $r['id'] ), 30 ) as $a ) {
			$u    = $a['user_id'] ? get_userdata( $a['user_id'] ) : null;
			$aud .= '<li><span class="hc-dot"></span><div><b>' . esc_html( self::action_label( $a['action'] ) ) . '</b> <span class="hc-muted">' . esc_html( $a['detail'] ) . '</span><small>' . esc_html( self::dt( $a['at'], 'd/m H:i' ) . ' · ' . ( $u ? $u->display_name : 'sistema' ) ) . '</small></div></li>';
		}

		return $out . '<section class="hc-grid2">' . $pay . $cli . '</section><section class="hc-grid2">' . $files . $rep . '</section>'
			. '<section class="hc-grid2"><div class="hc-card"><div class="hc-card-h"><h2>Historial</h2></div><ul class="hc-feed">' . $hist . '</ul></div><div class="hc-card"><div class="hc-card-h"><h2>Auditoría del caso</h2></div><ul class="hc-feed">' . $aud . '</ul></div></section>';
	}

	private static function state_badge( $state ) {
		$cls = array( '' => 'ok', 'pendiente' => 'warn', 'suspendido' => 'bad', 'anonimizado' => 'mute' );
		return '<span class="hc-pill ' . esc_attr( $cls[ $state ] ?? '' ) . '">' . esc_html( Magen_Hub_Clients::state_label( $state ) ) . '</span>';
	}

	/** Bulk / single account actions: op selector, typed confirmation for destructive ones, optional file deletion. */
	private static function account_controls( $single = false ) {
		$opts = '<option value="">' . ( $single ? 'Elige una acción…' : 'Acción para los marcados…' ) . '</option>';
		foreach ( Magen_Hub_Clients::allowed_ops() as $k => $o ) {
			$opts .= '<option value="' . esc_attr( $k ) . '" data-word="' . esc_attr( $o[2] ) . '">' . esc_html( $o[0] ) . '</option>';
		}
		return '<div class="hc-acct">'
			. '<select name="op" data-hc-op required>' . $opts . '</select>'
			. '<input type="text" name="note" placeholder="Motivo interno (opcional, queda en la auditoría)">'
			. '<label class="hc-acct-files" hidden><input type="checkbox" name="delete_files" value="1" checked> Borrar también sus archivos (originales, comprobantes e informe)</label>'
			. '<label class="hc-acct-word" hidden>Para confirmar escribe <b data-hc-word></b> <input type="text" name="confirm_word" autocomplete="off"></label>'
			. '<button class="hc-btn hc-btn-sm">Aplicar</button>'
			. '</div>'
			. '<p class="hc-acct-help hc-muted"><b>Suspender</b>: no puede entrar al portal ni enviar solicitudes; se puede reactivar. <b>Anonimizar</b>: borra nombre, correo, teléfono, documento y archivos, pero conserva códigos, pagos y la aceptación legal (versiones y fechas). <b>Eliminar</b>: borra la cuenta y sus solicitudes en el hub y en el portal, también el registro legal; si tienes que guardarlo, anonimiza.</p>';
	}

	private static function accounts_form_open() {
		return '<form class="hc-accounts" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="magen_hub_clients">' . wp_nonce_field( 'magen_hub_clients', '_wpnonce', true, false )
			. '<input type="hidden" name="_mh_back" value="' . esc_attr( self::here() ) . '">';
	}

	private static function view_clientes() {
		$q     = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore
		$st    = isset( $_GET['state'] ) ? sanitize_key( $_GET['state'] ) : 'todos'; // phpcs:ignore
		$rows  = Magen_Hub_DB::clients( $q );
		$count = array( 'todos' => count( $rows ), 'activo' => 0, 'suspendido' => 0, 'anonimizado' => 0 );
		foreach ( $rows as $c ) {
			$k = '' === (string) ( $c['state'] ?? '' ) ? 'activo' : $c['state'];
			$count[ $k ] = ( $count[ $k ] ?? 0 ) + 1;
		}
		if ( 'todos' !== $st ) {
			$rows = array_values( array_filter( $rows, function ( $c ) use ( $st ) {
				return ( 'activo' === $st ? '' : $st ) === (string) ( $c['state'] ?? '' );
			} ) );
		}
		$tabs = '<nav class="hc-tabs">';
		foreach ( array( 'todos' => 'Todos', 'activo' => 'Activos', 'suspendido' => 'Suspendidos', 'anonimizado' => 'Anonimizados' ) as $k => $l ) {
			$tabs .= '<a class="' . ( $st === $k ? 'is-on' : '' ) . '" href="' . esc_url( self::url( array_filter( array( 'v' => 'clientes', 'state' => 'todos' === $k ? '' : $k, 's' => $q ) ) ) ) . '">' . esc_html( $l ) . ' <b>' . (int) $count[ $k ] . '</b></a>';
		}
		$tabs .= '</nav>';
		$out = '<div class="hc-row-between">' . $tabs . '<form class="hc-inline" method="get" action="' . esc_url( self::url() ) . '"><input type="hidden" name="v" value="clientes"><input type="search" name="s" value="' . esc_attr( $q ) . '" placeholder="Nombre, correo o teléfono"><button class="hc-btn hc-btn-sm">Buscar</button></form></div>';
		if ( ! $rows ) {
			return $out . '<div class="hc-card"><div class="hc-empty-row">No hay clientes aquí.</div></div>';
		}
		$out .= self::accounts_form_open() . '<div class="hc-card hc-card-flush"><div class="hc-bulkbar">' . self::account_controls() . '</div><div class="hc-table-wrap"><table class="hc-table"><thead><tr><th class="hc-cb"><input type="checkbox" data-hc-all aria-label="Marcar todos"></th><th>Cliente</th><th>Estado</th><th>Teléfono</th><th>Documento</th><th>Idioma</th><th>Solicitudes</th><th>Por conciliar</th><th>Última</th></tr></thead><tbody>';
		foreach ( $rows as $c ) {
			$link = self::url( array( 'v' => 'cliente', 'id' => $c['id'] ) );
			$out .= '<tr data-href="' . esc_url( $link ) . '"><td class="hc-cb"><input type="checkbox" name="client_ids[]" value="' . (int) $c['id'] . '" aria-label="Marcar"></td><td><a href="' . esc_url( $link ) . '"><b>' . esc_html( $c['name'] ) . '</b></a><small>' . esc_html( $c['email'] ) . '</small></td><td>' . self::state_badge( (string) ( $c['state'] ?? '' ) ) . '</td><td>' . esc_html( $c['phone'] ) . '</td><td>' . esc_html( $c['document'] ? Magen_Security::open( $c['document'] ) : '—' ) . '</td><td>' . ( self::lang_flag( $c['lang'] ?? '' ) ? self::lang_flag( $c['lang'] ) : '—' ) . '</td><td>' . (int) $c['n_requests'] . '</td><td>' . ( (int) $c['n_pending'] ? '<b class="hc-warn">' . (int) $c['n_pending'] . '</b>' : '0' ) . '</td><td>' . esc_html( $c['last_request'] ? self::dt( $c['last_request'], 'd/m/Y' ) : '—' ) . '</td></tr>';
		}
		return $out . '</tbody></table></div></div></form>';
	}

	private static function view_cliente() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore
		$c  = Magen_Hub_DB::client( $id );
		if ( ! $c ) {
			return '<a class="hc-back" href="' . esc_url( self::url( array( 'v' => 'clientes' ) ) ) . '">' . self::icon( 'back' ) . 'Clientes</a><div class="hc-card"><div class="hc-empty"><h2>Cliente no encontrado</h2><p>Puede que se haya eliminado. Mira la auditoría.</p></div></div>';
		}
		$state = (string) ( $c['state'] ?? '' );
		$reqs  = Magen_Hub_DB::query( array( 'client_id' => $c['id'] ) );
		$legal = '';
		foreach ( (array) $c['legal'] as $k => $l ) {
			$legal .= '<li>' . esc_html( $k . ' v' . $l['version'] . ' · ' . wp_date( 'd/m/Y', (int) $l['at'] ) ) . '</li>';
		}
		$aud = '';
		foreach ( Magen_Hub_DB::audit_rows( array( 'action' => 'client_' ), 200 ) as $a ) {
			if ( preg_match( '/^Cliente #' . (int) $c['id'] . '\b/', (string) $a['detail'] ) ) {
				$u    = $a['user_id'] ? get_userdata( $a['user_id'] ) : null;
				$aud .= '<li><span class="hc-dot"></span><div><b>' . esc_html( self::action_label( $a['action'] ) ) . '</b> <span class="hc-muted">' . esc_html( $a['detail'] ) . '</span><small>' . esc_html( self::dt( $a['at'], 'd/m/Y H:i' ) . ' · ' . ( $u ? $u->display_name : 'sistema' ) ) . '</small></div></li>';
			}
		}
		$out  = '<a class="hc-back" href="' . esc_url( self::url( array( 'v' => 'clientes' ) ) ) . '">' . self::icon( 'back' ) . 'Clientes</a>';
		$out .= '<div class="hc-dhead"><div><h2>' . esc_html( $c['name'] ) . ' ' . self::state_badge( $state ) . ' ' . self::lang_flag( $c['lang'] ?? '' ) . '</h2><p class="hc-muted">' . esc_html( $c['email'] . ' · cliente desde ' . self::dt( $c['created'], 'd/m/Y' ) ) . ( $state && ! empty( $c['state_note'] ) ? ' · ' . esc_html( $c['state_note'] ) : '' ) . '</p></div></div>';
		$out .= '<section class="hc-grid2"><div class="hc-card"><div class="hc-card-h"><h2>Datos</h2></div><dl class="hc-dl"><dt>Correo</dt><dd>' . esc_html( $c['email'] ) . '</dd><dt>Teléfono</dt><dd>' . esc_html( $c['phone'] ? $c['phone'] : '—' ) . '</dd><dt>Documento</dt><dd>' . esc_html( $c['document'] ? Magen_Security::open( $c['document'] ) : '—' ) . '</dd><dt>Cuenta en el portal</dt><dd>#' . (int) $c['portal_user_id'] . '</dd><dt>Legal aceptado</dt><dd>' . ( $legal ? '<ul class="hc-mini">' . $legal . '</ul>' : '—' ) . '</dd></dl></div>';
		$out .= '<div class="hc-card hc-danger"><div class="hc-card-h"><h2>Acceso y eliminación</h2></div>' . self::accounts_form_open() . '<input type="hidden" name="client_ids[]" value="' . (int) $c['id'] . '"><input type="hidden" name="_mh_list" value="' . esc_attr( self::url( array( 'v' => 'clientes' ) ) ) . '">' . self::account_controls( true ) . '</form></div></section>';
		$out .= '<div class="hc-card hc-card-flush"><div class="hc-card-h hc-pad"><h2>Solicitudes (' . count( $reqs ) . ')</h2></div>' . self::rows_table( $reqs, 'Sin solicitudes.' ) . '</div>';
		$out .= '<div class="hc-card"><div class="hc-card-h"><h2>Historial de la cuenta</h2></div><ul class="hc-feed">' . ( $aud ? $aud : '<li class="hc-muted">Sin cambios de acceso.</li>' ) . '</ul></div>';
		return $out;
	}

	private static function view_envios() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT id, route, payload, attempts, next_try, last_error, status, created FROM ' . Magen_Hub_DB::t( 'outbox' ) . ' ORDER BY id DESC LIMIT 100', ARRAY_A ); // phpcs:ignore
		$ob   = self::outbox_counts();
		$out  = '<p class="hc-intro">Mensajes firmados del hub al portal (estados, informes y ajustes). Si el portal no responde se reintentan solos; aquí ves el error de cada uno.</p>';
		$out .= '<section class="hc-kpis hc-kpis-3"><div class="hc-kpi hc-green"><span class="hc-kpi-n">' . (int) $ob['sent'] . '</span><span class="hc-kpi-l">Entregados</span></div><div class="hc-kpi hc-amber"><span class="hc-kpi-n">' . (int) $ob['pending'] . '</span><span class="hc-kpi-l">Pendientes</span></div><div class="hc-kpi hc-red"><span class="hc-kpi-n">' . (int) $ob['failed'] . '</span><span class="hc-kpi-l">Fallidos</span></div></section>';
		if ( current_user_can( 'manage_options' ) ) {
			$out .= '<div class="hc-actions">' . self::form( 'magen_hub_retry', null, '<button class="hc-btn">Reintentar ahora</button>' ) . '</div>';
		}
		$out .= '<div class="hc-card hc-card-flush"><div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>#</th><th>Mensaje</th><th>Estado</th><th>Intentos</th><th>Próximo intento</th><th>Último error</th><th>Creado</th></tr></thead><tbody>';
		foreach ( (array) $rows as $o ) {
			$pl    = json_decode( (string) $o['payload'], true );
			$what  = isset( $pl['type'] ) ? ( 'status' === $pl['type'] ? 'Estado: ' . Magen_Hub::status_label( $pl['status'] ?? '' ) . ( ! empty( $pl['report_name'] ) ? ' + informe' : '' ) : ( 'config' === $pl['type'] ? 'Ajustes (métodos y estudios)' : $pl['type'] ) ) : $o['route'];
			$out  .= '<tr><td>' . (int) $o['id'] . '</td><td>' . esc_html( $what ) . '</td><td><span class="hc-pill ' . ( 'sent' === $o['status'] ? 'ok' : ( 'failed' === $o['status'] ? 'bad' : '' ) ) . '">' . esc_html( array( 'sent' => 'entregado', 'pending' => 'pendiente', 'failed' => 'fallido' )[ $o['status'] ] ?? $o['status'] ) . '</span></td><td>' . (int) $o['attempts'] . '</td><td>' . esc_html( 'pending' === $o['status'] && (int) $o['next_try'] ? wp_date( 'd/m H:i', (int) $o['next_try'] ) : '—' ) . '</td><td class="hc-err">' . esc_html( $o['last_error'] ) . '</td><td>' . esc_html( self::dt( $o['created'], 'd/m H:i' ) ) . '</td></tr>';
		}
		return $out . '</tbody></table></div></div>';
	}

	private static function view_analizadores() {
		$admin = current_user_can( 'manage_options' );
		$users = Magen_Hub_Analyzers::users();
		$now   = time();
		$day   = 0;
		foreach ( $users as $x ) {
			$last = max( (int) get_user_meta( $x->ID, 'magen_an_last_login', true ), (int) get_user_meta( $x->ID, 'magen_an_last_seen', true ) );
			$day += $last && $now - $last < DAY_IN_SECONDS ? 1 : 0;
		}
		$feed = Magen_Hub_DB::audit_rows( array( 'action' => 'an_' ), 60 );
		$week = count( array_filter( $feed, function ( $a ) use ( $now ) { return 'an_login' === $a['action'] && $now - strtotime( $a['at'] . ' UTC' ) < WEEK_IN_SECONDS; } ) );
		$out  = '<p class="hc-intro">Personas que solo usan los analizadores. Entran con su usuario y ven únicamente la página <a href="' . esc_url( Magen_Hub_Analyzers::url() ) . '" target="_blank" rel="noopener">' . esc_html( wp_parse_url( Magen_Hub_Analyzers::url(), PHP_URL_PATH ) ) . '</a> (analizadores, antes y después, demo de MAGEN Fit y videos); el resto del sitio y el panel les quedan cerrados. Aquí ves cuándo se conectaron.</p>';
		$out .= '<section class="hc-kpis hc-kpis-3"><div class="hc-kpi hc-green"><span class="hc-kpi-n">' . count( $users ) . '</span><span class="hc-kpi-l">Con acceso</span></div><div class="hc-kpi hc-amber"><span class="hc-kpi-n">' . (int) $day . '</span><span class="hc-kpi-l">Conectados en las últimas 24 h</span></div><div class="hc-kpi"><span class="hc-kpi-n">' . (int) $week . '</span><span class="hc-kpi-l">Inicios de sesión en 7 días</span></div></section>';
		if ( $admin && ! get_user_by( 'login', Magen_Hub_Analyzers::SEED ) ) {
			$out .= '<div class="hc-toast is-err" role="status">La cuenta <b>' . esc_html( Magen_Hub_Analyzers::SEED ) . '</b> todavía no existe en este sitio. Créala abajo y tendrá el rol Analizadores (en cuanto exista, lo recibe sola).</div>';
		}
		if ( $admin ) {
			$out .= '<section class="hc-grid2"><div class="hc-card"><div class="hc-card-h"><h2>Dar acceso a una cuenta existente</h2></div>' . self::form( 'magen_hub_an_grant', null, '<p class="hc-muted">Usuario o correo. Si es del equipo conserva sus permisos; si no, queda solo con los analizadores.</p><p><input type="text" name="who" required placeholder="usuario o correo" style="width:100%"></p><button class="hc-btn">Dar acceso</button>' ) . '</div>';
			$out .= '<div class="hc-card"><div class="hc-card-h"><h2>Crear un usuario Analizadores</h2></div>' . self::form( 'magen_hub_an_create', null, '<p class="hc-muted">Solo tendrá acceso a la página Analizadores. Si dejas la contraseña vacía, le llega un correo para crearla.</p><p><input type="text" name="login" required placeholder="usuario" value="' . esc_attr( get_user_by( 'login', Magen_Hub_Analyzers::SEED ) ? '' : Magen_Hub_Analyzers::SEED ) . '" style="width:100%"></p><p><input type="email" name="email" required placeholder="correo" style="width:100%"></p><p><input type="text" name="name" placeholder="nombre (opcional)" style="width:100%"></p><p><input type="text" name="pass" autocomplete="new-password" minlength="10" placeholder="contraseña (opcional: 10 caracteres o más, con letras y números)" style="width:100%"></p><button class="hc-btn">Crear usuario Analizadores</button>' ) . '</div></section>';
		}
		if ( $admin ) {
			$cases = Magen_Hub_Cases::all();
			$out  .= '<div class="hc-card"><div class="hc-card-h"><h2>Casos «Antes y después» (' . count( $cases ) . ')</h2></div>'
				. '<p class="hc-muted">El informe del laboratorio al lado del resultado de Magen Fold, solo para mirar en la página Analizadores: sin descarga ni impresión, con marca de agua de quien lo mira. Sube el paquete <code>casos-antes-despues.zip</code> (puedes elegir varios a la vez); un caso con el mismo código se reemplaza. Límite de subida de este sitio: ' . esc_html( size_format( wp_max_upload_size() ) ) . '.</p>'
				. ( $cases ? '<p class="hc-muted">Cargados: ' . esc_html( implode( ', ', wp_list_pluck( $cases, 'code' ) ) ) . '</p>' : '' )
				. str_replace( '<form ', '<form data-hc-max="' . (int) wp_max_upload_size() . '" ', self::form( 'magen_hub_cases_upload', null, '<p><input type="file" name="zips[]" accept=".zip,application/zip" multiple required></p><button class="hc-btn">Subir casos</button>', '', true ) )
				. '<p class="hc-muted">Si el hosting no deja subir el zip por tamaño, cópialo con el administrador de archivos a <code>' . esc_html( Magen_Hub_Cases::inbox_label() ) . '</code> y pulsa «Importar de la carpeta»' . ( Magen_Hub_Cases::inbox_count() ? ' (hay ' . (int) Magen_Hub_Cases::inbox_count() . ' esperando)' : '' ) . '.</p>'
				. self::form( 'magen_hub_cases_folder', null, '<button class="hc-btn hc-btn-sm">Importar de la carpeta</button>', '', false, 'hc-inline' )
				. ( $cases ? self::form( 'magen_hub_cases_clear', null, '<button class="hc-btn hc-btn-sm hc-btn-danger">Borrar todos los casos</button>', '¿Borrar los ' . count( $cases ) . ' casos de «Antes y después»?', false, 'hc-inline' ) : '' )
				. '</div>';
		}
		if ( $admin ) {
			$out .= Magen_Hub_Docs::console_card( function () { return call_user_func_array( array( __CLASS__, 'form' ), func_get_args() ); } );
		}
		$tools = Magen_Hub_Analyzers::analyzers();
		$out  .= '<div class="hc-card hc-card-flush"><div class="hc-card-h hc-pad"><h2>Usuarios con acceso (' . count( $users ) . ')</h2></div><div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Usuario</th><th>Última conexión</th><th>Última actividad</th><th>Conexiones</th>' . ( $admin ? '<th></th>' : '' ) . '</tr></thead><tbody>';
		if ( ! $users ) {
			$out .= '<tr><td colspan="5" class="hc-muted">Nadie tiene todavía el rol Analizadores.</td></tr>';
		}
		foreach ( $users as $x ) {
			$login = (int) get_user_meta( $x->ID, 'magen_an_last_login', true );
			$seen  = (int) get_user_meta( $x->ID, 'magen_an_last_seen', true );
			$tool  = (string) get_user_meta( $x->ID, 'magen_an_last_tool', true );
			$ip    = (string) get_user_meta( $x->ID, 'magen_an_last_ip', true );
			$out  .= '<tr><td><strong>' . esc_html( $x->display_name ) . '</strong><small>' . esc_html( $x->user_login . ' · ' . $x->user_email ) . '</small></td>'
				. '<td>' . ( $login ? esc_html( wp_date( 'd/m/Y H:i', $login ) ) . '<small>hace ' . esc_html( human_time_diff( $login, $now ) ) . ( $ip ? ' · IP ' . esc_html( $ip ) : '' ) . '</small>' : '<span class="hc-muted">Nunca</span>' ) . '</td>'
				. '<td>' . ( $seen ? esc_html( wp_date( 'd/m/Y H:i', $seen ) ) . '<small>' . esc_html( isset( $tools[ $tool ] ) ? $tools[ $tool ]['name'] : 'Página Analizadores' ) . '</small>' : '—' ) . '</td>'
				. '<td>' . (int) get_user_meta( $x->ID, 'magen_an_logins', true ) . '</td>';
			if ( $admin ) {
				$out .= '<td class="hc-row-actions">' . self::form( 'magen_hub_an_reset', null, '<input type="hidden" name="user_id" value="' . (int) $x->ID . '"><button class="hc-btn hc-btn-sm">Enlace de contraseña</button>', '', false, 'hc-inline' )
					. self::form( 'magen_hub_an_revoke', null, '<input type="hidden" name="user_id" value="' . (int) $x->ID . '"><button class="hc-btn hc-btn-sm hc-btn-danger">Quitar acceso</button>', '¿Quitar el acceso a los analizadores a ' . $x->user_login . '?', false, 'hc-inline' ) . '</td>';
			}
			$out .= '</tr>';
		}
		$out .= '</tbody></table></div></div>';
		$out .= self::mktfit_block( $admin, $now );
		$out .= '<div class="hc-card hc-card-flush"><div class="hc-card-h hc-pad"><h2>Conexiones y actividad</h2></div><div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Fecha</th><th>Usuario</th><th>Qué</th><th>IP</th></tr></thead><tbody>';
		if ( ! $feed ) {
			$out .= '<tr><td colspan="4" class="hc-muted">Todavía no hay conexiones.</td></tr>';
		}
		foreach ( $feed as $a ) {
			$u    = $a['user_id'] ? get_userdata( $a['user_id'] ) : null;
			$out .= '<tr><td>' . esc_html( self::dt( $a['at'], 'd/m/Y H:i' ) ) . '<small>' . esc_html( self::ago( $a['at'] ) ) . '</small></td><td>' . esc_html( $u ? $u->display_name : '—' ) . '</td><td>' . esc_html( self::action_label( $a['action'] ) ) . ( in_array( $a['action'], array( 'an_open', 'an_case', 'an_doc', 'an_granted', 'an_revoked', 'an_reset' ), true ) ? '<small>' . esc_html( $a['detail'] ) . '</small>' : '' ) . '</td><td>' . esc_html( $a['ip'] ) . '</td></tr>';
		}
		return $out . '</tbody></table></div></div>';
	}

	/** Role «mktfit» (pedido de muo, 14-dic): who can enter the MAGEN Fit marketing page, and when they connected. */
	private static function mktfit_block( $admin, $now ) {
		$users = Magen_Hub_MktFit::users();
		$url   = Magen_Hub_MktFit::url();
		$seed  = Magen_Hub_MktFit::seed_user() ? '' : Magen_Hub_MktFit::SEED;
		$out   = '<section class="hc-card" id="mktfit"><div class="hc-card-h"><h2>Rol mktfit · página MKT Fit (' . count( $users ) . ')</h2></div>'
			. '<p class="hc-muted">Personas de marketing de MAGEN Fit. Entran con su usuario y solo ven la página <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( wp_parse_url( $url, PHP_URL_PATH ) ) . '</a>: portada, especialistas, público general, los dos demos y los reels para Instagram (que pueden descargar). El resto del sitio y el panel les quedan cerrados.</p>';
		if ( isset( $_GET['magen_msg'] ) && 'mktfit' === ( $_GET['magen_box'] ?? '' ) ) { // phpcs:ignore
			$ok   = isset( $_GET['magen_ok'] ) && '1' === $_GET['magen_ok']; // phpcs:ignore
			$out .= '<div class="hc-msg ' . ( $ok ? 'is-ok' : 'is-err' ) . '" role="status">' . esc_html( sanitize_text_field( wp_unslash( $_GET['magen_msg'] ) ) ) . '</div>'; // phpcs:ignore
		}
		if ( $admin ) {
			$out .= '<div class="hc-grid2"><div>' . self::form( 'magen_hub_mk_grant', null, '<h3>Dar el rol a una cuenta existente</h3><p class="hc-muted">Usuario o correo. Si es del equipo o de Analizadores, conserva lo que tiene.</p><p><input type="text" name="who" required placeholder="usuario o correo" style="width:100%"></p><button class="hc-btn">Dar acceso a MKT Fit</button>' ) . '</div>'
				. '<div>' . self::form( 'magen_hub_mk_create', null, '<h3>Crear un usuario mktfit</h3><p class="hc-muted">Si dejas la contraseña vacía, le llega un correo para crearla.</p><p><input type="text" name="login" required placeholder="usuario" value="' . esc_attr( $seed ) . '" style="width:100%"></p><p><input type="email" name="email" required placeholder="correo" value="' . esc_attr( $seed ) . '" style="width:100%"></p><p><input type="text" name="name" placeholder="nombre (opcional)" value="' . esc_attr( $seed ? 'MAGEN Fit Demo' : '' ) . '" style="width:100%"></p><p><input type="text" name="pass" autocomplete="new-password" minlength="10" placeholder="contraseña (opcional: 10 caracteres o más, con letras y números)" style="width:100%"></p><button class="hc-btn">Crear usuario mktfit</button>' ) . '</div></div>';
		}
		if ( $admin ) {
			list( $rdir ) = Magen_Hub_MktFit::reel_dir();
			$have         = array();
			foreach ( Magen_Hub_MktFit_Page::reels() as $r ) {
				if ( is_file( $rdir . $r['file'] . '.mp4' ) ) {
					$have[] = $r['file'];
				}
			}
			$out .= '<h3 style="margin-top:18px">Reels de Instagram (' . count( $have ) . ' de ' . count( Magen_Hub_MktFit_Page::reels() ) . ' subidos)</h3><p class="hc-muted">Elige los <code>.mp4</code> y sus portadas <code>.jpg</code> del paquete de reels (puedes elegir varios a la vez; uno con el mismo nombre se reemplaza). Límite de subida de este sitio: ' . esc_html( size_format( wp_max_upload_size() ) ) . ' por envío. Si no deja, cópialos a <code>wp-content/uploads/magen-hub/mktfit/</code>.</p>'
				. str_replace( '<form ', '<form data-hc-max="' . (int) wp_max_upload_size() . '" ', self::form( 'magen_hub_mk_reels', null, '<p><input type="file" name="reels[]" accept=".mp4,.jpg,video/mp4,image/jpeg" multiple required></p><button class="hc-btn">Subir reels</button>', '', true ) );
		}
		$out .= '<div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Usuario</th><th>Última conexión</th><th>Última actividad</th><th>Conexiones</th>' . ( $admin ? '<th></th>' : '' ) . '</tr></thead><tbody>';
		if ( ! $users ) {
			$out .= '<tr><td colspan="5" class="hc-muted">Nadie tiene todavía el rol mktfit.</td></tr>';
		}
		foreach ( $users as $x ) {
			$login = (int) get_user_meta( $x->ID, 'magen_mk_last_login', true );
			$seen  = (int) get_user_meta( $x->ID, 'magen_mk_last_seen', true );
			$ip    = (string) get_user_meta( $x->ID, 'magen_mk_last_ip', true );
			$out  .= '<tr><td><strong>' . esc_html( $x->display_name ) . '</strong><small>' . esc_html( $x->user_login . ' · ' . $x->user_email ) . '</small></td>'
				. '<td>' . ( $login ? esc_html( wp_date( 'd/m/Y H:i', $login ) ) . '<small>hace ' . esc_html( human_time_diff( $login, $now ) ) . ( $ip ? ' · IP ' . esc_html( $ip ) : '' ) . '</small>' : '<span class="hc-muted">Nunca</span>' ) . '</td>'
				. '<td>' . ( $seen ? esc_html( wp_date( 'd/m/Y H:i', $seen ) ) . '<small>Página MKT Fit</small>' : '—' ) . '</td>'
				. '<td>' . (int) get_user_meta( $x->ID, 'magen_mk_logins', true ) . '</td>';
			if ( $admin ) {
				$out .= '<td class="hc-row-actions">' . self::form( 'magen_hub_mk_reset', null, '<input type="hidden" name="user_id" value="' . (int) $x->ID . '"><button class="hc-btn hc-btn-sm">Enlace de contraseña</button>', '', false, 'hc-inline' )
					. self::form( 'magen_hub_mk_revoke', null, '<input type="hidden" name="user_id" value="' . (int) $x->ID . '"><button class="hc-btn hc-btn-sm hc-btn-danger">Quitar acceso</button>', '¿Quitar el acceso a MKT Fit a ' . $x->user_login . '?', false, 'hc-inline' ) . '</td>';
			}
			$out .= '</tr>';
		}
		$out .= '</tbody></table></div>';
		$feed = Magen_Hub_DB::audit_rows( array( 'action' => 'mk_' ), 30 );
		if ( $feed ) {
			$out .= '<h3 style="margin-top:18px">Actividad reciente</h3><div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Fecha</th><th>Usuario</th><th>Qué</th><th>IP</th></tr></thead><tbody>';
			foreach ( $feed as $a ) {
				$u    = $a['user_id'] ? get_userdata( $a['user_id'] ) : null;
				$out .= '<tr><td>' . esc_html( self::dt( $a['at'], 'd/m/Y H:i' ) ) . '<small>' . esc_html( self::ago( $a['at'] ) ) . '</small></td><td>' . esc_html( $u ? $u->display_name : '—' ) . '</td><td>' . esc_html( self::action_label( $a['action'] ) ) . ( in_array( $a['action'], array( 'mk_download', 'mk_granted', 'mk_revoked', 'mk_reset', 'mk_reels' ), true ) ? '<small>' . esc_html( $a['detail'] ) . '</small>' : '' ) . '</td><td>' . esc_html( $a['ip'] ) . '</td></tr>';
			}
			$out .= '</tbody></table></div>';
		}
		return $out . '</section>';
	}

	private static function view_auditoria() {
		$out = '<p class="hc-intro">Quién vio, descargó o cambió cada caso, y los accesos a la API.</p><div class="hc-card hc-card-flush"><div class="hc-table-wrap"><table class="hc-table"><thead><tr><th>Fecha</th><th>Acción</th><th>Solicitud</th><th>Usuario</th><th>IP</th><th>Detalle</th></tr></thead><tbody>';
		foreach ( Magen_Hub_DB::audit_rows( array(), 200 ) as $a ) {
			$u    = $a['user_id'] ? get_userdata( $a['user_id'] ) : null;
			$rq   = $a['request_id'] ? '<a href="' . esc_url( self::url( array( 'v' => 'solicitud', 'id' => $a['request_id'] ) ) ) . '">#' . (int) $a['request_id'] . '</a>' : '—';
			$out .= '<tr><td>' . esc_html( self::dt( $a['at'], 'd/m/Y H:i' ) ) . '</td><td>' . esc_html( self::action_label( $a['action'] ) ) . '</td><td>' . $rq . '</td><td>' . esc_html( $u ? $u->display_name : 'sistema' ) . '</td><td>' . esc_html( $a['ip'] ) . '</td><td class="hc-muted">' . esc_html( $a['detail'] ) . '</td></tr>';
		}
		return $out . '</tbody></table></div></div>';
	}
}
