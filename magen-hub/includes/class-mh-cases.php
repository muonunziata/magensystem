<?php
/**
 * «Antes y después»: laboratory report (before) next to the Magen Fold result (after), view only.
 *
 * Each case is a folder in the private directory (outside the web root when possible) with a caso.json
 * and one WebP per page. The PDFs never reach the site. Pages are served only to people who can enter
 * the «Analizadores» page, only to the page's own script (custom header), and are drawn on a canvas
 * with a watermark. Data packages are built with herramientas/casos-antes-despues/preparar.py.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_Cases {

	const ID   = '/^[a-z0-9][a-z0-9-]{0,39}$/';
	const PAGE = '/^[a-z0-9][a-z0-9-]{0,39}\.webp$/';
	/** Result versions of Magen Fold, in display order. */
	const VERSIONS = array( 'completo-es', 'completo-en', 'paciente-es', 'paciente-en' );

	public static function init() {
		add_action( 'admin_post_magen_hub_cases_upload', array( __CLASS__, 'do_upload' ) );
		add_action( 'admin_post_magen_hub_cases_folder', array( __CLASS__, 'do_folder' ) );
		add_action( 'admin_post_magen_hub_cases_clear', array( __CLASS__, 'do_clear' ) );
	}

	public static function dir() {
		$d = Magen_Hub_Storage::dir() . '/casos-antes-despues';
		Magen_Hub_Storage::prepare_dir( $d );
		return $d;
	}

	/** All valid cases, ordered. Only the fields the page needs. */
	public static function all() {
		$out  = array();
		$base = self::dir();
		foreach ( (array) glob( $base . '/*/caso.json' ) as $f ) {
			$id = basename( dirname( $f ) );
			$c  = json_decode( (string) file_get_contents( $f ), true ); // phpcs:ignore
			if ( ! preg_match( self::ID, $id ) || ! is_array( $c ) || empty( $c['lab'] ) || empty( $c['mag'] ) ) {
				continue;
			}
			$mag = array();
			foreach ( self::VERSIONS as $v ) {
				if ( ! empty( $c['mag'][ $v ] ) ) {
					$mag[ $v ] = self::pages( $c['mag'][ $v ] );
				}
			}
			$out[] = array(
				'id'     => $id,
				'code'   => sanitize_text_field( isset( $c['code'] ) ? $c['code'] : $id ),
				'group'  => isset( $c['group'] ) && 'clinico' === $c['group'] ? 'clinico' : 'prueba',
				'order'  => isset( $c['order'] ) ? (int) $c['order'] : 999,
				'title'  => sanitize_text_field( isset( $c['title'] ) ? $c['title'] : '' ),
				'gene'   => sanitize_text_field( isset( $c['gene'] ) ? $c['gene'] : '' ),
				'study'  => sanitize_text_field( isset( $c['study'] ) ? $c['study'] : '' ),
				'result' => sanitize_text_field( isset( $c['result'] ) ? $c['result'] : '' ),
				'lab'    => self::pages( $c['lab'] ),
				'mag'    => $mag,
			);
		}
		usort( $out, function ( $a, $b ) { return $a['order'] - $b['order']; } );
		return array_values( array_filter( $out, function ( $c ) { return $c['lab'] && $c['mag']; } ) );
	}

	private static function pages( $list ) {
		$out = array();
		foreach ( (array) $list as $p ) {
			if ( is_array( $p ) && isset( $p['f'] ) && preg_match( self::PAGE, $p['f'] ) ) {
				$out[] = array( 'f' => $p['f'], 'w' => max( 1, (int) $p['w'] ), 'h' => max( 1, (int) $p['h'] ) );
			}
		}
		return $out;
	}

	/** Image of one page, for the viewer's own fetch only (it sends X-Magen-Case). Called after the page's access check. */
	public static function serve() {
		$id = isset( $_GET['caso'] ) ? sanitize_key( wp_unslash( $_GET['caso'] ) ) : ''; // phpcs:ignore
		$f  = isset( $_GET['pag'] ) ? sanitize_file_name( wp_unslash( $_GET['pag'] ) ) : ''; // phpcs:ignore
		$p  = self::dir() . '/' . $id . '/' . $f;
		if ( empty( $_SERVER['HTTP_X_MAGEN_CASE'] ) || ! preg_match( self::ID, $id ) || ! preg_match( self::PAGE, $f ) || ! is_file( $p ) ) {
			status_header( 404 );
			exit;
		}
		if ( 'lab-1.webp' === $f ) {
			Magen_Hub_Analyzers::touch( 'an_case', $id );
		}
		nocache_headers();
		header( 'Content-Type: image/webp' );
		header( 'Content-Length: ' . filesize( $p ) );
		header( 'Content-Disposition: inline' );
		header( 'Cache-Control: private, no-store' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		readfile( $p ); // phpcs:ignore
		exit;
	}

	/* ---------- data packages (admin) ---------- */

	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( $action ) ) {
			wp_die( 'No autorizado.', 'MAGEN Hub', array( 'response' => 403 ) );
		}
	}

	private static function back( $msg, $ok = true ) {
		$to = isset( $_POST['_mh_back'] ) ? esc_url_raw( wp_unslash( $_POST['_mh_back'] ) ) : ''; // phpcs:ignore
		$to = $to && Magen_Hub_Console::back_ok( $to ) ? $to : Magen_Hub_Console::url( array( 'v' => 'analizadores' ) );
		wp_safe_redirect( add_query_arg( array( 'magen_msg' => rawurlencode( $msg ), 'magen_ok' => $ok ? 1 : 0 ), remove_query_arg( array( 'magen_msg', 'magen_ok' ), $to ) ) );
		exit;
	}

	private static function rmdir( $d ) {
		foreach ( (array) glob( $d . '/*' ) as $f ) {
			is_dir( $f ) ? self::rmdir( $f ) : @unlink( $f ); // phpcs:ignore
		}
		@rmdir( $d ); // phpcs:ignore
	}

	/** One or more zips: «<id>/caso.json» + «<id>/<page>.webp». A case in the zip replaces the one with the same id. */
	public static function do_upload() {
		self::guard( 'magen_hub_cases_upload' );
		if ( ! class_exists( 'ZipArchive' ) ) {
			self::back( 'Este servidor no tiene la extensión Zip de PHP. Pide al hosting que la active.', false );
		}
		$files = isset( $_FILES['zips'] ) ? $_FILES['zips'] : array(); // phpcs:ignore
		$names = isset( $files['tmp_name'] ) ? (array) $files['tmp_name'] : array();
		$done  = array();
		$bad   = 0;
		foreach ( $names as $i => $tmp ) {
			if ( ! $tmp || ! is_uploaded_file( $tmp ) || ! empty( $files['error'][ $i ] ) ) {
				$bad++;
				continue;
			}
			$done = array_merge( $done, self::import( $tmp, $bad ) );
		}
		if ( ! $names || ( ! $done && ! $bad ) ) {
			self::back( 'No llegó ningún archivo. Si el zip es grande, puede superar el límite de subida del hosting (' . size_format( wp_max_upload_size() ) . ').', false );
		}
		Magen_Hub_DB::audit( 'cases_upload', 0, count( $done ) . ' casos' );
		self::back( sprintf( '%d casos cargados.', count( $done ) ) . ( $bad ? ' ' . sprintf( '%d archivos no se pudieron leer.', $bad ) : '' ), ! $bad );
	}

	private static function import( $zip_path, &$bad ) {
		$z = new ZipArchive();
		if ( true !== $z->open( $zip_path ) ) {
			$bad++;
			return array();
		}
		$cases = array();
		for ( $i = 0; $i < $z->numFiles; $i++ ) {
			$n = $z->getNameIndex( $i );
			if ( preg_match( '#^(?:casos/)?([a-z0-9][a-z0-9-]{0,39})/(caso\.json|[a-z0-9][a-z0-9-]{0,39}\.webp)$#', $n, $m ) ) {
				$cases[ $m[1] ][ $m[2] ] = $i;
			}
		}
		$ok = array();
		foreach ( $cases as $id => $entries ) {
			if ( ! isset( $entries['caso.json'] ) ) {
				continue;
			}
			$meta = json_decode( (string) $z->getFromIndex( $entries['caso.json'] ), true );
			if ( ! is_array( $meta ) || empty( $meta['lab'] ) || empty( $meta['mag'] ) ) {
				continue;
			}
			$tmp = self::dir() . '/.' . $id . '-' . wp_generate_password( 6, false, false );
			wp_mkdir_p( $tmp );
			$valid = true;
			foreach ( $entries as $name => $idx ) {
				$data = (string) $z->getFromIndex( $idx );
				if ( 'caso.json' !== $name && ( 'RIFF' !== substr( $data, 0, 4 ) || 'WEBP' !== substr( $data, 8, 4 ) ) ) {
					$valid = false; // Only real WebP images get in.
					break;
				}
				file_put_contents( $tmp . '/' . $name, $data ); // phpcs:ignore
			}
			if ( ! $valid ) {
				self::rmdir( $tmp );
				continue;
			}
			$dest = self::dir() . '/' . $id;
			if ( is_dir( $dest ) ) {
				self::rmdir( $dest );
			}
			rename( $tmp, $dest ); // phpcs:ignore
			$ok[] = $id;
		}
		$z->close();
		return $ok;
	}

	/** Inbox for zips copied by FTP or the hosting file manager when the upload limit is too small. */
	public static function inbox() {
		$up = wp_upload_dir( null, false );
		return trailingslashit( $up['basedir'] ) . 'magen-hub-casos';
	}

	public static function inbox_label() {
		return 'wp-content/' . ltrim( substr( wp_normalize_path( self::inbox() ), strlen( wp_normalize_path( WP_CONTENT_DIR ) ) ), '/' ) . '/';
	}

	public static function inbox_count() {
		return is_dir( self::inbox() ) ? count( (array) glob( self::inbox() . '/*.zip' ) ) : 0;
	}

	/** Imports every zip in the inbox and deletes it (the zips must not stay in a public folder). */
	public static function do_folder() {
		self::guard( 'magen_hub_cases_folder' );
		if ( ! class_exists( 'ZipArchive' ) ) {
			self::back( 'Este servidor no tiene la extensión Zip de PHP. Pide al hosting que la active.', false );
		}
		$zips = is_dir( self::inbox() ) ? (array) glob( self::inbox() . '/*.zip' ) : array();
		if ( ! $zips ) {
			wp_mkdir_p( self::inbox() );
			self::back( 'No hay zips en ' . self::inbox_label() . '. Cópialos ahí y vuelve a pulsar.', false );
		}
		$done = array();
		$bad  = 0;
		foreach ( $zips as $z ) {
			$done = array_merge( $done, self::import( $z, $bad ) );
			@unlink( $z ); // phpcs:ignore
		}
		Magen_Hub_DB::audit( 'cases_upload', 0, count( $done ) . ' casos (carpeta)' );
		self::back( sprintf( '%d casos cargados desde la carpeta; los zips se borraron de ahí.', count( $done ) ) . ( $bad ? ' ' . sprintf( '%d archivos no se pudieron leer.', $bad ) : '' ), ! $bad );
	}

	public static function do_clear() {
		self::guard( 'magen_hub_cases_clear' );
		$n = 0;
		foreach ( (array) glob( self::dir() . '/*', GLOB_ONLYDIR ) as $d ) {
			if ( preg_match( self::ID, basename( $d ) ) ) {
				self::rmdir( $d );
				$n++;
			}
		}
		Magen_Hub_DB::audit( 'cases_clear', 0, $n . ' casos' );
		self::back( sprintf( '%d casos borrados.', $n ) );
	}
}
