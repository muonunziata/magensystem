<?php
/**
 * Tables: requests, audit log and outbox (signed messages waiting to reach MAGEN Hub).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Portal_DB {

	const DB_VERSION = '1';

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'magen_portal_' . $name;
	}

	public static function maybe_upgrade() {
		if ( get_option( 'magen_portal_db' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::t( 'requests' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uid varchar(40) NOT NULL,
			code varchar(40) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			study varchar(60) NOT NULL DEFAULT '',
			study_label varchar(190) NOT NULL DEFAULT '',
			price varchar(60) NOT NULL DEFAULT '',
			status varchar(30) NOT NULL DEFAULT 'pago_verificacion',
			files longtext NULL,
			notes text NULL,
			payment longtext NULL,
			payments longtext NULL,
			reason text NULL,
			report longtext NULL,
			history longtext NULL,
			created datetime NOT NULL,
			updated datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uid (uid),
			KEY user_id (user_id),
			KEY status (status)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'audit' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			at datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			request_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(40) NOT NULL DEFAULT '',
			ip varchar(64) NOT NULL DEFAULT '',
			detail text NULL,
			PRIMARY KEY  (id),
			KEY request_id (request_id),
			KEY at (at)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'outbox' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			route varchar(190) NOT NULL DEFAULT '',
			payload longtext NULL,
			attempts int(11) NOT NULL DEFAULT 0,
			next_try bigint(20) NOT NULL DEFAULT 0,
			last_error text NULL,
			status varchar(12) NOT NULL DEFAULT 'pending',
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status)
		) $c;" );
		update_option( 'magen_portal_db', self::DB_VERSION );
	}

	/* ---------- requests ---------- */

	private static $json_cols = array( 'files', 'payment', 'payments', 'report', 'history' );

	public static function decode( $row ) {
		if ( ! $row ) {
			return null;
		}
		$row = (array) $row;
		foreach ( self::$json_cols as $c ) {
			$v       = isset( $row[ $c ] ) ? json_decode( (string) $row[ $c ], true ) : null;
			$row[ $c ] = is_array( $v ) ? $v : array();
		}
		return $row;
	}

	public static function get( $id ) {
		global $wpdb;
		return self::decode( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'requests' ) . ' WHERE id = %d', $id ) ) );
	}

	public static function get_by_uid( $uid ) {
		global $wpdb;
		return self::decode( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'requests' ) . ' WHERE uid = %s', $uid ) ) );
	}

	public static function for_user( $user_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'requests' ) . ' WHERE user_id = %d ORDER BY id DESC', $user_id ) );
		return array_map( array( __CLASS__, 'decode' ), (array) $rows );
	}

	public static function query( $args = array() ) {
		global $wpdb;
		$where = array( '1=1' );
		$vals  = array();
		if ( ! empty( $args['status'] ) ) {
			$where[] = 'status = %s';
			$vals[]  = $args['status'];
		}
		if ( ! empty( $args['user_id'] ) ) {
			$where[] = 'user_id = %d';
			$vals[]  = (int) $args['user_id'];
		}
		$sql = 'SELECT * FROM ' . self::t( 'requests' ) . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT 500';
		$rows = $vals ? $wpdb->get_results( $wpdb->prepare( $sql, $vals ) ) : $wpdb->get_results( $sql );
		return array_map( array( __CLASS__, 'decode' ), (array) $rows );
	}

	public static function insert( $data ) {
		global $wpdb;
		$now  = current_time( 'mysql', true );
		$data = array_merge( array( 'created' => $now, 'updated' => $now ), self::encode( $data ) );
		$wpdb->insert( self::t( 'requests' ), $data );
		return (int) $wpdb->insert_id;
	}

	public static function update( $id, $data ) {
		global $wpdb;
		$data            = self::encode( $data );
		$data['updated'] = current_time( 'mysql', true );
		return $wpdb->update( self::t( 'requests' ), $data, array( 'id' => (int) $id ) );
	}

	private static function encode( $data ) {
		foreach ( self::$json_cols as $c ) {
			if ( isset( $data[ $c ] ) && is_array( $data[ $c ] ) ) {
				$data[ $c ] = wp_json_encode( $data[ $c ] );
			}
		}
		return $data;
	}

	/** Change the status and append it to the request history. */
	public static function set_status( $id, $status, $note = '' ) {
		$r = self::get( $id );
		if ( ! $r ) {
			return false;
		}
		$h   = $r['history'];
		$h[] = array( 'status' => $status, 'at' => time(), 'note' => (string) $note );
		self::update( $id, array( 'status' => $status, 'history' => $h ) );
		return true;
	}

	/* ---------- audit ---------- */

	public static function audit( $action, $request_id = 0, $detail = '' ) {
		global $wpdb;
		$wpdb->insert( self::t( 'audit' ), array(
			'at'         => current_time( 'mysql', true ),
			'user_id'    => get_current_user_id(),
			'request_id' => (int) $request_id,
			'action'     => substr( (string) $action, 0, 40 ),
			'ip'         => Magen_Portal::client_ip(),
			'detail'     => (string) $detail,
		) );
	}

	public static function audit_rows( $request_id = 0, $limit = 300 ) {
		global $wpdb;
		if ( $request_id ) {
			return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'audit' ) . ' WHERE request_id = %d ORDER BY id DESC LIMIT %d', $request_id, $limit ), ARRAY_A );
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'audit' ) . ' ORDER BY id DESC LIMIT %d', $limit ), ARRAY_A );
	}
}
