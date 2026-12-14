<?php
/**
 * wp-admin: requests (list with filters and detail with payment review), clients, settings, audit log and outbox.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_init', array( __CLASS__, 'console_redirect' ) );
		foreach ( array( 'approve', 'reject', 'report', 'save', 'test', 'retry', 'pull', 'delete_raw' ) as $a ) {
			add_action( 'admin_post_magen_hub_' . $a, array( __CLASS__, 'do_' . $a ) );
		}
	}

	public static function menu() {
		$n      = Magen_Hub_DB::count_status( 'pago_verificacion' );
		$bubble = $n ? ' <span class="awaiting-mod mh-count"><span class="pending-count">' . (int) $n . '</span></span>' : '';
		add_menu_page( 'MAGEN Hub', 'MAGEN Hub' . $bubble, Magen_Hub::CAP, 'magen-hub', array( __CLASS__, 'page_requests' ), 'dashicons-shield-alt', 57 );
		add_submenu_page( 'magen-hub', 'Solicitudes', 'Solicitudes' . $bubble, Magen_Hub::CAP, 'magen-hub', array( __CLASS__, 'page_requests' ) );
		add_submenu_page( 'magen-hub', 'Clientes', 'Clientes', Magen_Hub::CAP, 'magen-hub-clients', array( __CLASS__, 'page_clients' ) );
		add_submenu_page( 'magen-hub', 'Ajustes', 'Ajustes', 'manage_options', 'magen-hub-settings', array( __CLASS__, 'page_settings' ) );
		add_submenu_page( 'magen-hub', 'Auditoría', 'Auditoría', Magen_Hub::CAP, 'magen-hub-audit', array( __CLASS__, 'page_audit' ) );
		add_submenu_page( 'magen-hub', 'Cola de envíos', 'Cola de envíos', 'manage_options', 'magen-hub-outbox', array( __CLASS__, 'page_outbox' ) );
		add_submenu_page( 'magen-hub', 'Panel del hub', 'Abrir el panel ↗', Magen_Hub::CAP, 'magen-hub-console', array( __CLASS__, 'page_console' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'magen-hub' ) ) {
			return;
		}
		wp_enqueue_style( 'magen-hub-admin', MAGEN_HUB_URL . 'assets/hub-admin.css', array(), MAGEN_HUB_VERSION );
		wp_enqueue_script( 'magen-hub-admin', MAGEN_HUB_URL . 'assets/hub-admin.js', array(), MAGEN_HUB_VERSION, true );
	}

	public static function notices() {
		if ( ! Magen_Hub::can() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$s      = Magen_Hub::settings();
		if ( current_user_can( 'manage_options' ) && ! $s['portal_url'] ) {
			echo '<div class="notice notice-warning"><p><strong>MAGEN Hub:</strong> falta conectar el portal de clientes. <a href="' . esc_url( admin_url( 'admin.php?page=magen-hub-settings' ) ) . '">Ir a Ajustes</a>.</p></div>';
		}
		$n = Magen_Hub_DB::count_status( 'pago_verificacion' );
		if ( $n && $screen && 'dashboard' === $screen->id ) {
			echo '<div class="notice notice-info"><p><strong>MAGEN Hub:</strong> ' . sprintf( esc_html( _n( 'Hay %d pago por verificar.', 'Hay %d pagos por verificar.', $n, 'magen-hub' ) ), (int) $n ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=magen-hub&status=pago_verificacion' ) ) . '">Revisar</a></p></div>';
		}
		if ( isset( $_GET['magen_msg'] ) ) { // phpcs:ignore
			$ok = isset( $_GET['magen_ok'] ) && '1' === $_GET['magen_ok']; // phpcs:ignore
			echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['magen_msg'] ) ) ) . '</p></div>'; // phpcs:ignore
		}
	}

	private static function back( $args, $msg, $ok = true ) {
		// Actions sent from the Hub console (front-end dashboard) go back to the console page they came from.
		$console = isset( $_REQUEST['_mh_back'] ) ? esc_url_raw( wp_unslash( $_REQUEST['_mh_back'] ) ) : ''; // phpcs:ignore
		if ( $console && Magen_Hub_Console::back_ok( $console ) ) {
			wp_safe_redirect( add_query_arg( array( 'magen_msg' => rawurlencode( $msg ), 'magen_ok' => $ok ? 1 : 0 ), remove_query_arg( array( 'magen_msg', 'magen_ok' ), $console ) ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( array_merge( $args, array( 'magen_msg' => rawurlencode( $msg ), 'magen_ok' => $ok ? 1 : 0 ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function guard( $action, $cap = null ) {
		$cap = $cap ? $cap : Magen_Hub::CAP;
		if ( ! ( current_user_can( $cap ) || current_user_can( 'manage_options' ) ) || ! check_admin_referer( $action ) ) {
			wp_die( 'No autorizado.', 'MAGEN Hub', array( 'response' => 403 ) );
		}
	}

	private static function request_from_post( $action ) {
		$id = isset( $_POST['request_id'] ) ? absint( $_POST['request_id'] ) : 0; // phpcs:ignore
		self::guard( $action . '_' . $id, in_array( $action, array( 'magen_hub_approve', 'magen_hub_reject' ), true ) ? Magen_Hub::payment_cap() : null );
		$r = Magen_Hub_DB::get( $id );
		if ( ! $r ) {
			wp_die( 'Solicitud no encontrada.' );
		}
		return $r;
	}

	/* ---------- actions on a request ---------- */

	public static function do_approve() {
		$r = self::request_from_post( 'magen_hub_approve' );
		if ( ! in_array( $r['status'], array( 'pago_verificacion', 'pago_rechazado' ), true ) ) {
			self::back( array( 'page' => 'magen-hub', 'view' => $r['id'] ), 'El pago de esta solicitud ya estaba resuelto.', false );
		}
		$p           = $r['payment'];
		$p['result'] = 'aprobado';
		$p['by']     = get_current_user_id();
		$p['at_rev'] = time();
		Magen_Hub_DB::update( $r['id'], array( 'payment' => $p, 'reason' => '' ) );
		Magen_Hub_DB::set_status( $r['id'], 'en_analisis', 'Pago aprobado' );
		Magen_Hub_DB::audit( 'payment_approved', $r['id'], $p['method_label'] . ' ' . $p['reference'] );
		Magen_Hub_API::push_status( Magen_Hub_DB::get( $r['id'] ) );
		do_action( 'magen_hub_payment_approved', Magen_Hub_DB::get( $r['id'] ) );
		self::back( array( 'page' => 'magen-hub', 'view' => $r['id'] ), 'Pago aprobado. El cliente ya ve «En análisis» y recibió un correo.' );
	}

	public static function do_reject() {
		$r      = self::request_from_post( 'magen_hub_reject' );
		$reason = isset( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reason'] ) ) : ''; // phpcs:ignore
		if ( '' === trim( $reason ) ) {
			self::back( array( 'page' => 'magen-hub', 'view' => $r['id'] ), 'Escribe el motivo para el cliente.', false );
		}
		if ( 'pago_verificacion' !== $r['status'] ) {
			self::back( array( 'page' => 'magen-hub', 'view' => $r['id'] ), 'Solo se puede marcar «No verificado» un pago en verificación.', false );
		}
		$p           = $r['payment'];
		$p['result'] = 'rechazado';
		$p['by']     = get_current_user_id();
		$p['at_rev'] = time();
		Magen_Hub_DB::update( $r['id'], array( 'payment' => $p, 'reason' => $reason ) );
		Magen_Hub_DB::set_status( $r['id'], 'pago_rechazado', $reason );
		Magen_Hub_DB::audit( 'payment_rejected', $r['id'], $reason );
		Magen_Hub_API::push_status( Magen_Hub_DB::get( $r['id'] ) );
		self::back( array( 'page' => 'magen-hub', 'view' => $r['id'] ), 'Pago marcado como no verificado. El cliente puede subir un comprobante nuevo sin volver a subir sus archivos.' );
	}

	public static function do_report() {
		$r = self::request_from_post( 'magen_hub_report' );
		if ( ! in_array( $r['status'], array( 'en_analisis', 'listo' ), true ) ) {
			self::back( array( 'page' => 'magen-hub', 'view' => $r['id'] ), 'Primero hay que aprobar el pago.', false );
		}
		$back = array( 'page' => 'magen-hub', 'view' => $r['id'] );
		$f    = isset( $_FILES['report'] ) ? $_FILES['report'] : null; // phpcs:ignore
		$has  = $f && empty( $f['error'] ) && is_uploaded_file( $f['tmp_name'] );
		if ( ! $has && empty( $r['report']['path'] ) ) {
			self::back( $back, 'Elige el PDF del informe final.', false );
		}
		if ( $has ) {
			$bytes = (string) file_get_contents( $f['tmp_name'] );
			if ( 0 !== strpos( $bytes, '%PDF' ) ) {
				self::back( $back, 'El informe tiene que ser un PDF.', false );
			}
			if ( strlen( $bytes ) > 40 * MB_IN_BYTES ) {
				self::back( $back, 'El PDF supera 40 MB.', false );
			}
			$name = sanitize_file_name( wp_basename( $f['name'] ) );
			if ( 'pdf' !== Magen_Hub_Storage::ext_of( $name ) ) {
				$name .= '.pdf';
			}
			$file = Magen_Hub_Storage::store_bytes( $bytes, $name, $r['uid'] );
			if ( is_wp_error( $file ) ) {
				self::back( $back, $file->get_error_message(), false );
			}
			if ( ! empty( $r['report']['path'] ) ) {
				Magen_Hub_Storage::delete_file( $r['report']['path'] );
			}
			$file['by'] = get_current_user_id();
		} else {
			$file = $r['report'];
		}
		// 3D structures for the client's result page (one variant per line).
		$lines            = isset( $_POST['proteins'] ) ? sanitize_textarea_field( wp_unslash( $_POST['proteins'] ) ) : ''; // phpcs:ignore
		list( $prot, $warn ) = Magen_Hub_Protein::build( $r, $lines );
		$file['proteins'] = $prot;
		Magen_Hub_DB::update( $r['id'], array( 'report' => $file ) );
		Magen_Hub_DB::set_status( $r['id'], 'listo', ( $has ? 'Informe enviado: ' : 'Informe actualizado: ' ) . $file['name'] . ( $prot ? ' · 3D: ' . implode( ', ', wp_list_pluck( $prot, 'gene' ) ) : '' ) );
		Magen_Hub_DB::audit( 'report_sent', $r['id'], $file['name'] . ' · ' . substr( $file['sha256'], 0, 16 ) . ( $prot ? ' · ' . count( $prot ) . ' estructura(s)' : '' ) );
		Magen_Hub_API::push_status( Magen_Hub_DB::get( $r['id'] ), true );
		$msg = 'Informe enviado' . ( $prot ? ' con ' . count( $prot ) . ' proteína(s) en 3D' : '' ) . '. Aparecerá en el perfil del cliente (si el portal no responde, se reintenta solo).';
		if ( $warn ) {
			$msg .= ' Ojo: ' . implode( ' ', $warn );
		}
		self::back( $back, $msg, ! $warn );
	}

	public static function do_pull() {
		$r = self::request_from_post( 'magen_hub_pull' );
		$files = $r['files'];
		foreach ( $files as $i => $f ) {
			if ( empty( $f['pulled'] ) ) {
				$files[ $i ]['attempts'] = 0;
				$files[ $i ]['next_try'] = 0;
			}
		}
		Magen_Hub_DB::update( $r['id'], array( 'files' => $files ) );
		Magen_Hub_Storage::pull_request( $r['id'] );
		self::back( array( 'page' => 'magen-hub', 'view' => $r['id'] ), 'Descarga desde el portal intentada. Revisa el estado de cada archivo.' );
	}

	public static function do_delete_raw() {
		$r = self::request_from_post( 'magen_hub_delete_raw' );
		Magen_Hub_Storage::delete_raw( $r, 'manual_delete' );
		self::back( array( 'page' => 'magen-hub', 'view' => $r['id'] ), 'Archivos originales borrados del hub.' );
	}

	/* ---------- settings ---------- */

	public static function do_save() {
		self::guard( 'magen_hub_save', 'manage_options' );
		$in = wp_unslash( $_POST ); // phpcs:ignore
		$s  = Magen_Hub::settings();
		$s['portal_url']   = esc_url_raw( trim( (string) $in['portal_url'] ) );
		$secret            = trim( (string) $in['shared_secret'] );
		if ( '' !== $secret ) {
			if ( strlen( $secret ) < 32 ) {
				self::back( array( 'page' => 'magen-hub-settings' ), 'La clave compartida debe tener al menos 32 caracteres.', false );
			}
			$s['shared_secret'] = $secret;
		}
		$s['allowed_ips']  = sanitize_textarea_field( $in['allowed_ips'] );
		$s['notify_email'] = sanitize_text_field( $in['notify_email'] );
		$s['analyzer_url'] = esc_url_raw( trim( (string) $in['analyzer_url'] ) );
		$s['delete_days']  = max( 0, (int) $in['delete_days'] );
		$slug              = sanitize_title( isset( $in['console_slug'] ) ? (string) $in['console_slug'] : '' );
		$s['console_slug'] = '' !== $slug ? $slug : 'hub';
		$an                = sanitize_title( isset( $in['analyzers_slug'] ) ? (string) $in['analyzers_slug'] : '' );
		$s['analyzers_slug'] = '' !== $an && $an !== $s['console_slug'] ? $an : 'analizadores';
		$mk                = sanitize_title( isset( $in['mktfit_slug'] ) ? (string) $in['mktfit_slug'] : '' );
		$s['mktfit_slug']  = '' !== $mk && ! in_array( $mk, array( $s['console_slug'], $s['analyzers_slug'] ), true ) ? $mk : 'mkt-fit';
		$s['cario_url']    = esc_url_raw( trim( (string) ( $in['cario_url'] ?? '' ) ) );
		$dir               = untrailingslashit( trim( (string) $in['private_dir'] ) );
		if ( $dir && $dir !== $s['private_dir'] ) {
			if ( Magen_Hub_Storage::prepare_dir( $dir ) && wp_is_writable( $dir ) ) {
				$s['private_dir'] = $dir;
			}
		}
		$methods = array();
		foreach ( (array) ( isset( $in['methods'] ) ? $in['methods'] : array() ) as $m ) {
			$label = sanitize_text_field( $m['label'] );
			if ( '' === $label ) {
				continue;
			}
			$key       = sanitize_key( '' !== trim( (string) $m['key'] ) ? $m['key'] : str_replace( '-', '_', sanitize_title( $label ) ) );
			$methods[] = array( 'key' => $key, 'label' => $label, 'details' => sanitize_textarea_field( $m['details'] ), 'active' => empty( $m['active'] ) ? 0 : 1 );
		}
		$studies = array();
		foreach ( (array) ( isset( $in['studies'] ) ? $in['studies'] : array() ) as $st ) {
			$label = sanitize_text_field( $st['label'] );
			if ( '' === $label ) {
				continue;
			}
			$key       = sanitize_key( '' !== trim( (string) $st['key'] ) ? $st['key'] : str_replace( '-', '_', sanitize_title( $label ) ) );
			$studies[] = array( 'key' => $key, 'label' => $label, 'price' => sanitize_text_field( $st['price'] ), 'currency' => sanitize_text_field( $st['currency'] ), 'description' => sanitize_text_field( $st['description'] ) );
		}
		$s['methods'] = $methods;
		$s['studies'] = $studies;
		update_option( 'magen_hub_settings', $s );
		Magen_Hub_API::push_config();
		self::back( array( 'page' => 'magen-hub-settings' ), 'Ajustes guardados y enviados al portal.' );
	}

	public static function do_test() {
		self::guard( 'magen_hub_test', 'manage_options' );
		$s = Magen_Hub::settings();
		list( $code, $data, $err ) = Magen_Hub_Signer::request( $s['portal_url'], $s['shared_secret'], 'GET', '/magen-portal/v1/ping', null, array( 'timeout' => 10 ) );
		if ( $err ) {
			self::back( array( 'page' => 'magen-hub-settings' ), 'Sin conexión con el portal: ' . $err, false );
		}
		Magen_Hub_API::push_config();
		self::back( array( 'page' => 'magen-hub-settings' ), 'Conexión correcta con MAGEN Portal ' . ( isset( $data['version'] ) ? $data['version'] : '' ) . '. Métodos de pago y estudios enviados.' );
	}

	public static function do_retry() {
		global $wpdb;
		self::guard( 'magen_hub_retry', 'manage_options' );
		$wpdb->query( 'UPDATE ' . Magen_Hub_DB::t( 'outbox' ) . " SET status = 'pending', next_try = 0 WHERE status IN ('pending','failed')" ); // phpcs:ignore
		delete_transient( 'magen_hub_outbox_lock' );
		Magen_Hub_API::process_outbox();
		$left = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Magen_Hub_DB::t( 'outbox' ) . " WHERE status <> 'sent'" ); // phpcs:ignore
		self::back( array( 'page' => 'magen-hub-outbox' ), $left ? sprintf( 'Quedan %d envío(s) pendientes. Revisa la conexión.', $left ) : 'Todo enviado al portal.', 0 === $left );
	}

	/* ---------- pages ---------- */

	private static function badge( $status ) {
		return '<span class="mh-badge mh-st-' . esc_attr( $status ) . '">' . esc_html( Magen_Hub::status_label( $status ) ) . '</span>';
	}

	private static function dt( $mysql_gmt, $fmt = 'd/m/Y H:i' ) {
		return $mysql_gmt ? get_date_from_gmt( $mysql_gmt, $fmt ) : '';
	}

	public static function page_requests() {
		if ( ! empty( $_GET['view'] ) ) { // phpcs:ignore
			self::page_detail( absint( $_GET['view'] ) ); // phpcs:ignore
			return;
		}
		$f = array();
		foreach ( array( 'status', 'study', 'method', 'client_id', 's', 'from', 'to' ) as $k ) {
			$f[ $k ] = isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; // phpcs:ignore
		}
		$rows = Magen_Hub_DB::query( $f );
		$s    = Magen_Hub::settings();
		?>
		<div class="wrap mh-wrap">
			<h1>MAGEN Hub · Solicitudes</h1>
			<form class="mh-filters" method="get">
				<input type="hidden" name="page" value="magen-hub">
				<?php if ( $f['client_id'] ) : ?><input type="hidden" name="client_id" value="<?php echo (int) $f['client_id']; ?>"><?php endif; ?>
				<label>Buscar<input type="search" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="Código, cliente, correo o referencia"></label>
				<label>Estado<select name="status"><option value="">Todos</option><?php foreach ( Magen_Hub::statuses() as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['status'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></label>
				<label>Estudio<select name="study"><option value="">Todos</option><?php foreach ( (array) $s['studies'] as $st ) : ?><option value="<?php echo esc_attr( $st['key'] ); ?>" <?php selected( $f['study'], $st['key'] ); ?>><?php echo esc_html( $st['label'] ); ?></option><?php endforeach; ?></select></label>
				<label>Método de pago<select name="method"><option value="">Todos</option><?php foreach ( (array) $s['methods'] as $m ) : ?><option value="<?php echo esc_attr( $m['key'] ); ?>" <?php selected( $f['method'], $m['key'] ); ?>><?php echo esc_html( $m['label'] ); ?></option><?php endforeach; ?></select></label>
				<label>Desde<input type="date" name="from" value="<?php echo esc_attr( $f['from'] ); ?>"></label>
				<label>Hasta<input type="date" name="to" value="<?php echo esc_attr( $f['to'] ); ?>"></label>
				<button class="button">Filtrar</button>
				<a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=magen-hub' ) ); ?>">Limpiar</a>
			</form>
			<?php if ( $f['client_id'] ) : $cl = Magen_Hub_DB::client( $f['client_id'] ); ?>
				<p>Cliente: <strong><?php echo esc_html( $cl ? $cl['name'] . ' · ' . $cl['email'] : '#' . $f['client_id'] ); ?></strong> · <a href="<?php echo esc_url( admin_url( 'admin.php?page=magen-hub' ) ); ?>">ver todos</a></p>
			<?php endif; ?>
			<table class="widefat striped">
				<thead><tr><th>Solicitud</th><th>Cliente</th><th>Estudio</th><th>Pago</th><th>Archivos</th><th>Estado</th><th>Recibida</th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?><tr><td colspan="7">No hay solicitudes con esos filtros.</td></tr><?php endif; ?>
				<?php foreach ( $rows as $r ) :
					$dups    = 'pago_verificacion' === $r['status'] ? Magen_Hub_DB::duplicates( $r ) : array();
					$pending = count( array_filter( $r['files'], function ( $x ) { return empty( $x['pulled'] ); } ) );
					?>
					<tr>
						<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=magen-hub&view=' . $r['id'] ) ); ?>"><strong><?php echo esc_html( $r['code'] ); ?></strong></a></td>
						<td><?php echo esc_html( $r['client_name'] ); ?><br><span class="mh-muted"><?php echo esc_html( $r['client_email'] ); ?></span></td>
						<td><?php echo esc_html( $r['study_label'] ); ?><br><span class="mh-muted"><?php echo esc_html( $r['price'] ); ?></span></td>
						<td><?php echo esc_html( $r['payment']['method_label'] ?? '' ); ?> · <?php echo esc_html( $r['payment']['amount'] ?? '' ); ?><br><span class="mh-muted">Ref. <?php echo esc_html( $r['payment']['reference'] ?? '' ); ?></span><?php echo $dups ? '<br><span class="mh-alert">⚠ Referencia repetida</span>' : ''; ?></td>
						<td><?php echo count( $r['files'] ); ?><?php echo $pending ? ' <span class="mh-muted">(' . (int) $pending . ' por recibir)</span>' : ''; ?></td>
						<td><?php echo self::badge( $r['status'] ); // phpcs:ignore ?></td>
						<td><?php echo esc_html( self::dt( $r['created'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/** One variant per line → 3D structures on the client's result page. */
	public static function protein_field( $r, $cls = '' ) {
		return '<label class="mh-prot ' . esc_attr( $cls ) . '"><b>Proteínas en 3D para el cliente</b> <span class="mh-muted">(opcional, una variante por línea: gen o UniProt y cambio, p. ej. «TP53 p.R175H» o «P04637 175»)</span>'
			. '<textarea name="proteins" rows="3" spellcheck="false" placeholder="TP53 p.R175H&#10;PIK3CA p.H1047R">' . esc_textarea( Magen_Hub_Protein::lines( $r ) ) . '</textarea></label>';
	}

	private static function action_form( $action, $r, $inner, $confirm = '', $multipart = false ) {
		$html = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $multipart ? ' enctype="multipart/form-data"' : '' ) . ( $confirm ? ' data-mh-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>'
			. '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="request_id" value="' . (int) $r['id'] . '">'
			. wp_nonce_field( $action . '_' . (int) $r['id'], '_wpnonce', true, false ) . $inner . '</form>';
		return $html;
	}

	private static function page_detail( $id ) {
		$r = Magen_Hub_DB::get( $id );
		if ( ! $r ) {
			echo '<div class="wrap"><h1>Solicitud no encontrada</h1></div>';
			return;
		}
		Magen_Hub_DB::audit( 'view_request', $r['id'] );
		$c        = Magen_Hub_DB::client( $r['client_id'] );
		$p        = $r['payment'];
		$dups     = Magen_Hub_DB::duplicates( $r );
		$approved = in_array( $r['status'], array( 'en_analisis', 'listo' ), true );
		$ana_url  = Magen_Hub_NGS::analyzer_url();
		$back     = admin_url( 'admin.php?page=magen-hub' );
		?>
		<div class="wrap mh-wrap">
			<p><a href="<?php echo esc_url( $back ); ?>">← Solicitudes</a></p>
			<div class="mh-head"><h1><?php echo esc_html( $r['code'] ); ?></h1><?php echo self::badge( $r['status'] ); // phpcs:ignore ?><span class="mh-muted"><?php echo esc_html( $r['study_label'] . ' · ' . $r['price'] . ' · recibida ' . self::dt( $r['created'] ) ); ?></span></div>
			<hr class="wp-header-end">

			<div class="mh-grid">
				<div class="mh-box">
					<h2>Pago</h2>
					<dl>
						<dt>Método</dt><dd><?php echo esc_html( $p['method_label'] ?? '' ); ?></dd>
						<dt>Referencia</dt><dd><?php echo esc_html( $p['reference'] ?? '' ); ?></dd>
						<dt>Fecha</dt><dd><?php echo esc_html( $p['date'] ?? '' ); ?></dd>
						<dt>Monto</dt><dd><?php echo esc_html( $p['amount'] ?? '' ); ?> <span class="mh-muted">(precio: <?php echo esc_html( $r['price'] ); ?>)</span></dd>
						<dt>Banco de origen</dt><dd><?php echo esc_html( ( $p['bank'] ?? '' ) ? $p['bank'] : '—' ); ?></dd>
						<dt>Titular</dt><dd><?php echo esc_html( $p['holder'] ?? '' ); ?></dd>
						<?php if ( ! empty( $p['result'] ) ) : $by = get_userdata( (int) ( $p['by'] ?? 0 ) ); ?>
							<dt>Revisión</dt><dd><?php echo esc_html( ( 'aprobado' === $p['result'] ? 'Aprobado' : 'No verificado' ) . ( $by ? ' por ' . $by->display_name : '' ) . ( ! empty( $p['at_rev'] ) ? ' · ' . wp_date( 'd/m/Y H:i', (int) $p['at_rev'] ) : '' ) ); ?></dd>
						<?php endif; ?>
					</dl>
					<?php if ( $dups ) : ?>
						<div class="mh-dup"><strong>⚠ Referencia repetida.</strong> Esta referencia ya se usó en:
							<?php foreach ( $dups as $d ) : ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=magen-hub&view=' . $d['request_id'] ) ); ?>"><?php echo esc_html( $d['code'] ); ?></a> (<?php echo esc_html( $d['client_name'] . ( $d['current'] ? '' : ', comprobante anterior' ) ); ?>)
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
					<?php if ( ! empty( $p['receipt']['path'] ) ) : $u = Magen_Hub_Storage::admin_url( $r['id'], 'receipt', '', true ); ?>
						<?php if ( 'pdf' === $p['receipt']['ext'] ) : ?>
							<p><a class="button" target="_blank" href="<?php echo esc_url( $u ); ?>">Ver comprobante (PDF)</a></p>
						<?php else : ?>
							<a href="<?php echo esc_url( $u ); ?>" target="_blank"><img class="mh-receipt" src="<?php echo esc_url( $u ); ?>" alt="Comprobante"></a>
						<?php endif; ?>
					<?php else : ?>
						<p class="mh-muted">Sin imagen del comprobante.</p>
					<?php endif; ?>

					<?php if ( in_array( $r['status'], array( 'pago_verificacion', 'pago_rechazado' ), true ) ) : ?>
						<div class="mh-actions">
							<?php echo self::action_form( 'magen_hub_approve', $r, '<button class="button button-primary button-hero">Aprobar pago</button>', $dups ? 'La referencia aparece en otra solicitud. ¿Aprobar de todos modos?' : '' ); // phpcs:ignore ?>
							<?php if ( 'pago_verificacion' === $r['status'] ) : ?>
								<details class="mh-reject"><summary class="button button-hero">No verificado…</summary>
								<?php echo self::action_form( 'magen_hub_reject', $r, '<label>Motivo para el cliente (lo verá en su perfil y en el correo):<textarea name="reason" rows="3" required placeholder="Ej.: la referencia no aparece en nuestra cuenta / el monto no coincide con el precio."></textarea></label><button class="button">Marcar como no verificado</button>' ); // phpcs:ignore ?>
								</details>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<?php if ( $r['payments'] ) : ?>
						<h3>Comprobantes anteriores</h3>
						<ol>
						<?php foreach ( $r['payments'] as $i => $op ) : ?>
							<li><?php echo esc_html( ( $op['method_label'] ?? '' ) . ' · ref. ' . ( $op['reference'] ?? '' ) . ' · ' . ( $op['amount'] ?? '' ) . ' · ' . ( $op['date'] ?? '' ) ); ?>
								<?php echo ! empty( $op['reason'] ) ? '<br><span class="mh-muted">Motivo: ' . esc_html( $op['reason'] ) . '</span>' : ''; ?>
								<?php if ( ! empty( $op['receipt']['path'] ) ) : ?> · <a target="_blank" href="<?php echo esc_url( Magen_Hub_Storage::admin_url( $r['id'], 'receipt', '', true, $i ) ); ?>">ver</a><?php endif; ?></li>
						<?php endforeach; ?>
						</ol>
					<?php endif; ?>
				</div>

				<div class="mh-box">
					<h2>Cliente</h2>
					<?php if ( $c ) : ?>
					<dl>
						<dt>Nombre</dt><dd><?php echo esc_html( $c['name'] ); ?></dd>
						<dt>Correo</dt><dd><a href="mailto:<?php echo esc_attr( $c['email'] ); ?>"><?php echo esc_html( $c['email'] ); ?></a></dd>
						<dt>Teléfono</dt><dd><?php echo esc_html( $c['phone'] ); ?></dd>
						<dt>Documento</dt><dd><?php echo esc_html( $c['document'] ? Magen_Security::open( $c['document'] ) : '—' ); ?></dd>
						<dt>Documentos legales</dt><dd>
							<?php if ( $c['legal'] ) : foreach ( $c['legal'] as $k => $l ) : ?>
								<span class="mh-muted"><?php echo esc_html( $k . ' v' . $l['version'] . ' · ' . wp_date( 'd/m/Y H:i', (int) $l['at'] ) . ' · IP ' . $l['ip'] ); ?></span><br>
							<?php endforeach; else : ?>—<?php endif; ?>
						</dd>
					</dl>
					<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=magen-hub&client_id=' . $c['id'] ) ); ?>">Ver todas sus solicitudes</a></p>
					<?php endif; ?>
					<?php if ( $r['notes'] ) : ?><h3>Notas del cliente</h3><p><?php echo nl2br( esc_html( $r['notes'] ) ); ?></p><?php endif; ?>
				</div>

				<div class="mh-box <?php echo $approved ? '' : 'mh-disabled'; ?>">
					<h2>Archivos del estudio y análisis</h2>
					<?php if ( ! $approved ) : ?><p><strong>El análisis se habilita al aprobar el pago.</strong></p><?php endif; ?>
					<ul class="mh-files">
					<?php foreach ( $r['files'] as $f ) : ?>
						<li><span><strong><?php echo esc_html( $f['name'] ); ?></strong><br><span class="mh-muted"><?php echo esc_html( size_format( (int) $f['size'] ) ); ?> ·
						<?php
						if ( ! empty( $f['deleted'] ) ) {
							echo 'borrado el ' . esc_html( wp_date( 'd/m/Y', (int) $f['deleted'] ) );
						} elseif ( ! empty( $f['pulled'] ) ) {
							echo 'recibido ✓';
						} else {
							echo 'por recibir del portal' . ( ! empty( $f['error'] ) ? ' · <span class="mh-alert">' . esc_html( $f['error'] ) . '</span>' : '' );
						}
						?>
						</span></span>
						<span>
						<?php if ( $approved && ! empty( $f['pulled'] ) && empty( $f['deleted'] ) ) : ?>
							<?php if ( Magen_Hub_NGS::supported( $f['ext'] ) && $ana_url ) : ?>
								<a class="button button-primary" target="_blank" href="<?php echo esc_url( Magen_Hub_NGS::open_url( $r['id'], $f['id'] ) ); ?>">Abrir en el analizador</a>
							<?php elseif ( ! Magen_Hub_NGS::supported( $f['ext'] ) ) : ?>
								<span class="mh-muted" title="El analizador lee PDF y VCF. Un FASTQ necesita primero la llamada de variantes (p. ej. un pipeline externo) para obtener el VCF.">FASTQ: necesita llamada de variantes</span>
							<?php endif; ?>
							<a class="button" href="<?php echo esc_url( Magen_Hub_Storage::admin_url( $r['id'], 'file', $f['id'] ) ); ?>">Descargar</a>
						<?php endif; ?>
						</span></li>
					<?php endforeach; ?>
					</ul>
					<?php if ( ! $ana_url ) : ?><p class="mh-muted">No se encontró la página del analizador NGS en este sitio. Indícala en Ajustes.</p><?php endif; ?>
					<div class="mh-actions">
						<?php if ( array_filter( $r['files'], function ( $x ) { return empty( $x['pulled'] ) && empty( $x['deleted'] ); } ) ) : ?>
							<?php echo self::action_form( 'magen_hub_pull', $r, '<button class="button">Traer archivos del portal ahora</button>' ); // phpcs:ignore ?>
						<?php endif; ?>
						<?php if ( array_filter( $r['files'], function ( $x ) { return ! empty( $x['pulled'] ) && empty( $x['deleted'] ); } ) ) : ?>
							<?php echo self::action_form( 'magen_hub_delete_raw', $r, '<button class="button-link-delete">Borrar archivos originales del hub</button>', '¿Borrar los archivos originales de este caso? El informe final se conserva.' ); // phpcs:ignore ?>
						<?php endif; ?>
					</div>
				</div>

				<div class="mh-box <?php echo $approved ? '' : 'mh-disabled'; ?>">
					<h2>Informe final</h2>
					<?php if ( ! empty( $r['report']['path'] ) ) : ?>
						<p>Enviado: <a href="<?php echo esc_url( Magen_Hub_Storage::admin_url( $r['id'], 'report' ) ); ?>"><?php echo esc_html( $r['report']['name'] ); ?></a> <span class="mh-muted">(<?php echo esc_html( size_format( (int) $r['report']['size'] ) . ' · ' . wp_date( 'd/m/Y H:i', (int) $r['report']['at'] ) ); ?>)</span></p>
					<?php endif; ?>
					<?php if ( $approved ) : ?>
						<?php echo self::action_form( 'magen_hub_report', $r, '<p><input type="file" name="report" accept="application/pdf,.pdf"' . ( empty( $r['report']['path'] ) ? ' required' : '' ) . '></p>' . self::protein_field( $r ) . '<button class="button button-primary button-hero">' . ( empty( $r['report']['path'] ) ? 'Enviar informe' : 'Actualizar y reenviar' ) . '</button><p class="mh-muted">El PDF y las proteínas en 3D aparecen en la página de resultado del cliente y se le avisa por correo.' . ( empty( $r['report']['path'] ) ? '' : ' Sin PDF nuevo se conserva el anterior.' ) . '</p>', 'Se enviará el informe al cliente. ¿Continuar?', true ); // phpcs:ignore ?>
					<?php else : ?>
						<p><button class="button button-hero" disabled>Enviar informe</button></p><p class="mh-muted">Disponible cuando el pago esté aprobado.</p>
					<?php endif; ?>
				</div>
			</div>

			<div class="mh-grid">
				<div class="mh-box">
					<h2>Historial</h2>
					<ul>
					<?php foreach ( array_reverse( $r['history'] ) as $h ) : $by = ! empty( $h['by'] ) ? get_userdata( (int) $h['by'] ) : null; ?>
						<li><span class="mh-muted"><?php echo esc_html( wp_date( 'd/m/Y H:i', (int) $h['at'] ) ); ?></span> · <?php echo esc_html( Magen_Hub::status_label( $h['status'] ) ); ?><?php echo ! empty( $h['note'] ) ? ' · ' . esc_html( $h['note'] ) : ''; ?><?php echo $by ? ' <span class="mh-muted">(' . esc_html( $by->display_name ) . ')</span>' : ''; ?></li>
					<?php endforeach; ?>
					</ul>
				</div>
				<div class="mh-box">
					<h2>Auditoría de este caso</h2>
					<ul>
					<?php foreach ( Magen_Hub_DB::audit_rows( array( 'request_id' => $r['id'] ), 30 ) as $a ) : $u = $a['user_id'] ? get_userdata( $a['user_id'] ) : null; ?>
						<li><span class="mh-muted"><?php echo esc_html( self::dt( $a['at'], 'd/m H:i' ) ); ?></span> · <code><?php echo esc_html( $a['action'] ); ?></code> · <?php echo esc_html( $u ? $u->display_name : 'sistema' ); ?> <?php echo esc_html( $a['detail'] ); ?></li>
					<?php endforeach; ?>
					</ul>
				</div>
			</div>
		</div>
		<?php
	}

	public static function page_clients() {
		$q    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore
		$rows = Magen_Hub_DB::clients( $q );
		?>
		<div class="wrap mh-wrap">
			<h1>MAGEN Hub · Clientes</h1>
			<form class="mh-filters" method="get"><input type="hidden" name="page" value="magen-hub-clients"><label>Buscar<input type="search" name="s" value="<?php echo esc_attr( $q ); ?>" placeholder="Nombre, correo, teléfono o documento"></label><button class="button">Buscar</button></form>
			<table class="widefat striped">
				<thead><tr><th>Cliente</th><th>Contacto</th><th>Documento</th><th>Solicitudes</th><th>Pagos por verificar</th><th>Última solicitud</th><th>Consentimiento</th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?><tr><td colspan="7">Aún no hay clientes.</td></tr><?php endif; ?>
				<?php foreach ( $rows as $c ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=magen-hub&client_id=' . $c['id'] ) ); ?>"><strong><?php echo esc_html( $c['name'] ); ?></strong></a></td>
						<td><?php echo esc_html( $c['email'] ); ?><br><span class="mh-muted"><?php echo esc_html( $c['phone'] ); ?></span></td>
						<td><?php echo esc_html( Magen_Security::open( $c['document'] ) ); ?></td>
						<td><?php echo (int) $c['n_requests']; ?></td>
						<td><?php echo (int) $c['n_pending'] ? '<span class="mh-alert">' . (int) $c['n_pending'] . '</span>' : '0'; ?></td>
						<td><?php echo esc_html( self::dt( $c['last_request'] ) ); ?></td>
						<td><?php echo $c['consent_at'] ? esc_html( wp_date( 'd/m/Y', (int) $c['consent_at'] ) ) : '—'; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/** Menu entry for the front-end console; the redirect happens before output in admin_init. */
	public static function page_console() {
		echo '<div class="wrap"><h1>Panel del hub</h1><p><a class="button button-primary" href="' . esc_url( Magen_Hub_Console::url() ) . '">Abrir el panel</a></p></div>';
	}

	public static function console_redirect() {
		if ( isset( $_GET['page'] ) && 'magen-hub-console' === $_GET['page'] && Magen_Hub::can() ) { // phpcs:ignore
			wp_safe_redirect( Magen_Hub_Console::url() );
			exit;
		}
	}

	public static function page_settings() {
		$s = Magen_Hub::settings();
		?>
		<div class="wrap mh-wrap">
			<h1>MAGEN Hub · Ajustes</h1>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="magen_hub_save">
				<?php wp_nonce_field( 'magen_hub_save' ); ?>
				<h2>Conexión con el portal de clientes</h2>
				<table class="form-table">
					<tr><th>URL del portal</th><td><input class="regular-text" type="url" name="portal_url" value="<?php echo esc_attr( $s['portal_url'] ); ?>" placeholder="https://tudominio.com/"><p class="description">El WordPress público donde está instalado MAGEN Portal.</p></td></tr>
					<tr><th>Clave compartida</th><td><input id="mh-secret" class="mh-secret" type="password" name="shared_secret" value="<?php echo esc_attr( $s['shared_secret'] ); ?>" autocomplete="new-password">
						<button class="button" data-mh-copy="mh-secret">Copiar</button> <button class="button" data-mh-gen="mh-secret">Generar otra</button>
						<p class="description">Pégala en MAGEN Portal → Conexión y ajustes. Si la cambias aquí, cámbiala también allí.</p></td></tr>
					<tr><th>IP permitidas del portal</th><td><textarea name="allowed_ips" rows="2" class="regular-text"><?php echo esc_textarea( $s['allowed_ips'] ); ?></textarea><p class="description">Opcional, una por línea (admite IPv4/máscara). Vacío = cualquier IP con firma válida.</p></td></tr>
				</table>

				<h2>Métodos de pago</h2>
				<p class="description">Lo que el cliente ve al pagar. Los datos del beneficiario aparecen al elegir el método.</p>
				<table class="widefat mh-rep" id="mh-methods">
					<thead><tr><th style="width:18%">Nombre</th><th>Datos del beneficiario</th><th style="width:14%">Clave interna</th><th style="width:70px">Activo</th><th style="width:40px"></th></tr></thead>
					<tbody>
					<?php foreach ( (array) $s['methods'] as $i => $m ) : echo self::method_row( $i, $m ); endforeach; // phpcs:ignore ?>
					</tbody>
					<template><?php echo self::method_row( '__i__', array( 'key' => '', 'label' => '', 'details' => '', 'active' => 1 ) ); // phpcs:ignore ?></template>
				</table>
				<p><button type="button" class="button" data-mh-add="mh-methods">+ Añadir método</button></p>

				<h2>Tipos de estudio y precios</h2>
				<table class="widefat mh-rep" id="mh-studies">
					<thead><tr><th style="width:28%">Estudio</th><th style="width:10%">Precio</th><th style="width:8%">Moneda</th><th>Descripción breve</th><th style="width:14%">Clave interna</th><th style="width:40px"></th></tr></thead>
					<tbody>
					<?php foreach ( (array) $s['studies'] as $i => $st ) : echo self::study_row( $i, $st ); endforeach; // phpcs:ignore ?>
					</tbody>
					<template><?php echo self::study_row( '__i__', array( 'key' => '', 'label' => '', 'price' => '', 'currency' => 'USD', 'description' => '' ) ); // phpcs:ignore ?></template>
				</table>
				<p><button type="button" class="button" data-mh-add="mh-studies">+ Añadir estudio</button></p>

				<h2>Avisos, analizador y archivos</h2>
				<table class="form-table">
					<tr><th>Dirección del panel</th><td><code><?php echo esc_html( home_url( '/' ) ); ?></code><input type="text" name="console_slug" value="<?php echo esc_attr( Magen_Hub_Console::slug() ); ?>" style="width:12em"> <a href="<?php echo esc_url( Magen_Hub_Console::url() ); ?>" target="_blank">Abrir el panel</a><p class="description">El panel del hub fuera de wp-admin. Se entra con el usuario de WordPress (administradores y operadores MAGEN). Usa una palabra que no sea el nombre de otra página.</p></td></tr>
					<tr><th>Correo(s) para avisos</th><td><input class="regular-text" type="text" name="notify_email" value="<?php echo esc_attr( $s['notify_email'] ); ?>"><p class="description">Separados por comas. Reciben un aviso con cada solicitud y comprobante nuevos.</p></td></tr>
					<tr><th>Página del analizador NGS</th><td><input class="regular-text" type="url" name="analyzer_url" value="<?php echo esc_attr( $s['analyzer_url'] ); ?>" placeholder="<?php echo esc_attr( Magen_Hub_NGS::detect_analyzer_url() ); ?>">
						<p class="description"><?php echo Magen_Hub_NGS::is_active() ? '✓ Analizador NGS activo en este sitio.' : '⚠ El plugin del analizador NGS no está activo en este sitio.'; ?> Vacío = se busca sola la página con <code>[ngs_alphafold_analyzer]</code>. El rol «Operador MAGEN» debe estar en los roles permitidos del analizador.</p></td></tr>
					<tr><th>Página Analizadores</th><td><code><?php echo esc_html( home_url( '/' ) ); ?></code><input type="text" name="analyzers_slug" value="<?php echo esc_attr( Magen_Hub_Analyzers::slug() ); ?>" style="width:12em"> <a href="<?php echo esc_url( Magen_Hub_Analyzers::url() ); ?>" target="_blank">Abrir</a><p class="description">Sitio interno para las personas con el rol «Analizadores MAGEN»: solo ven los analizadores, la demo de MAGEN Fit y los videos. Los accesos se dan en el panel del hub → Analizadores.</p></td></tr>
					<tr><th>Página MKT Fit</th><td><code><?php echo esc_html( home_url( '/' ) ); ?></code><input type="text" name="mktfit_slug" value="<?php echo esc_attr( Magen_Hub_MktFit::slug() ); ?>" style="width:12em"> <a href="<?php echo esc_url( Magen_Hub_MktFit::url() ); ?>" target="_blank">Abrir</a><p class="description">Página interna de marketing de MAGEN Fit para las personas con el rol «mktfit»: portada, especialistas, los dos demos y los reels. Los accesos se dan en el panel del hub → Analizadores.</p></td></tr>
					<tr><th>Página del analizador de cariotipo</th><td><input class="regular-text" type="url" name="cario_url" value="<?php echo esc_attr( (string) ( $s['cario_url'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( shortcode_exists( 'cariotipo_analyzer' ) ? 'se busca sola la página con [cariotipo_analyzer]' : 'el plugin de cariotipo no está activo en este sitio' ); ?>"><p class="description">Vacío = la página de este sitio con <code>[cariotipo_analyzer]</code>.</p></td></tr>
					<tr><th>Carpeta privada</th><td><input class="large-text" type="text" name="private_dir" value="<?php echo esc_attr( $s['private_dir'] ); ?>"><p class="description"><?php echo Magen_Hub_Storage::is_inside_webroot() ? '⚠ Está dentro de la carpeta pública (bloqueada a la web, pero mejor fuera de public_html).' : '✓ Fuera de la carpeta pública del sitio.'; ?></p></td></tr>
					<tr><th>Borrado automático</th><td>Borrar los archivos originales <input type="number" min="0" name="delete_days" value="<?php echo (int) $s['delete_days']; ?>" style="width:80px"> días después de enviar el informe (0 = nunca). El informe final y los comprobantes se conservan.</td></tr>
				</table>
				<?php submit_button( 'Guardar ajustes' ); ?>
			</form>
			<hr>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="magen_hub_test">
				<?php wp_nonce_field( 'magen_hub_test' ); ?>
				<?php submit_button( 'Probar conexión con el portal', 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	private static function method_row( $i, $m ) {
		$n = 'methods[' . esc_attr( $i ) . ']';
		return '<tr><td><input name="' . $n . '[label]" value="' . esc_attr( $m['label'] ) . '"></td>'
			. '<td><textarea name="' . $n . '[details]" rows="3">' . esc_textarea( $m['details'] ) . '</textarea></td>'
			. '<td><input name="' . $n . '[key]" value="' . esc_attr( $m['key'] ) . '" placeholder="automática"></td>'
			. '<td><input type="checkbox" name="' . $n . '[active]" value="1"' . checked( ! empty( $m['active'] ), true, false ) . '></td>'
			. '<td><a href="#" class="button-link-delete" data-mh-del title="Quitar">✕</a></td></tr>';
	}

	private static function study_row( $i, $st ) {
		$n = 'studies[' . esc_attr( $i ) . ']';
		return '<tr><td><input name="' . $n . '[label]" value="' . esc_attr( $st['label'] ) . '"></td>'
			. '<td><input name="' . $n . '[price]" value="' . esc_attr( $st['price'] ) . '" placeholder="150"></td>'
			. '<td><input name="' . $n . '[currency]" value="' . esc_attr( $st['currency'] ) . '"></td>'
			. '<td><input name="' . $n . '[description]" value="' . esc_attr( $st['description'] ) . '"></td>'
			. '<td><input name="' . $n . '[key]" value="' . esc_attr( $st['key'] ) . '" placeholder="automática"></td>'
			. '<td><a href="#" class="button-link-delete" data-mh-del title="Quitar">✕</a></td></tr>';
	}

	public static function page_audit() {
		$f    = array(
			'request_id' => isset( $_GET['request_id'] ) ? absint( $_GET['request_id'] ) : 0, // phpcs:ignore
			'action'     => isset( $_GET['act'] ) ? sanitize_key( $_GET['act'] ) : '', // phpcs:ignore
		);
		$rows = Magen_Hub_DB::audit_rows( $f, 500 );
		?>
		<div class="wrap mh-wrap">
			<h1>MAGEN Hub · Auditoría</h1>
			<p>Quién vio cada caso, descargó archivos o comprobantes, abrió un archivo en el analizador, aprobó o rechazó pagos y envió informes, más los accesos rechazados a la API.</p>
			<form class="mh-filters" method="get"><input type="hidden" name="page" value="magen-hub-audit">
				<label>Acción<select name="act"><option value="">Todas</option><?php foreach ( array( 'view' => 'Vistas', 'download' => 'Descargas', 'analyzer' => 'Analizador', 'payment' => 'Pagos', 'report' => 'Informes', 'pull' => 'Recepción de archivos', 'api' => 'API rechazada', 'auto' => 'Borrado automático' ) as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $f['action'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></label>
				<button class="button">Filtrar</button></form>
			<table class="widefat striped">
				<thead><tr><th>Fecha</th><th>Usuario</th><th>Solicitud</th><th>Acción</th><th>Detalle</th><th>IP</th></tr></thead>
				<tbody>
				<?php foreach ( (array) $rows as $a ) : $u = $a['user_id'] ? get_userdata( $a['user_id'] ) : null; ?>
					<tr>
						<td><?php echo esc_html( self::dt( $a['at'], 'd/m/Y H:i:s' ) ); ?></td>
						<td><?php echo esc_html( $u ? $u->display_name : 'sistema / portal' ); ?></td>
						<td><?php echo $a['request_id'] ? '<a href="' . esc_url( admin_url( 'admin.php?page=magen-hub&view=' . (int) $a['request_id'] ) ) . '">#' . (int) $a['request_id'] . '</a>' : ''; ?></td>
						<td><code><?php echo esc_html( $a['action'] ); ?></code></td>
						<td><?php echo esc_html( $a['detail'] ); ?></td>
						<td><?php echo esc_html( $a['ip'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	public static function page_outbox() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT id, route, attempts, next_try, last_error, status, created FROM ' . Magen_Hub_DB::t( 'outbox' ) . ' ORDER BY id DESC LIMIT 100', ARRAY_A ); // phpcs:ignore
		?>
		<div class="wrap mh-wrap">
			<h1>MAGEN Hub · Cola de envíos al portal</h1>
			<p>Estados, informes y avisos al portal. Si el portal no responde, se reintenta solo (1 min, 2, 4, 8… hasta 6 h entre intentos).</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="magen_hub_retry"><?php wp_nonce_field( 'magen_hub_retry' ); ?><?php submit_button( 'Reintentar ahora', 'secondary', 'submit', false ); ?></form>
			<table class="widefat striped" style="margin-top:12px">
				<thead><tr><th>#</th><th>Destino</th><th>Estado</th><th>Intentos</th><th>Próximo intento</th><th>Último error</th><th>Creado</th></tr></thead>
				<tbody>
				<?php foreach ( (array) $rows as $o ) : ?>
					<tr>
						<td><?php echo (int) $o['id']; ?></td>
						<td><code><?php echo esc_html( $o['route'] ); ?></code></td>
						<td><?php echo esc_html( array( 'pending' => 'Pendiente', 'sent' => 'Enviado', 'failed' => 'Fallido' )[ $o['status'] ] ?? $o['status'] ); ?></td>
						<td><?php echo (int) $o['attempts']; ?></td>
						<td><?php echo 'pending' === $o['status'] && $o['next_try'] ? esc_html( wp_date( 'd/m H:i', (int) $o['next_try'] ) ) : ''; ?></td>
						<td><?php echo esc_html( $o['last_error'] ); ?></td>
						<td><?php echo esc_html( self::dt( $o['created'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
