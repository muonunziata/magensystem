<?php
/**
 * Gamification: XP, levels, streaks (with one free «comodín» per week), badges and weekly challenges.
 * It rewards habits, not only the scale. In gentle mode (binge eating or eating-disorder history) weight badges are hidden.
 * Shared file: identical copy in MAGEN Fit and MAGEN Fit Hub.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Game {

	public static function levels() {
		return array(
			array( 0, 'Semilla' ),
			array( 150, 'Brote' ),
			array( 400, 'Impulso' ),
			array( 800, 'Constancia' ),
			array( 1300, 'Fuerza' ),
			array( 2000, 'Transformación' ),
			array( 2900, 'Inspiración' ),
			array( 4000, 'Leyenda MAGEN' ),
		);
	}

	public static function badges() {
		return array(
			'primer_paso' => array( 'Primer paso', 'Tu primer registro', 'flag' ),
			'racha3'      => array( 'En marcha', '3 días seguidos', 'flame' ),
			'racha7'      => array( 'Semana perfecta', '7 días seguidos', 'flame' ),
			'racha21'     => array( 'Hábito creado', '21 días seguidos', 'crown' ),
			'agua7'       => array( 'Hidratado', 'Meta de agua 7 días', 'drop' ),
			'pasos10k'    => array( '10.000 pasos', 'Un día con 10.000 pasos', 'steps' ),
			'pasos_meta5' => array( 'Caminante', 'Meta de pasos 5 días', 'steps' ),
			'fuerza8'     => array( 'Fuerza x8', '8 entrenamientos', 'dumbbell' ),
			'mente7'      => array( 'Mente en calma', '7 audios escuchados', 'lotus' ),
			'plato10'     => array( 'Plato MAGEN', '10 días con todas las comidas del plan', 'leaf' ),
			'sueno5'      => array( 'Buen descanso', '5 noches de 7 horas o más', 'moon' ),
			'kg1'         => array( 'Primer kilo', '1 kg menos', 'medal', 'peso' ),
			'pct3'        => array( '3 % menos', '3 % del peso inicial', 'medal', 'peso' ),
			'pct5'        => array( '5 % menos', 'Meta clínica de los 3 meses', 'trophy', 'peso' ),
		);
	}

	/** XP of one day. */
	public static function day_xp( $r, $plan ) {
		$water = (int) ( $plan['retos'][1]['vasos'] ?? 8 );
		$steps = self::step_goal( $plan, $r['day'] );
		$xp    = 10;
		$xp   += ( (int) $r['water'] >= $water ) ? 5 : 0;
		$xp   += ( (int) $r['steps'] >= $steps ) ? 10 : 0;
		$xp   += 4 * min( 5, (int) $r['meals'] );
		$xp   += ! empty( $r['workout'] ) ? 20 : 0;
		$xp   += ! empty( $r['audio'] ) ? 15 : 0;
		$xp   += ( '' !== (string) $r['weight'] && null !== $r['weight'] ) ? 5 : 0;
		return $xp;
	}

	public static function step_goal( $plan, $day ) {
		$weeks = $plan['ejercicio']['semanas'] ?? array();
		if ( ! $weeks ) {
			return 7000;
		}
		$wk = self::week_of( $plan, $day );
		return (int) $weeks[ max( 0, min( 3, $wk - 1 ) ) ]['pasos'];
	}

	public static function week_of( $plan, $day ) {
		$d = (int) floor( ( strtotime( $day ) - strtotime( $plan['start'] ?? $day ) ) / DAY_IN_SECONDS );
		return max( 1, min( 4, (int) floor( $d / 7 ) + 1 ) );
	}

	/**
	 * Full state from the check-ins (rows sorted by day ASC) and the plan.
	 */
	public static function state( $rows, $plan, $start_weight = null, $today = null ) {
		$today  = $today ? $today : wp_date( 'Y-m-d' );
		$gentle = ! empty( $plan['suave'] );
		$by     = array();
		foreach ( $rows as $r ) {
			$by[ $r['day'] ] = $r;
		}
		$xp = 0;
		foreach ( $rows as $r ) {
			$xp += self::day_xp( $r, $plan );
		}
		// Streak with one free day (comodín) per ISO week.
		$streak = 0;
		$used   = array();
		$d      = isset( $by[ $today ] ) ? $today : gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) );
		while ( true ) {
			if ( isset( $by[ $d ] ) ) {
				$streak++;
			} else {
				$wk = gmdate( 'o-W', strtotime( $d ) );
				$prev = gmdate( 'Y-m-d', strtotime( $d . ' -1 day' ) );
				if ( empty( $used[ $wk ] ) && $streak > 0 && isset( $by[ $prev ] ) ) {
					$used[ $wk ] = 1;
				} else {
					break;
				}
			}
			$d = gmdate( 'Y-m-d', strtotime( $d . ' -1 day' ) );
		}
		$best = 0;
		$run  = 0;
		$prev = null;
		foreach ( array_keys( $by ) as $day ) {
			$run  = ( $prev && strtotime( $day ) - strtotime( $prev ) <= DAY_IN_SECONDS * 1.5 ) ? $run + 1 : 1;
			$best = max( $best, $run );
			$prev = $day;
		}
		$best = max( $best, $streak );

		// Challenges bonus.
		$challenges = array();
		foreach ( (array) ( $plan['retos'] ?? array() ) as $c ) {
			$from  = gmdate( 'Y-m-d', strtotime( $plan['start'] . ' +' . ( 7 * ( $c['semana'] - 1 ) ) . ' days' ) );
			$to    = gmdate( 'Y-m-d', strtotime( $from . ' +6 days' ) );
			$count = 0;
			foreach ( $rows as $r ) {
				if ( $r['day'] < $from || $r['day'] > $to ) {
					continue;
				}
				switch ( $c['tipo'] ) {
					case 'registro':
						$count++;
						break;
					case 'agua':
						$count += (int) $r['water'] >= (int) ( $c['vasos'] ?? 8 ) ? 1 : 0;
						break;
					case 'entreno':
						$count += ! empty( $r['workout'] ) ? 1 : 0;
						break;
					case 'audio':
						$count += ! empty( $r['audio'] ) ? 1 : 0;
						break;
				}
			}
			$done = $count >= $c['meta'];
			if ( $done ) {
				$xp += (int) $c['xp'];
			}
			$state = $today < $from ? 'proximo' : ( $today > $to ? ( $done ? 'logrado' : 'cerrado' ) : ( $done ? 'logrado' : 'activo' ) );
			$challenges[] = array_merge( $c, array( 'desde' => $from, 'hasta' => $to, 'cuenta' => min( $count, $c['meta'] ), 'hecho' => $done, 'estado' => $state ) );
		}

		// Badges.
		$earned = array();
		$cnt    = array( 'agua' => 0, 'fuerza' => 0, 'mente' => 0, 'plato' => 0, 'sueno' => 0, 'pasos_meta' => 0 );
		$run    = 0;
		$prev   = null;
		$water  = (int) ( $plan['retos'][1]['vasos'] ?? 8 );
		$w0     = $start_weight;
		foreach ( $rows as $i => $r ) {
			$day = $r['day'];
			if ( 0 === $i ) {
				$earned['primer_paso'] = $day;
			}
			$run  = ( $prev && strtotime( $day ) - strtotime( $prev ) <= DAY_IN_SECONDS * 1.5 ) ? $run + 1 : 1;
			$prev = $day;
			foreach ( array( 3 => 'racha3', 7 => 'racha7', 21 => 'racha21' ) as $n => $b ) {
				if ( $run >= $n && empty( $earned[ $b ] ) ) {
					$earned[ $b ] = $day;
				}
			}
			$cnt['agua']       += (int) $r['water'] >= $water ? 1 : 0;
			$cnt['fuerza']     += ! empty( $r['workout'] ) ? 1 : 0;
			$cnt['mente']      += ! empty( $r['audio'] ) ? 1 : 0;
			$cnt['plato']      += (int) $r['meals'] >= 5 ? 1 : 0;
			$cnt['sueno']      += (float) $r['sleep'] >= 7 ? 1 : 0;
			$cnt['pasos_meta'] += (int) $r['steps'] >= self::step_goal( $plan, $day ) ? 1 : 0;
			$map = array( 'agua7' => array( 'agua', 7 ), 'fuerza8' => array( 'fuerza', 8 ), 'mente7' => array( 'mente', 7 ), 'plato10' => array( 'plato', 10 ), 'sueno5' => array( 'sueno', 5 ), 'pasos_meta5' => array( 'pasos_meta', 5 ) );
			foreach ( $map as $b => $m ) {
				if ( $cnt[ $m[0] ] >= $m[1] && empty( $earned[ $b ] ) ) {
					$earned[ $b ] = $day;
				}
			}
			if ( (int) $r['steps'] >= 10000 && empty( $earned['pasos10k'] ) ) {
				$earned['pasos10k'] = $day;
			}
			if ( ! $gentle && $w0 && '' !== (string) $r['weight'] && null !== $r['weight'] ) {
				$lost = $w0 - (float) $r['weight'];
				if ( $lost >= 1 && empty( $earned['kg1'] ) ) {
					$earned['kg1'] = $day;
				}
				if ( $lost >= $w0 * 0.03 && empty( $earned['pct3'] ) ) {
					$earned['pct3'] = $day;
				}
				if ( $lost >= $w0 * 0.05 && empty( $earned['pct5'] ) ) {
					$earned['pct5'] = $day;
				}
			}
		}
		$xp += 25 * count( $earned );

		$lv   = self::levels();
		$cur  = 0;
		foreach ( $lv as $k => $l ) {
			if ( $xp >= $l[0] ) {
				$cur = $k;
			}
		}
		$next = $lv[ min( $cur + 1, count( $lv ) - 1 ) ];
		$span = max( 1, $next[0] - $lv[ $cur ][0] );
		$list = array();
		foreach ( self::badges() as $k => $b ) {
			if ( $gentle && ! empty( $b[3] ) ) {
				continue;
			}
			$list[] = array( 'key' => $k, 'nombre' => $b[0], 'texto' => $b[1], 'icono' => $b[2], 'fecha' => $earned[ $k ] ?? '' );
		}
		return array(
			'xp'       => $xp,
			'nivel'    => $cur + 1,
			'nombre'   => $lv[ $cur ][1],
			'siguiente'=> $cur + 1 < count( $lv ) ? $next[1] : '',
			'progreso' => $cur + 1 < count( $lv ) ? (int) round( 100 * ( $xp - $lv[ $cur ][0] ) / $span ) : 100,
			'falta'    => $cur + 1 < count( $lv ) ? $next[0] - $xp : 0,
			'racha'    => $streak,
			'mejor'    => $best,
			'insignias'=> $list,
			'ganadas'  => count( $earned ),
			'retos'    => $challenges,
			'hoy'      => $by[ $today ] ?? null,
		);
	}
}
