<?php
/**
 * Hand-off to the NGS AlphaFold Analyzer (plugin «NGS Somatic Variant AlphaFold Analyzer» on the same site).
 *
 * The analyzer runs in the browser, so the hub opens the analyzer page with a short-lived signed token; a small
 * script fetches the private file (only for staff with the hub capability) and gives it to the analyzer's own
 * «autodetect» loader (window.handleQuickAutodetectFile or the #quickFileInput field). Nothing is made public.
 *
 * Other pipelines can use the action «magen_hub_file_ready» (fired when a file arrives from the portal) and the
 * filter «magen_hub_analyzer_url».
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_NGS {

	/** File types the analyzer can read directly (FASTQ needs variant calling first). */
	public static function supported( $ext ) {
		return in_array( $ext, array( 'pdf', 'vcf', 'vcf.gz', 'txt' ), true );
	}

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ), 99 );
		add_action( 'wp_ajax_magen_hub_handoff', array( __CLASS__, 'ajax_file' ) );
	}

	public static function is_active() {
		return shortcode_exists( 'ngs_alphafold_analyzer' ) || function_exists( 'ngs_analyzer_shortcode' );
	}

	public static function detect_analyzer_url() {
		global $wpdb;
		$id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'page' AND post_content LIKE '%[ngs_alphafold_analyzer%' ORDER BY ID ASC LIMIT 1" ); // phpcs:ignore
		return $id ? get_permalink( $id ) : '';
	}

	public static function analyzer_url() {
		$u = (string) Magen_Hub::setting( 'analyzer_url' );
		if ( '' === $u ) {
			$u = self::detect_analyzer_url();
		}
		return (string) apply_filters( 'magen_hub_analyzer_url', $u );
	}

	private static function key() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|magen-hub-handoff' );
	}

	public static function token( $request_id, $file_id ) {
		$data = rtrim( strtr( base64_encode( wp_json_encode( array( (int) $request_id, (string) $file_id, get_current_user_id(), time() + 15 * MINUTE_IN_SECONDS ) ) ), '+/', '-_' ), '=' );
		return $data . '.' . hash_hmac( 'sha256', $data, self::key() );
	}

	private static function read_token( $t ) {
		$parts = explode( '.', (string) $t );
		if ( 2 !== count( $parts ) || ! hash_equals( hash_hmac( 'sha256', $parts[0], self::key() ), $parts[1] ) ) {
			return null;
		}
		$d = json_decode( base64_decode( strtr( $parts[0], '-_', '+/' ) ), true );
		if ( ! is_array( $d ) || 4 !== count( $d ) || time() > (int) $d[3] || (int) $d[2] !== get_current_user_id() ) {
			return null;
		}
		return $d;
	}

	public static function open_url( $request_id, $file_id ) {
		$base = self::analyzer_url();
		return $base ? add_query_arg( 'magen_handoff', self::token( $request_id, $file_id ), $base ) : '';
	}

	public static function maybe_enqueue() {
		if ( empty( $_GET['magen_handoff'] ) || ! Magen_Hub::can() ) { // phpcs:ignore
			return;
		}
		$t = sanitize_text_field( wp_unslash( $_GET['magen_handoff'] ) ); // phpcs:ignore
		$d = self::read_token( $t );
		if ( ! $d ) {
			return;
		}
		$r = Magen_Hub_DB::get( $d[0] );
		wp_enqueue_script( 'magen-hub-handoff', MAGEN_HUB_URL . 'assets/ngs-handoff.js', array(), MAGEN_HUB_VERSION, true );
		wp_localize_script( 'magen-hub-handoff', 'magenHandoff', array(
			'url'   => admin_url( 'admin-ajax.php' ),
			'token' => $t,
			'code'  => $r ? $r['code'] : '',
		) );
	}

	/** Returns the bytes of the requested file to staff only; .vcf.gz is decompressed for the analyzer. */
	public static function ajax_file() {
		if ( ! Magen_Hub::can() ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		$d = self::read_token( isset( $_GET['t'] ) ? sanitize_text_field( wp_unslash( $_GET['t'] ) ) : '' ); // phpcs:ignore
		if ( ! $d ) {
			wp_die( 'Enlace caducado. Vuelve a MAGEN Hub y pulsa de nuevo «Abrir en el analizador».', '', array( 'response' => 403 ) );
		}
		$r = Magen_Hub_DB::get( $d[0] );
		if ( ! $r || ! in_array( $r['status'], array( 'en_analisis', 'listo' ), true ) ) {
			wp_die( 'El pago de esta solicitud todavía no está aprobado.', '', array( 'response' => 403 ) );
		}
		$file = null;
		foreach ( $r['files'] as $f ) {
			if ( $f['id'] === $d[1] ) {
				$file = $f;
			}
		}
		if ( ! $file || empty( $file['path'] ) || ! is_file( Magen_Hub_Storage::abs( $file['path'] ) ) ) {
			wp_die( 'Archivo no disponible.', '', array( 'response' => 404 ) );
		}
		Magen_Hub_DB::audit( 'analyzer_open', $r['id'], $file['name'] );
		$path = Magen_Hub_Storage::abs( $file['path'] );
		$name = $file['name'];
		if ( 'vcf.gz' === $file['ext'] && filesize( $path ) < 150 * MB_IN_BYTES && function_exists( 'gzdecode' ) ) {
			$raw = @gzdecode( (string) file_get_contents( $path ) );
			if ( false !== $raw ) {
				while ( ob_get_level() ) {
					ob_end_clean();
				}
				nocache_headers();
				header( 'Content-Type: text/plain; charset=utf-8' );
				header( 'X-Magen-Name: ' . rawurlencode( preg_replace( '/\.gz$/i', '', $name ) ) );
				echo $raw; // phpcs:ignore
				exit;
			}
		}
		header( 'X-Magen-Name: ' . rawurlencode( $name ) );
		Magen_Hub_Storage::send_file( $path, $name );
	}
}
