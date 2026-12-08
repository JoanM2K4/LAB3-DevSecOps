# Evidencia 15-16 — Politicas como codigo (Rego / Conftest)

- Fecha: 2026-12-08
- Autor: Joan Soto (2-754-176), grupo 6GS141
- Alcance: `policy/docker/dockerfile.rego`, `policy/k8s/deployment.rego`,
  `.github/workflows/devsecops.yml` (solo paso Conftest).

## Politicas implementadas

**`policy/docker/dockerfile.rego`** (import rego.v1, 6 reglas deny):
1. Imagen base debe declarar etiqueta de version fija (no `FROM python` pelado).
2. Prohibido `:latest`.
3. Debe existir `USER` distinto de root.
4. Regla propia: `USER` debe ser UID numerico >= 1000 (no nombre sin UID ni UID privilegiado).
5. Regla propia 2: debe existir instruccion `HEALTHCHECK`.

**`policy/k8s/deployment.rego`** (import rego.v1, 6 reglas deny):
1. `resources.limits` definidos.
2. `readinessProbe` definido.
3. `securityContext.runAsNonRoot: true` (existe y no es false).
4. `spec.replicas >= 2`.
5. Regla propia: `automountServiceAccountToken: false` en el pod spec.

Cada regla tiene comentario de una linea con el riesgo que evita.

## Ajuste de orden (real)

`k8s/` todavia no existe (se crea en T05). En CI se descomento SOLO el paso de
Conftest para `servicio/Dockerfile`; la parte de `k8s/` queda comentada con:
`# se activa en T05 cuando existan los manifiestos`.

## Correccion (salida real, Dockerfile actual)

Comando:

```powershell
docker run --rm -v "${pwd}:/project" -w /project openpolicyagent/conftest:v0.67.0 test servicio/Dockerfile --policy policy/docker
```

Salida real:

```

6 tests, 6 passed, 0 warnings, 0 failures, 0 exceptions
```

## Violacion (salida real)

Se probo un Dockerfile malo (`FROM php:latest`, sin `USER`, sin `HEALTHCHECK`).

Comando:

```powershell
docker run --rm -v "${pwd}:/project" -v "${tmp}:/project/Dockerfile.bad:ro" -w /project openpolicyagent/conftest:v0.67.0 test Dockerfile.bad --policy policy/docker
```

Salida real:

```
FAIL - Dockerfile.bad - main - El Dockerfile debe declarar una instruccion HEALTHCHECK
FAIL - Dockerfile.bad - main - El Dockerfile debe declarar una instruccion USER distinta de root
FAIL - Dockerfile.bad - main - La imagen base 'php:latest' no debe usar la etiqueta mutable :latest

6 tests, 3 passed, 0 warnings, 3 failures, 0 exceptions
EXIT=1
```

Se obtienen 3 mensajes de error distintos (HEALTHCHECK ausente, USER ausente,
`:latest` prohibido).

## Nota

- La politica k8s se valido sintacticamente/logicamete con un manifiesto de
  prueba conforme (6 passed, 0 failures) via conftest; la validacion contra
  `k8s/` real queda para T05 cuando existan los manifiestos.
- No se hizo `git commit` ni `git push`.
