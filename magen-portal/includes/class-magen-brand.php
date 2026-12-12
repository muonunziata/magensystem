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
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard' ), 99 );
		remove_action( 'welcome_panel', 'wp_welcome_panel' );

		// Emails: never "WordPress <wordpress@…>".
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'mail_name' ), 99 );
		add_filter( 'wp_mail_from', array( __CLASS__, 'mail_from' ), 99 );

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
			return;
		}
		echo '<link rel="icon" href="' . esc_url( self::asset( 'magen-icon-32.png' ) ) . '" sizes="32x32">' . "\n";
		echo '<link rel="icon" href="' . esc_url( self::asset( 'magen-icon-192.png' ) ) . '" sizes="192x192">' . "\n";
		echo '<link rel="apple-touch-icon" href="' . esc_url( self::asset( 'magen-icon-180.png' ) ) . '">' . "\n";
	}

	public static function admin_bar( $bar ) {
		$bar->remove_node( 'wp-logo' );
	}

	public static function footer_text() {
		return '<span>' . esc_html( self::NAME ) . '</span>';
	}

	public static function dashboard() {
		remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );
		remove_meta_box( 'dashboard_site_health', 'dashboard', 'normal' );
	}

	public static function mail_name( $name ) {
		if ( '' !== trim( (string) $name ) && 'WordPress' !== $name ) {
			return $name;
		}
		return class_exists( 'Magen_Portal_Mail' ) ? Magen_Portal_Mail::sender()[0] : self::NAME;
	}

	/** WordPress's default sender (wordpress@…) becomes the portal's sender or no-reply@ the site's own domain. */
	public static function mail_from( $from ) {
		if ( '' !== (string) $from && 0 !== stripos( (string) $from, 'wordpress@' ) ) {
			return $from;
		}
		if ( class_exists( 'Magen_Portal_Mail' ) ) {
			return Magen_Portal_Mail::sender()[1];
		}
		return 'no-reply@' . preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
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
		echo '<p class="magen-login-foot">' . esc_html( self::NAME ) . ' · ' . esc_html( wp_date( 'Y' ) ) . '</p>';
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
.magen-login-foot{text-align:center;color:rgba(255,255,255,.45);font-size:12px;letter-spacing:.08em;text-transform:uppercase;margin:26px 0 0}
#language-switcher,.language-switcher{display:none}
.login .magen-codes{border:1px dashed #b7c6d8}
#magen-qr svg{border-radius:12px;box-shadow:0 0 0 8px #f3f6fa}
@media (max-width:480px){#login{padding-top:3vh}body.login h1 a{width:118px;height:135px}.login form{padding:24px 18px}}
CSS;
		echo '<style id="magen-brand-login">' . $css . '</style>'; // phpcs:ignore
	}
}

endif;
