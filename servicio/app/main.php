<?php
/**
 * Servicio de consulta de catalogo (componente desplegable de COVE).
 *
 * Router del servidor embebido. Arranque local:
 *   API_KEY=claveprueba php -S 127.0.0.1:8000 -t . app/main.php
 *
 * Rutas:
 *   GET /health                       publico
 *   GET /api/resumen                  X-API-Key
 *   GET /api/productos?categoria=     X-API-Key
 *   GET /metrics                      publico (Prometheus)
 */

declare(strict_types=1);

require __DIR__ . '/lib/log.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/db.php';
require __DIR__ . '/lib/auth.php';

/**
 * Emite la respuesta: cuenta la metrica, escribe el log JSON y responde.
 */
function responder(
    string $ruta,
    int $codigo,
    string $mensaje,
    string $cuerpo,
    string $tipo = 'application/json; charset=utf-8'
): void {
    metrics_bump($ruta, $codigo);

    $nivel = 'info';
    if ($codigo >= 500) {
        $nivel = 'error';
    } elseif ($codigo >= 400) {
        $nivel = 'warn';
    }
    log_json($nivel, $mensaje, $ruta, $codigo);

    http_response_code($codigo);
    // Cabeceras de seguridad (Eje 4 · OWASP ZAP): quitan la huella del
    // servidor, prohiben que la respuesta se guarde en cache y aplican
    // defensas basicas de navegador sobre un servicio que solo devuelve JSON.
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'");
    header('Content-Type: ' . $tipo);
    echo $cuerpo;
}

function json_cuerpo($dato): string
{
    $json = json_encode($dato, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return $json === false ? '{}' : $json;
}

/**
 * Valida la API key. Devuelve false y ya respondio si no autoriza.
 */
function autorizar(string $ruta): bool
{
    $esperada = api_key_esperada();
    if ($esperada === '') {
        responder(
            $ruta,
            500,
            'API_KEY no configurada en el entorno; no se puede autenticar',
            json_cuerpo(['error' => 'configuracion', 'detalle' => 'Falta la variable de entorno API_KEY'])
        );

        return false;
    }

    if (!clave_valida($esperada, clave_recibida())) {
        responder($ruta, 401, 'clave ausente o invalida', json_cuerpo(['error' => 'no_autorizado']));

        return false;
    }

    return true;
}

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$ruta = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$ruta = is_string($ruta) && $ruta !== '' ? $ruta : '/';
if (strlen($ruta) > 1) {
    $ruta = rtrim($ruta, '/');
}

if ($metodo !== 'GET') {
    header('Allow: GET');
    responder($ruta, 405, 'metodo no permitido', json_cuerpo(['error' => 'metodo_no_permitido']));
    exit;
}

switch ($ruta) {
    case '/health':
        responder($ruta, 200, 'estado del servicio', json_cuerpo(['estado' => 'ok']));
        exit;

    case '/api/resumen':
        if (!autorizar($ruta)) {
            exit;
        }
        try {
            $db = abrir_db();
            $total = contar_productos($db);
            $db->close();
            responder(
                $ruta,
                200,
                'resumen del catalogo',
                json_cuerpo(['total_productos' => $total, 'instancia' => instancia_actual()])
            );
        } catch (Throwable $e) {
            responder(
                $ruta,
                500,
                'fallo de base de datos: ' . $e->getMessage(),
                json_cuerpo(['error' => 'base_de_datos'])
            );
        }
        exit;

    case '/api/productos':
        if (!autorizar($ruta)) {
            exit;
        }
        $categoria = isset($_GET['categoria']) ? trim((string) $_GET['categoria']) : '';
        try {
            $db = abrir_db();
            $productos = listar_productos($db, $categoria);
            $db->close();
            responder($ruta, 200, 'listado de productos', json_cuerpo($productos));
        } catch (Throwable $e) {
            responder(
                $ruta,
                500,
                'fallo de base de datos: ' . $e->getMessage(),
                json_cuerpo(['error' => 'base_de_datos'])
            );
        }
        exit;

    case '/metrics':
        metrics_bump('/metrics', 200);
        $cuerpo = metrics_render();
        log_json('info', 'metricas', '/metrics', 200);
        http_response_code(200);
        header('Content-Type: text/plain; version=0.0.4; charset=utf-8');
        echo $cuerpo;
        exit;

    default:
        responder($ruta, 404, 'ruta no encontrada', json_cuerpo(['error' => 'no_encontrada']));
        exit;
}
