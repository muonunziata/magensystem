<?php
/**
 * wp-admin: settings, connection test, request overview, audit log and outbox.
 * Payments are reviewed in MAGEN Hub, not here.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Portal_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_magen_portal_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_magen_portal_test', array( __CLASS__, 'test' ) );
		add_action( 'admin_post_magen_portal_retry', array( __CLASS__, 'retry' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	public static function menu() {
		add_menu_page( 'MAGEN Portal', 'MAGEN Portal', 'manage_options', 'magen-portal', array( __CLASS__, 'page_requests' ), 'dashicons-shield', 58 );
		add_submenu_page( 'magen-portal', 'Solicitudes', 'Solicitudes', 'manage_options', 'magen-portal', array( __CLASS__, 'page_requests' ) );
		add_submenu_page( 'magen-portal', 'Conexión y ajustes', 'Conexión y ajustes', 'manage_options', 'magen-portal-settings', array( __CLASS__, 'page_settings' ) );
		add_submenu_page( 'magen-portal', 'Registro de auditoría', 'Auditoría', 'manage_options', 'magen-portal-audit', array( __CLASS__, 'page_audit' ) );
		add_submenu_page( 'magen-portal', 'Cola de envíos', 'Cola de envíos', 'manage_options', 'magen-portal-outbox', array( __CLASS__, 'page_outbox' ) );
	}

	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = Magen_Portal::settings();
		if ( ! $s['hub_url'] || ! $s['shared_secret'] ) {
			echo '<div class="notice notice-warning"><p><strong>MAGEN Portal:</strong> falta conectar con MAGEN Hub. <a href="' . esc_url( admin_url( 'admin.php?page=magen-portal-settings' ) ) . '">Configurar la conexión</a>.</p></div>';
		}
		if ( isset( $_GET['magen_msg'] ) ) { // phpcs:ignore
			$m = sanitize_text_field( wp_unslash( $_GET['magen_msg'] ) ); // phpcs:ignore
			$ok = isset( $_GET['magen_ok'] ) && '1' === $_GET['magen_ok']; // phpcs:ignore
			echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html( $m ) . '</p></div>';
		}
	}

	private static function back( $page, $msg, $ok = true ) {
		wp_safe_redirect( add_query_arg( array( 'page' => $page, 'magen_msg' => rawurlencode( $msg ), 'magen_ok' => $ok ? 1 : 0 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'magen_portal_save' ) ) {
			wp_die( 'No autorizado.' );
		}
		$in = wp_unslash( $_POST ); // phpcs:ignore
		$s  = Magen_Portal::settings();
		$s['hub_url']           = esc_url_raw( trim( (string) $in['hub_url'] ) );
		$secret                 = trim( (string) $in['shared_secret'] );
		if ( '' !== $secret && '••••••••' !== $secret ) {
			$s['shared_secret'] = $secret;
		}
		$s['allowed_ips']       = sanitize_textarea_field( $in['allowed_ips'] );
		$s['link_minutes']      = max( 1, min( 1440, (int) $in['link_minutes'] ) );
		$s['max_mb']            = max( 1, min( 20000, (int) $in['max_mb'] ) );
		$s['delete_after_pull'] = empty( $in['delete_after_pull'] ) ? 0 : 1;
		$s['header_link']       = empty( $in['header_link'] ) ? 0 : 1;
		$s['delete_days']       = max( 0, (int) $in['delete_days'] );
		$s['mail_from_name']    = sanitize_text_field( $in['mail_from_name'] );
		$s['mail_from']         = sanitize_email( $in['mail_from'] );
		$s['support_text']      = sanitize_textarea_field( $in['support_text'] );
		$s['structure_credit']  = sanitize_text_field( isset( $in['structure_credit'] ) ? $in['structure_credit'] : '' );
		$dir                    = trim( (string) $in['private_dir'] );
		if ( $dir && $dir !== $s['private_dir'] ) {
			if ( Magen_Portal_Storage::prepare_dir( $dir ) && wp_is_writable( $dir ) ) {
				$s['private_dir'] = untrailingslashit( $dir );
			} else {
				update_option( 'magen_portal_settings', $s );
				self::back( 'magen-portal-settings', 'No se pudo usar esa carpeta privada (no existe o no se puede escribir). Se mantiene la anterior.', false );
			}
		}
		update_option( 'magen_portal_settings', $s );
		self::back( 'magen-portal-settings', 'Ajustes guardados.' );
	}

	public static function test() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'magen_portal_test' ) ) {
			wp_die( 'No autorizado.' );
		}
		$s = Magen_Portal::settings();
		list( $code, $data, $err ) = Magen_Portal_Signer::request( $s['hub_url'], $s['shared_secret'], 'GET', '/magen-hub/v1/ping', null, array( 'timeout' => 10 ) );
		if ( $err ) {
			self::back( 'magen-portal-settings', 'Sin conexión con el hub: ' . $err, false );
		}
		$cfg = Magen_Portal_API::refresh_config();
		Magen_Portal_API::process_outbox();
		$c = Magen_Portal::remote_config();
		self::back( 'magen-portal-settings', is_wp_error( $cfg ) ? 'Conectado, pero no se pudo leer la configuración: ' . $cfg->get_error_message() : sprintf( 'Conexión correcta con MAGEN Hub %s. %d método(s) de pago y %d tipo(s) de estudio sincronizados.', isset( $data['version'] ) ? $data['version'] : '', count( $c['methods'] ), count( $c['studies'] ) ), ! is_wp_error( $cfg ) );
	}

	public static function retry() {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'magen_portal_retry' ) ) {
			wp_die( 'No autorizado.' );
		}
		$wpdb->query( 'UPDATE ' . Magen_Portal_DB::t( 'outbox' ) . " SET status = 'pending', next_try = 0 WHERE status IN ('pending','failed')" ); // phpcs:ignore
		delete_transient( 'magen_portal_outbox_lock' );
		Magen_Portal_API::process_outbox();
		$left = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Magen_Portal_DB::t( 'outbox' ) . " WHERE status <> 'sent'" ); // phpcs:ignore
		self::back( 'magen-portal-outbox', $left ? sprintf( 'Quedan %d envío(s) pendientes. Revisa la conexión.', $left ) : 'Todo enviado al hub.', 0 === $left );
	}

	public static function page_settings() {
		$s   = Magen_Portal::settings();
		$cfg = Magen_Portal::remote_config();
		?>
		<div class="wrap">
			<h1>MAGEN Portal · Conexión y ajustes</h1>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="magen_portal_save">
				<?php wp_nonce_field( 'magen_portal_save' ); ?>
				<h2>Conexión con MAGEN Hub</h2>
				<table class="form-table">
					<tr><th>URL del sitio del hub</th><td><input class="regular-text" type="url" name="hub_url" value="<?php echo esc_attr( $s['hub_url'] ); ?>" placeholder="https://app.tudominio.com/"><p class="description">La dirección del WordPress donde está instalado MAGEN Hub (y el analizador NGS).</p></td></tr>
					<tr><th>Clave compartida</th><td><input class="regular-text" type="password" name="shared_secret" autocomplete="new-password" value="<?php echo $s['shared_secret'] ? '••••••••' : ''; ?>"><p class="description">Cópiala desde MAGEN Hub → Ajustes. Debe ser idéntica en los dos sitios (mínimo 32 caracteres).</p></td></tr>
					<tr><th>IP permitidas del hub</th><td><textarea name="allowed_ips" rows="2" class="regular-text"><?php echo esc_textarea( $s['allowed_ips'] ); ?></textarea><p class="description">Opcional. Una por línea (se admite IPv4 con /máscara). Vacío = cualquier IP con firma válida. Tu IP vista desde aquí: <?php echo esc_html( Magen_Portal::client_ip() ); ?></p></td></tr>
				</table>
				<h2>Archivos y privacidad</h2>
				<table class="form-table">
					<tr><th>Carpeta privada</th><td><input class="large-text" type="text" name="private_dir" value="<?php echo esc_attr( $s['private_dir'] ); ?>">
						<p class="description"><?php echo Magen_Portal_Storage::is_inside_webroot() ? '⚠ Está dentro de la carpeta pública del sitio. Está bloqueada para la web, pero es mejor una carpeta fuera de public_html.' : '✓ Fuera de la carpeta pública del sitio.'; ?></p></td></tr>
					<tr><th>Validez de los enlaces de descarga</th><td><input type="number" min="1" max="1440" name="link_minutes" value="<?php echo (int) $s['link_minutes']; ?>"> minutos</td></tr>
					<tr><th>Tamaño máximo por solicitud</th><td><input type="number" min="1" name="max_mb" value="<?php echo (int) $s['max_mb']; ?>"> MB <p class="description">El servidor admite ahora hasta <?php echo esc_html( size_format( wp_max_upload_size() ) ); ?> por envío (upload_max_filesize / post_max_size de PHP). Para FASTQ grandes hay que subir esos límites en el hosting.</p></td></tr>
					<tr><th>Borrar del portal al entregar</th><td><label><input type="checkbox" name="delete_after_pull" value="1" <?php checked( $s['delete_after_pull'] ); ?>> Borrar los archivos del estudio del portal en cuanto MAGEN Hub confirma que los recibió</label></td></tr>
					<tr><th>Borrado automático</th><td>Borrar archivos del estudio <input type="number" min="0" name="delete_days" value="<?php echo (int) $s['delete_days']; ?>" style="width:80px"> días después de «Listo» (0 = nunca). El informe final y el comprobante se conservan.</td></tr>
				</table>
				<h2>Página de resultado</h2>
				<table class="form-table">
					<tr><th>Crédito de la estructura 3D</th><td><input class="large-text" type="text" name="structure_credit" value="<?php echo esc_attr( $s['structure_credit'] ); ?>"><p class="description">Nombre de la fuente bajo el visor 3D. Siempre se muestra, con la licencia CC BY 4.0 enlazada, el aviso de que MAGEN marcó la variante y las citas, porque la licencia lo exige. Vacío = «AlphaFold DB (EMBL-EBI / Google DeepMind)».</p></td></tr>
				</table>
				<h2>Cabecera del sitio</h2>
				<table class="form-table">
					<tr><th>Botón «Portal de clientes»</th><td><label><input type="checkbox" name="header_link" value="1" <?php checked( $s['header_link'] ); ?>> Añadirlo a la cabecera de Magen Fold en las páginas que todavía no lo tienen</label><p class="description">Solo actúa si la página no trae ya un enlace al portal (el paquete de Wakoo lo trae). Útil en páginas editadas en el sitio que una actualización del paquete no reemplaza.</p></td></tr>
				</table>
				<h2>Correos al cliente</h2>
				<table class="form-table">
					<tr><th>Nombre del remitente</th><td><input class="regular-text" type="text" name="mail_from_name" value="<?php echo esc_attr( $s['mail_from_name'] ); ?>"></td></tr>
					<tr><th>Correo del remitente</th><td><input class="regular-text" type="email" name="mail_from" value="<?php echo esc_attr( $s['mail_from'] ); ?>"><p class="description">Vacío = <code><?php echo esc_html( Magen_Portal_Mail::sender()[1] ); ?></code>. Mejor: configúralo en <a href="<?php echo esc_url( admin_url( class_exists( 'Magen_Mail' ) ? 'admin.php?page=magen-mail' : 'options-general.php?page=magen-mail' ) ); ?>"><?php echo class_exists( 'Magen_Mail' ) ? 'MAGEN Mail' : 'Ajustes → Correo MAGEN'; ?></a>, con tu correo corporativo y SMTP; allí tiene prioridad.</p></td></tr>
					<tr><th>Texto de soporte</th><td><textarea name="support_text" rows="2" class="large-text" placeholder="¿Dudas? Escríbenos por WhatsApp al ..."><?php echo esc_textarea( $s['support_text'] ); ?></textarea></td></tr>
				</table>
				<?php submit_button( 'Guardar ajustes' ); ?>
			</form>
			<hr>
			<h2>Probar la conexión</h2>
			<p>Página del portal: <a href="<?php echo esc_url( Magen_Portal::portal_url() ); ?>" target="_blank"><?php echo esc_html( Magen_Portal::portal_url() ); ?></a> (shortcode <code>[magen_portal]</code>).</p>
			<p>Configuración recibida del hub: <?php echo count( $cfg['methods'] ); ?> método(s) de pago, <?php echo count( $cfg['studies'] ); ?> tipo(s) de estudio<?php echo $cfg['fetched'] ? ' · actualizada ' . esc_html( human_time_diff( (int) $cfg['fetched'] ) ) . ' atrás' : ''; ?>.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="magen_portal_test">
				<?php wp_nonce_field( 'magen_portal_test' ); ?>
				<?php submit_button( 'Probar conexión y sincronizar', 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	public static function page_requests() {
		$status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : ''; // phpcs:ignore
		$rows   = Magen_Portal_DB::query( array( 'status' => $status ) );
		?>
		<div class="wrap">
			<h1>MAGEN Portal · Solicitudes</h1>
			<p>Vista de consulta. Los pagos se aprueban y los informes se envían desde <strong>MAGEN Hub</strong>.</p>
			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=magen-portal' ) ); ?>" class="<?php echo $status ? '' : 'current'; ?>">Todas</a> | </li>
				<?php foreach ( Magen_Portal::statuses() as $k => $l ) : ?>
					<li><a class="<?php echo $status === $k ? 'current' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=magen-portal&status=' . $k ) ); ?>"><?php echo esc_html( $l ); ?></a> | </li>
				<?php endforeach; ?>
			</ul>
			<table class="widefat striped">
				<thead><tr><th>Solicitud</th><th>Cliente</th><th>Estudio</th><th>Pago</th><th>Estado</th><th>Fecha</th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?><tr><td colspan="6">No hay solicitudes.</td></tr><?php endif; ?>
				<?php foreach ( $rows as $r ) : $u = get_userdata( $r['user_id'] ); ?>
					<tr>
						<td><strong><?php echo esc_html( $r['code'] ); ?></strong></td>
						<td><?php echo esc_html( $u ? $u->display_name . ' <' . $u->user_email . '>' : '—' ); ?></td>
						<td><?php echo esc_html( $r['study_label'] ); ?></td>
						<td><?php echo esc_html( ( isset( $r['payment']['method_label'] ) ? $r['payment']['method_label'] : '' ) . ' · ' . ( isset( $r['payment']['reference'] ) ? $r['payment']['reference'] : '' ) ); ?></td>
						<td><?php echo esc_html( Magen_Portal::status_label( $r['status'] ) ); ?></td>
						<td><?php echo esc_html( get_date_from_gmt( $r['created'], 'd/m/Y H:i' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	public static function page_audit() {
		$rows = Magen_Portal_DB::audit_rows( isset( $_GET['request'] ) ? absint( $_GET['request'] ) : 0 ); // phpcs:ignore
		?>
		<div class="wrap">
			<h1>MAGEN Portal · Registro de auditoría</h1>
			<p>Registros, vistas y descargas de archivos, entregas al hub y accesos rechazados a la API (últimos 300).</p>
			<table class="widefat striped">
				<thead><tr><th>Fecha</th><th>Usuario</th><th>Solicitud</th><th>Acción</th><th>Detalle</th><th>IP</th></tr></thead>
				<tbody>
				<?php foreach ( $rows as $a ) : $u = $a['user_id'] ? get_userdata( $a['user_id'] ) : null; ?>
					<tr>
						<td><?php echo esc_html( get_date_from_gmt( $a['at'], 'd/m/Y H:i:s' ) ); ?></td>
						<td><?php echo esc_html( $u ? $u->user_email : ( $a['user_id'] ? '#' . $a['user_id'] : 'sistema / hub' ) ); ?></td>
						<td><?php echo $a['request_id'] ? '#' . (int) $a['request_id'] : ''; ?></td>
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
		$rows = $wpdb->get_results( 'SELECT id, route, attempts, next_try, last_error, status, created FROM ' . Magen_Portal_DB::t( 'outbox' ) . ' ORDER BY id DESC LIMIT 100', ARRAY_A ); // phpcs:ignore
		?>
		<div class="wrap">
			<h1>MAGEN Portal · Cola de envíos al hub</h1>
			<p>Si el hub no responde, cada envío se reintenta solo (1 min, 2, 4, 8… hasta 6 h entre intentos).</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="magen_portal_retry">
				<?php wp_nonce_field( 'magen_portal_retry' ); ?>
				<?php submit_button( 'Reintentar ahora', 'secondary', 'submit', false ); ?>
			</form>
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
						<td><?php echo esc_html( get_date_from_gmt( $o['created'], 'd/m/Y H:i' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
