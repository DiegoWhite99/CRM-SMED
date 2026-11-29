<?php
/**
 * Control de Gastos (finanzas)  ·  CRM SMED
 *
 * Tres cifras (ver database/13_finanzas.sql):
 *   BASE       = ingresos reales = movimientos 'ingreso' + ordenes de pago confirmadas.
 *   EGRESOS    = movimientos 'egreso' (gastos operativos).
 *   PROYECCION = ordenes de pago emitidas y AUN sin confirmar el pago.
 *   Al confirmar una orden, su plata sale de proyeccion y entra a la base.
 *
 * v2.0.0: los egresos son FIJOS (gastos_fijos: dia de pago + alerta) o
 * VARIABLES. Un gasto variable que se repite 3 meses seguidos se convierte
 * solo en fijo (detectarGastosRecurrentes). Informe mensual: datosInforme().
 */

/** Categorias de EGRESO (gastos operativos), con etiqueta e icono. */
const CATEGORIAS_EGRESO = [
    'licencias'  => '🧩 Licencias y software',
    'comida'     => '🍽️ Comidas',
    'viaticos'   => '✈️ Viáticos',
    'transporte' => '🚗 Transporte',
    'nomina'     => '👥 Nómina / pagos',
    'servicios'  => '💡 Servicios (luz, internet...)',
    'arriendo'   => '🏢 Arriendo',
    'impuestos'  => '🧾 Impuestos',
    'insumos'    => '📦 Insumos / equipos',
    'otros'      => '➕ Otros',
];

/** Categorias de INGRESO manual (base). */
const CATEGORIAS_INGRESO = [
    'base'     => '🏦 Aporte / base',
    'servicio' => '🛠️ Cobro de servicio',
    'otro'     => '➕ Otro ingreso',
];

/** Etiqueta legible de una categoria (busca en las dos listas). */
function categoriaLabel(string $cat): string
{
    return CATEGORIAS_EGRESO[$cat] ?? CATEGORIAS_INGRESO[$cat] ?? ucfirst($cat);
}

/** Mes valido 'YYYY-MM' o el actual si viene vacio/mal. */
function mesValido(?string $mes): string
{
    return ($mes && preg_match('/^\d{4}-\d{2}$/', $mes)) ? $mes : date('Y-m');
}

/** 'YYYY-MM' -> "Julio 2026" (sin depender de locale del servidor). */
function mesEnEspanol(string $mes): string
{
    static $nombres = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
        'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    [$y, $m] = array_map('intval', explode('-', $mes) + [1 => 0]);
    return ($nombres[$m] ?? $mes) . ' ' . $y;
}

/**
 * Resumen financiero de un mes ('YYYY-MM'):
 *   base, proyeccion, egresos, balance y el desglose de egresos por categoria.
 * La PROYECCION es la cartera pendiente TOTAL (no depende del mes): es lo que
 * esta emitido y sin cobrar ahora mismo.
 */
function resumenFinanzas(string $mes): array
{
    $pdo = db();
    $ini = $mes . '-01';
    $fin = date('Y-m-t', strtotime($ini));   // ultimo dia del mes

    // Ingresos y egresos manuales del mes
    $st = $pdo->prepare(
        "SELECT tipo, COALESCE(SUM(monto),0) s FROM movimientos
         WHERE fecha BETWEEN ? AND ? AND archivado_en IS NULL GROUP BY tipo"
    );
    $st->execute([$ini, $fin]);
    $manual = ['ingreso' => 0, 'egreso' => 0];
    foreach ($st as $row) { $manual[$row['tipo']] = (int)$row['s']; }

    // Ordenes de pago CONFIRMADAS en el mes (entran a la base)
    $st = $pdo->prepare(
        "SELECT COALESCE(SUM(total),0) FROM cotizaciones
         WHERE tipo='orden' AND pago_confirmado=1 AND fecha_pago BETWEEN ? AND ? AND archivado_en IS NULL"
    );
    $st->execute([$ini, $fin]);
    $baseOrdenes = (int)$st->fetchColumn();

    // PROYECCION: ordenes emitidas y sin confirmar (cartera pendiente, total)
    $proyeccion = (int)$pdo->query(
        "SELECT COALESCE(SUM(total),0) FROM cotizaciones
         WHERE tipo='orden' AND pago_confirmado=0 AND estado <> 'rechazada' AND archivado_en IS NULL"
    )->fetchColumn();
    $nProy = (int)$pdo->query(
        "SELECT COUNT(*) FROM cotizaciones
         WHERE tipo='orden' AND pago_confirmado=0 AND estado <> 'rechazada' AND archivado_en IS NULL"
    )->fetchColumn();

    // Egresos por categoria (para el desglose)
    $st = $pdo->prepare(
        "SELECT categoria, COALESCE(SUM(monto),0) s FROM movimientos
         WHERE tipo='egreso' AND fecha BETWEEN ? AND ? AND archivado_en IS NULL GROUP BY categoria ORDER BY s DESC"
    );
    $st->execute([$ini, $fin]);
    $egresosPorCat = [];
    foreach ($st as $row) { $egresosPorCat[$row['categoria']] = (int)$row['s']; }

    // Egresos fijos vs variables
    $st = $pdo->prepare(
        "SELECT naturaleza, COALESCE(SUM(monto),0) s FROM movimientos
         WHERE tipo='egreso' AND fecha BETWEEN ? AND ? AND archivado_en IS NULL GROUP BY naturaleza"
    );
    $st->execute([$ini, $fin]);
    $porNat = ['fijo' => 0, 'variable' => 0];
    foreach ($st as $row) { $porNat[$row['naturaleza']] = (int)$row['s']; }

    $base    = $manual['ingreso'] + $baseOrdenes;
    $egresos = $manual['egreso'];

    return [
        'mes'             => $mes,
        'base'            => $base,
        'base_manual'     => $manual['ingreso'],
        'base_ordenes'    => $baseOrdenes,
        'egresos'         => $egresos,
        'proyeccion'      => $proyeccion,
        'proyeccion_n'    => $nProy,
        'balance'         => $base - $egresos,
        'egresos_por_cat' => $egresosPorCat,
        'egresos_fijos'   => $porNat['fijo'],
        'egresos_variables' => $porNat['variable'],
    ];
}

/* ===================================================================== *
 *  GASTOS FIJOS
 * ===================================================================== */

/** Dias de anticipacion con que avisa un gasto fijo. */
const GASTO_FIJO_AVISO_DIAS = 3;

/** Normaliza un concepto para comparar ("Licencia  Adobe " == "licencia adobe"). */
function conceptoClave(string $c): string
{
    $c = mb_strtolower(trim($c));
    $c = strtr($c, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n']);
    return preg_replace('/\s+/', ' ', $c);
}

/** Gastos fijos vigentes (no archivados). */
function gastosFijos(bool $soloActivos = false): array
{
    try {
        return db()->query('SELECT * FROM gastos_fijos WHERE archivado_en IS NULL'
            . ($soloActivos ? ' AND activo = 1' : '') . ' ORDER BY dia_pago, concepto')->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Estado de un gasto fijo en un mes ('YYYY-MM'):
 *   aplica   -> si toca pagarlo ese mes (los anuales solo en su mes)
 *   vence    -> fecha de pago (Y-m-d) en ese mes
 *   pagado   -> monto pagado ese mes (movimientos enlazados)
 *   dias     -> dias desde hoy hasta el vencimiento (negativo = vencido)
 *   alerta   -> no pagado y vence en <= GASTO_FIJO_AVISO_DIAS (o ya vencio)
 */
function estadoGastoFijo(array $g, string $mes): array
{
    [$y, $m] = array_map('intval', explode('-', $mes));
    $aplica = $g['periodicidad'] === 'mensual' || (int)$g['mes_pago'] === $m;
    $ultimo = (int)date('t', mktime(0, 0, 0, $m, 1, $y));
    $vence = sprintf('%04d-%02d-%02d', $y, $m, min(max(1, (int)$g['dia_pago']), $ultimo));
    // Si se registro despues de su fecha de pago de ese mes, el primer pago es el siguiente.
    if (!empty($g['creado_en']) && substr((string)$g['creado_en'], 0, 10) > $vence) {
        $aplica = false;
    }

    // Rango de fechas (no comparar textos: en produccion la colacion de la
    // conexion difiere de la de la tabla y "=" entre textos revienta).
    $st = db()->prepare("SELECT COALESCE(SUM(monto),0) FROM movimientos
                          WHERE gasto_fijo_id = ? AND archivado_en IS NULL AND fecha BETWEEN ? AND ?");
    $st->execute([(int)$g['id'], sprintf('%04d-%02d-01', $y, $m), sprintf('%04d-%02d-%02d', $y, $m, $ultimo)]);
    $pagado = (int)$st->fetchColumn();

    $dias = (int)floor((strtotime($vence) - strtotime(date('Y-m-d'))) / 86400);
    return [
        'aplica' => $aplica,
        'vence'  => $vence,
        'pagado' => $pagado,
        'dias'   => $dias,
        'alerta' => $aplica && $g['activo'] && $pagado === 0 && $dias <= GASTO_FIJO_AVISO_DIAS,
    ];
}

/**
 * Gastos fijos por pagar (para la campanita): vencidos sin pagar (mes pasado
 * o este) o que vencen en <= GASTO_FIJO_AVISO_DIAS (incluso si cae a inicio
 * del mes siguiente). Uno por gasto: el mas urgente.
 */
function alertasGastosFijos(): array
{
    $out = [];
    $meses = [date('Y-m', strtotime('first day of last month')), date('Y-m'), date('Y-m', strtotime('first day of next month'))];
    foreach (gastosFijos(true) as $g) {
        foreach ($meses as $mes) {
            try {
                $e = estadoGastoFijo($g, $mes);
            } catch (Throwable $ex) {
                continue;
            }
            if ($e['alerta']) {
                $out[] = $g + $e;
                break;   // el mas antiguo pendiente es el que importa
            }
        }
    }
    usort($out, fn($a, $b) => $a['dias'] <=> $b['dias']);
    return $out;
}

/**
 * Proximo pago pendiente de un gasto fijo (desde el mes pasado hasta 12
 * meses adelante): ['fecha' => Y-m-d, 'estado' => 'vencido'|'pendiente'] o null.
 */
function proximoPagoFijo(array $g): ?array
{
    for ($i = -1; $i <= 12; $i++) {
        $mes = date('Y-m', strtotime("first day of $i month"));
        $e = estadoGastoFijo($g, $mes);
        if ($e['aplica'] && $e['pagado'] === 0) {
            return ['fecha' => $e['vence'], 'estado' => $e['dias'] < 0 ? 'vencido sin pagar' : 'pendiente'];
        }
    }
    return null;
}

/**
 * Detecta gastos VARIABLES que se repiten (mismo concepto y categoria en 3 o
 * mas meses distintos de los ultimos 6) y los convierte en FIJOS: crea el
 * gasto fijo (monto promedio, dia de pago habitual) y enlaza sus movimientos.
 * Devuelve los gastos fijos creados.
 */
function detectarGastosRecurrentes(): array
{
    $creados = [];
    try {
        $pdo = db();
        $desde = date('Y-m-01', strtotime('-5 months'));
        $st = $pdo->prepare("SELECT id, concepto, categoria, monto, fecha FROM movimientos
                              WHERE tipo='egreso' AND naturaleza='variable' AND gasto_fijo_id IS NULL
                                AND archivado_en IS NULL AND fecha >= ?");
        $st->execute([$desde]);
        $grupos = [];
        foreach ($st as $m) {
            $k = conceptoClave($m['concepto']) . '|' . $m['categoria'];
            $grupos[$k][] = $m;
        }

        // Conceptos que ya son fijos: un pago nuevo se enlaza, no se duplica.
        $fijos = [];
        foreach (gastosFijos() as $g) {
            $fijos[conceptoClave($g['concepto']) . '|' . $g['categoria']] = (int)$g['id'];
        }

        foreach ($grupos as $k => $movs) {
            $meses = array_unique(array_map(fn($m) => substr($m['fecha'], 0, 7), $movs));
            $ids = array_map(fn($m) => (int)$m['id'], $movs);
            $in = implode(',', array_fill(0, count($ids), '?'));

            if (isset($fijos[$k])) {
                $pdo->prepare("UPDATE movimientos SET naturaleza='fijo', gasto_fijo_id=? WHERE id IN ($in)")
                    ->execute([$fijos[$k], ...$ids]);
                continue;
            }
            if (count($meses) < 3) {
                continue;
            }
            $monto = (int)round(array_sum(array_column($movs, 'monto')) / count($movs));
            $dias = array_map(fn($m) => (int)substr($m['fecha'], 8, 2), $movs);
            sort($dias);
            $dia = $dias[intdiv(count($dias), 2)];   // mediana
            $concepto = $movs[count($movs) - 1]['concepto'];
            $pdo->prepare("INSERT INTO gastos_fijos (concepto, categoria, monto, periodicidad, dia_pago, auto_detectado, notas)
                           VALUES (?,?,?, 'mensual', ?, 1, ?)")
                ->execute([$concepto, $movs[0]['categoria'], $monto, $dia,
                           'Detectado automaticamente: se repitio en ' . count($meses) . ' meses.']);
            $gid = (int)$pdo->lastInsertId();
            $pdo->prepare("UPDATE movimientos SET naturaleza='fijo', gasto_fijo_id=? WHERE id IN ($in)")->execute([$gid, ...$ids]);
            registrarLog('crear', 'gasto_fijo', $gid, "$concepto · " . money($monto) . '/mes (detectado: se repite ' . count($meses) . ' meses)');
            $creados[] = ['id' => $gid, 'concepto' => $concepto, 'monto' => $monto, 'meses' => count($meses)];
        }
    } catch (Throwable $e) {
        // BD sin migrar: no pasa nada
    }
    return $creados;
}

/* ===================================================================== *
 *  INFORME MENSUAL (pagina, PDF y contexto del agente)
 * ===================================================================== */

/** Serie de los ultimos $n meses hasta $mes: base, egresos (fijo/variable) y balance. */
function serieMensual(string $mes, int $n = 12): array
{
    $out = [];
    for ($i = $n - 1; $i >= 0; $i--) {
        $m = date('Y-m', strtotime($mes . '-01 -' . $i . ' months'));
        $r = resumenFinanzas($m);
        $out[] = ['mes' => $m, 'etiqueta' => mesCorto($m), 'base' => $r['base'], 'egresos' => $r['egresos'],
                  'fijos' => $r['egresos_fijos'], 'variables' => $r['egresos_variables'], 'balance' => $r['balance']];
    }
    return $out;
}

/** 'YYYY-MM' -> "Jul 26" */
function mesCorto(string $mes): string
{
    static $n = [1 => 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    [$y, $m] = array_map('intval', explode('-', $mes));
    return ($n[$m] ?? $mes) . ' ' . substr((string)$y, 2);
}

/** Variacion porcentual (null si no hay base de comparacion). */
function variacion(float $actual, float $anterior): ?float
{
    return $anterior == 0.0 ? null : round(($actual - $anterior) / abs($anterior) * 100, 1);
}

/** Todo lo que lleva el informe de un mes. */
function datosInforme(string $mes): array
{
    $ini = $mes . '-01';
    $fin = date('Y-m-t', strtotime($ini));
    $prevMes = date('Y-m', strtotime($ini . ' -1 month'));
    $r = resumenFinanzas($mes);
    $prev = resumenFinanzas($prevMes);
    $pdo = db();

    $st = $pdo->prepare("SELECT concepto, categoria, naturaleza, monto, fecha FROM movimientos
                          WHERE tipo='egreso' AND archivado_en IS NULL AND fecha BETWEEN ? AND ?
                          ORDER BY monto DESC LIMIT 10");
    $st->execute([$ini, $fin]);
    $topGastos = $st->fetchAll();

    $st = $pdo->prepare("SELECT numero, cliente_nombre, total, fecha_pago FROM cotizaciones
                          WHERE tipo='orden' AND pago_confirmado=1 AND archivado_en IS NULL
                            AND fecha_pago BETWEEN ? AND ? ORDER BY fecha_pago");
    $st->execute([$ini, $fin]);
    $cobradas = $st->fetchAll();

    $pendientes = ordenesPendientes();

    $fijos = [];
    foreach (gastosFijos() as $g) {
        $fijos[] = $g + estadoGastoFijo($g, $mes);
    }

    $mrr = 0.0;
    try {
        foreach ($pdo->query("SELECT precio, periodicidad, estado FROM suscripciones WHERE archivado_en IS NULL") as $s) {
            $mrr += mrrDe($s);
        }
    } catch (PDOException $e) {}

    return [
        'mes' => $mes,
        'mes_label' => mesEnEspanol($mes),
        'resumen' => $r,
        'anterior' => $prev,
        'var_base' => variacion($r['base'], $prev['base']),
        'var_egresos' => variacion($r['egresos'], $prev['egresos']),
        'serie' => serieMensual($mes, 12),
        'top_gastos' => $topGastos,
        'cobradas' => $cobradas,
        'pendientes' => $pendientes,
        'fijos' => $fijos,
        'mrr' => round($mrr),
    ];
}

/** Ordenes de pago emitidas y sin cobrar, con los dias que llevan pendientes. */
function ordenesPendientes(): array
{
    try {
        return db()->query(
            "SELECT id, numero, cliente_nombre, cliente_id, total, DATE(creado_en) fecha, estado,
                    DATEDIFF(CURDATE(), DATE(creado_en)) AS dias
               FROM cotizaciones
              WHERE tipo='orden' AND pago_confirmado=0 AND estado <> 'rechazada' AND archivado_en IS NULL
              ORDER BY creado_en"
        )->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}
