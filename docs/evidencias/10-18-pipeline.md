# Evidencias 10–18 — Pipeline CI/CD y Dependabot (T03)

- Fecha: 2026-12-08
- Autor: Joan Soto (2-754-176), grupo 6GS141
- Alcance: `.github/workflows/devsecops.yml` y `.github/dependabot.yml`.

> **Estado de ejecución:** el agente validó el YAML en local (salida real abajo)
> pero **no ejecutó el pipeline**: requiere `git push`, que está prohibido para el
> agente. Las corridas de Actions (rojo/verde) quedan **PENDIENTE** y las ejecuta
> Joan; en esta nota está el orden exacto de captura.

## Verificación local (real)

```powershell
python -c "import yaml,sys;yaml.safe_load(open('.github/workflows/devsecops.yml',encoding='utf-8'));print('workflow YAML OK')"
python -c "import yaml,sys;yaml.safe_load(open('.github/dependabot.yml',encoding='utf-8'));print('dependabot YAML OK')"
```

Salida real:

```
workflow YAML OK
dependabot YAML OK
```

Todos los `uses:` llevan versión por tag (el SHA de 40 caracteres se fija en T08):

```
actions/checkout@v4              # T08: fijar por SHA
gitleaks/gitleaks-action@v2      # T08: fijar por SHA
aquasecurity/trivy-action@0.28.0 # T08: fijar por SHA (fs, image, SBOM)
actions/upload-artifact@v4       # T08: fijar por SHA
```

## Qué hace el pipeline

- Disparadores: `push` y `pull_request` a `main`.
- Permisos arriba: `contents: read` y `pull-requests: read`.
- Job `controles-de-codigo` (bloquea al siguiente si falla):
  1. **gitleaks** (`gitleaks/gitleaks-action@v2`) sobre código e historial
     (`fetch-depth: 0`).
  2. **Semgrep** `p/owasp-top-ten` (SAST; falla con `--error`).
  3. **Trivy fs** vuln+misconfig, `HIGH,CRITICAL`, `ignore-unfixed: true`,
     `exit-code: "1"`.
  4. **Conftest** — **comentado** con `# reactivar en T04` (aún no existen
     `policy/` ni `k8s/`).
- Job `imagen` (`needs: controles-de-codigo`):
  5. `docker build -t sistema-api:ci ./servicio`.
  6. **Trivy image** vuln `HIGH,CRITICAL`, `ignore-unfixed: true` (ver hallazgo
     abajo; no bloquea todavía).
  7. **Prueba de humo**: `/health` 200, `/api/resumen` 401 sin clave y 200 con
     clave. `API_KEY_CI` se inyecta **solo** en el `env:` de este step.
  8. **SBOM CycloneDX** de la imagen → artifact `sbom` (`sbom.cdx.json`).

```yaml
permissions:
  contents: read
  pull-requests: read
```

## Hallazgo inicial conocido (no se maquilló)

La imagen base `php:8.3-cli-bookworm` pesa ~**745 MB** y Trivy image reportará
CVE **HIGH/CRITICAL con parche disponible**. Se dejó el escaneo tal cual (severidad
HIGH,CRITICAL, sin `.trivyignore`), con `exit-code: "0"` **solo para no bloquear
la prueba de humo y el SBOM en esta fase**; el reporte sale completo en el log del
step. **Corrección prevista en T08** (fijar base por digest y actualizar la
imagen). Documentar este hallazgo en el informe como "estado inicial a corregir",
no como un fallo del pipeline.

## Dependabot

`github-actions` en `/` y `docker` en `/servicio`, ambos semanales. **No** se
declara `composer`: el servicio no tiene `composer.json` ni dependencias de
terceros (solo la imagen base), y quedaría un ecosistema que nunca actualiza nada.

## Orden exacto de captura (atajo de GUI incluido)

> Todo lo de abajo es **PENDIENTE de ejecución real por Joan**. No hay salida
> inventada en esta nota.

| Ev | Qué capturar | Cómo llegar | Esperado |
| --- | --- | --- | --- |
| **10** | **Rojo real** del primer run de `main` (hallazgos del repo: Semgrep o Trivy fs) | Push a `main` → Actions → primer run → expandir `controles-de-codigo` y llegar a la línea del hallazgo | Job rojo con hallazgo real; anotar archivo/línea |
| **11** | **Verde** con ambos jobs aprobados y artifact `sbom` | Corregir/ajustar los hallazgos → push → run más reciente → Summary + Artifacts | `controles-de-codigo` y `imagen` verdes; artifact `sbom` |
| **12** | **Rojo provocado 1**: gitleaks detecta token falso | Rama `prueba-secreto`; `echo "github_token = ghp_$(openssl rand -hex 18)" > prueba.txt`; commit, push, abrir PR; expandir job gitleaks; **cerrar PR sin fusionar** | gitleaks falla; borrar la rama después |
| **13** | GitHub Secrets con `API_KEY_CI` (valor oculto) | Settings → Secrets and variables → Actions | Solo el nombre visible, nunca el valor |
| **14** | Tabla de rotación (4 filas) | Tabla del informe | secreto / dónde vive / quién lo usa / cómo y cada cuánto se rota |
| **15** | `sbom.cdx.json` descargado + conteo | Actions → run verde → Artifacts → `sbom` → `python -c "import json;print(len(json.load(open('sbom.cdx.json'))['components']),'componentes')"` | Número real de componentes |
| **16** | `trivy sbom` re-escaneando el archivo | `docker run --rm -v "$(pwd):/w" aquasec/trivy:0.69.3 sbom /w/sbom.cdx.json` (en Git Bash: prefijar `MSYS_NO_PATHCONV=1`) | Salida de Trivy sobre el SBOM |
| **17** | **Rojo provocado 2**: Conftest rechaza `FROM php:latest` | **Requiere T04** (reactivar Conftest); cambiar el Dockerfile a `php:latest` y correr `docker run --rm -v "$(pwd):/project" openpolicyagent/conftest test servicio/Dockerfile --policy policy/docker` | Falla por tag no fijo; restaurar después |
| **18** | **Verde**: Conftest aprueba tras restaurar | Restaurar el Dockerfile y repetir el mismo comando | Pasa |

> **Tercera falla provocada** (plan §3): un manifiesto de prueba con una
> dependencia vulnerable que Trivy fs debe detectar (rama aparte, PR cerrado sin
> fusionar). Se captura junto al bloque de pipeline, en el mismo orden de las
> otras dos rojas.

## Recordatorios

- Ningún secreto en el YAML: `API_KEY_CI` es un `${{ secrets.* }}` y solo en el
  step de humo.
- No se ejecutó `git commit` ni `git push`.
- El paso de Conftest sigue comentado hasta T04.
