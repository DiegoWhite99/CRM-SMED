<?php
/**
 * Alta rapida de un asunto (desde el formulario de cotizacion).
 * Responde JSON. Lo llama el boton "+ Guardar" que hay junto al campo
 * "No esta en la lista?" — asi el asunto queda en la lista al instante,
 * sin tener que guardar antes toda la cotizacion.
 */
require __DIR__ . '/includes/bootstrap.php';
requireRol('admin', 'gerencia');

header('Content-Type: application/json; charset=utf-8');

/** Responde y termina. */
function json(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json(['ok' => false, 'error' => 'Metodo no permitido.'], 405);
}

// Mismo token CSRF que el resto de formularios.
if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['_csrf'] ?? '')) {
    json(['ok' => false, 'error' => 'Token de seguridad invalido. Recarga la pagina.'], 419);
}

$nombre = trim($_POST['nombre'] ?? '');
if ($nombre === '') {
    json(['ok' => false, 'error' => 'Escribe un nombre para el asunto.'], 422);
}
if (mb_strlen($nombre) > 120) {
    json(['ok' => false, 'error' => 'El nombre es demasiado largo (max. 120).'], 422);
}

// Si ya existe con ese nombre, se reutiliza (no se duplica).
$st = db()->prepare('SELECT id, nombre, activo, archivado_en FROM asuntos WHERE nombre = ?');
$st->execute([$nombre]);
if ($ya = $st->fetch()) {
    if ($ya['archivado_en']) {  // estaba archivado: vuelve a la lista
        restaurar('asunto', (int)$ya['id']);
    }
    if (!$ya['activo']) {  // estaba desactivado: se reactiva
        db()->prepare('UPDATE asuntos SET activo=1 WHERE id=?')->execute([$ya['id']]);
    }
    json(['ok' => true, 'id' => (int)$ya['id'], 'nombre' => $ya['nombre'], 'nuevo' => false]);
}

try {
    db()->prepare('INSERT INTO asuntos (nombre, activo, orden) VALUES (?, 1, 99)')->execute([$nombre]);
    $id = (int)db()->lastInsertId();
    registrarLog('crear', 'asunto', $id, $nombre . ' (creado desde una cotizacion)');
    json(['ok' => true, 'id' => $id, 'nombre' => $nombre, 'nuevo' => true]);
} catch (PDOException $e) {
    json(['ok' => false, 'error' => 'No se pudo guardar el asunto.'], 500);
}
