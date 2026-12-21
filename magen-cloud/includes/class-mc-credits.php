<?php
/**
 * Analysis credits («análisis») of each laboratory for the analyzers opened from magenfold.com/app/.
 *
 * - Every laboratory has a balance (tenant meta «credits»). An analysis is used when an input reaches the analyzer
 *   (muo, 21-dic: «al cargar un documento o colocar información manual ya descuente un análisis»): each document
 *   loaded, and the first manual entry of a case that has no document. Opening the analyzer costs nothing.
 * - Recharge «auto»: each paid period (renewal, new plan, plan change) puts the balance back to the plan's
 *   «Análisis al mes». Recharge «manual»: the balance only changes when the MAGEN team adds analyses by hand.
 *   Analyses added by hand always add to the balance, in both modes.
 * - Counters: per laboratory, per analyzer and per person, by month (usage table, metrics an, an_<app>, an_u<user>).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Credits {

	public static function init() {
		add_action( 'magen_cloud_subscription_active', array( __CLASS__, 'on_paid' ), 10, 2 );
	}

	/** Monthly analyses of the tenant's plan; 0 or less = unlimited. */
	public static function quota( $t ) {
		return (int) Magen_Cloud_Plans::limit( $t, 'analyses' );
	}

	public static function unlimited( $t ) {
		return self::quota( $t ) <= 0;
	}

	public static function mode( $t ) {
		$m = isset( $t['meta']['recharge'] ) ? (string) $t['meta']['recharge'] : 'auto';
		return 'manual' === $m ? 'manual' : 'auto';
	}

	public static function mode_label( $m ) {
		return 'manual' === $m ? 'Manual (la recarga el equipo MAGEN)' : 'Automática (cada período pagado)';
	}

	/** Analyses left. The first time, the balance starts with the plan quota. -1 = unlimited. */
	public static function balance( $t ) {
		if ( self::unlimited( $t ) ) {
			return -1;
		}
		if ( ! isset( $t['meta']['credits'] ) ) {
			self::set( $t, self::quota( $t ), 'start', 'Saldo inicial del plan' );
			return self::quota( $t );
		}
		return max( 0, (int) $t['meta']['credits'] );
	}

	private static function fresh( $t ) {
		$n = Magen_Cloud_Tenants::get( (int) $t['id'] );
		return $n ? $n : $t;
	}

	private static function set( $t, $value, $kind, $why ) {
		$t                  = self::fresh( $t );
		$meta               = is_array( $t['meta'] ) ? $t['meta'] : array();
		$before             = isset( $meta['credits'] ) ? (int) $meta['credits'] : null;
		$meta['credits']    = max( 0, (int) $value );
		$log                = isset( $meta['credits_log'] ) && is_array( $meta['credits_log'] ) ? $meta['credits_log'] : array();
		array_unshift( $log, array( 'at' => time(), 'kind' => $kind, 'from' => $before, 'to' => $meta['credits'], 'by' => get_current_user_id(), 'why' => (string) $why ) );
		$meta['credits_log'] = array_slice( $log, 0, 50 );
		Magen_Cloud_Tenants::update( (int) $t['id'], array( 'meta' => $meta ) );
		Magen_Cloud_DB::audit( 'credits_' . $kind, (int) $t['id'], ( null === $before ? '—' : $before ) . ' → ' . $meta['credits'] . ( $why ? ' · ' . $why : '' ) );
		return $meta['credits'];
	}

	public static function set_mode( $t, $mode ) {
		$t              = self::fresh( $t );
		$meta           = is_array( $t['meta'] ) ? $t['meta'] : array();
		$meta['recharge'] = 'manual' === $mode ? 'manual' : 'auto';
		Magen_Cloud_Tenants::update( (int) $t['id'], array( 'meta' => $meta ) );
		Magen_Cloud_DB::audit( 'credits_mode', (int) $t['id'], $meta['recharge'] );
	}

	/** Manual recharge by the MAGEN team: adds $qty (can be negative to correct a mistake). */
	public static function add( $t, $qty, $why = '' ) {
		$cur = self::balance( $t );
		if ( $cur < 0 ) {
			return -1;
		}
		return self::set( $t, $cur + (int) $qty, 'manual', $why ? $why : 'Recarga manual' );
	}

	/** Automatic recharge: a paid period puts the balance back to the plan quota. */
	public static function on_paid( $tenant_id, $inv ) {
		$t = Magen_Cloud_Tenants::get( (int) $tenant_id );
		if ( ! $t || self::unlimited( $t ) || 'auto' !== self::mode( $t ) ) {
			return;
		}
		self::set( $t, self::quota( $t ), 'auto', 'Período pagado ' . ( $inv['number'] ?? '' ) );
	}

	/**
	 * Uses one analysis. Returns the new balance (-1 = unlimited) or WP_Error when there is none left.
	 */
	public static function consume( $t, $user_id, $app, $kind = 'doc' ) {
		$bal = self::balance( $t );
		if ( 0 === $bal ) {
			return new WP_Error( 'magen_credits', 'Tu laboratorio no tiene análisis disponibles. ' . ( 'auto' === self::mode( $t ) ? 'Se recargan con el próximo período pagado, o pide una recarga al equipo MAGEN.' : 'Pide una recarga al equipo MAGEN.' ) );
		}
		if ( $bal > 0 ) {
			$t    = self::fresh( $t );
			$meta = is_array( $t['meta'] ) ? $t['meta'] : array();
			$meta['credits'] = max( 0, (int) $meta['credits'] - 1 );
			Magen_Cloud_Tenants::update( (int) $t['id'], array( 'meta' => $meta ) );
			$bal = $meta['credits'];
		}
		$tid = (int) $t['id'];
		Magen_Cloud_DB::usage_add( $tid, 'an' );
		Magen_Cloud_DB::usage_add( $tid, 'an_' . sanitize_key( $app ) );
		Magen_Cloud_DB::usage_add( $tid, 'an_u' . (int) $user_id );
		Magen_Cloud_DB::audit( 'analysis_' . sanitize_key( $kind ), $tid, $app . ' · quedan ' . ( $bal < 0 ? '∞' : $bal ) );
		return $bal;
	}

	/** Counters of one month: total, per analyzer and per person. */
	public static function counters( $t, $period = '' ) {
		$tid = (int) $t['id'];
		$out = array( 'total' => Magen_Cloud_DB::usage_get( $tid, 'an', $period ), 'apps' => array(), 'people' => array() );
		foreach ( array_keys( Magen_Cloud_Mirror::apps() ) as $a ) {
			$out['apps'][ $a ] = Magen_Cloud_DB::usage_get( $tid, 'an_' . $a, $period );
		}
		foreach ( Magen_Cloud_Tenants::members( $tid ) as $m ) {
			$u                 = get_userdata( (int) $m['user_id'] );
			$out['people'][]   = array( 'id' => (int) $m['user_id'], 'name' => $u ? $u->display_name : '#' . $m['user_id'], 'email' => $u ? $u->user_email : '', 'role' => $m['role'], 'n' => Magen_Cloud_DB::usage_get( $tid, 'an_u' . (int) $m['user_id'], $period ) );
		}
		return $out;
	}
}
