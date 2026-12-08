<?php
/**
 * Acceso a SQLite en modo solo lectura.
 *
 * DB_PATH puede venir por entorno (contenedor: /data/sistema.db). En local,
 * si no esta definida, se usa servicio/seed/sistema.db.
 */

declare(strict_types=1);

function db_path(): string
{
    $env = getenv('DB_PATH');
    if (is_string($env) && $env !== '') {
        return $env;
    }

    $enContenedor = '/data/sistema.db';
    if (is_file($enContenedor)) {
        return $enContenedor;
    }

    return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'seed' . DIRECTORY_SEPARATOR . 'sistema.db';
}

/**
 * Abre la base en modo SOLO LECTURA.
 *
 * @throws RuntimeException si el archivo no existe o no se puede abrir.
 */
function abrir_db(): SQLite3
{
    $ruta = db_path();
    if (!is_file($ruta)) {
        throw new RuntimeException('No existe la base de datos en ' . $ruta);
    }

    $db = new SQLite3($ruta, SQLITE3_OPEN_READONLY);
    $db->enableExceptions(true);
    $db->busyTimeout(2000);

    return $db;
}

function contar_productos(SQLite3 $db): int
{
    return (int) $db->querySingle('SELECT COUNT(*) FROM productos');
}

/**
 * @return list<array{id:int,nombre:string,precio:float,categoria:string,stock:int}>
 */
function listar_productos(SQLite3 $db, string $categoria = ''): array
{
    $sql = 'SELECT id, nombre, precio, categoria, stock FROM productos';
    if ($categoria !== '') {
        $sql .= ' WHERE lower(categoria) = lower(:categoria)';
    }
    $sql .= ' ORDER BY id';

    $stmt = $db->prepare($sql);
    if ($categoria !== '') {
        $stmt->bindValue(':categoria', $categoria, SQLITE3_TEXT);
    }

    $resultado = $stmt->execute();
    $productos = [];
    while ($fila = $resultado->fetchArray(SQLITE3_ASSOC)) {
        $productos[] = [
            'id'        => (int) $fila['id'],
            'nombre'    => (string) $fila['nombre'],
            'precio'    => (float) $fila['precio'],
            'categoria' => (string) $fila['categoria'],
            'stock'     => (int) $fila['stock'],
        ];
    }
    $resultado->finalize();
    $stmt->close();

    return $productos;
}
