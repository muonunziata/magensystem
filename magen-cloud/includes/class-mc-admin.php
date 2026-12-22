<?php
/**
 * MAGEN Cloud screens for the MAGEN team (wp-admin): laboratories, invoices to review, queue,
 * plans, gateways and settings.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Cloud_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_magen_cloud', array( __CLASS__, 'handle' ) );
	}

	public static function menu() {
		$cap = Magen_Cloud::CAP;
		if ( current_user_can( 'manage_options' ) ) {
			$cap = 'manage_options';
		}
		add_menu_page( 'MAGEN Cloud', 'MAGEN Cloud', $cap, 'magen-cloud', array( __CLASS__, 'page_tenants' ), 'dashicons-cloud', 58 );
		add_submenu_page( 'magen-cloud', 'Laboratorios', 'Laboratorios', $cap, 'magen-cloud', array( __CLASS__, 'page_tenants' ) );
		add_submenu_page( 'magen-cloud', 'Análisis', 'Análisis', $cap, 'magen-cloud-analyses', array( __CLASS__, 'page_analyses' ) );
		add_submenu_page( 'magen-cloud', 'Facturas', 'Facturas', $cap, 'magen-cloud-invoices', array( __CLASS__, 'page_invoices' ) );
		add_submenu_page( 'magen-cloud', 'Cola de casos', 'Cola de casos', $cap, 'magen-cloud-queue', array( __CLASS__, 'page_queue' ) );
		add_submenu_page( 'magen-cloud', 'Planes', 'Planes', 'manage_options', 'magen-cloud-plans', array( __CLASS__, 'page_plans' ) );
		add_submenu_page( 'magen-cloud', 'Servicio detallado', 'Servicio detallado', 'manage_options', 'magen-cloud-detailed', array( __CLASS__, 'page_detailed' ) );
		add_submenu_page( 'magen-cloud', 'Pasarelas de pago', 'Pasarelas de pago', 'manage_options', 'magen-cloud-gateways', array( __CLASS__, 'page_gateways' ) );
		add_submenu_page( 'magen-cloud', 'Ajustes', 'Ajustes', 'manage_options', 'magen-cloud-settings', array( __CLASS__, 'page_settings' ) );
		add_submenu_page( 'magen-cloud', 'Auditoría', 'Auditoría', $cap, 'magen-cloud-audit', array( __CLASS__, 'page_audit' ) );
	}

	private static function form_open( $op, $extra = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $extra . '>'; // phpcs:ignore
		echo '<input type="hidden" name="action" value="magen_cloud"><input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
		wp_nonce_field( 'magen_cloud_' . $op );
	}

	private static function notice() {
		if ( isset( $_GET['mc_msg'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['mc_msg'] ) ) ) . '</p></div>'; // phpcs:ignore
		}
	}

	private static function back( $page, $msg ) {
		wp_safe_redirect( add_query_arg( array( 'page' => $page, 'mc_msg' => rawurlencode( $msg ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle() {
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : ( isset( $_GET['op'] ) ? sanitize_key( wp_unslash( $_GET['op'] ) ) : '' ); // phpcs:ignore
		check_admin_referer( 'magen_cloud_' . $op );
		if ( ! Magen_Cloud::can_manage() ) {
			wp_die( 'Sin permiso.' );
		}
		$p = function ( $k ) {
			return isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : ''; // phpcs:ignore
		};
		switch ( $op ) {
			case 'tenant':
				$id   = (int) $p( 'id' );
				$data = array(
					'plan'             => sanitize_key( $p( 'plan' ) ),
					'billing_interval' => 'year' === $p( 'interval' ) ? 'year' : 'month',
					'status'           => array_key_exists( $p( 'status' ), Magen_Cloud_Tenants::statuses() ) ? $p( 'status' ) : 'active',
					'period_end'       => strtotime( $p( 'period_end' ) . ' 23:59:59 UTC' ) ? strtotime( $p( 'period_end' ) . ' 23:59:59 UTC' ) : time(),
				);
				Magen_Cloud_Tenants::update( $id, $data );
				Magen_Cloud_DB::audit( 'staff_tenant_edit', $id, wp_json_encode( $data ) );
				self::back( 'magen-cloud', 'Laboratorio actualizado.' );
				break;
			case 'invoice_paid':
				$inv = Magen_Cloud_Billing::get( (int) $p( 'id' ) );
				$res = Magen_Cloud_Billing::mark_paid( $inv, 'manual', $inv && ! empty( $inv['manual']['reference'] ) ? $inv['manual']['reference'] : $p( 'ref' ) );
				self::back( 'magen-cloud-invoices', is_wp_error( $res ) ? $res->get_error_message() : 'Factura marcada como pagada y plan activado.' );
				break;
			case 'invoice_reject':
				$inv = Magen_Cloud_Billing::get( (int) $p( 'id' ) );
				if ( $inv && 'review' === $inv['status'] ) {
					Magen_Cloud_Billing::reject_manual( $inv, $p( 'reason' ) ? $p( 'reason' ) : 'No encontramos el pago.' );
				}
				self::back( 'magen-cloud-invoices', 'Pago rechazado; el cliente recibió el motivo.' );
				break;
			case 'invoice_new':
				$res = Magen_Cloud_Billing::create( (int) $p( 'tenant' ), sanitize_key( $p( 'plan' ) ), $p( 'interval' ), 'renewal' );
				self::back( 'magen-cloud-invoices', is_wp_error( $res ) ? $res->get_error_message() : 'Factura ' . $res['number'] . ' creada.' );
				break;
			case 'job_retry':
				$j = Magen_Cloud_DB::get( 'jobs', (int) $p( 'id' ) );
				if ( $j && in_array( $j['status'], array( 'dead', 'retry', 'failed' ), true ) ) {
					Magen_Cloud_DB::update( 'jobs', $j['id'], array( 'status' => 'queued', 'attempts' => 0, 'next_try' => 0 ) );
					Magen_Cloud_Jobs::run_tenant( (int) $j['tenant_id'] );
				}
				self::back( 'magen-cloud-queue', 'Caso devuelto a la cola.' );
				break;
			case 'plans':
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( 'Sin permiso.' );
				}
				$in    = isset( $_POST['plans'] ) && is_array( $_POST['plans'] ) ? wp_unslash( $_POST['plans'] ) : array(); // phpcs:ignore
				$plans = array();
				foreach ( $in as $row ) {
					$key = sanitize_key( $row['key'] ?? '' );
					if ( ! $key || ! empty( $row['delete'] ) ) {
						continue;
					}
					$plans[ $key ] = array(
						'name'       => sanitize_text_field( $row['name'] ?? $key ),
						'month'      => (float) str_replace( ',', '.', $row['month'] ?? 0 ),
						'year'       => (float) str_replace( ',', '.', $row['year'] ?? 0 ),
						'trial_days' => (int) ( $row['trial_days'] ?? 0 ),
						'cases'      => (int) ( $row['cases'] ?? 0 ),
						'analyses'   => (int) ( $row['analyses'] ?? 0 ),
						'users'      => (int) ( $row['users'] ?? 0 ),
						'concurrent' => max( 1, (int) ( $row['concurrent'] ?? 1 ) ),
						'file_mb'    => max( 1, (int) ( $row['file_mb'] ?? 50 ) ),
						'api_rpm'    => (int) ( $row['api_rpm'] ?? 0 ),
						'api'        => empty( $row['api'] ) ? 0 : 1,
						'connector'  => empty( $row['connector'] ) ? 0 : 1,
						'domains'    => (int) ( $row['domains'] ?? 0 ),
						'products'   => array_values( array_intersect( array_keys( Magen_Cloud_Plans::products() ), array_map( 'sanitize_key', (array) ( $row['products'] ?? array() ) ) ) ),
						'extra_case' => (float) str_replace( ',', '.', $row['extra_case'] ?? 0 ),
						'public'     => empty( $row['public'] ) ? 0 : 1,
					);
				}
				if ( $plans ) {
					Magen_Cloud_Plans::save( $plans );
				}
				self::back( 'magen-cloud-plans', 'Planes guardados.' );
				break;
			case 'catalog':
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( 'Sin permiso.' );
				}
				$num = function ( $v ) {
					return round( max( 0, (float) str_replace( ',', '.', (string) $v ) ), 2 );
				};
				$groups  = array_merge( array( 'all' ), array_keys( Magen_Cloud_Plans::products() ) );
				$studies = array();
				foreach ( (array) ( isset( $_POST['studies'] ) ? wp_unslash( $_POST['studies'] ) : array() ) as $row ) { // phpcs:ignore
					$key = sanitize_key( $row['key'] ?? '' );
					if ( ! $key || ! empty( $row['delete'] ) ) {
						continue;
					}
					$studies[ $key ] = array(
						'label'   => sanitize_text_field( $row['label'] ?? $key ),
						'text'    => sanitize_text_field( $row['text'] ?? '' ),
						'price'   => $num( $row['price'] ?? 0 ),
						'product' => in_array( sanitize_key( $row['product'] ?? '' ), $groups, true ) ? sanitize_key( $row['product'] ) : 'ngs',
						'files'   => sanitize_text_field( $row['files'] ?? '' ),
						'active'  => empty( $row['active'] ) ? 0 : 1,
					);
				}
				$options = array();
				foreach ( (array) ( isset( $_POST['options'] ) ? wp_unslash( $_POST['options'] ) : array() ) as $row ) { // phpcs:ignore
					$key = sanitize_key( $row['key'] ?? '' );
					if ( ! $key || ! empty( $row['delete'] ) || '' === trim( (string) ( $row['label'] ?? '' ) ) ) {
						continue;
					}
					$g         = sanitize_key( $row['group'] ?? 'all' );
					$options[] = array(
						'key'      => $key,
						'group'    => in_array( $g, $groups, true ) || isset( $studies[ $g ] ) ? $g : 'all',
						'label'    => sanitize_text_field( $row['label'] ),
						'price'    => $num( $row['price'] ?? 0 ),
						'included' => empty( $row['included'] ) ? 0 : 1,
					);
				}
				if ( $studies ) {
					Magen_Cloud_Detailed::save_catalog( array( 'studies' => $studies, 'options' => $options ) );
				}
				self::back( 'magen-cloud-detailed', 'Servicio detallado guardado.' );
				break;
			case 'gateways':
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( 'Sin permiso.' );
				}
				$s                 = Magen_Cloud::settings();
				$s['gateway_mode'] = 'live' === $p( 'gateway_mode' ) ? 'live' : 'test';
				update_option( 'magen_cloud_settings', $s );
				foreach ( Magen_Cloud_Gateway::all() as $gw ) {
					$vals   = array( 'enabled' => empty( $_POST['gw'][ $gw->id() ]['enabled'] ) ? '0' : '1' ); // phpcs:ignore
					$secret = array();
					foreach ( $gw->fields() as $f => $def ) {
						$vals[ $f ] = isset( $_POST['gw'][ $gw->id() ][ $f ] ) ? sanitize_text_field( wp_unslash( $_POST['gw'][ $gw->id() ][ $f ] ) ) : ''; // phpcs:ignore
						if ( $def[1] ) {
							$secret[] = $f;
						}
					}
					Magen_Cloud_Secrets::save( $gw->id(), $vals, $secret );
				}
				Magen_Cloud_DB::audit( 'gateways_saved', 0, $s['gateway_mode'] );
				self::back( 'magen-cloud-gateways', 'Pasarelas guardadas.' );
				break;
			case 'settings':
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( 'Sin permiso.' );
				}
				$s = Magen_Cloud::settings();
				foreach ( array( 'app_slug', 'company', 'notify_email', 'trial_plan', 'tax_label', 'ves_rate' ) as $k ) {
					$s[ $k ] = $p( $k );
				}
				$s['app_slug'] = sanitize_title( $s['app_slug'] ) ? sanitize_title( $s['app_slug'] ) : 'app';
				foreach ( array( 'grace_days', 'invoice_days' ) as $k ) {
					$s[ $k ] = max( 0, (int) $p( $k ) );
				}
				$s['tax_rate'] = (float) str_replace( ',', '.', $p( 'tax_rate' ) );
				$methods       = array();
				foreach ( (array) ( isset( $_POST['methods'] ) ? wp_unslash( $_POST['methods'] ) : array() ) as $m ) { // phpcs:ignore
					$key = sanitize_key( $m['key'] ?? '' );
					if ( $key && empty( $m['delete'] ) ) {
						$methods[] = array( 'key' => $key, 'label' => sanitize_text_field( $m['label'] ?? $key ), 'details' => sanitize_textarea_field( $m['details'] ?? '' ), 'currency' => strtoupper( sanitize_key( $m['currency'] ?? 'USD' ) ), 'active' => empty( $m['active'] ) ? 0 : 1 );
					}
				}
				$s['manual_methods'] = $methods;
				update_option( 'magen_cloud_settings', $s );
				self::back( 'magen-cloud-settings', 'Ajustes guardados.' );
				break;
			case 'credits':
				$t = Magen_Cloud_Tenants::get( (int) $p( 'id' ) );
				if ( $t ) {
					$mode = 'manual' === $p( 'mode' ) ? 'manual' : 'auto';
					if ( Magen_Cloud_Credits::mode( $t ) !== $mode ) {
						Magen_Cloud_Credits::set_mode( $t, $mode );
					}
					$qty = (int) $p( 'qty' );
					if ( $qty ) {
						Magen_Cloud_Credits::add( Magen_Cloud_Tenants::get( (int) $t['id'] ), $qty, $p( 'why' ) );
					}
				}
				self::back( 'magen-cloud-analyses', 'Análisis de ' . ( $t ? $t['name'] : '' ) . ' actualizados.' );
				break;
			case 'mirror':
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( 'Sin permiso.' );
				}
				Magen_Cloud_Secrets::save( 'mirror', array( 'hub_url' => esc_url_raw( $p( 'hub_url' ) ), 'secret' => $p( 'secret' ) ), array( 'secret' ) );
				$s                 = Magen_Cloud::settings();
				$s['mirror_hours'] = max( 1, min( 24, (int) $p( 'mirror_hours' ) ) );
				update_option( 'magen_cloud_settings', $s );
				Magen_Cloud_DB::audit( 'mirror_saved', 0, '' );
				self::back( 'magen-cloud-settings', 'Espejo de los analizadores guardado.' );
				break;
			case 'receipt':
				$inv = Magen_Cloud_Billing::get( isset( $_GET['id'] ) ? (int) $_GET['id'] : 0 ); // phpcs:ignore
				$rec = $inv ? ( $inv['manual']['receipt'] ?? null ) : null;
				$abs = $rec && class_exists( 'Magen_Portal_Storage' ) ? Magen_Portal_Storage::abs( $rec['path'] ) : '';
				if ( ! $abs || ! is_file( $abs ) ) {
					wp_die( 'Comprobante no encontrado.' );
				}
				Magen_Cloud_DB::audit( 'receipt_view', (int) $inv['tenant_id'], $inv['number'] );
				Magen_Portal_Storage::send_file( $abs, $rec['name'], true );
				break;
		}
		self::back( 'magen-cloud', 'Hecho.' );
	}

	public static function page_tenants() {
		global $wpdb;
		$rows  = $wpdb->get_results( 'SELECT * FROM ' . Magen_Cloud_DB::t( 'tenants' ) . ' ORDER BY id DESC LIMIT 500', ARRAY_A ); // phpcs:ignore
		$plans = Magen_Cloud_Plans::all();
		echo '<div class="wrap"><h1>Laboratorios</h1>';
		self::notice();
		echo '<p>Los clientes crean su cuenta en <a href="' . esc_url( Magen_Cloud::app_url() ) . '" target="_blank">' . esc_html( Magen_Cloud::app_url() ) . '</a>. Aquí puedes cambiar el plan, el estado o la fecha de fin (por ejemplo, para un acuerdo especial).</p>';
		echo '<table class="widefat striped"><thead><tr><th>Código</th><th>Nombre</th><th>Personas</th><th>Casos (mes)</th><th>Análisis (mes / saldo)</th><th>Plan / estado / fin del período</th></tr></thead><tbody>';
		foreach ( (array) $rows as $t ) {
			$members = Magen_Cloud_Tenants::members( (int) $t['id'] );
			echo '<tr><td>' . esc_html( $t['code'] ) . '</td><td><b>' . esc_html( $t['name'] ) . '</b><br><small>' . esc_html( $t['billing_email'] . ' ' . $t['country'] . ' ' . $t['tax_id'] ) . '</small></td><td>' . count( $members ) . '</td><td>' . (int) Magen_Cloud_DB::usage_get( (int) $t['id'], 'cases' ) . '</td><td>' . (int) Magen_Cloud_DB::usage_get( (int) $t['id'], 'an' ) . ' / ' . esc_html( self::balance_label( Magen_Cloud_DB::decode( $t ) ) ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=magen-cloud-analyses' ) ) . '">Recargar</a></td><td>';
			self::form_open( 'tenant', 'style="display:flex;gap:6px;flex-wrap:wrap"' );
			echo '<input type="hidden" name="id" value="' . (int) $t['id'] . '"><select name="plan">';
			foreach ( $plans as $k => $pl ) {
				echo '<option value="' . esc_attr( $k ) . '" ' . selected( $k, $t['plan'], false ) . '>' . esc_html( $pl['name'] ) . '</option>';
			}
			echo '</select><select name="interval"><option value="month">Mensual</option><option value="year" ' . selected( 'year', $t['billing_interval'], false ) . '>Anual</option></select><select name="status">';
			foreach ( Magen_Cloud_Tenants::statuses() as $k => $l ) {
				echo '<option value="' . esc_attr( $k ) . '" ' . selected( $k, $t['status'], false ) . '>' . esc_html( $l ) . '</option>';
			}
			echo '</select><input type="date" name="period_end" value="' . esc_attr( gmdate( 'Y-m-d', (int) $t['period_end'] ) ) . '"><button class="button">Guardar</button></form></td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="6">Todavía no hay laboratorios.</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function page_invoices() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Magen_Cloud_DB::t( 'invoices' ) . " ORDER BY CASE status WHEN 'review' THEN 0 WHEN 'open' THEN 1 ELSE 2 END, id DESC LIMIT 300", ARRAY_A ); // phpcs:ignore
		echo '<div class="wrap"><h1>Facturas</h1>';
		self::notice();
		echo '<p>Los pagos con pasarela se marcan solos cuando llega el aviso firmado del proveedor. Los pagos manuales (Pago Móvil, transferencia, Zelle) quedan «En revisión» hasta que los apruebes aquí.</p>';
		echo '<table class="widefat striped"><thead><tr><th>Factura</th><th>Laboratorio</th><th>Total</th><th>Estado</th><th>Pago</th><th>Acciones</th></tr></thead><tbody>';
		foreach ( (array) $rows as $i ) {
			$i  = Magen_Cloud_DB::decode( $i );
			$t  = Magen_Cloud_Tenants::get( (int) $i['tenant_id'] );
			$gw = Magen_Cloud_Gateway::get( $i['gateway'] );
			$m  = (array) $i['manual'];
			echo '<tr><td>' . esc_html( $i['number'] ) . '<br><small>' . esc_html( $i['created'] ) . ' UTC</small></td><td>' . esc_html( $t ? $t['code'] . ' · ' . $t['name'] : '' ) . '</td><td>' . esc_html( Magen_Cloud::money( $i['total'] ) ) . '</td><td>' . esc_html( Magen_Cloud_Billing::status_label( $i['status'] ) ) . '</td><td>';
			if ( $gw ) {
				echo esc_html( $gw->label() . ' · ' . $i['gateway_ref'] . ' · ' . $i['paid_amount'] );
			} elseif ( $m ) {
				echo esc_html( ( $m['method_label'] ?? '' ) . ' · ref. ' . ( $m['reference'] ?? '' ) . ' · ' . ( $m['amount'] ?? '' ) . ' · ' . ( $m['date'] ?? '' ) . ' · ' . ( $m['holder'] ?? '' ) );
				if ( ! empty( $m['receipt'] ) ) {
					echo ' · <a target="_blank" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=magen_cloud&op=receipt&id=' . (int) $i['id'] ), 'magen_cloud_receipt' ) ) . '">comprobante</a>';
				}
			}
			echo '</td><td>';
			if ( in_array( $i['status'], array( 'review', 'open' ), true ) ) {
				self::form_open( 'invoice_paid', 'style="display:inline"' );
				echo '<input type="hidden" name="id" value="' . (int) $i['id'] . '">' . ( 'open' === $i['status'] ? '<input name="ref" placeholder="Referencia" size="10" required> ' : '' ) . '<button class="button button-primary">Aprobar pago</button></form> ';
			}
			if ( 'review' === $i['status'] ) {
				self::form_open( 'invoice_reject', 'style="display:inline"' );
				echo '<input type="hidden" name="id" value="' . (int) $i['id'] . '"><input name="reason" placeholder="Motivo" size="14"> <button class="button">No verificado</button></form>';
			}
			echo '</td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="6">Sin facturas.</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function page_queue() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Magen_Cloud_DB::t( 'jobs' ) . " ORDER BY CASE status WHEN 'dead' THEN 0 WHEN 'retry' THEN 1 WHEN 'queued' THEN 2 WHEN 'processing' THEN 3 ELSE 4 END, id DESC LIMIT 300", ARRAY_A ); // phpcs:ignore
		$cnt  = $wpdb->get_results( 'SELECT status, COUNT(*) n FROM ' . Magen_Cloud_DB::t( 'jobs' ) . ' GROUP BY status', ARRAY_A ); // phpcs:ignore
		echo '<div class="wrap"><h1>Cola de casos</h1>';
		self::notice();
		echo '<p>';
		foreach ( (array) $cnt as $c ) {
			echo '<span class="button" style="cursor:default;margin-right:6px">' . esc_html( Magen_Cloud_Jobs::status_label( $c['status'] ) ) . ': ' . (int) $c['n'] . '</span>';
		}
		echo '</p><p>Cada laboratorio tiene su propia fila: su plan fija cuántos casos se analizan a la vez. Un caso que falla se reintenta con esperas crecientes y, tras 5 fallos, queda aquí para revisión.</p>';
		echo '<table class="widefat striped"><thead><tr><th>Caso</th><th>Laboratorio</th><th>Origen</th><th>Estado</th><th>Intentos / error</th><th>Fecha</th><th></th></tr></thead><tbody>';
		foreach ( (array) $rows as $j ) {
			$t = Magen_Cloud_Tenants::get( (int) $j['tenant_id'] );
			echo '<tr><td><code>' . esc_html( substr( $j['uid'], 0, 10 ) ) . '</code> ' . esc_html( $j['reference'] ) . '</td><td>' . esc_html( $t ? $t['code'] : '' ) . '</td><td>' . esc_html( $j['source'] ) . '</td><td>' . esc_html( Magen_Cloud_Jobs::status_label( $j['status'] ) ) . '</td><td>' . (int) $j['attempts'] . ' ' . esc_html( (string) $j['last_error'] ) . '</td><td>' . esc_html( $j['created'] ) . '</td><td>';
			if ( in_array( $j['status'], array( 'dead', 'retry', 'failed' ), true ) ) {
				self::form_open( 'job_retry' );
				echo '<input type="hidden" name="id" value="' . (int) $j['id'] . '"><button class="button">Reintentar</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function page_plans() {
		$plans    = Magen_Cloud_Plans::all();
		$products = Magen_Cloud_Plans::products();
		echo '<div class="wrap"><h1>Planes</h1>';
		self::notice();
		echo '<p>Precios en USD. «Casos» es el límite mensual de casos enviados al equipo (0 = sin límite); «Análisis» son los análisis al mes que el cliente hace él mismo abriendo los analizadores desde su perfil (0 = sin límite; es el saldo que pone la recarga automática); «Adicional» es el precio de cada caso por encima del límite (0 = no se permite pasar del límite). «A la vez» es cuántos casos del cliente se analizan al mismo tiempo. Los planes no públicos (como Prueba) no se muestran al cliente.</p>';
		self::form_open( 'plans' );
		echo '<table class="widefat striped"><thead><tr><th>Clave</th><th>Nombre</th><th>Mes</th><th>Año</th><th>Días de prueba</th><th>Casos</th><th>Análisis</th><th>Adicional</th><th>Personas</th><th>A la vez</th><th>MB por archivo</th><th>API</th><th>Pet./min</th><th>Conector</th><th>Dominios</th><th>Productos</th><th>Público</th><th>Borrar</th></tr></thead><tbody>';
		$i     = 0;
		$plans = $plans + array( '' => array() );
		foreach ( $plans as $k => $pl ) {
			$pl = wp_parse_args( $pl, array( 'name' => '', 'month' => '', 'year' => '', 'trial_days' => 0, 'cases' => '', 'analyses' => '', 'extra_case' => 0, 'users' => '', 'concurrent' => 1, 'file_mb' => 100, 'api' => 0, 'api_rpm' => 60, 'connector' => 0, 'domains' => 1, 'products' => array(), 'public' => 0 ) );
			$n  = 'plans[' . $i . ']';
			echo '<tr><td><input name="' . esc_attr( $n ) . '[key]" value="' . esc_attr( $k ) . '" size="10" placeholder="nuevo"></td><td><input name="' . esc_attr( $n ) . '[name]" value="' . esc_attr( $pl['name'] ) . '" size="10"></td>';
			foreach ( array( 'month', 'year', 'trial_days', 'cases', 'analyses', 'extra_case', 'users', 'concurrent', 'file_mb' ) as $f ) {
				echo '<td><input name="' . esc_attr( $n . '[' . $f . ']' ) . '" value="' . esc_attr( $pl[ $f ] ) . '" size="5"></td>';
			}
			echo '<td><input type="checkbox" name="' . esc_attr( $n ) . '[api]" value="1" ' . checked( $pl['api'], 1, false ) . '></td><td><input name="' . esc_attr( $n ) . '[api_rpm]" value="' . esc_attr( $pl['api_rpm'] ) . '" size="4"></td><td><input type="checkbox" name="' . esc_attr( $n ) . '[connector]" value="1" ' . checked( $pl['connector'], 1, false ) . '></td><td><input name="' . esc_attr( $n ) . '[domains]" value="' . esc_attr( $pl['domains'] ) . '" size="3"></td><td>';
			foreach ( $products as $pk => $pn ) {
				echo '<label style="display:block;white-space:nowrap"><input type="checkbox" name="' . esc_attr( $n ) . '[products][]" value="' . esc_attr( $pk ) . '" ' . checked( in_array( $pk, (array) $pl['products'], true ), true, false ) . '> ' . esc_html( $pk ) . '</label>';
			}
			echo '</td><td><input type="checkbox" name="' . esc_attr( $n ) . '[public]" value="1" ' . checked( $pl['public'], 1, false ) . '></td><td>' . ( $k ? '<input type="checkbox" name="' . esc_attr( $n ) . '[delete]" value="1">' : '' ) . '</td></tr>';
			$i++;
		}
		echo '</tbody></table><p><button class="button button-primary">Guardar planes</button></p></form></div>';
	}

	/** Catalog of the detailed service: studies (one per case) and the report checklist, with prices. */
	public static function page_detailed() {
		$c      = Magen_Cloud_Detailed::catalog();
		$groups = array_merge( array( 'all' => 'Todos los estudios' ), array_combine( array_keys( $c['studies'] ), array_keys( $c['studies'] ) ) );
		$prods  = Magen_Cloud_Plans::products();
		echo '<div class="wrap"><h1>Servicio detallado (pago por caso)</h1>';
		self::notice();
		echo '<p>La modalidad que MAGEN tenía desde el principio: el cliente envía el archivo, marca en una lista todo lo que quiere en el informe, paga ese caso y el equipo hace el análisis y entrega el informe. Precios en USD (los que vienen son orientativos). El precio del caso es el del estudio más cada opción marcada que no esté incluida. El caso llega al hub con la lista que pidió el cliente.</p>';
		self::form_open( 'catalog' );
		echo '<h2>Estudios</h2><table class="widefat striped"><thead><tr><th>Clave</th><th>Nombre</th><th>Descripción</th><th>Precio</th><th>Va al hub como</th><th>Archivos que se piden</th><th>Activo</th><th>Borrar</th></tr></thead><tbody>';
		$i = 0;
		foreach ( $c['studies'] + array( '' => array() ) as $k => $s ) {
			$s = wp_parse_args( $s, array( 'label' => '', 'text' => '', 'price' => '', 'product' => 'ngs', 'files' => '', 'active' => 1 ) );
			$n = 'studies[' . $i++ . ']';
			echo '<tr><td><input name="' . esc_attr( $n ) . '[key]" value="' . esc_attr( $k ) . '" size="9" placeholder="nuevo"></td><td><input name="' . esc_attr( $n ) . '[label]" value="' . esc_attr( $s['label'] ) . '" size="30"></td><td><input name="' . esc_attr( $n ) . '[text]" value="' . esc_attr( $s['text'] ) . '" size="40"></td><td><input name="' . esc_attr( $n ) . '[price]" value="' . esc_attr( $s['price'] ) . '" size="6"></td><td><select name="' . esc_attr( $n ) . '[product]">';
			foreach ( $prods as $pk => $pn ) {
				echo '<option value="' . esc_attr( $pk ) . '" ' . selected( $s['product'], $pk, false ) . '>' . esc_html( $pn ) . '</option>';
			}
			echo '</select></td><td><input name="' . esc_attr( $n ) . '[files]" value="' . esc_attr( $s['files'] ) . '" size="28"></td><td><input type="checkbox" name="' . esc_attr( $n ) . '[active]" value="1" ' . checked( $s['active'], 1, false ) . '></td><td>' . ( $k ? '<input type="checkbox" name="' . esc_attr( $n ) . '[delete]" value="1">' : '' ) . '</td></tr>';
		}
		echo '</tbody></table><h2>Qué puede pedir en el informe (lista para marcar)</h2><p>«Incluido» va siempre y no suma al precio. «Para» elige en qué estudio se ofrece.</p><table class="widefat striped"><thead><tr><th>Clave</th><th>Para</th><th>Texto que ve el cliente</th><th>Precio</th><th>Incluido</th><th>Borrar</th></tr></thead><tbody>';
		$i = 0;
		foreach ( array_merge( $c['options'], array( array(), array() ) ) as $o ) {
			$o = wp_parse_args( $o, array( 'key' => '', 'group' => 'all', 'label' => '', 'price' => '', 'included' => 0 ) );
			$n = 'options[' . $i++ . ']';
			echo '<tr><td><input name="' . esc_attr( $n ) . '[key]" value="' . esc_attr( $o['key'] ) . '" size="14" placeholder="nueva"></td><td><select name="' . esc_attr( $n ) . '[group]">';
			foreach ( $groups as $gk => $gn ) {
				echo '<option value="' . esc_attr( $gk ) . '" ' . selected( $o['group'], $gk, false ) . '>' . esc_html( $gn ) . '</option>';
			}
			echo '</select></td><td><input name="' . esc_attr( $n ) . '[label]" value="' . esc_attr( $o['label'] ) . '" size="55"></td><td><input name="' . esc_attr( $n ) . '[price]" value="' . esc_attr( $o['price'] ) . '" size="6"></td><td><input type="checkbox" name="' . esc_attr( $n ) . '[included]" value="1" ' . checked( $o['included'], 1, false ) . '></td><td>' . ( $o['key'] ? '<input type="checkbox" name="' . esc_attr( $n ) . '[delete]" value="1">' : '' ) . '</td></tr>';
		}
		echo '</tbody></table><p><button class="button button-primary">Guardar</button></p></form></div>';
	}

	public static function page_gateways() {
		$mode = Magen_Cloud::setting( 'gateway_mode' );
		echo '<div class="wrap"><h1>Pasarelas de pago</h1>';
		self::notice();
		echo '<p>Cada pasarela se activa cuando marcas «Activa» y pones sus claves. Las claves se guardan cifradas; si prefieres no guardarlas en la base de datos, defínelas en <code>wp-config.php</code> con el nombre que aparece junto a cada campo (la constante manda sobre lo guardado). Para borrar una clave guardada escribe un guion «-».</p>';
		echo '<p>Los pagos manuales (Pago Móvil, transferencia, Zelle…) se configuran en <a href="' . esc_url( admin_url( 'admin.php?page=magen-cloud-settings' ) ) . '">Ajustes</a> y se aprueban en <a href="' . esc_url( admin_url( 'admin.php?page=magen-cloud-invoices' ) ) . '">Facturas</a>.</p>';
		self::form_open( 'gateways' );
		echo '<p><label><b>Modo:</b> <select name="gateway_mode"><option value="test">Pruebas (sandbox)</option><option value="live" ' . selected( 'live', $mode, false ) . '>Real (cobra dinero)</option></select></label> <small>PayPal y Mercado Pago usan este modo para elegir el entorno; en Stripe y Binance lo decide la propia clave.</small></p>';
		foreach ( Magen_Cloud_Gateway::all() as $gw ) {
			$raw = Magen_Cloud_Secrets::raw( $gw->id() );
			echo '<div class="card" style="max-width:900px;padding:12px 18px;margin:14px 0"><h2 style="display:flex;gap:10px;align-items:center">' . esc_html( $gw->label() ) . ' <span class="' . ( $gw->is_ready() ? 'button button-primary' : 'button' ) . '" style="cursor:default">' . ( $gw->is_ready() ? 'Lista para cobrar' : ( $gw->enabled() ? 'Faltan claves' : 'Apagada' ) ) . '</span></h2>';
			echo '<p><label><input type="checkbox" name="gw[' . esc_attr( $gw->id() ) . '][enabled]" value="1" ' . checked( $gw->enabled(), true, false ) . '> Activa</label></p><table class="form-table">';
			foreach ( $gw->fields() as $f => $def ) {
				$const = Magen_Cloud_Secrets::constant_name( $gw->id(), $f );
				$cval  = Magen_Cloud_Secrets::from_constant( $gw->id(), $f );
				$val   = $def[1] ? '' : ( isset( $raw[ $f ] ) ? $raw[ $f ] : '' );
				$ph    = $def[1] ? Magen_Cloud_Secrets::mask( $gw->opt( $f ) ) : '';
				echo '<tr><th>' . esc_html( $def[0] ) . '</th><td>';
				if ( null !== $cval ) {
					echo '<code>' . esc_html( $const ) . '</code> definida en wp-config.php ' . esc_html( $def[1] ? Magen_Cloud_Secrets::mask( $cval ) : $cval );
				} else {
					echo '<input type="' . ( $def[1] ? 'password' : 'text' ) . '" autocomplete="off" class="regular-text" name="gw[' . esc_attr( $gw->id() ) . '][' . esc_attr( $f ) . ']" value="' . esc_attr( $val ) . '" placeholder="' . esc_attr( $ph ) . '"> <small><code>' . esc_html( $const ) . '</code></small>';
				}
				if ( $def[2] ) {
					echo '<p class="description">' . esc_html( $def[2] ) . '</p>';
				}
				echo '</td></tr>';
			}
			echo '<tr><th>URL del webhook</th><td><code>' . esc_html( $gw->webhook_url() ) . '</code></td></tr></table></div>';
		}
		echo '<p><button class="button button-primary">Guardar pasarelas</button></p></form></div>';
	}

	private static function balance_label( $t ) {
		$b = Magen_Cloud_Credits::balance( $t );
		return $b < 0 ? 'sin límite' : (string) $b;
	}

	/** Analysis counters per laboratory and person, and the recharge (automatic or manual). */
	public static function page_analyses() {
		global $wpdb;
		$period = isset( $_GET['mes'] ) && preg_match( '/^\d{4}-\d{2}$/', sanitize_text_field( wp_unslash( $_GET['mes'] ) ) ) ? sanitize_text_field( wp_unslash( $_GET['mes'] ) ) : gmdate( 'Y-m' ); // phpcs:ignore
		$rows   = $wpdb->get_results( 'SELECT * FROM ' . Magen_Cloud_DB::t( 'tenants' ) . ' ORDER BY id DESC LIMIT 500', ARRAY_A ); // phpcs:ignore
		$apps   = Magen_Cloud_Mirror::apps();
		echo '<div class="wrap"><h1>Análisis</h1>';
		self::notice();
		echo '<p>Cuando alguien abre un analizador desde su cuenta en <a href="' . esc_url( Magen_Cloud::app_url() ) . '" target="_blank">' . esc_html( Magen_Cloud::app_url() ) . '</a> puede trabajar ' . (int) Magen_Cloud_Mirror::hours() . ' h sin volver a entrar. Se usa un análisis del saldo de su laboratorio cada vez que carga un documento (archivo elegido o arrastrado, o el texto del informe pegado) y cuando mete datos a mano en un caso sin documento; abrir el analizador no gasta.</p>';
		echo '<p><b>Recarga automática:</b> cada período pagado deja el saldo en los «Análisis» del plan. <b>Recarga manual:</b> el saldo solo cambia cuando lo recargas aquí. Lo que sumas a mano se añade al saldo en los dos modos (usa un número negativo para corregir).</p>';
		echo '<form method="get" style="margin:10px 0"><input type="hidden" name="page" value="magen-cloud-analyses"><label>Mes <input type="month" name="mes" value="' . esc_attr( $period ) . '"></label> <button class="button">Ver</button></form>';
		if ( ! Magen_Cloud_Mirror::ready() ) {
			echo '<div class="notice notice-warning inline"><p>El espejo de los analizadores aún no está conectado: ponlo en <a href="' . esc_url( admin_url( 'admin.php?page=magen-cloud-settings' ) ) . '">Ajustes</a>.</p></div>';
		}
		echo '<table class="widefat striped"><thead><tr><th>Laboratorio</th><th>Plan</th><th>Análisis del mes</th>';
		foreach ( $apps as $a ) {
			echo '<th>' . esc_html( $a['name'] ) . '</th>';
		}
		echo '<th>Por persona</th><th>Saldo</th><th>Recarga</th></tr></thead><tbody>';
		foreach ( (array) $rows as $t ) {
			$t    = Magen_Cloud_DB::decode( $t );
			$c    = Magen_Cloud_Credits::counters( $t, $period );
			$plan = Magen_Cloud_Plans::get( $t['plan'] );
			echo '<tr><td><b>' . esc_html( $t['name'] ) . '</b><br><small>' . esc_html( $t['code'] ) . '</small></td><td>' . esc_html( $plan ? $plan['name'] : $t['plan'] ) . '<br><small>' . ( Magen_Cloud_Credits::unlimited( $t ) ? 'sin límite' : (int) Magen_Cloud_Credits::quota( $t ) . ' al mes' ) . '</small></td><td><b>' . (int) $c['total'] . '</b></td>';
			foreach ( array_keys( $apps ) as $k ) {
				echo '<td>' . (int) $c['apps'][ $k ] . '</td>';
			}
			echo '<td>';
			foreach ( $c['people'] as $pp ) {
				echo '<div>' . esc_html( $pp['name'] ) . ' <small>(' . esc_html( $pp['email'] ) . ')</small>: <b>' . (int) $pp['n'] . '</b></div>';
			}
			echo '</td><td><b style="font-size:1.3em">' . esc_html( self::balance_label( $t ) ) . '</b></td><td>';
			self::form_open( 'credits', 'style="display:flex;gap:6px;flex-wrap:wrap;align-items:center"' );
			echo '<input type="hidden" name="id" value="' . (int) $t['id'] . '"><select name="mode"><option value="auto">Automática</option><option value="manual" ' . selected( 'manual', Magen_Cloud_Credits::mode( $t ), false ) . '>Manual</option></select>';
			echo '<input type="number" name="qty" placeholder="+ análisis" style="width:100px"><input name="why" placeholder="Motivo (opcional)"><button class="button button-primary">Guardar</button></form>';
			$log = isset( $t['meta']['credits_log'] ) ? array_slice( (array) $t['meta']['credits_log'], 0, 3 ) : array();
			foreach ( $log as $l ) {
				echo '<div><small>' . esc_html( wp_date( 'j M H:i', (int) $l['at'] ) . ' · ' . ( null === $l['from'] ? '—' : $l['from'] ) . ' → ' . $l['to'] . ' · ' . $l['why'] ) . '</small></div>';
			}
			echo '</td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="9">Todavía no hay laboratorios.</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function page_settings() {
		$s = Magen_Cloud::settings();
		echo '<div class="wrap"><h1>Ajustes de MAGEN Cloud</h1>';
		self::notice();
		self::form_open( 'settings' );
		echo '<table class="form-table">';
		$rows = array(
			'app_slug'     => 'Enlace de la app (por ejemplo «app» → ' . home_url( '/app/' ) . ')',
			'company'      => 'Nombre comercial (en la app y en las pasarelas)',
			'notify_email' => 'Correo del equipo para pagos manuales',
			'trial_plan'   => 'Plan de prueba para cuentas nuevas (clave)',
			'grace_days'   => 'Días de gracia después del vencimiento antes de suspender',
			'invoice_days' => 'Días antes del fin del período para emitir la factura',
			'tax_rate'     => 'Impuesto (%) que se suma a las facturas (0 = ninguno)',
			'tax_label'    => 'Nombre del impuesto',
			'ves_rate'     => 'Tasa Bs por 1 USD para mostrar el monto en Pago Móvil (opcional)',
		);
		foreach ( $rows as $k => $l ) {
			echo '<tr><th>' . esc_html( $l ) . '</th><td><input class="regular-text" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $s[ $k ] ) . '"></td></tr>';
		}
		echo '</table><h2>Pagos manuales</h2><p>Se muestran en «Plan y facturas» con estos datos; el cliente sube el comprobante y lo apruebas en Facturas.</p><table class="widefat"><thead><tr><th>Clave</th><th>Nombre</th><th>Datos para pagar</th><th>Moneda</th><th>Activo</th><th>Borrar</th></tr></thead><tbody>';
		$methods   = (array) $s['manual_methods'];
		$methods[] = array( 'key' => '', 'label' => '', 'details' => '', 'currency' => 'USD', 'active' => 0 );
		foreach ( $methods as $i => $m ) {
			$n = 'methods[' . $i . ']';
			echo '<tr><td><input name="' . esc_attr( $n ) . '[key]" value="' . esc_attr( $m['key'] ) . '" size="12" placeholder="nuevo"></td><td><input name="' . esc_attr( $n ) . '[label]" value="' . esc_attr( $m['label'] ) . '"></td><td><textarea name="' . esc_attr( $n ) . '[details]" rows="3" cols="40">' . esc_textarea( $m['details'] ) . '</textarea></td><td><input name="' . esc_attr( $n ) . '[currency]" value="' . esc_attr( $m['currency'] ?? 'USD' ) . '" size="4"></td><td><input type="checkbox" name="' . esc_attr( $n ) . '[active]" value="1" ' . checked( ! empty( $m['active'] ), true, false ) . '></td><td>' . ( $m['key'] ? '<input type="checkbox" name="' . esc_attr( $n ) . '[delete]" value="1">' : '' ) . '</td></tr>';
		}
		echo '</tbody></table><p>Binance Pay sin cuenta de comerciante: añade aquí un método «binance» con tu Pay ID y se cobrará como pago manual.</p><p><button class="button button-primary">Guardar ajustes</button></p></form>';
		$hub   = Magen_Cloud_Secrets::from_constant( 'mirror', 'hub_url' );
		$sec   = Magen_Cloud_Secrets::from_constant( 'mirror', 'secret' );
		$raw   = Magen_Cloud_Secrets::raw( 'mirror' );
		echo '<h2 id="espejo">Espejo de los analizadores</h2><p>Los clientes abren los analizadores desde su cuenta y los usan en <code>' . esc_html( Magen_Cloud_Mirror::base() ) . '/</code>. Este servidor los trae del hub escondido: el navegador nunca ve la dirección del hub. En el hub, pon la misma clave en MAGEN Hub → Ajustes → «Espejo» (o la constante <code>MAGEN_HUB_MIRROR_SECRET</code>). Estado: <b>' . ( Magen_Cloud_Mirror::ready() ? 'conectado' : 'sin configurar' ) . '</b>.</p>';
		self::form_open( 'mirror' );
		echo '<table class="form-table"><tr><th>Dirección del hub escondido</th><td>' . ( null !== $hub ? '<code>MAGEN_CLOUD_MIRROR_HUB_URL</code> definida en wp-config.php' : '<input class="regular-text" name="hub_url" value="' . esc_attr( $raw['hub_url'] ?? '' ) . '" placeholder="https://…/"> <small><code>MAGEN_CLOUD_MIRROR_HUB_URL</code></small>' ) . '<p class="description">Solo la ve este servidor.</p></td></tr>';
		echo '<tr><th>Clave compartida (32+ caracteres)</th><td>' . ( null !== $sec ? '<code>MAGEN_CLOUD_MIRROR_SECRET</code> definida en wp-config.php' : '<input type="password" autocomplete="off" class="regular-text" name="secret" placeholder="' . esc_attr( Magen_Cloud_Secrets::mask( Magen_Cloud_Secrets::get( 'mirror', 'secret' ) ) ) . '"> <small><code>MAGEN_CLOUD_MIRROR_SECRET</code></small>' ) . '<p class="description">Una sugerencia nueva: <code>' . esc_html( wp_generate_password( 48, false, false ) ) . '</code></p></td></tr>';
		echo '<tr><th>Horas que dura cada sesión del analizador</th><td><input name="mirror_hours" type="number" min="1" max="24" value="' . (int) Magen_Cloud_Mirror::hours() . '"> <small>Abrir el analizador no gasta; cada documento cargado (o el primer dato manual de un caso sin documento) usa un análisis.</small></td></tr></table><p><button class="button button-primary">Guardar espejo</button></p></form></div>';
	}

	public static function page_audit() {
		echo '<div class="wrap"><h1>Auditoría</h1><table class="widefat striped"><thead><tr><th>Fecha (UTC)</th><th>Laboratorio</th><th>Usuario</th><th>Acción</th><th>IP</th><th>Detalle</th></tr></thead><tbody>';
		foreach ( Magen_Cloud_DB::audit_rows( 0, 300 ) as $a ) {
			echo '<tr><td>' . esc_html( $a['at'] ) . '</td><td>' . (int) $a['tenant_id'] . '</td><td>' . (int) $a['user_id'] . '</td><td>' . esc_html( $a['action'] ) . '</td><td>' . esc_html( $a['ip'] ) . '</td><td>' . esc_html( $a['detail'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
