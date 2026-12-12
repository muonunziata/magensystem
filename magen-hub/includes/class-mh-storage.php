<?php
/**
 * Private storage on the hub, download of study files from the portal (with retries), admin-only file access
 * (every view and download is audited) and automatic deletion of raw files.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_Storage {

	const MAX_PULL_ATTEMPTS = 12;

	public static function init() {
		add_action( 'magen_hub_pull', array( __CLASS__, 'pull_all' ) );
		add_action( 'magen_hub_pull_now', array( __CLASS__, 'pull_all' ) );
		add_action( 'magen_hub_cleanup', array( __CLASS__, 'auto_delete' ) );
		add_action( 'admin_post_magen_hub_file', array( __CLASS__, 'admin_serve' ) );
	}

	public static function default_private_dir() {
		$parent = dirname( untrailingslashit( ABSPATH ) );
		if ( is_dir( $parent ) && wp_is_writable( $parent ) ) {
			return trailingslashit( $parent ) . 'magen-hub-privado';
		}
		$up = wp_upload_dir( null, false );
		return trailingslashit( $up['basedir'] ) . 'magen-hub-' . strtolower( wp_generate_password( 16, false, false ) );
	}

	public static function dir() {
		$d = (string) Magen_Hub::setting( 'private_dir' );
		if ( '' === $d ) {
			$d = self::default_private_dir();
			$s = Magen_Hub::settings();
			$s['private_dir'] = $d;
			update_option( 'magen_hub_settings', $s );
		}
		self::prepare_dir( $d );
		return untrailingslashit( $d );
	}

	public static function prepare_dir( $d ) {
		if ( ! $d ) {
			return false;
		}
		if ( ! is_dir( $d ) && ! wp_mkdir_p( $d ) ) {
			return false;
		}
		$files = array(
			'.htaccess'  => "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\nOptions -Indexes\n",
			'index.php'  => "<?php\nhttp_response_code( 404 );\n",
			'index.html' => '',
			'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $files as $f => $c ) {
			if ( ! file_exists( $d . '/' . $f ) ) {
				@file_put_contents( $d . '/' . $f, $c );
			}
		}
		return true;
	}

	public static function is_inside_webroot() {
		return 0 === strpos( wp_normalize_path( self::dir() ), wp_normalize_path( ABSPATH ) );
	}

	public static function rel( $abs ) {
		return ltrim( substr( wp_normalize_path( $abs ), strlen( wp_normalize_path( self::dir() ) ) ), '/' );
	}

	public static function abs( $rel ) {
		return self::dir() . '/' . ltrim( str_replace( array( '..', '\\' ), '', (string) $rel ), '/' );
	}

	public static function req_dir( $uid ) {
		$dir = self::dir() . '/' . preg_replace( '/[^a-z0-9]/', '', $uid );
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		return $dir;
	}

	public static function ext_of( $name ) {
		$name = strtolower( $name );
		foreach ( array( 'fastq.gz', 'fq.gz', 'vcf.gz' ) as $d ) {
			if ( substr( $name, -strlen( $d ) - 1 ) === '.' . $d ) {
				return $d;
			}
		}
		$p = strrpos( $name, '.' );
		return false === $p ? '' : substr( $name, $p + 1 );
	}

	public static function store_bytes( $bytes, $name, $uid ) {
		$dest = self::req_dir( $uid ) . '/' . strtolower( wp_generate_password( 16, false, false ) ) . '.bin';
		if ( false === @file_put_contents( $dest, $bytes ) ) {
			return new WP_Error( 'write', 'No se pudo guardar el archivo en la carpeta privada.' );
		}
		@chmod( $dest, 0640 );
		$name = sanitize_file_name( $name );
		return array(
			'name'   => $name,
			'ext'    => self::ext_of( $name ),
			'size'   => strlen( $bytes ),
			'sha256' => hash( 'sha256', $bytes ),
			'path'   => self::rel( $dest ),
			'at'     => time(),
		);
	}

	public static function delete_file( $rel ) {
		$p = self::abs( $rel );
		if ( $rel && is_file( $p ) ) {
			@unlink( $p );
		}
	}

	/* ---------- pulling study files from the portal ---------- */

	public static function schedule_pull() {
		if ( ! wp_next_scheduled( 'magen_hub_pull_now' ) ) {
			wp_schedule_single_event( time(), 'magen_hub_pull_now' );
		}
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	public static function pull_all() {
		global $wpdb;
		if ( get_transient( 'magen_hub_pull_lock' ) ) {
			return;
		}
		set_transient( 'magen_hub_pull_lock', 1, 15 * MINUTE_IN_SECONDS );
		$t    = Magen_Hub_DB::t( 'requests' );
		$rows = $wpdb->get_results( "SELECT id FROM $t WHERE files LIKE '%\"pulled\":0%' ORDER BY id ASC LIMIT 20" ); // phpcs:ignore
		foreach ( (array) $rows as $row ) {
			self::pull_request( (int) $row->id );
		}
		delete_transient( 'magen_hub_pull_lock' );
	}

	public static function pull_request( $id ) {
		$r = Magen_Hub_DB::get( $id );
		if ( ! $r ) {
			return;
		}
		$s       = Magen_Hub::settings();
		$files   = $r['files'];
		$all_ok  = true;
		$changed = false;
		foreach ( $files as $i => $f ) {
			if ( ! empty( $f['pulled'] ) ) {
				continue;
			}
			if ( ! empty( $f['next_try'] ) && (int) $f['next_try'] > time() ) {
				$all_ok = false;
				continue;
			}
			if ( (int) ( isset( $f['attempts'] ) ? $f['attempts'] : 0 ) >= self::MAX_PULL_ATTEMPTS ) {
				$all_ok = false;
				continue;
			}
			$changed = true;
			$res     = self::pull_one( $r, $f, $s );
			if ( is_wp_error( $res ) ) {
				$files[ $i ]['attempts'] = (int) ( isset( $f['attempts'] ) ? $f['attempts'] : 0 ) + 1;
				$files[ $i ]['error']    = $res->get_error_message();
				$files[ $i ]['next_try'] = time() + min( 6 * HOUR_IN_SECONDS, 60 * pow( 2, $files[ $i ]['attempts'] - 1 ) );
				$all_ok                  = false;
				Magen_Hub_DB::audit( 'pull_error', $r['id'], $f['name'] . ': ' . $res->get_error_message() );
			} else {
				$files[ $i ] = array_merge( $f, $res, array( 'pulled' => time(), 'error' => '' ) );
				Magen_Hub_DB::audit( 'pull_ok', $r['id'], $f['name'] );
				/**
				 * A study file is now on the hub (e.g. to start an automatic pipeline).
				 *
				 * @param array  $request Request row.
				 * @param array  $file    File record.
				 * @param string $path    Absolute path of the private copy.
				 */
				do_action( 'magen_hub_file_ready', $r, $files[ $i ], self::abs( $res['path'] ) );
			}
		}
		if ( $changed ) {
			Magen_Hub_DB::update( $r['id'], array( 'files' => $files ) );
		}
		if ( $changed && $all_ok ) {
			Magen_Hub_API::enqueue( '/magen-portal/v1/events', array( 'type' => 'files_received', 'uid' => $r['uid'] ) );
		}
	}

	/** Stream one file to disk and check its SHA-256. */
	private static function pull_one( $r, $f, $s ) {
		if ( ! $s['portal_url'] || ! $s['shared_secret'] ) {
			return new WP_Error( 'cfg', 'Falta la URL del portal o la clave compartida.' );
		}
		$route = '/magen-portal/v1/file/' . $r['uid'] . '/' . $f['id'];
		$dest  = self::req_dir( $r['uid'] ) . '/' . strtolower( wp_generate_password( 16, false, false ) ) . '.bin';
		$res   = wp_remote_get( add_query_arg( 'rest_route', $route, trailingslashit( $s['portal_url'] ) ), array(
			'timeout'  => 600,
			'stream'   => true,
			'filename' => $dest,
			'headers'  => Magen_Hub_Signer::headers( $s['shared_secret'], 'GET', $route, '' ),
		) );
		if ( is_wp_error( $res ) ) {
			@unlink( $dest );
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code ) {
			$body = @file_get_contents( $dest, false, null, 0, 2000 );
			@unlink( $dest );
			$j = json_decode( (string) $body, true );
			return new WP_Error( 'http', 'HTTP ' . $code . ( isset( $j['message'] ) ? ': ' . $j['message'] : '' ) );
		}
		$sha = hash_file( 'sha256', $dest );
		if ( ! empty( $f['sha256'] ) && ! hash_equals( (string) $f['sha256'], $sha ) ) {
			@unlink( $dest );
			return new WP_Error( 'hash', 'El archivo llegó incompleto o dañado (huella distinta).' );
		}
		@chmod( $dest, 0640 );
		return array( 'path' => self::rel( $dest ), 'size' => filesize( $dest ), 'sha256' => $sha );
	}

	/* ---------- admin access (audited) ---------- */

	public static function admin_url( $request_id, $kind, $fid = '', $inline = false, $payment_index = -1 ) {
		$args = array( 'action' => 'magen_hub_file', 'r' => (int) $request_id, 'k' => $kind, 'f' => $fid );
		if ( $inline ) {
			$args['inline'] = 1;
		}
		if ( $payment_index >= 0 ) {
			$args['p'] = (int) $payment_index;
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'magen_hub_file_' . (int) $request_id );
	}

	public static function admin_serve() {
		$id = isset( $_GET['r'] ) ? absint( $_GET['r'] ) : 0; // phpcs:ignore
		$kind_ok = isset( $_GET['k'] ) && 'receipt' === $_GET['k'] && current_user_can( Magen_Hub::payment_cap() ); // phpcs:ignore
		if ( ! ( Magen_Hub::can() || $kind_ok ) || ! check_admin_referer( 'magen_hub_file_' . $id ) ) {
			wp_die( 'No autorizado.', 'MAGEN Hub', array( 'response' => 403 ) );
		}
		$r    = Magen_Hub_DB::get( $id );
		$kind = isset( $_GET['k'] ) ? sanitize_key( $_GET['k'] ) : ''; // phpcs:ignore
		$fid  = isset( $_GET['f'] ) ? sanitize_key( $_GET['f'] ) : ''; // phpcs:ignore
		$file = null;
		if ( $r ) {
			if ( 'report' === $kind ) {
				$file = $r['report'];
			} elseif ( 'receipt' === $kind ) {
				if ( isset( $_GET['p'] ) ) { // phpcs:ignore
					$pi   = absint( $_GET['p'] ); // phpcs:ignore
					$file = isset( $r['payments'][ $pi ]['receipt'] ) ? $r['payments'][ $pi ]['receipt'] : null;
				} else {
					$file = isset( $r['payment']['receipt'] ) ? $r['payment']['receipt'] : null;
				}
			} else {
				foreach ( $r['files'] as $f ) {
					if ( $f['id'] === $fid ) {
						$file = $f;
					}
				}
			}
		}
		if ( ! $file || empty( $file['path'] ) || ! empty( $file['deleted'] ) || ! is_file( self::abs( $file['path'] ) ) ) {
			wp_die( 'Archivo no disponible (aún no llegó del portal o ya se borró).', 'MAGEN Hub', array( 'response' => 404 ) );
		}
		$inline = ! empty( $_GET['inline'] ); // phpcs:ignore
		Magen_Hub_DB::audit( ( $inline ? 'view_' : 'download_' ) . $kind, $r['id'], $file['name'] );
		self::send_file( self::abs( $file['path'] ), $file['name'], $inline );
	}

	public static function send_file( $path, $name, $inline = false ) {
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		$ext  = self::ext_of( $name );
		$mime = array( 'pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp' );
		$type = isset( $mime[ $ext ] ) ? $mime[ $ext ] : 'application/octet-stream';
		header( 'Content-Type: ' . $type );
		header( 'Content-Disposition: ' . ( $inline && 'application/octet-stream' !== $type ? 'inline' : 'attachment' ) . '; filename="' . str_replace( '"', '', $name ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'" );
		readfile( $path );
		exit;
	}

	/* ---------- automatic deletion ---------- */

	public static function auto_delete() {
		$days = (int) Magen_Hub::setting( 'delete_days' );
		if ( $days <= 0 ) {
			return;
		}
		$limit = time() - $days * DAY_IN_SECONDS;
		foreach ( Magen_Hub_DB::query( array( 'status' => 'listo' ) ) as $r ) {
			if ( strtotime( $r['updated'] . ' UTC' ) > $limit ) {
				continue;
			}
			self::delete_raw( $r, 'auto_delete' );
		}
	}

	public static function delete_raw( $r, $reason ) {
		$files   = $r['files'];
		$changed = false;
		foreach ( $files as $i => $f ) {
			if ( empty( $f['deleted'] ) && ! empty( $f['pulled'] ) ) {
				self::delete_file( isset( $f['path'] ) ? $f['path'] : '' );
				$files[ $i ]['deleted'] = time();
				$files[ $i ]['path']    = '';
				$changed                = true;
			}
		}
		if ( $changed ) {
			Magen_Hub_DB::update( $r['id'], array( 'files' => $files ) );
			Magen_Hub_DB::audit( $reason, $r['id'], 'Archivos originales borrados' );
		}
	}
}
