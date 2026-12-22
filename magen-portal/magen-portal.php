<?php
/**
 * Plugin Name: MAGEN Portal
 * Description: Portal de clientes de MAGEN: registro, perfil con «Mis solicitudes», carga privada del informe de laboratorio y conciliación de pagos. Se conecta con MAGEN Hub por una API firmada.
 * Version: 1.8.1
 * Author: MAGEN
 * License: GPL-2.0-or-later
 * Text Domain: magen-portal
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MAGEN_PORTAL_VERSION', '1.8.1' );
define( 'MAGEN_PORTAL_FILE', __FILE__ );
define( 'MAGEN_PORTAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAGEN_PORTAL_URL', plugin_dir_url( __FILE__ ) );

require_once MAGEN_PORTAL_DIR . 'includes/class-mp-i18n.php';
require_once MAGEN_PORTAL_DIR . 'includes/class-magen-security.php';
require_once MAGEN_PORTAL_DIR . 'includes/class-magen-brand.php';
require_once MAGEN_PORTAL_DIR . 'includes/class-mp-crypto.php';
require_once MAGEN_PORTAL_DIR . 'includes/class-mp-signer.php';
require_once MAGEN_PORTAL_DIR . 'includes/class-mp-db.php';
require_once MAGEN_PORTAL_DIR . 'includes/class-mp-storage.php';
require_once MAGEN_PORTAL_DIR . 'includes/class-mp-mail.php';
require_once MAGEN_PORTAL_DIR . 'includes/class-mp-api.php';
require_once MAGEN_PORTAL_DIR . 'includes/class-mp-front.php';
require_once MAGEN_PORTAL_DIR . 'includes/class-mp-admin.php';
require_once MAGEN_PORTAL_DIR . 'includes/class-mp-legal.php';
require_once MAGEN_PORTAL_DIR . 'includes/class-mp-accounts.php';

register_activation_hook( __FILE__, array( 'Magen_Portal', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Magen_Portal', 'deactivate' ) );

/**
 * Bootstrap, settings and shared helpers.
 */
class Magen_Portal {

	const ROLE = 'magen_cliente';

	public static function init() {
		Magen_Portal_DB::maybe_upgrade();
		Magen_Portal_API::init();
		Magen_Portal_Front::init();
		Magen_Portal_Admin::init();
		Magen_Portal_Legal::init();
		Magen_Portal_Storage::init();
		Magen_Portal_Accounts::init();
		Magen_Security::init( array(
			'staff_caps'    => array( 'manage_options', 'magen_adm_access', 'edit_posts' ),
			'log'           => function ( $action, $detail ) { Magen_Portal_DB::audit( $action, 0, $detail ); },
			'url'           => MAGEN_PORTAL_URL,
			'name'          => 'Magen Fold',
			'idle_redirect' => function () { return Magen_Portal::portal_url( array( 'mp_msg' => 'inactividad' ) ); },
		) );
		Magen_Brand::init( MAGEN_PORTAL_URL );
		add_filter( 'magen_mail_sender_fallback', array( 'Magen_Portal_Mail', 'portal_sender' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		add_action( 'magen_portal_cleanup', array( 'Magen_Portal_Storage', 'auto_delete' ) );
	}

	public static function activate() {
		Magen_Portal_DB::install();
		if ( ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, 'Cliente MAGEN', array( 'read' => true ) );
		}
		$s = self::settings();
		if ( empty( $s['private_dir'] ) ) {
			$s['private_dir'] = Magen_Portal_Storage::default_private_dir();
		}
		if ( empty( $s['shared_secret'] ) ) {
			$s['shared_secret'] = '';
		}
		update_option( 'magen_portal_settings', $s );
		Magen_Portal_Storage::prepare_dir( $s['private_dir'] );
		if ( ! get_option( 'magen_portal_page_id' ) ) {
			$id = wp_insert_post( array(
				'post_title'   => 'Portal de clientes',
				'post_name'    => 'portal-clientes',
				'post_content' => '[magen_portal]',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			) );
			if ( $id && ! is_wp_error( $id ) ) {
				update_option( 'magen_portal_page_id', (int) $id );
			}
		}
		if ( ! get_option( 'magen_portal_legal_page_id' ) ) {
			$id = wp_insert_post( array(
				'post_title'   => 'Documentos legales',
				'post_name'    => 'documentos-legales',
				'post_content' => '[magen_legal]',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			) );
			if ( $id && ! is_wp_error( $id ) ) {
				update_option( 'magen_portal_legal_page_id', (int) $id );
			}
		}
		self::cron_schedules_static_register();
	}

	public static function legal_url( $doc = '' ) {
		$id = self::lang_page( 'magen_portal_legal_page_id', 'magen_legal' );
		return $id ? get_permalink( $id ) . ( $doc ? '#' . $doc : '' ) : '';
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'magen_portal_outbox' );
		wp_clear_scheduled_hook( 'magen_portal_cleanup' );
		wp_clear_scheduled_hook( 'magen_portal_config_refresh' );
	}

	public static function cron_schedules( $s ) {
		$s['magen_5min'] = array( 'interval' => 300, 'display' => 'Cada 5 minutos (MAGEN)' );
		return $s;
	}

	public static function cron_schedules_static_register() {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		if ( ! wp_next_scheduled( 'magen_portal_outbox' ) ) {
			wp_schedule_event( time() + 60, 'magen_5min', 'magen_portal_outbox' );
		}
		if ( ! wp_next_scheduled( 'magen_portal_cleanup' ) ) {
			wp_schedule_event( time() + 3600, 'daily', 'magen_portal_cleanup' );
		}
		if ( ! wp_next_scheduled( 'magen_portal_config_refresh' ) ) {
			wp_schedule_event( time() + 120, 'hourly', 'magen_portal_config_refresh' );
		}
	}

	public static function defaults() {
		return array(
			'hub_url'            => '',
			'shared_secret'      => '',
			'allowed_ips'        => '',
			'private_dir'        => '',
			'link_minutes'       => 15,
			'max_mb'             => 200,
			'delete_after_pull'  => 1,
			'delete_days'        => 30,
			'mail_from_name'     => get_bloginfo( 'name' ),
			'mail_from'          => '',
			'support_text'       => '',
			'header_link'        => 1,
			'structure_credit'   => 'AlphaFold DB (EMBL-EBI / Google DeepMind)',
		);
	}

	public static function settings() {
		$s = get_option( 'magen_portal_settings', array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
	}

	public static function setting( $key ) {
		$s = self::settings();
		return isset( $s[ $key ] ) ? $s[ $key ] : null;
	}

	/**
	 * Page that holds a shortcode. If the stored page was trashed or replaced (e.g. by a page designed with
	 * Elementor/Wakoo that uses the Shortcode widget), the newest published page with the shortcode is used.
	 */
	public static function page_id( $option, $tag ) {
		$id = (int) get_option( $option );
		if ( $id && 'publish' === get_post_status( $id ) && self::page_has( $id, $tag ) ) {
			return $id;
		}
		global $wpdb;
		$like  = '%' . $wpdb->esc_like( '[' . $tag ) . '%';
		$found = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_data'
			WHERE p.post_type = 'page' AND p.post_status = 'publish' AND ( p.post_content LIKE %s OR m.meta_value LIKE %s ) ORDER BY p.ID DESC LIMIT 1",
			$like,
			$like
		) );
		if ( $found && $found !== $id ) {
			update_option( $option, $found );
		}
		return $found ? $found : $id;
	}

	private static function page_has( $id, $tag ) {
		$src = (string) get_post_field( 'post_content', $id ) . ' ' . (string) get_post_meta( $id, '_elementor_data', true );
		return false !== strpos( $src, '[' . $tag );
	}

	/**
	 * Page with a shortcode in the current language (pages of a Wakoo multilingual site carry `_wakoo_lang`).
	 * Falls back to the main page.
	 */
	public static function lang_page( $option, $tag, $lang = null ) {
		$main = self::page_id( $option, $tag );
		$lang = $lang ? $lang : Magen_Portal_I18n::lang();
		static $cache = array();
		$ck = $tag . '|' . $lang;
		if ( isset( $cache[ $ck ] ) ) {
			return $cache[ $ck ];
		}
		if ( $main && Magen_Portal_I18n::valid( get_post_meta( $main, '_wakoo_lang', true ) ) === $lang ) {
			return $cache[ $ck ] = $main;
		}
		global $wpdb;
		$like = '%' . $wpdb->esc_like( '[' . $tag ) . '%';
		$ids  = $wpdb->get_col( $wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} l ON l.post_id = p.ID AND l.meta_key = '_wakoo_lang' AND l.meta_value = %s
			LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_data'
			WHERE p.post_type = 'page' AND p.post_status = 'publish' AND ( p.post_content LIKE %s OR m.meta_value LIKE %s ) ORDER BY p.ID DESC LIMIT 1",
			$lang,
			$like,
			$like
		) );
		return $cache[ $ck ] = $ids ? (int) $ids[0] : $main;
	}

	public static function portal_url( $args = array() ) {
		$id  = self::lang_page( 'magen_portal_page_id', 'magen_portal' );
		$url = $id ? get_permalink( $id ) : home_url( '/' );
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	/** Request status keys shared with MAGEN Hub. */
	/** True when MAGEN Admin (same site) reviews payments: requests go to the hub only once paid. */
	public static function admin_mode() {
		return (bool) apply_filters( 'magen_portal_admin_mode', false );
	}

	public static function statuses() {
		return array(
			'pago_verificacion' => 'Pago en verificación',
			'pago_rechazado'    => 'Pago no verificado',
			'en_analisis'       => 'En análisis',
			'listo'             => 'Listo',
			'cancelado'         => 'Cancelado',
		);
	}

	public static function status_label( $k ) {
		$s = self::statuses();
		return isset( $s[ $k ] ) ? $s[ $k ] : $k;
	}

	public static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	public static function is_client_only( $user = null ) {
		$user = $user ? $user : wp_get_current_user();
		if ( ! $user || ! $user->exists() ) {
			return false;
		}
		$roles = (array) $user->roles;
		return in_array( self::ROLE, $roles, true ) && ! user_can( $user, 'edit_posts' );
	}

	/** Remote config (payment methods and study types) published by MAGEN Hub. */
	public static function remote_config() {
		$c = get_option( 'magen_portal_remote_config', array() );
		$c = is_array( $c ) ? $c : array();
		return wp_parse_args( $c, array( 'methods' => array(), 'studies' => array(), 'currency_note' => '', 'fetched' => 0 ) );
	}
}

add_action( 'plugins_loaded', array( 'Magen_Portal', 'init' ) );
add_action( 'init', array( 'Magen_Portal', 'cron_schedules_static_register' ), 20 );
