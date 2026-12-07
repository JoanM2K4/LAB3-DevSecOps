# T05 — Manifiestos de Kubernetes y config del clúster

Lee `docs/plan.md` §6. Va después de T04.

## Frontera de archivos

```
kind-config.yaml
k8s/deployment.yaml
k8s/service.yaml
scripts/cluster.sh        (opcional: los comandos en orden, para Joan)
```

## Qué construir

### `kind-config.yaml`

Clúster `devsecops`, un nodo control-plane, `extraPortMappings`
30080 → 8080 TCP.

### `k8s/deployment.yaml`

- `replicas: 2`, `selector.matchLabels.app: sistema-api`.
- Imagen `sistema-api:1.0`, `imagePullPolicy: IfNotPresent`.
- `env` con `API_KEY` desde `secretKeyRef: {name: api-secreto, key: API_KEY}`.
- `readinessProbe` y `livenessProbe` contra `/health` en 8000.
- `resources.requests` y `limits`.
- `securityContext` del contenedor: `runAsNonRoot: true`,
  `allowPrivilegeEscalation: false`, `readOnlyRootFilesystem: true`,
  `capabilities.drop: [ALL]`.
- `securityContext` del **pod**: `runAsUser: 10001`, `runAsGroup: 10001`,
  `fsGroup: 10001`, `seccompProfile.type: RuntimeDefault`.
- `automountServiceAccountToken: false`.
- `emptyDir` montado en `/tmp` (necesario para `readOnlyRootFilesystem`).
- `strategy` rolling update con `maxUnavailable: 0`, `maxSurge: 1`.

### `k8s/service.yaml`

`type: NodePort`, selector `app: sistema-api`, `port: 80`, `targetPort: 8000`,
`nodePort: 30080`.

### `scripts/cluster.sh`

Los comandos del Paso 9 en orden, comentados, sin ejecutarlos: crear clúster,
cargar imagen (ruta Docker y ruta Podman con `podman save`), crear secreto,
conftest, apply, rollout status, curl.

## Criterios de aceptación

- `docker run --rm -v "$(pwd):/project" openpolicyagent/conftest test k8s --policy policy/k8s` → 0 fallos.
- `kubectl apply --dry-run=client -f k8s/` → válido.
- `python -c "import yaml;list(yaml.safe_load_all(open('k8s/deployment.yaml')))"` → sin error.

## Prohibido

- Pedir CPU/memoria absurdos.
- `runAsUser: 0` o quitar `readOnlyRootFilesystem` para "que funcione".
- Ejecutar `kind create cluster` (eso lo hace Joan; no hay kind instalado aún).

## Al terminar

`docs/evidencias/21-33-kubernetes.md` con la lista de capturas que Joan debe
tomar, cada una con el comando previo y la salida esperada.
