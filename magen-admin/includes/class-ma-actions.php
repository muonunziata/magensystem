<?php
/**
 * Form handlers (admin-post) of MAGEN Admin. Each one checks the area capability and a nonce,
 * writes to the portal audit log and goes back to the panel page it came from.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Admin_Actions {

	/** action => capability ('admin' = WordPress administrators only). */
	public static function actions() {
		return array(
			'pay_approve'     => 'magen_adm_pagos',
			'pay_reject'      => 'magen_adm_pagos',
			'accounts'        => 'magen_adm_clientes',
			'ledger_add'      => 'magen_adm_contabilidad',
			'ledger_delete'   => 'magen_adm_contabilidad',
			'rate_save'       => 'magen_adm_contabilidad',
			'close_month'     => 'magen_adm_contabilidad',
			'reopen_month'    => 'admin',
			'import_payments' => 'magen_adm_contabilidad',
			'export'          => 'magen_adm_contabilidad',
			'emp_save'        => 'admin',
			'leave_add'       => 'admin',
			'leave_delete'    => 'admin',
			'payroll_save'    => 'admin',
			'payroll_pay'     => 'admin',
			'team_add'        => 'admin',
			'team_role'       => 'admin',
			'settings_save'   => 'admin',
		);
	}

	/** Account operations: label, capability, word to type. */
	public static function account_ops() {
		return array(
			'approve'   => array( 'Aprobar registro', 'magen_adm_clientes', '' ),
			'reject'    => array( 'Rechazar registro (borra la cuenta)', 'magen_adm_clientes', 'RECHAZAR' ),
			'suspend'   => array( 'Suspender acceso', 'magen_adm_clientes', '' ),
			'restore'   => array( 'Reactivar', 'magen_adm_clientes', '' ),
			'anonymize' => array( 'Anonimizar', 'manage_options', 'ANONIMIZAR' ),
			'delete'    => array( 'Eliminar definitivamente', 'manage_options', 'ELIMINAR' ),
		);
	}

	public static function allowed_account_ops() {
		$out = array();
		foreach ( self::account_ops() as $k => $o ) {
			if ( current_user_can( $o[1] ) || current_user_can( 'manage_options' ) ) {
				$out[ $k ] = $o;
			}
		}
		return $out;
	}

	public static function init() {
		foreach ( array_keys( self::actions() ) as $a ) {
			add_action( 'admin_post_magen_admin_' . $a, function () use ( $a ) {
				Magen_Admin_Actions::run( $a );
			} );
		}
	}

	public static function form_open( $action, $extra = '', $multipart = false ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $multipart ? ' enctype="multipart/form-data"' : '' ) . ' ' . $extra . '>'
			. '<input type="hidden" name="action" value="magen_admin_' . esc_attr( $action ) . '">'
			. wp_nonce_field( 'magen_admin_' . $action, '_wpnonce', true, false )
			. '<input type="hidden" name="_ma_back" value="' . esc_attr( Magen_Admin_Panel::here() ) . '">';
	}

	public static function run( $a ) {
		$cap = self::actions()[ $a ];
		$ok  = 'admin' === $cap ? current_user_can( 'manage_options' ) : ( current_user_can( $cap ) || current_user_can( 'manage_options' ) );
		$nonce_ok = 'export' === $a ? wp_verify_nonce( isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '', 'magen_admin_export' ) : check_admin_referer( 'magen_admin_' . $a ); // phpcs:ignore
		if ( ! $ok || ! $nonce_ok ) {
			wp_die( 'No autorizado.', 'MAGEN Admin', array( 'response' => 403 ) );
		}
		call_user_func( array( __CLASS__, 'do_' . $a ), wp_unslash( $_POST ) ); // phpcs:ignore
	}

	private static function back( $msg, $ok = true, $to = '' ) {
		$back = $to ? $to : ( isset( $_POST['_ma_back'] ) ? esc_url_raw( wp_unslash( $_POST['_ma_back'] ) ) : '' ); // phpcs:ignore
		if ( ! $back || 0 !== strpos( $back, Magen_Admin_Panel::url() ) ) {
			$back = Magen_Admin_Panel::url();
		}
		wp_safe_redirect( add_query_arg( array( 'ma_msg' => rawurlencode( $msg ), 'ma_ok' => $ok ? 1 : 0 ), remove_query_arg( array( 'ma_msg', 'ma_ok' ), $back ) ) );
		exit;
	}

	private static function audit( $action, $detail, $request_id = 0 ) {
		Magen_Portal_DB::audit( 'adm_' . $action, $request_id, $detail );
	}

	private static function day( $v ) {
		$v = sanitize_text_field( (string) $v );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : wp_date( 'Y-m-d' );
	}

	private static function period( $v ) {
		$v = sanitize_text_field( (string) $v );
		return preg_match( '/^\d{4}-\d{2}$/', $v ) ? $v : wp_date( 'Y-m' );
	}

	private static function num( $v ) {
		$v = str_replace( ' ', '', (string) $v );
		if ( preg_match( '/,\d{1,2}$/', $v ) ) {
			$v = str_replace( array( '.', ',' ), array( '', '.' ), $v );
		} else {
			$v = str_replace( ',', '', $v );
		}
		return round( (float) $v, 2 );
	}

	/* ---------- payments ---------- */

	private static function do_pay_approve( $in ) {
		$r = Magen_Portal_DB::get( absint( $in['request_id'] ?? 0 ) );
		if ( ! $r || ! Magen_Portal_API::approve_payment( $r ) ) {
			self::back( 'Ese pago ya estaba resuelto.', false );
		}
		self::back( 'Pago aprobado: el cliente ve «En análisis», recibió un correo y el caso pasó al hub operativo. El ingreso quedó en contabilidad.' );
	}

	private static function do_pay_reject( $in ) {
		$r      = Magen_Portal_DB::get( absint( $in['request_id'] ?? 0 ) );
		$reason = sanitize_textarea_field( (string) ( $in['reason'] ?? '' ) );
		if ( '' === trim( $reason ) ) {
			self::back( 'Escribe el motivo para el cliente.', false );
		}
		if ( ! $r || ! Magen_Portal_API::reject_payment( $r, $reason ) ) {
			self::back( 'Solo se puede marcar «No verificado» un pago en verificación.', false );
		}
		self::back( 'Pago marcado como no verificado. El cliente recibió el motivo y puede subir otro comprobante.' );
	}

	/* ---------- client accounts ---------- */

	private static function do_accounts( $in ) {
		$op  = sanitize_key( (string) ( $in['op'] ?? '' ) );
		$ops = self::allowed_account_ops();
		if ( ! isset( $ops[ $op ] ) ) {
			self::back( 'Elige una acción que tu rol pueda hacer.', false );
		}
		$word = $ops[ $op ][2];
		if ( $word && strtoupper( trim( (string) ( $in['confirm_word'] ?? '' ) ) ) !== $word ) {
			self::back( 'Para confirmar, escribe ' . $word . ' en la casilla de confirmación.', false );
		}
		$ids   = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $in['user_ids'] ?? array() ) ) ) ) );
		$note  = sanitize_text_field( (string) ( $in['note'] ?? '' ) );
		$files = ! empty( $in['delete_files'] );
		if ( ! $ids ) {
			self::back( 'Marca al menos un cliente.', false );
		}
		$done = 0;
		$skip = 0;
		foreach ( $ids as $id ) {
			$u     = get_userdata( $id );
			$state = $u ? Magen_Portal_Accounts::state( $id ) : '';
			$valid = $u && in_array( Magen_Portal::ROLE, (array) $u->roles, true ) && (
				( in_array( $op, array( 'approve', 'reject' ), true ) && 'pendiente' === $state ) ||
				( 'suspend' === $op && in_array( $state, array( '', 'pendiente' ), true ) ) ||
				( 'restore' === $op && 'suspendido' === $state ) ||
				( 'anonymize' === $op && 'anonimizado' !== $state ) ||
				'delete' === $op );
			if ( ! $valid ) {
				$skip++;
				continue;
			}
			$res = Magen_Portal_Accounts::apply( array( 'op' => $op, 'portal_user_id' => $id, 'delete_files' => $files, 'source' => 'desde MAGEN Admin' . ( $note ? ' · motivo: ' . $note : '' ) ) );
			if ( is_wp_error( $res ) ) {
				$skip++;
				continue;
			}
			if ( in_array( $op, array( 'suspend', 'restore', 'anonymize', 'delete' ), true ) ) {
				Magen_Portal_API::push_account( $op, $id, $files );
			}
			$done++;
		}
		$msg = sprintf( '%s: %d cliente(s).', $ops[ $op ][0], $done ) . ( $skip ? sprintf( ' %d no se cambiaron (no estaban en un estado que lo permita).', $skip ) : '' );
		$to  = ( in_array( $op, array( 'delete', 'reject' ), true ) && ! empty( $in['_ma_list'] ) ) ? esc_url_raw( $in['_ma_list'] ) : '';
		self::back( $msg, $done > 0, $to );
	}

	/* ---------- accounting ---------- */

	private static function do_ledger_add( $in ) {
		$day = self::day( $in['day'] ?? '' );
		if ( Magen_Admin_DB::is_closed( $day ) ) {
			self::back( 'Ese mes está cerrado. Elige una fecha de un mes abierto.', false );
		}
		$amount = self::num( $in['amount'] ?? 0 );
		if ( $amount <= 0 ) {
			self::back( 'Escribe un monto mayor que cero.', false );
		}
		$cur = strtoupper( sanitize_key( (string) ( $in['currency'] ?? 'USD' ) ) );
		if ( 'VES' === $cur && Magen_Admin_DB::rate_for( $day ) <= 0 ) {
			self::back( 'Falta la tasa Bs/USD de esa fecha. Regístrala primero.', false );
		}
		$id = Magen_Admin_DB::add_movement( array(
			'day'         => $day,
			'type'        => 'gasto' === ( $in['type'] ?? '' ) ? 'gasto' : 'ingreso',
			'category'    => sanitize_text_field( (string) ( $in['category'] ?? '' ) ),
			'description' => sanitize_text_field( (string) ( $in['description'] ?? '' ) ),
			'amount'      => $amount,
			'currency'    => $cur,
			'method'      => sanitize_text_field( (string) ( $in['method'] ?? '' ) ),
			'reference'   => sanitize_text_field( (string) ( $in['reference'] ?? '' ) ),
		) );
		self::audit( 'ledger_add', '#' . $id . ' ' . ( $in['type'] ?? '' ) . ' ' . $amount . ' ' . $cur );
		self::back( 'Movimiento registrado.' );
	}

	private static function do_ledger_delete( $in ) {
		global $wpdb;
		$t = Magen_Admin_DB::t( 'ledger' );
		$m = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", absint( $in['id'] ?? 0 ) ), ARRAY_A ); // phpcs:ignore
		if ( ! $m || Magen_Admin_DB::is_closed( $m['day'] ) ) {
			self::back( 'No se puede borrar: el movimiento no existe o su mes está cerrado.', false );
		}
		$wpdb->delete( $t, array( 'id' => $m['id'] ) );
		self::audit( 'ledger_delete', '#' . $m['id'] . ' ' . $m['type'] . ' ' . $m['amount'] . ' ' . $m['currency'] . ' · ' . $m['description'] );
		self::back( 'Movimiento borrado.' );
	}

	private static function do_rate_save( $in ) {
		global $wpdb;
		$rate = self::num( $in['rate'] ?? 0 );
		$day  = self::day( $in['day'] ?? '' );
		if ( $rate <= 0 ) {
			self::back( 'Escribe la tasa (bolívares por 1 USD).', false );
		}
		$wpdb->replace( Magen_Admin_DB::t( 'rates' ), array( 'day' => $day, 'rate' => $rate, 'note' => sanitize_text_field( (string) ( $in['note'] ?? '' ) ), 'created_by' => get_current_user_id() ) );
		self::audit( 'rate', $day . ' = ' . $rate );
		self::back( sprintf( 'Tasa del %s guardada: %s Bs por 1 USD.', $day, number_format_i18n( $rate, 2 ) ) );
	}

	private static function do_close_month( $in ) {
		global $wpdb;
		$p = self::period( $in['period'] ?? '' );
		if ( $p >= wp_date( 'Y-m' ) ) {
			self::back( 'Solo se pueden cerrar meses que ya terminaron.', false );
		}
		$t = Magen_Admin_DB::totals( $p );
		$wpdb->replace( Magen_Admin_DB::t( 'closings' ), array( 'period' => $p, 'income_usd' => $t['ingreso'], 'expense_usd' => $t['gasto'], 'closed_by' => get_current_user_id(), 'closed_at' => current_time( 'mysql', true ) ) );
		self::audit( 'close', $p . ' ingresos ' . $t['ingreso'] . ' gastos ' . $t['gasto'] );
		self::back( 'Mes ' . $p . ' cerrado. Sus movimientos ya no se pueden cambiar.' );
	}

	private static function do_reopen_month( $in ) {
		global $wpdb;
		$p = self::period( $in['period'] ?? '' );
		$wpdb->delete( Magen_Admin_DB::t( 'closings' ), array( 'period' => $p ) );
		self::audit( 'reopen', $p );
		self::back( 'Mes ' . $p . ' reabierto.' );
	}

	private static function do_import_payments( $in ) {
		$n = 0;
		foreach ( array( 'en_analisis', 'listo' ) as $st ) {
			foreach ( Magen_Portal_DB::query( array( 'status' => $st ) ) as $r ) {
				$n += Magen_Admin_DB::income_from_payment( $r ) ? 1 : 0; // Every case in analysis or ready was paid.
			}
		}
		self::audit( 'import_payments', $n . ' ingreso(s)' );
		self::back( $n ? sprintf( '%d pago(s) aprobados antes se registraron como ingresos.', $n ) : 'No había pagos aprobados sin registrar.' );
	}

	/** CSV for Excel (UTF-8 with BOM, «;» and decimal comma). */
	private static function do_export( $in ) {
		$p    = self::period( isset( $_GET['period'] ) ? wp_unslash( $_GET['period'] ) : '' ); // phpcs:ignore
		$kind = isset( $_GET['kind'] ) && 'pagos' === $_GET['kind'] ? 'pagos' : 'libro'; // phpcs:ignore
		$f    = function ( $n ) {
			return number_format( (float) $n, 2, ',', '' );
		};
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="magen-' . $kind . '-' . $p . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		if ( 'libro' === $kind ) {
			fputcsv( $out, array( 'Fecha', 'Tipo', 'Categoría', 'Descripción', 'Monto', 'Moneda', 'Tasa', 'Monto USD', 'Método', 'Referencia', 'Origen' ), ';' );
			foreach ( array_reverse( Magen_Admin_DB::movements( $p ) ) as $m ) {
				fputcsv( $out, array( $m['day'], $m['type'], $m['category'], $m['description'], $f( $m['amount'] ), $m['currency'], $f( $m['rate'] ), $f( $m['amount_usd'] ), $m['method'], $m['reference'], $m['source'] ), ';' );
			}
		} else {
			fputcsv( $out, array( 'Solicitud', 'Cliente', 'Estudio', 'Método', 'Referencia', 'Monto', 'Fecha del pago', 'Resultado', 'Revisado' ), ';' );
			foreach ( Magen_Portal_DB::query() as $r ) {
				$pay = (array) $r['payment'];
				$at  = ! empty( $pay['at'] ) ? wp_date( 'Y-m', (int) $pay['at'] ) : substr( $r['created'], 0, 7 );
				if ( $at !== $p ) {
					continue;
				}
				$u = get_userdata( (int) $r['user_id'] );
				fputcsv( $out, array( $r['code'], $u ? $u->display_name : '', $r['study_label'], $pay['method_label'] ?? '', $pay['reference'] ?? '', $pay['amount'] ?? '', $pay['date'] ?? '', $pay['result'] ?? 'por conciliar', ! empty( $pay['at_rev'] ) ? wp_date( 'Y-m-d H:i', (int) $pay['at_rev'] ) : '' ), ';' );
			}
		}
		fclose( $out ); // phpcs:ignore
		exit;
	}

	/* ---------- RRHH ---------- */

	private static function do_emp_save( $in ) {
		global $wpdb;
		$id  = absint( $in['id'] ?? 0 );
		$row = array(
			'name'          => sanitize_text_field( (string) ( $in['name'] ?? '' ) ),
			'document'      => sanitize_text_field( (string) ( $in['document'] ?? '' ) ),
			'position'      => sanitize_text_field( (string) ( $in['position'] ?? '' ) ),
			'area'          => sanitize_text_field( (string) ( $in['area'] ?? '' ) ),
			'email'         => sanitize_email( (string) ( $in['email'] ?? '' ) ),
			'phone'         => sanitize_text_field( (string) ( $in['phone'] ?? '' ) ),
			'start_date'    => self::day( $in['start_date'] ?? '' ),
			'salary'        => self::num( $in['salary'] ?? 0 ),
			'currency'      => strtoupper( sanitize_key( (string) ( $in['currency'] ?? 'USD' ) ) ),
			'vacation_days' => max( 0, (int) ( $in['vacation_days'] ?? 15 ) ),
			'status'        => 'inactivo' === ( $in['status'] ?? '' ) ? 'inactivo' : 'activo',
			'notes'         => sanitize_textarea_field( (string) ( $in['notes'] ?? '' ) ),
		);
		if ( '' === $row['name'] ) {
			self::back( 'Escribe el nombre del empleado.', false );
		}
		if ( $id ) {
			$wpdb->update( Magen_Admin_DB::t( 'employees' ), $row, array( 'id' => $id ) );
		} else {
			$row['created'] = current_time( 'mysql', true );
			$wpdb->insert( Magen_Admin_DB::t( 'employees' ), $row );
			$id = (int) $wpdb->insert_id;
		}
		self::audit( 'emp_save', 'Empleado #' . $id );
		self::back( 'Ficha guardada.', true, Magen_Admin_Panel::url( array( 'v' => 'rrhh', 'emp' => $id ) ) );
	}

	private static function do_leave_add( $in ) {
		global $wpdb;
		$emp  = absint( $in['employee_id'] ?? 0 );
		$from = self::day( $in['date_from'] ?? '' );
		$to   = self::day( $in['date_to'] ?? '' );
		if ( ! Magen_Admin_DB::employee( $emp ) || $to < $from ) {
			self::back( 'Revisa el empleado y las fechas.', false );
		}
		$type = in_array( $in['type'] ?? '', array( 'vacaciones', 'permiso', 'reposo' ), true ) ? $in['type'] : 'vacaciones';
		$days = Magen_Admin_DB::workdays( $from, $to );
		$wpdb->insert( Magen_Admin_DB::t( 'leaves' ), array( 'employee_id' => $emp, 'type' => $type, 'date_from' => $from, 'date_to' => $to, 'days' => $days, 'note' => sanitize_text_field( (string) ( $in['note'] ?? '' ) ), 'created' => current_time( 'mysql', true ) ) );
		self::audit( 'leave_add', 'Empleado #' . $emp . ' ' . $type . ' ' . $from . '→' . $to );
		$label = array( 'vacaciones' => 'Vacaciones registradas', 'permiso' => 'Permiso registrado', 'reposo' => 'Reposo registrado' );
		self::back( sprintf( '%s: %d día(s) hábiles.', $label[ $type ], $days ) );
	}

	private static function do_leave_delete( $in ) {
		global $wpdb;
		$wpdb->delete( Magen_Admin_DB::t( 'leaves' ), array( 'id' => absint( $in['id'] ?? 0 ) ) );
		self::audit( 'leave_delete', '#' . absint( $in['id'] ?? 0 ) );
		self::back( 'Registro borrado.' );
	}

	private static function do_payroll_save( $in ) {
		global $wpdb;
		$p = self::period( $in['period'] ?? '' );
		if ( Magen_Admin_DB::is_closed( $p . '-01' ) ) {
			self::back( 'Ese mes está cerrado.', false );
		}
		$have = Magen_Admin_DB::payroll( $p );
		foreach ( Magen_Admin_DB::employees( 'activo' ) as $e ) {
			$eid = (int) $e['id'];
			if ( ! empty( $have[ $eid ]['paid_at'] ) ) {
				continue;
			}
			$row  = (array) ( $in['rows'][ $eid ] ?? array() );
			$base = isset( $row['base'] ) ? self::num( $row['base'] ) : (float) $e['salary'];
			$bon  = self::num( $row['bonus'] ?? 0 );
			$ded  = self::num( $row['deductions'] ?? 0 );
			$data = array( 'period' => $p, 'employee_id' => $eid, 'base' => $base, 'bonus' => $bon, 'deductions' => $ded, 'net' => round( $base + $bon - $ded, 2 ), 'currency' => $e['currency'] );
			if ( isset( $have[ $eid ] ) ) {
				$wpdb->update( Magen_Admin_DB::t( 'payroll' ), $data, array( 'id' => $have[ $eid ]['id'] ) );
			} else {
				$wpdb->insert( Magen_Admin_DB::t( 'payroll' ), $data );
			}
		}
		self::audit( 'payroll_save', $p );
		self::back( 'Nómina de ' . $p . ' guardada.' );
	}

	private static function do_payroll_pay( $in ) {
		global $wpdb;
		$p = self::period( $in['period'] ?? '' );
		if ( Magen_Admin_DB::is_closed( $p . '-01' ) ) {
			self::back( 'Ese mes está cerrado.', false );
		}
		$day = min( wp_date( 'Y-m-d' ), wp_date( 'Y-m-t', strtotime( $p . '-01' ) ) );
		$n   = 0;
		foreach ( Magen_Admin_DB::payroll( $p ) as $eid => $row ) {
			if ( ! empty( $row['paid_at'] ) || (float) $row['net'] <= 0 ) {
				continue;
			}
			if ( 'VES' === $row['currency'] && Magen_Admin_DB::rate_for( $day ) <= 0 ) {
				self::back( 'Falta la tasa Bs/USD para registrar la nómina en bolívares.', false );
			}
			$e   = Magen_Admin_DB::employee( $eid );
			$lid = Magen_Admin_DB::add_movement( array( 'day' => $day, 'type' => 'gasto', 'category' => 'Nómina', 'description' => 'Nómina ' . $p . ' · ' . ( $e ? $e['name'] : '#' . $eid ), 'amount' => $row['net'], 'currency' => $row['currency'], 'source' => 'nomina' ) );
			$wpdb->update( Magen_Admin_DB::t( 'payroll' ), array( 'paid_at' => current_time( 'mysql', true ), 'ledger_id' => $lid ), array( 'id' => $row['id'] ) );
			$n++;
		}
		self::audit( 'payroll_pay', $p . ' · ' . $n );
		self::back( $n ? sprintf( 'Nómina pagada: %d pago(s) registrados como gasto en contabilidad.', $n ) : 'No había pagos pendientes. Guarda primero la nómina.', $n > 0 );
	}

	/* ---------- team and settings ---------- */

	private static function do_team_add( $in ) {
		$email = sanitize_email( (string) ( $in['email'] ?? '' ) );
		$role  = sanitize_key( (string) ( $in['role'] ?? '' ) );
		$name  = sanitize_text_field( (string) ( $in['name'] ?? '' ) );
		if ( ! is_email( $email ) || ! isset( Magen_Admin_Roles::roles()[ $role ] ) || '' === $name ) {
			self::back( 'Escribe nombre, correo válido y elige un rol.', false );
		}
		if ( email_exists( $email ) ) {
			self::back( 'Ya hay una cuenta con ese correo. Cámbiale el rol desde la lista.', false );
		}
		$id = wp_insert_user( array( 'user_login' => $email, 'user_email' => $email, 'display_name' => $name, 'first_name' => $name, 'user_pass' => wp_generate_password( 24 ), 'role' => $role ) );
		if ( is_wp_error( $id ) ) {
			self::back( $id->get_error_message(), false );
		}
		wp_new_user_notification( $id, null, 'user' );
		self::audit( 'team_add', 'Usuario #' . $id . ' · ' . $role );
		self::back( 'Usuario creado. Le llegó un correo para elegir su contraseña; entra en ' . Magen_Admin_Panel::url() . '.' );
	}

	private static function do_team_role( $in ) {
		$u    = get_userdata( absint( $in['user_id'] ?? 0 ) );
		$role = sanitize_key( (string) ( $in['role'] ?? '' ) );
		if ( ! $u || user_can( $u, 'manage_options' ) ) {
			self::back( 'Ese usuario no se puede cambiar desde aquí.', false );
		}
		if ( 'none' === $role ) {
			$u->set_role( '' );
			self::audit( 'team_role', 'Usuario #' . $u->ID . ' sin acceso' );
			self::back( 'Acceso quitado a ' . $u->display_name . '.' );
		}
		if ( ! isset( Magen_Admin_Roles::roles()[ $role ] ) ) {
			self::back( 'Rol no válido.', false );
		}
		$u->set_role( $role );
		self::audit( 'team_role', 'Usuario #' . $u->ID . ' · ' . $role );
		self::back( 'Rol actualizado.' );
	}

	private static function do_settings_save( $in ) {
		$s                     = Magen_Admin::settings();
		$s['approve_accounts'] = empty( $in['approve_accounts'] ) ? 0 : 1;
		$s['notify_email']     = sanitize_text_field( (string) ( $in['notify_email'] ?? '' ) );
		$slug                  = sanitize_title( (string) ( $in['slug'] ?? '' ) );
		$s['slug']             = '' !== $slug ? $slug : 'administracion';
		$s['income_cats']      = sanitize_textarea_field( (string) ( $in['income_cats'] ?? '' ) );
		$s['expense_cats']     = sanitize_textarea_field( (string) ( $in['expense_cats'] ?? '' ) );
		update_option( 'magen_admin_settings', $s );
		self::audit( 'settings', 'Ajustes guardados' );
		self::back( 'Ajustes guardados.', true, Magen_Admin_Panel::url( array( 'v' => 'ajustes' ) ) );
	}
}
