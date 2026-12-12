<?php
/**
 * Client account actions from the hub: suspend / restore, anonymize (keeps the legal and accounting record),
 * delete with or without the case files. One client or many at once. Every action is audited and sent to the
 * portal as a signed event, so the account changes on both sites.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_Clients {

	/** op => array( label, capability, word the user must type, or '' ). */
	public static function ops() {
		return array(
			'suspend'   => array( 'Suspender acceso', apply_filters( 'magen_hub_clients_cap', Magen_Hub::CAP ), '' ),
			'restore'   => array( 'Reactivar', apply_filters( 'magen_hub_clients_cap', Magen_Hub::CAP ), '' ),
			'anonymize' => array( 'Anonimizar', 'manage_options', 'ANONIMIZAR' ),
			'delete'    => array( 'Eliminar definitivamente', 'manage_options', 'ELIMINAR' ),
		);
	}

	/** Operations the current user may run. */
	public static function allowed_ops() {
		$out = array();
		foreach ( self::ops() as $k => $o ) {
			if ( current_user_can( $o[1] ) || current_user_can( 'manage_options' ) ) {
				$out[ $k ] = $o;
			}
		}
		return $out;
	}

	public static function can_any() {
		return (bool) self::allowed_ops();
	}

	public static function init() {
		add_action( 'admin_post_magen_hub_clients', array( __CLASS__, 'handle' ) );
	}

	public static function state_label( $s ) {
		$m = array( '' => 'Activo', 'suspendido' => 'Suspendido', 'anonimizado' => 'Anonimizado' );
		return isset( $m[ $s ] ) ? $m[ $s ] : $s;
	}

	private static function back( $msg, $ok ) {
		$to = isset( $_POST['_mh_back'] ) ? esc_url_raw( wp_unslash( $_POST['_mh_back'] ) ) : ''; // phpcs:ignore
		if ( ! $to || ! Magen_Hub_Console::back_ok( $to ) ) {
			$to = Magen_Hub_Console::url( array( 'v' => 'clientes' ) );
		}
		wp_safe_redirect( add_query_arg( array( 'magen_msg' => rawurlencode( $msg ), 'magen_ok' => $ok ? 1 : 0 ), remove_query_arg( array( 'magen_msg', 'magen_ok' ), $to ) ) );
		exit;
	}

	public static function handle() {
		if ( ! self::can_any() || ! check_admin_referer( 'magen_hub_clients' ) ) {
			wp_die( 'No autorizado.', 'MAGEN Hub', array( 'response' => 403 ) );
		}
		$in  = wp_unslash( $_POST ); // phpcs:ignore
		$op  = isset( $in['op'] ) ? sanitize_key( $in['op'] ) : '';
		$ops = self::ops();
		if ( ! isset( $ops[ $op ] ) ) {
			self::back( 'Elige qué hacer con los clientes marcados.', false );
		}
		if ( ! current_user_can( $ops[ $op ][1] ) && ! current_user_can( 'manage_options' ) ) {
			self::back( 'Solo un administrador puede ' . strtolower( $ops[ $op ][0] ) . ' clientes.', false );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) ( isset( $in['client_ids'] ) ? $in['client_ids'] : array() ) ) ) ) );
		if ( ! $ids ) {
			self::back( 'Marca al menos un cliente.', false );
		}
		$word = $ops[ $op ][2];
		if ( $word && strtoupper( trim( (string) ( isset( $in['confirm_word'] ) ? $in['confirm_word'] : '' ) ) ) !== $word ) {
			self::back( 'Para confirmar, escribe ' . $word . ' en la casilla de confirmación.', false );
		}
		$note         = isset( $in['note'] ) ? sanitize_text_field( $in['note'] ) : '';
		$delete_files = ! empty( $in['delete_files'] );
		$done         = 0;
		$skipped      = 0;
		foreach ( $ids as $id ) {
			$c = Magen_Hub_DB::client( $id );
			if ( ! $c ) {
				continue;
			}
			$ok = self::apply( $c, $op, $delete_files, $note );
			$ok ? $done++ : $skipped++;
		}
		$msg = sprintf( '%s: %d cliente(s).', $ops[ $op ][0], $done ) . ( $skipped ? sprintf( ' %d no se cambiaron (por ejemplo, una cuenta anonimizada no se reactiva).', $skipped ) : '' ) . ( in_array( $op, array( 'delete', 'anonymize' ), true ) ? ' El portal se actualiza en segundos; revisa la cola de envíos si algo queda pendiente.' : '' );
		if ( 'delete' === $op && 1 === count( $ids ) && $done && isset( $in['_mh_list'] ) ) {
			$_POST['_mh_back'] = esc_url_raw( $in['_mh_list'] );
		}
		self::back( $msg, $done > 0 );
	}

	/** @return bool whether something changed. */
	public static function apply( $c, $op, $delete_files = true, $note = '', $notify_portal = true ) {
		global $wpdb;
		$t     = Magen_Hub_DB::t( 'clients' );
		$state = (string) ( $c['state'] ?? '' );
		$reqs  = Magen_Hub_DB::query( array( 'client_id' => $c['id'] ) );
		$extra = $note ? ' · motivo: ' . $note : '';
		switch ( $op ) {
			case 'suspend':
				if ( '' !== $state ) {
					return false;
				}
				$wpdb->update( $t, array( 'state' => 'suspendido', 'state_note' => $note ), array( 'id' => $c['id'] ) );
				Magen_Hub_DB::audit( 'client_suspended', 0, 'Cliente #' . $c['id'] . $extra );
				break;
			case 'restore':
				if ( 'suspendido' !== $state ) {
					return false;
				}
				$wpdb->update( $t, array( 'state' => '', 'state_note' => '' ), array( 'id' => $c['id'] ) );
				Magen_Hub_DB::audit( 'client_restored', 0, 'Cliente #' . $c['id'] . $extra );
				break;
			case 'anonymize':
				if ( 'anonimizado' === $state ) {
					return false;
				}
				foreach ( $reqs as $r ) {
					$r     = self::purge_files( $r );
					$files = $r['files'];
					foreach ( $files as $i => $f ) {
						$files[ $i ]['name'] = 'archivo-' . ( $i + 1 ) . ( ! empty( $f['ext'] ) ? '.' . $f['ext'] : '' );
					}
					$pay = $r['payment'];
					unset( $pay['holder'] );
					$pays = $r['payments'];
					foreach ( $pays as $i => $x ) {
						unset( $pays[ $i ]['holder'] );
					}
					$rep = $r['report'];
					if ( ! empty( $rep['name'] ) ) {
						$rep['name'] = 'informe-' . $r['code'] . '.pdf';
					}
					Magen_Hub_DB::update( $r['id'], array( 'files' => $files, 'payment' => $pay, 'payments' => $pays, 'report' => $rep, 'notes' => '' ) );
				}
				$legal = (array) $c['legal'];
				foreach ( $legal as $k => $l ) {
					unset( $legal[ $k ]['ip'], $legal[ $k ]['ua'] );
				}
				$wpdb->update( $t, array(
					'name'       => 'Cliente anonimizado #' . $c['id'],
					'email'      => 'anon-' . $c['id'] . '@anonimizado.invalid',
					'phone'      => '',
					'document'   => '',
					'legal'      => wp_json_encode( $legal ),
					'state'      => 'anonimizado',
					'state_note' => $note,
					'updated'    => current_time( 'mysql', true ),
				), array( 'id' => $c['id'] ) );
				Magen_Hub_DB::audit( 'client_anonymized', 0, 'Cliente #' . $c['id'] . ' · ' . count( $reqs ) . ' solicitud(es) conservadas sin datos personales, archivos borrados' . $extra );
				break;
			case 'delete':
				$kept = array();
				foreach ( $reqs as $r ) {
					if ( $delete_files ) {
						self::purge_files( $r );
					} else {
						$kept[] = $r['code'] . ' → ' . preg_replace( '/[^a-z0-9]/', '', $r['uid'] );
					}
					$wpdb->delete( Magen_Hub_DB::t( 'requests' ), array( 'id' => $r['id'] ) );
				}
				$wpdb->delete( $t, array( 'id' => $c['id'] ) );
				Magen_Hub_DB::audit( 'client_deleted', 0, 'Cliente #' . $c['id'] . ' · ' . count( $reqs ) . ' solicitud(es) borradas · ' . ( $delete_files ? 'archivos borrados' : 'archivos conservados en la carpeta privada: ' . implode( ', ', $kept ) ) . $extra );
				break;
			default:
				return false;
		}
		if ( $notify_portal && (int) $c['portal_user_id'] ) {
			Magen_Hub_API::enqueue( '/magen-portal/v1/events', array(
				'type'           => 'client',
				'op'             => $op,
				'portal_user_id' => (int) $c['portal_user_id'],
				'delete_files'   => $delete_files ? 1 : 0,
			) );
		}
		return true;
	}

	/** Delete every stored file of a request in the hub and return the request with the paths emptied. */
	public static function purge_files( $r ) {
		$files = (array) $r['files'];
		foreach ( $files as $i => $f ) {
			Magen_Hub_Storage::delete_file( isset( $f['path'] ) ? $f['path'] : '' );
			$files[ $i ]['path']    = '';
			$files[ $i ]['deleted'] = empty( $f['deleted'] ) ? time() : $f['deleted'];
		}
		$pay = (array) $r['payment'];
		if ( ! empty( $pay['receipt']['path'] ) ) {
			Magen_Hub_Storage::delete_file( $pay['receipt']['path'] );
			$pay['receipt']['path'] = '';
		}
		$pays = (array) $r['payments'];
		foreach ( $pays as $i => $x ) {
			if ( ! empty( $x['receipt']['path'] ) ) {
				Magen_Hub_Storage::delete_file( $x['receipt']['path'] );
				$pays[ $i ]['receipt']['path'] = '';
			}
		}
		$rep = (array) $r['report'];
		if ( ! empty( $rep['path'] ) ) {
			Magen_Hub_Storage::delete_file( $rep['path'] );
			$rep['path'] = '';
		}
		foreach ( (array) ( isset( $rep['proteins'] ) ? $rep['proteins'] : array() ) as $pr ) {
			Magen_Hub_Storage::delete_file( $pr['path'] );
		}
		$rep['proteins'] = array();
		$dir = Magen_Hub_Storage::dir() . '/' . preg_replace( '/[^a-z0-9]/', '', (string) $r['uid'] );
		if ( is_dir( $dir ) ) {
			foreach ( (array) glob( $dir . '/index.php' ) as $left ) {
				@unlink( $left ); // phpcs:ignore
			}
			@rmdir( $dir ); // phpcs:ignore
		}
		$r['files']    = $files;
		$r['payment']  = $pay;
		$r['payments'] = $pays;
		$r['report']   = $rep;
		return $r;
	}
}
