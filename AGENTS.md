# AGENTS.md — LAB-TE2-03 DevSecOps sobre COVE

## Qué es este repo

Laboratorio de Tópicos Especiales 2 (UTP): aplicar DevSecOps y cloud-native al
sistema propio (COVE, tienda WooCommerce en Laragon). El laboratorio NO migra la
tienda: extrae **un módulo** y lo convierte en un servicio desplegable, y aplica
seguridad automatizada al repositorio completo.

- Ruta elegida: **A** (el sistema corre en Linux porque es PHP).
- Componente desplegable: consulta de catálogo de COVE, reescrito como servicio
  PHP CLI independiente, con datos **ficticios**.
- Estudiante: Joan Soto (2-754-176), grupo 6GS141. Trabajo **individual**.

## Stack

| Capa | Tecnología |
| --- | --- |
| Servicio | PHP 8.3 CLI (`C:/laragon/bin/php/php-8.3.33-Win32-vs16-x64/php.exe` — ZTS, no está en PATH), servidor embebido `php -S` |
| Datos | SQLite (`seed/sistema.db`), solo productos ficticios |
| Contenedor | Docker (ruta base) + Podman (comparación obligatoria) |
| IaC | Docker Compose + manifiestos Kubernetes |
| Clúster | kind (Kubernetes en Docker) |
| CI | GitHub Actions (2 jobs) |
| Políticas | Open Policy Agent / Rego vía Conftest |

## Estructura obligatoria (la exige el enunciado)

```
sistema/                  copia del código propio de COVE (mu-plugin + docs)
servicio/                 componente desplegable
  app/main.php            aplicacion (router + endpoints)
  app/                  funciones auxiliares
  seed/sistema.db         SQLite con productos ficticios
  Dockerfile
  docker-compose.yml
  .dockerignore
  .env.example
k8s/                      deployment.yaml, service.yaml
policy/docker/            dockerfile.rego
policy/k8s/               deployment.rego
.github/workflows/        devsecops.yml
.github/                  dependabot.yml
docs/evidencias/          una nota por evidencia (ND-evidencia.md)
kind-config.yaml
README.md
.gitignore
```

## Reglas para los agentes

1. **No hagas `git commit` ni `git push`.** Joan revisa y commitea.
2. **No inventes evidencias.** Si algo no se ejecutó, escribe "PENDIENTE" en la
   nota de evidencia, nunca una salida inventada.
3. **Datos ficticios siempre.** Nunca datos reales de clientes, pedidos ni
   correos de COVE. Productos inventados con precios de mentira.
4. **Ningún secreto real** en ningún archivo. Usa `cambie-este-valor` como
   placeholder.
5. **No toques `sistema/`** salvo la tarea que lo pida explícitamente: es copia
   del código original y su valor es evidenciar el escaneo.
6. **Frontera de archivos:** cada tarea lista los archivos que puede tocar. Si
   necesita otro, para y avisa.

## División de trabajo

| Quién | Qué |
| --- | --- |
| Agente (Orca) | Escribir código, YAML, Rego, Dockerfile, borradores del informe |
| Joan (manual) | Encender Docker Desktop, instalar Podman/kind, crear repo en GitHub, correr pruebas, **tomar capturas**, defensa |

Un agente no puede tomar capturas de pantalla ni operar la UI de GitHub. Cuando
una tarea requiera evidencia visual, el agente escribe el comando exacto y el
resultado esperado en `docs/evidencias/` y Joan lo ejecuta y captura.
