<?php
/**
 * Tenants (one per laboratory or clinic), their members and the subscription state.
 *
 * States: trialing → active ⇄ past_due → suspended; canceled when the customer leaves.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Tenants {

	public static function roles() {
		return array(
			'owner'   => 'Propietario',
			'admin'   => 'Administrador',
			'analyst' => 'Analista',
			'viewer'  => 'Solo lectura',
		);
	}

	public static function statuses() {
		return array(
			'trialing'  => 'En prueba',
			'active'    => 'Activa',
			'past_due'  => 'Pago pendiente',
			'suspended' => 'Suspendida',
			'canceled'  => 'Cancelada',
		);
	}

	public static function status_label( $s ) {
		$all = self::statuses();
		return isset( $all[ $s ] ) ? $all[ $s ] : $s;
	}

	public static function get( $id ) {
		return Magen_Cloud_DB::get( 'tenants', $id );
	}

	public static function get_by_uid( $uid ) {
		return Magen_Cloud_DB::get_by( 'tenants', 'uid', $uid );
	}

	/** Create a laboratory account with its owner and the trial plan. */
	public static function create( $name, $owner_id, $data = array() ) {
		$trial = Magen_Cloud_Plans::get( (string) Magen_Cloud::setting( 'trial_plan' ) );
		$days  = $trial ? max( 1, (int) $trial['trial_days'] ) : 14;
		$id    = Magen_Cloud_DB::insert( 'tenants', array(
			'uid'           => Magen_Cloud::uid( 20 ),
			'name'          => sanitize_text_field( $name ),
			'country'       => isset( $data['country'] ) ? strtoupper( substr( sanitize_key( $data['country'] ), 0, 2 ) ) : '',
			'tax_id'        => isset( $data['tax_id'] ) ? sanitize_text_field( $data['tax_id'] ) : '',
			'billing_email' => isset( $data['billing_email'] ) ? sanitize_email( $data['billing_email'] ) : '',
			'plan'          => $trial ? $trial['key'] : 'prueba',
			'status'        => 'trialing',
			'period_start'  => time(),
			'period_end'    => time() + $days * DAY_IN_SECONDS,
			'meta'          => array(),
		) );
		if ( ! $id ) {
			return new WP_Error( 'db', 'No se pudo crear la cuenta.' );
		}
		Magen_Cloud_DB::update( 'tenants', $id, array( 'code' => sprintf( 'LAB-%05d', $id ) ) );
		self::add_member( $id, $owner_id, 'owner' );
		Magen_Cloud_DB::audit( 'tenant_created', $id, $name );
		do_action( 'magen_cloud_tenant_created', $id );
		return $id;
	}

	public static function update( $id, $data ) {
		return Magen_Cloud_DB::update( 'tenants', $id, $data );
	}

	/* ---------- members ---------- */

	public static function add_member( $tenant_id, $user_id, $role ) {
		global $wpdb;
		$role = array_key_exists( $role, self::roles() ) ? $role : 'analyst';
		if ( self::member_role( $tenant_id, $user_id ) ) {
			$wpdb->update( Magen_Cloud_DB::t( 'members' ), array( 'role' => $role ), array( 'tenant_id' => (int) $tenant_id, 'user_id' => (int) $user_id ) );
			return true;
		}
		return (bool) $wpdb->insert( Magen_Cloud_DB::t( 'members' ), array(
			'tenant_id' => (int) $tenant_id,
			'user_id'   => (int) $user_id,
			'role'      => $role,
			'created'   => Magen_Cloud_DB::now(),
		) );
	}

	public static function remove_member( $tenant_id, $user_id ) {
		global $wpdb;
		return $wpdb->delete( Magen_Cloud_DB::t( 'members' ), array( 'tenant_id' => (int) $tenant_id, 'user_id' => (int) $user_id ) );
	}

	public static function members( $tenant_id ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Magen_Cloud_DB::t( 'members' ) . ' WHERE tenant_id = %d ORDER BY id', $tenant_id ), ARRAY_A ); // phpcs:ignore
	}

	public static function member_role( $tenant_id, $user_id ) {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT role FROM ' . Magen_Cloud_DB::t( 'members' ) . ' WHERE tenant_id = %d AND user_id = %d', $tenant_id, $user_id ) ); // phpcs:ignore
	}

	/** Tenants a user belongs to. */
	public static function of_user( $user_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT t.*, m.role AS member_role FROM ' . Magen_Cloud_DB::t( 'tenants' ) . ' t JOIN ' . Magen_Cloud_DB::t( 'members' ) . ' m ON m.tenant_id = t.id WHERE m.user_id = %d ORDER BY t.id', $user_id ), ARRAY_A ); // phpcs:ignore
		return array_map( array( 'Magen_Cloud_DB', 'decode' ), (array) $rows );
	}

	/** Can this role do that? owner > admin > analyst > viewer. */
	public static function role_can( $role, $what ) {
		$rank = array( 'viewer' => 1, 'analyst' => 2, 'admin' => 3, 'owner' => 4 );
		$need = array( 'view' => 1, 'cases' => 2, 'billing' => 3, 'team' => 3, 'keys' => 3, 'settings' => 3, 'delete' => 4 );
		return isset( $rank[ $role ], $need[ $what ] ) && $rank[ $role ] >= $need[ $what ];
	}

	/* ---------- subscription state ---------- */

	/** True while the customer may send new cases. */
	public static function can_use( $t ) {
		return $t && in_array( $t['status'], array( 'trialing', 'active', 'past_due' ), true );
	}

	public static function why_blocked( $t ) {
		if ( ! $t ) {
			return 'Cuenta no encontrada.';
		}
		if ( 'suspended' === $t['status'] ) {
			return 'La cuenta está suspendida por falta de pago. Paga la factura pendiente para reactivarla.';
		}
		if ( 'canceled' === $t['status'] ) {
			return 'La suscripción está cancelada.';
		}
		return '';
	}

	/** Cases left this month (plan cases − used); -1 = unlimited. */
	public static function cases_left( $t ) {
		$limit = (int) Magen_Cloud_Plans::limit( $t, 'cases' );
		if ( $limit <= 0 ) {
			return -1;
		}
		return max( 0, $limit - Magen_Cloud_DB::usage_get( (int) $t['id'], 'cases' ) );
	}

	/**
	 * A paid invoice moves the period forward (or starts the new plan).
	 */
	public static function apply_paid_invoice( $inv ) {
		$t = self::get( (int) $inv['tenant_id'] );
		if ( ! $t || 'case' === $inv['kind'] ) { // A detailed case pays only that case (Magen_Cloud_Detailed::on_paid).
			return;
		}
		$len  = 'year' === $inv['billing_interval'] ? YEAR_IN_SECONDS : 30 * DAY_IN_SECONDS;
		$data = array( 'status' => 'active', 'cancel_at_end' => 0 );
		if ( in_array( $inv['kind'], array( 'new', 'change' ), true ) || in_array( $t['status'], array( 'trialing', 'suspended', 'canceled' ), true ) ) {
			$data['plan']             = $inv['plan'];
			$data['billing_interval'] = $inv['billing_interval'];
			$data['period_start']     = time();
			$data['period_end']       = time() + $len;
		} else {
			$from                 = max( time(), (int) $t['period_end'] );
			$data['period_start'] = $from;
			$data['period_end']   = $from + $len;
		}
		self::update( (int) $t['id'], $data );
		Magen_Cloud_DB::audit( 'subscription_' . $data['status'], (int) $t['id'], $inv['number'] . ' → ' . gmdate( 'Y-m-d', $data['period_end'] ) );
		do_action( 'magen_cloud_subscription_active', (int) $t['id'], $inv );
	}

	public static function set_status( $tenant_id, $status, $why = '' ) {
		self::update( $tenant_id, array( 'status' => $status ) );
		Magen_Cloud_DB::audit( 'tenant_' . $status, $tenant_id, $why );
		do_action( 'magen_cloud_tenant_status', $tenant_id, $status );
	}
}
