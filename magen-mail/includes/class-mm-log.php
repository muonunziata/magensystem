<?php
/**
 * Delivery log: date, recipients, subject, method, result and error. No bodies (privacy).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Mail_Log {

	const DB_VERSION = '1';

	public static function t() {
		global $wpdb;
		return $wpdb->prefix . 'magen_mail_log';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::t() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			at datetime NOT NULL,
			recipients text NOT NULL,
			subject varchar(255) NOT NULL DEFAULT '',
			method varchar(12) NOT NULL DEFAULT '',
			dkim tinyint(1) NOT NULL DEFAULT 0,
			status varchar(8) NOT NULL DEFAULT 'ok',
			error text NULL,
			PRIMARY KEY  (id),
			KEY at (at)
		) " . $wpdb->get_charset_collate() . ';' );
		update_option( 'magen_mail_db', self::DB_VERSION );
		if ( ! wp_next_scheduled( 'magen_mail_purge' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'magen_mail_purge' );
		}
	}

	public static function maybe_upgrade() {
		if ( get_option( 'magen_mail_db' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	private static function add( $to, $subject, $status, $error = '' ) {
		global $wpdb;
		$s = Magen_Mail::settings();
		$k = Magen_Mail_DKIM::get();
		$wpdb->insert( self::t(), array(
			'at'         => current_time( 'mysql', true ),
			'recipients' => substr( implode( ', ', (array) $to ), 0, 2000 ),
			'subject'    => mb_substr( (string) $subject, 0, 250 ),
			'method'     => $s['method'],
			'dkim'       => ( $s['dkim'] && ! empty( $k['private'] ) ) ? 1 : 0,
			'status'     => $status,
			'error'      => $error,
		) );
	}

	public static function ok( $data ) {
		self::add( $data['to'] ?? array(), $data['subject'] ?? '', 'ok' );
	}

	public static function fail( $error ) {
		$d = $error->get_error_data();
		self::add( $d['to'] ?? array(), $d['subject'] ?? '', 'fail', $error->get_error_message() );
	}

	public static function rows( $status = '', $limit = 200 ) {
		global $wpdb;
		if ( in_array( $status, array( 'ok', 'fail' ), true ) ) {
			return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE status = %s ORDER BY id DESC LIMIT %d', $status, $limit ), ARRAY_A );
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' ORDER BY id DESC LIMIT %d', $limit ), ARRAY_A );
	}

	public static function counts() {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		return array(
			'ok'   => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t() . " WHERE status = 'ok' AND at >= %s", $since ) ),
			'fail' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t() . " WHERE status = 'fail' AND at >= %s", $since ) ),
		);
	}

	public static function purge() {
		global $wpdb;
		$days = max( 7, (int) Magen_Mail::settings()['log_days'] );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t() . ' WHERE at < %s', gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
	}
}
