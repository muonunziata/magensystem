<?php
/**
 * MAGEN Mail screens: Ajustes (sender, method, SMTP, test), DNS y DKIM (records to copy, live check), Registro.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Mail_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		foreach ( array( 'save', 'test', 'dkim_new' ) as $a ) {
			add_action( 'admin_post_magen_mail_' . $a, array( __CLASS__, 'do_' . $a ) );
		}
		add_filter( 'plugin_action_links_magen-mail/magen-mail.php', function ( $l ) {
			array_unshift( $l, '<a href="' . esc_url( self::url() ) . '">Ajustes</a>' );
			return $l;
		} );
	}

	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'magen-mail' ), $args ), admin_url( 'admin.php' ) );
	}

	public static function menu() {
		add_menu_page( 'MAGEN Mail', 'MAGEN Mail', 'manage_options', 'magen-mail', array( __CLASS__, 'page' ), 'dashicons-email-alt', 81 );
	}

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Sin permiso', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'magen_mail_' . $action );
	}

	private static function back( $tab, $msg, $ok = true ) {
		wp_safe_redirect( self::url( array( 'tab' => $tab, $ok ? 'ok' : 'err' => rawurlencode( $msg ) ) ) );
		exit;
	}

	private static function badge( $state ) {
		$map = array(
			'ok'        => array( '#e3f6f1', '#1d7a66', 'Publicado' ),
			'missing'   => array( '#fdecec', '#b42318', 'No encontrado' ),
			'different' => array( '#fff4e0', '#9a5b00', 'Publicado con otra clave' ),
			'unknown'   => array( '#eef1f5', '#5b6575', 'No se pudo consultar' ),
		);
		$m = $map[ $state ] ?? $map['unknown'];
		return '<span style="display:inline-block;padding:2px 10px;border-radius:99px;font-weight:600;background:' . $m[0] . ';color:' . $m[1] . '">' . esc_html( $m[2] ) . '</span>';
	}

	private static function copy_box( $label, $value, $id ) {
		return '<div class="mm-rec"><div class="mm-rec-l">' . esc_html( $label ) . '</div><div class="mm-rec-v"><code id="' . esc_attr( $id ) . '">' . esc_html( $value ) . '</code><button type="button" class="button mm-copy" data-copy="' . esc_attr( $id ) . '">Copiar</button></div></div>';
	}

	public static function page() {
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'ajustes'; // phpcs:ignore
		$tabs = array( 'ajustes' => 'Ajustes y prueba', 'dns' => 'DNS y DKIM', 'registro' => 'Registro de envíos' );
		echo '<div class="wrap mm"><h1>MAGEN Mail</h1>';
		echo '<style>.mm .card{max-width:900px;padding:18px 22px;margin:14px 0}.mm-rec{margin:10px 0}.mm-rec-l{font-weight:600;margin-bottom:4px}.mm-rec-v{display:flex;gap:8px;align-items:flex-start}.mm-rec-v code{flex:1;display:block;padding:8px 10px;background:#f6f8fb;border:1px solid #dfe5ee;border-radius:6px;word-break:break-all;white-space:pre-wrap}.mm-kpi{display:flex;gap:14px;flex-wrap:wrap}.mm-kpi div{background:#fff;border:1px solid #dfe5ee;border-radius:10px;padding:12px 16px;min-width:150px}.mm-kpi b{display:block;font-size:22px}.mm table.widefat td{vertical-align:top}.mm-steps li{margin-bottom:6px}</style>';
		if ( isset( $_GET['ok'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success"><p>' . esc_html( rawurldecode( sanitize_text_field( wp_unslash( $_GET['ok'] ) ) ) ) . '</p></div>'; // phpcs:ignore
		}
		if ( isset( $_GET['err'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-error"><p>' . esc_html( rawurldecode( sanitize_text_field( wp_unslash( $_GET['err'] ) ) ) ) . '</p></div>'; // phpcs:ignore
		}
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $l ) {
			echo '<a class="nav-tab' . ( $tab === $k ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( array( 'tab' => $k ) ) ) . '">' . esc_html( $l ) . '</a>';
		}
		echo '</nav>';
		call_user_func( array( __CLASS__, 'tab_' . ( isset( $tabs[ $tab ] ) ? $tab : 'ajustes' ) ) );
		echo '<script>document.querySelectorAll(".mm-copy").forEach(function(b){b.addEventListener("click",function(){var t=document.getElementById(b.dataset.copy).textContent;navigator.clipboard.writeText(t).then(function(){var o=b.textContent;b.textContent="Copiado";setTimeout(function(){b.textContent=o;},1500);});});});</script>';
		echo '</div>';
	}

	/* ------------------------------------------------------------- Ajustes */

	private static function tab_ajustes() {
		$s = Magen_Mail::settings();
		list( $name, $from ) = Magen_Mail::sender();
		$k = Magen_Mail_DKIM::get();
		$c = Magen_Mail_Log::counts();
		echo '<div class="mm-kpi" style="margin-top:14px"><div>Remitente<b style="font-size:15px">' . esc_html( $name ) . '</b>' . esc_html( $from ) . '</div><div>Envío<b>' . esc_html( 'smtp' === $s['method'] ? 'SMTP' : 'Servidor' ) . '</b>' . ( 'smtp' === $s['method'] ? esc_html( $s['host'] ) : 'función mail() del hosting' ) . '</div><div>Firma DKIM<b>' . ( $s['dkim'] && ! empty( $k['private'] ) ? 'Activa' : 'Apagada' ) . '</b>' . esc_html( $k['selector'] ?? '' ) . '._domainkey</div><div>Últimos 30 días<b>' . (int) $c['ok'] . ' enviados</b>' . (int) $c['fail'] . ' con error</div></div>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="magen_mail_save">';
		wp_nonce_field( 'magen_mail_save' );
		echo '<div class="card"><h2>Remitente</h2><table class="form-table">';
		echo '<tr><th><label for="mm-name">Nombre</label></th><td><input class="regular-text" id="mm-name" name="from_name" value="' . esc_attr( $s['from_name'] ) . '"></td></tr>';
		echo '<tr><th><label for="mm-from">Correo</label></th><td><input class="regular-text" type="email" id="mm-from" name="from" value="' . esc_attr( $s['from'] ) . '"><p class="description">Todos los correos del sitio salen con esta dirección; también es la dirección de rebote (Return-Path), para que el SPF se alinee y Gmail no muestre «vía servidor».</p></td></tr>';
		echo '<tr><th><label for="mm-reply">Responder a</label></th><td><input class="regular-text" type="email" id="mm-reply" name="reply_to" value="' . esc_attr( $s['reply_to'] ) . '" placeholder="' . esc_attr( $from ) . '"></td></tr>';
		echo '</table></div>';

		echo '<div class="card"><h2>Cómo se envía</h2><table class="form-table"><tr><th>Método</th><td>';
		echo '<label><input type="radio" name="method" value="php"' . checked( 'php', $s['method'], false ) . '> <b>Servidor del sitio</b>: lo envía el hosting, firmado con la clave DKIM de MAGEN Mail.</label><br>';
		echo '<label><input type="radio" name="method" value="smtp"' . checked( 'smtp', $s['method'], false ) . '> <b>SMTP con el buzón corporativo</b> (info@…): sale por el servidor de correo del dominio.</label></td></tr>';
		echo '<tr><th><label for="mm-host">Servidor SMTP</label></th><td><input class="regular-text" id="mm-host" name="host" value="' . esc_attr( $s['host'] ) . '" placeholder="mail.magenfold.com"></td></tr>';
		echo '<tr><th><label for="mm-port">Puerto y cifrado</label></th><td><input class="small-text" type="number" id="mm-port" name="port" value="' . (int) $s['port'] . '"> <select name="secure" id="mm-secure">';
		foreach ( array( 'ssl' => 'SSL (465)', 'tls' => 'TLS / STARTTLS (587)', 'none' => 'Ninguno (25)' ) as $kk => $l ) {
			echo '<option value="' . esc_attr( $kk ) . '"' . selected( $s['secure'], $kk, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th><label for="mm-user">Usuario</label></th><td><input class="regular-text" id="mm-user" name="user" value="' . esc_attr( $s['user'] ) . '" autocomplete="off" placeholder="info@magenfold.com"></td></tr>';
		echo '<tr><th><label for="mm-pass">Contraseña</label></th><td><input class="regular-text" type="password" id="mm-pass" name="pass" autocomplete="new-password" placeholder="' . ( $s['pass'] ? '•••••••• guardada (escribe otra para cambiarla)' : '' ) . '"><p class="description">Se guarda cifrada y no se vuelve a mostrar.</p></td></tr>';
		echo '<tr><th>Firma DKIM</th><td><label><input type="checkbox" name="dkim" value="1"' . checked( 1, (int) $s['dkim'], false ) . '> Firmar cada correo con la clave de este sitio (ver «DNS y DKIM»)</label></td></tr>';
		echo '<tr><th><label for="mm-days">Guardar el registro</label></th><td><input class="small-text" type="number" min="7" id="mm-days" name="log_days" value="' . (int) $s['log_days'] . '"> días</td></tr>';
		echo '</table>';
		submit_button( 'Guardar' );
		echo '</div></form>';
		echo '<script>(function(){var s=document.getElementById("mm-secure"),p=document.getElementById("mm-port");if(s&&p)s.addEventListener("change",function(){p.value={ssl:465,tls:587,none:25}[s.value];});})();</script>';

		echo '<div class="card"><h2>Correo de prueba</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="magen_mail_test">';
		wp_nonce_field( 'magen_mail_test' );
		echo '<p><input class="regular-text" type="email" name="to" value="' . esc_attr( wp_get_current_user()->user_email ) . '" required> <button class="button button-primary">Enviar prueba</button></p><p class="description">Para una nota de entregabilidad, envíala a la dirección que te da <b>mail-tester.com</b>. En Gmail, «Mostrar original» debe decir SPF: PASS, DKIM: PASS y DMARC: PASS.</p></form></div>';
	}

	public static function do_save() {
		self::guard( 'save' );
		$old = Magen_Mail::settings();
		$new = array(
			'from_name' => sanitize_text_field( wp_unslash( $_POST['from_name'] ?? '' ) ), // phpcs:ignore
			'from'      => sanitize_email( wp_unslash( $_POST['from'] ?? '' ) ), // phpcs:ignore
			'reply_to'  => sanitize_email( wp_unslash( $_POST['reply_to'] ?? '' ) ), // phpcs:ignore
			'method'    => 'smtp' === ( $_POST['method'] ?? '' ) ? 'smtp' : 'php', // phpcs:ignore
			'host'      => preg_replace( '/[^A-Za-z0-9.\-]/', '', wp_unslash( $_POST['host'] ?? '' ) ), // phpcs:ignore
			'port'      => min( 65535, max( 1, absint( $_POST['port'] ?? 465 ) ) ), // phpcs:ignore
			'secure'    => in_array( $_POST['secure'] ?? '', array( 'ssl', 'tls', 'none' ), true ) ? $_POST['secure'] : 'ssl', // phpcs:ignore
			'user'      => sanitize_text_field( wp_unslash( $_POST['user'] ?? '' ) ), // phpcs:ignore
			'pass'      => $old['pass'],
			'dkim'      => empty( $_POST['dkim'] ) ? 0 : 1, // phpcs:ignore
			'log_days'  => max( 7, absint( $_POST['log_days'] ?? 90 ) ), // phpcs:ignore
		);
		$pass = isset( $_POST['pass'] ) ? (string) wp_unslash( $_POST['pass'] ) : ''; // phpcs:ignore
		if ( '' !== $pass ) {
			$new['pass'] = Magen_Mail::seal( $pass );
		}
		if ( 'smtp' === $new['method'] && '' === $new['host'] ) {
			$new['method'] = 'php';
			update_option( Magen_Mail::OPT, $new, false );
			self::back( 'ajustes', 'Guardado, pero sin servidor SMTP el envío sigue por el servidor del sitio.', false );
		}
		update_option( Magen_Mail::OPT, $new, false );
		$k   = Magen_Mail_DKIM::get();
		$msg = 'Ajustes guardados.';
		if ( ! empty( $k['domain'] ) && Magen_Mail::domain_of( Magen_Mail::sender()[1] ) !== $k['domain'] ) {
			$msg .= ' El remitente es de otro dominio que la clave DKIM: crea una clave nueva en «DNS y DKIM».';
		}
		self::back( 'ajustes', $msg );
	}

	public static function do_test() {
		self::guard( 'test' );
		$to = sanitize_email( wp_unslash( $_POST['to'] ?? '' ) ); // phpcs:ignore
		if ( ! is_email( $to ) ) {
			self::back( 'ajustes', 'Escribe un correo válido.', false );
		}
		$err = '';
		$cb  = function ( $e ) use ( &$err ) { $err = $e->get_error_message(); };
		add_action( 'wp_mail_failed', $cb );
		list( , $from ) = Magen_Mail::sender();
		$k  = Magen_Mail_DKIM::get();
		$ok = wp_mail( $to, 'Prueba de correo · Magen Fold', '<p>Hola,</p><p>Este es un correo de prueba de <strong>Magen Fold</strong>, enviado desde <strong>' . esc_html( $from ) . '</strong>' . ( Magen_Mail::settings()['dkim'] && ! empty( $k['private'] ) ? ' y firmado con DKIM (selector <strong>' . esc_html( $k['selector'] ) . '</strong>)' : '' ) . '.</p><p>Si llegó a la bandeja de entrada, el envío está bien configurado.</p>', array( 'Content-Type: text/html; charset=UTF-8' ) );
		remove_action( 'wp_mail_failed', $cb );
		if ( $ok ) {
			self::back( 'ajustes', 'Prueba enviada a ' . $to . '. Revisa la bandeja de entrada (y spam).' );
		}
		self::back( 'ajustes', 'La prueba falló: ' . rtrim( $err ? $err : 'el servidor no aceptó el correo', '. ' ) . '.', false );
	}

	/* ---------------------------------------------------------- DNS y DKIM */

	private static function tab_dns() {
		$k      = Magen_Mail_DKIM::get();
		$domain = Magen_Mail::domain_of( Magen_Mail::sender()[1] );
		$dkim   = Magen_Mail_DKIM::check_dkim();
		$spf    = Magen_Mail_DKIM::check_spf( $domain );
		$dmarc  = Magen_Mail_DKIM::check_dmarc( $domain );
		$ip     = Magen_Mail_DKIM::server_ip();
		$smtp   = 'smtp' === Magen_Mail::settings()['method'];

		echo '<div class="card"><h2>1. DKIM (firma de MAGEN Mail) ' . self::badge( $dkim['state'] ) . '</h2>'; // phpcs:ignore
		if ( empty( $k['private'] ) ) {
			echo '<p>Todavía no hay clave. Crea una abajo.</p>';
		} else {
			echo '<p>MAGEN Mail firma cada correo con una clave propia de este sitio (RSA 2048, guardada cifrada). Para que los servidores la acepten, publica este registro <b>TXT</b> en el DNS de <b>' . esc_html( $k['domain'] ) . '</b>:</p>';
			echo self::copy_box( 'Tipo', 'TXT', 'mm-t1' ); // phpcs:ignore
			echo self::copy_box( 'Nombre (Host)', Magen_Mail_DKIM::record_host(), 'mm-h1' ); // phpcs:ignore
			echo self::copy_box( 'Valor', Magen_Mail_DKIM::record_value(), 'mm-v1' ); // phpcs:ignore
			echo self::copy_box( 'TTL', '1 hora (o el valor por defecto)', 'mm-ttl' ); // phpcs:ignore
			if ( 'different' === $dkim['state'] ) {
				echo '<p style="color:#9a5b00">En el DNS hay otra clave con ese nombre. Reemplaza su valor por el de arriba.</p>';
			}
			if ( $domain !== $k['domain'] ) {
				echo '<p style="color:#b42318">El remitente (' . esc_html( $domain ) . ') no es del dominio de la clave (' . esc_html( $k['domain'] ) . '): crea una clave nueva.</p>';
			}
		}
		echo '<p><a class="button button-primary" href="' . esc_url( self::url( array( 'tab' => 'dns', 'r' => time() ) ) ) . '">Verificar ahora</a> <span class="description">El DNS tarda de unos minutos a unas horas en propagarse.</span></p></div>';

		echo '<div class="card"><h2>Cómo publicarlo en GoDaddy</h2><ol class="mm-steps"><li>Entra en godaddy.com → <b>Mis productos</b> → junto a ' . esc_html( $k['domain'] ?? $domain ) . ', <b>DNS</b> (Administrar DNS).</li><li>Pulsa <b>Agregar nuevo registro</b>, tipo <b>TXT</b>.</li><li>En <b>Nombre</b> pega <code>' . esc_html( Magen_Mail_DKIM::record_host() ) . '</code> (GoDaddy añade solo el dominio).</li><li>En <b>Valor</b> pega el valor completo (empieza con <code>v=DKIM1</code>). Es largo: pégalo entero, en una sola línea.</li><li>Guarda, espera unos minutos y pulsa <b>Verificar ahora</b> aquí.</li></ol>';
		echo '<p class="description">Si el hosting (cPanel) también firma con DKIM, no pasa nada: los dos sistemas usan nombres distintos y pueden convivir.</p></div>';

		$spf_new = Magen_Mail_DKIM::suggest_spf( $spf['found'], $smtp ? '' : $ip );
		echo '<div class="card"><h2>2. SPF ' . self::badge( $spf['state'] ) . '</h2>'; // phpcs:ignore
		echo '<p>Dice qué servidores pueden enviar correo de ' . esc_html( $domain ) . '. Debe haber <b>un solo</b> registro SPF.</p>';
		if ( $spf['found'] ) {
			echo self::copy_box( 'Ahora en el DNS', $spf['found'], 'mm-s0' ); // phpcs:ignore
		}
		if ( 'unknown' === $spf['state'] ) {
			echo '<p>Este servidor no pudo consultar el DNS. Revisa en GoDaddy que haya <b>un solo</b> registro TXT que empiece con <code>v=spf1</code> y que incluya el servidor que envía' . ( $ip && ! $smtp ? ' (añade <code>ip4:' . esc_html( $ip ) . '</code> antes de <code>~all</code> si no está)' : '' ) . '. No crees un segundo registro SPF.</p>';
		} elseif ( $spf_new !== $spf['found'] ) {
			echo '<p>' . ( $spf['found'] ? 'Reemplaza el valor actual por este (añade el servidor de este sitio, ' . esc_html( $ip ) . '):' : 'Crea un registro TXT con nombre <code>@</code> y este valor:' ) . '</p>' . self::copy_box( 'Valor sugerido (TXT, nombre @)', $spf_new, 'mm-s1' ); // phpcs:ignore
		} else {
			echo '<p>✓ Está bien' . ( $ip && ! $smtp ? ': incluye el servidor de este sitio (' . esc_html( $ip ) . ')' : '' ) . '. No hay que cambiar nada.</p>';
		}
		echo '<p class="description">Con la firma DKIM publicada, DMARC aprueba aunque el SPF no coincida. Aun así, conviene que el servidor que envía esté en el SPF.</p></div>';

		$dm_new = Magen_Mail_DKIM::suggest_dmarc( $dmarc['found'], Magen_Mail::reply_to() );
		echo '<div class="card"><h2>3. DMARC ' . self::badge( $dmarc['state'] ) . '</h2>';
		if ( 'unknown' === $dmarc['state'] ) {
			echo '<p>No se pudo consultar. Si en GoDaddy ya hay un registro <code>_dmarc</code>, déjalo; si no, créalo con este valor:</p>' . self::copy_box( 'Valor sugerido', $dm_new, 'mm-d1' ); // phpcs:ignore
		} elseif ( $dmarc['found'] ) {
			echo self::copy_box( 'Ahora en el DNS (_dmarc)', $dmarc['found'], 'mm-d0' ); // phpcs:ignore
			echo '<p>' . ( false !== stripos( $dmarc['found'], 'p=quarantine' ) || false !== stripos( $dmarc['found'], 'p=reject' ) ? 'Tu política manda a spam (o rechaza) los correos que no se autentican. Con DKIM publicado, los de MAGEN Mail sí se autentican. Déjala como está.' : 'Está bien.' ) . '</p>';
		} else {
			echo '<p>Crea un registro TXT con nombre <code>_dmarc</code> y este valor:</p>' . self::copy_box( 'Valor sugerido', $dm_new, 'mm-d1' ); // phpcs:ignore
		}
		echo '</div>';

		echo '<div class="card"><h2>Clave DKIM</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'Se creará una clave nueva y tendrás que publicar el registro TXT nuevo en el DNS. ¿Continuar?\');"><input type="hidden" name="action" value="magen_mail_dkim_new">';
		wp_nonce_field( 'magen_mail_dkim_new' );
		echo '<p>' . ( ! empty( $k['created'] ) ? 'Creada el ' . esc_html( wp_date( 'j M Y', (int) $k['created'] ) ) . ' para ' . esc_html( $k['domain'] ) . '. ' : '' ) . 'Selector: <input type="text" name="selector" value="' . esc_attr( $k['selector'] ?? Magen_Mail_DKIM::default_selector() ) . '" class="regular-text" style="width:12em"> <button class="button">' . ( empty( $k['private'] ) ? 'Crear clave' : 'Crear una clave nueva' ) . '</button></p><p class="description">Cada sitio usa su propio selector (por ejemplo «magen» en magenfold.com y otro en el sitio del hub), así las dos firmas conviven.</p></form></div>';
	}

	public static function do_dkim_new() {
		self::guard( 'dkim_new' );
		$r = Magen_Mail_DKIM::generate( sanitize_text_field( wp_unslash( $_POST['selector'] ?? '' ) ) ); // phpcs:ignore
		if ( is_wp_error( $r ) ) {
			self::back( 'dns', $r->get_error_message(), false );
		}
		self::back( 'dns', 'Clave DKIM creada. Publica el registro TXT de abajo en el DNS.' );
	}

	/* ------------------------------------------------------------ Registro */

	private static function tab_registro() {
		$st   = isset( $_GET['st'] ) ? sanitize_key( $_GET['st'] ) : ''; // phpcs:ignore
		$rows = Magen_Mail_Log::rows( $st );
		echo '<p style="margin-top:14px">';
		foreach ( array( '' => 'Todos', 'ok' => 'Enviados', 'fail' => 'Con error' ) as $k => $l ) {
			echo '<a class="button' . ( $st === $k ? ' button-primary' : '' ) . '" href="' . esc_url( self::url( array( 'tab' => 'registro', 'st' => $k ) ) ) . '">' . esc_html( $l ) . '</a> ';
		}
		echo '<span class="description">Se guarda la fecha, el destinatario, el asunto y el resultado (nunca el contenido), ' . (int) Magen_Mail::settings()['log_days'] . ' días.</span></p>';
		echo '<table class="widefat striped"><thead><tr><th>Fecha</th><th>Para</th><th>Asunto</th><th>Envío</th><th>Resultado</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="5">Todavía no hay envíos.</td></tr>';
		}
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( wp_date( 'd/m/Y H:i', strtotime( $r['at'] . ' UTC' ) ) ) . '</td><td>' . esc_html( $r['recipients'] ) . '</td><td>' . esc_html( $r['subject'] ) . '</td><td>' . esc_html( 'smtp' === $r['method'] ? 'SMTP' : 'Servidor' ) . ( $r['dkim'] ? ' · DKIM' : '' ) . '</td><td>' . ( 'ok' === $r['status'] ? '<span style="color:#1d7a66;font-weight:600">Enviado</span>' : '<span style="color:#b42318;font-weight:600">Error</span><br><small>' . esc_html( (string) $r['error'] ) . '</small>' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
