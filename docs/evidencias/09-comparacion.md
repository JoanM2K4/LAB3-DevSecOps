# 09 — Comparación Docker vs Podman (Paso 3, subsección integrada)

Misma receta (`servicio/Dockerfile`), mismo servicio, dos motores. Todos los datos
de esta tabla se observaron en esta máquina el 2026-12-07; lo que no se ejecutó se
marca como tal.

## Tabla comparativa

| Aspecto | Docker | Podman |
| --- | --- | --- |
| Versión | 29.1.3 | 6.2.1 |
| Modelo | Docker Engine con daemon (`dockerd`) | Daemonless: el cliente habla directo con el motor |
| Dónde corre en Windows | VM de Docker Desktop (WSL2) | VM propia (WSL2), `podman-machine-default` |
| Construcción | `docker compose build` | `podman build -t sistema-api:podman-1.0 servicio` |
| Formato de imagen por defecto | Docker | **OCI** |
| `HEALTHCHECK` del Dockerfile | Se conserva → contenedor `Up (healthy)` | **Se descarta**: `HEALTHCHECK is not supported for OCI image format and will be ignored. Must use 'docker' format` |
| Tamaño de la imagen | 745 MB | 543 MB |
| Usuario del proceso dentro del contenedor | 10001 | 10001 |
| Motor rootless | No verificado (Docker Desktop corre su VM como root) | **`rootless=true`** (`podman info`) |
| Almacén de imágenes | Propio | Propio — **no comparten imágenes** |
| Puerto publicado | 8000 | 8001 (para no chocar con Docker) |
| Acceso desde `localhost` | Funciona | **No**: el puerto se amarra a IPv4 y `localhost` resuelve a IPv6 → `000`. Usar `127.0.0.1` |
| Puerto mínimo en rootless | n/a | > 1023 |
| Pruebas HTTP | 200 / 401 / 200 | 200 / 401 / 200 |
| Registros | `docker compose logs api` | `podman logs api-podman` (JSON igual) |
| Inspección | `docker inspect` | `podman inspect` (campos distintos: `.HostConfig.ReadOnly` no existe) |
| Llevar la imagen a kind | `kind load docker-image` (directo) | `podman save --format docker-archive` + `kind load image-archive` |
| Compose | `docker compose` nativo | `podman compose` requiere proveedor externo — **no probado** |

## Dos conceptos que la tabla mezcla y no hay que mezclar

1. **Rootless del motor** = el motor de contenedores corre sin privilegios de
   administrador. Es lo que muestra `podman info` como `rootless=true`, y es la
   protección que Docker Desktop no ofrece en Windows.
2. **Usuario no-root dentro del contenedor** = la instrucción `USER 10001` del
   Dockerfile. Es igual en los dos motores.

Que el motor sea rootless **no sustituye** al `USER 10001`, y `USER 10001` no
sustituye a rootless. Son dos capas distintas: si el proceso dentro del contenedor
es root y el motor es rootless, un escape del contenedor todavía corre sin
privilegios en el host — pero el proceso sigue teniendo root *dentro* de su
namespace.

## Qué protege rootless y qué no

Protege: un compromiso del motor o del contenedor no obtiene root en el host, y no
hay daemon esperando conexiones con privilegios.

No protege: de una imagen vulnerable, de un `USER` root dentro del contenedor, de
secretos metidos en la imagen, ni de errores de configuración del despliegue. Por
eso el laboratorio pide, además, análisis de vulnerabilidades (Trivy), usuario
numérico no root y gestión de secretos.

## Observaciones de campo (2026-12-07)

- **Healthcheck perdido.** El mismo Dockerfile produce una imagen OCI con Podman y
  el `HEALTHCHECK` se ignora con un warning explícito. Consecuencia práctica: en
  Podman el estado del contenedor es `Up`, no `Up (healthy)`; la sonda del
  Dockerfile no sirve ahí. En Kubernetes no importa — las sondas están en el
  manifiesto, no en la imagen.
- **`localhost` no responde en Podman** en este entorno: `curl localhost:8001`
  devuelve `000` y `curl 127.0.0.1:8001` devuelve `200`.
- **Bug cosmético:** tras reiniciar la VM de Podman, `podman ps -a` mostró
  `Exited (0) 292 years ago` por el reloj de la VM. Inocuo.
- **Reloj y arranque:** actualizar WSL reinició ambas VM y detuvo los dos
  contenedores; hubo que levantarlos con `docker start` y `podman start`.

## Respuestas a las preguntas del enunciado

**¿Diferencia práctica entre el modelo daemonless de Podman y Docker Engine?**
Docker tiene un proceso privilegiado permanente (`dockerd`) al que todos los
clientes le hablan; si ese proceso se compromete, el atacante tiene root en el
host. Podman no tiene daemon: cada comando (`podman run`) crea el contenedor
hablando con el kernel y sale. No hay servicio persistente que atacar, y funciona
sin privilegios (rootless). El costo: no hay un punto único donde conectar
herramientas de terceros — para eso se levanta `podman system service`, que
reproduce la API de Docker.

**¿Qué protege rootless y qué riesgos no elimina?**
Ver arriba: protege el host frente a un escape o un motor comprometido; no
protege frente a imágenes vulnerables, proceso root dentro del contenedor,
secretos en la imagen ni errores de despliegue.

## Lo que no se probó (declararlo en el informe)

- Carga de la imagen de Podman en kind (`podman save` + `kind load image-archive`).
- `podman compose` con un proveedor compatible.
- Modo rootful de la máquina de Podman (`podman machine set --rootful`).

## Fuente

- Enunciado, Paso 3 y subsección «Construcción y ejecución con Podman».
- Salidas reales de `docker compose ps`, `podman ps`, `podman info`, `podman
  build`, `docker inspect` y `podman inspect` en esta máquina.
