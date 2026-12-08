# Plan de evidencias — LAB-TE2-03

Orden, contenido y forma de las 33 capturas del laboratorio. Sirve para tomar
cada evidencia **en el momento en que se produce**: varias no se pueden repetir
después.

Estudiante: Joan Soto (2-754-176) · grupo 6GS141 · trabajo individual.

---

## 1. Lo que caduca (no se puede recuperar después)

| Evidencia | Por qué es irrecuperable |
| --- | --- |
| gitleaks **antes** del primer commit | Una vez limpio el código, el hallazgo no vuelve a existir |
| Primera corrida **roja** del pipeline | Un pipeline que nunca falló no se puede fotografiar fallando |
| `docker compose up` con la config **sin** corregir | Después de arreglarlo ya no reproduce |
| Pods **antes** de aplicar la corrección de política | Igual, el estado anterior se pierde |

Todo lo demás se puede repetir. Estas cuatro, no. Tomarlas en el momento.

---

## 2. Reglas de captura

1. **Comando y resultado en la misma toma.** Comando en una captura y salida en
   otra no prueba nada. Ventana maximizada, fuente legible, sin recortar la
   salida.
2. **Ningún valor de secreto visible.** gitleaks con `--redact`; en los curl que
   llevan `X-API-Key`, tapar el valor; en GitHub Secrets el valor no se muestra
   nunca, solo el nombre.
3. **Numeración 01–33** en el nombre del archivo y en el pie de la imagen
   (`Evidencia 14. ...`), guardadas en `docs/evidencias/` en ese orden. Así el
   informe se arma solo y las referencias cruzadas no se tuercen.
4. **Terminal con el prompt y la ruta visibles**, para que se vea en qué
   carpeta se ejecutó.
5. **Trampa de Git Bash en Windows:** los `-v "$(pwd):/repo"` de los comandos
   del enunciado se reescriben a `C:/Program Files/Git/repo` y el contenedor
   falla con `stat ...: no such file or directory`. Anteponer
   `MSYS_NO_PATHCONV=1` a cualquier `docker run` con `-v`. Documentarlo en el
   informe: es una diferencia real entre Linux (como está escrito el enunciado)
   y Windows.

---

## 3. Fase 1 — Pasos 1 a 8 (DevSecOps)

| Ev | Paso | Qué se ve en la toma | Cómo llegar |
| --- | --- | --- | --- |
| 01 | 1 | Árbol de `sistema/` y la tabla de inventario | `ls -R sistema \| head -40` y la tabla del informe al lado |
| 02 | 1 | Repo en GitHub con `sistema/ servicio/ k8s/ policy/ .github/` | Crear repo → push → pestaña Code |
| 03 | 1 | gitleaks: **cero hallazgos** en `sistema/` | `MSYS_NO_PATHCONV=1 docker run --rm -v "$(pwd)/sistema:/repo" zricethezav/gitleaks:latest detect --source /repo --no-git --redact` |
| 04 | 2 | `/health` 200, `/api/resumen` 401 y 200 con clave | `API_KEY=claveprueba php -S 127.0.0.1:8000 -t . app/main.php` + los tres curl |
| 05 | 3 | `docker compose ps` healthy + los tres curl | `cp .env.example .env`, clave con `openssl rand -hex 24`, `docker compose up --build -d`, `docker compose ps`, `docker compose logs api` |
| 06 | 3 | `docker inspect`: UID 10001, read-only, cap_drop | `docker inspect sistema-api \| grep -A3 -i "User\|ReadonlyRootfs\|CapDrop"` |
| 07 | 3 | `podman info` con **rootless: true** | `podman info \| grep -i rootless` |
| 08 | 3 | Imagen con Podman + contenedor en 8001 | `podman build -t sistema-api:podman-1.0 servicio`; `podman run -d --name api-podman -p 8001:8000 -e API_KEY=clavefalsa sistema-api:podman-1.0`; `podman ps` |
| 09 | 3 | `podman logs` + `podman inspect` | `podman logs api-podman`; `podman inspect api-podman \| head -40` |
| 10 | 4 | **Rojo**: primer run de `main` con hallazgos reales del repo | Actions → el primer run; expandir el job y llegar a la línea del hallazgo (Semgrep o Trivy) |
| 11 | 4 | **Verde**: los dos jobs aprobados y el artefacto sbom | Actions → run más reciente → Summary, con el artifact `sbom` |
| 12 | 5 | **Rojo provocado**: gitleaks detecta el token falso | Rama `prueba-secreto`; `echo "github_token = ghp_$(openssl rand -hex 18)" > prueba.txt`; commit, push, PR; expandir el job de gitleaks; **cerrar el PR sin fusionar** |
| 13 | 5 | GitHub Secrets con `API_KEY_CI` (valor oculto) | Settings → Secrets and variables → Actions |
| 14 | 5 | Tabla de rotación (4 filas) | La tabla del informe |
| 15 | 6 | `sbom.cdx.json` descargado + conteo de componentes | Actions → run verde → Artifacts → sbom → `python -c "import json;print(len(json.load(open('sbom.cdx.json'))['components']))"` |
| 16 | 6 | `trivy sbom` re-escaneando el archivo | `docker run --rm -v "$(pwd):/w" aquasec/trivy:0.69.3 sbom /w/sbom.cdx.json` |
| 17 | 7 | **Rojo**: conftest rechaza `FROM php:latest` | Cambiar el Dockerfile y correr `docker run --rm -v "$(pwd):/project" openpolicyagent/conftest test servicio/Dockerfile --policy policy/docker` |
| 18 | 7 | **Verde**: conftest aprueba tras restaurar | Restaurar y repetir el mismo comando |
| 19 | 7 | **Rojo**: regla propia violada (`automountServiceAccountToken`) | Quitarla a propósito del manifiesto y correr conftest sobre `k8s/` |
| 20 | 8 | Workflow con `uses: …@<SHA> # v4.x.y` y FROM con `@sha256:` | `git ls-remote --tags https://github.com/actions/checkout 'v4*'` y el archivo abierto |

---

## 3.1 Evidencias de GUI — sufijo «pt2»

Cuando el mismo hecho se ve por terminal y por interfaz gráfica, la captura de la
GUI va como **la misma numeración con sufijo `pt2`**, inmediatamente después de su
original en el informe. No son evidencias nuevas: son la segunda vista del mismo
punto.

Con Podman Desktop 1.31.0 se ven **los dos motores en una sola app**; el botón de
proveedor abajo a la izquierda alterna entre `Podman` y `Docker`.

| Ev | pt2 | Proveedor | Qué debe verse |
| --- | --- | --- | --- |
| 05 | 05-pt2 | Docker | **Images**: `sistema-api:1.0`, 745 MB — y **Containers**: `servicio-api-1` Up (healthy), 8000 |
| 06 | 06-pt2 | Docker | Pestaña **Inspect** del contenedor: `ReadonlyRootfs`, `CapDrop`, `no-new-privileges`. Opcional: el CLI ya lo prueba |
| 07 | 07-pt2 | Podman | **Dashboard**: motor Podman RUNNING con `podman-machine-default`. El dato `rootless=true` **solo** lo prueba el CLI; la GUI no lo muestra |
| 08 | 08-pt2 | Podman | **Images**: `localhost/sistema-api:podman-1.0`, 543 MB |
| 09 | 09-pt2 | Podman | **Containers**: `api-podman` Up, puerto 8001 |

Nota para el informe: la GUI no muestra `rootless` ni las capacidades del
contenedor; esas dos filas de la tabla comparativa siguen apoyadas en el CLI.

---

## 4. Fase 2 — Pasos 9 a 12 (cloud-native)

| Ev | Paso | Qué se ve | Cómo llegar |
| --- | --- | --- | --- |
| 21 | 9 | `kubectl create secret` (solo el nombre) | `kubectl create secret generic api-secreto --from-literal=API_KEY=$(openssl rand -hex 24)` |
| 22 | 9 | Deployment `2/2`, pods Running, Service NodePort | `kubectl apply -f k8s/`; `kubectl rollout status deployment/sistema-api`; `kubectl get pods -o wide`; `kubectl get svc` |
| 23 | 9 | `/health` y `/api/resumen` con clave en `localhost:8080` | Clave desde el Secret con `kubectl get secret … -o jsonpath … \| base64 -d` y los dos curl |
| 24 | 10 | Pod borrado y reemplazado, visto en `kubectl get pods -w` | **Dos terminales**. T1: el `while true; do curl …` continuo. T2: `kubectl delete pod <uno>`, luego `kubectl get pods -w` |
| 25 | 10 | Imagen inexistente: `ErrImageNeverPull` y timeout | T2: `kubectl set image deployment/sistema-api api=sistema-api:no-existe`; `kubectl rollout status --timeout=30s` |
| 26 | 10 | Rollback y dos pods Running | T2: `kubectl rollout undo deployment/sistema-api` |
| 27 | 10 | Conteo de códigos de la T1 | `Ctrl+C` al final de la T1 y contar con `sort \| uniq -c` |
| 28 | 11 | Escalado a 5 y reparto de 30 peticiones | `kubectl scale deployment/sistema-api --replicas=5`; el `for i in $(seq 1 30)` contra `/api/resumen`; `sort \| uniq -c` |
| 29 | 11 | Regreso a 2 réplicas | `kubectl scale … --replicas=2`; `kubectl get pods` |
| 30 | 12 | Logs con los 401 provocados en todas las réplicas | `for i in 1 2 3 4 5; do curl -s -o /dev/null localhost:8080/api/resumen; done`; `kubectl logs -l app=sistema-api --tail=20 --prefix \| grep -i "no autorizado"` |
| 31 | 12 | `peticiones_total` por ruta y código | `curl localhost:8080/metrics \| grep peticiones_total` |
| 32 | 12 | Diagrama de trazas (OpenTelemetry, solo diseño) | No es captura: es el dibujo de draw.io de T07 |
| 33 | 12 | Dos o tres alertas con umbral | Tabla del informe |

**Paso 13** no lleva captura: los diagramas antes/después son el entregable.

---

## 5. Checklist de avance

- [x] Ev 01, 03 (Paso 1) — capturadas 2026-12-07
- [ ] Ev 02 (repo en GitHub) — falta crear el repo y el primer push
- [x] Ev 04 (servicio local + pestaña "servidor") — capturada 2026-12-07
- [x] Ev 05–08 (Docker y Podman) — capturadas 2026-12-07
- [ ] Ev 09 (contenedor Podman en 8001) — pantalla preparada, falta confirmar
- [ ] Ev 05–09 pt2 (GUI de Podman Desktop, ver §3.1)
- [ ] Ev 10–12 (pipeline: rojo provocado y verde)
- [ ] Ev 13–16 (secretos y SBOM)
- [ ] Ev 17–19 (políticas Rego)
- [ ] Ev 20 (SHA y digest)
- [ ] Ev 21–23 (Kubernetes)
- [ ] Ev 24–27 (resiliencia)
- [ ] Ev 28–29 (escalado)
- [ ] Ev 30–31 (observabilidad)
- [ ] Ev 32–33 (trazas y alertas, en el informe)

---

## Fuente

- Enunciado: `LAB-TE2-03_DevSecOps_CloudNative_Podman_Integrado.pdf` (Pasos 1–13,
  criterios de evaluación, 100 pts).
- Referencia de forma y numeración: `LAB3-TE2-ErickTenorio.pdf` (33 evidencias).
