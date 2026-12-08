# 13–14 — Inventario de secretos y tabla de rotación (Pasos 1 y 5)

## Inventario (del sistema original: COVE)

| Secreto | Dónde vive hoy | Quién lo usa | Riesgo si se filtra |
| --- | --- | --- | --- |
| `DEEPSEEK_API_KEY` | `wp-config.php` (constante) | mu-plugin `cove-ai-chat/40-deepseek.php` | Costo económico y abuso de la API a nombre del negocio |
| `AUTH_KEY`, `SECURE_AUTH_KEY`, `LOGGED_IN_KEY`, `NONCE_KEY` y sales | `wp-config.php` en claro | WordPress: cookies de sesión | Falsificación de sesión y de tokens de administrador |
| `DB_USER` / `DB_PASSWORD` | `wp-config.php` (vacío en local) | WordPress → MySQL | Acceso directo a la base de datos del negocio |
| Claves de WooCommerce / pasarela | Panel de WooCommerce (fuera del código) | Checkout | Cobros fraudulentos |

**Ninguno de estos secretos se copió al repositorio.** El módulo que se versiona
en `sistema/` (el mu-plugin) lee `DEEPSEEK_API_KEY` de una constante o del
entorno; no contiene la clave. El escaneo con gitleaks sobre `sistema/` reportó
**cero hallazgos** (Evidencia 03).

## Mapa por entorno (la regla de oro: cada secreto en un solo lugar)

| Entorno | Dónde vive el secreto | Quién lo inyecta |
| --- | --- | --- |
| Local (tu máquina) | `servicio/.env`, ignorado por Git | `docker compose` con `env_file` |
| Pipeline | GitHub Secrets → `API_KEY_CI` | solo el paso de prueba de humo |
| Clúster | `Secret` de Kubernetes → `api-secreto` | `secretKeyRef` en el Deployment |

Ninguna de las tres ubicaciones está en el código ni en la imagen.

## Tabla de rotación

| Secreto | Dónde vive | Quién lo usa | Cómo se rota | Cada cuánto |
| --- | --- | --- | --- | --- |
| `API_KEY` del servicio | `.env` local / `API_KEY_CI` / `api-secreto` | servicio desplegable | Generar clave nueva (`openssl rand -hex 24`), reemplazar en el entorno y reiniciar el contenedor o los pods | 90 días y ante exposición |
| `API_KEY_CI` | GitHub Secrets | paso de humo del pipeline | Nuevo valor en Settings → Secrets; el pipeline lo toma en la corrida siguiente sin tocar el YAML | 90 días y ante exposición |
| `api-secreto` | Secret de Kubernetes | pods del servicio | `kubectl create secret … --dry-run=client -o yaml \| kubectl apply -f -` y `kubectl rollout restart` | 90 días y ante exposición |
| `DEEPSEEK_API_KEY` | `wp-config.php` de COVE | mu-plugin de chat | Revocar en el panel de DeepSeek, emitir una nueva, reemplazar la constante | 90 días; inmediato si estuvo en un repo público |
| Sales de WordPress | `wp-config.php` | sesiones del sitio | Regenerar en la herramienta oficial de WordPress; invalida todas las sesiones activas | solo ante incidente |

## Las dos preguntas del enunciado

**Si el secreto hubiera sido real, ¿por qué borrar el archivo en un commit
posterior no soluciona el problema?**
Porque Git no borra: agrega. El commit que contenía el archivo sigue existiendo,
alcanzable por hash, y cualquiera con acceso al repo puede recuperarlo con
`git show` o clonando el historial completo. Borrar en un commit posterior deja
la credencial en todos los commits anteriores. El procedimiento correcto es:
**revocar y rotar primero** (el valor ya debe considerarse comprometido),
revisar los accesos que se hicieron con él, y solo después limpiar el historial
con `git filter-repo`, avisando a cualquiera que tenga un clon.

**¿Qué significa que `base64` no es cifrado?**
Que no hay clave: cualquiera puede decodificarlo con `base64 -d`. En Kubernetes
el `Secret` es base64 en el `etcd`, así que un acceso al `etcd` o un
`kubectl get secret` con permisos suficientes entrega el valor en claro. Sirve
para transportar binario en YAML, no para proteger. Las alternativas reales son
cifrado en reposo del `etcd`, RBAC mínimo, Sealed Secrets o External Secrets, y
una bóveda externa (Vault).

## Evidencia 12 — la fuga provocada

Rama `prueba-secreto` con un archivo que contiene un token **falso** con formato
de GitHub (`ghp_` + 36 hex), push y pull request. El pipeline debe fallar en el
paso de gitleaks. Se captura el fallo, se cierra el PR **sin fusionar** y se
borra la rama: el valor nunca fue real, y aun así el ciclo
detectar → corregir queda demostrado.

## Fuente

- Enunciado, Pasos 1 y 5.
- `wp-config.php` de `C:\laragon\www\COVE` (inspeccionado, no versionado).
- Salida real de gitleaks sobre `sistema/` (cero hallazgos).
