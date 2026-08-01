<?php
/**
 * Control de Gastos (finanzas)  ·  CRM SMED
 *
 * Tres cifras (ver database/13_finanzas.sql):
 *   BASE       = ingresos reales = movimientos 'ingreso' + ordenes de pago confirmadas.
 *   EGRESOS    = movimientos 'egreso' (gastos operativos).
 *   PROYECCION = ordenes de pago emitidas y AUN sin confirmar el pago.
 *   Al confirmar una orden, su plata sale de proyeccion y entra a la base.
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
         WHERE fecha BETWEEN ? AND ? GROUP BY tipo"
    );
    $st->execute([$ini, $fin]);
    $manual = ['ingreso' => 0, 'egreso' => 0];
    foreach ($st as $row) { $manual[$row['tipo']] = (int)$row['s']; }

    // Ordenes de pago CONFIRMADAS en el mes (entran a la base)
    $st = $pdo->prepare(
        "SELECT COALESCE(SUM(total),0) FROM cotizaciones
         WHERE tipo='orden' AND pago_confirmado=1 AND fecha_pago BETWEEN ? AND ?"
    );
    $st->execute([$ini, $fin]);
    $baseOrdenes = (int)$st->fetchColumn();

    // PROYECCION: ordenes emitidas y sin confirmar (cartera pendiente, total)
    $proyeccion = (int)$pdo->query(
        "SELECT COALESCE(SUM(total),0) FROM cotizaciones
         WHERE tipo='orden' AND pago_confirmado=0 AND estado <> 'rechazada'"
    )->fetchColumn();
    $nProy = (int)$pdo->query(
        "SELECT COUNT(*) FROM cotizaciones
         WHERE tipo='orden' AND pago_confirmado=0 AND estado <> 'rechazada'"
    )->fetchColumn();

    // Egresos por categoria (para el desglose)
    $st = $pdo->prepare(
        "SELECT categoria, COALESCE(SUM(monto),0) s FROM movimientos
         WHERE tipo='egreso' AND fecha BETWEEN ? AND ? GROUP BY categoria ORDER BY s DESC"
    );
    $st->execute([$ini, $fin]);
    $egresosPorCat = [];
    foreach ($st as $row) { $egresosPorCat[$row['categoria']] = (int)$row['s']; }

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
    ];
}
