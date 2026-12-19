<?php
/**
 * Magen Fold brand instead of WordPress, everywhere a person can see it (pedido de muo, 12-dic):
 * sign-in pages (password, two-step, lost password), tab icon, page titles, admin bar, admin footer, dashboard
 * and the sender of the site's emails. Shared by MAGEN Portal and MAGEN Hub (same file in both plugins,
 * herramientas/empaquetar.sh checks it); the first copy loaded wins.
 *
 * @package MagenSecurity
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Magen_Brand' ) ) :

class Magen_Brand {

	const NAME = 'Magen Fold';
	const SITE = 'https://magenfold.com/'; // Public website: every MAGEN page links to it (pedido de muo, 14-dic).

	private static $url    = '';
	private static $hidden = false;

	/** $url: plugin URL ending with /. $hidden: operational hub (anonymous visitors only see the sign-in). */
	public static function init( $url, $hidden = false ) {
		if ( self::$url ) {
			self::$hidden = self::$hidden || $hidden;
			return;
		}
		self::$url    = $url;
		self::$hidden = $hidden;

		// Sign-in pages.
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'login_css' ) );
		add_filter( 'login_headerurl', array( __CLASS__, 'home' ) );
		add_filter( 'login_headertext', array( __CLASS__, 'name' ) );
		add_filter( 'login_title', array( __CLASS__, 'login_title' ), 99, 2 );
		add_filter( 'login_display_language_dropdown', '__return_false' );
		add_action( 'login_footer', array( __CLASS__, 'login_footer' ) );

		// Tab icon when the site has none of its own (WordPress would show its "W").
		add_filter( 'get_site_icon_url', array( __CLASS__, 'icon_url' ), 99, 2 );
		add_action( 'login_head', array( __CLASS__, 'head_links' ) );
		add_action( 'admin_head', array( __CLASS__, 'head_links' ) );
		add_action( 'wp_head', array( __CLASS__, 'head_links' ) );

		// wp-admin.
		add_filter( 'admin_title', array( __CLASS__, 'admin_title' ), 99, 2 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 999 );
		add_filter( 'admin_footer_text', array( __CLASS__, 'footer_text' ), 99 );
		add_filter( 'update_footer', '__return_empty_string', 99 );
		add_action( 'load-index.php', array( __CLASS__, 'home_screen' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu_labels' ), 999 );
		add_action( 'admin_head', array( __CLASS__, 'no_help' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'no_about' ) );
		add_action( 'do_faviconico', array( __CLASS__, 'faviconico' ) );
		$pagenow = isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '';
		if ( is_admin() || 'wp-login.php' === $pagenow ) {
			// Core and plugin texts on staff screens say Magen Fold instead of WordPress.
			add_filter( 'gettext', array( __CLASS__, 'gettext' ), 99 );
			add_filter( 'gettext_with_context', array( __CLASS__, 'gettext' ), 99 );
			add_filter( 'ngettext', array( __CLASS__, 'gettext' ), 99 );
		}

		// Emails: MAGEN Mail takes over all of it when it is active; this is the fallback without it.
		if ( ! class_exists( 'Magen_Mail' ) ) {
			// Never "WordPress <wordpress@…>"; optional SMTP with the corporate mailbox.
			add_filter( 'wp_mail_from_name', array( __CLASS__, 'mail_name' ), 99 );
			add_filter( 'wp_mail_from', array( __CLASS__, 'mail_from' ), 99 );
			add_action( 'phpmailer_init', array( __CLASS__, 'smtp' ), 5 );
			add_action( 'phpmailer_init', array( __CLASS__, 'finish_mail' ), 90 );
			add_filter( 'wp_mail', array( __CLASS__, 'mail_args' ), 99 );
			add_filter( 'auto_core_update_send_email', '__return_false' );
			add_filter( 'auto_plugin_update_send_email', '__return_false' );
			add_filter( 'auto_theme_update_send_email', '__return_false' );
			add_filter( 'send_core_update_notification_email', '__return_false' );
			add_action( 'admin_menu', array( __CLASS__, 'mail_menu' ) );
			add_action( 'admin_post_magen_mail_save', array( __CLASS__, 'mail_save' ) );

		}

		if ( self::$hidden ) {
			add_action( 'template_redirect', array( __CLASS__, 'hidden_front' ), 1 );
		}
	}

	public static function asset( $file ) {
		return self::$url . 'assets/brand/' . $file;
	}

	public static function name() {
		return self::NAME;
	}

	public static function home() {
		return home_url( '/' );
	}

	/** Public website of Magen Fold (filter magen_site_url to point elsewhere). */
	public static function site_url() {
		return (string) apply_filters( 'magen_site_url', self::SITE );
	}

	/** «magenfold.com», as people read it. */
	public static function site_label() {
		$host = (string) wp_parse_url( self::site_url(), PHP_URL_HOST );
		return preg_replace( '/^www\./', '', $host );
	}

	/** Link to the public website with a globe icon. $new_tab for staff panels, so open work is not lost. */
	public static function site_link( $class = '', $new_tab = true ) {
		$svg = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.7 3.8 5.7 3.8 9s-1.3 6.3-3.8 9c-2.5-2.7-3.8-5.7-3.8-9S9.5 5.7 12 3z"/></svg>';
		return '<a class="' . esc_attr( trim( 'magen-site-link ' . $class ) ) . '" href="' . esc_url( self::site_url() ) . '"' . ( $new_tab ? ' target="_blank" rel="noopener"' : '' ) . ' title="' . esc_attr( 'Ir a la web de Magen Fold' ) . '">' . $svg . '<span>' . esc_html( self::site_label() ) . '</span></a>';
	}

	public static function login_title( $login_title, $title ) {
		return $title . ' · ' . self::NAME;
	}

	public static function admin_title( $admin_title, $title ) {
		return wp_strip_all_tags( $title ) . ' · ' . self::NAME;
	}

	public static function icon_url( $url, $size ) {
		if ( '' === (string) $url || false !== strpos( (string) $url, 'w-logo' ) ) {
			$size = (int) $size;
			$pick = $size <= 32 ? 32 : ( $size <= 180 ? 180 : ( $size <= 192 ? 192 : 512 ) );
			return self::asset( 'magen-icon-' . $pick . '.png' );
		}
		return $url;
	}

	/** Tab and home-screen icons; the site's own icon (Ajustes → Generales) wins when it has one. */
	public static function head_links() {
		if ( function_exists( 'has_site_icon' ) && has_site_icon() ) {
			return; // WordPress prints the site icon itself on these hooks.
		}
		self::icon_links();
	}

	/** For MAGEN's own panels, which print their own <head>: always name an icon, or the browser asks /favicon.ico. */
	public static function panel_icons() {
		self::icon_links();
	}

	private static function icon_links() {
		$has = function_exists( 'has_site_icon' ) && has_site_icon();
		$i32 = $has ? get_site_icon_url( 32 ) : self::asset( 'magen-icon-32.png' );
		$i192 = $has ? get_site_icon_url( 192 ) : self::asset( 'magen-icon-192.png' );
		$i180 = $has ? get_site_icon_url( 180 ) : self::asset( 'magen-icon-180.png' );
		echo '<link rel="icon" href="' . esc_url( $i32 ) . '" sizes="32x32">' . "\n";
		echo '<link rel="icon" href="' . esc_url( $i192 ) . '" sizes="192x192">' . "\n";
		echo '<link rel="apple-touch-icon" href="' . esc_url( $i180 ) . '">' . "\n";
	}

	/** /favicon.ico served by the site: the Magen icon, never WordPress's. */
	public static function faviconico() {
		$ico = dirname( __DIR__ ) . '/assets/brand/favicon.ico';
		if ( ! get_option( 'site_icon' ) && is_readable( $ico ) ) {
			header( 'Content-Type: image/x-icon' );
			header( 'Cache-Control: public, max-age=604800' );
			readfile( $ico ); // phpcs:ignore
			exit;
		}
	}

	/** Staff texts: "WordPress" → "Magen Fold" (addresses such as wordpress.org stay as they are). */
	public static function gettext( $text ) {
		if ( false === strpos( (string) $text, 'WordPress' ) ) {
			return $text;
		}
		return preg_replace( '/(?<![\w.\/@-])WordPress(?!\.(?:org|com|net)|[\w\/-])/', self::NAME, $text );
	}

	public static function no_help() {
		echo '<style>#adminmenu #menu-dashboard .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;border-radius:5px;opacity:1}</style>' . "\n";
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen ) {
			$screen->remove_help_tabs();
			$screen->set_help_sidebar( '' );
		}
	}

	/** Core's "About", credits and freedoms pages go to the Magen home. */
	public static function no_about() {
		$page = isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '';
		if ( in_array( $page, array( 'about.php', 'credits.php', 'freedoms.php', 'privacy.php', 'contribute.php' ), true ) ) {
			wp_safe_redirect( admin_url() );
			exit;
		}
	}

	/** Side menu: "Dashboard" becomes "Inicio" with the Magen icon. */
	public static function menu_labels() {
		global $menu, $submenu;
		foreach ( (array) $menu as $k => $item ) {
			if ( isset( $item[2] ) && 'index.php' === $item[2] ) {
				$menu[ $k ][0] = 'Inicio'; // phpcs:ignore
				$menu[ $k ][6] = self::asset( 'magen-icon-32.png' ); // phpcs:ignore
			}
		}
		if ( isset( $submenu['index.php'] ) ) {
			foreach ( $submenu['index.php'] as $k => $item ) {
				if ( 'index.php' === $item[2] ) {
					$submenu['index.php'][ $k ][0] = 'Inicio'; // phpcs:ignore
				}
			}
		}
	}

	/** The panel links MAGEN can offer on this site and to this user. */
	private static function home_tiles() {
		$t = array();
		if ( class_exists( 'Magen_Admin_Panel' ) && ( current_user_can( 'manage_options' ) || current_user_can( 'magen_adm_access' ) ) ) {
			$t[] = array( Magen_Admin_Panel::url(), 'chart-area', 'MAGEN Admin', 'Clientes, pagos, contabilidad y RRHH.', true );
		}
		if ( class_exists( 'Magen_Hub_Console' ) && class_exists( 'Magen_Hub' ) && Magen_Hub::can() ) {
			$t[] = array( Magen_Hub_Console::url(), 'analytics', 'MAGEN Hub', 'Casos pagados, análisis e informes.', true );
		}
		if ( class_exists( 'Magen_Portal' ) && method_exists( 'Magen_Portal', 'portal_url' ) ) {
			$t[] = array( Magen_Portal::portal_url(), 'groups', 'Portal de clientes', 'Lo que ven los clientes al entrar.', false );
		}
		if ( current_user_can( 'edit_pages' ) ) {
			$t[] = array( admin_url( 'edit.php?post_type=page' ), 'admin-page', 'Páginas del sitio', 'Editar el contenido de la web.', false );
		}
		if ( class_exists( 'Magen_Mail' ) && current_user_can( 'manage_options' ) ) {
			$t[] = array( admin_url( 'admin.php?page=magen-mail' ), 'email-alt', 'MAGEN Mail', 'Remitente, DKIM y registro de envíos.', false );
		}
		if ( class_exists( 'Magen_Security' ) && current_user_can( 'manage_options' ) ) {
			$t[] = array( admin_url( 'options-general.php?page=magen-security' ), 'shield', 'Seguridad', 'Doble factor, bloqueos y alertas.', false );
		}
		if ( current_user_can( 'list_users' ) ) {
			$t[] = array( admin_url( 'users.php' ), 'admin-users', 'Usuarios y roles', 'Cuentas del equipo.', false );
		}
		$t[] = array( home_url( '/' ), 'admin-site-alt3', 'Ver el sitio', wp_parse_url( home_url(), PHP_URL_HOST ), false );
		if ( wp_parse_url( home_url(), PHP_URL_HOST ) !== wp_parse_url( self::site_url(), PHP_URL_HOST ) ) {
			$t[] = array( self::site_url(), 'admin-site', 'Web de Magen Fold', self::site_label(), false );
		}
		return apply_filters( 'magen_brand_home_tiles', $t );
	}

	/** wp-admin's dashboard is replaced by a Magen home. */
	public static function home_screen() {
		if ( is_network_admin() || is_user_admin() ) {
			return;
		}
		$GLOBALS['title']       = 'Inicio';
		$GLOBALS['parent_file'] = 'index.php';
		require_once ABSPATH . 'wp-admin/admin-header.php';
		$u     = wp_get_current_user();
		$tiles = '';
		foreach ( self::home_tiles() as $x ) {
			$tiles .= '<a class="mgh-tile' . ( $x[4] ? ' is-main' : '' ) . '" href="' . esc_url( $x[0] ) . '"><span class="dashicons dashicons-' . esc_attr( $x[1] ) . '"></span><b>' . esc_html( $x[2] ) . '</b><small>' . esc_html( $x[3] ) . '</small></a>';
		}
		$h = (int) current_time( 'G' );
		$hello = $h < 12 ? 'Buenos días' : ( $h < 19 ? 'Buenas tardes' : 'Buenas noches' );
		$days  = array( 'domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado' );
		$mons  = array( '', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );
		$today = $days[ (int) current_time( 'w' ) ] . ' ' . (int) current_time( 'j' ) . ' de ' . $mons[ (int) current_time( 'n' ) ];
		?>
<style>
#wpbody-content .mgh{max-width:1180px;margin:22px 20px 40px 0;font-family:inherit}
.mgh-hero{position:relative;overflow:hidden;border-radius:18px;padding:34px 36px;color:#fff;background:#0f2742;background-image:radial-gradient(circle at 85% 20%,rgba(60,162,151,.45),transparent 45%),radial-gradient(circle at 10% 110%,rgba(42,102,152,.7),transparent 55%),linear-gradient(120deg,#0f2742,#163a5f);display:flex;align-items:center;gap:26px}
.mgh-hero img{width:86px;height:auto;flex:none;filter:drop-shadow(0 6px 18px rgba(0,0,0,.25))}
.mgh-hero h1{color:#fff;font-size:30px;line-height:1.2;margin:0 0 6px;padding:0;font-weight:600}
.mgh-hero p{margin:0;color:#cfe0ee;font-size:15px}
.mgh-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:16px;margin-top:22px}
.mgh-tile{display:flex;flex-direction:column;gap:6px;padding:20px 20px 18px;border-radius:14px;background:#fff;border:1px solid #e3eaf2;text-decoration:none;color:#1c2533;box-shadow:0 1px 2px rgba(15,39,66,.05);transition:transform .15s,box-shadow .15s,border-color .15s}
.mgh-tile:hover,.mgh-tile:focus{transform:translateY(-2px);box-shadow:0 10px 24px rgba(15,39,66,.1);border-color:#3CA297;color:#1c2533}
.mgh-tile .dashicons{width:40px;height:40px;font-size:22px;line-height:40px;text-align:center;border-radius:11px;background:#eaf2f9;color:#2A6698;margin-bottom:6px}
.mgh-tile.is-main .dashicons{background:linear-gradient(135deg,#2A6698,#3CA297);color:#fff}
.mgh-tile b{font-size:15px}.mgh-tile small{color:#5b6575;font-size:13px;line-height:1.45}
@media (max-width:600px){.mgh-hero{flex-direction:column;align-items:flex-start;padding:26px}.mgh-hero h1{font-size:24px}#wpbody-content .mgh{margin-right:10px}}
</style>
<div class="wrap mgh">
	<div class="mgh-hero"><img src="<?php echo esc_url( self::asset( 'magen-fold-mark.webp' ) ); ?>" alt="Magen Fold"><div><h1><?php echo esc_html( $hello . ', ' . $u->display_name ); ?></h1><p><?php echo esc_html( get_bloginfo( 'name' ) . ' · ' . $today ); ?></p></div></div>
	<div class="mgh-grid"><?php echo $tiles; // phpcs:ignore ?></div>
</div>
		<?php
		require_once ABSPATH . 'wp-admin/admin-footer.php';
		exit;
	}

	public static function admin_bar( $bar ) {
		$bar->remove_node( 'wp-logo' );
	}

	public static function footer_text() {
		return '<span>' . esc_html( self::NAME ) . '</span>';
	}

	/* ------------------------------------------------------------------- email */

	const MAIL_OPT = 'magen_mail';

	public static function mail_settings() {
		$m = get_option( self::MAIL_OPT, array() );
		return wp_parse_args( is_array( $m ) ? $m : array(), array(
			'from_name' => self::NAME,
			'from'      => 'info@magenfold.com', // Corporate mailbox (muo, 12-dic); can be changed in Ajustes → Correo MAGEN.
			'smtp'      => 0,
			'host'      => '',
			'port'      => 465,
			'secure'    => 'ssl',
			'user'      => '',
			'pass'      => '', // Encrypted (Magen_Security::seal).
		) );
	}

	/** [name, address] used by every email of the site. Order: Correo MAGEN → portal settings → no-reply@domain. */
	public static function sender() {
		if ( class_exists( 'Magen_Mail' ) ) {
			return Magen_Mail::sender();
		}
		$m    = self::mail_settings();
		$name = trim( (string) $m['from_name'] );
		$from = (string) $m['from'];
		$fb   = (array) apply_filters( 'magen_mail_sender_fallback', array( '', '' ) );
		if ( '' === $name ) {
			$name = trim( (string) ( $fb[0] ?? '' ) );
		}
		if ( ! is_email( $from ) ) {
			$from = (string) ( $fb[1] ?? '' );
		}
		if ( '' === $name || 'WordPress' === $name ) {
			$name = self::NAME;
		}
		if ( ! is_email( $from ) ) {
			$from = ( $m['smtp'] && is_email( $m['user'] ) ) ? $m['user'] : 'no-reply@' . preg_replace( '/^www\\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		}
		return array( $name, $from );
	}

	public static function mail_name( $name ) {
		return ( '' !== trim( (string) $name ) && 'WordPress' !== $name ) ? $name : self::sender()[0];
	}

	/** WordPress's default sender (wordpress@…) becomes the MAGEN sender. */
	public static function mail_from( $from ) {
		return ( '' !== (string) $from && 0 !== stripos( (string) $from, 'wordpress@' ) ) ? $from : self::sender()[1];
	}

	/** Replaces the word WordPress (not inside addresses or links) with the brand. */
	private static function debrand( $text ) {
		return preg_replace( '/(?<![\\w.\\/@-])WordPress(?![\\w.\\/-])/', self::NAME, (string) $text );
	}

	/** Subject and Reply-To for every email. */
	public static function mail_args( $args ) {
		$args['subject'] = self::debrand( $args['subject'] );
		$headers         = is_array( $args['headers'] ) ? $args['headers'] : array_filter( explode( "\n", str_replace( "\r\n", "\n", (string) $args['headers'] ) ) );
		$has_reply       = false;
		foreach ( $headers as $h ) {
			if ( 0 === stripos( trim( $h ), 'reply-to:' ) ) {
				$has_reply = true;
			}
		}
		if ( ! $has_reply ) {
			$headers[] = 'Reply-To: ' . self::sender()[0] . ' <' . self::sender()[1] . '>';
		}
		$args['headers'] = $headers;
		return $args;
	}

	/**
	 * The branded HTML layout (tables and inline styles, for Gmail, Outlook and phones). $inner is HTML.
	 * The data-magen-mail mark tells finish_mail() not to wrap it twice.
	 */
	public static function email_html( $inner, $note = '' ) {
		if ( class_exists( 'Magen_Mail' ) ) {
			return Magen_Mail::email_html( $inner, $note );
		}
		$home = self::site_url(); // Logo and name lead to the public website, also from the hidden hub.
		$host = self::site_label();
		$foot = class_exists( 'Magen_Portal_I18n' ) ? Magen_Portal_I18n::t( 'Este correo es automático. Por privacidad no incluye resultados ni archivos.' ) : 'Este correo es automático. Por privacidad no incluye resultados ni archivos.';
		$inner = str_replace( 'background:#0b3a75;color:#fff;padding:10px 18px;border-radius:8px;', 'background:#2A6698;background-image:linear-gradient(90deg,#2A6698,#3CA297);color:#ffffff;padding:13px 26px;border-radius:10px;font-weight:bold;', $inner );
		return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0;background:#eef3f8" data-magen-mail="1">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef3f8;padding:28px 12px"><tr><td align="center">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;background:#ffffff;border-radius:16px;overflow:hidden">'
			. '<tr><td style="height:5px;background:#2A6698;background-image:linear-gradient(90deg,#2A6698,#3CA297);font-size:0;line-height:0">&nbsp;</td></tr>'
			. '<tr><td align="center" style="padding:26px 24px 6px"><a href="' . esc_url( $home ) . '"><img src="' . esc_url( self::asset( 'magen-fold-logo-email.png' ) ) . '" width="110" alt="Magen Fold" style="display:block;border:0;width:110px;height:auto"></a></td></tr>'
			. '<tr><td style="padding:12px 34px 26px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1c2533">' . $inner
			. ( $note ? '<p style="color:#5b6575;font-size:13px">' . esc_html( $note ) . '</p>' : '' ) . '</td></tr>'
			. '<tr><td style="padding:16px 34px 22px;background:#f6f9fc;border-top:1px solid #e3eaf2;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.5;color:#8a93a3;text-align:center">'
			. esc_html( $foot ) . '<br><a href="' . esc_url( $home ) . '" style="color:#2A6698;text-decoration:none;font-weight:bold">' . esc_html( self::NAME ) . '</a> · ' . esc_html( $host ) . ' · <a href="mailto:' . esc_attr( self::sender()[1] ) . '" style="color:#8a93a3">' . esc_html( self::sender()[1] ) . '</a>'
			. '</td></tr></table></td></tr></table></body></html>';
	}

	/** Plain text (WordPress's own emails) → paragraphs with clickable links. */
	private static function text_to_html( $text ) {
		$text  = str_replace( "\r\n", "\n", trim( self::debrand( $text ) ) );
		$paras = preg_split( '/\n{2,}/', $text );
		$out   = '';
		foreach ( $paras as $p ) {
			$p = esc_html( $p );
			$p = preg_replace( '#&lt;(https?://[^\s&]+)&gt;#', '$1', $p );
			$p = preg_replace_callback( '#https?://[^\s<]+#', function ( $m ) {
				$url = html_entity_decode( $m[0] );
				return '<a href="' . esc_url( $url ) . '" style="color:#2A6698;word-break:break-all">' . esc_html( $url ) . '</a>';
			}, $p );
			$out .= '<p style="margin:0 0 14px">' . nl2br( $p ) . '</p>';
		}
		return $out;
	}

	/**
	 * Last touch on every email: branded HTML (with a text version), envelope sender = From (SPF alignment,
	 * no "via server" in Gmail), Message-ID on the brand's domain, no X-Mailer.
	 */
	public static function finish_mail( $m ) {
		list( , $from ) = self::sender();
		$addr = is_email( $m->From ) ? $m->From : $from;
		$m->Sender   = $addr;
		$m->XMailer  = ' ';
		$m->Hostname = substr( strrchr( $addr, '@' ), 1 );
		$m->FromName = self::debrand( $m->FromName );
		$body = (string) $m->Body;
		if ( false !== strpos( $body, 'data-magen-mail' ) ) {
			if ( '' === trim( (string) $m->AltBody ) ) {
				$m->AltBody = self::html_to_text( $body );
			}
			return;
		}
		$is_html = 'text/html' === $m->ContentType || preg_match( '/<(p|div|table|br|a|strong|html)\b/i', $body );
		if ( $is_html ) {
			$inner = preg_replace( '#^.*?<body[^>]*>|</body>.*$#is', '', $body );
			$html  = self::email_html( self::debrand( $inner ) );
		} else {
			$html = self::email_html( self::text_to_html( $body ) );
		}
		$m->isHTML( true );
		$m->Body    = $html;
		$m->AltBody = $is_html ? self::html_to_text( $html ) : self::debrand( $body );
	}

	private static function html_to_text( $html ) {
		$html = preg_replace( '#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', '$2 ($1)', $html );
		$html = preg_replace( '#<(br|/p|/tr|/h[1-6])[^>]*>#i', "\n", $html );
		return trim( preg_replace( "/\n{3,}/", "\n\n", html_entity_decode( wp_strip_all_tags( $html ) ) ) );
	}

	/** Sends through the corporate mailbox when SMTP is on (better delivery than the server's mail()). */
	public static function smtp( $phpmailer ) {
		$m = self::mail_settings();
		if ( ! $m['smtp'] || '' === $m['host'] ) {
			return;
		}
		$phpmailer->isSMTP();
		$phpmailer->Host       = $m['host'];
		$phpmailer->Port       = (int) $m['port'];
		$phpmailer->SMTPSecure = in_array( $m['secure'], array( 'ssl', 'tls' ), true ) ? $m['secure'] : '';
		$phpmailer->SMTPAutoTLS = 'none' !== $m['secure'];
		$phpmailer->SMTPAuth   = '' !== $m['user'];
		$phpmailer->Username   = $m['user'];
		$phpmailer->Password   = class_exists( 'Magen_Security' ) ? Magen_Security::open( $m['pass'] ) : $m['pass'];
		$phpmailer->Timeout    = 15;
		// Many SMTP servers reject a From that is not the signed-in mailbox (or one of its aliases).
		if ( is_email( $m['user'] ) && ! is_email( $m['from'] ) ) {
			$phpmailer->Sender = $m['user'];
		}
	}

	public static function mail_menu() {
		add_options_page( 'Correo MAGEN', 'Correo MAGEN', 'manage_options', 'magen-mail', array( __CLASS__, 'mail_page' ) );
	}

	public static function mail_page() {
		$m = self::mail_settings();
		list( $name, $from ) = self::sender();
		echo '<div class="wrap"><h1>Correo MAGEN</h1><p>Remitente de todos los correos del sitio (confirmación de registro, avisos, contraseñas y alertas).</p>';
		if ( isset( $_GET['ok'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['ok'] ) ) ) . '</p></div>'; // phpcs:ignore
		}
		if ( isset( $_GET['err'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-error"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['err'] ) ) ) . '</p></div>'; // phpcs:ignore
		}
		echo '<p>Ahora los correos salen como: <strong>' . esc_html( $name . ' <' . $from . '>' ) . '</strong></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="magen_mail_save">';
		wp_nonce_field( 'magen_mail_save' );
		echo '<h2>Remitente</h2><table class="form-table">';
		echo '<tr><th><label for="mm-name">Nombre</label></th><td><input class="regular-text" id="mm-name" name="from_name" value="' . esc_attr( $m['from_name'] ) . '" placeholder="Magen Fold"></td></tr>';
		echo '<tr><th><label for="mm-from">Correo</label></th><td><input class="regular-text" type="email" id="mm-from" name="from" value="' . esc_attr( $m['from'] ) . '" placeholder="info@magenfold.com"><p class="description">Tu correo corporativo (por defecto info@magenfold.com). Con SMTP, usa el mismo buzón o un alias suyo.</p></td></tr>';
		echo '</table><h2>Enviar por SMTP (recomendado)</h2><p>Los correos salen desde tu buzón corporativo en vez del servidor web, y casi nunca caen en spam. Los datos están en el panel de correo de tu hosting (o de Google Workspace / Microsoft 365 / Zoho).</p><table class="form-table">';
		echo '<tr><th>SMTP</th><td><label><input type="checkbox" name="smtp" value="1"' . checked( 1, (int) $m['smtp'], false ) . '> Enviar todos los correos por SMTP</label></td></tr>';
		echo '<tr><th><label for="mm-host">Servidor</label></th><td><input class="regular-text" id="mm-host" name="host" value="' . esc_attr( $m['host'] ) . '" placeholder="mail.magenfold.com · smtp.gmail.com · smtp.office365.com"></td></tr>';
		echo '<tr><th><label for="mm-port">Puerto y cifrado</label></th><td><input class="small-text" type="number" id="mm-port" name="port" value="' . (int) $m['port'] . '"> <select name="secure">';
		foreach ( array( 'ssl' => 'SSL (puerto 465)', 'tls' => 'TLS / STARTTLS (puerto 587)', 'none' => 'Ninguno (no recomendado)' ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $m['secure'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th><label for="mm-user">Usuario</label></th><td><input class="regular-text" id="mm-user" name="user" value="' . esc_attr( $m['user'] ) . '" autocomplete="off" placeholder="info@magenfold.com"></td></tr>';
		echo '<tr><th><label for="mm-pass">Contraseña</label></th><td><input class="regular-text" type="password" id="mm-pass" name="pass" value="" autocomplete="new-password" placeholder="' . ( $m['pass'] ? '•••••••• (guardada; escribe otra para cambiarla)' : '' ) . '"><p class="description">Se guarda cifrada en la base de datos y no se vuelve a mostrar. En Gmail o Microsoft 365 usa una «contraseña de aplicación».</p></td></tr>';
		echo '</table><h2>Probar</h2><table class="form-table"><tr><th><label for="mm-test">Enviar una prueba a</label></th><td><input class="regular-text" type="email" id="mm-test" name="test_to" value="' . esc_attr( wp_get_current_user()->user_email ) . '"> <label><input type="checkbox" name="send_test" value="1" checked> al guardar</label></td></tr></table>';
		submit_button( 'Guardar' );
		echo '</form></div>';
	}

	public static function mail_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Sin permiso', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'magen_mail_save' );
		$old = self::mail_settings();
		$new = array(
			'from_name' => sanitize_text_field( wp_unslash( $_POST['from_name'] ?? '' ) ), // phpcs:ignore
			'from'      => sanitize_email( wp_unslash( $_POST['from'] ?? '' ) ), // phpcs:ignore
			'smtp'      => empty( $_POST['smtp'] ) ? 0 : 1, // phpcs:ignore
			'host'      => preg_replace( '/[^A-Za-z0-9.\-]/', '', wp_unslash( $_POST['host'] ?? '' ) ), // phpcs:ignore
			'port'      => min( 65535, max( 1, absint( $_POST['port'] ?? 465 ) ) ), // phpcs:ignore
			'secure'    => in_array( $_POST['secure'] ?? '', array( 'ssl', 'tls', 'none' ), true ) ? $_POST['secure'] : 'ssl', // phpcs:ignore
			'user'      => sanitize_text_field( wp_unslash( $_POST['user'] ?? '' ) ), // phpcs:ignore
			'pass'      => $old['pass'],
		);
		$pass = isset( $_POST['pass'] ) ? (string) wp_unslash( $_POST['pass'] ) : ''; // phpcs:ignore
		if ( '' !== $pass ) {
			$new['pass'] = class_exists( 'Magen_Security' ) ? Magen_Security::seal( $pass ) : $pass;
		}
		update_option( self::MAIL_OPT, $new, false );
		$args = array( 'page' => 'magen-mail', 'ok' => 'Ajustes guardados.' );
		$to   = sanitize_email( wp_unslash( $_POST['test_to'] ?? '' ) ); // phpcs:ignore
		if ( ! empty( $_POST['send_test'] ) && is_email( $to ) ) { // phpcs:ignore
			$err = '';
			$cb  = function ( $e ) use ( &$err ) { $err = $e->get_error_message(); };
			add_action( 'wp_mail_failed', $cb );
			$ok = wp_mail( $to, 'Prueba de correo · ' . self::NAME, self::email_html( '<p>Hola,</p><p>Este es un correo de prueba de <strong>' . esc_html( self::NAME ) . '</strong>. Si lo recibiste, el remitente <strong>' . esc_html( self::sender()[1] ) . '</strong> está bien configurado.</p>' ), array( 'Content-Type: text/html; charset=UTF-8', 'From: ' . self::sender()[0] . ' <' . self::sender()[1] . '>' ) );
			remove_action( 'wp_mail_failed', $cb );
			if ( $ok ) {
				$args['ok'] = 'Ajustes guardados. Enviamos un correo de prueba a ' . $to . ': revisa la bandeja de entrada (y spam).';
			} else {
				unset( $args['ok'] );
				$args['err'] = 'Ajustes guardados, pero la prueba falló: ' . ( $err ? rtrim( $err, '. ' ) : 'el servidor no aceptó el correo' ) . '. Revisa servidor, puerto, cifrado, usuario y contraseña.';
			}
		}
		wp_safe_redirect( add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	/** Operational hub: a visitor without a session sees only the Magen sign-in, never the WordPress theme. */
	public static function hidden_front() {
		if ( is_user_logged_in() || is_robots() || is_favicon() ) {
			return;
		}
		wp_safe_redirect( wp_login_url() );
		exit;
	}

	public static function login_footer() {
		echo '<p class="magen-login-foot"><a href="' . esc_url( self::site_url() ) . '">' . esc_html( self::site_label() ) . '</a> · ' . esc_html( self::NAME ) . ' · ' . esc_html( wp_date( 'Y' ) ) . '</p>';
	}

	public static function login_css() {
		$logo = esc_url( self::asset( 'magen-fold-logo.webp' ) );
		$css  = <<<CSS
html,body.login{background-color:#06182f}
body.login{min-height:100vh;background-color:#06182f;background-image:radial-gradient(1100px 600px at 12% -10%,rgba(42,102,152,.55),transparent 60%),radial-gradient(900px 600px at 110% 110%,rgba(60,162,151,.35),transparent 60%);background-attachment:fixed;font-family:"Manrope","Inter",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#0b2545;position:relative}
body.login::before{content:"";position:fixed;inset:0;pointer-events:none;background-image:linear-gradient(rgba(255,255,255,.045) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.045) 1px,transparent 1px);background-size:44px 44px;mask-image:radial-gradient(circle at 50% 40%,#000 30%,transparent 75%)}
#login{width:390px;max-width:calc(100% - 32px);padding:6vh 0 24px;position:relative}
body.login h1 a{background:url("{$logo}") center/contain no-repeat;width:150px;height:172px;margin:0 auto 22px;filter:drop-shadow(0 10px 28px rgba(0,0,0,.35)) brightness(1.08)}
.login form,.login #loginform{background:#fff;border:0;border-radius:20px;box-shadow:0 30px 70px -20px rgba(0,0,0,.55),0 0 0 1px rgba(255,255,255,.06);padding:30px 28px 26px;margin-top:0}
.login form p,.login label{color:#0b2545;font-weight:600;font-size:14px}
.login form .input,.login input[type=text],.login input[type=password],.login input[type=email]{border:1.5px solid #dbe3ee;border-radius:12px;padding:10px 14px;font-size:17px;box-shadow:none;background:#fff;min-height:46px}
.login form .input:focus,.login input[type=text]:focus,.login input[type=password]:focus{border-color:#2A6698;box-shadow:0 0 0 4px rgba(42,102,152,.15);outline:0}
.login .button.wp-hide-pw{color:#2A6698;height:46px}
.login .button.wp-hide-pw:focus{border-color:#2A6698;box-shadow:0 0 0 2px rgba(42,102,152,.4)}
.login .forgetmenot{margin:8px 0 14px;float:none}
.login input[type=checkbox]:checked::before{filter:hue-rotate(10deg)}
.login .submit,.login p.submit{float:none;clear:both;margin:0}
body.login .button.button-primary,body.login .button-primary,body.login #wp-submit{float:none;width:100%;min-height:48px;border:0;border-radius:12px;background:linear-gradient(90deg,#2A6698,#3CA297);background-size:200% 100%;box-shadow:0 12px 26px -10px rgba(42,102,152,.7);font-size:16px;font-weight:700;letter-spacing:.01em;text-shadow:none;transition:background-position .4s,transform .15s}
body.login .button.button-primary:hover,body.login #wp-submit:hover{background-position:100% 0;background-color:transparent}
body.login .button.button-primary:focus{box-shadow:0 0 0 3px #fff,0 0 0 5px #3CA297}
.login .message,.login .notice,.login #login_error,.login .success{border:0;border-left:4px solid #2A6698;border-radius:14px;background:rgba(255,255,255,.96);box-shadow:0 12px 30px -16px rgba(0,0,0,.5);color:#0b2545;padding:12px 16px}
.login #login_error,.login .notice-error{border-left-color:#d63638}
.login .success,.login .notice-success{border-left-color:#3CA297}
.login #nav,.login #backtoblog{text-align:center;padding:0;margin:14px 0 0}
.login #nav a,.login #backtoblog a,.login .privacy-policy-page-link a{color:rgba(255,255,255,.78);text-decoration:none}
.login #nav a:hover,.login #backtoblog a:hover{color:#7fe0d4}
.login .privacy-policy-page-link{margin:18px 0 0}
.magen-login-foot{text-align:center;color:rgba(255,255,255,.45);font-size:12px;letter-spacing:.08em;text-transform:uppercase;margin:26px 0 0}.magen-login-foot a{color:#7fe0d4;text-decoration:none;text-transform:none;letter-spacing:.02em;font-weight:600}.magen-login-foot a:hover{text-decoration:underline}
#language-switcher,.language-switcher{display:none}
.login .magen-codes{border:1px dashed #b7c6d8}
#magen-qr svg{border-radius:12px;box-shadow:0 0 0 8px #f3f6fa}
@media (max-width:480px){#login{padding-top:3vh}body.login h1 a{width:118px;height:135px}.login form{padding:24px 18px}}
CSS;
		echo '<style id="magen-brand-login">' . $css . '</style>'; // phpcs:ignore
	}
}

endif;
