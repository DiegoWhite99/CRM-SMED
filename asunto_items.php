<?php
/**
 * Guarda el catalogo de un asunto (que servicios/productos lleva).
 * Responde JSON. Lo llama el panel que se abre al crear un asunto nuevo
 * desde el formulario de cotizacion.
 *
 * Reescribe la lista completa: lo que no venga marcado, se borra.
 */
require __DIR__ . '/includes/bootstrap.php';
requireRol('admin', 'gerencia');

header('Content-Type: application/json; charset=utf-8');

function json(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json(['ok' => false, 'error' => 'Metodo no permitido.'], 405);
}
if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['_csrf'] ?? '')) {
    json(['ok' => false, 'error' => 'Token de seguridad invalido. Recarga la pagina.'], 419);
}

$id = (int)($_POST['asunto_id'] ?? 0);
if ($id <= 0) {
    json(['ok' => false, 'error' => 'Falta el asunto.'], 422);
}

$st = db()->prepare('SELECT nombre FROM asuntos WHERE id = ?');
$st->execute([$id]);
$nombre = $st->fetchColumn();
if ($nombre === false) {
    json(['ok' => false, 'error' => 'Ese asunto ya no existe.'], 404);
}

// Solo ids reales y activos: no nos fiamos de lo que llega del navegador.
$servs = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['servicios'] ?? [])))));
$prods = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['productos'] ?? [])))));

$validos = function (array $ids, string $tabla) {
    if (!$ids) return [];
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT id FROM $tabla WHERE id IN ($in) AND activo = 1");
    $st->execute($ids);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
};
$servs = $validos($servs, 'servicios');
$prods = $validos($prods, 'productos');

$pdo = db();
$pdo->beginTransaction();
try {
    $pdo->prepare('DELETE FROM asunto_items WHERE asunto_id = ?')->execute([$id]);

    $insS = $pdo->prepare('INSERT INTO asunto_items (asunto_id, servicio_id) VALUES (?,?)');
    $insP = $pdo->prepare('INSERT INTO asunto_items (asunto_id, producto_id) VALUES (?,?)');
    foreach ($servs as $sid) $insS->execute([$id, $sid]);
    foreach ($prods as $pid) $insP->execute([$id, $pid]);

    $pdo->commit();

    registrarLog('editar', 'asunto', $id,
        "$nombre · catalogo: " . count($servs) . ' servicios, ' . count($prods) . ' productos',
        ['servicios' => $servs, 'productos' => $prods]);

    json(['ok' => true, 'id' => $id, 'nombre' => $nombre, 'serv' => $servs, 'prod' => $prods]);
} catch (PDOException $e) {
    $pdo->rollBack();
    json(['ok' => false, 'error' => 'No se pudo guardar el catalogo.'], 500);
}
