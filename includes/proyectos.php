<?php
/**
 * Proyectos (plataformas SaaS) y suscripciones  ·  CRM SMED
 * Estado de actividad (ping) + calculo del MRR.
 */

/** Cada cuanto se refresca el estado al abrir la pantalla (segundos). */
const PING_CACHE = 300;   // 5 minutos: no machacamos los servidores en cada F5
const PING_TIMEOUT = 6;   // segundos

/**
 * Comprueba si una URL responde. Devuelve [ok, codigo_http, ms].
 * No lanza excepciones: una plataforma caida no puede tumbar el CRM.
 */
function pingUrl(string $url): array
{
    $t0 = microtime(true);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY         => true,          // HEAD: no descargamos la pagina
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_TIMEOUT        => PING_TIMEOUT,
        CURLOPT_CONNECTTIMEOUT => PING_TIMEOUT,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT      => 'CRM-SMED/1.0 (monitor)',
        CURLOPT_RETURNTRANSFER => true,
    ]);
    curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error  = curl_errno($ch);

    $ms = (int) round((microtime(true) - $t0) * 1000);

    // Algunos servidores rechazan HEAD: si pasa, reintentamos con GET.
    if (!$error && ($codigo === 405 || $codigo === 501)) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => PING_TIMEOUT,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT      => 'CRM-SMED/1.0 (monitor)',
        ]);
        curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error  = curl_errno($ch);
    }

    $ok = !$error && $codigo >= 200 && $codigo < 400;
    return [$ok, $codigo, $ms];
}

/** Guarda el resultado del ping en el proyecto. */
function guardarPing(int $proyectoId, bool $ok, int $codigo, int $ms): void
{
    db()->prepare(
        'UPDATE proyectos SET ping_ok=?, ping_codigo=?, ping_ms=?, ping_en=NOW() WHERE id=?'
    )->execute([$ok ? 1 : 0, $codigo ?: null, $ms, $proyectoId]);
}

/**
 * Refresca el estado de los proyectos cuya cache haya caducado.
 * $forzar = true -> comprueba todos aunque la cache este fresca.
 */
function refrescarPings(bool $forzar = false): int
{
    $sql = 'SELECT id, url FROM proyectos WHERE url IS NOT NULL AND url <> "" AND activo = 1 AND archivado_en IS NULL';
    if (!$forzar) {
        $sql .= ' AND (ping_en IS NULL OR ping_en < DATE_SUB(NOW(), INTERVAL ' . PING_CACHE . ' SECOND))';
    }

    $n = 0;
    foreach (db()->query($sql) as $p) {
        [$ok, $codigo, $ms] = pingUrl($p['url']);
        guardarPing((int)$p['id'], $ok, $codigo, $ms);
        $n++;
    }
    return $n;
}

/**
 * MRR de una suscripcion: la cuota llevada a mes.
 * Solo cuentan las activas — una en prueba o cancelada no ingresa.
 */
function mrrDe(array $s): float
{
    if ($s['estado'] !== 'activo') {
        return 0.0;
    }
    $precio = (float)$s['precio'];
    return $s['periodicidad'] === 'anual' ? $precio / 12 : $precio;
}

/** Etiquetas legibles. */
function estadoProyectoLabel(string $e): string
{
    return ['produccion' => 'Produccion', 'beta' => 'Beta',
            'desarrollo' => 'En desarrollo', 'pausado' => 'Pausado'][$e] ?? $e;
}

function estadoSuscripcionLabel(string $e): string
{
    return ['negociacion' => 'En negociacion', 'prueba' => 'Prueba', 'activo' => 'Activo',
            'moroso' => 'En mora', 'cancelado' => 'Cancelado'][$e] ?? $e;
}

/** Estados que puede tener un cliente, en el orden del embudo. */
const ESTADOS_SUSCRIPCION = ['negociacion', 'prueba', 'activo', 'moroso', 'cancelado'];

/**
 * Cifras generales para el dashboard de Proyectos.
 * Distingue el ingreso REAL (clientes que pagan) del POTENCIAL (en negociacion).
 */
function resumenGeneral(): array
{
    $pdo = db();

    $p = $pdo->query(
        "SELECT COUNT(*) AS total,
                SUM(estado = 'produccion') AS en_produccion,
                SUM(url IS NOT NULL AND url <> '') AS publicados,
                SUM(ping_ok = 0)  AS caidos
           FROM proyectos WHERE activo = 1 AND archivado_en IS NULL"
    )->fetch();

    // Un solo recorrido: reparto por estado y por segmento, y las dos cifras de dinero.
    $s = $pdo->query(
        "SELECT
            COUNT(*)                                     AS total,
            SUM(estado = 'activo')                       AS activos,
            SUM(estado = 'negociacion')                  AS negociacion,
            SUM(estado = 'prueba')                       AS prueba,
            SUM(estado = 'moroso')                       AS morosos,
            SUM(estado = 'cancelado')                    AS cancelados,
            SUM(estado = 'activo' AND segmento = 'B2B')  AS act_b2b,
            SUM(estado = 'activo' AND segmento = 'B2C')  AS act_b2c,
            SUM(estado = 'negociacion' AND segmento = 'B2B') AS neg_b2b,
            SUM(estado = 'negociacion' AND segmento = 'B2C') AS neg_b2c,
            IFNULL(SUM(CASE WHEN estado = 'activo'
                            THEN (CASE WHEN periodicidad='anual' THEN precio/12 ELSE precio END) END), 0) AS mrr,
            IFNULL(SUM(CASE WHEN estado = 'negociacion'
                            THEN (CASE WHEN periodicidad='anual' THEN precio/12 ELSE precio END) END), 0) AS mrr_potencial,
            IFNULL(SUM(CASE WHEN estado = 'moroso'
                            THEN (CASE WHEN periodicidad='anual' THEN precio/12 ELSE precio END) END), 0) AS mrr_en_riesgo
         FROM suscripciones WHERE archivado_en IS NULL"
    )->fetch();

    $mrr = (float)$s['mrr'];

    return [
        'proyectos'     => (int)$p['total'],
        'en_produccion' => (int)$p['en_produccion'],
        'publicados'    => (int)$p['publicados'],
        'caidos'        => (int)$p['caidos'],

        'clientes'      => (int)$s['total'],
        'activos'       => (int)$s['activos'],
        'negociacion'   => (int)$s['negociacion'],
        'prueba'        => (int)$s['prueba'],
        'morosos'       => (int)$s['morosos'],
        'cancelados'    => (int)$s['cancelados'],

        'act_b2b'       => (int)$s['act_b2b'],
        'act_b2c'       => (int)$s['act_b2c'],
        'neg_b2b'       => (int)$s['neg_b2b'],
        'neg_b2c'       => (int)$s['neg_b2c'],

        'mrr'           => $mrr,
        'arr'           => $mrr * 12,                       // proyeccion a 12 meses
        'potencial'     => (float)$s['mrr_potencial'],      // si cierras las negociaciones
        'en_riesgo'     => (float)$s['mrr_en_riesgo'],      // lo que dejas de cobrar por la mora
    ];
}

/** Firma de un aviso: si la situacion cambia, el aviso descartado reaparece. */
function firmaAviso(array $a): string
{
    return substr(md5($a['estado'] . '|' . ($a['proxima_renovacion'] ?? '')), 0, 32);
}

/** Proyectos con sus cifras (clientes activos y MRR). */
function proyectosConCifras(): array
{
    return db()->query(
        "SELECT p.*,
                (SELECT COUNT(*) FROM suscripciones s
                  WHERE s.proyecto_id = p.id AND s.estado = 'activo' AND s.archivado_en IS NULL) AS n_activos,
                (SELECT COUNT(*) FROM suscripciones s
                  WHERE s.proyecto_id = p.id AND s.estado = 'activo' AND s.segmento = 'B2B' AND s.archivado_en IS NULL) AS n_b2b,
                (SELECT COUNT(*) FROM suscripciones s
                  WHERE s.proyecto_id = p.id AND s.estado = 'activo' AND s.segmento = 'B2C' AND s.archivado_en IS NULL) AS n_b2c,
                (SELECT IFNULL(SUM(CASE WHEN s.periodicidad = 'anual'
                                        THEN s.precio / 12 ELSE s.precio END), 0)
                   FROM suscripciones s
                  WHERE s.proyecto_id = p.id AND s.estado = 'activo' AND s.archivado_en IS NULL) AS mrr
           FROM proyectos p
          WHERE p.activo = 1 AND p.archivado_en IS NULL
          ORDER BY p.orden, p.nombre"
    )->fetchAll();
}

/**
 * Suscripciones que renuevan pronto o estan en mora (los avisos de la campanita).
 * Se excluyen los que el usuario haya descartado, PERO solo mientras la situacion
 * siga igual: si cambia el estado o la fecha, la firma cambia y el aviso vuelve.
 */
function avisosSuscripciones(int $dias = 30): array
{
    $st = db()->prepare(
        "SELECT s.*, p.nombre AS proyecto, p.emoji,
                DATEDIFF(s.proxima_renovacion, CURDATE()) AS dias
           FROM suscripciones s
           JOIN proyectos p ON p.id = s.proyecto_id
          WHERE s.archivado_en IS NULL AND p.archivado_en IS NULL AND (s.estado = 'moroso'
             OR (s.estado = 'activo'
                 AND s.proxima_renovacion IS NOT NULL
                 AND s.proxima_renovacion <= DATE_ADD(CURDATE(), INTERVAL ? DAY)))
          ORDER BY (s.estado = 'moroso') DESC, s.proxima_renovacion ASC"
    );
    $st->execute([$dias]);
    $avisos = $st->fetchAll();

    $u = usuarioActual();
    if (!$u || !$avisos) {
        return $avisos;
    }

    // Descartes de ESTE usuario (firma incluida).
    $ocultos = [];
    try {
        $so = db()->prepare('SELECT suscripcion_id, firma FROM avisos_ocultos WHERE usuario_id = ?');
        $so->execute([$u['id']]);
        foreach ($so as $r) {
            $ocultos[(int)$r['suscripcion_id']] = $r['firma'];
        }
    } catch (PDOException $e) {
        return $avisos;   // BD sin migrar: no filtramos nada
    }

    return array_values(array_filter($avisos, function ($a) use ($ocultos) {
        $id = (int)$a['id'];
        return !isset($ocultos[$id]) || $ocultos[$id] !== firmaAviso($a);
    }));
}
