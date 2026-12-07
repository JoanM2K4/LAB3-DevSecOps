# T01 — Repositorio, servicio PHP y seed

Lee `docs/plan.md` §1 y §2. Esta tarea NO toca Docker todavía.

## Objetivo

Crear el esqueleto del repositorio y el servicio PHP completo que corre en local
con `php -S`, sin contenedor.

## Frontera de archivos

Puedes crear/editar:

```
sistema/            copia del codigo propio de COVE (ver nota abajo)
servicio/app/main.php
servicio/app/lib/*.php
servicio/seed/generar-seed.php
servicio/seed/sistema.db        (generado por el script)
servicio/.env.example
servicio/.dockerignore
.gitignore
README.md
docs/evidencias/.gitkeep
```

No toques nada más. No crees Dockerfile ni Compose (T02).

## Qué construir

1. **`.gitignore`** con mínimo: `.env`, `__pycache__/`, `bin/`, `obj/`, `.vs/`,
   más `servicio/seed/*.db-journal` y `*.tar`.
2. **`sistema/`**: copiar `wp-content/mu-plugins/cove-ai-chat/` y
   `cove-ai-chat.php` desde `C:\laragon\www\COVE`. **No** copiar WordPress core,
   `wp-config.php`, uploads, plugins de terceros ni la base de datos.
   Añadir `sistema/README.md` explicando qué se copió y qué no, y por qué.
3. **`servicio/app/main.php`**: router con las 4 rutas del §2.
   - `API_KEY` desde `getenv()`, si falta → 500 con log claro.
   - Comparación con `hash_equals()`.
   - Logs JSON a stdout con `ts`, `nivel`, `mensaje`, `ruta`, `codigo`,
     `instancia` (usa `gethostname()`).
   - `/metrics` en formato Prometheus: `peticiones_total{ruta="...",codigo="..."} N`.
     Contadores persistidos en `/tmp/metrics.json` (o `sys_get_temp_dir()`).
   - SQLite abierto en modo solo lectura (`SQLITE3_OPEN_READONLY`).
4. **`servicio/seed/generar-seed.php`**: crea `sistema.db` con tabla `productos`
   (`id`, `nombre`, `precio`, `categoria`, `stock`) y 12 filas **ficticias**
   de outdoor. Ejecutable sin argumentos.
5. **`servicio/.env.example`**: una línea, `API_KEY=cambie-este-valor`.
6. **`servicio/.dockerignore`**: `.git`, `.env`, `__pycache__`, `*.md`.
7. **`README.md`**: qué es, estructura, cómo correr en local, cómo correr el
   seed, endpoints con ejemplo de curl.

## Criterios de aceptación (ejecútalos y pega la salida real)

```bash
cd servicio && php seed/generar-seed.php
API_KEY=claveprueba php -S 127.0.0.1:8000 -t . app/main.php
```

- `curl -i localhost:8000/health` → 200
- `curl -i localhost:8000/api/resumen` → 401
- `curl -i -H "X-API-Key: claveprueba" localhost:8000/api/resumen` → 200 con
  `total_productos: 12`
- `curl -s localhost:8000/api/productos -H "X-API-Key: claveprueba"` → array
  de 12
- `curl -s localhost:8000/metrics | grep peticiones_total` → contadores

Si PHP no está en el PATH, usa
`C:/laragon/bin/php/php-8.3.33-nts-Win32-vs16-x64/php.exe`.

## Prohibido

- `git commit` / `git push`.
- Datos reales de COVE.
- Secretos reales (usa `claveprueba`, `cambie-este-valor`).
- Escribir en `sistema/` más allá de la copia.

## Al terminar

Crea `docs/evidencias/01-inventario.md` y `02-estructura.md` con lo que
realmente ejecutaste (comandos + salida). Donde no haya salida real, deja
`PENDIENTE`.
