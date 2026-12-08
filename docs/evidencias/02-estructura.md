# Evidencia 02 — Estructura del repo y servicio PHP (T01)

- Fecha de ejecución: 2026-12-07
- Autor: Joan Soto (2-754-176), grupo 6GS141
- Componente: consulta de catálogo de COVE reescrita como servicio PHP CLI
  independiente, con datos ficticios.

## Entorno

`php` no está en el PATH de este equipo. La ruta de `AGENTS.md`
(`php-8.3.33-nts-...`) no existe; la instalación real es **ZTS**:

```powershell
& "C:/laragon/bin/php/php-8.3.33-Win32-vs16-x64/php.exe" -v
```

Salida real:

```
PHP 8.3.33 (cli) (built: Jul 28 2026 18:10:28) (ZTS Visual C++ 2019 x64)
Copyright (c) The PHP Group
Zend Engine v4.3.33, Copyright (c) Zend Technologies
```

Extensiones SQLite presentes:

```
pdo_sqlite
sqlite3
```

## Estructura creada

Comando: `Get-ChildItem -Recurse -File . | Where-Object { $_.FullName -notmatch '\\\.git\\' }`
(filtrado a las carpetas del alcance T01).

```
.gitignore
README.md
docs/evidencias/.gitkeep
docs/evidencias/01-inventario.md
docs/evidencias/02-estructura.md
servicio/.env.example
servicio/.dockerignore
servicio/app/main.php
servicio/app/lib/auth.php
servicio/app/lib/db.php
servicio/app/lib/log.php
servicio/app/lib/metrics.php
servicio/seed/generar-seed.php
servicio/seed/sistema.db
sistema/README.md
sistema/wp-content/mu-plugins/cove-ai-chat.php
sistema/wp-content/mu-plugins/cove-ai-chat/00-config.php
sistema/wp-content/mu-plugins/cove-ai-chat/10-session.php
sistema/wp-content/mu-plugins/cove-ai-chat/20-query-builder.php
sistema/wp-content/mu-plugins/cove-ai-chat/30-tools-schemas.php
sistema/wp-content/mu-plugins/cove-ai-chat/31-tools-implementations.php
sistema/wp-content/mu-plugins/cove-ai-chat/40-deepseek.php
sistema/wp-content/mu-plugins/cove-ai-chat/50-rest-endpoint.php
sistema/wp-content/mu-plugins/cove-ai-chat/60-widget.php
sistema/wp-content/mu-plugins/cove-ai-chat/assets/deepChat.min.js
sistema/wp-content/mu-plugins/cove-ai-chat/content/cove-info.php
```

Total de archivos en `sistema/`: **12** (11 del mu-plugin + `README.md`).

## 1) Generar el seed

```powershell
cd servicio
& "C:/laragon/bin/php/php-8.3.33-Win32-vs16-x64/php.exe" seed/generar-seed.php
```

Salida real:

```
sistema.db generado en C:\Users\jjsot\Documents\LAB3-DevSecOps\servicio\seed/sistema.db
productos insertados: 12
```

Lint de sintaxis de todos los PHP (`php -l`): **sin errores** (6 archivos).

## 2) Arrancar el servidor

```powershell
$env:API_KEY = "claveprueba"
& "C:/laragon/bin/php/php-8.3.33-Win32-vs16-x64/php.exe" -S 127.0.0.1:8000 -t . app/main.php
```

## 3) Matriz de pruebas con curl

### `GET /health` → 200

```bash
curl -i localhost:8000/health
```

```
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"estado":"ok"}
```

### `GET /api/resumen` sin clave → 401

```bash
curl -i localhost:8000/api/resumen
```

```
HTTP/1.1 401 Unauthorized
Content-Type: application/json; charset=utf-8

{"error":"no_autorizado"}
```

### `GET /api/resumen` con `X-API-Key: claveprueba` → 200

```bash
curl -i -H "X-API-Key: claveprueba" localhost:8000/api/resumen
```

```
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"total_productos":12,"instancia":"LASUSY"}
```

### `GET /api/productos` con clave → array de 12

```bash
curl -s -H "X-API-Key: claveprueba" localhost:8000/api/productos
```

```
[{"id":1,"nombre":"Mochila Cumbre 45L","precio":89.9,"categoria":"mochilas","stock":14},{"id":2,"nombre":"Mochila Sendero 25L","precio":54.5,"categoria":"mochilas","stock":22},{"id":3,"nombre":"Mochila Expedicion 70L","precio":129,"categoria":"mochilas","stock":8},{"id":4,"nombre":"Carpa Refugio 2P","precio":149.99,"categoria":"carpas","stock":6},{"id":5,"nombre":"Carpa Bivac 1P","precio":95,"categoria":"carpas","stock":10},{"id":6,"nombre":"Carpa Familiar 4P","precio":219,"categoria":"carpas","stock":4},{"id":7,"nombre":"Linterna Frontal Bruma","precio":24.9,"categoria":"linternas","stock":40},{"id":8,"nombre":"Linterna Tactica Penumbra","precio":39.5,"categoria":"linternas","stock":18},{"id":9,"nombre":"Linterna Solar Aurora","precio":32,"categoria":"linternas","stock":25},{"id":10,"nombre":"Bastones de Trekking Roca","precio":45,"categoria":"accesorios","stock":16},{"id":11,"nombre":"Cantimplora Acero Vertiente","precio":19.9,"categoria":"accesorios","stock":33},{"id":12,"nombre":"Botiquin Bosque Compacto","precio":27.5,"categoria":"accesorios","stock":12}]
```

### Filtro por categoría

```bash
curl -s -H "X-API-Key: claveprueba" "localhost:8000/api/productos?categoria=mochilas"
```

```
[{"id":1,"nombre":"Mochila Cumbre 45L","precio":89.9,"categoria":"mochilas","stock":14},{"id":2,"nombre":"Mochila Sendero 25L","precio":54.5,"categoria":"mochilas","stock":22},{"id":3,"nombre":"Mochila Expedicion 70L","precio":129,"categoria":"mochilas","stock":8}]
```

### `GET /metrics` → contadores Prometheus

```bash
curl -s localhost:8000/metrics | grep peticiones_total
```

```
peticiones_total{ruta="/api/productos",codigo="200"} 2
peticiones_total{ruta="/api/resumen",codigo="200"} 1
peticiones_total{ruta="/api/resumen",codigo="401"} 1
peticiones_total{ruta="/health",codigo="200"} 2
peticiones_total{ruta="/metrics",codigo="200"} 1
```

## 4) Logs JSON a stdout (muestra real)

```
{"ts":"2026-12-07T23:25:59+00:00","nivel":"info","mensaje":"estado del servicio","ruta":"/health","codigo":200,"instancia":"LASUSY"}
{"ts":"2026-12-07T23:25:59+00:00","nivel":"warn","mensaje":"clave ausente o invalida","ruta":"/api/resumen","codigo":401,"instancia":"LASUSY"}
{"ts":"2026-12-07T23:25:59+00:00","nivel":"info","mensaje":"resumen del catalogo","ruta":"/api/resumen","codigo":200,"instancia":"LASUSY"}
{"ts":"2026-12-07T23:25:59+00:00","nivel":"info","mensaje":"listado de productos","ruta":"/api/productos","codigo":200,"instancia":"LASUSY"}
```

## 5) Comportamiento si falta `API_KEY` (500 con log claro)

Servidor arrancado **sin** `API_KEY`:

```
HTTP/1.1 200 OK
{"estado":"ok"}                                    # /health sigue público

HTTP/1.1 500 Internal Server Error
{"error":"configuracion","detalle":"Falta la variable de entorno API_KEY"}
```

Log correspondiente:

```
{"ts":"2026-12-07T23:26:07+00:00","nivel":"error","mensaje":"API_KEY no configurada en el entorno; no se puede autenticar","ruta":"/api/resumen","codigo":500,"instancia":"LASUSY"}
```

## Notas de implementación

- `API_KEY` se lee con `getenv()` y se compara con `hash_equals()` (`app/lib/auth.php`).
- SQLite se abre con `new SQLite3($ruta, SQLITE3_OPEN_READONLY)` (`app/lib/db.php`).
- `DB_PATH`: si no está definida, usa `/data/sistema.db` si existe (contenedor);
  si no, `servicio/seed/sistema.db` (local). En local no hace falta exportarla.
- Métricas en `sys_get_temp_dir()/metrics.json` con bloqueo `flock`.
- Datos 100% ficticios (12 productos de outdoor); sin datos reales de COVE.
