# T04 — Políticas como código (Rego / Conftest)

Lee `docs/plan.md` §5. Va después de T03 (y reactiva el paso comentado).

## Frontera de archivos

```
policy/docker/dockerfile.rego
policy/k8s/deployment.rego
.github/workflows/devsecops.yml   (solo descomentar el paso de Conftest)
```

## Qué construir

### `policy/docker/dockerfile.rego`

Con `import rego.v1` y reglas `deny contains msg if`:

1. La imagen base debe declarar etiqueta de versión (nada de `FROM python` pelado).
2. Prohibido `:latest`.
3. Debe existir `USER` distinto de `root`.
4. **Regla propia:** el `USER` debe ser numérico o estar por encima de 1000
   (un `USER app` sin UID explícito falla la política).
5. **Regla propia 2:** debe existir una instrucción `HEALTHCHECK`.

### `policy/k8s/deployment.rego`

1. `resources.limits` definidos.
2. `readinessProbe` definido.
3. `securityContext.runAsNonRoot: true`.
4. `spec.replicas >= 2`.
5. **Regla propia:** `automountServiceAccountToken: false` en el pod spec.

Cada regla con un comentario de una línea explicando qué riesgo evita.

## Criterios de aceptación

```bash
docker run --rm -v "$(pwd):/project" openpolicyagent/conftest \
  test servicio/Dockerfile --policy policy/docker
docker run --rm -v "$(pwd):/project" openpolicyagent/conftest \
  test k8s --policy policy/k8s
```

- Con los archivos correctos: 0 fallos.
- Cambiando `FROM php:8.4-cli-bookworm` por `FROM php:latest` y borrando el
  `USER`: al menos 3 mensajes de error distintos.

## Prohibido

- Copiar las reglas del enunciado sin entenderlas: cada `deny` lleva su
  comentario de riesgo.
- Dejar el paso de Conftest comentado al terminar.

## Al terminar

`docs/evidencias/15-16-politicas.md` con la salida real de la violación y de la
corrección.
