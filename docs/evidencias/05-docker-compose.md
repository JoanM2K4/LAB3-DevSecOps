# Evidencia 05 — Dockerfile endurecido y Docker Compose (T02)

- Fecha de ejecución: 2026-12-08
- Autor: Joan Soto (2-754-176), grupo 6GS141
- Docker Desktop encendido y Podman instalado (rootless). Se ejecutó con Docker.
- Alcance: `servicio/Dockerfile` y `servicio/docker-compose.yml`.

## Versiones reales

```
$ docker --version
Docker version 29.1.3, build f52814d

$ docker compose version
Docker Compose version v5.0.1

$ podman --version
podman version 6.2.1
```

## Archivos

- `servicio/Dockerfile`: `FROM php:8.3-cli-bookworm` (tag; digest en T08),
  `ENV` para desactivar opcache y `output_buffering`, `WORKDIR /app`, copia de
  `app/` y de `seed/sistema.db` → `/data/sistema.db`, usuario numérico
  `appuser` UID 10001 con `chown -R 10001 /data`, `USER 10001`, `EXPOSE 8000`,
  `HEALTHCHECK` con `php -r` (sin instalar curl) y `CMD` del servidor embebido.
- `servicio/docker-compose.yml`: `build: .`, `image: sistema-api:1.0`,
  `ports: 8000:8000`, `env_file: .env`, `read_only: true`, `tmpfs: /tmp`,
  `cap_drop: ALL`, `security_opt: no-new-privileges:true`.
- `.env` creado desde `.env.example` con clave falsa `claveprueba`; está ignorado
  por Git (`git check-ignore` → `.gitignore:1:.env`). No hay secretos reales.

## 1) Build + arranque

```bash
cd servicio
cp .env.example .env      # editado: API_KEY=claveprueba
docker compose up --build -d
```

Salida real (resumen, la parte final):

```
#12 naming to docker.io/library/sistema-api:1.0 done
 Image sistema-api:1.0 Built
 Network servicio_default Creating
 Network servicio_default Created
 Container servicio-api-1 Creating
 Container servicio-api-1 Created
 Container servicio-api-1 Starting
 Container servicio-api-1 Started
```

El build usa `php:8.3-cli-bookworm@sha256:ab657f49471efd8ec265ce14ee20a855e19aee3f3ed3c55910528dab9fa3ffd8`.

## 2) `docker compose ps` (real, durante la ejecución)

```
NAME             IMAGE             COMMAND                  SERVICE   CREATED         STATUS                   PORTS
servicio-api-1   sistema-api:1.0   "docker-php-entrypoi…"   api       7 seconds ago   Up 4 seconds (healthy)   0.0.0.0:8000->8000/tcp, [::]:8000->8000/tcp
```

## 3) Curl

### `GET /health` → 200

```
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8
X-Powered-By: PHP/8.3.37

{"estado":"ok"}
```

### `GET /api/resumen` sin clave → 401

```
HTTP/1.1 401 Unauthorized
Content-Type: application/json; charset=utf-8

{"error":"no_autorizado"}
```

### `GET /api/resumen` con `X-API-Key: claveprueba` → 200

```
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"total_productos":12,"instancia":"49cc5624bda1"}
```

### `GET /api/productos` con clave → 12 elementos

```
[{"id":1,"nombre":"Mochila Cumbre 45L","precio":89.9,"categoria":"mochilas","stock":14},{"id":2,"nombre":"Mochila Sendero 25L","precio":54.5,"categoria":"mochilas","stock":22},{"id":3,"nombre":"Mochila Expedicion 70L","precio":129,"categoria":"mochilas","stock":8},{"id":4,"nombre":"Carpa Refugio 2P","precio":149.99,"categoria":"carpas","stock":6},{"id":5,"nombre":"Carpa Bivac 1P","precio":95,"categoria":"carpas","stock":10},{"id":6,"nombre":"Carpa Familiar 4P","precio":219,"categoria":"carpas","stock":4},{"id":7,"nombre":"Linterna Frontal Bruma","precio":24.9,"categoria":"linternas","stock":40},{"id":8,"nombre":"Linterna Tactica Penumbra","precio":39.5,"categoria":"linternas","stock":18},{"id":9,"nombre":"Linterna Solar Aurora","precio":32,"categoria":"linternas","stock":25},{"id":10,"nombre":"Bastones de Trekking Roca","precio":45,"categoria":"accesorios","stock":16},{"id":11,"nombre":"Cantimplora Acero Vertiente","precio":19.9,"categoria":"accesorios","stock":33},{"id":12,"nombre":"Botiquin Bosque Compacto","precio":27.5,"categoria":"accesorios","stock":12}]
items=12
```

### `GET /metrics` (real)

```
# HELP peticiones_total Total de peticiones por ruta y codigo.
# TYPE peticiones_total counter
peticiones_total{ruta="/api/productos",codigo="200"} 1
peticiones_total{ruta="/api/resumen",codigo="200"} 1
peticiones_total{ruta="/api/resumen",codigo="401"} 1
peticiones_total{ruta="/health",codigo="200"} 2
peticiones_total{ruta="/metrics",codigo="200"} 1
```

## 4) `docker compose logs api` (real, extracto)

```
api-1  | [Tue Dec  8 00:13:12 2026] PHP 8.3.37 Development Server (http://0.0.0.0:8000) started
api-1  | {"ts":"2026-12-08T00:13:15+00:00","nivel":"info","mensaje":"estado del servicio","ruta":"/health","codigo":200,"instancia":"49cc5624bda1"}
api-1  | {"ts":"2026-12-08T00:13:16+00:00","nivel":"warn","mensaje":"clave ausente o invalida","ruta":"/api/resumen","codigo":401,"instancia":"49cc5624bda1"}
api-1  | {"ts":"2026-12-08T00:13:16+00:00","nivel":"info","mensaje":"resumen del catalogo","ruta":"/api/resumen","codigo":200,"instancia":"49cc5624bda1"}
api-1  | {"ts":"2026-12-08T00:13:16+00:00","nivel":"info","mensaje":"listado de productos","ruta":"/api/productos","codigo":200,"instancia":"49cc5624bda1"}
api-1  | {"ts":"2026-12-08T00:13:16+00:00","nivel":"info","mensaje":"metricas","ruta":"/metrics","codigo":200,"instancia":"49cc5624bda1"}
```

## 5) Endurecimiento efectivo (docker inspect, real)

```
ReadonlyRootfs=true Tmpfs={"/tmp":""} CapDrop=["ALL"] SecurityOpt=["no-new-privileges:true"] ImageUser=10001
```

## 6) Apagado

```bash
docker compose down
```

```
Container servicio-api-1 Stopped
Container servicio-api-1 Removed
Network servicio_default Removed
```

## Notas

- El contenedor reporta PHP **8.3.37** (la imagen `8.3-cli-bookworm` avanza el
  parche); coincide en minor 8.3 con Laragon 8.3.33, sin diferencias de API.
- `read_only: true` no rompió nada: las métricas van a `/tmp` (tmpfs) y SQLite se
  abre en solo lectura desde `/data`.
- La salud del contenedor aparece como `(healthy)` vía `HEALTHCHECK` con `php -r`.
- No se ejecutó Podman para esta tarea (Docker cumplió); comparación con Podman
  queda para la tarea de endurecimiento (T08) / informe.
- No hubo `git commit` ni `git push`.
