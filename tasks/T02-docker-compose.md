# T02 — Dockerfile endurecido y Docker Compose

Lee `docs/plan.md` §2 (sección "Endurecimiento del contenedor"). Mismo worker que
T01, va después.

## Frontera de archivos

```
servicio/Dockerfile
servicio/docker-compose.yml
```

## Qué construir

### Dockerfile

- `FROM php:8.3-cli-bookworm` (el digest se fija en T08; deja el tag ahora).
  PHP 8.3 para que coincida con el entorno local (Laragon 8.3.33) y no aparezcan
  diferencias de versión entre `php -S` local y el contenedor.
- `ENV` para no dejar bytecode ni bufferizar salida.
- `WORKDIR /app`
- Copiar `app/` y `seed/sistema.db` a `/data/sistema.db`.
- Crear usuario numérico: `useradd --uid 10001 --no-create-home appuser` y
  `chown -R 10001 /data`.
- `USER 10001`
- `EXPOSE 8000`
- `CMD ["php", "-S", "0.0.0.0:8000", "-t", "/app", "/app/app/main.php"]`
- `HEALTHCHECK` que consulte `/health` (lo exige la regla propia de Rego futura).
  La imagen oficial no trae `curl`: hazlo con `php -r` (por ejemplo
  `php -r 'exit(@file_get_contents("http://127.0.0.1:8000/health")?0:1);'`)
  en vez de instalar curl y agrandar la superficie de la imagen.
- Nada de secretos, nada de `ARG` con claves.

### docker-compose.yml

`build: .`, `image: sistema-api:1.0`, `ports: 8000:8000`, `env_file: .env`,
`read_only: true`, `tmpfs: /tmp`, `cap_drop: ALL`,
`security_opt: no-new-privileges:true`.

## Criterios de aceptación

```bash
cd servicio && cp .env.example .env   # y editar con una clave falsa
docker compose up --build -d
curl -i localhost:8000/health          # 200
curl -i localhost:8000/api/resumen     # 401
curl -i -H "X-API-Key: <clave>" localhost:8000/api/resumen   # 200
docker compose logs api
docker compose down
```

## Prohibido

- `git commit`, `git push`.
- `.env` dentro del repo (debe estar ignorado).
- Privilegios extra "para que funcione": si `read_only` rompe algo, se arregla
  con `tmpfs`, no quitando `read_only`.

## Al terminar

`docs/evidencias/05-docker-compose.md` con la salida real. Si Docker Desktop
está apagado, dilo y deja PENDIENTE; no simules la salida.
