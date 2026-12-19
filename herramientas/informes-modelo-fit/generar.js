// Model source reports for the MAGEN Fit demo patients (MF-FIT-0001 with genetics, MF-FIT-0002 without; fictitious).
// Every person, lab and number here is invented and matches Magen_Fit_Demo_Data.
// Usage: node generar.js <output-dir>   (needs Playwright)
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const out = process.argv[2] || './salida';
fs.mkdirSync(out, { recursive: true });

let P = { nombre: 'Valentina Rojas', codigo: 'MF-FIT-0001', sexo: 'Femenino', nac: '08/05/1992', edad: '34 años', doc: 'V-00.000.000 (demo)' };
const css = `
@page{size:A4;margin:13mm 13mm 15mm}*{box-sizing:border-box}
body{margin:0;font:9.2pt/1.38 "Inter","Segoe UI",Roboto,Arial,sans-serif;color:#1d2733;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.wm{position:fixed;top:44%;left:-5%;width:110%;text-align:center;transform:rotate(-28deg);font-size:46pt;font-weight:800;color:rgba(192,57,43,.07);letter-spacing:.08em;z-index:0;pointer-events:none}
.demo{background:#fff4e5;border:1px solid #f0c27a;color:#8a5300;border-radius:6px;padding:5px 9px;font-size:8.4pt;margin:0 0 10px}
header{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:3px solid var(--c);padding-bottom:9px;margin-bottom:10px}
.brand{display:flex;gap:10px;align-items:center}.logo{width:42px;height:42px;border-radius:10px;background:var(--c);color:#fff;display:grid;place-items:center;font-weight:800;font-size:17pt}
.brand b{display:block;font-size:14pt;color:var(--c)}.brand span{font-size:8.2pt;color:#64748b}
.hr{text-align:right;font-size:8.4pt;color:#475569}.hr b{display:block;font-size:11.5pt;color:#0f172a}
.pt{display:grid;grid-template-columns:repeat(4,1fr);gap:4px 14px;background:#f5f7fa;border:1px solid #e2e8f0;border-radius:8px;padding:8px 11px;margin-bottom:10px;font-size:8.8pt}
.pt span{color:#64748b;display:block;font-size:7.6pt;text-transform:uppercase;letter-spacing:.05em}
h2{font-size:11pt;color:var(--c);margin:10px 0 4px;padding-bottom:3px;border-bottom:1px solid #d6dee8;break-after:avoid}
table{width:100%;border-collapse:collapse;font-size:8.8pt;margin-bottom:6px}th{background:#eef2f6;text-align:left;font-weight:700;color:#334155;font-size:8pt;text-transform:uppercase;letter-spacing:.03em}
th,td{padding:3.4px 7px;border-bottom:1px solid #e5e9ef;vertical-align:top}tr{break-inside:avoid}
td.v{font-weight:700;text-align:right;white-space:nowrap}td.u,td.r{color:#475569;white-space:nowrap}
.H{color:#b42318}.L{color:#1d5fb4}.fl{font-weight:800;font-size:8pt;text-align:center}
.box{border:1px solid #d6dee8;border-radius:8px;padding:8px 11px;margin:8px 0;break-inside:avoid}.box.k{border-left:4px solid var(--c)}
.res{background:#fdf1ef;border:1px solid #f3c6bf;border-radius:8px;padding:9px 12px;margin:8px 0}
.res b.big{font-size:12pt;color:#b42318;display:block}
.sig{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:18px;break-inside:avoid}.sig div{border-top:1px solid #94a3b8;padding-top:4px;font-size:8.4pt;color:#475569}.sig b{color:#0f172a;display:block}
.small{font-size:8pt;color:#64748b}.bar{height:7px;background:#e5e9ef;border-radius:5px;position:relative;min-width:90px}.bar i{position:absolute;left:0;top:0;bottom:0;border-radius:5px;background:var(--c)}
footer{margin-top:14px;font-size:7.6pt;color:#94a3b8;border-top:1px solid #e5e9ef;padding-top:5px}
.fx{table-layout:fixed}.cols{display:grid;grid-template-columns:1fr 1fr;gap:12px}`;

const wrap = (color, body) => `<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><style>:root{--c:${color}}${css}</style></head><body><div class="wm">MODELO · DATOS FICTICIOS</div>
<div class="demo"><b>Documento modelo con datos ficticios</b> para demostración y formación del equipo MAGEN Fit. No corresponde a ninguna persona real ni a un laboratorio real.</div>${body}</body></html>`;
const head = (logo, name, sub, title, meta) => `<header><div class="brand"><div class="logo">${logo}</div><div><b>${name}</b><span>${sub}</span></div></div><div class="hr"><b>${title}</b>${meta}</div></header>`;
const pt = (extra) => `<div class="pt"><div><span>Paciente</span>${P.nombre}</div><div><span>Código</span>${P.codigo}</div><div><span>Sexo · edad</span>${P.sexo} · ${P.edad}</div><div><span>Nacimiento</span>${P.nac}</div>${extra}</div>`;
const rows = (list) => list.map(([a, v, u, r, f]) => `<tr><td>${a}</td><td class="v ${f || ''}">${v}</td><td class="u">${u}</td><td class="r">${r}</td><td class="fl ${f || ''}">${f === 'H' ? '▲ Alto' : f === 'L' ? '▼ Bajo' : ''}</td></tr>`).join('');
const T = (list) => `<table class="fx"><colgroup><col style="width:38%"><col style="width:12%"><col style="width:14%"><col style="width:24%"><col style="width:12%"></colgroup><tr><th>Análisis</th><th style="text-align:right">Resultado</th><th>Unidad</th><th>Valor de referencia</th><th></th></tr>${rows(list)}</table>`;

// 1. Laboratory (blood and urine), Helixora Diagnostics.
const lab = wrap('#1f5c99', head('H', 'Helixora Diagnostics', 'Laboratorio clínico y genómica · laboratorio ficticio', 'Informe de laboratorio', 'N.º HXD-2026-1186<br>Toma: 10/11/2026 07:20 · ayuno 12 h<br>Validado: 11/11/2026 15:40') +
pt('<div><span>Médico solicitante</span>Dra. Mariana Lugo (demo)</div><div><span>Programa</span>MAGEN Fit · evaluación inicial</div><div><span>Muestra</span>Suero, plasma EDTA, orina</div><div><span>Documento</span>' + P.doc + '</div>') +
`<h2>Metabolismo de la glucosa</h2>` + T([
 ['Glucosa en ayunas', '104', 'mg/dL', '70 – 99', 'H'], ['Hemoglobina glicada (HbA1c)', '5,9', '%', '< 5,7', 'H'], ['Insulina en ayunas', '18,2', 'µUI/mL', '2,0 – 20,0'],
 ['HOMA-IR (calculado)', '4,7', '', '< 2,5', 'H'], ['Índice TyG (calculado)', '9,18', '', '< 8,5', 'H']]) +
`<h2>Perfil lipídico</h2>` + T([
 ['Colesterol total', '206', 'mg/dL', '< 200', 'H'], ['Triglicéridos', '186', 'mg/dL', '< 150', 'H'], ['Colesterol HDL', '41', 'mg/dL', '> 50 (mujer)', 'L'],
 ['Colesterol LDL (Friedewald)', '128', 'mg/dL', '< 130'], ['Colesterol no-HDL', '165', 'mg/dL', '< 160', 'H']]) +
`<h2>Función hepática</h2>` + T([
 ['ALT (TGP)', '48', 'U/L', '< 33 (mujer)', 'H'], ['AST (TGO)', '36', 'U/L', '< 35', 'H'], ['GGT', '52', 'U/L', '< 40', 'H'], ['FIB-4 (calculado)', '0,70', '', '< 1,30 bajo riesgo']]) +
`<h2>Función renal y ácido úrico</h2>` + T([
 ['Creatinina', '0,74', 'mg/dL', '0,51 – 0,95'], ['TFG estimada (CKD-EPI 2021)', '109', 'mL/min/1,73 m²', '> 90'], ['Ácido úrico', '6,4', 'mg/dL', '2,4 – 5,7', 'H'],
 ['Cociente albúmina/creatinina en orina', '12', 'mg/g', '< 30']]) +
`<h2>Hematología</h2>` + T([
 ['Hemoglobina', '13,4', 'g/dL', '12,0 – 15,5'], ['Leucocitos', '7,2', '× 10³/µL', '4,0 – 10,5'], ['Plaquetas', '262', '× 10³/µL', '150 – 400'], ['Ferritina', '46', 'ng/mL', '30 – 300']]) +
`<h2>Endocrinología</h2>` + T([
 ['TSH', '2,4', 'µUI/mL', '0,4 – 4,0'], ['T4 libre', '1,2', 'ng/dL', '0,8 – 1,8'], ['Cortisol tras 1 mg de dexametasona', '1,1', 'µg/dL', '< 1,8 (supresión normal)'],
 ['Leptina', '48,5', 'ng/mL', 'Según IMC; elevada en obesidad']]) +
`<h2>Vitaminas e inflamación</h2>` + T([
 ['25-OH vitamina D', '18', 'ng/mL', '30 – 100', 'L'], ['Vitamina B12', '412', 'pg/mL', '> 300'], ['Proteína C reactiva ultrasensible', '4,8', 'mg/L', '< 3,0', 'H']]) +
`<div class="box k"><b>Comentario del laboratorio.</b> Perfil compatible con resistencia a la insulina y prediabetes (glucosa y HbA1c), dislipidemia aterogénica (triglicéridos altos y HDL bajo), elevación leve de transaminasas y GGT, déficit de vitamina D e inflamación de bajo grado. Función tiroidea y supresión de cortisol normales: no orientan a causa endocrina secundaria. Los índices calculados (HOMA-IR, TyG, FIB-4, TFG) se informan como apoyo a la interpretación clínica.</div>
<div class="sig"><div><b>Lic. Gabriela Torres (demo)</b>Bioanalista · validación técnica</div><div><b>Dr. Ricardo Ibarra (demo)</b>Director del laboratorio · validación clínica</div></div>
<footer>Helixora Diagnostics es un laboratorio ficticio usado en las demostraciones de Magen Fold. Valores de referencia para adultos; interpretar siempre con la historia clínica.</footer>`);

// 2. Genetic panel.
const genes = ['ADCY3','ALMS1','ARL6','BBIP1','BBS1','BBS2','BBS4','BBS5','BBS7','BBS9','BBS10','BBS12','BDNF','CEP290','CPE','DYRK1B','GNAS','IFT172','IFT27','IFT74','KSR2','LEP','LEPR','LZTFL1','MAGEL2','MC3R','MC4R','MECP2','MKKS','MKS1','MRAP2','NR0B2','NTRK2','PCSK1','PHF6','PHIP','POMC','PPARG','SDCCAG8','SEMA3A','SH2B1','SIM1','SPG11','TBX3','TRPC5','TTC8','TUB','UCP1','UCP3','VPS13B','WDPCP','C8orf37'];
const gen = wrap('#1f5c99', head('H', 'Helixora Diagnostics', 'Laboratorio clínico y genómica · laboratorio ficticio', 'Informe de genética molecular', 'N.º HXD-2026-1187<br>Recepción: 10/11/2026<br>Emisión: 24/11/2026') +
pt('<div><span>Médico solicitante</span>Dra. Mariana Lugo (demo)</div><div><span>Estudio</span>Panel NGS de obesidad monogénica</div><div><span>Muestra</span>Sangre periférica (EDTA)</div><div><span>Indicación</span>Obesidad desde los 4 años, hiperfagia moderada</div>') +
`<div class="res"><b class="big">Resultado: POSITIVO</b>Se detectó una variante <b>patogénica</b> en heterocigosis en el gen <b>MC4R</b>, compatible con obesidad monogénica por deficiencia parcial del receptor de melanocortina 4 (herencia autosómica dominante con penetrancia incompleta).</div>
<h2>Variante detectada</h2><table><tr><th>Gen</th><th>Transcrito</th><th>Variante (HGVS)</th><th>Proteína</th><th>Cigosidad</th><th>Clasificación (ACMG/AMP)</th></tr>
<tr><td><b>MC4R</b></td><td>NM_005912.3</td><td>c.105C&gt;A</td><td>p.(Tyr35Ter)</td><td>Heterocigota</td><td class="H"><b>Patogénica</b><br><span class="small">PVS1, PS4, PM2</span></td></tr></table>
<div class="box"><b>Interpretación.</b> Variante sin sentido que introduce un codón de parada prematuro en el dominio extracelular N-terminal del receptor (pérdida de función). Descrita de forma recurrente en personas con obesidad de inicio temprano y en bases de datos poblacionales con frecuencia muy baja. La deficiencia de MC4R es la causa monogénica más frecuente de obesidad. La literatura muestra que los portadores heterocigotos responden a los agonistas de GLP-1 y a la cirugía bariátrica de forma comparable a los no portadores.</div>
<h2>Variante de riesgo poligénico (informativa)</h2><table><tr><th>Gen</th><th>Polimorfismo</th><th>Genotipo</th><th>Significado</th></tr><tr><td>FTO</td><td>rs9939609</td><td>A/A</td><td>Alelo de riesgo en homocigosis: aumento pequeño del riesgo de obesidad poblacional. No es diagnóstico.</td></tr></table>
<h2>Metodología</h2><p>Captura por hibridación y secuenciación masiva en paralelo (NGS, lecturas pareadas 2×150). Cobertura media 248×; 99,6 % de las regiones codificantes y ±10 pb intrónicas con ≥ 20×. Análisis de variantes de un solo nucleótido e inserciones/deleciones pequeñas. Variante confirmada por secuenciación Sanger. <b>No se realizó MLPA</b> (deleciones o duplicaciones de exones completos no evaluadas). Clasificación según ACMG/AMP 2015 y recomendaciones ClinGen.</p>
<h2>Genes analizados (${genes.length})</h2><p class="small">${genes.join(' · ')}</p>
<h2>Recomendaciones</h2><ul><li>Asesoramiento genético. Estudio de familiares de primer grado (la madre y la hija pueden ser portadoras: 50 % de probabilidad de transmisión).</li><li>La setmelanotida no está aprobada para portadores heterocigotos de MC4R; se valoran los agonistas de GLP-1 según criterio médico.</li><li>Un resultado negativo en otros genes no descarta todas las causas genéticas.</li></ul>
<div class="sig"><div><b>Dra. Elena Marcano (demo)</b>Genetista clínica</div><div><b>Dr. Ricardo Ibarra (demo)</b>Director del laboratorio</div></div>
<footer>Helixora Diagnostics es un laboratorio ficticio usado en las demostraciones de Magen Fold. Informe modelo con fines de formación.</footer>`);

// 3. Physical evaluation.
const bar = (pct) => `<div class="bar"><i style="width:${Math.min(100, pct)}%"></i></div>`;
const fis = wrap('#2f8f83', head('M', 'MAGEN Fit · Evaluación física', 'Composición corporal, capacidad aeróbica y fuerza', 'Informe de evaluación física', 'Fecha: 14/11/2026 · 08:30<br>Evaluador: Carlos Méndez (demo)') +
pt('<div><span>Talla</span>164 cm</div><div><span>Actividad actual</span>Sedentaria · 4.200 pasos/día</div><div><span>Preferencia</span>Baile</div><div><span>Disponibilidad</span>4 días · 45 min</div>') +
`<div class="cols"><div><h2>Antropometría</h2><table><tr><th>Medida</th><th style="text-align:right">Valor</th><th>Referencia</th></tr>
<tr><td>Peso</td><td class="v">98,4 kg</td><td class="r">—</td></tr><tr><td>IMC</td><td class="v H">36,6 kg/m²</td><td class="r">18,5 – 24,9 (obesidad grado II)</td></tr>
<tr><td>Cintura</td><td class="v H">104 cm</td><td class="r">&lt; 80 cm (mujer)</td></tr><tr><td>Cadera</td><td class="v">121 cm</td><td class="r">—</td></tr>
<tr><td>Cintura/cadera</td><td class="v H">0,86</td><td class="r">&lt; 0,85</td></tr><tr><td>Cintura/talla</td><td class="v H">0,63</td><td class="r">&lt; 0,50</td></tr><tr><td>Cuello</td><td class="v">36 cm</td><td class="r">&lt; 40 cm</td></tr></table></div>
<div><h2>Composición corporal (bioimpedancia)</h2><table><tr><th>Medida</th><th style="text-align:right">Valor</th><th>Referencia</th></tr>
<tr><td>Grasa corporal</td><td class="v H">44,5 %</td><td class="r">21 – 33 % (mujer)</td></tr><tr><td>Masa grasa</td><td class="v">43,8 kg</td><td class="r">—</td></tr>
<tr><td>Masa muscular esquelética</td><td class="v">29,8 %</td><td class="r">24 – 30 %</td></tr><tr><td>Grasa visceral (nivel)</td><td class="v H">12</td><td class="r">1 – 9</td></tr>
<tr><td>Metabolismo en reposo (medido)</td><td class="v">1.668 kcal</td><td class="r">—</td></tr></table></div></div>
<h2>Signos vitales en reposo</h2><table><tr><th>Medida</th><th style="text-align:right">Valor</th><th>Referencia</th></tr><tr><td>Presión arterial</td><td class="v H">134 / 86 mmHg</td><td class="r">&lt; 130 / 85</td></tr><tr><td>Frecuencia cardiaca</td><td class="v">82 lpm</td><td class="r">60 – 100</td></tr><tr><td>Saturación de oxígeno</td><td class="v">98 %</td><td class="r">≥ 95 %</td></tr></table>
<h2>Pruebas funcionales</h2><table><tr><th>Prueba</th><th style="text-align:right">Resultado</th><th>Esperado / referencia</th><th style="width:22%">Nivel</th></tr>
<tr><td>Marcha de 6 minutos</td><td class="v">432 m</td><td class="r">591 m (Enright) · 73 %</td><td>${bar(73)}</td></tr>
<tr><td>Levantarse de la silla 30 s</td><td class="v">11 rep.</td><td class="r">12 – 17 (bajo)</td><td>${bar(55)}</td></tr>
<tr><td>Dinamometría de mano (dominante)</td><td class="v">24 kg</td><td class="r">≥ 27 kg (mujer 30–39)</td><td>${bar(70)}</td></tr>
<tr><td>Flexibilidad (sentado, alcance)</td><td class="v">+4 cm</td><td class="r">+6 a +15 cm</td><td>${bar(45)}</td></tr>
<tr><td>Equilibrio monopodal (ojos abiertos)</td><td class="v">18 s</td><td class="r">≥ 30 s</td><td>${bar(60)}</td></tr>
<tr><td>Borg al terminar la marcha</td><td class="v">13</td><td class="r">«algo duro»</td><td></td></tr></table>
<div class="box k"><b>Observaciones.</b> Dolor leve en rodilla derecha al subir escaleras (2/10), sin derrame ni inestabilidad; sin lesiones previas. Capacidad aeróbica y fuerza de piernas por debajo de lo esperado para la edad. Apta para ejercicio de bajo impacto. Recomendado: fuerza 2–3 días (sentadilla a caja alta, sin saltos), aeróbico de bajo impacto (baile, caminata, bicicleta) en zona de 123–138 lpm. Repetir la marcha, la silla y la dinamometría en la semana 4.</div>
<div class="sig"><div><b>Carlos Méndez (demo)</b>Entrenamiento para la pérdida de peso</div><div><b>Dra. Mariana Lugo (demo)</b>Endocrinología · apta para ejercicio</div></div>
<footer>Documento modelo de MAGEN Fit con datos ficticios. Referencias: Enright y Sherrill 1998 (marcha de 6 min), Rikli y Jones (Senior Fitness Test), ACSM.</footer>`);

// 4. Psychological evaluation.
const ps = (n, v, max, cut, lvl, f) => `<tr><td><b>${n}</b></td><td class="v ${f || ''}">${v}</td><td class="r">0 – ${max}</td><td>${bar(v / max * 100)}</td><td class="r">${cut}</td><td class="${f || ''}">${lvl}</td></tr>`;
const psi = wrap('#5b4b9a', head('M', 'MAGEN Fit · Psicología y PNL', 'Conducta alimentaria, ánimo, sueño y motivación', 'Informe de evaluación psicológica', 'Fecha: 13/11/2026<br>Evaluador: Psic. Andrés Salas (demo)') +
pt('<div><span>Modalidad</span>Entrevista + cuestionarios autoaplicados</div><div><span>Duración</span>60 min</div><div><span>Antecedentes</span>Sin TCA ni tratamiento psiquiátrico</div><div><span>Etapa de cambio</span>Preparación (Prochaska)</div>') +
`<h2>Resultados de los cuestionarios</h2><table><tr><th>Instrumento</th><th style="text-align:right">Puntaje</th><th>Rango</th><th style="width:16%"></th><th>Punto de corte</th><th>Interpretación</th></tr>
${ps('BES · Escala de atracones', 21, 46, '≥ 18 moderado · ≥ 27 grave', 'Atracones moderados', 'H')}
${ps('PHQ-9 · Depresión', 8, 27, '5–9 leve · ≥ 10 moderado', 'Síntomas leves', '')}
<tr><td>&nbsp;&nbsp;PHQ-9 ítem 9 (ideas de hacerse daño)</td><td class="v">0</td><td class="r">0 – 3</td><td></td><td class="r">&gt; 0 activa alerta</td><td>Negativo</td></tr>
${ps('GAD-7 · Ansiedad', 7, 21, '5–9 leve · ≥ 10 moderado', 'Ansiedad leve', '')}
${ps('TFEQ-R18 · Restricción cognitiva', 39, 100, '≥ 60 alta', 'Moderada', '')}
${ps('TFEQ-R18 · Descontrol alimentario', 66, 100, '≥ 50 alto', 'Alto', 'H')}
${ps('TFEQ-R18 · Comer emocional', 72, 100, '≥ 50 alto', 'Alto', 'H')}
${ps('PSQI · Calidad del sueño', 9, 21, '> 5 mala calidad', 'Sueño de mala calidad', 'H')}
${ps('Rosenberg · Autoestima', 23, 40, '< 26 baja', 'Autoestima baja', 'L')}
${ps('STOP-BANG · Apnea del sueño', 2, 8, '≥ 3 riesgo intermedio', 'Riesgo bajo', '')}
${ps('IWQOL-Lite · Calidad de vida y peso', 58, 100, 'Más alto = mejor', 'Afectada (moderada)', 'L')}
${ps('Motivación para el cambio', 8, 10, '≥ 6 adecuada', 'Alta', '')}</table>
<h2>Entrevista</h2><div class="cols"><div class="box"><b>Patrón principal</b><br>Come de más por la noche (21:00) tras días de estrés laboral, con sensación de pérdida de control y culpa posterior. Picoteo dulce a las 17:30. Duerme unas 6 horas.</div><div class="box"><b>Creencias y recursos</b><br>Creencia limitante: «si no lo hago perfecto, no sirve» (pensamiento de todo o nada). Recursos: su hija de 6 años como motivo principal, disciplina en el trabajo, apoyo de la pareja.</div></div>
<div class="box k"><b>Impresión y recomendaciones.</b> Atracones de intensidad moderada asociados a comer emocional y a estrés, sin criterios de riesgo (PHQ-9 ítem 9 negativo). Se recomienda <b>modo suave</b> del plan: déficit calórico moderado, comidas regulares, sin pesaje diario ni metas centradas en la báscula. Programa mental de 4 semanas: «mi porqué» y anclaje (su hija), técnica de la ola del antojo a las 21:00, reestructuración del diálogo interno («un día malo no borra el progreso») y nueva identidad. Higiene del sueño con audio nocturno. Reevaluar BES, PHQ-9, GAD-7 y PSQI al final del mes.</div>
<p class="small">Las técnicas de PNL, relajación guiada y visualización son apoyo motivacional y no sustituyen la psicoterapia ni el tratamiento psiquiátrico cuando hace falta.</p>
<div class="sig"><div><b>Psic. Andrés Salas (demo)</b>Psicología clínica y PNL</div><div><b>Valentina Rojas</b>Recibí la devolución de resultados</div></div>
<footer>Documento modelo de MAGEN Fit con datos ficticios. Instrumentos: BES (Gormally 1982), PHQ-9, GAD-7, TFEQ-R18 (puntajes transformados 0–100), PSQI, Rosenberg (escala 10–40), STOP-BANG, IWQOL-Lite (0–100).</footer>`);

// ---- Demo 2: MF-FIT-0002, adult-onset obesity, no genetic study (3 reports). ----
const set1 = [['1-Laboratorio-Helixora-HXD-2026-1186', lab], ['2-Panel-genetico-obesidad-Helixora-HXD-2026-1187', gen], ['3-Evaluacion-fisica-MAGEN-Fit', fis], ['4-Evaluacion-psicologica-MAGEN-Fit', psi]];
const P1 = P;
P = { nombre: 'Daniel Gómez', codigo: 'MF-FIT-0002', sexo: 'Masculino', nac: '22/03/1981', edad: '45 años', doc: 'V-00.000.001 (demo)' };
const lab2 = wrap('#1f5c99', head('H', 'Helixora Diagnostics', 'Laboratorio clínico y genómica · laboratorio ficticio', 'Informe de laboratorio', 'N.º HXD-2026-1203<br>Toma: 12/11/2026 07:05 · ayuno 12 h<br>Validado: 13/11/2026 14:10') +
pt('<div><span>Médico solicitante</span>Dra. Mariana Lugo (demo)</div><div><span>Programa</span>MAGEN Fit · evaluación inicial</div><div><span>Muestra</span>Suero, plasma EDTA, orina</div><div><span>Documento</span>' + P.doc + '</div>') +
`<h2>Metabolismo de la glucosa</h2>` + T([
 ['Glucosa en ayunas', '109', 'mg/dL', '70 – 99', 'H'], ['Hemoglobina glicada (HbA1c)', '6,0', '%', '< 5,7', 'H'], ['Insulina en ayunas', '21,5', 'µUI/mL', '2,0 – 20,0', 'H'],
 ['HOMA-IR (calculado)', '5,8', '', '< 2,5', 'H'], ['Índice TyG (calculado)', '9,35', '', '< 8,5', 'H']]) +
`<h2>Perfil lipídico</h2>` + T([
 ['Colesterol total', '219', 'mg/dL', '< 200', 'H'], ['Triglicéridos', '212', 'mg/dL', '< 150', 'H'], ['Colesterol HDL', '36', 'mg/dL', '> 40 (hombre)', 'L'],
 ['Colesterol LDL (Friedewald)', '141', 'mg/dL', '< 130', 'H'], ['Colesterol no-HDL', '183', 'mg/dL', '< 160', 'H']]) +
`<h2>Función hepática</h2>` + T([
 ['ALT (TGP)', '56', 'U/L', '< 41 (hombre)', 'H'], ['AST (TGO)', '41', 'U/L', '< 40', 'H'], ['GGT', '68', 'U/L', '< 60', 'H'], ['FIB-4 (calculado)', '1,07', '', '< 1,30 bajo riesgo']]) +
`<h2>Función renal y ácido úrico</h2>` + T([
 ['Creatinina', '1,02', 'mg/dL', '0,67 – 1,17'], ['TFG estimada (CKD-EPI 2021)', '92', 'mL/min/1,73 m²', '> 90'], ['Ácido úrico', '7,8', 'mg/dL', '3,4 – 7,0', 'H'],
 ['Cociente albúmina/creatinina en orina', '18', 'mg/g', '< 30']]) +
`<h2>Hematología</h2>` + T([
 ['Hemoglobina', '15,1', 'g/dL', '13,5 – 17,5'], ['Leucocitos', '7,9', '× 10³/µL', '4,0 – 10,5'], ['Plaquetas', '231', '× 10³/µL', '150 – 400'], ['Ferritina', '260', 'ng/mL', '30 – 400']]) +
`<h2>Endocrinología</h2>` + T([
 ['TSH', '1,9', 'µUI/mL', '0,4 – 4,0'], ['T4 libre', '1,3', 'ng/dL', '0,8 – 1,8']]) +
`<h2>Vitaminas e inflamación</h2>` + T([
 ['25-OH vitamina D', '22', 'ng/mL', '30 – 100', 'L'], ['Vitamina B12', '390', 'pg/mL', '> 300'], ['Proteína C reactiva ultrasensible', '3,6', 'mg/L', '< 3,0', 'H']]) +
`<div class="box k"><b>Comentario del laboratorio.</b> Perfil compatible con prediabetes y resistencia a la insulina, dislipidemia aterogénica con LDL elevado, hígado graso probable (ALT, AST y GGT altas con FIB-4 de bajo riesgo), hiperuricemia, déficit de vitamina D e inflamación de bajo grado. Función tiroidea normal. Los índices calculados se informan como apoyo a la interpretación clínica.</div>
<div class="sig"><div><b>Lic. Gabriela Torres (demo)</b>Bioanalista · validación técnica</div><div><b>Dr. Ricardo Ibarra (demo)</b>Director del laboratorio · validación clínica</div></div>
<footer>Helixora Diagnostics es un laboratorio ficticio usado en las demostraciones de Magen Fold. Valores de referencia para adultos; interpretar siempre con la historia clínica.</footer>`);

const fis2 = wrap('#2f8f83', head('M', 'MAGEN Fit · Evaluación física', 'Composición corporal, capacidad aeróbica y fuerza', 'Informe de evaluación física', 'Fecha: 16/11/2026 · 07:30<br>Evaluador: Carlos Méndez (demo)') +
pt('<div><span>Talla</span>176 cm</div><div><span>Actividad actual</span>Sedentario · 3.800 pasos/día</div><div><span>Preferencia</span>Bicicleta</div><div><span>Disponibilidad</span>4 días · 40 min</div>') +
`<div class="cols"><div><h2>Antropometría</h2><table><tr><th>Medida</th><th style="text-align:right">Valor</th><th>Referencia</th></tr>
<tr><td>Peso</td><td class="v">108,6 kg</td><td class="r">—</td></tr><tr><td>IMC</td><td class="v H">35,1 kg/m²</td><td class="r">18,5 – 24,9 (obesidad grado II)</td></tr>
<tr><td>Cintura</td><td class="v H">114 cm</td><td class="r">&lt; 94 cm (hombre)</td></tr><tr><td>Cadera</td><td class="v">112 cm</td><td class="r">—</td></tr>
<tr><td>Cintura/cadera</td><td class="v H">1,02</td><td class="r">&lt; 0,90</td></tr><tr><td>Cintura/talla</td><td class="v H">0,65</td><td class="r">&lt; 0,50</td></tr><tr><td>Cuello</td><td class="v H">44 cm</td><td class="r">&lt; 43 cm (hombre)</td></tr></table></div>
<div><h2>Composición corporal (bioimpedancia)</h2><table><tr><th>Medida</th><th style="text-align:right">Valor</th><th>Referencia</th></tr>
<tr><td>Grasa corporal</td><td class="v H">33,8 %</td><td class="r">8 – 25 % (hombre)</td></tr><tr><td>Masa grasa</td><td class="v">36,7 kg</td><td class="r">—</td></tr>
<tr><td>Masa muscular esquelética</td><td class="v">38,5 %</td><td class="r">33 – 39 %</td></tr><tr><td>Grasa visceral (nivel)</td><td class="v H">16</td><td class="r">1 – 9</td></tr>
<tr><td>Metabolismo en reposo (medido)</td><td class="v">1.985 kcal</td><td class="r">—</td></tr></table></div></div>
<h2>Signos vitales en reposo</h2><table><tr><th>Medida</th><th style="text-align:right">Valor</th><th>Referencia</th></tr><tr><td>Presión arterial</td><td class="v H">138 / 88 mmHg</td><td class="r">&lt; 130 / 85 (con losartán)</td></tr><tr><td>Frecuencia cardiaca</td><td class="v">78 lpm</td><td class="r">60 – 100</td></tr><tr><td>Saturación de oxígeno</td><td class="v">96 %</td><td class="r">≥ 95 %</td></tr></table>
<h2>Pruebas funcionales</h2><table><tr><th>Prueba</th><th style="text-align:right">Resultado</th><th>Esperado / referencia</th><th style="width:22%">Nivel</th></tr>
<tr><td>Marcha de 6 minutos</td><td class="v">470 m</td><td class="r">606 m (Enright) · 78 %</td><td>${bar(78)}</td></tr>
<tr><td>Levantarse de la silla 30 s</td><td class="v">13 rep.</td><td class="r">14 – 19 (bajo)</td><td>${bar(60)}</td></tr>
<tr><td>Dinamometría de mano (dominante)</td><td class="v">41 kg</td><td class="r">≥ 40 kg (hombre 40–49)</td><td>${bar(82)}</td></tr>
<tr><td>Flexibilidad (sentado, alcance)</td><td class="v">−2 cm</td><td class="r">+2 a +12 cm</td><td>${bar(30)}</td></tr>
<tr><td>Equilibrio monopodal (ojos abiertos)</td><td class="v">22 s</td><td class="r">≥ 30 s</td><td>${bar(70)}</td></tr>
<tr><td>Borg al terminar la marcha</td><td class="v">14</td><td class="r">«algo duro»</td><td></td></tr></table>
<div class="box k"><b>Observaciones.</b> Sin lesiones ni dolor articular. Ronca y se levanta cansado: se sugiere estudio de sueño. Capacidad aeróbica y fuerza de piernas por debajo de lo esperado; fuerza de prensión normal. Apto para ejercicio de bajo impacto con control de presión. Recomendado: bicicleta (fija o de paseo) y caminata en zona de 113–130 lpm, fuerza 2 días con máquinas y peso corporal, movilidad de cadera e isquiotibiales. Repetir la marcha, la silla y la flexibilidad en la semana 4.</div>
<div class="sig"><div><b>Carlos Méndez (demo)</b>Entrenamiento para la pérdida de peso</div><div><b>Dra. Mariana Lugo (demo)</b>Endocrinología · apto para ejercicio</div></div>
<footer>Documento modelo de MAGEN Fit con datos ficticios. Referencias: Enright y Sherrill 1998 (marcha de 6 min), Rikli y Jones (Senior Fitness Test), ACSM.</footer>`);

const psi2 = wrap('#5b4b9a', head('M', 'MAGEN Fit · Psicología y PNL', 'Conducta alimentaria, ánimo, sueño y motivación', 'Informe de evaluación psicológica', 'Fecha: 15/11/2026<br>Evaluador: Psic. Andrés Salas (demo)') +
pt('<div><span>Modalidad</span>Entrevista + cuestionarios autoaplicados</div><div><span>Duración</span>50 min</div><div><span>Antecedentes</span>Sin TCA ni tratamiento psiquiátrico</div><div><span>Etapa de cambio</span>Preparación (Prochaska)</div>') +
`<h2>Resultados de los cuestionarios</h2><table><tr><th>Instrumento</th><th style="text-align:right">Puntaje</th><th>Rango</th><th style="width:16%"></th><th>Punto de corte</th><th>Interpretación</th></tr>
${ps('BES · Escala de atracones', 9, 46, '≥ 18 moderado · ≥ 27 grave', 'Sin atracones', '')}
${ps('PHQ-9 · Depresión', 5, 27, '5–9 leve · ≥ 10 moderado', 'Síntomas leves', '')}
<tr><td>&nbsp;&nbsp;PHQ-9 ítem 9 (ideas de hacerse daño)</td><td class="v">0</td><td class="r">0 – 3</td><td></td><td class="r">&gt; 0 activa alerta</td><td>Negativo</td></tr>
${ps('GAD-7 · Ansiedad', 6, 21, '5–9 leve · ≥ 10 moderado', 'Ansiedad leve', '')}
${ps('TFEQ-R18 · Restricción cognitiva', 33, 100, '≥ 60 alta', 'Baja', '')}
${ps('TFEQ-R18 · Descontrol alimentario', 45, 100, '≥ 50 alto', 'Moderado', '')}
${ps('TFEQ-R18 · Comer emocional', 38, 100, '≥ 50 alto', 'Moderado', '')}
${ps('PSQI · Calidad del sueño', 10, 21, '> 5 mala calidad', 'Sueño de mala calidad', 'H')}
${ps('Rosenberg · Autoestima', 29, 40, '< 26 baja', 'Adecuada', '')}
${ps('STOP-BANG · Apnea del sueño', 6, 8, '≥ 5 riesgo alto', 'Riesgo alto', 'H')}
${ps('IWQOL-Lite · Calidad de vida y peso', 66, 100, 'Más alto = mejor', 'Afectada (leve)', '')}
${ps('Motivación para el cambio', 7, 10, '≥ 6 adecuada', 'Adecuada', '')}</table>
<h2>Entrevista</h2><div class="cols"><div class="box"><b>Patrón principal</b><br>Se salta el desayuno, come rápido y tarde por el trabajo y pica en el carro entre visitas (empanada y malta). Cena pesada a las 21:30. Duerme unas 6 horas, ronca y se levanta cansado.</div><div class="box"><b>Creencias y recursos</b><br>Creencia: «no tengo tiempo para cuidarme». Recursos: el infarto de su padre como alarma, sus dos hijos y el fútbol con amigos como meta, buena organización en el trabajo.</div></div>
<div class="box k"><b>Impresión y recomendaciones.</b> Sin atracones ni criterios de riesgo (PHQ-9 ítem 9 negativo). Patrón de comida desordenada por la agenda, más que emocional. Riesgo alto de apnea del sueño: derivar a estudio de sueño. Se recomienda el plan en modo normal: horarios fijos, comida preparada para el carro, «mi porqué» (sus hijos y el fútbol) y rutina de sueño. Reevaluar PSQI y STOP-BANG tras el estudio de sueño.</div>
<p class="small">Las técnicas de PNL, relajación guiada y visualización son apoyo motivacional y no sustituyen la psicoterapia ni el tratamiento psiquiátrico cuando hace falta.</p>
<div class="sig"><div><b>Psic. Andrés Salas (demo)</b>Psicología clínica y PNL</div><div><b>Daniel Gómez</b>Recibí la devolución de resultados</div></div>
<footer>Documento modelo de MAGEN Fit con datos ficticios. Instrumentos: BES (Gormally 1982), PHQ-9, GAD-7, TFEQ-R18 (puntajes transformados 0–100), PSQI, Rosenberg (escala 10–40), STOP-BANG, IWQOL-Lite (0–100).</footer>`);
const set2 = [['1-Laboratorio-Helixora-HXD-2026-1203', lab2], ['2-Evaluacion-fisica-MAGEN-Fit', fis2], ['3-Evaluacion-psicologica-MAGEN-Fit', psi2]];

// Which set: node generar.js <dir> [1|2]  (default: both).
const which = process.argv[3] || 'todos';
const jobs = [];
if (which !== '2') set1.forEach(([n, h]) => jobs.push([`MF-FIT-0001-Valentina-Rojas-${n}`, h]));
if (which !== '1') set2.forEach(([n, h]) => jobs.push([`MF-FIT-0002-Daniel-Gomez-${n}`, h]));

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage();
  for (const [n, html] of jobs) {
    await p.setContent(html, { waitUntil: 'load' });
    await p.pdf({ path: path.join(out, `${n}.pdf`), format: 'A4', printBackground: true, preferCSSPageSize: true });
    console.log(n);
  }
  await b.close();
})();
