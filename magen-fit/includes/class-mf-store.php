<?php
/**
 * Patient-side storage. Daily check-ins in their own table; the validated plan, visits and team data
 * the hub sends live in the user meta «magen_fit».
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Store {

	const META = 'magen_fit';

	public static function t( $n ) {
		global $wpdb;
		return $wpdb->prefix . 'magen_fit_' . $n;
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::t( 'checkins' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			day date NOT NULL,
			weight decimal(6,1) NULL,
			water tinyint(3) unsigned NOT NULL DEFAULT 0,
			steps int(10) unsigned NOT NULL DEFAULT 0,
			meals tinyint(3) unsigned NOT NULL DEFAULT 0,
			workout tinyint(1) NOT NULL DEFAULT 0,
			audio tinyint(1) NOT NULL DEFAULT 0,
			mood tinyint(3) unsigned NOT NULL DEFAULT 0,
			sleep decimal(4,1) NOT NULL DEFAULT 0,
			note text NULL,
			updated datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY user_day (user_id,day)
		) $c;" );
		dbDelta( Magen_Fit_Core::outbox_sql( self::t( 'outbox' ), $c ) );
	}

	/** Patient record: status, code, plan, visits, team… or an empty array. */
	public static function get( $user_id ) {
		$d = get_user_meta( (int) $user_id, self::META, true );
		return is_array( $d ) ? $d : array();
	}

	public static function save( $user_id, $data ) {
		$data['updated'] = time();
		update_user_meta( (int) $user_id, self::META, $data );
	}

	public static function patch( $user_id, $patch ) {
		$d = array_merge( self::get( $user_id ), $patch );
		self::save( $user_id, $d );
		return $d;
	}

	public static function by_uid( $uid ) {
		$q = get_users( array( 'meta_key' => 'magen_fit_uid', 'meta_value' => (string) $uid, 'number' => 1, 'fields' => 'ID' ) );
		return $q ? (int) $q[0] : 0;
	}

	public static function checkins( $user_id, $from = null ) {
		global $wpdb;
		$t    = self::t( 'checkins' );
		$rows = $from
			? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE user_id = %d AND day >= %s ORDER BY day ASC", $user_id, $from ), ARRAY_A ) // phpcs:ignore
			: $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE user_id = %d ORDER BY day ASC", $user_id ), ARRAY_A ); // phpcs:ignore
		return array_map( array( __CLASS__, 'row' ), (array) $rows );
	}

	private static function row( $r ) {
		return array(
			'day'     => $r['day'],
			'weight'  => null === $r['weight'] ? null : (float) $r['weight'],
			'water'   => (int) $r['water'],
			'steps'   => (int) $r['steps'],
			'meals'   => (int) $r['meals'],
			'workout' => (int) $r['workout'],
			'audio'   => (int) $r['audio'],
			'mood'    => (int) $r['mood'],
			'sleep'   => (float) $r['sleep'],
			'note'    => (string) $r['note'],
		);
	}

	public static function put_checkin( $user_id, $c ) {
		global $wpdb;
		$t   = self::t( 'checkins' );
		$row = array(
			'user_id' => (int) $user_id,
			'day'     => $c['day'],
			'weight'  => ( null === $c['weight'] || '' === $c['weight'] ) ? null : round( (float) $c['weight'], 1 ),
			'water'   => max( 0, min( 20, (int) $c['water'] ) ),
			'steps'   => max( 0, min( 60000, (int) $c['steps'] ) ),
			'meals'   => max( 0, min( 5, (int) $c['meals'] ) ),
			'workout' => empty( $c['workout'] ) ? 0 : 1,
			'audio'   => empty( $c['audio'] ) ? 0 : 1,
			'mood'    => max( 0, min( 5, (int) $c['mood'] ) ),
			'sleep'   => max( 0, min( 14, (float) $c['sleep'] ) ),
			'note'    => sanitize_textarea_field( (string) ( $c['note'] ?? '' ) ),
			'updated' => current_time( 'mysql', true ),
		);
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE user_id = %d AND day = %s", $user_id, $c['day'] ) ); // phpcs:ignore
		if ( $id ) {
			$wpdb->update( $t, $row, array( 'id' => $id ) );
		} else {
			$wpdb->insert( $t, $row );
		}
		return self::row( $row );
	}

	public static function delete_user( $user_id ) {
		global $wpdb;
		$wpdb->delete( self::t( 'checkins' ), array( 'user_id' => (int) $user_id ) );
		delete_user_meta( (int) $user_id, self::META );
		delete_user_meta( (int) $user_id, 'magen_fit_uid' );
	}
}
