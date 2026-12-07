# T08 — Endurecimiento de la cadena de suministro (SHA y digest)

Lee `docs/plan.md` §4 (parte de suministro) y §8. Va después de que el pipeline
esté verde, junto con el análisis del caso Trivy 2026.

## Frontera de archivos

```
.github/workflows/devsecops.yml
servicio/Dockerfile
docs/evidencias/19-20-suministro.md
```

## Qué hacer

1. Para cada `uses:` del workflow, obtener el SHA de 40 caracteres de la versión
   fijada y reescribir la línea:
   `uses: actions/checkout@<sha40> # v4.x.y`
   Verificar el SHA contra el repo oficial:
   `git ls-remote --tags https://github.com/actions/checkout 'v4*'`
   (en etiquetas anotadas, el commit es la línea que termina en `^{}`).
2. Fijar la imagen base del Dockerfile por digest:
   `docker pull php:8.4-cli-bookworm`
   `docker inspect --format '{{index .RepoDigests 0}}' php:8.4-cli-bookworm`
   → `FROM php:8.4-cli-bookworm@sha256:...`
3. Confirmar que el flujo sigue abriendo con `permissions: contents: read` y que
   `API_KEY_CI` solo se pasa al paso de humo.
4. Añadir a `docs/evidencias/19-20-suministro.md` el conteo real del SBOM:
   `python -c "import json;d=json.load(open('sbom.cdx.json'));print(len(d['components']),'componentes')"`
   y la distinción entre directas (`fastapi`, `uvicorn`, `prometheus-client`
   equivalentes en PHP: ninguna de Composer) y transitivas.

## Criterios de aceptación

- Cero `uses:` con tag en el workflow final.
- La imagen base del Dockerfile lleva `@sha256:`.
- El pipeline sigue verde después del cambio (si no, se revierte y se documenta
  el porqué).

## Al terminar

Responde en la nota de evidencia las dos preguntas del Paso 8: qué ventaja tiene
re-evaluar un SBOM guardado meses después, y qué se hace de inmediato si el
pipeline ejecutó una acción comprometida con acceso a `API_KEY_CI`.
