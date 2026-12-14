<?php
/**
 * Printable documents (A4, «Guardar como PDF» from the browser): monthly FIT plan, Informe FIT (filled or blank)
 * and the MAGEN Fit methodology.
 * Shared file: identical copy in MAGEN Fit and MAGEN Fit Hub.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Magen_Fit_Print {

	/** Link to the public website in every document footer (pedido de muo, 14-dic). */
	private static function site() {
		$url = method_exists( 'Magen_Brand', 'site_url' ) ? Magen_Brand::site_url() : 'https://magenfold.com/';
		return '<a href="' . esc_url( $url ) . '" style="color:inherit">' . self::e( preg_replace( '/^www\./', '', (string) wp_parse_url( $url, PHP_URL_HOST ) ) ) . '</a>';
	}

	private static function e( $s ) {
		return esc_html( (string) $s );
	}

	public static function doc( $title, $body, $logo, $auto = false ) {
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>' . self::e( $title ) . '</title><style>' . self::css() . '</style></head><body>';
		echo '<div class="bar no-print"><button onclick="window.print()">Imprimir / Guardar PDF</button></div>';
		echo str_replace( '{LOGO}', esc_url( $logo ), $body ); // phpcs:ignore
		echo $auto ? '<script>window.addEventListener("load",function(){setTimeout(function(){window.print()},400)})</script>' : '';
		echo '</body></html>';
	}

	public static function css() {
		return '@page{size:A4;margin:14mm 13mm 16mm}*{box-sizing:border-box}body{margin:0;font:10.2pt/1.45 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#1b2a3d;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.bar{position:sticky;top:0;background:#0b2545;padding:10px;text-align:center;z-index:5}.bar button{background:#3ca297;color:#fff;border:0;border-radius:8px;padding:9px 18px;font-weight:700;cursor:pointer}
@media print{.no-print{display:none}}
.page{max-width:184mm;margin:0 auto;padding:6mm 0}
.cover{background:linear-gradient(135deg,#0b2545 0%,#13315c 55%,#2a6698 100%);color:#fff;border-radius:16px;padding:26px 28px;position:relative;overflow:hidden;margin-bottom:16px}
.cover:after{content:"";position:absolute;right:-60px;top:-60px;width:260px;height:260px;border-radius:50%;background:radial-gradient(circle,rgba(60,162,151,.55),rgba(60,162,151,0) 70%)}
.cover .brand{display:flex;align-items:center;gap:10px;font-weight:800;letter-spacing:.08em;font-size:11pt}.cover .brand img{width:34px;height:34px;background:#fff;border-radius:9px;padding:3px}
.cover .brand b{color:#7fe0c9}.cover h1{font-size:22pt;margin:18px 0 4px;line-height:1.1}.cover p{margin:0;opacity:.88}
.meta{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}.meta span{background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.18);border-radius:999px;padding:3px 11px;font-size:9pt}
h2{font-size:13.5pt;color:#0b2545;margin:18px 0 8px;padding-bottom:5px;border-bottom:2px solid #3ca297;break-after:avoid}h2 small{font-size:9pt;color:#66768a;font-weight:500;margin-left:6px}
h3{font-size:11pt;color:#13315c;margin:12px 0 6px;break-after:avoid}
p{margin:4px 0 8px}ul{margin:4px 0 8px;padding-left:18px}li{margin:2px 0}
table{width:100%;border-collapse:collapse;margin:6px 0 10px;font-size:9.2pt;break-inside:auto}th{background:#e6f4f1;color:#0b2545;text-align:left;font-weight:700}th,td{padding:5px 7px;border:1px solid #d9e2ec;vertical-align:top}tr{break-inside:avoid}
.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin:8px 0 12px}.kpi{border:1px solid #d9e2ec;border-radius:10px;padding:8px 10px;background:#f7fafc}.kpi b{display:block;font-size:15pt;color:#0b2545}.kpi span{font-size:8.5pt;color:#66768a}
.find{display:grid;grid-template-columns:1fr 1fr;gap:6px}.f{border-left:4px solid #2a6698;background:#f3f6fa;border-radius:6px;padding:6px 9px;break-inside:avoid}.f b{display:block}.f.alto{border-color:#c0392b;background:#fdf1ef}.f.medio{border-color:#c98a12;background:#fdf8ec}.f.ok{border-color:#3ca297;background:#eef8f5}.f small{color:#66768a}
.tag{display:inline-block;border-radius:999px;padding:1px 8px;font-size:8pt;font-weight:700;background:#e6f4f1;color:#1f7a6f}.tag.Indicado,.tag.Preferente{background:#0b2545;color:#fff}.tag.Alternativa{background:#eef2f7;color:#13315c}
.box{border:1px solid #d9e2ec;border-radius:10px;padding:9px 12px;margin:8px 0;break-inside:avoid}.box.mint{background:#e6f4f1;border-color:#bfe3da}.box.warn{background:#fdf1ef;border-color:#f1c7c0}.box.navy{background:#0b2545;color:#fff;border:0}
.two{display:grid;grid-template-columns:1fr 1fr;gap:12px}.sign{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-top:10px}.sg{border:1px solid #d9e2ec;border-radius:10px;padding:8px;font-size:8.8pt;min-height:70px}.sg b{display:block;color:#0b2545}.sg .ok{color:#1f7a6f;font-weight:700}.sg .no{color:#c98a12;font-weight:700}
.foot{margin-top:14px;font-size:8pt;color:#66768a;border-top:1px solid #d9e2ec;padding-top:6px}
.pb{break-before:page}.keep{break-inside:avoid}.muted{color:#66768a}.small{font-size:8.6pt}
.field td:first-child{width:34%;font-weight:600}.field td.why{color:#4a5b70;font-size:8.6pt}.blank{border-bottom:1px solid #9fb0c3;min-height:14px;display:block}
.flow{display:grid;grid-template-columns:repeat(6,1fr);gap:6px;margin:10px 0}.flow div{background:#f3f6fa;border:1px solid #d9e2ec;border-radius:10px;padding:8px;text-align:center;font-size:8.6pt}.flow b{display:block;color:#0b2545;font-size:9.4pt}.flow i{display:block;font-style:normal;color:#3ca297;font-weight:800;font-size:12pt}';
	}

	private static function cover( $title, $sub, $meta ) {
		$m = '';
		foreach ( $meta as $x ) {
			$m .= '<span>' . self::e( $x ) . '</span>';
		}
		return '<div class="cover"><div class="brand"><img src="{LOGO}" alt=""><span>MAGEN <b>FIT</b></span></div><h1>' . self::e( $title ) . '</h1><p>' . self::e( $sub ) . '</p><div class="meta">' . $m . '</div></div>';
	}

	private static function list_items( $items ) {
		$o = '';
		foreach ( (array) $items as $x ) {
			$o .= '<li>' . self::e( $x ) . '</li>';
		}
		return '<ul>' . $o . '</ul>';
	}

	/* ===================== Monthly FIT plan ===================== */

	public static function plan( $plan, $notes = array(), $signs = array(), $audience = 'equipo', $month = 1 ) {
		$i   = $plan['indicadores'];
		$nu  = $plan['nutricion'];
		$ex  = $plan['ejercicio'];
		$mi  = $plan['mente'];
		$md  = $plan['medicina'];
		$ob  = $plan['objetivos'];
		$pat = 'paciente' === $audience;
		$o   = '<div class="page">';
		$o  .= self::cover( 'Plan mensual FIT', 'Medicina de precisión, nutrición, entrenamiento y mente para el control de la obesidad', array( 'Paciente ' . $plan['codigo'], 'Mes ' . (int) $month, Magen_Fit_UI::date( $plan['start'] ) . ' – ' . Magen_Fit_UI::date( $plan['end'] ), $pat ? 'Versión del paciente' : 'Versión del equipo' ) );

		$o .= '<div class="kpis">';
		$o .= '<div class="kpi"><b>' . self::e( Magen_Fit_UI::num( $i['imc'] ?? null ) ) . '</b><span>IMC · ' . self::e( $i['clase'] ?? '' ) . '</span></div>';
		$o .= '<div class="kpi"><b>' . self::e( number_format( $nu['kcal'], 0, ',', '.' ) ) . '</b><span>kcal al día (gasto ' . self::e( number_format( $nu['gasto'], 0, ',', '.' ) ) . ')</span></div>';
		$o .= '<div class="kpi"><b>' . ( isset( $ob['peso'] ) ? self::e( Magen_Fit_UI::num( $ob['peso'][0] ) . '–' . Magen_Fit_UI::num( $ob['peso'][1] ) ) . ' kg' : '—' ) . '</b><span>meta de pérdida este mes</span></div>';
		$o .= '<div class="kpi"><b>' . self::e( number_format( $ob['pasos'], 0, ',', '.' ) ) . '</b><span>pasos/día en la semana 4</span></div>';
		$o .= '</div>';

		$o .= '<h2>Resumen del estudio</h2><div class="find">';
		foreach ( array_slice( $plan['hallazgos'], 0, $pat ? 8 : 14 ) as $h ) {
			$o .= '<div class="f ' . esc_attr( $h['tono'] ) . '"><b>' . self::e( $h['titulo'] ) . '</b><small>' . self::e( $h['area'] ) . '</small> · ' . self::e( $h['texto'] ) . '</div>';
		}
		$o .= '</div>';

		$o .= '<div class="keep"><h2>Metas del mes <small>metas de trabajo con seguimiento, no promesas: cada cuerpo responde distinto</small></h2><table><tr><th>Indicador</th><th>Meta de 4 semanas</th><th>Por qué</th></tr>';
		if ( isset( $ob['peso'] ) ) {
			$o .= '<tr><td>Peso</td><td>' . self::e( Magen_Fit_UI::num( $ob['peso'][2] ) . ' – ' . Magen_Fit_UI::num( $ob['peso'][3] ) ) . ' kg (−' . self::e( Magen_Fit_UI::num( $ob['peso'][0] ) . ' a ' . Magen_Fit_UI::num( $ob['peso'][1] ) ) . ' kg)</td><td>Ritmo seguro de 0,5–1 % por semana, perdiendo grasa y no músculo.</td></tr>';
		}
		if ( isset( $ob['cintura'] ) ) {
			$o .= '<tr><td>Cintura</td><td>' . self::e( Magen_Fit_UI::num( $ob['cintura'][2] ) . ' – ' . Magen_Fit_UI::num( $ob['cintura'][3] ) ) . ' cm</td><td>La grasa abdominal es la que más riesgo metabólico tiene.</td></tr>';
		}
		$o .= '<tr><td>Pasos</td><td>' . self::e( number_format( $ob['pasos'], 0, ',', '.' ) ) . ' al día</td><td>El movimiento diario (NEAT) es el mayor gasto que se puede cambiar.</td></tr>';
		if ( isset( $ob['meta3m'] ) ) {
			$o .= '<tr><td>Rumbo</td><td>' . self::e( Magen_Fit_UI::num( $ob['meta3m'] ) ) . ' kg a 3 meses (−5 %) · ' . self::e( Magen_Fit_UI::num( $ob['meta6m'] ) ) . ' kg a 6 meses (−10 %)</td><td>Perder 5–10 % mejora glucosa, tensión, hígado y articulaciones.</td></tr>';
		}
		$o .= '</table></div><h3>Hábitos que cuentan</h3>' . self::list_items( $ob['habitos'] );

		// Medicine.
		$o .= '<h2 class="pb">1. Medicina de precisión <small>' . ( $pat ? 'lo que decidió tu médico' : 'referencia para el médico tratante' ) . '</small></h2>';
		$g  = $md['genetica'];
		$o .= '<div class="box ' . ( 'diagnostico' === $g['estado'] ? 'navy' : 'mint' ) . '"><b>' . self::e( $g['titulo'] ) . '</b><br>' . self::e( $g['texto'] ) . ( ! empty( $g['poligenico'] ) ? '<br><span class="small">Variantes comunes: ' . self::e( $g['poligenico'] ) . '</span>' : '' ) . '</div>';
		if ( ! empty( $notes['medicina'] ) ) {
			$o .= '<div class="box mint"><b>Indicación del endocrinólogo</b><br>' . nl2br( self::e( $notes['medicina'] ) ) . '</div>';
		}
		if ( ! $pat ) {
			if ( $md['contra'] ) {
				$o .= '<div class="box warn"><b>Contraindicaciones y precauciones</b>' . self::list_items( $md['contra'] ) . '</div>';
			}
			if ( $md['opciones'] ) {
				$o .= '<table><tr><th style="width:26%">Fármaco</th><th style="width:11%">Nivel</th><th>Por qué</th><th style="width:24%">Pauta de referencia</th><th style="width:19%">Cuidado</th></tr>';
				foreach ( $md['opciones'] as $x ) {
					$o .= '<tr><td><b>' . self::e( $x['farmaco'] ) . '</b></td><td><span class="tag ' . esc_attr( $x['nivel'] ) . '">' . self::e( $x['nivel'] ) . '</span></td><td>' . self::e( $x['por_que'] ) . '</td><td>' . self::e( $x['pauta'] ) . '</td><td>' . self::e( $x['cuidado'] ) . '</td></tr>';
				}
				$o .= '</table>';
			}
		}
		if ( $md['complementos'] ) {
			$o .= '<h3>Correcciones y suplementos</h3><table><tr><th>Qué</th><th>Pauta</th><th>Control</th></tr>';
			foreach ( $md['complementos'] as $c ) {
				$o .= '<tr><td><b>' . self::e( $c[0] ) . '</b></td><td>' . self::e( $c[1] ) . '</td><td>' . self::e( $c[2] ) . '</td></tr>';
			}
			$o .= '</table>';
		}
		if ( $md['derivaciones'] && ! $pat ) {
			$o .= '<h3>Estudios y derivaciones</h3>' . self::list_items( $md['derivaciones'] );
		}

		// Nutrition.
		$o .= '<h2 class="pb">2. Nutrición <small>' . self::e( $nu['patron'] ) . '</small></h2>';
		$o .= '<div class="kpis"><div class="kpi"><b>' . self::e( number_format( $nu['kcal'], 0, ',', '.' ) ) . '</b><span>kcal/día (déficit ' . self::e( $nu['deficit'] ) . ')</span></div><div class="kpi"><b>' . (int) $nu['proteina_g'] . ' g</b><span>proteína</span></div><div class="kpi"><b>' . (int) $nu['carbo_g'] . ' g</b><span>carbohidratos · fibra ' . (int) $nu['fibra_g'] . ' g</span></div><div class="kpi"><b>' . (int) $nu['grasa_g'] . ' g</b><span>grasas saludables</span></div></div>';
		$o .= '<h3>Reglas del plan</h3>' . self::list_items( $nu['reglas'] );
		if ( ! empty( $notes['nutricion'] ) ) {
			$o .= '<div class="box mint"><b>Indicación de la nutricionista</b><br>' . nl2br( self::e( $notes['nutricion'] ) ) . '</div>';
		}
		$o .= '<h3>Reparto del día</h3><table><tr>';
		foreach ( $nu['reparto'] as $k => $v ) {
			$o .= '<th>' . self::e( $k ) . '</th>';
		}
		$o .= '</tr><tr>';
		foreach ( $nu['reparto'] as $v ) {
			$o .= '<td>' . (int) $v . ' kcal</td>';
		}
		$o .= '</tr></table>';
		$o .= '<h3>Menú de la semana (se repite con variaciones)</h3><p class="small muted">' . self::e( $nu['ajuste'] ) . '</p><table><tr><th style="width:10%">Día</th><th>Desayuno</th><th>Media mañana</th><th>Almuerzo</th><th>Merienda</th><th>Cena</th></tr>';
		foreach ( $nu['menu'] as $d ) {
			$o .= '<tr><td><b>' . self::e( $d['dia'] ) . '</b></td><td>' . self::e( $d['Desayuno'] ) . '</td><td>' . self::e( $d['Media mañana'] ) . '</td><td>' . self::e( $d['Almuerzo'] ) . '</td><td>' . self::e( $d['Merienda'] ) . '</td><td>' . self::e( $d['Cena'] ) . '</td></tr>';
		}
		$o .= '</table><div class="two"><div class="box mint"><b>Preferir</b>' . self::list_items( $nu['preferir'] ) . '</div><div class="box warn"><b>Evitar este mes</b>' . self::list_items( $nu['evitar'] ) . '</div></div>';

		// Exercise.
		$o .= '<h2 class="pb">3. Rutina física <small>nivel ' . self::e( $ex['nivel'] ) . ( $ex['bajo_impacto'] ? ' · bajo impacto' : '' ) . '</small></h2>';
		$o .= '<div class="kpis"><div class="kpi"><b>' . (int) $ex['zona'][0] . '–' . (int) $ex['zona'][1] . '</b><span>lpm, zona de quema</span></div><div class="kpi"><b>' . (int) $ex['fc_max'] . '</b><span>FC máxima estimada</span></div><div class="kpi"><b>' . ( $ex['marcha_pct'] ? (int) $ex['marcha_pct'] . ' %' : '—' ) . '</b><span>marcha 6 min vs. esperado</span></div><div class="kpi"><b>' . self::e( number_format( $ex['semanas'][0]['pasos'], 0, ',', '.' ) ) . ' → ' . self::e( number_format( $ex['semanas'][3]['pasos'], 0, ',', '.' ) ) . '</b><span>pasos al día</span></div></div>';
		if ( ! empty( $notes['ejercicio'] ) ) {
			$o .= '<div class="box mint"><b>Indicación del entrenador</b><br>' . nl2br( self::e( $notes['ejercicio'] ) ) . '</div>';
		}
		foreach ( $ex['semanas'] as $w ) {
			$o .= '<h3>Semana ' . (int) $w['semana'] . ' · ' . self::e( $w['enfoque'] ) . ' <span class="tag">' . self::e( number_format( $w['pasos'], 0, ',', '.' ) ) . ' pasos/día</span></h3><table>';
			foreach ( $w['dias'] as $d ) {
				$o .= '<tr><td style="width:13%"><b>' . self::e( $d[0] ) . '</b></td><td style="width:17%">' . self::e( $d[1] ) . '</td><td>' . self::e( $d[2] ) . '</td></tr>';
			}
			$o .= '</table>';
		}
		$o .= '<h3>Circuito de fuerza</h3><table><tr><th>Ejercicio</th><th>Trabaja</th></tr>';
		foreach ( $ex['fuerza'] as $f ) {
			$o .= '<tr><td>' . self::e( $f[0] ) . '</td><td>' . self::e( $f[1] ) . '</td></tr>';
		}
		$o .= '</table><div class="box warn"><b>Seguridad</b>' . self::list_items( $ex['cuidados'] ) . '</div>';

		// Mind.
		$o .= '<h2 class="pb">4. Mente, PNL y hábitos</h2><p class="small muted">' . self::e( $mi['enfoque'] ) . '</p>';
		if ( ! $pat && ! empty( $mi['alertas'] ) ) {
			$o .= '<div class="box warn"><b>Alertas para el equipo</b>' . self::list_items( $mi['alertas'] ) . '</div>';
		}
		if ( ! empty( $notes['mente'] ) ) {
			$o .= '<div class="box mint"><b>Indicación de psicología</b><br>' . nl2br( self::e( $notes['mente'] ) ) . '</div>';
		}
		$o .= '<table><tr><th style="width:12%">Semana</th><th style="width:22%">Tema</th><th>Técnica</th><th style="width:28%">Tarea</th></tr>';
		foreach ( $mi['semanas'] as $w ) {
			$o .= '<tr><td><b>' . (int) $w['semana'] . '</b></td><td><b>' . self::e( $w['titulo'] ) . '</b><br><span class="small muted">' . self::e( $w['objetivo'] ) . '</span></td><td>' . self::e( $w['tecnica'] ) . '<br><span class="tag">Audio: ' . self::e( $mi['audios'][ $w['audio'] ]['titulo'] ) . '</span></td><td>' . self::e( $w['tarea'] ) . '</td></tr>';
		}
		$o .= '</table><div class="two"><div><h3>Cada día</h3>' . self::list_items( $mi['diario'] ) . '</div><div><h3>Afirmaciones</h3>' . self::list_items( array_slice( $mi['afirmaciones'], 0, 6 ) ) . '</div></div>';
		$o .= '<h3>Audios guiados (en la app)</h3><table><tr><th>Audio</th><th>Cuándo</th><th>Duración</th></tr>';
		foreach ( $mi['audios'] as $a ) {
			$o .= '<tr><td>' . self::e( $a['titulo'] ) . '</td><td>' . self::e( $a['momento'] ) . '</td><td>' . (int) $a['minutos'] . ' min</td></tr>';
		}
		$o .= '</table>';

		// Challenges + follow-up.
		$o .= '<h2>5. Retos del mes en la app</h2><table><tr><th>Semana</th><th>Reto</th><th>Premio</th></tr>';
		foreach ( $plan['retos'] as $r ) {
			$o .= '<tr><td>' . (int) $r['semana'] . '</td><td><b>' . self::e( $r['titulo'] ) . '</b> · ' . self::e( $r['texto'] ) . '</td><td>+' . (int) $r['xp'] . ' XP</td></tr>';
		}
		$o .= '</table><h2>6. Seguimiento</h2><div class="two"><div><h3>Citas</h3><table>';
		foreach ( $plan['seguimiento']['citas'] as $c ) {
			$o .= '<tr><td style="width:30%"><b>' . self::e( Magen_Fit_UI::date( $c[0] ) ) . '</b></td><td>' . self::e( $c[1] ) . '</td></tr>';
		}
		$o .= '</table><h3>Laboratorio de control</h3>' . self::list_items( $plan['seguimiento']['laboratorio'] ) . '</div><div class="box warn"><b>Avisa al equipo si</b>' . self::list_items( $plan['seguimiento']['avisar'] ) . '</div></div>';

		// Validation.
		$o .= '<h2>Validación del equipo profesional</h2><div class="sign">';
		foreach ( Magen_Fit_Core::sections() as $k => $s ) {
			$sg = $signs[ $k ] ?? null;
			$o .= '<div class="sg"><b>' . self::e( $s[0] ) . '</b>' . ( $sg ? '<span class="ok">✓ Validado</span><br>' . self::e( $sg['name'] ) . '<br><span class="muted">' . self::e( Magen_Fit_UI::date( $sg['at'] ) ) . '</span>' : '<span class="no">Pendiente de ' . self::e( $s[1] ) . '</span>' ) . '</div>';
		}
		$o .= '</div><div class="foot">' . self::e( Magen_Fit_Core::text( 'disclaimer' ) ) . '<br>' . self::e( Magen_Fit_Core::text( 'clinic' ) ) . ' · ' . self::site() . ' · Generado ' . self::e( Magen_Fit_UI::date( time() ) ) . ' · Motor ' . self::e( $plan['engine'] ) . '</div></div>';
		return $o;
	}

	/* ===================== Informe FIT ===================== */

	public static function informe( $profile = null, $code = '' ) {
		$blank = null === $profile;
		$o     = '<div class="page">' . self::cover( 'Informe FIT', $blank ? 'Formulario de datos del paciente: qué se carga y por qué' : 'Datos del paciente que usa MAGEN Fit para crear el plan mensual', $blank ? array( 'Plantilla en blanco', 'Lo llena el equipo profesional' ) : array( 'Paciente ' . $code, 'Cargado por el equipo profesional' ) );
		if ( ! $blank ) {
			$i  = Magen_Fit_Engine::indicators( $profile );
			$o .= '<div class="kpis"><div class="kpi"><b>' . self::e( Magen_Fit_UI::num( $i['imc'] ?? null ) ) . '</b><span>IMC · ' . self::e( $i['clase'] ) . '</span></div><div class="kpi"><b>' . self::e( Magen_Fit_UI::num( $i['homa'] ?? null ) ) . '</b><span>HOMA-IR</span></div><div class="kpi"><b>' . self::e( $i['reposo'] ?? '—' ) . '</b><span>kcal en reposo (Mifflin)</span></div><div class="kpi"><b>' . self::e( Magen_Fit_UI::num( $i['fib4'] ?? null, 2 ) ) . '</b><span>FIB-4</span></div></div>';
		}
		foreach ( Magen_Fit_Schema::sections() as $sk => $s ) {
			$o .= '<h2>' . self::e( $s[0] ) . '</h2><table class="field"><tr><th>Dato</th><th style="width:' . ( $blank ? '30' : '22' ) . '%">' . ( $blank ? 'Valor' : 'Valor' ) . '</th><th>' . ( $blank ? 'Por qué lo necesitamos' : 'Referencia / por qué' ) . '</th></tr>';
			foreach ( Magen_Fit_Schema::of( $sk ) as $k => $f ) {
				$unit = ( $f[3] && ! is_array( $f[3] ) ) ? ' <span class="muted">(' . self::e( $f[3] ) . ')</span>' : '';
				$opts = is_array( $f[3] ) && $blank ? '<br><span class="small muted">' . self::e( implode( ' · ', array_filter( $f[3], function ( $x ) {
					return '—' !== $x;
				} ) ) ) . '</span>' : '';
				$val  = $blank ? '<span class="blank"></span>' . $opts : '<b>' . nl2br( self::e( Magen_Fit_Schema::display( $k, $profile[ $k ] ?? '' ) ) ) . '</b>';
				$o   .= '<tr><td>' . self::e( $f[1] ) . $unit . '</td><td>' . $val . '</td><td class="why">' . ( $f[5] ? '<b>' . self::e( $f[5] ) . '</b><br>' : '' ) . self::e( $f[4] ) . '</td></tr>';
			}
			$o .= '</table>';
		}
		$o .= '<div class="foot">Todo dato lo carga y revisa el equipo profesional. ' . self::e( Magen_Fit_Core::text( 'clinic' ) ) . ' · ' . self::site() . '</div></div>';
		return $o;
	}

	/* ===================== Methodology ===================== */

	public static function methodology() {
		$o  = '<div class="page">' . self::cover( 'Metodología MAGEN Fit', 'Control de la obesidad con medicina de precisión: qué estudiamos, por qué, y cómo se convierte en un plan mensual', array( 'Endocrinología', 'Nutrición', 'Psicología y PNL', 'Entrenamiento', 'Versión ' . MAGEN_FIT_VERSION_DOC ) );
		$o .= '<h2>1. Qué es MAGEN Fit</h2><p>MAGEN Fit trata la obesidad como lo que es: una enfermedad crónica con causas biológicas, conductuales y emocionales que cambian de una persona a otra. Por eso cada paciente pasa por cuatro miradas a la vez (endocrinología, nutrición, psicología y entrenamiento), se estudia con laboratorio, genética, pruebas físicas y cuestionarios validados, y recibe cada mes un <b>plan FIT</b> individual que el equipo revisa y firma antes de que el paciente lo vea.</p>';
		$o .= '<div class="box mint"><b>Sobre los resultados.</b> El plan fija <b>metas medibles</b> (peso, cintura, pasos, hábitos) y un seguimiento estrecho para corregir a tiempo. No se prometen resultados garantizados: la respuesta varía en cada persona y depende de la biología, la adherencia y el tratamiento médico. Lo que sí se garantiza es el método: medición, plan basado en evidencia, validación profesional y ajuste mensual.</div>';
		$o .= '<h2>2. El circuito mensual</h2><div class="flow"><div><i>1</i><b>Evaluación</b>Laboratorio, genética, físico y psicología</div><div><i>2</i><b>Informe FIT</b>El equipo carga los datos</div><div><i>3</i><b>Motor FIT</b>Propone el plan de 4 semanas</div><div><i>4</i><b>Validación</b>Cada especialista revisa y firma su parte</div><div><i>5</i><b>Perfil del paciente</b>Plan, registro diario, retos y audios</div><div><i>6</i><b>Control mensual</b>Se mide, se ajusta y nace el plan del mes siguiente</div></div>';
		$o .= '<p>El paciente entra desde el portal de clientes de Magen Fold (registro, documentos legales y pago, que se concilia en MAGEN Admin). Su caso pasa al <b>hub de MAGEN Fit</b>, independiente del hub de análisis genómico, donde trabaja el equipo. El plan validado vuelve firmado al perfil del paciente por la misma API cifrada y firmada que usa todo MAGEN.</p>';

		$o .= '<h2 class="pb">3. Laboratorio no genético <small>en ayunas de 8–12 h</small></h2><p>Buscan tres cosas: <b>causas tratables</b> del aumento de peso (tiroides, cortisol), <b>complicaciones</b> ya presentes (prediabetes, hígado graso, lípidos, riñón) y <b>datos que cambian el plan</b> (resistencia a la insulina → dieta de índice glucémico bajo; vitamina D baja → suplemento; función renal → proteína y dosis).</p>';
		$o .= self::schema_table( 'laboratorio', 'Prueba' );
		$o .= '<p class="small muted">Índices calculados por la app: HOMA-IR (glucosa × insulina / 405), índice TyG, FIB-4 (edad × AST / (plaquetas × √ALT)), filtrado glomerular CKD-EPI 2021 y criterios de síndrome metabólico (3 de 5).</p>';

		$o .= '<h2 class="pb">4. Genética</h2><p>Entre el 2 y el 7 % de las obesidades graves de inicio temprano tienen una causa monogénica, casi siempre en la vía <b>leptina–melanocortina</b> del hipotálamo, que regula la saciedad. Encontrarla cambia el tratamiento: hay fármacos que actúan justo en el paso que falla.</p><h3>Cuándo se pide el panel</h3>' . self::list_items( array( 'Obesidad grave de inicio antes de los 5 años.', 'Hambre intensa e insaciable (hiperfagia) o búsqueda constante de comida.', 'Rasgos de síndrome: discapacidad intelectual, alteraciones de la retina, polidactilia, hipogonadismo, talla baja.', 'Antecedentes familiares de obesidad grave o consanguinidad.', 'IMC ≥ 40 sin explicación clara o rebote repetido tras tratamientos bien hechos.' ) );
		$o .= '<h3>Qué se pide</h3>' . self::list_items( array( 'Panel NGS de obesidad monogénica (20–80 genes) en sangre o saliva, leído con el analizador MAGEN Fold como panel germinal.', 'MLPA y metilación 15q11-q13 si hay sospecha de Prader-Willi (hipotonía al nacer, hiperfagia desde la infancia).', 'Leptina sérica si se sospecha déficit de leptina (valor muy bajo o indetectable).' ) );
		$o .= '<table><tr><th>Gen o síndrome</th><th>Qué cambia en el tratamiento</th></tr>'
			. '<tr><td><b>POMC, PCSK1, LEPR</b> (dos copias afectadas)</td><td><b>Setmelanotida</b> (Imcivree), aprobada por la FDA y la EMA: activa el receptor MC4R y devuelve la saciedad.</td></tr>'
			. '<tr><td><b>Síndrome de Bardet-Biedl</b> (BBS1–BBS21)</td><td><b>Setmelanotida</b>, aprobada. Seguimiento renal y de la retina.</td></tr>'
			. '<tr><td><b>LEP</b> (déficit de leptina)</td><td><b>Metreleptina</b>: sustituye la hormona que falta; el hambre y el peso se normalizan. Acceso según país.</td></tr>'
			. '<tr><td><b>MC4R</b> (la más frecuente)</td><td>Responde a <b>GLP-1</b> (liraglutida, semaglutida) y a cirugía bariátrica como el resto; setmelanotida en ensayos.</td></tr>'
			. '<tr><td><b>Prader-Willi</b> (MLPA/metilación)</td><td><b>Diazóxido colina</b> (Vykat XR, FDA 2025) para la hiperfagia; hormona de crecimiento; control del entorno.</td></tr>'
			. '<tr><td><b>Obesidad hipotalámica adquirida</b></td><td><b>Setmelanotida</b> (FDA, marzo 2026), desde los 4 años.</td></tr>'
			. '<tr><td>SH2B1, SIM1, NTRK2, KSR2, ADCY3, MRAP2, PHIP</td><td>Sin fármaco específico aprobado: tratamiento estándar y valorar ensayos clínicos.</td></tr>'
			. '<tr><td>Variante de significado incierto (VUS)</td><td>No cambia el tratamiento; se reevalúa y se estudia a familiares.</td></tr></table>';
		$o .= self::schema_table( 'genetica', 'Dato' );

		$o .= '<h2 class="pb">5. Evaluación física</h2><p>Mide de dónde parte el cuerpo para que la rutina sea segura y progrese: composición corporal (no basta el peso), capacidad aeróbica, fuerza y movilidad. La fuerza es clave: al perder peso, sobre todo con fármacos, hay que proteger el músculo.</p>';
		$o .= self::schema_table( 'antropometria', 'Medida' ) . self::schema_table( 'fisico', 'Prueba' );
		$o .= '<p class="small muted">La marcha de 6 minutos se compara con lo esperado por edad, sexo, talla y peso (ecuaciones de Enright). Las zonas de entrenamiento salen de la FC máxima (208 − 0,7 × edad) y la de reposo (Karvonen).</p>';

		$o .= '<h2 class="pb">6. Evaluación psicológica</h2><p>La conducta alimentaria, el ánimo, el sueño y la motivación deciden si un plan se sostiene. Los cuestionarios son validados y breves; se repiten cada mes para ver el avance. Algunos resultados cambian todo el plan: un trastorno por atracón pide un déficit suave y comidas regulares; ideas de hacerse daño activan una alerta y contacto en 24 horas.</p>';
		$o .= self::schema_table( 'psicologia', 'Cuestionario' );

		$o .= '<h2 class="pb">7. Cómo se construye el plan mensual</h2><table><tr><th style="width:22%">Parte</th><th>Cálculo y reglas</th><th style="width:18%">Firma</th></tr>'
			. '<tr><td><b>Medicina de precisión</b></td><td>Diagnóstico genético → fármaco específico si existe. Si no, fármacos para la obesidad cuando IMC ≥ 30 o ≥ 27 con comorbilidad (semaglutida, tirzepatida, orforglipron, naltrexona-bupropión, fentermina-topiramato), filtrados por contraindicaciones (embarazo, MEN2, pancreatitis, depresión, hipertensión). Suplementos por déficits y derivaciones (sueño, hígado, Cushing, cirugía metabólica).</td><td>Endocrinología</td></tr>'
			. '<tr><td><b>Nutrición</b></td><td>Gasto en reposo de Mifflin-St Jeor × actividad; déficit de 600 kcal (400 si hay atracones, 750 si IMC ≥ 40) con mínimo de 1.200/1.500 kcal. Proteína 1,3 g/kg de peso ajustado (0,8 si el riñón falla), grasas 30–35 %, fibra 14 g/1.000 kcal. Patrón mediterráneo de índice glucémico bajo, con DASH, hígado graso, ácido úrico o turnos de noche según el caso. Menú semanal con alimentos locales.</td><td>Nutrición</td></tr>'
			. '<tr><td><b>Rutina física</b></td><td>Nivel (inicial, medio, avanzado) por marcha de 6 min, silla 30 s e IMC; bajo impacto si hay dolor articular o IMC ≥ 35. 4 semanas progresivas: más minutos y series; fuerza 2–3 días; pasos +1.000 por semana hasta 10.000.</td><td>Entrenamiento</td></tr>'
			. '<tr><td><b>Mente, PNL y hábitos</b></td><td>4 módulos semanales según los cuestionarios: porqué y anclaje, hambre emocional o atracón, diálogo interno, nueva identidad. Audios guiados de relajación y visualización. Alertas clínicas al equipo.</td><td>Psicología</td></tr>'
			. '<tr><td><b>Metas</b></td><td>Pérdida del 2–4 % del peso en el mes (1–2,5 % en modo suave), −2 a −4 cm de cintura; rumbo de −5 % a 3 meses y −10 % a 6 meses.</td><td>Equipo</td></tr></table>';

		$o .= '<h2>8. El programa mental: PNL, relajación y motivación</h2><p>Combina entrevista motivacional, terapia cognitivo-conductual (registro sin juicio, comidas regulares, reestructuración), mindfulness («surfear el antojo») y técnicas de PNL: <b>anclaje</b> de un estado de logro, <b>reencuadre</b> del diálogo interno, cambio de <b>submodalidades</b> del antojo y <b>línea del tiempo</b> hacia el yo futuro. La relajación guiada y la autohipnosis son herramientas de calma y motivación; no sustituyen la atención psicológica o psiquiátrica cuando hace falta.</p>';
		$o .= '<h2>9. El perfil del paciente: por qué vuelve cada día</h2>' . self::list_items( array( 'Dashboard con su evolución (peso, cintura, composición, analíticas) frente a sus metas.', 'Registro diario en 30 segundos: peso opcional, agua, pasos, comidas del plan, entrenamiento, audio, ánimo y sueño.', 'Puntos (XP), 8 niveles, rachas con un comodín por semana, insignias y un reto distinto cada semana.', 'Audios guiados con su nombre y su porqué, afirmaciones del día y mensaje del equipo.', 'En modo suave (atracones o antecedente de trastorno alimentario) se premian hábitos y no kilos: no hay insignias de peso.' ) );
		$o .= '<h2>10. Seguridad y validación</h2>' . self::list_items( array( 'Nada llega al paciente sin la firma de los cuatro especialistas.', 'Los fármacos son una referencia para el médico tratante, que decide dosis y control.', 'Alertas automáticas: ideas de hacerse daño, depresión grave, cortisol alterado, fibrosis hepática, apnea.', 'Datos de salud cifrados en tránsito con firma HMAC y acceso por roles con doble factor para el equipo.' ) );
		$o .= '<h2>Fuentes</h2><p class="small">Endocrine Society: Pediatric Obesity Guideline (2017) y Pharmacological Management of Obesity (2015). AACE/ACE Obesity Guidelines. ADA Standards of Care 2026 (sección obesidad). ASMBS/IFSO: indicaciones de cirugía metabólica (2022). ESPE/ECO: obesidad monogénica. Fichas técnicas FDA/EMA de setmelanotida, metreleptina, semaglutida, tirzepatida, orforglipron y diazóxido colina. Cuestionarios: BES (Gormally 1982), PHQ-9, GAD-7, TFEQ-R18, PSQI, Rosenberg, STOP-BANG, IWQOL-Lite.</p>';
		$o .= '<div class="foot">' . self::e( Magen_Fit_Core::text( 'disclaimer' ) ) . '<br>' . self::site() . '</div></div>';
		return $o;
	}

	private static function schema_table( $section, $head ) {
		$o = '<table class="field"><tr><th>' . self::e( $head ) . '</th><th style="width:22%">Referencia</th><th>Para qué sirve</th></tr>';
		foreach ( Magen_Fit_Schema::of( $section ) as $f ) {
			if ( in_array( $f[2], array( 'textarea' ), true ) ) {
				continue;
			}
			$unit = ( $f[3] && ! is_array( $f[3] ) ) ? ' <span class="muted">(' . self::e( $f[3] ) . ')</span>' : '';
			$o   .= '<tr><td>' . self::e( $f[1] ) . $unit . '</td><td>' . self::e( $f[5] ) . '</td><td class="why">' . self::e( $f[4] ) . '</td></tr>';
		}
		return $o . '</table>';
	}
}

if ( ! defined( 'MAGEN_FIT_VERSION_DOC' ) ) {
	define( 'MAGEN_FIT_VERSION_DOC', '1.0' );
}
