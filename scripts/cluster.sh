#!/usr/bin/env bash
# Guion de comandos del Paso 9 (Kubernetes / kind). Para Joan. NO lo ejecutes
# entero a ciegas: corre cada bloque y captura la evidencia indicada.
# Requiere: Docker Desktop encendido, kind y kubectl instalados.

set -euo pipefail

# 0) Prerrequisitos (Evidencia 21: herramientas + versiones)
docker --version
kubectl version --client
kind version

# 1) Crear el cluster kind (NodePort 30080 -> host 8080, ver kind-config.yaml)
kind create cluster --config kind-config.yaml
kubectl cluster-info --context kind-devsecops
kubectl get nodes -o wide

# 2) Cargar la imagen local al cluster (la imagen NO se baja de un registro)
#    Ruta Docker:
kind load docker-image sistema-api:1.0 --name devsecops
#    Ruta Podman (alternativa, si la imagen se construyo con Podman):
# podman save -o sistema-api.tar localhost/sistema-api:1.0
# kind load image-archive sistema-api.tar --name devsecops

# 3) Crear el secreto (NO commitear; valor solo en memoria/cluster)
kubectl create namespace default --dry-run=client -o yaml | kubectl apply -f -
kubectl create secret generic api-secreto \
  --from-literal=API_KEY="$(openssl rand -hex 16)" \
  --dry-run=client -o yaml | kubectl apply -f -

# 4) Validar politicas Rego sobre los manifiestos (Evidencia 15/20)
#    En Git Bash anteponer MSYS_NO_PATHCONV=1 para que no reescriba /project.
MSYS_NO_PATHCONV=1 docker run --rm -v "$(pwd):/project" -w /project \
  openpolicyagent/conftest:latest test k8s --policy policy/k8s

# 5) Aplicar manifiestos y esperar el rollout (Evidencia 22)
kubectl apply -f k8s/
kubectl rollout status deployment/sistema-api --timeout=120s
kubectl get pods -l app=sistema-api -o wide
kubectl get svc sistema-api

# 6) Smoke test por NodePort (Evidencia 22)
curl -i http://localhost:8080/health
curl -i http://localhost:8080/api/resumen
curl -i -H "X-API-Key: $(kubectl get secret api-secreto -o jsonpath='{.data.API_KEY}' | base64 -d)" \
  http://localhost:8080/api/resumen

# 7) Pruebas de resiliencia/escala (Evidencias 23-26) — ver docs/evidencias/21-33-kubernetes.md
#    - borrar un pod y ver recreacion
#    - cambiar imagen a una inexistente, ver fallo, hacer rollout undo
#    - escalar a 5, repartir 30 peticiones, volver a 2

# 8) Limpieza
# kind delete cluster --name devsecops
