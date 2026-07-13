<?php
/**
 * Descartar avisos de la campanita. Responde JSON.
 *
 * El descarte es POR USUARIO y guarda una "firma" del aviso (estado + fecha de
 * renovacion). Si la situacion cambia —por ejemplo, un cliente que "renueva
 * pronto" pasa a "en mora"— la firma cambia y el aviso VUELVE a aparecer.
 * Descartar es quitarlo de en medio, no borrar la deuda.
 */
require __DIR__ . '/includes/bootstrap.php';
requireLogin();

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

$usuarioId = (int) usuarioActual()['id'];
$todos = ($_POST['todos'] ?? '') === '1';
$sid   = (int)($_POST['id'] ?? 0);

// Solo se pueden descartar avisos que EXISTEN ahora mismo.
$avisos = avisosSuscripciones(30);
if (!$todos) {
    $avisos = array_values(array_filter($avisos, fn($a) => (int)$a['id'] === $sid));
    if (!$avisos) {
        json(['ok' => false, 'error' => 'Ese aviso ya no esta.'], 404);
    }
}

$ins = db()->prepare(
    'INSERT INTO avisos_ocultos (usuario_id, suscripcion_id, firma) VALUES (?,?,?)
     ON DUPLICATE KEY UPDATE firma = VALUES(firma), creado_en = NOW()'
);
foreach ($avisos as $a) {
    $ins->execute([$usuarioId, (int)$a['id'], firmaAviso($a)]);
}

$restantes = count(avisosSuscripciones(30));
json(['ok' => true, 'descartados' => count($avisos), 'restantes' => $restantes]);
