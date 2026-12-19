#!/usr/bin/env python3
"""Builds the «Antes y después» data package for MAGEN Hub.

Reads the folder with the laboratory reports (LAB) and the Magen Fold results (MAG),
renders every PDF page to WebP (the PDFs never reach the site) and writes one folder
per case with its caso.json. Then zips it in parts that fit the usual upload limits.

Uso:  python3 -I preparar.py "<carpeta Informes Secuenciacion ADN>" <salida> [--mb 40]
Necesita pdftoppm (poppler) y Pillow.
"""
import json
import os
import re
import subprocess
import sys
import tempfile
import zipfile

from PIL import Image

WIDTH = 1240     # px of each page image (A4 at ~150 dpi)
QUALITY = 72

# The five anonymised clinical cases (CIGEN) keep the codes they had in the analyzer.
OLD = {
    '1': ('mf-2026-c01', 'MF-2026-C01', 'Cáncer hereditario', 'Panel germinal de cáncer hereditario', 'Negativo: sin variantes patogénicas; VUS no relacionada (RAD50)', 'RAD50'),
    '2': ('mf-2026-c02', 'MF-2026-C02', 'Cáncer de mama y ovario', 'Panel germinal de cáncer femenino', 'Positivo: BRCA1 c.4552C>T p.(Gln1518*), patogénica', 'BRCA1'),
    '3': ('mf-2026-c03', 'MF-2026-C03', 'Cáncer de próstata', 'Panel germinal de cáncer masculino', 'Negativo: sin variantes patogénicas; VUS detectadas', ''),
    '4': ('mf-2026-c04', 'MF-2026-C04', 'Cardiopatía (miocardiopatía)', 'Panel cardiaco', 'Positivo: MYBPC3 c.410C>G p.(Ser137*), patogénica', 'MYBPC3'),
    '5': ('mf-2026-c05', 'MF-2026-C05', 'Hemofilia A', 'Gen F8', 'Positivo: F8 c.6403C>T p.(Arg2135*), patogénica', 'F8'),
}

# Readable titles of the 23 test cases (the file names come without accents).
TITLES = {
    1: 'Diabetes MODY 11', 2: 'Nefropatía hiperuricémica', 3: 'Hipogonadismo hipogonadotrópico 21',
    4: 'Hipogonadismo hipogonadotrópico 24', 5: 'Neuroferritinopatía (NBIA3)', 6: 'Hipogonadismo hipogonadotrópico 15',
    7: 'Diabetes MODY 10', 8: 'Diabetes MODY 13', 9: 'Hipogonadismo hipogonadotrópico 8',
    10: 'Hipogonadismo hipogonadotrópico 23', 11: 'Miocardiopatía dilatada', 12: 'Poliposis adenomatosa familiar 3',
    13: 'Anemia de Diamond-Blackfan', 14: 'Anemia de Diamond-Blackfan', 15: 'Anemia de Diamond-Blackfan',
    16: 'Anemia de Diamond-Blackfan', 17: 'Anemia ferropénica refractaria (IRIDA)', 18: 'Síndrome de Alport',
    19: 'Síndrome de Alport', 20: 'Síndrome de Alport', 21: 'Síndrome de Alport',
    22: 'Acidemia propiónica', 23: 'Agammaglobulinemia',
}

# MAG file suffixes written by the analyzer export → key of the version in caso.json.
VARIANTS = {'informe completo ES': 'completo-es', 'full report EN': 'completo-en', 'paciente ES': 'paciente-es', 'patient EN': 'paciente-en'}


def text(pdf):
    return subprocess.run(['pdftotext', '-layout', pdf, '-'], capture_output=True, text=True).stdout


def render(pdf, out_dir, prefix):
    """Renders every page of pdf to out_dir/prefix-N.webp; returns the file names."""
    names = []
    with tempfile.TemporaryDirectory() as tmp:
        subprocess.run(['pdftoppm', '-q', '-r', '150', '-png', pdf, os.path.join(tmp, 'p')], check=True)
        pages = sorted(os.listdir(tmp), key=lambda n: int(re.search(r'(\d+)\.png$', n).group(1)))
        for i, p in enumerate(pages, 1):
            im = Image.open(os.path.join(tmp, p)).convert('RGB')
            if im.width != WIDTH:
                im = im.resize((WIDTH, round(im.height * WIDTH / im.width)), Image.LANCZOS)
            name = '%s-%d.webp' % (prefix, i)
            im.save(os.path.join(out_dir, name), 'WEBP', quality=QUALITY, method=4)
            names.append({'f': name, 'w': im.width, 'h': im.height})
    return names


def new_case_meta(lab_pdf, num, topic):
    t = text(lab_pdf)
    study = re.search(r'Estudio solicitado\s+(.+?)\n\s*\n', t, re.S)
    study = re.sub(r'\s+', ' ', study.group(1)).strip() if study else ''
    res = re.search(r'\nResultado\s*\n(.+?)\n\s*\n', t, re.S)
    res = re.sub(r'\s+', ' ', res.group(1)).strip() if res else ''
    res = ' '.join(re.split(r'(?<=\.) ', res)[:2])  # «POSITIVO. Se detecta …»
    gene = re.search(r'\nGen\s{2,}.*\n\s*(\S+)', t)
    sample = re.search(r'Código de muestra\s+(\S+)', t)
    tech = 'MLPA' if 'MLPA' in topic else ('Panel NGS' if 'panel NGS' in topic else ('Mutación familiar' if 'familiar' in topic else 'Secuenciación'))
    return {
        'id': 'hx-%02d' % num, 'code': 'Prueba %02d' % num, 'group': 'prueba', 'order': 100 + num,
        'title': TITLES.get(num, topic), 'gene': gene.group(1) if gene else '', 'study': tech + ' · ' + study if study else tech,
        'result': res, 'sample': sample.group(1) if sample else '',
    }


def main():
    if len(sys.argv) < 3:
        sys.exit(__doc__)
    src, out = sys.argv[1], sys.argv[2]
    mb = float(sys.argv[sys.argv.index('--mb') + 1]) if '--mb' in sys.argv else 40.0
    casos = os.path.join(out, 'casos')
    os.makedirs(casos, exist_ok=True)
    cases = []

    # 1) Clinical cases: «N.1) LAB - …pdf» and «N.2) MAG|MEG - …pdf».
    for f in sorted(os.listdir(src)):
        m = re.match(r'^(\d)\.1\) LAB', f)
        if not m or m.group(1) not in OLD:
            continue
        n = m.group(1)
        mag = [g for g in os.listdir(src) if re.match(r'^%s\.2\) M[AE]G' % n, g)]
        cid, code, title, study, result, gene = OLD[n]
        d = os.path.join(casos, cid)
        os.makedirs(d, exist_ok=True)
        meta = {'id': cid, 'code': code, 'group': 'clinico', 'order': int(n), 'title': title, 'gene': gene, 'study': study, 'result': result, 'sample': ''}
        meta['lab'] = render(os.path.join(src, f), d, 'lab')
        meta['mag'] = {}
        for g in sorted(mag):  # «N.2) MAG - … - informe completo ES.pdf» (one per variant) or a single «N.2) MAG - ….pdf»
            key = next((k for v, k in VARIANTS.items() if g.endswith(' - %s.pdf' % v)), 'completo-es')
            meta['mag'][key] = render(os.path.join(src, g), d, key)
        cases.append(meta)

    # 2) Test cases (fictitious lab Helixora): «LAB - NN tema.pdf» and «MAG - NN tema - <variante>.pdf».
    base = next((os.path.join(src, x) for x in os.listdir(src) if os.path.isdir(os.path.join(src, x))), None)
    if base:
        labdir = next(os.path.join(base, x) for x in os.listdir(base) if x.startswith('1 LAB'))
        magdir = next(os.path.join(base, x) for x in os.listdir(base) if x.startswith('2 MAG'))
        for f in sorted(os.listdir(labdir)):
            m = re.match(r'^LAB - (\d+) (.+)\.pdf$', f)
            if not m:
                continue
            num, topic = int(m.group(1)), m.group(2)
            meta = new_case_meta(os.path.join(labdir, f), num, topic)
            d = os.path.join(casos, meta['id'])
            os.makedirs(d, exist_ok=True)
            meta['lab'] = render(os.path.join(labdir, f), d, 'lab')
            meta['mag'] = {}
            for v, key in VARIANTS.items():
                p = os.path.join(magdir, 'MAG - %s %s - %s.pdf' % (m.group(1), topic, v))
                if os.path.exists(p):
                    meta['mag'][key] = render(p, d, key)
            cases.append(meta)

    for c in cases:
        with open(os.path.join(casos, c['id'], 'caso.json'), 'w', encoding='utf-8') as fh:
            json.dump(c, fh, ensure_ascii=False, indent=1)
        print('%-12s %-40s LAB %d pág · MAG %s' % (c['id'], c['title'][:40], len(c['lab']), ', '.join('%s %d' % (k, len(v)) for k, v in c['mag'].items())))

    # 3) Zip in parts of at most «mb» MB (a case never splits).
    parts, cur, size = [], [], 0
    for c in sorted(cases, key=lambda c: c['order']):
        d = os.path.join(casos, c['id'])
        s = sum(os.path.getsize(os.path.join(d, x)) for x in os.listdir(d))
        if cur and size + s > mb * 1024 * 1024:
            parts.append(cur)
            cur, size = [], 0
        cur.append(c['id'])
        size += s
    if cur:
        parts.append(cur)
    for i, ids in enumerate(parts, 1):
        z = os.path.join(out, 'casos-antes-despues%s.zip' % ('' if len(parts) == 1 else '-parte-%d' % i))
        with zipfile.ZipFile(z, 'w', zipfile.ZIP_STORED) as zf:
            for cid in ids:
                d = os.path.join(casos, cid)
                for x in sorted(os.listdir(d)):
                    zf.write(os.path.join(d, x), cid + '/' + x)
        print('%s: %d casos, %.1f MB' % (os.path.basename(z), len(ids), os.path.getsize(z) / 1048576))


if __name__ == '__main__':
    main()
