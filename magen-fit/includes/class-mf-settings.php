<?php
/**
 * Ajustes → MAGEN Fit: connection with the MAGEN Fit hub, enrollment price, home call to action and the demo patient.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Settings {

	const DEMO_LOGIN = 'demo.fit';

	public static function init() {
		add_action( 'admin_menu', function () {
			add_options_page( 'MAGEN Fit', 'MAGEN Fit', 'manage_options', 'magen-fit', array( __CLASS__, 'render' ) );
		} );
		add_action( 'admin_post_magen_fit_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_magen_fit_ping', array( __CLASS__, 'ping' ) );
		add_action( 'admin_post_magen_fit_demo', array( __CLASS__, 'demo' ) );
	}

	private static function back( $msg, $ok = true ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'magen-fit', 'mf_msg' => rawurlencode( $msg ), 'mf_ok' => $ok ? 1 : 0 ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	public static function save() {
		check_admin_referer( 'magen_fit_save' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Sin permiso.' );
		}
		$in  = wp_unslash( $_POST ); // phpcs:ignore
		$old = Magen_Fit::settings();
		$s   = array(
			'hub_url'     => esc_url_raw( trim( (string) ( $in['hub_url'] ?? '' ) ) ),
			'secret'      => '' !== trim( (string) ( $in['secret'] ?? '' ) ) ? sanitize_text_field( $in['secret'] ) : $old['secret'],
			'slug'        => sanitize_title( (string) ( $in['slug'] ?? 'mi-fit' ) ) ?: 'mi-fit',
			'study_label' => sanitize_text_field( (string) ( $in['study_label'] ?? '' ) ),
			'price'       => sanitize_text_field( (string) ( $in['price'] ?? '' ) ),
			'currency'    => sanitize_text_field( (string) ( $in['currency'] ?? 'USD' ) ),
			'cta_on'      => empty( $in['cta_on'] ) ? 0 : 1,
			'demo_public' => empty( $in['demo_public'] ) ? 0 : 1,
			'cta_title'   => sanitize_text_field( (string) ( $in['cta_title'] ?? 'MAGEN FIT' ) ),
			'cta_text'    => sanitize_textarea_field( (string) ( $in['cta_text'] ?? '' ) ),
			'cta_button'  => sanitize_text_field( (string) ( $in['cta_button'] ?? '' ) ),
		);
		update_option( 'magen_fit_settings', $s );
		self::back( 'Ajustes guardados.' );
	}

	public static function ping() {
		check_admin_referer( 'magen_fit_ping' );
		$r = Magen_Fit_API::ping();
		self::back( is_wp_error( $r ) ? 'No conecta: ' . $r->get_error_message() : 'Conexión correcta con ' . ( $r['app'] ?? 'MAGEN Fit Hub' ) . ' ' . ( $r['version'] ?? '' ) . '.', ! is_wp_error( $r ) );
	}

	/** Creates (or rebuilds) the fictitious demo patient with a full validated plan and 4 weeks of check-ins. */
	public static function demo() {
		check_admin_referer( 'magen_fit_demo' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Sin permiso.' );
		}
		$pass = self::create_demo();
		self::back( 'Paciente demo listo. Usuario: ' . self::DEMO_LOGIN . ' · contraseña: ' . $pass . ' · abre ' . Magen_Fit::url() );
	}

	public static function create_demo( $pass = null ) {
		$pass = $pass ? $pass : wp_generate_password( 14, false, false );
		$p    = Magen_Fit_Demo_Data::profile();
		$u    = get_user_by( 'login', self::DEMO_LOGIN );
		$role = ( class_exists( 'Magen_Portal' ) && defined( 'Magen_Portal::ROLE' ) ) ? Magen_Portal::ROLE : 'subscriber';
		if ( ! $u ) {
			$id = wp_insert_user( array( 'user_login' => self::DEMO_LOGIN, 'user_pass' => $pass, 'user_email' => 'demo.fit@magenfold.invalid', 'first_name' => 'Valentina', 'last_name' => 'Rojas', 'display_name' => 'Valentina Rojas', 'role' => $role ) );
			if ( is_wp_error( $id ) ) {
				wp_die( esc_html( $id->get_error_message() ) );
			}
		} else {
			$id = $u->ID;
			wp_set_password( $pass, $id );
		}
		update_user_meta( $id, 'magen_fit_uid', 'demo' . md5( (string) $id . wp_salt() ) );
		update_user_meta( $id, 'magen_fit_today', '2026-12-13' );
		update_user_meta( $id, 'magen_fit_demo', 1 );
		update_user_meta( $id, 'magen_email_confirmed', 1 );
		$plan          = Magen_Fit_Engine::build( $p, Magen_Fit_Demo_Data::START );
		$plan['notas'] = Magen_Fit_Demo_Data::notes();
		Magen_Fit_Store::save( $id, array(
			'status'       => 'activo',
			'code'         => $p['codigo'],
			'month'        => 1,
			'plan'         => $plan,
			'signs'        => Magen_Fit_Demo_Data::signs(),
			'published'    => strtotime( '2026-11-15 18:00:00' ),
			'start_weight' => (float) $p['peso'],
			'labs'         => Magen_Fit_Engine::lab_cards( $p ),
			'team'         => array( 'Endocrinología' => $p['endocrino'], 'Nutrición' => $p['nutricionista'], 'Psicología y PNL' => $p['psicologo'], 'Entrenamiento' => $p['entrenador'] ),
			'visits'       => Magen_Fit_Demo_Data::visits(),
			'message'      => $p['mensaje'],
			'next_appt'    => $p['proxima_cita'],
		) );
		global $wpdb;
		$wpdb->delete( Magen_Fit_Store::t( 'checkins' ), array( 'user_id' => $id ) );
		foreach ( Magen_Fit_Demo_Data::checkins( '2026-12-12' ) as $row ) {
			Magen_Fit_Store::put_checkin( $id, $row );
		}
		if ( class_exists( 'Magen_Fit_Hub_Console' ) ) {
			Magen_Fit_Hub_Console::create_demo(); // Same site: the hub demo becomes this account (same uid).
		}
		return $pass;
	}

	public static function render() {
		$s   = Magen_Fit::settings();
		$msg = isset( $_GET['mf_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['mf_msg'] ) ) : ''; // phpcs:ignore
		$ok  = ! empty( $_GET['mf_ok'] ); // phpcs:ignore
		$cb  = rest_url( 'magen-fit/v1/event' );
		?>
		<div class="wrap">
			<h1>MAGEN Fit</h1>
			<?php if ( $msg ) : ?><div class="notice notice-<?php echo $ok ? 'success' : 'error'; ?>"><p><?php echo esc_html( $msg ); ?></p></div><?php endif; ?>
			<?php if ( ! Magen_Fit::portal_ready() ) : ?><div class="notice notice-warning"><p>MAGEN Fit usa las cuentas, los documentos legales y el formulario de pago de <strong>MAGEN Portal 1.7.0</strong> o posterior. Con <strong>MAGEN Admin</strong> activo, el pago de la inscripción se concilia allí como cualquier otro.</p></div><?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="magen_fit_save"><?php wp_nonce_field( 'magen_fit_save' ); ?>
				<h2>Conexión con el hub de MAGEN Fit</h2>
				<p>El hub de MAGEN Fit es un sitio aparte (independiente del hub NGS) donde trabaja el equipo. Usa la misma clave en los dos lados. Dirección de este sitio para el hub: <code><?php echo esc_html( home_url( '/' ) ); ?></code></p>
				<table class="form-table">
					<tr><th>URL del hub de MAGEN Fit</th><td><input class="regular-text" type="url" name="hub_url" value="<?php echo esc_attr( $s['hub_url'] ); ?>" placeholder="https://fit.ejemplo.com/"></td></tr>
					<tr><th>Clave compartida</th><td><input class="regular-text" type="password" name="secret" value="" placeholder="<?php echo $s['secret'] ? 'Guardada (escribe para cambiarla)' : 'Mínimo 32 caracteres'; ?>" autocomplete="new-password"><p class="description">Sugerencia: <code><?php echo esc_html( wp_generate_password( 48, false, false ) ); ?></code></p></td></tr>
				</table>
				<h2>Inscripción</h2>
				<table class="form-table">
					<tr><th>Dirección del perfil</th><td><?php echo esc_html( home_url( '/' ) ); ?><input type="text" name="slug" value="<?php echo esc_attr( $s['slug'] ); ?>" size="14">/</td></tr>
					<tr><th>Nombre del programa</th><td><input class="regular-text" type="text" name="study_label" value="<?php echo esc_attr( $s['study_label'] ); ?>"></td></tr>
					<tr><th>Precio mensual</th><td><input type="text" name="price" value="<?php echo esc_attr( $s['price'] ); ?>" size="10"> <input type="text" name="currency" value="<?php echo esc_attr( $s['currency'] ); ?>" size="6"></td></tr>
				</table>
				<h2>Botón «MAGEN FIT» en la portada</h2>
				<table class="form-table">
					<tr><th>Mostrar en la portada</th><td><label><input type="checkbox" name="cta_on" value="1" <?php checked( $s['cta_on'] ); ?>> Añadirlo bajo la primera sección de la portada si la página no lo tiene</label><p class="description">También puedes ponerlo donde quieras con el shortcode <code>[magen_fit_cta]</code> (widget Shortcode).</p></td></tr>
					<tr><th>Título</th><td><input class="regular-text" type="text" name="cta_title" value="<?php echo esc_attr( $s['cta_title'] ); ?>"></td></tr>
					<tr><th>Texto</th><td><textarea class="large-text" rows="3" name="cta_text"><?php echo esc_textarea( $s['cta_text'] ); ?></textarea></td></tr>
					<tr><th>Botón</th><td><input class="regular-text" type="text" name="cta_button" value="<?php echo esc_attr( $s['cta_button'] ); ?>"></td></tr>
					<tr><th>Demo abierta</th><td><label><input type="checkbox" name="demo_public" value="1" <?php checked( $s['demo_public'] ); ?>> Cualquiera puede ver el perfil demo, sin cuenta, en <a href="<?php echo esc_url( Magen_Fit::url( array( 'demo' => 1 ) ) ); ?>" target="_blank"><?php echo esc_html( Magen_Fit::url( array( 'demo' => 1 ) ) ); ?></a></label><p class="description">Datos ficticios. Se puede tocar todo, pero no se guarda nada.</p></td></tr>
				</table>
				<?php submit_button( 'Guardar' ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:10px">
				<input type="hidden" name="action" value="magen_fit_ping"><?php wp_nonce_field( 'magen_fit_ping' ); ?><?php submit_button( 'Probar conexión', 'secondary', 'submit', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
				<input type="hidden" name="action" value="magen_fit_demo"><?php wp_nonce_field( 'magen_fit_demo' ); ?><?php submit_button( 'Crear paciente demo', 'secondary', 'submit', false ); ?>
			</form>
			<p class="description">El paciente demo (Valentina Rojas, MF-FIT-0001, datos ficticios) tiene su Informe FIT, plan validado y 4 semanas de registros. Su perfil queda fijado en el 13 de diciembre de 2026 (día 28 del plan).</p>
		</div>
		<?php
	}
}
