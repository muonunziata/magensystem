<?php
/**
 * Small view helpers: Spanish dates, numbers, inline SVG icons and brand header.
 * Shared file: identical copy in MAGEN Fit and MAGEN Fit Hub.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_UI {

	const MONTHS = array( 1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );
	const DAYS   = array( 'domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado' );

	public static function date( $ymd, $long = false ) {
		$t = is_numeric( $ymd ) ? (int) $ymd : strtotime( (string) $ymd );
		if ( ! $t ) {
			return '—';
		}
		$s = (int) gmdate( 'j', $t ) . ' ' . ( $long ? self::MONTHS[ (int) gmdate( 'n', $t ) ] : mb_substr( self::MONTHS[ (int) gmdate( 'n', $t ) ], 0, 3 ) ) . ' ' . gmdate( 'Y', $t );
		return $long ? self::DAYS[ (int) gmdate( 'w', $t ) ] . ', ' . $s : $s;
	}

	public static function num( $v, $dec = 1 ) {
		return Magen_Fit_Engine::num( $v, $dec );
	}

	public static function e( $s ) {
		return esc_html( (string) $s );
	}

	public static function icon( $n, $cls = 'mf-i' ) {
		$p = array(
			'home'     => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
			'chart'    => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/>',
			'plate'    => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/>',
			'run'      => '<circle cx="14" cy="4" r="2"/><path d="M8 21l3-6 3 2v5M6 12l3-4 5 1 3 4M11 15l-2-3"/>',
			'brain'    => '<path d="M9 4a3 3 0 0 0-3 3 3 3 0 0 0-2 5 3 3 0 0 0 2 5 3 3 0 0 0 6 1V4.5A2.5 2.5 0 0 0 9 4zM15 4a3 3 0 0 1 3 3 3 3 0 0 1 2 5 3 3 0 0 1-2 5 3 3 0 0 1-6 1"/>',
			'pill'     => '<rect x="3" y="9" width="18" height="6" rx="3" transform="rotate(-45 12 12)"/><path d="M9 9l6 6"/>',
			'dna'      => '<path d="M7 3c0 6 10 6 10 12s-10 6-10 6M17 3c0 6-10 6-10 12M8 7h8M8 17h8"/>',
			'trophy'   => '<path d="M8 4h8v5a4 4 0 0 1-8 0zM8 6H5a3 3 0 0 0 3 4M16 6h3a3 3 0 0 1-3 4M12 13v4M8 21h8M10 17h4"/>',
			'medal'    => '<circle cx="12" cy="15" r="5"/><path d="M8 3l3 7M16 3l-3 7"/>',
			'crown'    => '<path d="M3 8l4 4 5-7 5 7 4-4-2 11H5z"/>',
			'flame'    => '<path d="M12 22c4 0 7-3 7-7 0-5-5-7-5-12-3 2-4 5-4 7-1-1-2-2-2-4-2 2-3 5-3 9 0 4 3 7 7 7z"/>',
			'drop'     => '<path d="M12 3s7 7 7 12a7 7 0 0 1-14 0c0-5 7-12 7-12z"/>',
			'steps'    => '<path d="M8 4c2 0 3 2 3 5s-1 5-3 5-3-2-3-5 1-5 3-5zM16 10c2 0 3 2 3 5s-1 5-3 5-3-2-3-5 1-5 3-5zM6 16h4M14 22h4"/>',
			'dumbbell' => '<path d="M6 7v10M18 7v10M3 10v4M21 10v4M6 12h12"/>',
			'lotus'    => '<path d="M12 20c-5 0-9-3-9-7 3 0 6 1 9 4 3-3 6-4 9-4 0 4-4 7-9 7zM12 17c-2-3-2-8 0-12 2 4 2 9 0 12z"/>',
			'leaf'     => '<path d="M5 21c0-10 6-16 16-16 0 10-6 16-16 16zM5 21l8-8"/>',
			'moon'     => '<path d="M20 14A8 8 0 1 1 10 4a6 6 0 0 0 10 10z"/>',
			'flag'     => '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>',
			'play'     => '<path d="M7 4l13 8-13 8z"/>',
			'pause'    => '<path d="M7 4h4v16H7zM13 4h4v16h-4z"/>',
			'check'    => '<path d="M4 12l5 5L20 6"/>',
			'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
			'scale'    => '<rect x="3" y="4" width="18" height="16" rx="3"/><path d="M8 9a5 5 0 0 1 8 0M12 12l2-3"/>',
			'heart'    => '<path d="M12 21s-8-5-8-11a5 5 0 0 1 8-3 5 5 0 0 1 8 3c0 6-8 11-8 11z"/>',
			'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
			'users'    => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 3.5a4 4 0 0 1 0 9M22 21a7 7 0 0 0-4-6.3"/>',
			'clinic'   => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M12 8v6M9 11h6"/>',
			'ruler'    => '<rect x="2" y="8" width="20" height="8" rx="1"/><path d="M6 8v3M10 8v4M14 8v3M18 8v4"/>',
			'flask'    => '<path d="M9 3h6M10 3v6L4 19a2 2 0 0 0 2 3h12a2 2 0 0 0 2-3l-6-10V3"/>',
			'apple'    => '<path d="M12 7c-2-2-7-2-7 4 0 5 3 10 5 10 1 0 1-1 2-1s1 1 2 1c2 0 5-5 5-10 0-6-5-6-7-4zM12 7c0-2 1-4 3-4"/>',
			'team'     => '<circle cx="7" cy="8" r="3"/><circle cx="17" cy="8" r="3"/><path d="M1 20a6 6 0 0 1 12 0M11 20a6 6 0 0 1 12 0"/>',
			'file'     => '<path d="M6 2h9l5 5v15H6zM14 2v6h6"/>',
			'print'    => '<path d="M6 9V2h12v7M6 18H4v-7h16v7h-2M8 14h8v8H8z"/>',
			'shield'   => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
			'alert'    => '<path d="M12 3l10 18H2zM12 10v5M12 18h.01"/>',
			'logout'   => '<path d="M9 21H5V3h4M16 17l5-5-5-5M21 12H9"/>',
			'star'     => '<path d="M12 3l2.7 5.6 6.3.9-4.5 4.4 1 6.1-5.5-2.9-5.5 2.9 1-6.1L3 9.5l6.3-.9z"/>',
			'menu'     => '<path d="M3 6h18M3 12h18M3 18h18"/>',
			'plus'     => '<path d="M12 5v14M5 12h14"/>',
			'sparkle'  => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5L18 18M6 18l2.5-2.5M15.5 8.5L18 6"/>',
		);
		return '<svg class="' . esc_attr( $cls ) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $p[ $n ] ?? $p['star'] ) . '</svg>';
	}

	/** Patient-friendly view of the plan (no internal option list for drugs: only what the physician decided). */
	public static function patient_plan( $plan, $notes ) {
		return array(
			'start'       => $plan['start'],
			'end'         => $plan['end'],
			'indicadores' => array_intersect_key( $plan['indicadores'], array_flip( array( 'imc', 'clase', 'icc_talla', 'peso25' ) ) ),
			'objetivos'   => $plan['objetivos'],
			'nutricion'   => $plan['nutricion'],
			'ejercicio'   => $plan['ejercicio'],
			'mente'       => array_diff_key( $plan['mente'], array( 'alertas' => 1 ) ),
			'retos'       => $plan['retos'],
			'suave'       => $plan['suave'],
			'genetica'    => $plan['medicina']['genetica'],
			'medico'      => (string) ( $notes['medicina'] ?? '' ),
			'notas'       => $notes,
			'citas'       => $plan['seguimiento']['citas'],
			'avisar'      => $plan['seguimiento']['avisar'],
		);
	}
}
