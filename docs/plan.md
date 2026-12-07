# Plan — LAB-TE2-03 · DevSecOps y Cloud-Native sobre COVE

Documento maestro. Cada tarea de `tasks/` apunta a una sección de aquí; los
agentes leen **solo su sección**, no el documento entero.

---

## 1. Diagnóstico (Paso 1 del enunciado)

### Sistema original

| Componente | Tecnología | Puntos de entrada / dependencias |
| --- | --- | --- |
| Tienda COVE | WordPress + WooCommerce sobre Laragon (PHP 8.3, MySQL) | Tema Blocksy/Kadence, ~19 plugins |
| Módulo propio | `wp-content/mu-plugins/cove-ai-chat/` (PHP 8.1+) | Chat IA con function calling sobre WooCommerce |
| API de terceros | DeepSeek (`DEEPSEEK_API_KEY`) | Cliente HTTP desde `40-deepseek.php` |
| Datos | MySQL `COVE` (Laragon, root sin password en local) | Catálogo, pedidos, clientes |

### Secretos encontrados (inventario)

| Secreto | Dónde vive hoy | Riesgo | Acción |
| --- | --- | --- | --- |
| `DEEPSEEK_API_KEY` | `wp-config.php` / entorno | Costo y abuso de la API | Rotar; solo por entorno |
| `AUTH_KEY`, `SECURE_AUTH_KEY`, `LOGGED_IN_KEY`, `NONCE_KEY` y sales | `wp-config.php` en claro | Falsificación de sesión/cookies | Rotar; nunca al repo |
| `DB_USER` / `DB_PASSWORD` | `wp-config.php` (vacío en local) | Acceso a BD | Fuera del repo, por entorno |

**Esto es material de evidencia, no un problema:** el primer escaneo con gitleaks
sobre `sistema/` va a fallar. Se documenta el hallazgo, se retira, y queda la
evidencia del ciclo detectar → corregir.

### Ruta elegida: A

COVE es PHP sobre Linux-compatible, así que se puede contenerizar. Se elige el
**módulo de consulta de catálogo** porque:

- es de solo lectura (sin estado compartido, escala horizontal sin drama);
- ya existe como módulo separado en el mu-plugin;
- se puede alimentar con datos ficticios sin tocar la base real.

No se conteneriza WordPress completo: eso es una migración, no el laboratorio.

---

## 2. Diseño del componente desplegable (Pasos 2–3)

### Contrato de la API

| Ruta | Auth | Respuesta |
| --- | --- | --- |
| `GET /health` | no | `200 {"estado":"ok"}` |
| `GET /api/resumen` | `X-API-Key` | `200 {"total_productos":N,"instancia":"<host>"}` / `401` |
| `GET /api/productos?categoria=` | `X-API-Key` | `200 [{"id","nombre","precio","categoria","stock"}]` / `401` |
| `GET /metrics` | no | Prometheus text/plain |

Configuración **solo** por variables de entorno: `API_KEY` (obligatoria),
`DB_PATH` (default `/data/sistema.db`).

Reglas de implementación:

- Comparar la clave con `hash_equals()`, nunca con `==`.
- Logs JSON a stdout: `ts`, `nivel`, `mensaje`, `ruta`, `codigo`, `instancia`.
- Contadores de métricas en `/tmp/metrics.json` (tmpfs), no en el filesystem raíz.
- Sin privilegios: corre como UID 10001 dentro del contenedor.

### Base de datos

`servicio/seed/sistema.db` — SQLite, tabla `productos` con ~12 productos
ficticios de outdoor (categorías: mochilas, carpas, linternas, accesorios).
Generado por `servicio/seed/generar-seed.php`, que se versiona para poder
reconstruir el archivo.

### Endurecimiento del contenedor

| Decisión | Riesgo que mitiga |
| --- | --- |
| Imagen base con digest fijo | Deriva de versión y sustitución de tag |
| `USER 10001` | Escalada dentro del contenedor |
| `read_only: true` + `tmpfs /tmp` | Persistencia de un atacante, modificación de código |
| `cap_drop: ALL` | Capacidades innecesarias del kernel |
| `no-new-privileges: true` | Escalada vía setuid |
| Secretos por `env_file`/Secret, no en la imagen | Fuga en el registro de imágenes |
| Datos ficticios en el seed | Exposición de datos personales |

---

## 3. Pipeline (Paso 4)

Dos jobs en `.github/workflows/devsecops.yml`:

**Job `controles-de-codigo`** (bloquea al siguiente si falla)
1. gitleaks — secretos en código e historial
2. Semgrep `p/owasp-top-ten` — SAST
3. Trivy `fs` (vuln, misconfig, HIGH/CRITICAL) — SCA y configuración
4. Conftest — políticas Rego sobre `servicio/Dockerfile` y `k8s/`

**Job `imagen`** (`needs: controles-de-codigo`)
5. `docker build`
6. Trivy `image`
7. Prueba de humo: `/health` 200, `/api/resumen` 401 sin clave y 200 con clave
8. SBOM CycloneDX → artifact `sbom.cdx.json`

`permissions: contents: read` arriba; `API_KEY_CI` solo en el paso de humo.

**Tres fallas provocadas** (ramas separadas, PR cerrado sin fusionar):

| # | Falla | Herramienta que debe detectarla |
| --- | --- | --- |
| 1 | Token falso con formato GitHub en un `.txt` | gitleaks |
| 2 | `replicas: 2` → `1` en el Deployment | Conftest |
| 3 | Dependencia vulnerable declarada en un manifiesto de prueba | Trivy fs |

---

## 4. Secretos y cadena de suministro (Pasos 5–6, 8)

Mapa por entorno:

| Entorno | Dónde vive el secreto |
| --- | --- |
| Local | `.env` ignorado por Git |
| Pipeline | GitHub Secrets (`API_KEY_CI`) |
| Clúster | `Secret` de Kubernetes (`api-secreto`) |

Tabla de rotación: secreto, dónde vive, quién lo usa, cómo se rota, cada cuánto
(propuesta: 90 días y ante exposición; inmediato si el repo fue público).

Suministro: SBOM generado y **contado** (`len(components)`), re-escaneado con
`trivy sbom`, Dependabot semanal para `pip`/`docker`/`github-actions`, y todas
las `uses:` fijadas por SHA de 40 caracteres + imágenes por digest.

---

## 5. Políticas como código (Paso 7)

`policy/docker/dockerfile.rego`: imagen base con etiqueta fija, nada de
`:latest`, `USER` distinto de root y **numérico**.

`policy/k8s/deployment.rego`: `resources.limits`, `readinessProbe`,
`runAsNonRoot: true`, mínimo 2 réplicas, y **regla propia**:
`automountServiceAccountToken: false`.

---

## 6. Kubernetes (Pasos 9–12)

Clúster kind `devsecops`, NodePort 30080 → localhost:8080. Deployment de 2
réplicas con sondas, límites y `securityContext`; `SecurityContext` también a
nivel de pod (KSV-0118). Imagen cargada con `kind load docker-image`.

Pruebas a evidenciar:

| Prueba | Comando | Qué se registra |
| --- | --- | --- |
| Pod eliminado | `kubectl delete pod …` | tiempo de recuperación, peticiones fallidas |
| Imagen inexistente | `kubectl set image … :no-existe` + `rollout undo` | disponibilidad sostenida |
| Escalado | `scale --replicas=5` + 30 peticiones | reparto por `instancia` |

Observabilidad: logs JSON con evento 401 provocado, métricas por pod, trazas
**solo explicadas con diagrama** (OpenTelemetry, no se implementa), y 2 alertas
con umbral.

---

## 7. Entregables

1. Repo GitHub con estructura del Paso 1, permisos de lectura para el docente.
2. Pipeline con captura de ejecución verde + 3 rojas provocadas y corregidas.
3. Capturas de: inventario de secretos, fuga detectada, tabla de rotación.
4. `sbom.cdx.json` + `dependabot.yml` + workflow con SHA/digest.
5. Al menos 3 reglas `.rego` (una propia) con evidencia de violación y corrección.
6. Informe PDF 6–10 páginas: portada, inventario, evidencias y respuestas de los
   Pasos 2–12, diagramas antes/después, microservicios candidatos, decisiones,
   riesgos pendientes, conclusiones.
7. Defensa oral de 10 min: demo en vivo push → pipeline → imagen → clúster.

---

## 8. Orden de ejecución (DAG)

```
T01 repo + servicio + seed        (agente, secuencial)
  └─ T02 Dockerfile + Compose     (agente, mismo worker)
       └─ [Joan: docker build, curl, capturas 01-09]
            └─ T03 pipeline + dependabot      (agente)
                 └─ [Joan: push, fallas 1-3, capturas 10-18]
                      └─ T04 politicas Rego   (agente)
                           └─ [Joan: conftest local, violacion, capturas 15-16]
                                └─ T05 manifiestos k8s   (agente)
                                     └─ [Joan: kind create/load/apply, pasos 9-12, capturas 21-33]
                                          ├─ T06 borrador informe   (agente)
                                          └─ T07 diagramas draw.io  (agente, en paralelo)
```

Solo al final hay paralelismo real (informe + diagramas). Todo lo anterior está
acoplado por los mismos archivos y va en un worker secuencial: dividirlo cuesta
más en conflictos de lo que ahorra.

## 9. Lo que NO hace un agente

- Encender Docker Desktop, instalar Podman/kind.
- Crear el repo en GitHub, configurar Secrets, proteger `main`.
- Tomar capturas de pantalla.
- Fushear los PR, borrar ramas, verificar el resultado real.
- La defensa oral.
