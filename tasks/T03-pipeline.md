# T03 — Pipeline CI/CD y Dependabot

Lee `docs/plan.md` §3 y §4. Va después de T02.

## Frontera de archivos

```
.github/workflows/devsecops.yml
.github/dependabot.yml
```

## Qué construir

### `devsecops.yml`

- Disparadores: `push` a `main` y `pull_request` a `main`.
- `permissions: contents: read` y `pull-requests: read` arriba.
- Job `controles-de-codigo`: gitleaks-action, Semgrep `p/owasp-top-ten`,
  Trivy `fs` (vuln,misconfig; HIGH,CRITICAL; `ignore-unfixed: true`;
  `exit-code: "1"`), Conftest sobre `servicio/Dockerfile` y `k8s/`.
- Job `imagen` con `needs: controles-de-codigo`: build, Trivy `image`, prueba de
  humo (espera 401 y luego 200) y SBOM CycloneDX subido como artifact `sbom`.
- `API_KEY_CI` solo en el paso de humo (`env:` del step, no del job).
- Deja un comentario `# T08: fijar por SHA` en cada `uses:` — se endurece
  después a propósito, para tener el antes y el después.

Importante: mientras `k8s/` o `policy/k8s/` no existan, el paso de Conftest va
comentado con una nota `# reactivar en T04`.

### `dependabot.yml`

`github-actions` en `/` y `docker` en `/servicio`, ambos semanales. **No** declarar
`composer`: no hay `composer.json` en el repo y quedaría un ecosistema que nunca
actualiza nada (se explica en el informe: el servicio no tiene dependencias de
terceros, solo la imagen base).

## Criterios de aceptación

- El YAML parsea: `python -c "import yaml,sys;yaml.safe_load(open('.github/workflows/devsecops.yml'))"`
- Todos los `uses:` tienen versión (aunque sea por tag en esta fase).
- Los nombres de paso son legibles en la UI de Actions.

## Prohibido

- Inventar el número de ejecución o la captura.
- Poner secretos en el YAML.

## Al terminar

`docs/evidencias/10-18-pipeline.md` con una lista de **lo que Joan debe capturar**
(ejecución verde, las 3 rojas, corrección de cada una) en el orden exacto.
