# LAB-TE2-03 — DevSecOps y Cloud-Native sobre COVE

Laboratorio de Tópicos Especiales 2 (UTP). Se extrae **un módulo** de la tienda
COVE (consulta de catálogo de solo lectura) y se convierte en un servicio PHP
desplegable, alimentado con **datos ficticios**. No se migra WordPress completo.

- Estudiante: Joan Soto (2-754-176), grupo 6GS141. Trabajo individual.

## Estructura

```
sistema/                     copia del código propio de COVE (evidencia de escaneo)
  wp-content/mu-plugins/     mu-plugin cove-ai-chat (original)
servicio/                    componente desplegable
  app/main.php               router + endpoints
  app/lib/                   log, metrics, db, auth
  seed/generar-seed.php      generador de la base ficticia
  seed/sistema.db            SQLite (12 productos ficticios)
  .env.example               plantilla de variables de entorno
  .dockerignore
docs/                        plan y evidencias
tasks/                       especificación de cada tarea
```

## Cómo correr en local

PHP 8.3 no está en el PATH de este equipo. Usa la ruta completa:

```powershell
# 1. Generar la base ficticia (crea servicio/seed/sistema.db)
cd servicio
& "C:/laragon/bin/php/php-8.3.33-Win32-vs16-x64/php.exe" seed/generar-seed.php

# 2. Arrancar el servidor embebido con la API key de prueba
$env:API_KEY = "claveprueba"
& "C:/laragon/bin/php/php-8.3.33-Win32-vs16-x64/php.exe" -S 127.0.0.1:8000 -t . app/main.php
```

Variables de entorno:

| Variable | Obligatoria | Default | Uso |
| --- | --- | --- | --- |
| `API_KEY` | sí | — | Clave que exigen `/api/*` |
| `DB_PATH` | no | `/data/sistema.db` si existe; si no, `seed/sistema.db` | Ruta del SQLite |

## Endpoints

| Ruta | Auth | Respuesta |
| --- | --- | --- |
| `GET /health` | no | `200 {"estado":"ok"}` |
| `GET /api/resumen` | `X-API-Key` | `200 {"total_productos":12,"instancia":"<host>"}` / `401` |
| `GET /api/productos?categoria=` | `X-API-Key` | `200 [{id,nombre,precio,categoria,stock}]` / `401` |
| `GET /metrics` | no | Prometheus `text/plain` |

Ejemplos con `curl`:

```bash
curl -i localhost:8000/health
curl -i localhost:8000/api/resumen                         # 401
curl -i -H "X-API-Key: claveprueba" localhost:8000/api/resumen
curl -s -H "X-API-Key: claveprueba" localhost:8000/api/productos
curl -s -H "X-API-Key: claveprueba" "localhost:8000/api/productos?categoria=mochilas"
curl -s localhost:8000/metrics | grep peticiones_total
```

## Seguridad en el código

- La clave se compara con `hash_equals()` (nunca con `==`).
- Si falta `API_KEY`, las rutas protegidas responden `500` con log claro.
- SQLite se abre en modo `SQLITE3_OPEN_READONLY`.
- Logs JSON a stdout: `ts`, `nivel`, `mensaje`, `ruta`, `codigo`, `instancia`.
- Contadores en `sys_get_temp_dir()/metrics.json` (tmpfs), no en disco raíz.
- Sin secretos reales en el repositorio: `claveprueba` / `cambie-este-valor`.

## Datos

`servicio/seed/generar-seed.php` crea una tabla `productos`
(`id`, `nombre`, `precio`, `categoria`, `stock`) con 12 productos **ficticios**
de outdoor (mochilas, carpas, linternas, accesorios). No hay datos reales de
clientes, pedidos ni del catálogo de COVE.

## Alcance

Esta tarea (T01) cubre el repositorio, el servicio PHP y el seed. El empaquetado
(Dockerfile + Compose), el pipeline, las políticas Rego y Kubernetes van en
tareas posteriores.
