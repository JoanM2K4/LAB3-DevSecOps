<?php
/**
 * Nombre de la instancia y logs estructurados en JSON a stdout.
 */

declare(strict_types=1);

/**
 * Hostname del proceso; identifica la instancia que atendio la peticion.
 */
function instancia_actual(): string
{
    $host = gethostname();

    return is_string($host) && $host !== '' ? $host : 'desconocido';
}

/**
 * Escribe una linea JSON a stdout con el formato exigido:
 * ts, nivel, mensaje, ruta, codigo, instancia.
 */
function log_json(string $nivel, string $mensaje, string $ruta, int $codigo): void
{
    $linea = [
        'ts'        => gmdate('c'),
        'nivel'     => $nivel,
        'mensaje'   => $mensaje,
        'ruta'      => $ruta,
        'codigo'    => $codigo,
        'instancia' => instancia_actual(),
    ];

    $json = json_encode($linea, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        $json = '{"nivel":"error","mensaje":"no se pudo serializar el log"}';
    }

    $salida = defined('STDOUT') ? STDOUT : fopen('php://stdout', 'w');
    if ($salida !== false) {
        fwrite($salida, $json . PHP_EOL);
    }
}
