<?php
/**
 * MAGEN Fit Hub tables: patients (with their Informe FIT), monthly plans, check-ins received from the portal,
 * audit log and the signed outbox to MAGEN Fit.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Hub_DB {

	const VERSION = '2';

	public static function t( $n ) {
		global $wpdb;
		return $wpdb->prefix . 'magen_fit_hub_' . $n;
	}

	public static function maybe_upgrade() {
		if ( get_option( 'magen_fit_hub_db' ) !== self::VERSION ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::t( 'patients' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uid varchar(64) NOT NULL DEFAULT '',
			code varchar(40) NOT NULL DEFAULT '',
			name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(60) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'evaluacion',
			paid tinyint(1) NOT NULL DEFAULT 0,
			request longtext NULL,
			profile longtext NULL,
			visits longtext NULL,
			files longtext NULL,
			message text NULL,
			next_appt varchar(10) NOT NULL DEFAULT '',
			created datetime NOT NULL,
			updated datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uid (uid),
			KEY status (status)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'plans' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			patient_id bigint(20) unsigned NOT NULL DEFAULT 0,
			month int(11) NOT NULL DEFAULT 1,
			start varchar(10) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'borrador',
			data longtext NULL,
			notes longtext NULL,
			signs longtext NULL,
			created datetime NOT NULL,
			published datetime NULL,
			PRIMARY KEY  (id),
			KEY patient_id (patient_id)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'checkins' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			patient_id bigint(20) unsigned NOT NULL DEFAULT 0,
			day varchar(10) NOT NULL DEFAULT '',
			data text NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY pd (patient_id,day)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'audit' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			at datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			patient_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(40) NOT NULL DEFAULT '',
			ip varchar(64) NOT NULL DEFAULT '',
			detail text NULL,
			PRIMARY KEY  (id),
			KEY patient_id (patient_id)
		) $c;" );
		dbDelta( Magen_Fit_Core::outbox_sql( self::t( 'outbox' ), $c ) );
		update_option( 'magen_fit_hub_db', self::VERSION );
	}

	private static function dec( $row, $cols ) {
		if ( ! $row ) {
			return null;
		}
		$row = (array) $row;
		foreach ( $cols as $c ) {
			$v         = isset( $row[ $c ] ) ? json_decode( (string) $row[ $c ], true ) : null;
			$row[ $c ] = is_array( $v ) ? $v : array();
		}
		return $row;
	}

	/* ---------- patients ---------- */

	public static function patient( $id ) {
		global $wpdb;
		return self::dec( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'patients' ) . ' WHERE id = %d', $id ) ), array( 'request', 'profile', 'visits', 'files' ) );
	}

	public static function patient_by_uid( $uid ) {
		global $wpdb;
		return self::dec( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'patients' ) . ' WHERE uid = %s', $uid ) ), array( 'request', 'profile', 'visits', 'files' ) );
	}

	public static function patients( $status = '', $search = '' ) {
		global $wpdb;
		$t    = self::t( 'patients' );
		$rows = $wpdb->get_results( "SELECT * FROM $t ORDER BY updated DESC LIMIT 1000" ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$r = self::dec( $r, array( 'request', 'profile', 'visits', 'files' ) );
			if ( $status && $r['status'] !== $status ) {
				continue;
			}
			if ( $search && false === stripos( $r['name'] . ' ' . $r['code'] . ' ' . $r['email'], $search ) ) {
				continue;
			}
			$out[] = $r;
		}
		return $out;
	}

	public static function save_patient( $data, $id = 0 ) {
		global $wpdb;
		foreach ( array( 'request', 'profile', 'visits', 'files' ) as $c ) {
			if ( isset( $data[ $c ] ) && is_array( $data[ $c ] ) ) {
				$data[ $c ] = wp_json_encode( $data[ $c ] );
			}
		}
		$data['updated'] = current_time( 'mysql', true );
		if ( $id ) {
			$wpdb->update( self::t( 'patients' ), $data, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		$data['created'] = $data['updated'];
		$wpdb->insert( self::t( 'patients' ), $data );
		return (int) $wpdb->insert_id;
	}

	public static function delete_patient( $id ) {
		global $wpdb;
		foreach ( array( 'plans', 'checkins' ) as $t ) {
			$wpdb->delete( self::t( $t ), array( 'patient_id' => (int) $id ) );
		}
		$wpdb->delete( self::t( 'patients' ), array( 'id' => (int) $id ) );
	}

	/* ---------- plans ---------- */

	public static function plan( $id ) {
		global $wpdb;
		return self::dec( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'plans' ) . ' WHERE id = %d', $id ) ), array( 'data', 'notes', 'signs' ) );
	}

	public static function plans( $patient_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'plans' ) . ' WHERE patient_id = %d ORDER BY month DESC, id DESC', $patient_id ) );
		return array_map( function ( $r ) {
			return self::dec( $r, array( 'data', 'notes', 'signs' ) );
		}, (array) $rows );
	}

	public static function current_plan( $patient_id ) {
		$p = self::plans( $patient_id );
		return $p ? $p[0] : null;
	}

	public static function published_plan( $patient_id ) {
		foreach ( self::plans( $patient_id ) as $p ) {
			if ( 'publicado' === $p['status'] ) {
				return $p;
			}
		}
		return null;
	}

	public static function save_plan( $data, $id = 0 ) {
		global $wpdb;
		foreach ( array( 'data', 'notes', 'signs' ) as $c ) {
			if ( isset( $data[ $c ] ) && is_array( $data[ $c ] ) ) {
				$data[ $c ] = wp_json_encode( $data[ $c ] );
			}
		}
		if ( $id ) {
			$wpdb->update( self::t( 'plans' ), $data, array( 'id' => (int) $id ) );
			return (int) $id;
		}
		$data['created'] = current_time( 'mysql', true );
		$wpdb->insert( self::t( 'plans' ), $data );
		return (int) $wpdb->insert_id;
	}

	public static function pending_plans() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . self::t( 'plans' ) . " WHERE status IN ('borrador','validado')" ); // phpcs:ignore
	}

	/* ---------- check-ins ---------- */

	public static function put_checkin( $patient_id, $row ) {
		global $wpdb;
		$t  = self::t( 'checkins' );
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE patient_id = %d AND day = %s", $patient_id, $row['day'] ) ); // phpcs:ignore
		$d  = array( 'patient_id' => (int) $patient_id, 'day' => $row['day'], 'data' => wp_json_encode( $row ) );
		$id ? $wpdb->update( $t, $d, array( 'id' => $id ) ) : $wpdb->insert( $t, $d );
	}

	public static function checkins( $patient_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT data FROM ' . self::t( 'checkins' ) . ' WHERE patient_id = %d ORDER BY day ASC', $patient_id ) );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$v = json_decode( (string) $r->data, true );
			if ( is_array( $v ) ) {
				$out[] = $v;
			}
		}
		return $out;
	}

	/* ---------- audit ---------- */

	public static function audit( $action, $patient_id = 0, $detail = '' ) {
		global $wpdb;
		$wpdb->insert( self::t( 'audit' ), array(
			'at'         => current_time( 'mysql', true ),
			'user_id'    => get_current_user_id(),
			'patient_id' => (int) $patient_id,
			'action'     => substr( (string) $action, 0, 40 ),
			'ip'         => Magen_Fit_Core::ip(),
			'detail'     => (string) $detail,
		) );
	}

	public static function audit_rows( $patient_id, $limit = 60 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'audit' ) . ' WHERE patient_id = %d ORDER BY id DESC LIMIT %d', $patient_id, $limit ), ARRAY_A );
	}
}
