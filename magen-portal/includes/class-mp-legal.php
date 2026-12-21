<?php
/**
 * Legal documents accepted at registration: each one with its own checkbox. The accepted version, a hash of the exact
 * text, the date, the IP and the browser are stored per user, and every version of each text is kept so it can be
 * shown later. When a text changes, clients must accept the new version before sending a new request.
 *
 * The default texts are a starting draft: a lawyer should review them for the jurisdiction where MAGEN operates.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Portal_Legal {

	public static function init() {
		add_shortcode( 'magen_legal', array( __CLASS__, 'shortcode' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_magen_portal_legal', array( __CLASS__, 'save' ) );
	}

	/* ---------- documents ---------- */

	public static function keys() {
		return array( 'terminos', 'privacidad', 'consentimiento', 'aviso_medico', 'pagos' );
	}

	public static function company_defaults() {
		return array(
			'empresa'      => 'MAGEN',
			'rif'          => '',
			'direccion'    => '',
			'correo'       => get_option( 'admin_email' ),
			'jurisdiccion' => 'la República Bolivariana de Venezuela',
		);
	}

	public static function company() {
		$c = get_option( 'magen_portal_company', array() );
		return wp_parse_args( is_array( $c ) ? $c : array(), self::company_defaults() );
	}

	/** Documents in a language: version and date are shared; title, checkbox text and body are per language. */
	public static function docs( $lang = null ) {
		$lang = $lang ? $lang : Magen_Portal_I18n::lang();
		$es   = self::docs_es();
		if ( 'es' === $lang ) {
			return $es;
		}
		$tr   = get_option( 'magen_portal_legal_tr', array() );
		$tr   = is_array( $tr ) && isset( $tr[ $lang ] ) && is_array( $tr[ $lang ] ) ? $tr[ $lang ] : array();
		$def  = self::defaults_lang( $lang );
		foreach ( $es as $k => $d ) {
			foreach ( array( 'title', 'label', 'text' ) as $f ) {
				if ( ! empty( $tr[ $k ][ $f ] ) ) {
					$es[ $k ][ $f ] = $tr[ $k ][ $f ];
				} elseif ( ! empty( $def[ $k ][ $f ] ) ) {
					$es[ $k ][ $f ] = $def[ $k ][ $f ];
				}
			}
		}
		return $es;
	}

	/** Default translations of the drafts (includes/i18n/legal-{lang}.php). */
	public static function defaults_lang( $lang ) {
		$f = MAGEN_PORTAL_DIR . 'includes/i18n/legal-' . sanitize_key( $lang ) . '.php';
		$d = is_file( $f ) ? include $f : array();
		return is_array( $d ) ? $d : array();
	}

	private static function docs_es() {
		$saved = get_option( 'magen_portal_legal', array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array();
		foreach ( self::defaults() as $k => $d ) {
			$s         = isset( $saved[ $k ] ) && is_array( $saved[ $k ] ) ? $saved[ $k ] : array();
			$out[ $k ] = array(
				'title'   => isset( $s['title'] ) ? $s['title'] : $d['title'],
				'label'   => isset( $s['label'] ) ? $s['label'] : $d['label'],
				'text'    => isset( $s['text'] ) ? $s['text'] : $d['text'],
				'version' => isset( $s['version'] ) ? (int) $s['version'] : 1,
				'updated' => isset( $s['updated'] ) ? (int) $s['updated'] : 0,
			);
		}
		return $out;
	}

	/** Text with the company data filled in. */
	public static function render_text( $text ) {
		$c = self::company();
		$r = array();
		foreach ( $c as $k => $v ) {
			$r[ '{' . $k . '}' ] = '' !== trim( (string) $v ) ? Magen_Portal_I18n::t( $v ) : '[' . strtoupper( $k ) . ']';
		}
		return strtr( (string) $text, $r );
	}

	public static function hash( $doc ) {
		return hash( 'sha256', self::render_text( $doc['text'] ) );
	}

	/* ---------- acceptance ---------- */

	/** Validate the checkboxes of a form. Returns a list of missing document titles. */
	public static function missing_from_post() {
		$missing = array();
		foreach ( self::docs() as $k => $d ) {
			if ( empty( $_POST[ 'legal_' . $k ] ) ) { // phpcs:ignore
				$missing[] = $d['title'];
			}
		}
		return $missing;
	}

	public static function record( $user_id ) {
		$acc = get_user_meta( $user_id, 'magen_legal', true );
		$acc = is_array( $acc ) ? $acc : array();
		$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 250 ) : '';
		foreach ( self::docs() as $k => $d ) {
			$acc[ $k ] = array(
				'lang'    => Magen_Portal_I18n::lang(),
				'version' => $d['version'],
				'hash'    => self::hash( $d ),
				'at'      => time(),
				'ip'      => Magen_Portal::client_ip(),
				'ua'      => $ua,
			);
		}
		update_user_meta( $user_id, 'magen_legal', $acc );
		update_user_meta( $user_id, 'magen_consent_at', time() );
		$log   = get_user_meta( $user_id, 'magen_legal_log', true );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array( 'at' => time(), 'ip' => Magen_Portal::client_ip(), 'docs' => wp_list_pluck( $acc, 'version' ) );
		update_user_meta( $user_id, 'magen_legal_log', array_slice( $log, -50 ) );
		Magen_Portal_DB::audit( 'legal_accept', 0, wp_json_encode( wp_list_pluck( $acc, 'version' ) ) );
	}

	/** Documents whose current version the user has not accepted yet. */
	public static function pending( $user_id ) {
		$acc = get_user_meta( $user_id, 'magen_legal', true );
		$acc = is_array( $acc ) ? $acc : array();
		$out = array();
		foreach ( self::docs() as $k => $d ) {
			if ( empty( $acc[ $k ] ) || (int) $acc[ $k ]['version'] !== $d['version'] ) {
				$out[ $k ] = $d;
			}
		}
		return $out;
	}

	/** Summary sent to the hub with each request (proof of what the client accepted). */
	public static function summary( $user_id ) {
		$acc = get_user_meta( $user_id, 'magen_legal', true );
		$out = array();
		foreach ( is_array( $acc ) ? $acc : array() as $k => $a ) {
			if ( ! is_array( $a ) ) {
				continue; // Staff and MAGEN Cloud team members may have no acceptance stored.
			}
			$out[ $k ] = array( 'version' => (int) $a['version'], 'hash' => substr( (string) $a['hash'], 0, 16 ), 'at' => (int) $a['at'], 'ip' => (string) $a['ip'] );
		}
		return $out;
	}

	/** Checkboxes for the registration form (or the re-acceptance form). */
	public static function checkboxes( $only = null ) {
		$docs = null === $only ? self::docs() : $only;
		$html = '<div class="mp-legal">';
		foreach ( $docs as $k => $d ) {
			$checked = ! empty( $_POST[ 'legal_' . $k ] ) ? ' checked' : ''; // phpcs:ignore
			$html .= '<div class="mp-legal-item"><label class="mp-check"><input type="checkbox" name="legal_' . esc_attr( $k ) . '" value="1" required' . $checked . '> <span>' . esc_html( $d['label'] ) . '</span></label>'
				. '<details><summary>' . esc_html( sprintf( Magen_Portal_I18n::t( 'Leer «%1$s» (versión %2$s)' ), $d['title'], (int) $d['version'] ) ) . '</summary><div class="mp-legal-text">' . wpautop( esc_html( self::render_text( $d['text'] ) ) ) . '</div></details></div>';
		}
		return $html . '</div>';
	}

	/* ---------- public page ---------- */

	public static function shortcode( $atts ) {
		Magen_Portal_Front::enqueue();
		$atts = shortcode_atts( array( 'doc' => '' ), $atts );
		$docs = self::docs();
		$keys = $atts['doc'] && isset( $docs[ $atts['doc'] ] ) ? array( $atts['doc'] ) : array_keys( $docs );
		$html = '<div class="magen-portal mp-legal-page">';
		foreach ( $keys as $k ) {
			$d     = $docs[ $k ];
			$html .= '<section id="' . esc_attr( $k ) . '" class="mp-card"><h2>' . esc_html( $d['title'] ) . '</h2><p class="mp-small">' . esc_html( sprintf( Magen_Portal_I18n::t( 'Versión %s' ), (int) $d['version'] ) ) . ( $d['updated'] ? ' · ' . esc_html( wp_date( 'd/m/Y', $d['updated'] ) ) : '' ) . '</p>' . wpautop( esc_html( self::render_text( $d['text'] ) ) ) . '</section>';
		}
		$l = Magen_Portal_I18n::lang();
		return str_replace( '<div class="magen-portal mp-legal-page">', '<div class="magen-portal mp-legal-page mp-lang-' . esc_attr( $l ) . ( Magen_Portal_I18n::is_rtl( $l ) ? ' mp-rtl' : '' ) . '" lang="' . esc_attr( $l ) . '">', $html ) . '</div>';
	}

	/* ---------- admin ---------- */

	public static function menu() {
		add_submenu_page( 'magen-portal', 'Documentos legales', 'Documentos legales', 'manage_options', 'magen-portal-legal', array( __CLASS__, 'page' ) );
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'magen_portal_legal' ) ) {
			wp_die( 'No autorizado.' );
		}
		$in   = wp_unslash( $_POST ); // phpcs:ignore
		$lang = Magen_Portal_I18n::valid( isset( $in['doc_lang'] ) ? $in['doc_lang'] : 'es' );
		if ( $lang && 'es' !== $lang ) {
			self::save_lang( $lang, $in );
		}
		$comp = array();
		foreach ( array_keys( self::company_defaults() ) as $k ) {
			$comp[ $k ] = sanitize_text_field( isset( $in[ 'co_' . $k ] ) ? $in[ 'co_' . $k ] : '' );
		}
		$old_company = self::company();
		update_option( 'magen_portal_company', $comp );
		$company_changed = $old_company !== self::company();
		$docs    = self::docs();
		$hist    = get_option( 'magen_portal_legal_history', array() );
		$hist    = is_array( $hist ) ? $hist : array();
		$saved   = array();
		$bumped  = array();
		foreach ( $docs as $k => $d ) {
			$title = sanitize_text_field( $in[ 'title_' . $k ] );
			$label = sanitize_text_field( $in[ 'label_' . $k ] );
			$text  = sanitize_textarea_field( $in[ 'text_' . $k ] );
			$ver   = $d['version'];
			$upd   = $d['updated'];
			if ( $text !== $d['text'] || $company_changed ) {
				$ver++;
				$upd      = time();
				$bumped[] = $title;
			}
			$saved[ $k ] = array( 'title' => $title, 'label' => $label, 'text' => $text, 'version' => $ver, 'updated' => $upd );
			$hist[ $k ][ $ver ] = array( 'at' => $upd ? $upd : time(), 'text' => self::render_text( $text ) );
		}
		update_option( 'magen_portal_legal', $saved );
		update_option( 'magen_portal_legal_history', $hist, false );
		$msg = $bumped ? 'Documentos guardados. Nueva versión de: ' . implode( ', ', $bumped ) . '. Los clientes la aceptarán antes de su próxima solicitud.' : 'Documentos guardados (sin cambios de texto).';
		wp_safe_redirect( add_query_arg( array( 'page' => 'magen-portal-legal', 'magen_msg' => rawurlencode( $msg ), 'magen_ok' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/** Save the texts of one translation. A changed body raises the document version (clients accept it again). */
	private static function save_lang( $lang, $in ) {
		$cur    = self::docs( $lang );
		$tr     = get_option( 'magen_portal_legal_tr', array() );
		$tr     = is_array( $tr ) ? $tr : array();
		$es     = get_option( 'magen_portal_legal', array() );
		$es     = is_array( $es ) ? $es : array();
		$all_es = self::docs_es();
		$bumped = array();
		foreach ( $cur as $k => $d ) {
			$new = array(
				'title' => sanitize_text_field( $in[ 'title_' . $k ] ),
				'label' => sanitize_text_field( $in[ 'label_' . $k ] ),
				'text'  => sanitize_textarea_field( $in[ 'text_' . $k ] ),
			);
			if ( $new['text'] !== $d['text'] ) {
				$es[ $k ]            = isset( $es[ $k ] ) ? $es[ $k ] : array_intersect_key( $all_es[ $k ], array_flip( array( 'title', 'label', 'text' ) ) );
				$es[ $k ]['version'] = $all_es[ $k ]['version'] + 1;
				$es[ $k ]['updated'] = time();
				$bumped[]            = $new['title'];
			}
			$tr[ $lang ][ $k ] = $new;
		}
		update_option( 'magen_portal_legal_tr', $tr );
		update_option( 'magen_portal_legal', $es );
		$msg = $bumped ? 'Traducción guardada. Nueva versión de: ' . implode( ', ', $bumped ) . '.' : 'Traducción guardada (sin cambios de texto).';
		wp_safe_redirect( add_query_arg( array( 'page' => 'magen-portal-legal', 'lang' => $lang, 'magen_msg' => rawurlencode( $msg ), 'magen_ok' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function page() {
		$lang = Magen_Portal_I18n::valid( isset( $_GET['lang'] ) ? sanitize_key( $_GET['lang'] ) : 'es' ); // phpcs:ignore
		$lang = $lang ? $lang : 'es';
		$docs = self::docs( $lang );
		$c    = self::company();
		$names = array( 'es' => 'Español (maestro)', 'en' => 'English', 'fr' => 'Français', 'he' => 'עברית' );
		$page = Magen_Portal::page_id( 'magen_portal_legal_page_id', 'magen_legal' );
		?>
		<div class="wrap">
			<h1>MAGEN Portal · Documentos legales</h1>
			<div class="notice notice-warning inline"><p><strong>Importante:</strong> estos textos son un borrador de partida. Pide a un abogado que los revise y los adapte a la ley del país donde opera MAGEN (protección de datos de salud y genéticos, consumo, telemedicina y facturación) antes de abrir el portal al público.</p></div>
			<p>Cada documento se acepta con su propia casilla al crear la cuenta. Se guarda la versión, una huella del texto exacto, la fecha, la IP y el navegador. Si cambias un texto, sube de versión y los clientes deberán aceptarlo de nuevo antes de su próxima solicitud.
			<?php if ( $page ) : ?> Página pública: <a href="<?php echo esc_url( get_permalink( $page ) ); ?>" target="_blank"><?php echo esc_html( get_permalink( $page ) ); ?></a> (shortcode <code>[magen_legal]</code>).<?php endif; ?></p>
			<h2 class="nav-tab-wrapper">
				<?php foreach ( $names as $code => $nm ) : ?>
					<a class="nav-tab<?php echo $code === $lang ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'magen-portal-legal', 'lang' => $code ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $nm ); ?></a>
				<?php endforeach; ?>
			</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo 'he' === $lang ? ' dir="rtl"' : ''; ?>>
				<input type="hidden" name="action" value="magen_portal_legal">
				<input type="hidden" name="doc_lang" value="<?php echo esc_attr( $lang ); ?>">
				<?php wp_nonce_field( 'magen_portal_legal' ); ?>
				<?php if ( 'es' !== $lang ) : ?>
				<p class="description">Traducción que ve el cliente en la página de este idioma. La versión del documento es la misma para todos los idiomas: si cambias el texto completo, sube de versión.</p>
				<?php else : ?>
				<h2>Datos de la empresa</h2>
				<p class="description">Se insertan en los textos donde aparece {empresa}, {rif}, {direccion}, {correo} y {jurisdiccion}.</p>
				<table class="form-table">
					<tr><th>Razón social</th><td><input class="regular-text" name="co_empresa" value="<?php echo esc_attr( $c['empresa'] ); ?>"></td></tr>
					<tr><th>RIF / identificación fiscal</th><td><input class="regular-text" name="co_rif" value="<?php echo esc_attr( $c['rif'] ); ?>"></td></tr>
					<tr><th>Dirección</th><td><input class="large-text" name="co_direccion" value="<?php echo esc_attr( $c['direccion'] ); ?>"></td></tr>
					<tr><th>Correo de contacto y privacidad</th><td><input class="regular-text" name="co_correo" value="<?php echo esc_attr( $c['correo'] ); ?>"></td></tr>
					<tr><th>Jurisdicción</th><td><input class="regular-text" name="co_jurisdiccion" value="<?php echo esc_attr( $c['jurisdiccion'] ); ?>"></td></tr>
				</table>
				<?php endif; ?>
				<?php foreach ( $docs as $k => $d ) : ?>
					<h2><?php echo esc_html( $d['title'] ); ?> <span style="font-weight:400;color:#666">· versión <?php echo (int) $d['version']; ?></span></h2>
					<table class="form-table">
						<tr><th>Título</th><td><input class="regular-text" name="title_<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $d['title'] ); ?>"></td></tr>
						<tr><th>Texto de la casilla</th><td><input class="large-text" name="label_<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $d['label'] ); ?>"></td></tr>
						<tr><th>Texto completo</th><td><textarea class="large-text" rows="12" name="text_<?php echo esc_attr( $k ); ?>"><?php echo esc_textarea( $d['text'] ); ?></textarea></td></tr>
					</table>
				<?php endforeach; ?>
				<?php submit_button( 'Guardar documentos' ); ?>
			</form>
		</div>
		<?php
	}

	/* ---------- default drafts ---------- */

	public static function defaults() {
		return array(
			'terminos'       => array(
				'title' => 'Términos y condiciones del servicio',
				'label' => 'He leído y acepto los Términos y condiciones del servicio.',
				'text'  => "1. Quiénes somos. Este portal pertenece a {empresa} (identificación fiscal {rif}, domicilio en {direccion}; contacto: {correo}). Al crear una cuenta aceptas estas condiciones.\n\n2. Qué ofrecemos. {empresa} presta un servicio de interpretación bioinformática de informes y archivos de laboratorio genómico (por ejemplo PDF, VCF o FASTQ) que el cliente aporta. El resultado es un informe técnico de apoyo. No realizamos la toma de muestras ni la secuenciación, salvo que se indique expresamente.\n\n3. Cuenta. Debes ser mayor de edad y dar datos veraces. Eres responsable de guardar tu contraseña y de todo lo que se haga con tu cuenta. Si envías datos de otra persona (por ejemplo, de un hijo menor o de un paciente), declaras que tienes su autorización o la representación legal necesaria.\n\n4. Archivos que envías. Garantizas que los archivos son auténticos, que tienes derecho a compartirlos y que no contienen software dañino. Podemos rechazar archivos ilegibles, incompletos o que no correspondan al estudio contratado; en ese caso te lo diremos para que puedas corregirlo.\n\n5. Plazos. Los plazos de entrega son estimados y empiezan a contar cuando se confirma el pago y se reciben archivos válidos. Pueden variar según la complejidad del caso o la calidad de los datos.\n\n6. Limitaciones. La interpretación se basa en los datos aportados y en el conocimiento científico disponible a la fecha del informe, que cambia con el tiempo. Puede haber variantes no detectadas, mal clasificadas o de significado incierto. {empresa} no responde de decisiones tomadas sin la valoración de un profesional de la salud ni de errores en los datos de origen. En la medida en que la ley lo permita, la responsabilidad total de {empresa} se limita al importe pagado por el estudio.\n\n7. Propiedad intelectual. El informe es para tu uso personal y el de tu médico. El software, la marca y los métodos de análisis son propiedad de {empresa} o de sus licenciantes.\n\n8. Uso indebido. Queda prohibido usar el portal para fines ilícitos, intentar acceder a datos de otros usuarios o a sistemas no autorizados, o enviar archivos de terceros sin autorización. Podemos suspender cuentas que incumplan estas condiciones.\n\n9. Cambios. Podemos actualizar estas condiciones. Si el cambio es relevante, te pediremos que aceptes la nueva versión antes de tu próxima solicitud.\n\n10. Ley y jurisdicción. Estas condiciones se rigen por las leyes de {jurisdiccion}. Cualquier controversia se intentará resolver primero de forma amistosa escribiendo a {correo}.",
			),
			'privacidad'     => array(
				'title' => 'Política de privacidad y tratamiento de datos de salud y genéticos',
				'label' => 'He leído la Política de privacidad y autorizo el tratamiento de mis datos personales, de salud y genéticos según ella.',
				'text'  => "1. Responsable. {empresa} ({rif}), {direccion}. Para cualquier asunto de privacidad escribe a {correo}.\n\n2. Qué datos tratamos. (a) Datos de identificación y contacto: nombre, correo, teléfono y documento de identidad si lo das. (b) Datos de pago: método, referencia, fecha, monto, banco, titular y la imagen del comprobante. No guardamos números de tarjeta ni claves bancarias. (c) Datos de salud y genéticos: los informes y archivos de laboratorio que subes y el informe que elaboramos. Son datos especialmente protegidos. (d) Datos técnicos: dirección IP, navegador y registro de accesos y descargas, por seguridad.\n\n3. Para qué los usamos. Solo para: prestar el servicio contratado, verificar tu pago, comunicarnos contigo sobre tu solicitud, cumplir obligaciones legales y contables, y proteger la seguridad del portal. No vendemos tus datos. No los usamos para publicidad. No los usamos para investigación ni para entrenar modelos sin tu consentimiento expreso y separado.\n\n4. Base legal. Tu consentimiento expreso (que puedes retirar), la ejecución del servicio que contratas y el cumplimiento de obligaciones legales.\n\n5. Cómo los protegemos. Los archivos se guardan fuera de la carpeta pública del sitio, se transmiten cifrados (HTTPS) y con firma entre nuestros servidores, y solo se descargan con enlaces personales que caducan. Registramos quién ve y descarga cada archivo. El acceso interno se limita al personal que analiza tu caso, sujeto a confidencialidad.\n\n6. Con quién se comparten. Con el personal y los sistemas de {empresa} que realizan el análisis, y con proveedores de alojamiento y correo que actúan por nuestra cuenta con obligaciones de confidencialidad. Algunos de estos servidores pueden estar fuera de tu país. Durante el análisis se consultan bases de datos científicas públicas con datos de genes y variantes, sin tu nombre ni tus datos de contacto. Solo entregaremos datos a autoridades cuando la ley lo exija.\n\n7. Cuánto tiempo. Los archivos originales del estudio se borran automáticamente tras entregar el informe, en el plazo configurado por {empresa}. El informe final y los datos de pago se conservan mientras tengas cuenta y durante el tiempo que exijan las leyes contables y sanitarias. Puedes pedir el borrado anticipado.\n\n8. Tus derechos. Puedes pedir acceso, rectificación, borrado, oposición, limitación y copia de tus datos, y retirar tu consentimiento, escribiendo a {correo}. Retirar el consentimiento no afecta a lo ya hecho, pero puede impedir terminar un análisis en curso.\n\n9. Familiares. El análisis genético puede revelar información sobre tus familiares biológicos. Decidir si la compartes con ellos es tu decisión; te recomendamos hacerlo con asesoramiento genético.\n\n10. Cambios. Si cambiamos esta política te avisaremos y, si es necesario, te pediremos que la aceptes de nuevo.",
			),
			'consentimiento' => array(
				'title' => 'Consentimiento informado para el análisis genómico',
				'label' => 'Doy mi consentimiento informado para el análisis de mis datos genómicos y entiendo sus alcances, beneficios y limitaciones.',
				'text'  => "Declaro que:\n\n1. Entiendo que {empresa} analizará los informes y archivos genómicos que yo envíe (o los de la persona a quien represento legalmente) para elaborar un informe de interpretación.\n\n2. Entiendo que el análisis puede dar resultados (a) positivos, con variantes de importancia clínica; (b) negativos, sin hallazgos relevantes, lo que no descarta del todo un riesgo; o (c) inciertos, con variantes de significado desconocido cuya interpretación puede cambiar con el tiempo.\n\n3. Entiendo que puede haber hallazgos secundarios o inesperados (por ejemplo, riesgo de otras enfermedades, información sobre familiares o sobre parentesco) y que el informe puede mencionarlos cuando tengan relevancia médica.\n\n4. Entiendo que la calidad del resultado depende de la calidad de los datos aportados y del conocimiento científico actual.\n\n5. Entiendo que los resultados pueden tener consecuencias emocionales, familiares y, según la ley de cada país, de seguros o empleo, y que se recomienda recibir asesoramiento genético antes y después del estudio.\n\n6. Entiendo que puedo retirar este consentimiento en cualquier momento escribiendo a {correo}, y pedir el borrado de mis archivos.\n\n7. Si envío datos de otra persona, declaro que cuento con su consentimiento o que soy su representante legal.\n\n8. He tenido la oportunidad de hacer preguntas a {empresa} antes de aceptar.",
			),
			'aviso_medico'   => array(
				'title' => 'Aviso: el servicio no sustituye el consejo médico',
				'label' => 'Entiendo que el informe es un apoyo técnico y no sustituye el diagnóstico ni el consejo de un médico.',
				'text'  => "El informe de {empresa} es una herramienta de apoyo técnico e informativo. No es un diagnóstico médico, no es una prescripción y no sustituye la consulta con un médico ni con un especialista en genética.\n\nNo inicies, cambies ni suspendas ningún tratamiento, ni tomes decisiones reproductivas o quirúrgicas, basándote solo en este informe. Comparte siempre el resultado con tu médico tratante, que es quien puede valorarlo junto con tu historia clínica, tu exploración y otras pruebas.\n\nLas menciones a fármacos, ensayos clínicos o guías son informativas y pueden no estar disponibles o no ser adecuadas para ti.\n\nEste portal no atiende urgencias. Si tienes una urgencia médica, acude al servicio de emergencias más cercano.",
			),
			'pagos'          => array(
				'title' => 'Política de pagos y reembolsos',
				'label' => 'He leído y acepto la Política de pagos y reembolsos.',
				'text'  => "1. Precios. El precio de cada estudio se muestra antes de enviar la solicitud, en la moneda indicada. Puede cambiar en el futuro, pero se respeta el precio vigente cuando enviaste la solicitud.\n\n2. Cómo pagar. Aceptamos los métodos que aparecen en el formulario (por ejemplo Pago Móvil, transferencia, Zelle o Binance). Tras pagar, debes subir el comprobante con la referencia, la fecha, el monto, el banco de origen y el titular. Los costes o comisiones de tu banco o plataforma corren por tu cuenta.\n\n3. Verificación. El análisis empieza solo cuando confirmamos el pago. Si no podemos confirmarlo, te avisaremos para que revises los datos o subas un comprobante nuevo; no hace falta volver a subir los archivos del estudio. Un comprobante falso o alterado supone la cancelación de la solicitud y podrá comunicarse a las autoridades.\n\n4. Pagos en otra moneda. Si pagas en una moneda distinta a la del precio, se aplicará la tasa de cambio oficial del día del pago, salvo que se indique otra cosa en el método de pago.\n\n5. Reembolsos. (a) Si cancelas antes de que empiece el análisis, te devolvemos el importe pagado menos los costes de la transacción. (b) Si no podemos hacer el análisis por causas nuestras, te devolvemos el importe completo. (c) Si los archivos que enviaste son ilegibles o no sirven para el estudio y no puedes aportar otros, devolvemos el 50 % del importe. (d) Una vez iniciado el análisis o entregado el informe no hay reembolso, porque el servicio ya se prestó. El desacuerdo con un resultado no da derecho a reembolso; puedes pedirnos una revisión.\n\n6. Cómo pedir un reembolso. Escribe a {correo} con el número de solicitud. Respondemos en un máximo de 10 días hábiles. El reembolso se hace por el mismo medio de pago siempre que sea posible.\n\n7. Facturación. Si necesitas factura, pídela a {correo} con tus datos fiscales.",
			),
		);
	}
}
