<?php
/**
 * AGENTE FINANCIERO (Groq)  ·  CRM SMED (v2.0.0)
 *
 * Un "administrador de empresas" virtual que lee los numeros reales del
 * Control de Gastos y da un diagnostico, alertas y recomendaciones.
 * Usa la API de Groq (compatible con OpenAI): config.php -> 'groq'.
 *
 * Privacidad: se envian CIFRAS agregadas, conceptos de gasto y nombres de
 * clientes con ordenes pendientes. Nada de contraseñas ni datos de usuarios.
 */

const GROQ_URL = 'https://api.groq.com/openai/v1/chat/completions';
const GROQ_MODELO_DEFECTO = 'openai/gpt-oss-120b';
/** Si el modelo configurado deja de existir en Groq, se prueban estos en orden. */
const GROQ_MODELOS_RESPALDO = ['openai/gpt-oss-120b', 'openai/gpt-oss-20b', 'qwen/qwen3.8-27b'];

/** Config de Groq ('api_key', 'model') o null si no esta configurado. */
function groqConfig(): ?array
{
    // 1) archivo .env (recomendado)  2) bloque 'groq' de config.php
    if ($k = env('GROQ_API_KEY')) {
        return ['api_key' => $k, 'model' => env('GROQ_MODEL', GROQ_MODELO_DEFECTO)];
    }
    $c = config()['groq'] ?? null;
    if (!is_array($c) || empty($c['api_key']) || str_starts_with((string)$c['api_key'], 'PON_AQUI')) {
        return null;
    }
    return ['api_key' => (string)$c['api_key'], 'model' => (string)($c['model'] ?? GROQ_MODELO_DEFECTO)];
}

/** Instrucciones de sistema: el rol del agente. */
function agentePromptSistema(): string
{
    return <<<TXT
Eres el asesor financiero interno de SMED Technology, una empresa colombiana de tecnologia con tres
pilares: Smed Dev (desarrollo de software), Smed Networks (redes y videovigilancia) y Smed Support
(soporte tecnico). Ademas vende plataformas SaaS por suscripcion (ingreso recurrente, MRR).

Piensas y hablas como un ADMINISTRADOR DE EMPRESAS con experiencia en pymes: flujo de caja,
control de costos fijos y variables, punto de equilibrio, cartera (cuentas por cobrar), margen,
liquidez y priorizacion. Tu trabajo es analizar los datos que te entregan, explicar la situacion
con claridad y GUIAR al equipo con acciones concretas.

Reglas:
- Usa SOLO los datos entregados en el contexto (JSON). Si un dato no esta, dilo; no inventes cifras.
- Moneda: pesos colombianos (COP), sin decimales, con puntos de miles (ej. $1.250.000).
- Responde en español, directo y sin relleno. Usa Markdown simple: titulos con ##, listas con -, **negritas**.
- Recuerda: "base" = dinero que REALMENTE entro (ingresos + ordenes de pago cobradas);
  "proyeccion" = ordenes emitidas aun sin cobrar (cartera); no es dinero en caja.
- Prioriza: primero lo urgente (pagos fijos vencidos, cartera vieja, balance negativo), luego mejoras.
- Cuando recomiendes, di QUE hacer, POR QUE (con la cifra) y CUANDO.
- La fecha de hoy viene en "fecha_hoy". NUNCA propongas fechas anteriores a hoy.
- Gastos fijos: usa "estado" y "proximo_pago"; no digas que algo esta vencido si su estado no lo dice.
- El MRR de las plataformas SaaS es un negocio aparte: es informativo y solo entra a la base si se
  registra como ingreso. No lo sumes a la base.
- Puedes usar tablas Markdown simples cuando ayuden a comparar cifras.
TXT;
}

/** Contexto de datos (JSON) del mes para el agente. */
function agenteContexto(string $mes): array
{
    $d = datosInforme($mes);
    $r = $d['resumen'];
    $cat = [];
    foreach ($r['egresos_por_cat'] as $k => $v) {
        $cat[categoriaLabel($k)] = $v;
    }
    return [
        'mes_analizado' => $d['mes_label'],
        'fecha_hoy' => date('Y-m-d'),
        'resumen_mes' => [
            'base_ingresos_reales' => $r['base'],
            'ingresos_manuales' => $r['base_manual'],
            'ordenes_cobradas' => $r['base_ordenes'],
            'egresos_total' => $r['egresos'],
            'egresos_fijos' => $r['egresos_fijos'],
            'egresos_variables' => $r['egresos_variables'],
            'balance' => $r['balance'],
            'egresos_por_categoria' => $cat,
        ],
        'mes_anterior' => [
            'base' => $d['anterior']['base'],
            'egresos' => $d['anterior']['egresos'],
            'balance' => $d['anterior']['balance'],
        ],
        'variacion_pct' => ['base' => $d['var_base'], 'egresos' => $d['var_egresos']],
        'tendencia_12_meses' => array_map(fn($s) => [
            'mes' => $s['mes'], 'base' => $s['base'], 'egresos' => $s['egresos'],
            'fijos' => $s['fijos'], 'variables' => $s['variables'], 'balance' => $s['balance'],
        ], $d['serie']),
        'cartera_por_cobrar' => [
            'total' => $r['proyeccion'],
            'ordenes' => array_map(fn($o) => [
                'numero' => $o['numero'], 'cliente' => $o['cliente_nombre'],
                'total' => (int)$o['total'], 'dias_pendiente' => (int)$o['dias'],
            ], $d['pendientes']),
        ],
        'gastos_fijos' => array_map(function ($g) {
            $prox = proximoPagoFijo($g);
            return [
                'concepto' => $g['concepto'], 'categoria' => categoriaLabel($g['categoria']),
                'monto' => (int)$g['monto'], 'periodicidad' => $g['periodicidad'], 'dia_pago' => (int)$g['dia_pago'],
                'pagado_en_mes_analizado' => $g['pagado'],
                'estado' => !$g['activo'] ? 'pausado' : ($prox ? $prox['estado'] : 'al dia'),
                'proximo_pago' => $prox['fecha'] ?? null,
            ];
        }, $d['fijos']),
        'top_10_gastos_del_mes' => array_map(fn($m) => [
            'concepto' => $m['concepto'], 'categoria' => categoriaLabel($m['categoria']),
            'tipo' => $m['naturaleza'], 'monto' => (int)$m['monto'], 'fecha' => $m['fecha'],
        ], $d['top_gastos']),
        'saas_mrr_mensual' => $d['mrr'],
    ];
}

/**
 * Llama a Groq. $mensajes = [['role'=>'user'|'assistant','content'=>...], ...]
 * Devuelve el texto de la respuesta o lanza RuntimeException con un mensaje claro.
 */
function groqChat(array $mensajes, float $temperatura = 0.4): string
{
    $cfg = groqConfig();
    if (!$cfg) {
        throw new RuntimeException('El agente no esta configurado: pega tu clave en el archivo .env (GROQ_API_KEY=...).');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('El servidor no tiene la extension curl de PHP.');
    }
    $modelos = array_values(array_unique([$cfg['model'], ...GROQ_MODELOS_RESPALDO]));
    $ultimoError = null;
    foreach ($modelos as $modelo) {
        try {
            $txt = _groqLlamar($cfg['api_key'], $modelo, $mensajes, $temperatura);
            $GLOBALS['groq_modelo_usado'] = $modelo;
            return $txt;
        } catch (GroqModeloNoDisponible $e) {
            $ultimoError = $e;   // probar el siguiente modelo
        }
    }
    throw new RuntimeException('Ningun modelo de Groq disponible: ' . $ultimoError?->getMessage());
}

/** El modelo pedido no existe (o la cuenta no tiene acceso). */
class GroqModeloNoDisponible extends RuntimeException {}

/** Una llamada a Groq con un modelo concreto. */
function _groqLlamar(string $apiKey, string $modelo, array $mensajes, float $temperatura): string
{
    $cuerpo = json_encode([
        'model' => $modelo,
        'messages' => $mensajes,
        'temperature' => $temperatura,
        'max_tokens' => 1800,
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init(GROQ_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $cuerpo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ],
    ]);
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($resp === false) {
        throw new RuntimeException('No se pudo conectar con Groq: ' . $err);
    }
    $j = json_decode((string)$resp, true);
    if ($code !== 200) {
        $msg = $j['error']['message'] ?? ('HTTP ' . $code);
        if (($j['error']['code'] ?? '') === 'model_not_found' || ($code === 404 && str_contains($msg, 'model'))) {
            throw new GroqModeloNoDisponible($msg);
        }
        if ($code === 401) $msg = 'La clave de Groq no es valida (401). Revisa GROQ_API_KEY en el archivo .env.';
        if ($code === 429) $msg = 'Groq esta limitando las peticiones (429). Espera un minuto y vuelve a intentar.';
        throw new RuntimeException($msg);
    }
    $txt = trim((string)($j['choices'][0]['message']['content'] ?? ''));
    if ($txt === '') {
        throw new RuntimeException('Groq respondio vacio.');
    }
    return $txt;
}

/** Arma los mensajes para un reporte completo o una pregunta, con el contexto del mes. */
function agenteMensajes(string $mes, string $tipo, string $pregunta, array $historial): array
{
    $ctx = json_encode(agenteContexto($mes), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    $msgs = [
        ['role' => 'system', 'content' => agentePromptSistema()],
        ['role' => 'system', 'content' => "DATOS FINANCIEROS ACTUALES (JSON):\n" . $ctx],
    ];
    // Historial corto de la conversacion (ultimos 6 turnos).
    foreach (array_slice($historial, -6) as $h) {
        $rol = ($h['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
        $c = mb_substr(trim((string)($h['content'] ?? '')), 0, 4000);
        if ($c !== '') $msgs[] = ['role' => $rol, 'content' => $c];
    }
    if ($tipo === 'reporte') {
        $msgs[] = ['role' => 'user', 'content' =>
            "Haz el reporte financiero de {$mes} con estas secciones:\n"
            . "## Diagnóstico (3-5 líneas: cómo estamos)\n"
            . "## Cifras clave (base, egresos fijos/variables, balance, cartera, comparación con el mes anterior)\n"
            . "## Alertas (lo urgente: pagos fijos, cartera vieja, gastos que se disparan)\n"
            . "## Recomendaciones (máximo 5, priorizadas, cada una con qué, por qué y cuándo)\n"
            . "## Próximos pasos esta semana (checklist)"];
    } else {
        $msgs[] = ['role' => 'user', 'content' => mb_substr($pregunta, 0, 2000)];
    }
    return $msgs;
}

/** Guarda una consulta en el historial. */
function agenteGuardar(string $mes, string $tipo, ?string $pregunta, string $respuesta): int
{
    $u = usuarioActual();
    try {
        db()->prepare('INSERT INTO agente_consultas (mes, tipo, pregunta, respuesta, modelo, usuario_id, usuario_nombre)
                       VALUES (?,?,?,?,?,?,?)')
            ->execute([$mes, $tipo, $pregunta, $respuesta, $GLOBALS['groq_modelo_usado'] ?? (groqConfig()['model'] ?? null), $u['id'] ?? null, $u['nombre'] ?? null]);
        return (int)db()->lastInsertId();
    } catch (PDOException $e) {
        return 0;
    }
}

/** Ultimas consultas guardadas de un mes. */
function agenteHistorial(string $mes, int $n = 10): array
{
    try {
        $st = db()->prepare("SELECT * FROM agente_consultas WHERE mes = ? ORDER BY id DESC LIMIT $n");
        $st->execute([$mes]);
        return array_reverse($st->fetchAll());
    } catch (PDOException $e) {
        return [];
    }
}

/** Ultimo reporte completo del mes (para el informe mensual). */
function agenteUltimoReporte(string $mes): ?array
{
    try {
        $st = db()->prepare("SELECT * FROM agente_consultas WHERE mes = ? AND tipo = 'reporte' ORDER BY id DESC LIMIT 1");
        $st->execute([$mes]);
        return $st->fetch() ?: null;
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Markdown minimo -> HTML seguro (se escapa TODO antes de dar formato).
 * Soporta ## titulos, listas -, **negrita**, - [ ] checklist y parrafos.
 */
function mdSeguro(string $md): string
{
    $out = [];
    $enLista = false;
    $tabla = null;   // filas de una tabla Markdown en curso
    $cerrarTabla = function () use (&$tabla, &$out) {
        if ($tabla === null) return;
        $html = '<table class="table md-tabla">';
        foreach ($tabla as $i => $celdas) {
            $tag = $i === 0 ? 'th' : 'td';
            $html .= '<tr>' . implode('', array_map(fn($c) => "<$tag>$c</$tag>", $celdas)) . '</tr>';
        }
        $out[] = $html . '</table>';
        $tabla = null;
    };
    foreach (preg_split('/\R/', $md) as $linea) {
        $l = e(rtrim($linea));
        $l = str_replace('&lt;br&gt;', '<br>', $l);
        // Tabla: | a | b |   (la fila |---|---| se salta)
        if (preg_match('/^\s*\|(.+)\|\s*$/', $l, $m)) {
            if (preg_match('/^[\s|:\-]+$/', $m[1])) continue;
            if ($enLista) { $out[] = '</ul>'; $enLista = false; }
            $celdas = array_map('trim', explode('|', $m[1]));
            $tabla[] = array_map(fn($c) => preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $c), $celdas);
            continue;
        }
        $cerrarTabla();
        $l = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $l);
        if (preg_match('/^\s*[-*]\s+(?:\[( |x)\]\s+)?(.*)$/i', $l, $m)) {
            if (!$enLista) { $out[] = '<ul>'; $enLista = true; }
            $chk = $m[1] !== '' ? ($m[1] === ' ' ? '☐ ' : '☑ ') : '';
            $out[] = '<li>' . $chk . $m[2] . '</li>';
            continue;
        }
        if ($enLista) { $out[] = '</ul>'; $enLista = false; }
        if (preg_match('/^#{1,6}\s+(.*)$/', $l, $m)) {
            $out[] = '<h3>' . $m[1] . '</h3>';
        } elseif (preg_match('/^\s*\d+[.)]\s+(.*)$/', $l, $m)) {
            $out[] = '<p class="md-num">' . $l . '</p>';
        } elseif (trim($l) !== '') {
            $out[] = '<p>' . $l . '</p>';
        }
    }
    $cerrarTabla();
    if ($enLista) { $out[] = '</ul>'; }
    return implode("\n", $out);
}
