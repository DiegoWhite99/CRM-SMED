<?php
/**
 * Archivado rapido de un asunto (desde el formulario de cotizacion). v2: ya no se borra.
 * Responde JSON. Lo llama el boton "Eliminar" que hay junto al desplegable.
 *
 * Las cotizaciones que usaban el asunto NO se tocan: conservan su texto
 * (columna `asunto`) y solo pierden la FK (`asunto_id` -> NULL, por el
 * ON DELETE SET NULL). Los items asociados al asunto si se borran (CASCADE).
 */
require __DIR__ . '/includes/bootstrap.php';
requireRol('admin');   // solo admin elimina, como en el resto del CRM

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

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    json(['ok' => false, 'error' => 'Elige un asunto de la lista.'], 422);
}

$st = db()->prepare('SELECT nombre FROM asuntos WHERE id = ? AND archivado_en IS NULL');
$st->execute([$id]);
$nombre = $st->fetchColumn();
if ($nombre === false) {
    json(['ok' => false, 'error' => 'Ese asunto ya no existe.'], 404);
}

// Cuantas cotizaciones lo usaban (solo para informar).
$stU = db()->prepare('SELECT COUNT(*) FROM cotizaciones WHERE asunto_id = ?');
$stU->execute([$id]);
$usos = (int)$stU->fetchColumn();

try {
    // v2: nada se borra. El asunto se ARCHIVA: sale del desplegable, conserva su catalogo
    // y las cotizaciones mantienen el enlace. Se restaura desde Archivo.
    archivar('asunto', [$id], $nombre . ($usos ? " (lo usaban $usos documento(s))" : ''));
    json(['ok' => true, 'id' => $id, 'nombre' => $nombre, 'usos' => $usos]);
} catch (PDOException $e) {
    json(['ok' => false, 'error' => 'No se pudo eliminar el asunto.'], 500);
}
