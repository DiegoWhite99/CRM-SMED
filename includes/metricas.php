<?php
/**
 * Metricas del negocio  ·  CRM SMED
 * Consultas para el bloque "Graficos y metricas" de sql.php.
 * Solo lectura: no toca nada.
 */

/**
 * Devuelve todas las metricas de un rango de meses (por defecto, 12).
 */
function metricas(int $meses = 12): array
{
    $pdo = db();

    // --- Cifras de cabecera -------------------------------------------------
    $kpi = $pdo->query(
        "SELECT
            COUNT(*)                                                   AS n_cot,
            IFNULL(SUM(total), 0)                                      AS cotizado,
            SUM(estado = 'aprobada')                                   AS n_aprobadas,
            IFNULL(SUM(CASE WHEN estado='aprobada' THEN total END), 0) AS aprobado,
            IFNULL(SUM(CASE WHEN estado='aprobada' THEN utilidad_total END), 0) AS utilidad
         FROM cotizaciones WHERE tipo = 'cotizacion' AND archivado_en IS NULL"
    )->fetch();

    $ordenes = $pdo->query(
        "SELECT COUNT(*) AS n, IFNULL(SUM(total),0) AS suma FROM cotizaciones WHERE tipo='orden' AND archivado_en IS NULL"
    )->fetch();

    $kpi['conversion'] = $kpi['n_cot'] > 0
        ? round($kpi['n_aprobadas'] / $kpi['n_cot'] * 100)
        : 0;
    $kpi['margen'] = $kpi['aprobado'] > 0
        ? round($kpi['utilidad'] / $kpi['aprobado'] * 100)
        : 0;
    $kpi['n_ordenes']    = (int)$ordenes['n'];
    $kpi['ordenes_suma'] = (float)$ordenes['suma'];

    // --- Cotizado por mes (serie completa: los meses sin datos van a 0) ------
    $st = $pdo->prepare(
        "SELECT DATE_FORMAT(creado_en, '%Y-%m') AS ym,
                COUNT(*) AS n, IFNULL(SUM(total),0) AS suma
           FROM cotizaciones
          WHERE tipo = 'cotizacion' AND archivado_en IS NULL
            AND creado_en >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL ? MONTH), '%Y-%m-01')
          GROUP BY ym"
    );
    $st->execute([$meses - 1]);
    $porYm = [];
    foreach ($st as $r) {
        $porYm[$r['ym']] = ['n' => (int)$r['n'], 'suma' => (float)$r['suma']];
    }

    $mesesCortos = ['', 'Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
    $serieMes = [];
    for ($i = $meses - 1; $i >= 0; $i--) {
        $ts = strtotime("first day of -$i month");
        $ym = date('Y-m', $ts);
        $serieMes[] = [
            'ym'        => $ym,
            'etiqueta'  => $mesesCortos[(int)date('n', $ts)],
            'anio'      => date('Y', $ts),
            'n'         => $porYm[$ym]['n'] ?? 0,
            'suma'      => $porYm[$ym]['suma'] ?? 0.0,
        ];
    }

    // --- Cotizaciones por estado -------------------------------------------
    $estados = ['borrador' => 0, 'enviada' => 0, 'aprobada' => 0, 'rechazada' => 0];
    foreach ($pdo->query("SELECT estado, COUNT(*) n FROM cotizaciones WHERE tipo='cotizacion' AND archivado_en IS NULL GROUP BY estado") as $r) {
        $estados[$r['estado']] = (int)$r['n'];
    }

    // --- Rankings -----------------------------------------------------------
    /* OJO — nada de doble conteo:
       una orden de pago generada desde una cotizacion es una COPIA del mismo
       trabajo. Sumar las dos inflaria los rankings. Asi que se cuenta cada
       trabajo UNA vez: todas las cotizaciones, mas las ordenes DIRECTAS
       (las que nacieron sin cotizacion previa: origen_id IS NULL). */
    $topClientes = $pdo->query(
        "SELECT cliente_nombre AS nombre, COUNT(*) AS n, SUM(total) AS suma
           FROM cotizaciones
          WHERE (tipo = 'cotizacion' OR origen_id IS NULL) AND archivado_en IS NULL
          GROUP BY cliente_nombre ORDER BY suma DESC LIMIT 6"
    )->fetchAll();

    $topItems = $pdo->query(
        "SELECT i.descripcion AS nombre, COUNT(*) AS n, SUM(i.subtotal) AS suma
           FROM cotizacion_items i
           JOIN cotizaciones c ON c.id = i.cotizacion_id
          WHERE (c.tipo = 'cotizacion' OR c.origen_id IS NULL) AND c.archivado_en IS NULL
          GROUP BY i.descripcion ORDER BY suma DESC LIMIT 8"
    )->fetchAll();

    $topAsuntos = $pdo->query(
        "SELECT a.nombre, COUNT(c.id) AS n, IFNULL(SUM(c.total),0) AS suma
           FROM asuntos a
           JOIN cotizaciones c ON c.asunto_id = a.id
          WHERE (c.tipo = 'cotizacion' OR c.origen_id IS NULL) AND c.archivado_en IS NULL
          GROUP BY a.id ORDER BY suma DESC LIMIT 6"
    )->fetchAll();

    // --- Plataformas SaaS: MRR (ingreso recurrente mensual) -----------------
    // La cuota anual se lleva a mes (/12). Solo cuentan las suscripciones activas.
    $saas = ['mrr' => 0.0, 'activos' => 0, 'b2b' => 0, 'b2c' => 0, 'porProyecto' => []];
    try {
        $r = $pdo->query(
            "SELECT IFNULL(SUM(CASE WHEN periodicidad='anual' THEN precio/12 ELSE precio END),0) AS mrr,
                    COUNT(*) AS activos,
                    SUM(segmento='B2B') AS b2b,
                    SUM(segmento='B2C') AS b2c
               FROM suscripciones WHERE estado = 'activo' AND archivado_en IS NULL"
        )->fetch();
        $saas['mrr']     = (float)$r['mrr'];
        $saas['activos'] = (int)$r['activos'];
        $saas['b2b']     = (int)$r['b2b'];
        $saas['b2c']     = (int)$r['b2c'];

        $saas['porProyecto'] = $pdo->query(
            "SELECT p.nombre, p.emoji,
                    COUNT(s.id) AS n,
                    IFNULL(SUM(CASE WHEN s.periodicidad='anual' THEN s.precio/12 ELSE s.precio END),0) AS mrr
               FROM proyectos p
               LEFT JOIN suscripciones s ON s.proyecto_id = p.id AND s.estado = 'activo' AND s.archivado_en IS NULL
              WHERE p.activo = 1 AND p.archivado_en IS NULL
              GROUP BY p.id
             HAVING mrr > 0
              ORDER BY mrr DESC"
        )->fetchAll();
    } catch (PDOException $e) {
        // BD sin migrar: el bloque SaaS simplemente no se pinta.
    }

    return [
        'kpi'         => $kpi,
        'serieMes'    => $serieMes,
        'estados'     => $estados,
        'topClientes' => $topClientes,
        'topItems'    => $topItems,
        'topAsuntos'  => $topAsuntos,
        'saas'        => $saas,
    ];
}

/** Abrevia pesos para las etiquetas de los ejes: 2.659.574 -> "2,7M". */
function moneyCorto(float $v): string
{
    if ($v >= 1000000) return rtrim(rtrim(number_format($v / 1000000, 1, ',', '.'), '0'), ',') . 'M';
    if ($v >= 1000)    return round($v / 1000) . 'k';
    return (string)round($v);
}
