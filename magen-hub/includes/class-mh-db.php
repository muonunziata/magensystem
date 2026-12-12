<?php
/**
 * Tables: clients, requests, audit log and outbox (signed messages waiting to reach the portal).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_DB {

	const DB_VERSION = '4';

	private static $json_cols = array( 'files', 'payment', 'payments', 'report', 'history', 'legal' );

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'magen_hub_' . $name;
	}

	public static function maybe_upgrade() {
		if ( get_option( 'magen_hub_db' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::t( 'clients' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			portal_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(60) NOT NULL DEFAULT '',
			document text NOT NULL,
			lang varchar(8) NOT NULL DEFAULT '',
			state varchar(16) NOT NULL DEFAULT '',
			state_note text NULL,
			consent_at bigint(20) NOT NULL DEFAULT 0,
			legal longtext NULL,
			created datetime NOT NULL,
			updated datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY portal_user_id (portal_user_id),
			KEY email (email)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'requests' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uid varchar(40) NOT NULL,
			code varchar(40) NOT NULL DEFAULT '',
			client_id bigint(20) unsigned NOT NULL DEFAULT 0,
			study varchar(60) NOT NULL DEFAULT '',
			study_label varchar(190) NOT NULL DEFAULT '',
			price varchar(60) NOT NULL DEFAULT '',
			status varchar(30) NOT NULL DEFAULT 'pago_verificacion',
			pay_ref varchar(120) NOT NULL DEFAULT '',
			pay_method varchar(60) NOT NULL DEFAULT '',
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
			KEY client_id (client_id),
			KEY status (status),
			KEY pay_ref (pay_ref)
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
		// 4: encrypt the identity documents already stored.
		foreach ( (array) $wpdb->get_results( 'SELECT id, document FROM ' . self::t( 'clients' ) . " WHERE document <> '' AND document NOT LIKE 'enc1:%'", ARRAY_A ) as $r ) {
			$wpdb->update( self::t( 'clients' ), array( 'document' => Magen_Security::seal( $r['document'] ) ), array( 'id' => (int) $r['id'] ) );
		}
		update_option( 'magen_hub_db', self::DB_VERSION );
	}

	public static function decode( $row ) {
		if ( ! $row ) {
			return null;
		}
		$row = (array) $row;
		foreach ( self::$json_cols as $c ) {
			if ( array_key_exists( $c, $row ) ) {
				$v         = json_decode( (string) $row[ $c ], true );
				$row[ $c ] = is_array( $v ) ? $v : array();
			}
		}
		return $row;
	}

	private static function encode( $data ) {
		foreach ( self::$json_cols as $c ) {
			if ( isset( $data[ $c ] ) && is_array( $data[ $c ] ) ) {
				$data[ $c ] = wp_json_encode( $data[ $c ] );
			}
		}
		return $data;
	}

	/** Reference normalised for duplicate detection: letters and digits only, no leading zeros. */
	public static function norm_ref( $ref ) {
		$r = strtolower( preg_replace( '/[^A-Za-z0-9]/', '', (string) $ref ) );
		$r = ltrim( $r, '0' );
		return substr( $r, 0, 120 );
	}

	/* ---------- clients ---------- */

	public static function upsert_client( $c ) {
		global $wpdb;
		$t   = self::t( 'clients' );
		$now = current_time( 'mysql', true );
		$pid = (int) $c['portal_user_id'];
		$row = array(
			'name'       => sanitize_text_field( $c['name'] ),
			'email'      => sanitize_email( $c['email'] ),
			'phone'      => sanitize_text_field( $c['phone'] ),
			'document'   => Magen_Security::seal( sanitize_text_field( $c['document'] ) ), // Encrypted at rest.
			'lang'       => isset( $c['lang'] ) ? substr( sanitize_key( $c['lang'] ), 0, 8 ) : '',
			'consent_at' => (int) $c['consent_at'],
			'legal'      => wp_json_encode( isset( $c['legal'] ) && is_array( $c['legal'] ) ? $c['legal'] : array() ),
			'updated'    => $now,
		);
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE portal_user_id = %d", $pid ) );
		if ( $id && 'anonimizado' === $wpdb->get_var( $wpdb->prepare( "SELECT state FROM $t WHERE id = %d", $id ) ) ) {
			return $id; // Anonymized clients keep no personal data, whatever arrives.
		}
		if ( $id ) {
			$wpdb->update( $t, $row, array( 'id' => $id ) );
			return $id;
		}
		$row['portal_user_id'] = $pid;
		$row['created']        = $now;
		$wpdb->insert( $t, $row );
		return (int) $wpdb->insert_id;
	}

	public static function client( $id ) {
		global $wpdb;
		return self::decode( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'clients' ) . ' WHERE id = %d', $id ) ) );
	}

	public static function clients( $search = '' ) {
		global $wpdb;
		$c = self::t( 'clients' );
		$r = self::t( 'requests' );
		$sql = "SELECT c.*, COUNT(r.id) AS n_requests, MAX(r.created) AS last_request,
			SUM(CASE WHEN r.status = 'pago_verificacion' THEN 1 ELSE 0 END) AS n_pending
			FROM $c c LEFT JOIN $r r ON r.client_id = c.id";
		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$sql .= $wpdb->prepare( ' WHERE c.name LIKE %s OR c.email LIKE %s OR c.phone LIKE %s OR c.document LIKE %s', $like, $like, $like, $like ); // Encrypted documents no longer match; kept for old rows.
		}
		$sql .= ' GROUP BY c.id ORDER BY last_request DESC LIMIT 500';
		return array_map( array( __CLASS__, 'decode' ), (array) $wpdb->get_results( $sql ) ); // phpcs:ignore
	}

	/* ---------- requests ---------- */

	public static function get( $id ) {
		global $wpdb;
		return self::decode( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'requests' ) . ' WHERE id = %d', $id ) ) );
	}

	public static function get_by_uid( $uid ) {
		global $wpdb;
		return self::decode( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'requests' ) . ' WHERE uid = %s', $uid ) ) );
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

	public static function set_status( $id, $status, $note = '' ) {
		$r = self::get( $id );
		if ( ! $r ) {
			return false;
		}
		$h   = $r['history'];
		$h[] = array( 'status' => $status, 'at' => time(), 'note' => (string) $note, 'by' => get_current_user_id() );
		self::update( $id, array( 'status' => $status, 'history' => $h ) );
		return true;
	}

	/**
	 * Filtered list. Filters: status, study, method, client_id, s (code, client, email, reference), from, to (Y-m-d).
	 */
	public static function query( $f = array() ) {
		global $wpdb;
		$r     = self::t( 'requests' );
		$c     = self::t( 'clients' );
		$where = array( '1=1' );
		if ( ! empty( $f['status'] ) ) {
			$where[] = $wpdb->prepare( 'r.status = %s', $f['status'] );
		}
		if ( ! empty( $f['study'] ) ) {
			$where[] = $wpdb->prepare( 'r.study = %s', $f['study'] );
		}
		if ( ! empty( $f['method'] ) ) {
			$where[] = $wpdb->prepare( 'r.pay_method = %s', $f['method'] );
		}
		if ( ! empty( $f['client_id'] ) ) {
			$where[] = $wpdb->prepare( 'r.client_id = %d', $f['client_id'] );
		}
		if ( ! empty( $f['from'] ) ) {
			$where[] = $wpdb->prepare( 'r.created >= %s', $f['from'] . ' 00:00:00' );
		}
		if ( ! empty( $f['to'] ) ) {
			$where[] = $wpdb->prepare( 'r.created <= %s', $f['to'] . ' 23:59:59' );
		}
		if ( ! empty( $f['s'] ) ) {
			$like    = '%' . $wpdb->esc_like( $f['s'] ) . '%';
			$where[] = $wpdb->prepare( '(r.code LIKE %s OR c.name LIKE %s OR c.email LIKE %s OR r.pay_ref LIKE %s OR r.payment LIKE %s)', $like, $like, $like, '%' . $wpdb->esc_like( self::norm_ref( $f['s'] ) ) . '%', $like );
		}
		$sql = "SELECT r.*, c.name AS client_name, c.email AS client_email FROM $r r LEFT JOIN $c c ON c.id = r.client_id WHERE " . implode( ' AND ', $where ) . ' ORDER BY r.id DESC LIMIT 500';
		return array_map( array( __CLASS__, 'decode' ), (array) $wpdb->get_results( $sql ) ); // phpcs:ignore
	}

	public static function count_status( $status ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'requests' ) . ' WHERE status = %s', $status ) );
	}

	/**
	 * Other payments (current or earlier, in any request) that used the same reference.
	 *
	 * @return array list of array( request_id, code, client_name, when, current )
	 */
	public static function duplicates( $r ) {
		global $wpdb;
		$ref = self::norm_ref( isset( $r['payment']['reference'] ) ? $r['payment']['reference'] : '' );
		if ( strlen( $ref ) < 3 ) {
			return array();
		}
		$t    = self::t( 'requests' );
		$c    = self::t( 'clients' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.id, r.code, r.pay_ref, r.payments, r.payment, c.name AS client_name FROM $t r LEFT JOIN $c c ON c.id = r.client_id WHERE r.pay_ref = %s OR r.payments LIKE %s", $ref, '%' . $wpdb->esc_like( $ref ) . '%' ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			if ( (int) $row['id'] !== (int) $r['id'] && $row['pay_ref'] === $ref ) {
				$out[] = array( 'request_id' => (int) $row['id'], 'code' => $row['code'], 'client_name' => $row['client_name'], 'current' => true );
				continue;
			}
			$old = json_decode( (string) $row['payments'], true );
			foreach ( (array) $old as $p ) {
				if ( self::norm_ref( isset( $p['reference'] ) ? $p['reference'] : '' ) === $ref ) {
					$out[] = array( 'request_id' => (int) $row['id'], 'code' => $row['code'], 'client_name' => $row['client_name'], 'current' => false );
					break;
				}
			}
		}
		return $out;
	}

	/* ---------- audit ---------- */

	public static function audit( $action, $request_id = 0, $detail = '' ) {
		global $wpdb;
		$wpdb->insert( self::t( 'audit' ), array(
			'at'         => current_time( 'mysql', true ),
			'user_id'    => get_current_user_id(),
			'request_id' => (int) $request_id,
			'action'     => substr( (string) $action, 0, 40 ),
			'ip'         => Magen_Hub::client_ip(),
			'detail'     => (string) $detail,
		) );
	}

	public static function audit_rows( $f = array(), $limit = 300 ) {
		global $wpdb;
		$where = array( '1=1' );
		if ( ! empty( $f['request_id'] ) ) {
			$where[] = $wpdb->prepare( 'request_id = %d', $f['request_id'] );
		}
		if ( ! empty( $f['action'] ) ) {
			$where[] = $wpdb->prepare( 'action LIKE %s', $wpdb->esc_like( $f['action'] ) . '%' );
		}
		return $wpdb->get_results( 'SELECT * FROM ' . self::t( 'audit' ) . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT ' . (int) $limit, ARRAY_A ); // phpcs:ignore
	}
}
