# Evidencia 01 — Inventario de secretos (T01)

- Fecha de ejecución: 2026-12-07
- Origen auditado: `C:\laragon\www\COVE` (WordPress + WooCommerce de COVE)
- Autor: Joan Soto (2-754-176), grupo 6GS141

> **Nota de manejo:** en esta nota los valores de los secretos aparecen como
> `<REDACTADO>`. El comando sí leyó los valores reales, pero **no se copian** al
> repositorio por la regla de "ningún secreto real" del laboratorio. La
> ubicación y el riesgo sí se documentan.

## Qué se inspeccionó

Se revisó `wp-config.php` (único lugar del sistema original con secretos en
claro) y el módulo propio `wp-content/mu-plugins/cove-ai-chat/`.

Comando ejecutado para localizar los `define()` con secretos (salida real con
valores enmascarados):

```powershell
Select-String -Path "C:\laragon\www\COVE\wp-config.php" `
  -Pattern "^\s*define\(\s*'(DEEPSEEK_API_KEY|AUTH_KEY|SECURE_AUTH_KEY|LOGGED_IN_KEY|NONCE_KEY|AUTH_SALT|SECURE_AUTH_SALT|LOGGED_IN_SALT|NONCE_SALT|DB_PASSWORD|DB_USER|DB_NAME|DB_HOST)'," |
  ForEach-Object { ($_.Line -replace ",\s*'[^']*'\s*\)", ", '<REDACTADO>')").Trim() }
```

Salida real:

```
define( 'DB_NAME', '<REDACTADO>');
define( 'DB_USER', '<REDACTADO>');
define( 'DB_PASSWORD', '<REDACTADO>');
define( 'DB_HOST', '<REDACTADO>');
define( 'AUTH_KEY', '<REDACTADO>');
define( 'SECURE_AUTH_KEY', '<REDACTADO>');
define( 'LOGGED_IN_KEY', '<REDACTADO>');
define( 'NONCE_KEY', '<REDACTADO>');
define( 'AUTH_SALT', '<REDACTADO>');
define( 'SECURE_AUTH_SALT', '<REDACTADO>');
define( 'LOGGED_IN_SALT', '<REDACTADO>');
define( 'NONCE_SALT', '<REDACTADO>');
define( 'DEEPSEEK_API_KEY', '<REDACTADO>');
```

## Inventario

| Secreto | Dónde vive hoy | Riesgo | Acción |
| --- | --- | --- | --- |
| `DEEPSEEK_API_KEY` | `wp-config.php` (constante) y también soportado por entorno en `00-config.php` (`cove_ai_key()`) | Costo y abuso de la API de DeepSeek | Rotar; usar solo por entorno / `env_file`; nunca en el repo |
| `AUTH_KEY`, `SECURE_AUTH_KEY`, `LOGGED_IN_KEY`, `NONCE_KEY` | `wp-config.php` en claro | Falsificación de sesión y cookies | Rotar; fuera del repo |
| `AUTH_SALT`, `SECURE_AUTH_SALT`, `LOGGED_IN_SALT`, `NONCE_SALT` | `wp-config.php` en claro | Falsificación de tokens/cookies | Rotar; fuera del repo |
| `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `DB_HOST` | `wp-config.php` (BD local de Laragon) | Acceso a la base de datos | Fuera del repo; por entorno |
| Clave de API del servicio | — (nueva) | Acceso a `/api/*` | `API_KEY` por entorno; valor de prueba `claveprueba` |

## Qué se copió y qué no

Se copió solo el código propio, **sin** `wp-config.php`:

- `sistema/wp-content/mu-plugins/cove-ai-chat.php`
- `sistema/wp-content/mu-plugins/cove-ai-chat/` (10 archivos)

Verificación de que la copia no arrastró el formato del token de DeepSeek:

```powershell
Select-String -Path "sistema\wp-content\mu-plugins\cove-ai-chat\*",`
  "sistema\wp-content\mu-plugins\cove-ai-chat.php" -Pattern "sk-[A-Za-z0-9]{20,}"
```

Salida real:

```
(sin coincidencias)
```

## Pendiente

- Escaneo con **gitleaks** sobre `sistema/`: PENDIENTE (corresponde al pipeline, T03). Se espera que detecte los secretos si se versionara `wp-config.php`; como no se copió, el hallazgo se documenta aquí como inventario del sistema original.
