<?php
/**
 * Tables: ledger (income and expenses), exchange rates, month closings, employees, leaves and payroll.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Admin_DB {

	const DB_VERSION = '1';

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'magen_adm_' . $name;
	}

	public static function maybe_upgrade() {
		if ( get_option( 'magen_admin_db' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::t( 'ledger' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			type varchar(10) NOT NULL DEFAULT 'ingreso',
			category varchar(120) NOT NULL DEFAULT '',
			description varchar(255) NOT NULL DEFAULT '',
			amount decimal(18,2) NOT NULL DEFAULT 0,
			currency varchar(8) NOT NULL DEFAULT 'USD',
			rate decimal(18,4) NOT NULL DEFAULT 1,
			amount_usd decimal(18,2) NOT NULL DEFAULT 0,
			method varchar(80) NOT NULL DEFAULT '',
			reference varchar(120) NOT NULL DEFAULT '',
			request_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source varchar(20) NOT NULL DEFAULT 'manual',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY day (day),
			KEY request_id (request_id)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'rates' ) . " (
			day date NOT NULL,
			rate decimal(18,4) NOT NULL DEFAULT 0,
			note varchar(120) NOT NULL DEFAULT '',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (day)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'closings' ) . " (
			period char(7) NOT NULL,
			income_usd decimal(18,2) NOT NULL DEFAULT 0,
			expense_usd decimal(18,2) NOT NULL DEFAULT 0,
			closed_by bigint(20) unsigned NOT NULL DEFAULT 0,
			closed_at datetime NOT NULL,
			PRIMARY KEY  (period)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'employees' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL DEFAULT '',
			document varchar(60) NOT NULL DEFAULT '',
			position varchar(120) NOT NULL DEFAULT '',
			area varchar(60) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(60) NOT NULL DEFAULT '',
			start_date date NULL,
			salary decimal(18,2) NOT NULL DEFAULT 0,
			currency varchar(8) NOT NULL DEFAULT 'USD',
			vacation_days int(11) NOT NULL DEFAULT 15,
			status varchar(12) NOT NULL DEFAULT 'activo',
			notes text NULL,
			created datetime NOT NULL,
			PRIMARY KEY  (id)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'leaves' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			employee_id bigint(20) unsigned NOT NULL DEFAULT 0,
			type varchar(20) NOT NULL DEFAULT 'vacaciones',
			date_from date NOT NULL,
			date_to date NOT NULL,
			days int(11) NOT NULL DEFAULT 0,
			note varchar(255) NOT NULL DEFAULT '',
			created datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY employee_id (employee_id)
		) $c;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'payroll' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			period char(7) NOT NULL,
			employee_id bigint(20) unsigned NOT NULL DEFAULT 0,
			base decimal(18,2) NOT NULL DEFAULT 0,
			bonus decimal(18,2) NOT NULL DEFAULT 0,
			deductions decimal(18,2) NOT NULL DEFAULT 0,
			net decimal(18,2) NOT NULL DEFAULT 0,
			currency varchar(8) NOT NULL DEFAULT 'USD',
			ledger_id bigint(20) unsigned NOT NULL DEFAULT 0,
			paid_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY period_emp (period, employee_id)
		) $c;" );
		update_option( 'magen_admin_db', self::DB_VERSION );
	}

	/* ---------- exchange rate ---------- */

	public static function rate_for( $day ) {
		global $wpdb;
		$r = $wpdb->get_var( $wpdb->prepare( 'SELECT rate FROM ' . self::t( 'rates' ) . ' WHERE day <= %s ORDER BY day DESC LIMIT 1', $day ) ); // phpcs:ignore
		return $r ? (float) $r : 0.0;
	}

	public static function rates( $limit = 10 ) {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . self::t( 'rates' ) . ' ORDER BY day DESC LIMIT ' . (int) $limit, ARRAY_A ); // phpcs:ignore
	}

	/** Bolívares are converted with the rate of the day (Bs per 1 USD); USDT counts as USD. */
	public static function to_usd( $amount, $currency, $day, &$rate = null ) {
		$currency = strtoupper( $currency );
		if ( in_array( $currency, array( 'VES', 'BS', 'VED' ), true ) ) {
			$rate = self::rate_for( $day );
			return $rate > 0 ? round( $amount / $rate, 2 ) : 0.0;
		}
		if ( 'EUR' === $currency ) {
			$rate = (float) apply_filters( 'magen_admin_eur_usd', 1.08 );
			return round( $amount * $rate, 2 );
		}
		$rate = 1.0;
		return round( (float) $amount, 2 );
	}

	/** "150 USD", "Bs. 5.400,50", "$150" → array( amount, currency ). */
	public static function parse_amount( $text, $fallback = 'USD' ) {
		$t   = strtoupper( (string) $text );
		$cur = $fallback;
		if ( preg_match( '/\b(BS|VES|VED|BOL[IÍ]VARES)\b|BS\./u', $t ) ) {
			$cur = 'VES';
		} elseif ( preg_match( '/USDT/', $t ) ) {
			$cur = 'USDT';
		} elseif ( preg_match( '/EUR|€/u', $t ) ) {
			$cur = 'EUR';
		} elseif ( preg_match( '/USD|\$/', $t ) ) {
			$cur = 'USD';
		}
		if ( ! preg_match( '/[\d][\d.,]*/', $t, $m ) ) {
			return array( 0.0, $cur );
		}
		$n = $m[0];
		if ( preg_match( '/,\d{1,2}$/', $n ) ) {
			$n = str_replace( array( '.', ',' ), array( '', '.' ), $n ); // 5.400,50
		} else {
			$n = str_replace( ',', '', $n ); // 5,400.50
		}
		return array( (float) $n, $cur );
	}

	/* ---------- ledger ---------- */

	public static function is_closed( $day ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT period FROM ' . self::t( 'closings' ) . ' WHERE period = %s', substr( $day, 0, 7 ) ) ); // phpcs:ignore
	}

	public static function add_movement( $m ) {
		global $wpdb;
		$day  = $m['day'];
		$rate = null;
		$usd  = self::to_usd( (float) $m['amount'], $m['currency'], $day, $rate );
		$wpdb->insert( self::t( 'ledger' ), array(
			'day'         => $day,
			'type'        => 'gasto' === $m['type'] ? 'gasto' : 'ingreso',
			'category'    => substr( (string) $m['category'], 0, 120 ),
			'description' => substr( (string) $m['description'], 0, 255 ),
			'amount'      => round( (float) $m['amount'], 2 ),
			'currency'    => strtoupper( substr( (string) $m['currency'], 0, 8 ) ),
			'rate'        => $rate ? $rate : 0,
			'amount_usd'  => $usd,
			'method'      => substr( (string) ( $m['method'] ?? '' ), 0, 80 ),
			'reference'   => substr( (string) ( $m['reference'] ?? '' ), 0, 120 ),
			'request_id'  => (int) ( $m['request_id'] ?? 0 ),
			'source'      => $m['source'] ?? 'manual',
			'created_by'  => get_current_user_id(),
			'created'     => current_time( 'mysql', true ),
		) );
		return (int) $wpdb->insert_id;
	}

	/** Approved payment in the hub → income in the ledger (once per request). */
	public static function income_from_payment( $r ) {
		global $wpdb;
		if ( ! $r || $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'ledger' ) . " WHERE request_id = %d AND source = 'pago'", $r['id'] ) ) ) { // phpcs:ignore
			return 0;
		}
		$p                = (array) $r['payment'];
		list( $amt, $cur ) = self::parse_amount( ! empty( $p['amount'] ) ? $p['amount'] : $r['price'] );
		$day              = ! empty( $p['at_rev'] ) ? wp_date( 'Y-m-d', (int) $p['at_rev'] ) : wp_date( 'Y-m-d' );
		if ( self::is_closed( $day ) ) {
			$day = wp_date( 'Y-m-d' );
		}
		$cats = Magen_Admin::cats( 'ingreso' );
		return self::add_movement( array(
			'day'         => $day,
			'type'        => 'ingreso',
			'category'    => $cats ? $cats[0] : 'Ingresos',
			'description' => $r['code'] . ' · ' . $r['study_label'],
			'amount'      => $amt,
			'currency'    => $cur,
			'method'      => $p['method_label'] ?? '',
			'reference'   => $p['reference'] ?? '',
			'request_id'  => (int) $r['id'],
			'source'      => 'pago',
		) );
	}

	public static function movements( $period, $type = '' ) {
		global $wpdb;
		$sql = $wpdb->prepare( 'SELECT * FROM ' . self::t( 'ledger' ) . ' WHERE day BETWEEN %s AND %s', $period . '-01', $period . '-31' ); // phpcs:ignore
		if ( $type ) {
			$sql .= $wpdb->prepare( ' AND type = %s', $type );
		}
		return $wpdb->get_results( $sql . ' ORDER BY day DESC, id DESC', ARRAY_A ); // phpcs:ignore
	}

	public static function totals( $period ) {
		$out = array( 'ingreso' => 0.0, 'gasto' => 0.0, 'cats' => array() );
		foreach ( self::movements( $period ) as $m ) {
			$out[ $m['type'] ] += (float) $m['amount_usd'];
			$k                  = $m['type'] . '|' . $m['category'];
			$out['cats'][ $k ]  = ( $out['cats'][ $k ] ?? 0 ) + (float) $m['amount_usd'];
		}
		return $out;
	}

	/* ---------- RRHH ---------- */

	public static function employees( $status = '' ) {
		global $wpdb;
		$sql = 'SELECT * FROM ' . self::t( 'employees' );
		if ( $status ) {
			$sql .= $wpdb->prepare( ' WHERE status = %s', $status );
		}
		return $wpdb->get_results( $sql . ' ORDER BY name', ARRAY_A ); // phpcs:ignore
	}

	public static function employee( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'employees' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
	}

	public static function leaves( $employee_id = 0, $limit = 50 ) {
		global $wpdb;
		$sql = 'SELECT l.*, e.name FROM ' . self::t( 'leaves' ) . ' l LEFT JOIN ' . self::t( 'employees' ) . ' e ON e.id = l.employee_id';
		if ( $employee_id ) {
			$sql .= $wpdb->prepare( ' WHERE l.employee_id = %d', $employee_id );
		}
		return $wpdb->get_results( $sql . ' ORDER BY l.date_from DESC LIMIT ' . (int) $limit, ARRAY_A ); // phpcs:ignore
	}

	/** Vacation days taken in the current year. */
	public static function vacation_used( $employee_id, $year ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(days) FROM ' . self::t( 'leaves' ) . " WHERE employee_id = %d AND type = 'vacaciones' AND YEAR(date_from) = %d", $employee_id, $year ) ); // phpcs:ignore
	}

	public static function payroll( $period ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'payroll' ) . ' WHERE period = %s', $period ), ARRAY_A ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['employee_id'] ] = $r;
		}
		return $out;
	}

	/** Working days (Mon–Fri) between two dates, both included. */
	public static function workdays( $from, $to ) {
		$a = strtotime( $from );
		$b = strtotime( $to );
		$n = 0;
		for ( $d = $a; $d && $b && $d <= $b; $d += DAY_IN_SECONDS ) {
			if ( (int) gmdate( 'N', $d ) < 6 ) {
				$n++;
			}
		}
		return $n;
	}
}
