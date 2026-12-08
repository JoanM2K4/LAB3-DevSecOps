# sistema/ — copia del código propio de COVE

Esta carpeta es una **copia de solo lectura** del código propio de la tienda COVE
que se usa como material de evidencia para el análisis DevSecOps. No se ejecuta
aquí: el servicio desplegable vive en `../servicio/`.

## Qué se copió

Desde `C:\laragon\www\COVE`:

- `wp-content/mu-plugins/cove-ai-chat.php` — cargador del mu-plugin.
- `wp-content/mu-plugins/cove-ai-chat/` — módulo completo de chat IA con function
  calling sobre WooCommerce (`00-config.php` … `60-widget.php`, más `assets/` y
  `content/`).

Se conserva la ruta relativa original (`wp-content/mu-plugins/...`) para que el
escaneo de seguridad vea los archivos tal como están en producción.

## Qué NO se copió y por qué

| Excluido | Motivo |
| --- | --- |
| Núcleo de WordPress (`wp-admin/`, `wp-includes/`, `wp-*.php`) | No es código propio; solo aportaría ruido al escaneo. |
| `wp-config.php` | Contiene **secretos reales** (`DEEPSEEK_API_KEY`, claves/sales de autenticación, credenciales de BD). Nunca se versiona. |
| `wp-content/uploads/` | Archivos subidos por usuarios; posible información personal. |
| `wp-content/plugins/` (terceros, ~19 plugins) | Código de terceros, no propio. |
| Base de datos MySQL `COVE` | Datos reales de catálogo, pedidos y clientes. El servicio usa un SQLite ficticio. |

**Regla:** aquí solo entra código propio y sin secretos. El hallazgo de secretos
en `wp-config.php` se documenta en `../docs/evidencias/01-inventario.md`, sin
copiar los valores.
