<?php
/**
 * Tables of MAGEN Cloud. Every row that belongs to a customer carries tenant_id and every query filters by it.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_DB {

	const DB_VERSION = '2';

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'magen_cloud_' . $name;
	}

	public static function maybe_upgrade() {
		if ( get_option( 'magen_cloud_db' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::t( 'tenants' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uid varchar(40) NOT NULL,
			code varchar(40) NOT NULL DEFAULT '',
			name varchar(190) NOT NULL DEFAULT '',
			country varchar(4) NOT NULL DEFAULT '',
			tax_id varchar(60) NOT NULL DEFAULT '',
			billing_email varchar(190) NOT NULL DEFAULT '',
			logo_url varchar(255) NOT NULL DEFAULT '',
			plan varchar(40) NOT NULL DEFAULT '',
			billing_interval varchar(10) NOT NULL DEFAULT 'month',
			status varchar(20) NOT NULL DEFAULT 'trialing',
			period_start bigint(20) NOT NULL DEFAULT 0,
			period_end bigint(20) NOT NULL DEFAULT 0,
			cancel_at_end tinyint(1) NOT NULL DEFAULT 0,
			webhook_url varchar(255) NOT NULL DEFAULT '',
			webhook_secret varchar(255) NOT NULL DEFAULT '',
			meta longtext NULL,
			created datetime NOT NULL,
			updated datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uid (uid),
			KEY status (status)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'members' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			tenant_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			role varchar(20) NOT NULL DEFAULT 'analyst',
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY tenant_user (tenant_id,user_id),
			KEY user_id (user_id)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'invoices' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uid varchar(40) NOT NULL,
			number varchar(40) NOT NULL DEFAULT '',
			tenant_id bigint(20) unsigned NOT NULL,
			kind varchar(20) NOT NULL DEFAULT 'renewal',
			plan varchar(40) NOT NULL DEFAULT '',
			billing_interval varchar(10) NOT NULL DEFAULT 'month',
			subtotal decimal(12,2) NOT NULL DEFAULT 0,
			tax decimal(12,2) NOT NULL DEFAULT 0,
			total decimal(12,2) NOT NULL DEFAULT 0,
			currency varchar(8) NOT NULL DEFAULT 'USD',
			status varchar(20) NOT NULL DEFAULT 'open',
			due bigint(20) NOT NULL DEFAULT 0,
			gateway varchar(30) NOT NULL DEFAULT '',
			gateway_ref varchar(190) NOT NULL DEFAULT '',
			paid_amount varchar(40) NOT NULL DEFAULT '',
			manual longtext NULL,
			items longtext NULL,
			paid_at bigint(20) NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			updated datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uid (uid),
			KEY tenant_id (tenant_id),
			KEY status (status)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'events' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			gateway varchar(30) NOT NULL DEFAULT '',
			event_id varchar(190) NOT NULL DEFAULT '',
			invoice_uid varchar(40) NOT NULL DEFAULT '',
			result varchar(40) NOT NULL DEFAULT '',
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY gw_event (gateway,event_id)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'usage' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			tenant_id bigint(20) unsigned NOT NULL,
			period varchar(7) NOT NULL DEFAULT '',
			metric varchar(30) NOT NULL DEFAULT '',
			qty bigint(20) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY tpm (tenant_id,period,metric)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'keys' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			tenant_id bigint(20) unsigned NOT NULL,
			kind varchar(10) NOT NULL DEFAULT 'api',
			name varchar(120) NOT NULL DEFAULT '',
			prefix varchar(20) NOT NULL DEFAULT '',
			hash char(64) NOT NULL DEFAULT '',
			domains text NULL,
			max_domains int(11) NOT NULL DEFAULT 1,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			last_used bigint(20) NOT NULL DEFAULT 0,
			last_ip varchar(64) NOT NULL DEFAULT '',
			revoked bigint(20) NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY hash (hash),
			KEY tenant_id (tenant_id)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'jobs' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uid varchar(40) NOT NULL,
			tenant_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source varchar(20) NOT NULL DEFAULT 'app',
			product varchar(30) NOT NULL DEFAULT 'ngs',
			reference varchar(120) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'queued',
			priority int(11) NOT NULL DEFAULT 10,
			attempts int(11) NOT NULL DEFAULT 0,
			next_try bigint(20) NOT NULL DEFAULT 0,
			last_error text NULL,
			files longtext NULL,
			notes text NULL,
			options longtext NULL,
			invoice_id bigint(20) unsigned NOT NULL DEFAULT 0,
			portal_request_id bigint(20) unsigned NOT NULL DEFAULT 0,
			notified tinyint(1) NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			updated datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uid (uid),
			KEY tenant_status (tenant_id,status),
			KEY status_try (status,next_try)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'audit' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			at datetime NOT NULL,
			tenant_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(40) NOT NULL DEFAULT '',
			ip varchar(64) NOT NULL DEFAULT '',
			detail text NULL,
			PRIMARY KEY  (id),
			KEY tenant_id (tenant_id),
			KEY at (at)
		) $c;" );
		update_option( 'magen_cloud_db', self::DB_VERSION );
	}

	public static function now() {
		return current_time( 'mysql', true );
	}

	/** Insert into a table; arrays are stored as JSON. */
	public static function insert( $table, $data ) {
		global $wpdb;
		$now = self::now();
		$row = array_merge( array( 'created' => $now ), self::encode( $data ) );
		if ( in_array( $table, array( 'tenants', 'invoices', 'jobs' ), true ) ) {
			$row['updated'] = $now;
		}
		$wpdb->insert( self::t( $table ), $row );
		return (int) $wpdb->insert_id;
	}

	public static function update( $table, $id, $data ) {
		global $wpdb;
		$row = self::encode( $data );
		if ( in_array( $table, array( 'tenants', 'invoices', 'jobs' ), true ) ) {
			$row['updated'] = self::now();
		}
		return $wpdb->update( self::t( $table ), $row, array( 'id' => (int) $id ) );
	}

	public static function get( $table, $id ) {
		global $wpdb;
		return self::decode( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( $table ) . ' WHERE id = %d', $id ), ARRAY_A ) ); // phpcs:ignore
	}

	public static function get_by( $table, $col, $val ) {
		global $wpdb;
		$col = preg_replace( '/[^a-z_]/', '', $col );
		return self::decode( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( $table ) . " WHERE $col = %s LIMIT 1", $val ), ARRAY_A ) ); // phpcs:ignore
	}

	/** Rows of one tenant, newest first. */
	public static function for_tenant( $table, $tenant_id, $limit = 100, $where = '' ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( $table ) . ' WHERE tenant_id = %d ' . $where . ' ORDER BY id DESC LIMIT %d', $tenant_id, $limit ), ARRAY_A ); // phpcs:ignore
		return array_map( array( __CLASS__, 'decode' ), (array) $rows );
	}

	private static $json = array( 'meta', 'manual', 'items', 'files', 'domains', 'options' );

	private static function encode( $data ) {
		foreach ( self::$json as $c ) {
			if ( isset( $data[ $c ] ) && is_array( $data[ $c ] ) ) {
				$data[ $c ] = wp_json_encode( $data[ $c ] );
			}
		}
		return $data;
	}

	public static function decode( $row ) {
		if ( ! $row ) {
			return null;
		}
		foreach ( self::$json as $c ) {
			if ( array_key_exists( $c, $row ) ) {
				$v         = json_decode( (string) $row[ $c ], true );
				$row[ $c ] = is_array( $v ) ? $v : array();
			}
		}
		return $row;
	}

	/* ---------- usage (metering) ---------- */

	public static function usage_add( $tenant_id, $metric, $qty = 1, $period = '' ) {
		global $wpdb;
		$period = $period ? $period : gmdate( 'Y-m' );
		$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . self::t( 'usage' ) . ' (tenant_id, period, metric, qty) VALUES (%d, %s, %s, %d) ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)', $tenant_id, $period, $metric, $qty ) ); // phpcs:ignore
	}

	public static function usage_get( $tenant_id, $metric, $period = '' ) {
		global $wpdb;
		$period = $period ? $period : gmdate( 'Y-m' );
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT qty FROM ' . self::t( 'usage' ) . ' WHERE tenant_id = %d AND period = %s AND metric = %s', $tenant_id, $period, $metric ) ); // phpcs:ignore
	}

	/* ---------- audit ---------- */

	public static function audit( $action, $tenant_id = 0, $detail = '' ) {
		global $wpdb;
		$wpdb->insert( self::t( 'audit' ), array(
			'at'        => self::now(),
			'tenant_id' => (int) $tenant_id,
			'user_id'   => get_current_user_id(),
			'action'    => substr( (string) $action, 0, 40 ),
			'ip'        => Magen_Cloud::client_ip(),
			'detail'    => (string) $detail,
		) );
	}

	public static function audit_rows( $tenant_id = 0, $limit = 200 ) {
		global $wpdb;
		if ( $tenant_id ) {
			return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'audit' ) . ' WHERE tenant_id = %d ORDER BY id DESC LIMIT %d', $tenant_id, $limit ), ARRAY_A ); // phpcs:ignore
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'audit' ) . ' ORDER BY id DESC LIMIT %d', $limit ), ARRAY_A ); // phpcs:ignore
	}
}
