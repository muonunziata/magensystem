<?php
/**
 * 3D protein structures that go with the final report (pedido de muo, 12-dic): the operator writes one variant
 * per line ("TP53 p.R175H" or "P04637 175"), the hub resolves the UniProt accession, downloads the predicted
 * structure from the public structure database and keeps a trimmed PDB (atoms only) for the portal's viewer.
 *
 * @package MagenHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Hub_Protein {

	const MAX_PROTEINS = 6;
	const API          = 'https://alphafold.ebi.ac.uk/api/prediction/';

	/** "TP53 p.R175H", "TP53 R175H", "P04637 175", "TP53" → grouped by protein, with residues to mark. */
	public static function parse( $text ) {
		$out = array();
		foreach ( preg_split( '/[\r\n;]+/', (string) $text ) as $line ) {
			$line = trim( preg_replace( '/\s+/', ' ', $line ) );
			if ( '' === $line ) {
				continue;
			}
			$parts  = explode( ' ', $line, 2 );
			$key    = strtoupper( preg_replace( '/[^A-Za-z0-9\-]/', '', $parts[0] ) );
			$change = isset( $parts[1] ) ? trim( $parts[1] ) : '';
			if ( '' === $key ) {
				continue;
			}
			$res = 0;
			if ( '' !== $change && preg_match( '/(\d{1,5})/', $change, $m ) ) {
				$res = (int) $m[1];
			}
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = array( 'key' => $key, 'marks' => array() );
			}
			if ( $res > 0 ) {
				$label = preg_replace( '/^p\./i', '', $change );
				$label = preg_match( '/[A-Za-z*]/', $label ) ? 'p.' . $label : '#' . $res; // "175" alone → "#175".
				$out[ $key ]['marks'][] = array( 'res' => $res, 'label' => sanitize_text_field( $label ) );
			}
		}
		return array_slice( array_values( $out ), 0, self::MAX_PROTEINS );
	}

	public static function is_uniprot( $k ) {
		return (bool) preg_match( '/^([OPQ][0-9][A-Z0-9]{3}[0-9]|[A-NR-Z][0-9]([A-Z][A-Z0-9]{2}[0-9]){1,2})$/', $k );
	}

	/** Gene symbol → UniProt accession: the analyzer's own table when it is installed, else UniProt's search. */
	public static function resolve( $key ) {
		if ( self::is_uniprot( $key ) ) {
			return $key;
		}
		static $map = null;
		if ( null === $map ) {
			$map  = array();
			$dirs = array_merge( (array) glob( WP_PLUGIN_DIR . '/*/genes_uniprot.json' ), (array) glob( WP_CONTENT_DIR . '/uploads/magen-fold/data/genes_uniprot.json' ) );
			foreach ( array_filter( $dirs ) as $f ) {
				$j = json_decode( (string) file_get_contents( $f ), true );
				if ( is_array( $j ) ) {
					$map = $j;
					break;
				}
			}
		}
		if ( isset( $map[ $key ] ) ) {
			return strtoupper( $map[ $key ] );
		}
		$url = add_query_arg( array(
			'query'  => 'gene_exact:' . $key . ' AND organism_id:9606 AND reviewed:true',
			'fields' => 'accession',
			'format' => 'tsv',
			'size'   => 1,
		), 'https://rest.uniprot.org/uniprotkb/search' );
		$res = wp_remote_get( $url, array( 'timeout' => 20 ) );
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$lines = explode( "\n", trim( (string) wp_remote_retrieve_body( $res ) ) );
			if ( isset( $lines[1] ) && self::is_uniprot( trim( $lines[1] ) ) ) {
				return trim( $lines[1] );
			}
		}
		return new WP_Error( 'gene', sprintf( 'No se encontró la proteína del gen «%s».', $key ) );
	}

	/**
	 * Predicted structure for a UniProt accession: [meta, trimmed PDB text].
	 * Uso legal (pedido de muo, 21-dic): only the canonical AlphaFold DB model of the UniProt dataset (AF-<acc>-F1 from Google DeepMind,
	 * CC BY 4.0) is used, never complexes, isoforms or other datasets (the Kinome set is CC BY-NC). Each model is downloaded once and kept
	 * in the hub's private folder (af-cache/), so later cases never call the public site again for that protein.
	 */
	public static function fetch( $acc ) {
		$acc  = strtoupper( $acc );
		$dir  = Magen_Hub_Storage::dir() . '/af-cache';
		$meta = $dir . '/' . $acc . '.json';
		if ( is_file( $meta ) ) {
			$m = json_decode( (string) file_get_contents( $meta ), true );
			$f = is_array( $m ) && ! empty( $m['version'] ) ? $dir . '/' . $acc . '-v' . (int) $m['version'] . '.pdb' : '';
			if ( $f && is_file( $f ) && filemtime( $meta ) > time() - 90 * DAY_IN_SECONDS ) {
				return array( $m, (string) file_get_contents( $f ) );
			}
		}
		$res = wp_remote_get( self::API . rawurlencode( $acc ), self::http_args( 25 ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$e = 200 === (int) wp_remote_retrieve_response_code( $res ) ? self::pick_entry( $j, $acc ) : null;
		if ( ! $e ) {
			return new WP_Error( 'af', sprintf( 'No hay estructura publicada para %s.', $acc ) );
		}
		$m = array(
			'uniprot' => $acc,
			'gene'    => sanitize_text_field( isset( $e['gene'] ) ? $e['gene'] : '' ),
			'name'    => sanitize_text_field( isset( $e['uniprotDescription'] ) ? $e['uniprotDescription'] : '' ),
			'length'  => (int) ( isset( $e['uniprotEnd'] ) ? $e['uniprotEnd'] : ( isset( $e['sequenceEnd'] ) ? $e['sequenceEnd'] : 0 ) ),
			'plddt'   => isset( $e['globalMetricValue'] ) ? round( (float) $e['globalMetricValue'], 1 ) : null,
			'version' => (int) ( isset( $e['latestVersion'] ) ? $e['latestVersion'] : 0 ),
			'entry'   => sanitize_text_field( $e['entryId'] ),
			'source'  => 'AlphaFold DB',
			'license' => 'CC BY 4.0',
		);
		$f = $dir . '/' . $acc . '-v' . $m['version'] . '.pdb';
		if ( is_file( $f ) ) { // Same model version already kept: only the metadata was refreshed.
			self::keep( $meta, wp_json_encode( $m ) );
			return array( $m, (string) file_get_contents( $f ) );
		}
		$pdb = wp_remote_get( $e['pdbUrl'], self::http_args( 60 ) );
		if ( is_wp_error( $pdb ) || 200 !== (int) wp_remote_retrieve_response_code( $pdb ) ) {
			return new WP_Error( 'af', sprintf( 'No se pudo descargar la estructura de %s.', $acc ) );
		}
		$keep = array();
		foreach ( explode( "\n", (string) wp_remote_retrieve_body( $pdb ) ) as $l ) {
			if ( 0 === strpos( $l, 'ATOM  ' ) || 0 === strpos( $l, 'TER' ) ) {
				$keep[] = rtrim( $l );
			}
		}
		if ( count( $keep ) < 10 ) {
			return new WP_Error( 'af', sprintf( 'La estructura de %s llegó vacía.', $acc ) );
		}
		$keep[] = 'END';
		$text   = implode( "\n", $keep ) . "\n";
		if ( Magen_Hub_Storage::prepare_dir( $dir ) ) {
			self::keep( $f, $text );
			self::keep( $meta, wp_json_encode( $m ) );
		}
		return array( $m, $text );
	}

	/** The canonical model of the UniProt dataset (CC BY 4.0) among the entries the API lists, or null. */
	public static function pick_entry( $list, $acc ) {
		foreach ( (array) $list as $e ) {
			if ( ! is_array( $e ) || empty( $e['pdbUrl'] ) || ( isset( $e['entryId'] ) ? $e['entryId'] : '' ) !== 'AF-' . $acc . '-F1' ) {
				continue;
			}
			if ( ! empty( $e['isComplex'] ) || ( isset( $e['providerId'] ) && 'GDM' !== $e['providerId'] ) ) {
				continue;
			}
			if ( 0 !== strpos( (string) $e['pdbUrl'], 'https://alphafold.ebi.ac.uk/files/AF-' . $acc . '-F1-' ) ) {
				continue;
			}
			return $e;
		}
		return null;
	}

	/** Plain, identifiable requests (no disguise), as a good neighbour of the public service. */
	private static function http_args( $timeout ) {
		return array(
			'timeout'    => $timeout,
			'user-agent' => 'MAGEN-Hub/' . MAGEN_HUB_VERSION . ' (+' . home_url( '/' ) . ')',
		);
	}

	private static function keep( $file, $bytes ) {
		if ( false !== @file_put_contents( $file, $bytes ) ) {
			@chmod( $file, 0640 );
		}
	}

	/**
	 * Build the protein list for a request from the operator's lines. Returns [proteins, warnings].
	 * Files already stored for a protein that stays are reused (no new download).
	 */
	public static function build( $r, $text ) {
		$old  = isset( $r['report']['proteins'] ) ? (array) $r['report']['proteins'] : array();
		$byid = array();
		foreach ( $old as $p ) {
			$byid[ $p['uniprot'] ] = $p;
		}
		$out  = array();
		$warn = array();
		foreach ( self::parse( $text ) as $item ) {
			$acc = self::resolve( $item['key'] );
			if ( is_wp_error( $acc ) ) {
				$warn[] = $acc->get_error_message();
				continue;
			}
			$dup = false;
			foreach ( $out as $k => $o ) { // "TP53 …" and "P04637 …" are the same protein.
				if ( $o['uniprot'] === $acc ) {
					$out[ $k ]['marks'] = array_slice( array_merge( $o['marks'], self::clip_marks( $item['marks'], $o['length'] ) ), 0, 12 );
					$dup = true;
				}
			}
			if ( $dup ) {
				continue;
			}
			if ( isset( $byid[ $acc ] ) && is_file( Magen_Hub_Storage::abs( $byid[ $acc ]['path'] ) ) ) {
				$p          = $byid[ $acc ];
				$p['marks'] = self::clip_marks( $item['marks'], $p['length'] );
				$out[]      = $p;
				unset( $byid[ $acc ] );
				continue;
			}
			$got = self::fetch( $acc );
			if ( is_wp_error( $got ) ) {
				$warn[] = $got->get_error_message();
				continue;
			}
			$file = Magen_Hub_Storage::store_bytes( $got[1], strtolower( $acc ) . '.pdb', $r['uid'] );
			if ( is_wp_error( $file ) ) {
				$warn[] = $file->get_error_message();
				continue;
			}
			$out[] = array_merge( $got[0], array(
				'path'   => $file['path'],
				'sha256' => $file['sha256'],
				'size'   => $file['size'],
				'marks'  => self::clip_marks( $item['marks'], $got[0]['length'] ),
			) );
		}
		foreach ( $byid as $p ) { // Proteins the operator removed.
			Magen_Hub_Storage::delete_file( $p['path'] );
		}
		return array( $out, $warn );
	}

	private static function clip_marks( $marks, $len ) {
		$keep = array();
		foreach ( $marks as $m ) {
			if ( $m['res'] > 0 && ( ! $len || $m['res'] <= $len ) ) {
				$keep[] = $m;
			}
		}
		return array_slice( $keep, 0, 12 );
	}

	/** The operator's lines back from a stored list (to prefill the form). */
	public static function lines( $r ) {
		$l = array();
		foreach ( (array) ( isset( $r['report']['proteins'] ) ? $r['report']['proteins'] : array() ) as $p ) {
			$k = $p['gene'] ? $p['gene'] : $p['uniprot'];
			if ( empty( $p['marks'] ) ) {
				$l[] = $k;
			}
			foreach ( (array) $p['marks'] as $m ) {
				$l[] = $k . ' ' . $m['label'];
			}
		}
		return implode( "\n", $l );
	}

	/** What the portal needs to know (no paths). */
	public static function public_list( $r ) {
		$out = array();
		foreach ( (array) ( isset( $r['report']['proteins'] ) ? $r['report']['proteins'] : array() ) as $i => $p ) {
			$out[] = array(
				'i'       => $i,
				'uniprot' => $p['uniprot'],
				'gene'    => $p['gene'],
				'name'    => $p['name'],
				'length'  => $p['length'],
				'plddt'   => $p['plddt'],
				'entry'   => isset( $p['entry'] ) ? $p['entry'] : 'AF-' . $p['uniprot'] . '-F1',
				'version' => isset( $p['version'] ) ? (int) $p['version'] : 0,
				'marks'   => $p['marks'],
				'sha256'  => $p['sha256'],
			);
		}
		return $out;
	}
}
