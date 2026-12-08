<?php
/**
 * Contadores de metricas persistidos en sys_get_temp_dir()/metrics.json.
 *
 * Formato Prometheus:
 *   peticiones_total{ruta="/api/resumen",codigo="200"} 3
 */

declare(strict_types=1);

function metrics_path(): string
{
    return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'metrics.json';
}

/**
 * Escapa un valor de etiqueta Prometheus.
 */
function metrics_escape(string $valor): string
{
    return str_replace(
        ["\\", "\"", "\n"],
        ["\\\\", "\\\"", "\\n"],
        $valor
    );
}

/**
 * Incrementa el contador de (ruta, codigo). Usa bloqueo de archivo.
 */
function metrics_bump(string $ruta, int $codigo): void
{
    $archivo = metrics_path();
    $fh = @fopen($archivo, 'c+');
    if ($fh === false) {
        return;
    }

    if (!flock($fh, LOCK_EX)) {
        fclose($fh);
        return;
    }

    $crudo = stream_get_contents($fh);
    $datos = json_decode(is_string($crudo) ? $crudo : '', true);
    if (!is_array($datos)) {
        $datos = [];
    }

    $claveCodigo = (string) $codigo;
    if (!isset($datos[$ruta]) || !is_array($datos[$ruta])) {
        $datos[$ruta] = [];
    }
    $datos[$ruta][$claveCodigo] = (int) ($datos[$ruta][$claveCodigo] ?? 0) + 1;

    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, (string) json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
}

/**
 * Renderiza todos los contadores en formato de texto Prometheus.
 */
function metrics_render(): string
{
    $archivo = metrics_path();
    $datos = [];
    if (is_file($archivo)) {
        $crudo = @file_get_contents($archivo);
        $decodificado = json_decode(is_string($crudo) ? $crudo : '', true);
        if (is_array($decodificado)) {
            $datos = $decodificado;
        }
    }

    $lineas = [
        '# HELP peticiones_total Total de peticiones por ruta y codigo.',
        '# TYPE peticiones_total counter',
    ];

    ksort($datos);
    foreach ($datos as $ruta => $codigos) {
        if (!is_array($codigos)) {
            continue;
        }
        ksort($codigos);
        foreach ($codigos as $codigo => $valor) {
            $lineas[] = sprintf(
                'peticiones_total{ruta="%s",codigo="%s"} %d',
                metrics_escape((string) $ruta),
                metrics_escape((string) $codigo),
                (int) $valor
            );
        }
    }

    return implode("\n", $lineas) . "\n";
}
