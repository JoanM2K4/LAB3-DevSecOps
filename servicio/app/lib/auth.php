<?php
/**
 * Autenticacion por X-API-Key con comparacion en tiempo constante.
 */

declare(strict_types=1);

function api_key_esperada(): string
{
    $clave = getenv('API_KEY');

    return is_string($clave) ? $clave : '';
}

function clave_recibida(): string
{
    $recibida = $_SERVER['HTTP_X_API_KEY'] ?? '';

    return is_string($recibida) ? $recibida : '';
}

/**
 * Compara con hash_equals(); nunca con ==.
 */
function clave_valida(string $esperada, string $recibida): bool
{
    if ($esperada === '' || $recibida === '') {
        return false;
    }

    return hash_equals($esperada, $recibida);
}
