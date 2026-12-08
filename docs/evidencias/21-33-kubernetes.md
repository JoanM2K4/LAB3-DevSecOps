# Evidencias 21-33 — Kubernetes / kind

- Fecha: 2026-12-08
- Autor: Joan Soto (2-754-176), grupo 6GS141
- Alcance: `kind-config.yaml`, `k8s/deployment.yaml`, `k8s/service.yaml`,
  `scripts/cluster.sh`, `.github/workflows/devsecops.yml` (paso Conftest k8s).

## Construido

- `kind-config.yaml`: cluster `devsecops`, 1 control-plane, NodePort 30080 -> host 8080/TCP.
- `k8s/deployment.yaml`: `replicas: 2`, `app: sistema-api`, imagen `sistema-api:1.0`
  con `imagePullPolicy: IfNotPresent`, `API_KEY` desde `secretKeyRef` (`api-secreto`/`API_KEY`),
  readiness+liveness a `/health:8000`, requests/limits, `securityContext` de contenedor
  (`runAsNonRoot`, `allowPrivilegeEscalation: false`, `readOnlyRootFilesystem: true`,
  `capabilities.drop: [ALL]`) y de pod (`runAsUser/runAsGroup/fsGroup: 10001`,
  `seccompProfile: RuntimeDefault`), `automountServiceAccountToken: false`,
  `emptyDir` en `/tmp`, rolling update `maxUnavailable: 0` / `maxSurge: 1`.
- `k8s/service.yaml`: `NodePort`, `port: 80`, `targetPort: 8000`, `nodePort: 30080`.
- `scripts/cluster.sh`: comandos del Paso 9 en orden, comentados (no ejecutados).
- CI: en `devsecops.yml` se descomento el paso Conftest de k8s.

## Correccion: politica k8s (salida real)

Bug encontrado: las reglas Rego evaluaban tambien el documento `Service`, y
`not input.spec.template.spec.automountServiceAccountToken == false` era verdadero
para un Service (ruta inexistente). Se acoto cada regla con `input.kind == "Deployment"`.

Antes (fallo real):

```
FAIL - k8s/service.yaml - main - El pod spec debe fijar automountServiceAccountToken: false
12 tests, 11 passed, 0 warnings, 1 failure, 0 exceptions
```

Despues (salida real):

```powershell
docker run --rm -v "${pwd}:/project" -w /project openpolicyagent/conftest:latest test k8s --policy policy/k8s
```

```

12 tests, 12 passed, 0 warnings, 0 failures, 0 exceptions
```

## Validacion de manifiestos (salida real)

`kubectl apply --dry-run=client -f k8s/` PENDIENTE: exige un cluster vivo (descarga
OpenAPI); no hay cluster aun. Se valido el esquema offline con kubeconform:

```powershell
docker run --rm -v "${pwd}:/project" -w /project ghcr.io/yannh/kubeconform:latest -strict -summary k8s/
```

Salida real:

```
Summary: 2 resources found in 2 files - Valid: 2, Invalid: 0, Errors: 0, Skipped: 0
```

Parseo Python (salida real): `deployment docs 1 kind Deployment replicas 2`,
`service docs 1 kind Service nodePort 30080`, `kind config devsecops {containerPort:30080, hostPort:8080, protocol:TCP}`.

## Violacion k8s (salida real)

Deployment malo (`replicas: 1`, `automountServiceAccountToken: true`, sin probes/limits/securityContext):

```
FAIL - deploy-bad.yaml - main - El Deployment debe tener al menos 2 replicas (tiene 1)
FAIL - deploy-bad.yaml - main - El contenedor 'api' debe definir readinessProbe
FAIL - deploy-bad.yaml - main - El contenedor 'api' debe definir resources.limits
FAIL - deploy-bad.yaml - main - El contenedor 'api' debe definir securityContext.runAsNonRoot
FAIL - deploy-bad.yaml - main - El pod spec debe fijar automountServiceAccountToken: false
6 tests, 1 passed, 0 warnings, 5 failures, 0 exceptions
```

## Capturas que debe tomar Joan (cada una: comando previo -> salida esperada)

### Evidencia 21 — Prerrequisitos y cluster creado
- Comando: `docker --version; kubectl version --client; kind version`
  -> versiones mostradas.
- Comando: `kind create cluster --config kind-config.yaml`
  -> `Set kubectl context to "kind-devsecops"` / `Cluster creation is complete`.
- Comando: `kubectl get nodes -o wide`
  -> 1 fila `devsecops-control-plane` en estado `Ready`.
- Comando: `docker ps --filter name=devsecops`
  -> contenedor del nodo con `127.0.0.1:8080->30080/tcp`.

### Evidencia 22 — Imagen cargada, deploy aplicado y smoke por NodePort
- Comando: `kind load docker-image sistema-api:1.0 --name devsecops`
  -> `Image: "sistema-api:1.0" with ID ... not yet present on node ...` / `Loading image`.
- Comando: `kubectl apply -f k8s/; kubectl rollout status deployment/sistema-api`
  -> `deployment.apps/sistema-api created`, `service/sistema-api created`, `deployment "sistema-api" successfully rolled out`.
- Comando: `kubectl get pods -l app=sistema-api`
  -> 2 pods en `Running` (2/2 listos).
- Comando: `curl -i http://localhost:8080/health`
  -> `HTTP/1.1 200 OK` con JSON del health.
- Comando: `curl -i http://localhost:8080/api/resumen`
  -> `HTTP/1.1 401 Unauthorized` (sin clave).
- Comando: `curl -i -H "X-API-Key: <clave del secreto>" http://localhost:8080/api/resumen`
  -> `HTTP/1.1 200 OK` con `total_productos:12`.

### Evidencia 23 — Resiliencia: Kubernetes recrea un pod
- Comando: `kubectl delete pod -l app=sistema-api --wait=false; kubectl get pods -w`
  -> el pod borrado pasa a `Terminating` y aparece uno nuevo `Running`.

### Evidencia 24 — Despliegue fallido y rollback
- Comando: `kubectl set image deployment/sistema-api api=sistema-api:noexiste; kubectl get pods`
  -> pods en `ImagePullBackOff`/`ErrImagePull`.
- Comando: `kubectl rollout undo deployment/sistema-api; kubectl rollout status deployment/sistema-api`
  -> `deployment "sistema-api" successfully rolled out` (vuelve a `:1.0`).

### Evidencias 25-26 — Escalado y balanceo
- Comando: `kubectl scale deployment/sistema-api --replicas=5; kubectl get pods -l app=sistema-api`
  -> 5 pods `Running`.
- Comando: `for i in $(seq 1 30); do curl -s http://localhost:8080/health >/dev/null && echo ok; done`
  -> 30 `ok` (reparto entre pods).
- Comando: `kubectl scale deployment/sistema-api --replicas=2`
  -> vuelve a 2 pods.

### Evidencias 27-33 — Seguridad del pod y hardening observado
- Comando: `kubectl get pod -l app=sistema-api -o jsonpath='{.items[0].spec.securityContext}'`
  -> `runAsUser:10001, runAsGroup:10001, fsGroup:10001, seccompProfile RuntimeDefault`.
- Comando: `kubectl get pod -l app=sistema-api -o jsonpath='{.items[0].spec.automountServiceAccountToken}'`
  -> `false`.
- Comando: `kubectl exec deploy/sistema-api -- id`
  -> `uid=10001 gid=10001` (no root).
- Comando: `kubectl exec deploy/sistema-api -- touch /raiz 2>&1 || true`
  -> error de solo lectura (`Read-only file system`).
- Comando: `kubectl auth can-i --list --as=system:serviceaccount:default:default` (opcional)
  -> listado sin permisos de escritura relevantes.
- CI: captura del run de GitHub Actions con `Conftest (policy/k8s sobre los manifiestos)` en verde.

## Nota
- No se ejecuto `kind create cluster` ni `kubectl apply` contra un cluster (lo hace Joan).
- No se hizo `git commit` ni `git push`.
