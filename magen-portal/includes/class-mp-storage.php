<?php
/**
 * Private storage (outside the public uploads folder), validated uploads, signed expiring download links,
 * and automatic deletion of raw files.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Portal_Storage {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_serve' ), 1 );
	}

	/** Prefer a folder next to (not inside) the WordPress root; fall back to a locked random folder in uploads. */
	public static function default_private_dir() {
		$parent = dirname( untrailingslashit( ABSPATH ) );
		if ( is_dir( $parent ) && wp_is_writable( $parent ) && @is_readable( $parent ) ) {
			return trailingslashit( $parent ) . 'magen-portal-privado';
		}
		$up = wp_upload_dir( null, false );
		return trailingslashit( $up['basedir'] ) . 'magen-privado-' . strtolower( wp_generate_password( 16, false, false ) );
	}

	public static function dir() {
		$d = (string) Magen_Portal::setting( 'private_dir' );
		if ( '' === $d ) {
			$d = self::default_private_dir();
			$s = Magen_Portal::settings();
			$s['private_dir'] = $d;
			update_option( 'magen_portal_settings', $s );
		}
		self::prepare_dir( $d );
		return untrailingslashit( $d );
	}

	/** Create the folder and deny any web access to it, whatever the web server. */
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

	/** True when the private folder is inside the public web root (still protected, but less ideal). */
	public static function is_inside_webroot() {
		$d = wp_normalize_path( self::dir() );
		return 0 === strpos( $d, wp_normalize_path( ABSPATH ) );
	}

	/* ---------- uploads ---------- */

	public static function report_types() {
		return array( 'pdf', 'vcf', 'vcf.gz', 'fastq', 'fq', 'fastq.gz', 'fq.gz' );
	}

	public static function receipt_types() {
		return array( 'jpg', 'jpeg', 'png', 'webp', 'pdf' );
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

	/** Check the first bytes so a renamed file cannot pass as another type. */
	public static function content_ok( $path, $ext ) {
		$fh = @fopen( $path, 'rb' );
		if ( ! $fh ) {
			return false;
		}
		$head = (string) fread( $fh, 64 );
		fclose( $fh );
		switch ( $ext ) {
			case 'pdf':
				return 0 === strpos( $head, '%PDF' );
			case 'vcf':
				return 0 === strpos( $head, '##fileformat=VCF' );
			case 'fastq':
			case 'fq':
				return 0 === strpos( $head, '@' );
			case 'vcf.gz':
			case 'fastq.gz':
			case 'fq.gz':
				return "\x1f\x8b" === substr( $head, 0, 2 );
			case 'jpg':
			case 'jpeg':
				return "\xFF\xD8\xFF" === substr( $head, 0, 3 );
			case 'png':
				return "\x89PNG" === substr( $head, 0, 4 );
			case 'webp':
				return 'RIFF' === substr( $head, 0, 4 ) && 'WEBP' === substr( $head, 8, 4 );
		}
		return false;
	}

	/**
	 * Normalise $_FILES[field] (single or multiple) into a list.
	 */
	public static function files_list( $field ) {
		if ( empty( $_FILES[ $field ] ) || ! is_array( $_FILES[ $field ]['name'] ) ) {
			if ( ! empty( $_FILES[ $field ]['name'] ) ) {
				return array( $_FILES[ $field ] ); // phpcs:ignore
			}
			return array();
		}
		$out = array();
		foreach ( $_FILES[ $field ]['name'] as $i => $n ) { // phpcs:ignore
			if ( '' === $n ) {
				continue;
			}
			$out[] = array(
				'name'     => $n,
				'tmp_name' => $_FILES[ $field ]['tmp_name'][ $i ], // phpcs:ignore
				'size'     => $_FILES[ $field ]['size'][ $i ], // phpcs:ignore
				'error'    => $_FILES[ $field ]['error'][ $i ], // phpcs:ignore
			);
		}
		return $out;
	}

	/**
	 * Move an uploaded file into the request's private folder under a random name.
	 *
	 * @return array|WP_Error File record.
	 */
	public static function store_upload( $f, $uid, $allowed, $max_bytes ) {
		if ( ! empty( $f['error'] ) ) {
			$msg = in_array( (int) $f['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true )
				? sprintf( 'El archivo «%s» supera el tamaño máximo que admite el servidor.', $f['name'] )
				: sprintf( 'No se pudo recibir «%s» (error %d).', $f['name'], (int) $f['error'] );
			return new WP_Error( 'upload', $msg );
		}
		if ( ! is_uploaded_file( $f['tmp_name'] ) ) {
			return new WP_Error( 'upload', 'Archivo no válido.' );
		}
		$name = sanitize_file_name( wp_basename( $f['name'] ) );
		$ext  = self::ext_of( $name );
		if ( ! in_array( $ext, $allowed, true ) ) {
			return new WP_Error( 'type', sprintf( '«%s»: tipo no permitido. Formatos aceptados: %s.', $name, strtoupper( implode( ', ', $allowed ) ) ) );
		}
		if ( (int) $f['size'] > $max_bytes ) {
			return new WP_Error( 'size', sprintf( '«%s» supera el máximo de %s.', $name, size_format( $max_bytes ) ) );
		}
		if ( ! self::content_ok( $f['tmp_name'], $ext ) ) {
			return new WP_Error( 'content', sprintf( 'El contenido de «%s» no corresponde a un archivo %s.', $name, strtoupper( $ext ) ) );
		}
		$dir = self::dir() . '/' . preg_replace( '/[^a-z0-9]/', '', $uid );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'dir', 'No se pudo preparar la carpeta privada. Avisa al administrador.' );
		}
		$id   = strtolower( wp_generate_password( 16, false, false ) );
		$dest = $dir . '/' . $id . '.bin';
		if ( ! @move_uploaded_file( $f['tmp_name'], $dest ) ) {
			return new WP_Error( 'move', 'No se pudo guardar el archivo.' );
		}
		@chmod( $dest, 0640 );
		return array(
			'id'     => $id,
			'name'   => $name,
			'ext'    => $ext,
			'size'   => (int) filesize( $dest ),
			'sha256' => hash_file( 'sha256', $dest ),
			'path'   => self::rel( $dest ),
			'at'     => time(),
		);
	}

	/** Store raw bytes (report sent by the hub). */
	public static function store_bytes( $bytes, $name, $uid ) {
		$dir = self::dir() . '/' . preg_replace( '/[^a-z0-9]/', '', $uid );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'dir', 'No se pudo preparar la carpeta privada.' );
		}
		$id   = strtolower( wp_generate_password( 16, false, false ) );
		$dest = $dir . '/' . $id . '.bin';
		if ( false === @file_put_contents( $dest, $bytes ) ) {
			return new WP_Error( 'write', 'No se pudo guardar el archivo.' );
		}
		$name = sanitize_file_name( $name );
		return array(
			'id'     => $id,
			'name'   => $name,
			'ext'    => self::ext_of( $name ),
			'size'   => strlen( $bytes ),
			'sha256' => hash( 'sha256', $bytes ),
			'path'   => self::rel( $dest ),
			'at'     => time(),
		);
	}

	/** Paths are stored relative to the private folder, so the folder can be moved. */
	public static function rel( $abs ) {
		return ltrim( substr( wp_normalize_path( $abs ), strlen( wp_normalize_path( self::dir() ) ) ), '/' );
	}

	public static function abs( $rel ) {
		$rel = str_replace( array( '..', '\\' ), '', (string) $rel );
		return self::dir() . '/' . ltrim( $rel, '/' );
	}

	public static function delete_file( $rel ) {
		$p = self::abs( $rel );
		if ( $rel && is_file( $p ) ) {
			@unlink( $p );
		}
	}

	/* ---------- signed links ---------- */

	private static function key() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|magen-portal-links' );
	}

	/**
	 * @param string $kind file|receipt|report
	 */
	public static function link( $request_id, $kind, $file_id = '' ) {
		$min   = max( 1, (int) Magen_Portal::setting( 'link_minutes' ) );
		$data  = array( (int) $request_id, $kind, (string) $file_id, get_current_user_id(), time() + $min * 60 );
		$token = rtrim( strtr( base64_encode( wp_json_encode( $data ) ), '+/', '-_' ), '=' );
		$sig   = hash_hmac( 'sha256', $token, self::key() );
		return add_query_arg( 'magen_dl', $token . '.' . $sig, home_url( '/' ) );
	}

	public static function maybe_serve() {
		if ( empty( $_GET['magen_dl'] ) ) { // phpcs:ignore
			return;
		}
		$raw = sanitize_text_field( wp_unslash( $_GET['magen_dl'] ) ); // phpcs:ignore
		$parts = explode( '.', $raw );
		if ( 2 !== count( $parts ) || ! hash_equals( hash_hmac( 'sha256', $parts[0], self::key() ), $parts[1] ) ) {
			self::deny( 'Enlace no válido.' );
		}
		$data = json_decode( base64_decode( strtr( $parts[0], '-_', '+/' ) ), true );
		if ( ! is_array( $data ) || 5 !== count( $data ) ) {
			self::deny( 'Enlace no válido.' );
		}
		list( $rid, $kind, $fid, $uid, $exp ) = $data;
		if ( time() > (int) $exp ) {
			self::deny( 'El enlace caducó. Vuelve a tu perfil y pulsa de nuevo «Descargar».' );
		}
		if ( ! is_user_logged_in() || ( get_current_user_id() !== (int) $uid ) ) {
			self::deny( 'Inicia sesión con tu cuenta para descargar este archivo.' );
		}
		$r = Magen_Portal_DB::get( (int) $rid );
		if ( ! $r || ( (int) $r['user_id'] !== get_current_user_id() && ! apply_filters( 'magen_portal_staff_can_download', current_user_can( 'manage_options' ), $kind, $r ) ) ) {
			self::deny( 'No tienes acceso a este archivo.' );
		}
		$file = null;
		if ( 'report' === $kind || 'report_view' === $kind ) {
			$file = $r['report'];
		} elseif ( 'structure' === $kind ) {
			// View only: served as plain atoms to the 3D viewer of the owner's result page, never as a download.
			$p = isset( $r['report']['proteins'][ (int) $fid ] ) ? $r['report']['proteins'][ (int) $fid ] : null;
			if ( ! $p || empty( $p['path'] ) || ! is_file( self::abs( $p['path'] ) ) ) {
				self::deny( 'Este archivo ya no está disponible en el portal.' );
			}
			if ( empty( $_SERVER['HTTP_X_MAGEN_VIEWER'] ) ) { // phpcs:ignore
				self::deny( 'La estructura 3D solo se puede ver en la página de resultado.' );
			}
			self::send_structure( self::abs( $p['path'] ) );
		} elseif ( 'receipt' === $kind ) {
			$file = isset( $r['payment']['receipt'] ) ? $r['payment']['receipt'] : null;
		} else {
			foreach ( $r['files'] as $f ) {
				if ( $f['id'] === $fid ) {
					$file = $f;
				}
			}
		}
		if ( ! $file || empty( $file['path'] ) || ! empty( $file['deleted'] ) || ! is_file( self::abs( $file['path'] ) ) ) {
			self::deny( 'Este archivo ya no está disponible en el portal.' );
		}
		Magen_Portal_DB::audit( 'report_view' === $kind ? 'view_report' : 'download_' . $kind, $r['id'], $file['name'] );
		self::send_file( self::abs( $file['path'] ), $file['name'], 'report_view' === $kind );
	}

	private static function send_structure( $path ) {
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: no-store, private' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );
		readfile( $path );
		exit;
	}

	public static function send_file( $path, $name, $inline = false ) {
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		$ext  = self::ext_of( $name );
		$mime = array( 'pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp' );
		header( 'Content-Type: ' . ( isset( $mime[ $ext ] ) ? $mime[ $ext ] : 'application/octet-stream' ) );
		header( 'Content-Disposition: ' . ( $inline && 'pdf' === $ext ? 'inline' : 'attachment' ) . '; filename="' . str_replace( '"', '', $name ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' );
		if ( $inline ) {
			header( 'X-Frame-Options: SAMEORIGIN' );
		}
		readfile( $path );
		exit;
	}

	private static function deny( $msg ) {
		$l = isset( $_GET['mp_lang'] ) ? Magen_Portal_I18n::valid( sanitize_key( $_GET['mp_lang'] ) ) : ''; // phpcs:ignore
		$l = $l ? $l : ( is_user_logged_in() ? Magen_Portal_I18n::user_lang( get_current_user_id() ) : 'es' );
		Magen_Portal_I18n::with_lang( $l, function () use ( $msg ) {
			wp_die( esc_html( Magen_Portal_I18n::t( $msg ) ), 'MAGEN', array( 'response' => 403, 'link_url' => esc_url( Magen_Portal::portal_url() ), 'link_text' => Magen_Portal_I18n::t( 'Ir a mi perfil' ) ) );
		} );
	}

	/* ---------- automatic deletion ---------- */

	/** Daily: delete raw study files N days after the request is ready. The final report and receipts are kept. */
	public static function auto_delete() {
		$days = (int) Magen_Portal::setting( 'delete_days' );
		if ( $days <= 0 ) {
			return;
		}
		$limit = time() - $days * DAY_IN_SECONDS;
		foreach ( Magen_Portal_DB::query( array( 'status' => 'listo' ) ) as $r ) {
			if ( strtotime( $r['updated'] . ' UTC' ) > $limit ) {
				continue;
			}
			self::delete_raw( $r, 'auto_delete' );
		}
	}

	public static function delete_raw( $r, $reason ) {
		$changed = false;
		$files   = $r['files'];
		foreach ( $files as $i => $f ) {
			if ( empty( $f['deleted'] ) ) {
				self::delete_file( $f['path'] );
				$files[ $i ]['deleted'] = time();
				$files[ $i ]['path']    = '';
				$changed                = true;
			}
		}
		if ( $changed ) {
			Magen_Portal_DB::update( $r['id'], array( 'files' => $files ) );
			Magen_Portal_DB::audit( $reason, $r['id'], count( $files ) . ' archivo(s)' );
		}
	}
}
