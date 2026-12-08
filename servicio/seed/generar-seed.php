<?php
/**
 * Genera servicio/seed/sistema.db con 12 productos ficticios de outdoor.
 *
 * Ejecutable sin argumentos:
 *   php seed/generar-seed.php
 *
 * No usa datos reales de COVE: nombres, precios y stock son inventados.
 */

declare(strict_types=1);

$dbPath = __DIR__ . '/sistema.db';

if (is_file($dbPath)) {
    unlink($dbPath);
}

$db = new SQLite3($dbPath);
$db->enableExceptions(true);

$db->exec(
    'CREATE TABLE productos (
        id        INTEGER PRIMARY KEY,
        nombre    TEXT    NOT NULL,
        precio    REAL    NOT NULL,
        categoria TEXT    NOT NULL,
        stock     INTEGER NOT NULL
    )'
);

$productos = [
    ['Mochila Cumbre 45L',          89.90, 'mochilas',   14],
    ['Mochila Sendero 25L',         54.50, 'mochilas',   22],
    ['Mochila Expedicion 70L',     129.00, 'mochilas',    8],
    ['Carpa Refugio 2P',           149.99, 'carpas',      6],
    ['Carpa Bivac 1P',              95.00, 'carpas',     10],
    ['Carpa Familiar 4P',          219.00, 'carpas',      4],
    ['Linterna Frontal Bruma',      24.90, 'linternas',  40],
    ['Linterna Tactica Penumbra',   39.50, 'linternas',  18],
    ['Linterna Solar Aurora',       32.00, 'linternas',  25],
    ['Bastones de Trekking Roca',   45.00, 'accesorios', 16],
    ['Cantimplora Acero Vertiente', 19.90, 'accesorios', 33],
    ['Botiquin Bosque Compacto',    27.50, 'accesorios', 12],
];

$stmt = $db->prepare(
    'INSERT INTO productos (id, nombre, precio, categoria, stock) VALUES (:id, :nombre, :precio, :categoria, :stock)'
);

$db->exec('BEGIN');
foreach ($productos as $i => $p) {
    $stmt->bindValue(':id', $i + 1, SQLITE3_INTEGER);
    $stmt->bindValue(':nombre', $p[0], SQLITE3_TEXT);
    $stmt->bindValue(':precio', $p[1], SQLITE3_FLOAT);
    $stmt->bindValue(':categoria', $p[2], SQLITE3_TEXT);
    $stmt->bindValue(':stock', $p[3], SQLITE3_INTEGER);
    $stmt->execute();
    $stmt->reset();
}
$db->exec('COMMIT');

$total = (int) $db->querySingle('SELECT COUNT(*) FROM productos');
$db->close();

echo "sistema.db generado en {$dbPath}\n";
echo "productos insertados: {$total}\n";
