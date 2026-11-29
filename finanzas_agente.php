<?php
/**
 * (JSON) Agente financiero · CRM SMED (v2.0.0)
 * POST  op=reporte|pregunta · mes=YYYY-MM · pregunta · historial (JSON)
 * Responde {ok, html, texto} o {ok:false, error}.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/agente.php';

header('Content-Type: application/json; charset=utf-8');
$json = function (array $d, int $code = 200): void {
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
};

if (!usuarioActual()) $json(['ok' => false, 'error' => 'Tu sesion expiro. Vuelve a entrar.'], 401);
if (!puede('finanzas')) $json(['ok' => false, 'error' => 'No tienes permiso para Control de Gastos.'], 403);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $json(['ok' => false, 'error' => 'Metodo no permitido.'], 405);
if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['_csrf'] ?? '')) {
    $json(['ok' => false, 'error' => 'Token de seguridad invalido. Recarga la pagina.'], 419);
}

$tipo = ($_POST['op'] ?? '') === 'reporte' ? 'reporte' : 'pregunta';
$mes = mesValido($_POST['mes'] ?? null);
$pregunta = trim((string)($_POST['pregunta'] ?? ''));
$historial = json_decode((string)($_POST['historial'] ?? '[]'), true);
if (!is_array($historial)) $historial = [];

if ($tipo === 'pregunta' && $pregunta === '') {
    $json(['ok' => false, 'error' => 'Escribe una pregunta.'], 422);
}

try {
    $texto = groqChat(agenteMensajes($mes, $tipo, $pregunta, $historial));
} catch (RuntimeException $e) {
    $json(['ok' => false, 'error' => $e->getMessage()], 502);
}

agenteGuardar($mes, $tipo, $tipo === 'pregunta' ? $pregunta : null, $texto);
registrarLog('consulta_ia', 'movimiento', null,
    $tipo === 'reporte' ? "Reporte del agente financiero ($mes)" : 'Pregunta al agente: ' . mb_substr($pregunta, 0, 200));

$json(['ok' => true, 'texto' => $texto, 'html' => mdSeguro($texto)]);
