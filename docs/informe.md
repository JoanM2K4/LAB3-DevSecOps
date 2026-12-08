# LAB-TE2-03 — DevSecOps y Cloud-Native sobre COVE

**Universidad Tecnológica de Panamá (UTP)**
**Tópicos Especiales 2**
**Laboratorio LAB-TE2-03: DevSecOps y Cloud-Native sobre COVE**
**Estudiante:** Joan Soto (2-754-176)
**Grupo:** 6GS141
**Facilitador:** Ing. Jorge A. Marín

> Borrador de informe. Las capturas y salidas reales viven en
> `docs/evidencias/` y se citan como **Evidencia NN** según el plan de
> evidencia `docs/evidencias/00-plan-evidencias.md`.

---

## 1. Diagnóstico e inventario (Paso 1)

### 1.1 Sistema original

COVE es una tienda WooCommerce montada sobre WordPress con Laragon (PHP 8.3,
MySQL). El sistema incluye un módulo propio de chat con IA
(`wp-content/mu-plugins/cove-ai-chat/`) que consulta el catálogo de WooCommerce
y llama a una API externa (DeepSeek). Esta tabla y la copia del código propio se
documentan en **Evidencia 01** y **Evidencia 02**.

| Componente | Tecnología | Puntos de entrada / dependencias |
| --- | --- | --- |
| Tienda COVE | WordPress + WooCommerce sobre Laragon (PHP 8.3, MySQL) | Tema Blocksy/Kadence, ~19 plugins |
| Módulo propio | `wp-content/mu-plugins/cove-ai-chat/` (PHP 8.1+) | Chat IA con function calling sobre WooCommerce |
| API de terceros | DeepSeek (`DEEPSEEK_API_KEY`) | Cliente HTTP desde `40-deepseek.php` |
| Datos | MySQL `COVE` (Laragon, root sin password en local) | Catálogo, pedidos, clientes |

Se copió solo el código propio (mu-plugin), **sin** `wp-config.php`; la
verificación de que no arrastró el formato del token aparece en **Evidencia 01**.
El repo con la estructura final (`sistema/`, `servicio/`, `k8s/`, `policy/`,
`.github/`) está en **Evidencia 02**.

### 1.2 Inventario de secretos

Los secretos del sistema original son material de evidencia, no del
repositorio. Están inventariados en **Evidencia 01** y **Evidencia 13**.

| Secreto | Dónde vive hoy | Riesgo | Acción |
| --- | --- | --- | --- |
| `DEEPSEEK_API_KEY` | `wp-config.php` (y soportado por entorno) | Costo y abuso de la API | Rotar; solo por entorno |
| `AUTH_KEY`, `SECURE_AUTH_KEY`, `LOGGED_IN_KEY`, `NONCE_KEY` y sales | `wp-config.php` en claro | Falsificación de sesión/cookies | Rotar; nunca al repo |
| `DB_USER` / `DB_PASSWORD` / `DB_HOST` | `wp-config.php` (vacío en local) | Acceso a la base de datos | Fuera del repo; por entorno |
| Clave de API del servicio (nueva) | entorno / Secret | Acceso a `/api/*` | `API_KEY` por entorno; valor de prueba `claveprueba` |

Ninguno de estos secretos se copió al repositorio. El escaneo con gitleaks
sobre `sistema/` reportó **cero hallazgos** (**Evidencia 03**), y el inventario
con valores redactados está en **Evidencia 01**.

### 1.3 Ruta elegida: A, con un solo módulo

COVE es PHP sobre Linux-compatible, así que se puede contenerizar (ruta A). Se
eligió el **módulo de consulta de catálogo** porque es de solo lectura (sin
estado compartido, escala horizontal sin problema), ya existe como módulo
separado y se puede alimentar con datos ficticios sin tocar la base real
(**Evidencia 02**). **No se conteneriza WordPress completo**: esto es un
laboratorio de un componente, no una migración del sistema.

---

## 2. Servicio y contenedor (Pasos 2–3)

### 2.1 Contrato de la API

El servicio se reescribió como aplicación PHP CLI independiente. El contrato
(probado en local en **Evidencia 04** y en contenedor en **Evidencia 05**) es:

| Ruta | Auth | Respuesta |
| --- | --- | --- |
| `GET /health` | no | `200 {"estado":"ok"}` |
| `GET /api/resumen` | `X-API-Key` | `200 {"total_productos":12,"instancia":"<host>"}` / `401` |
| `GET /api/productos?categoria=` | `X-API-Key` | `200 [{id,nombre,precio,categoria,stock}]` / `401` |
| `GET /metrics` | no | Prometheus `text/plain` |

La configuración es **solo** por variables de entorno: `API_KEY` (obligatoria) y
`DB_PATH` (por defecto `/data/sistema.db`). Si falta `API_KEY`, las rutas
protegidas responden `500` con un log claro (**Evidencia 04**). La base
`servicio/seed/sistema.db` contiene **12 productos ficticios** de outdoor
(mochilas, carpas, linternas, accesorios), generados por
`servicio/seed/generar-seed.php` (**Evidencia 02**).

### 2.2 Decisiones del Dockerfile, una por una

Cada decisión del `servicio/Dockerfile` con el riesgo que mitiga; verificadas con
`docker inspect` en **Evidencia 06**.

| Decisión | Riesgo que mitiga |
| --- | --- |
| `FROM php:8.3-cli-bookworm@sha256:...` (base fijada por digest) | Deriva de versión y sustitución del tag por otro contenido (**Evidencia 20**) |
| `ENV PHP_OPCACHE_ENABLE=0` y `PHP_OUTPUT_BUFFERING=0` | Logs no salen a stdout y se pierden trazas de auditoría |
| `RUN apt-get update && apt-get upgrade` antes de `USER` | CVEs HIGH/CRITICAL con parche ya disponibles en la base (**Evidencia 10/11**) |
| `COPY app/` y `COPY seed/sistema.db /data/sistema.db` | Datos reales en la imagen; aquí el seed es ficticio |
| `useradd --uid 10001` + `chown -R 10001 /data` | Proceso con root dentro del contenedor (**Evidencia 06**) |
| `USER 10001` (numérico) | Escalada de privilegios dentro del contenedor (**Evidencia 06**) |
| `HEALTHCHECK ... php -r` (sin instalar curl) | No detectar un proceso vivo pero incapaz de servir |
| `CMD ["php","-S",...]` | Punto de entrada reproducible |

El endurecimiento del despliegue (Compose) añade `read_only: true`,
`tmpfs: /tmp`, `cap_drop: ALL` y `no-new-privileges:true`
(**Evidencia 05**, **Evidencia 06**). Con `read_only` las métricas van a `/tmp`
(tmpfs) y SQLite se abre en solo lectura desde `/data`, así que no se rompió nada
(**Evidencia 05**).

### 2.3 ¿Por qué `hash_equals()` y no `==`?

`API_KEY` se compara con `hash_equals()` (`servicio/app/lib/auth.php`); la
evidencia del comportamiento 401/200 está en **Evidencia 04** y **Evidencia 05**.
`==` en PHP corta la comparación en el primer byte distinto y puede filtrar
información por tiempo de respuesta; `hash_equals()` compara en tiempo constante
y evita esa fuga por temporización (ataque de canal lateral).

### 2.4 Riesgo de `/metrics` abierto y mitigación

`/metrics` no exige clave (**Evidencia 04**). Expone conteos por ruta y código,
no datos de negocio ni secretos, pero revela tráfico y comportamiento interno
útiles para un atacante. Mitigación en este laboratorio: no publicarlo fuera del
clúster, restringir por red (NetworkPolicy o Ingress con auth) y no incluir
etiquetas con datos personales. **No está restringido en la demo**; se documenta
como riesgo pendiente en la sección 9.

### 2.5 Comparación Docker vs Podman

Misma receta, dos motores; datos de **Evidencia 05–09**.

| Aspecto | Docker | Podman |
| --- | --- | --- |
| Versión | 29.1.3 (**Evidencia 05**) | 6.2.1 (**Evidencia 05**) |
| Modelo | Con daemon (`dockerd`) | Daemonless (**Evidencia 07**) |
| Construcción | `docker compose build` (**Evidencia 05**) | `podman build` (**Evidencia 08**) |
| Formato de imagen | Docker | OCI (**Evidencia 09**) |
| `HEALTHCHECK` | Se conserva → `Up (healthy)` (**Evidencia 05**) | Se descarta en OCI (**Evidencia 09**) |
| Tamaño de imagen | 761 MB (**Evidencia 05/06**) | 554 MB (**Evidencia 08**) |
| Usuario del proceso | 10001 (**Evidencia 06**) | 10001 (**Evidencia 09**) |
| Motor rootless | No verificado | `rootless=true` (**Evidencia 07**) |
| Puerto publicado | 8000 (**Evidencia 05**) | 8001 (**Evidencia 08**) |
| Acceso desde `localhost` | Funciona | No; usar `127.0.0.1` (**Evidencia 09**) |
| Logs | `docker compose logs` (**Evidencia 05**) | `podman logs` (**Evidencia 09**) |
| Carga en kind | `kind load docker-image` (directo) | `podman save` + `kind load image-archive` — **no ejecutado** |

No se afirma compatibilidad total entre motores: el `HEALTHCHECK` se pierde en
OCI, `localhost` no responde igual, y la carga de la imagen Podman en kind **no
se probó** (**Evidencia 09**). Los dos conceptos no se mezclan: *rootless del
motor* no sustituye al *usuario no-root dentro del contenedor*, son capas
distintas (**Evidencia 07/09**).

---

## 3. Pipeline (Paso 4)

El pipeline (`.github/workflows/devsecops.yml`) tiene **dos jobs** y se fija por
SHA de 40 caracteres (**Evidencia 10/11/20**).

**Job `controles-de-codigo`** (bloquea al siguiente si falla): gitleaks, Semgrep
`p/owasp-top-ten`, Trivy `fs` y Conftest.
**Job `imagen`** (`needs: controles-de-codigo`): `docker build`, Trivy `image`,
prueba de humo y SBOM CycloneDX como artefacto.

### 3.1 Los tres rojos reales y el verde

| Control | Qué detecta | Hallazgo real (rojo) | Corrección (verde) |
| --- | --- | --- | --- |
| Semgrep | SAST / referencias mutables | **9 referencias mutables** (acciones por tag) (**Evidencia 10**) | Fijar cada `uses:` por SHA (**Evidencia 20**) |
| Semgrep | Configuración de Dependabot | **2 ecosistemas sin cooldown** (**Evidencia 10**) | Añadir `cooldown: 7` días (**Evidencia 10/11**) |
| Trivy image | CVEs en la imagen | **7 CVEs** HIGH/CRITICAL con parche (**Evidencia 10**) | `apt-get upgrade` en el Dockerfile (**Evidencia 10/11**) |

El run final queda **verde con los dos jobs aprobados** y el artefacto `sbom`
(**Evidencia 11**). Se ejecutaron además **tres fallas provocadas** en ramas
separadas, con PR cerrado sin fusionar: token falso (gitleaks), `replicas: 1`
(Conftest) y una dependencia vulnerable de prueba (Trivy fs) (**Evidencia 11**).

### 3.2 Fuga provocada detectada por gitleaks

En la rama `prueba-secreto` se puso un token **falso** con formato de GitHub. El
pipeline lo detectó en **9 segundos** con **1 leak**, el PR se cerró sin fusionar
y se borró la rama (**Evidencia 12**). El valor nunca fue real; lo que se prueba
es el ciclo *detectar → corregir*.

---

## 4. Secretos (Paso 5)

### 4.1 Mapa por entorno

Cada secreto vive en un solo lugar (**Evidencia 13**):

| Entorno | Dónde vive el secreto | Quién lo inyecta |
| --- | --- | --- |
| Local | `servicio/.env` (ignorado por Git) | `docker compose` con `env_file` |
| Pipeline | GitHub Secrets → `API_KEY_CI` | solo el paso de prueba de humo |
| Clúster | `Secret` de Kubernetes → `api-secreto` | `secretKeyRef` en el Deployment |

Ninguna de las tres ubicaciones está en el código ni en la imagen
(**Evidencia 13**).

### 4.2 Tabla de rotación

(Completa en **Evidencia 14**.)

| Secreto | Dónde vive | Quién lo usa | Cómo se rota | Cada cuánto |
| --- | --- | --- | --- | --- |
| `API_KEY` del servicio | `.env` / `API_KEY_CI` / `api-secreto` | servicio | nueva clave `openssl rand -hex 24`, reiniciar | 90 días y ante exposición |
| `API_KEY_CI` | GitHub Secrets | paso de humo | nuevo valor en Settings → Secrets | 90 días y ante exposición |
| `api-secreto` | Secret de Kubernetes | pods | `kubectl create secret … \| kubectl apply` + `rollout restart` | 90 días y ante exposición |
| `DEEPSEEK_API_KEY` | `wp-config.php` | mu-plugin de chat | revocar y emitir nueva en el panel | 90 días; inmediato si fue público |
| Sales de WordPress | `wp-config.php` | sesiones | regenerar en WordPress (invalida sesiones) | solo ante incidente |

### 4.3 ¿Por qué borrar el archivo en un commit posterior no arregla nada?

Porque Git no borra: agrega. El commit que contenía el archivo sigue alcanzable
por hash y cualquiera con acceso al repo lo recupera con `git show` o clonando el
historial completo; borrar después deja la credencial en todos los commits
anteriores (**Evidencia 14**). El orden correcto es **revocar y rotar primero**,
revisar los accesos hechos con el secreto y solo después limpiar el historial con
`git filter-repo`. Además, `base64` no es cifrado: cualquiera lo decodifica con
`base64 -d`; un `Secret` de Kubernetes es base64 en `etcd` y requiere cifrado en
reposo, RBAC mínimo o una bóveda externa (**Evidencia 14**).

---

## 5. Cadena de suministro (Pasos 6 y 8)

### 5.1 SBOM

El pipeline genera el SBOM CycloneDX `sbom.cdx.json` y se **cuenta** su contenido.
El SBOM tiene **174 componentes** (**Evidencia 15**) y se re-escanea con
`trivy sbom` (**Evidencia 16**). La dependencia **directa** es una sola (la imagen
base `php:8.3-cli-bookworm`); el resto de los 174 son **transitivas** que arrastra
esa base. Por eso el servicio no declara `composer`: no tiene dependencias de
terceros propias (**Evidencia 15**).

### 5.2 El caso Trivy 2026 y qué cambió en el pipeline

La imagen base arrastraba CVEs HIGH/CRITICAL con parche; Trivy image los detectó
(**7 CVEs**, **Evidencia 10**) y se corrigieron actualizando paquetes en la
construcción (**Evidencia 11**). Para reducir el riesgo de cadena de suministro
(el caso de una versión de acción recién publicada y comprometida, CVE-2026-33634)
el pipeline cambió de dos formas (**Evidencia 20**): (1) todas las `uses:` se
fijan por **SHA de 40 caracteres**, no por tag, y la imagen base se fija por
**digest** `@sha256:`; (2) Dependabot espera **7 días de cooldown** antes de
proponer una versión nueva (**Evidencia 10**). Dependabot corre semanal para
`github-actions` y `docker`; no se declara `composer` (**Evidencia 15**).

---

## 6. Políticas como código (Paso 7)

Hay dos políticas Rego versionadas, con reglas `deny` y comentario de riesgo
(**Evidencia 17/18/19**).

**`policy/docker/dockerfile.rego`** (6 reglas): etiqueta de versión fija,
prohibido `:latest`, `USER` presente y distinto de root, `USER` numérico
`>= 1000` (**regla propia**) y `HEALTHCHECK` obligatorio (**regla propia**).
**`policy/k8s/deployment.rego`** (6 reglas): `resources.limits`,
`readinessProbe`, `runAsNonRoot: true`, `replicas >= 2` y
`automountServiceAccountToken: false` (**regla propia**).

Resultados reales:

| Objetivo | Verde | Violación provocada |
| --- | --- | --- |
| `servicio/Dockerfile` | **6/6** (**Evidencia 18**) | **3 fallos** (`:latest`, sin `USER`, sin `HEALTHCHECK`) (**Evidencia 17**) |
| `k8s/` | **12/12** (**Evidencia 19/22**) | **5 fallos** (réplicas, probes, límites, runAsNonRoot, token de servicio) (**Evidencia 19**) |

Una política **versionada** gana a un checklist porque se ejecuta en cada push,
no depende de que alguien recuerde revisar, y su violación **rompe el pipeline**
en vez de quedar en un comentario. La regla propia
`automountServiceAccountToken: false` demuestra el punto: es una decisión de
seguridad del equipo que se volvió obligatoria y verificable
(**Evidencia 19**).

---

## 7. Kubernetes (Pasos 9–12)

### 7.1 Despliegue

Clúster kind `devsecops`, un nodo control-plane, NodePort 30080 → `localhost:8080`
(**Evidencia 21**). El Deployment tiene `replicas: 2`, `app: sistema-api`, imagen
`sistema-api:1.0` con `imagePullPolicy: IfNotPresent`, `API_KEY` desde
`secretKeyRef` (`api-secreto`), probes readiness y liveness a `/health:8000`,
requests/limits, `securityContext` de contenedor (`runAsNonRoot`,
`allowPrivilegeEscalation: false`, `readOnlyRootFilesystem: true`,
`capabilities.drop: [ALL]`) y de pod (`runAsUser/runAsGroup/fsGroup: 10001`,
`seccompProfile: RuntimeDefault`), `automountServiceAccountToken: false`,
`emptyDir` en `/tmp` y rolling update `maxUnavailable: 0` / `maxSurge: 1`
(**Evidencia 22**). El Servicio es `NodePort` (`port: 80`, `targetPort: 8000`,
`nodePort: 30080`). Tras aplicar, quedan **2 pods en 2/2** `Running` y las tres
pruebas de humo responden 200/401/200 (**Evidencia 22–23**).

### 7.2 Tabla de resiliencia

Datos reales de **Evidencia 24–27**.

| Falla | Qué hizo Kubernetes | Peticiones fallidas |
| --- | --- | --- |
| Pod eliminado | Lo reemplazó y el Service sostuvo el tráfico | **0 de 200** (**Evidencia 24/27**) |
| Imagen inexistente (`:no-existe`) | Los pods nuevos fallaron, luego `rollout undo` volvió a `:1.0` | **0 de 142** (**Evidencia 25/26/27**) |

Tiempo de recuperación: **no cronometrado en la evidencia**; se registró la
disponibilidad (peticiones fallidas), no el reloj.

### 7.3 Escalado y reparto real

Se escaló a **5 réplicas** y se enviaron **30 peticiones**; el reparto por
`instancia` fue **6 / 3 / 8 / 6 / 7** (suma 30), es decir el Service balanceó
entre los cinco pods (**Evidencia 28**). Luego se volvió a **2 réplicas**
(**Evidencia 29**).

### 7.4 Observabilidad y alertas

Los logs son JSON a stdout con `ts`, `nivel`, `mensaje`, `ruta`, `codigo` e
`instancia`; el evento **401 provocado** aparece por cada pod afectado
(**Evidencia 30**). Las métricas `peticiones_total` se publican por **ruta** y
**código** (**Evidencia 31**). Las **2 alertas** de la sección 9 se entregan
**solo diseñadas** (umbral y condición), no implementadas (**Evidencia 33**).
Las **trazas** con OpenTelemetry se explican con un **diagrama**, no se
implementan (**Evidencia 32**).

---

## 8. Análisis arquitectónico (Paso 13)

### 8.1 Antes / después

| Antes | Después |
| --- | --- |
| WordPress monolítico con ~19 plugins y MySQL | Un servicio PHP de solo lectura, contenedor endurecido, con datos ficticios |
| Secretos en `wp-config.php` | Secretos por entorno / GitHub Secrets / Secret de K8s (**Evidencia 13**) |
| Sin controles automáticos | Pipeline de 2 jobs con gitleaks, Semgrep, Trivy, Conftest y humo (**Evidencia 11**) |
| Sin despliegue reproducible | Deployment de 2 réplicas en kind con sondas y límites (**Evidencia 22**) |

Esto **no** es una migración completa de COVE: es la extracción de **un módulo**
(sección 1.3).

### 8.2 Dos microservicios candidatos

1. **Carrito / pedidos.** API sugerida: `POST /api/carrito`, `POST /api/pedido`,
   `GET /api/pedido/{id}`. Datos: tablas de pedidos y líneas (hoy en MySQL).
   Riesgos nuevos: consistencia transaccional entre servicios, idempotencia de
   pagos, y datos sensibles de pago (alcance PCI).
2. **Chat IA / recomendaciones.** API sugerida: `POST /api/chat` (ya existe el
   módulo `cove-ai-chat`). Datos: catálogo (lectura) y contexto de sesión.
   Riesgos nuevos: costo y abuso de la API externa, dependencia de un tercero,
   latencia y fuga de datos en prompts.

### 8.3 Tres decisiones justificadas

1. **Extraer solo el catálogo de solo lectura** en lugar de WordPress completo:
   elimina estado compartido, permite escalar sin transacciones y usa datos
   ficticios (**Evidencia 02**).
2. **Políticas como código (Rego) dentro del CI**: la seguridad pasa de checklist
   a control ejecutable que rompe el build (**Evidencia 17/18/19**).
3. **Usuario numérico 10001 + rootfs de solo lectura + `cap_drop: ALL`**: reduce
   el impacto de una intrusión en el contenedor (**Evidencia 06/22**).

### 8.4 Tres riesgos pendientes

1. **CVEs de la imagen base**: aparecen de forma continua; requiere re-escaneo
   programado y actualización por digest (**Evidencia 10/15**).
2. **SQLite sin estado compartido**: cada pod tiene su propia copia del archivo;
   sirve para lectura, no para escritura multi-réplica. Un carrito real exigiría
   una base con estado compartido.
3. **Secretos y observabilidad**: el `Secret` de K8s es base64 sin cifrado en
   reposo probado; `/metrics` queda abierto; y las alertas/trazas están **solo
   diseñadas**, no implementadas (**Evidencia 31/32/33**).

---

## 9. Alertas diseñadas (solo diseño, Evidencia 33)

| Alerta | Condición / umbral | Acción |
| --- | --- | --- |
| Tasa de 401 alta | `peticiones_total{codigo="401"}` > 50 en 5 min | Posible fuerza bruta o clave mal rotada; revisar logs y origen |
| Errores 5xx | `peticiones_total{codigo=~"5.."}` > 5 en 5 min | Revisar pod (logs JSON) y salud del servicio |

Estas alertas **no están implementadas** (no hay Prometheus/Alertmanager en el
laboratorio); son una propuesta con umbral.

---

## 10. Conclusiones

El laboratorio extrajo un módulo de COVE y lo convirtió en un servicio PHP
desplegable con datos ficticios, contenedor endurecido y despliegue reproducible
en Kubernetes (**Evidencia 02/06/22**). Se demostró el ciclo DevSecOps completo
con datos reales: el pipeline falló por hallazgos verdaderos y luego quedó verde
(**Evidencia 10/11**), gitleaks detectó una fuga provocada en 9 segundos
(**Evidencia 12**), las políticas Rego pasan en verde y fallan al violarlas
(**Evidencia 17/18/19**), y el clúster sostuvo el tráfico sin peticiones fallidas
al eliminar un pod (**0/200**) y al desplegar una imagen inexistente con rollback
(**0/142**), además de balancear 30 peticiones entre 5 réplicas
(**6/3/8/6/7**) (**Evidencia 24–28**).

Queda claro también el límite: no se migró WordPress, no se afirma compatibilidad
total Docker/Podman, y varias piezas están solo diseñadas o no verificadas.

### 10.1 Lo que NO se hizo (explícito)

- **`podman compose`**: no se probó con un proveedor compatible (**Evidencia 09**).
- **Modo rootful de Podman**: no se probó `podman machine set --rootful`
  (**Evidencia 09**).
- **OpenTelemetry / trazas**: solo se explican con un diagrama, **no
  implementadas** (**Evidencia 32**).
- **Alertas**: solo **diseñadas** con umbral, **no implementadas**
  (**Evidencia 33**).
- **Carga de la imagen Podman en kind** (`podman save` + `kind load
  image-archive`): **no ejecutada** (**Evidencia 09**).
- **Defensa oral, capturas y push/PR**: tarea de Joan, no del agente
  (**Evidencia 00**).

---

## Anexo — Índice de evidencias citadas

| Evidencia | Tema |
| --- | --- |
| 01 | Inventario de secretos y copia del código propio |
| 02 | Estructura del repo, servicio PHP y seed |
| 03 | gitleaks sobre `sistema/` (cero hallazgos) |
| 04 | Servicio local: health/401/200, métricas y logs |
| 05 | Docker Compose, build y pruebas |
| 06 | `docker inspect`: UID 10001, read-only, cap_drop |
| 07 | `podman info`: rootless |
| 08 | Imagen Podman (554 MB) y contenedor en 8001 |
| 09 | Podman logs, comparación y límites (no probado) |
| 10 | Pipeline rojo: 9 refs mutables, 2 cooldown, 7 CVEs |
| 11 | Pipeline verde (2 jobs) + fallas provocadas |
| 12 | Fuga provocada detectada por gitleaks (9 s, 1 leak) |
| 13 | GitHub Secrets y mapa por entorno |
| 14 | Tabla de rotación y razones de historial/base64 |
| 15 | SBOM: 174 componentes y dependencias |
| 16 | `trivy sbom` |
| 17 | Conftest rojo Dockerfile (3 fallos) |
| 18 | Conftest verde Dockerfile (6/6) |
| 19 | Conftest k8s: regla propia (5 fallos / 12/12) |
| 20 | SHA de acciones y digest de imagen |
| 21–23 | Clúster kind, Secret, Deployment 2/2 y humo |
| 24–27 | Resiliencia: pod eliminado (0/200), imagen inexistente (0/142), rollback |
| 28–29 | Escalado a 5 (6/3/8/6/7 de 30) y regreso a 2 |
| 30–31 | Logs JSON con 401 por pod y `peticiones_total` |
| 32–33 | Trazas (diagrama) y alertas (solo diseño) |
