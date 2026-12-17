# Índice · MAGEN System

Plugins de WordPress que separan al cliente (MAGEN Portal) del analizador NGS (MAGEN Hub), más el hub administrativo (MAGEN Admin) y el correo propio (MAGEN Mail). Actualizado el 17-dic-2026 (describe `main`).

| Plugin | Carpeta | Versión en `main` |
|---|---|---|
| MAGEN Portal (sitio de clientes) | [`magen-portal/`](magen-portal/) | 1.6.0 |
| MAGEN Hub (sitio del analizador) | [`magen-hub/`](magen-hub/) | 1.5.0 |
| MAGEN Admin (hub administrativo) | [`magen-admin/`](magen-admin/) | 1.0.2 |
| MAGEN Mail (correo con DKIM) | [`magen-mail/`](magen-mail/) | 1.0.0 (repo propio: [`magenmail`](https://github.com/muonunziata/magenmail)) |

## Otras carpetas y archivos

| Ruta | Qué hay |
|---|---|
| [`docs/INSTALAR.md`](docs/INSTALAR.md) | Instalación de los dos sitios y la conexión firmada entre ellos. |
| [`herramientas/`](herramientas/) | `empaquetar.sh` (zips de los plugins) e `i18n_portal.py` (traducciones del portal). |
| [`README.md`](README.md) | Flujo completo cliente → portal → hub → analizador, seguridad y privacidad. |
| [`CHANGELOG.md`](CHANGELOG.md) | Cambios por versión. |
| [`BITACORA.md`](BITACORA.md) | Qué se hizo, por qué y cómo se probó. |

## Lo que espera fuera de `main`

Ramas con trabajo que todavía no ha entrado en `main` (de la más nueva a la más antigua):

| Rama | Commits por delante | Último cambio |
|---|---|---|
| `claude/project-thread-n1wzgt` | 26 | 15-dic · Hub 1.8.3: «Plan completo» de las demos con el perfil del paciente |
| `claude/project-thread-n06zwk` | 20 | 15-dic · Casos clínicos con varias versiones del MAG |
| `claude/project-thread-6q8vmp` | 18 | 14-dic · Carpeta `instalar/` con Portal 1.7.1, Admin 1.0.3, Mail 1.0.1, Fit 1.4.1, Hub 1.6.1 |
| `claude/project-thread-72o6m6` | 1 | 14-dic · Hub 1.6.0: página «Analizadores» |
| `claude/project-thread-1jud3o` | 14 | 13-dic · Voz humana en audios y vídeos demo |

Las versiones más nuevas de los plugins están en esas ramas: conviene decidir cuál se une a `main`.

---
Índice general de todos los repositorios: [`muonunziata/wakoo` → `INDICE.md`](https://github.com/muonunziata/wakoo/blob/main/INDICE.md) (sección «Otros repositorios de GitHub»). Respaldo completo de este repositorio en Google Drive: carpeta «Respaldo GitHub» (17-dic-2026).
