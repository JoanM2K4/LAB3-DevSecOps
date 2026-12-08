# Cómo lanzar esto en Orca

Esta carpeta es el proyecto. `AGENTS.md` y `docs/plan.md` los lee el worker solo
si están en el repo, así que primero conviértela en repo:

```bash
cd "C:/Users/jjsot/Documents/LAB3-DevSecOps"
git init -b main
git add -A
git -c commit.gpgsign=false commit -m "chore: plan y especificaciones del LAB-TE2-03"
```

Orca necesita al menos un commit: los worktrees no tienen de dónde ramificar si
el repo está vacío.

## Entorno: instalado y verificado

| Herramienta | Estado |
| --- | --- |
| Docker 29.1.3 | instalado, **se enciende con `Start-Process "C:/Program Files/Docker/Docker/Docker Desktop.exe"`** |
| kubectl 1.34.1 | listo |
| git 2.52 / gh 2.85 (auth JoanM2K4, scopes repo+workflow) | listo |
| PHP 8.3.33 (Laragon) | `C:/laragon/bin/php/php-8.3.33-nts-Win32-vs16-x64/php.exe` (no está en PATH) |
| kind 0.33.0 | instalado (scoop) |
| podman 6.2.1 | instalado (scoop) + `podman machine init/start` hechos |
| WSL | 2.6.3.0 (requisito del doc de Podman: ≥2.5.1) |

`podman info` verificado: **rootless=true**, guest linux/amd64, overlay, socket
`ssh://user@127.0.0.1:50434/run/user/1000/podman/podman.sock`. `hello-world` corrió.
Capturar ese `podman info` como Evidencia 06/07.

En rootless los puertos deben ser > 1023 (8000 y 8001 están bien: por eso Erick usó
8001 y no 80). Los puertos se amarran a 127.0.0.1.

kind usa **Docker** como motor: necesita Docker Desktop arriba. Podman es un motor
independiente en su propia VM WSL; no comparten daemon ni imágenes (se pasan con
`podman save` + `kind load image-archive`).

## Problemas conocidos del entorno

**Podman pierde la conexión (2026-12-07).** Síntoma: `podman machine list` dice
*Currently running* pero `podman info` falla con `dead network` y `podman machine
start` responde `Error: connection "podman-machine-default" not found`. Causa: el
archivo de conexiones quedó vacío (`podman system connection list` no muestra
filas). Arreglo, sin borrar la máquina:

```bash
podman system connection add podman-machine-default \
  ssh://user@127.0.0.1:50434/run/user/1000/podman/podman.sock \
  --identity "C:/Users/jjsot/.local/share/containers/podman/machine/machine" --default
podman machine start
```

Verificar con `podman info --format 'rootless={{.Host.Security.Rootless}}'` →
`rootless=true`, y `podman run --rm docker.io/library/hello-world`.

## Un solo worker, secuencial

El laboratorio está acoplado por archivos (el Dockerfile, el Compose y las
políticas se referencian entre sí) y la mitad de las evidencias son capturas
tuyas. Paralelizar aquí cuesta más en conflictos de lo que ahorra. Un worker que
va tarea por tarea, tú revisando y commiteando entre cada una:

```bash
ORCA="C:/Users/jjsot/AppData/Local/Programs/orca/resources/bin/orca.exe"

# 1. primer worker sobre el repo que ya tienes
"$ORCA" orchestration worker-start --environment local --agent opencode \
  --worktree "path:C:/Users/jjsot/Documents/LAB3-DevSecOps" \
  --spec-file "C:/Users/jjsot/Documents/LAB3-DevSecOps/tasks/T01-repo-servicio-seed.md" \
  --task-title "T01 repo servicio seed" --json
```

Guarda el `dispatchId` que devuelve. La siguiente tarea va al **mismo** worker
(ya tiene el mapa de archivos en contexto, sale más barato que uno nuevo):

```bash
"$ORCA" orchestration send --run <runId> --to dispatch:<dispatchId> \
  --subject "T02" \
  --body-file "C:/Users/jjsot/Documents/LAB3-DevSecOps/tasks/T02-docker-compose.md"
```

El `send` devuelve un `dispatchId` **nuevo**: ese es el que se consulta con
`worker-show --dispatch`, no el padre.

## Los dos que sí van en paralelo

Al final, T06 (informe) y T07 (diagramas) tocan archivos distintos y no se pisan.
Dos workers, cada uno con su spec.

## Antes de creerle al worker

Su "listo" es una afirmación, no una prueba. Revisa tú:

- `git status -s` — que los archivos estén committed, no sueltos.
- En T01: el `curl` real contra `/api/resumen` devolviendo 401 y 200.
- En T03: que el YAML parsee y que los pasos tengan nombre legible.
- En T05: `conftest test k8s --policy policy/k8s` con 0 fallos.
- Nunca aceptes una salida de evidencia que no puedas reproducir tú.

## Orden real de trabajo

| # | Tarea | Quién | Antes necesita |
| --- | --- | --- | --- |
| 0 | Encender Docker Desktop | Joan o worker | — |
| 0 | `scoop install kind podman` + `podman machine init` | Joan o worker | — |
| 1 | T01 repo + servicio + seed | worker | — |
| 2 | T02 Dockerfile + Compose | worker | T01 |
| 3 | Pruebas Docker + capturas 01–09 | Joan | T02 |
| 4 | Crear repo GitHub + push + `gh secret set API_KEY_CI` | worker (gh auth OK) | T02 |
| 5 | T03 pipeline | worker | T02 |
| 6 | Pruebas Podman + comparación | worker o Joan | T02 |
| 7 | Fallas 1–3 provocadas (ramas + PR) + capturas | Joan | T03 |
| 8 | T04 políticas Rego | worker | T03 |
| 9 | T05 manifiestos k8s | worker | T04 |
| 10 | kind create/load/apply, pasos 9–12 | worker ejecuta, Joan captura | T05 |
| 11 | T08 fijar SHA y digest | worker | pipeline verde |
| 12 | T06 informe + T07 diagramas | 2 workers | todo lo anterior |
| 13 | PDF y defensa | Joan | T06, T07 |
