<?php
/**
 * ARCHIVO  ·  CRM SMED (v2.0.0)
 *
 * Regla: en el CRM NADA se borra a mano. "Eliminar" pasa el registro a
 * ARCHIVADO (archivado_en / archivado_por): deja de verse en listas y
 * metricas, pero se conserva y se puede restaurar desde archivo.php.
 *
 * Eliminacion definitiva (purga):
 *   - Un registro archivado se puede eliminar cuando cumple ARCHIVO_RETENCION
 *     (2 años) desde su fecha de archivado.
 *   - ARCHIVO_AVISO_DIAS (5) dias antes se crea una purga programada y sale
 *     una alerta: "los datos archivados del X al Y se eliminaran el Z".
 *   - NO se elimina nada sin la aprobacion de un admin. Sin aprobar, los
 *     datos se conservan y el aviso sigue vivo.
 *
 * No hay cron en hosting compartido: revisarPurgas() se ejecuta de forma
 * perezosa desde bootstrap (como mucho una vez cada 10 min por sesion).
 */

const ARCHIVO_RETENCION_ANIOS = 2;
const ARCHIVO_AVISO_DIAS = 5;

/**
 * Entidades archivables.
 *   tabla   -> tabla real
 *   filtro  -> condicion extra (cotizacion/orden y cliente/proveedor comparten tabla)
 *   resumen -> expresion SQL para describir el registro en el archivo
 *   url     -> enlace a la ficha (id al final), o null
 * El orden importa en la purga: primero lo que depende de otros.
 */
const ARCHIVABLES = [
    'cotizacion'  => ['tabla' => 'cotizaciones', 'filtro' => "tipo = 'cotizacion'", 'titulo' => 'Cotizaciones',
                      'resumen' => "CONCAT(COALESCE(numero,'s/n'),' · ',cliente_nombre,' · $',FORMAT(total,0,'de_DE'))",
                      'url' => 'cotizacion_ver.php?id='],
    'orden'       => ['tabla' => 'cotizaciones', 'filtro' => "tipo = 'orden'", 'titulo' => 'Órdenes de pago',
                      'resumen' => "CONCAT(COALESCE(numero,'s/n'),' · ',cliente_nombre,' · $',FORMAT(total,0,'de_DE'))",
                      'url' => 'cotizacion_ver.php?id='],
    'suscripcion' => ['tabla' => 'suscripciones', 'filtro' => null, 'titulo' => 'Clientes de plataformas',
                      'resumen' => "CONCAT(cliente_nombre,' · $',FORMAT(precio,0,'de_DE'),'/',periodicidad)",
                      'url' => null],
    'proyecto'    => ['tabla' => 'proyectos', 'filtro' => null, 'titulo' => 'Proyectos (plataformas)',
                      'resumen' => 'nombre', 'url' => null],
    'cliente'     => ['tabla' => 'clientes', 'filtro' => "rol = 'cliente'", 'titulo' => 'Clientes',
                      'resumen' => 'razon_social', 'url' => 'cliente.php?id='],
    'proveedor'   => ['tabla' => 'clientes', 'filtro' => "rol = 'proveedor'", 'titulo' => 'Proveedores',
                      'resumen' => 'razon_social', 'url' => 'proveedor.php?id='],
    'movimiento'  => ['tabla' => 'movimientos', 'filtro' => null, 'titulo' => 'Movimientos (finanzas)',
                      'resumen' => "CONCAT(UPPER(LEFT(tipo,1)),SUBSTRING(tipo,2),' · ',concepto,' · $',FORMAT(monto,0,'de_DE'),' · ',DATE_FORMAT(fecha,'%d/%m/%Y'))",
                      'url' => null],
    'gasto_fijo'  => ['tabla' => 'gastos_fijos', 'filtro' => null, 'titulo' => 'Gastos fijos',
                      'resumen' => "CONCAT(concepto,' · $',FORMAT(monto,0,'de_DE'),'/',periodicidad)", 'url' => null],
    'asunto'      => ['tabla' => 'asuntos', 'filtro' => null, 'titulo' => 'Tipos de trabajo (asuntos)',
                      'resumen' => 'nombre', 'url' => null],
    'servicio'    => ['tabla' => 'servicios', 'filtro' => null, 'titulo' => 'Servicios',
                      'resumen' => "CONCAT(codigo,' · ',nombre)", 'url' => null],
    'producto'    => ['tabla' => 'productos', 'filtro' => null, 'titulo' => 'Productos',
                      'resumen' => "CONCAT(COALESCE(codigo,''),' · ',nombre)", 'url' => null],
    'usuario'     => ['tabla' => 'usuarios', 'filtro' => null, 'titulo' => 'Usuarios',
                      'resumen' => "CONCAT(nombre,' · ',email)", 'url' => null],
];

/** WHERE base de una entidad (su filtro + condicion extra). */
function _archivoWhere(string $entidad, string $extra): string
{
    $f = ARCHIVABLES[$entidad]['filtro'];
    return 'WHERE ' . ($f ? "($f) AND " : '') . $extra;
}

/**
 * Archiva uno o varios registros. Devuelve cuantos se archivaron.
 * Efectos especiales:
 *   - proyecto: archiva tambien sus clientes (suscripciones) con la misma fecha.
 *   - usuario:  queda desactivado (no puede entrar).
 */
function archivar(string $entidad, array $ids, ?string $detalleLog = null): int
{
    if (!isset(ARCHIVABLES[$entidad])) {
        return 0;
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($n) => $n > 0)));
    if (!$ids) {
        return 0;
    }
    $cfg = ARCHIVABLES[$entidad];
    $tabla = $cfg['tabla'];
    $u = usuarioActual();
    $ahora = date('Y-m-d H:i:s');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $pdo = db();

    // Leer antes para dejar rastro de QUE se archivo.
    $st = $pdo->prepare("SELECT id, {$cfg['resumen']} AS resumen FROM `$tabla` "
        . _archivoWhere($entidad, "id IN ($in) AND archivado_en IS NULL"));
    $st->execute($ids);
    $filas = $st->fetchAll();
    if (!$filas) {
        return 0;
    }
    $reales = array_map('intval', array_column($filas, 'id'));
    $in2 = implode(',', array_fill(0, count($reales), '?'));

    $extra = $entidad === 'usuario' ? ', activo = 0' : '';
    $pdo->prepare("UPDATE `$tabla` SET archivado_en = ?, archivado_por = ? $extra WHERE id IN ($in2)")
        ->execute([$ahora, $u['id'] ?? null, ...$reales]);

    if ($entidad === 'proyecto') {
        $pdo->prepare("UPDATE suscripciones SET archivado_en = ?, archivado_por = ?
                        WHERE proyecto_id IN ($in2) AND archivado_en IS NULL")
            ->execute([$ahora, $u['id'] ?? null, ...$reales]);
    }

    foreach ($filas as $f) {
        registrarLog('archivar', $entidad, (int)$f['id'], $detalleLog ?? (string)$f['resumen']);
    }
    return count($filas);
}

/** Restaura un registro archivado. Devuelve true si se restauro. */
function restaurar(string $entidad, int $id): bool
{
    if (!isset(ARCHIVABLES[$entidad])) {
        return false;
    }
    $cfg = ARCHIVABLES[$entidad];
    $tabla = $cfg['tabla'];
    $pdo = db();

    $st = $pdo->prepare("SELECT archivado_en, {$cfg['resumen']} AS resumen FROM `$tabla` "
        . _archivoWhere($entidad, 'id = ? AND archivado_en IS NOT NULL'));
    $st->execute([$id]);
    $f = $st->fetch();
    if (!$f) {
        return false;
    }

    // Un cliente de plataforma no puede volver si su plataforma sigue archivada.
    if ($entidad === 'suscripcion') {
        $sp = $pdo->prepare('SELECT p.archivado_en FROM suscripciones s JOIN proyectos p ON p.id = s.proyecto_id WHERE s.id = ?');
        $sp->execute([$id]);
        if ($sp->fetchColumn()) {
            throw new RuntimeException('Primero restaura su plataforma (proyecto).');
        }
    }

    $pdo->prepare("UPDATE `$tabla` SET archivado_en = NULL, archivado_por = NULL WHERE id = ?")->execute([$id]);

    // El proyecto trae de vuelta los clientes que se archivaron con el.
    if ($entidad === 'proyecto') {
        $pdo->prepare('UPDATE suscripciones SET archivado_en = NULL, archivado_por = NULL
                        WHERE proyecto_id = ? AND archivado_en = ?')
            ->execute([$id, $f['archivado_en']]);
    }

    registrarLog('restaurar', $entidad, $id, (string)$f['resumen'] . ($entidad === 'usuario' ? ' (sigue inactivo: activalo en Admin)' : ''));
    return true;
}

/** Registros archivados de una entidad (para archivo.php). */
function archivados(string $entidad, string $q = '', int $limite = 500): array
{
    $cfg = ARCHIVABLES[$entidad];
    // Subconsulta: el resumen y el filtro usan columnas sin prefijo de la tabla.
    $sql = "SELECT x.id, x._resumen AS resumen, x.archivado_en, u.nombre AS archivado_por_nombre
              FROM (SELECT id, archivado_en, archivado_por, {$cfg['resumen']} AS _resumen
                      FROM `{$cfg['tabla']}` " . _archivoWhere($entidad, 'archivado_en IS NOT NULL') . ") x
              LEFT JOIN usuarios u ON u.id = x.archivado_por";
    $params = [];
    if ($q !== '') {
        $sql .= ' WHERE x._resumen LIKE ?';
        $params[] = "%$q%";
    }
    $sql .= " ORDER BY x.archivado_en DESC LIMIT $limite";
    try {
        $st = db()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    } catch (PDOException $e) {
        return [];   // BD sin migrar
    }
}

/** Cuantos archivados hay por entidad. */
function conteoArchivados(): array
{
    $out = [];
    foreach (ARCHIVABLES as $ent => $cfg) {
        try {
            $out[$ent] = (int)db()->query("SELECT COUNT(*) FROM `{$cfg['tabla']}` "
                . _archivoWhere($ent, 'archivado_en IS NOT NULL'))->fetchColumn();
        } catch (PDOException $e) {
            $out[$ent] = 0;
        }
    }
    return $out;
}

/* ===================================================================== *
 *  PURGAS PROGRAMADAS (eliminacion definitiva a los 2 años)
 * ===================================================================== */

/** Fecha/hora limite: lo archivado ANTES de esto ya cumplio los 2 años. */
function archivoLimiteVencido(): string
{
    return date('Y-m-d H:i:s', strtotime('-' . ARCHIVO_RETENCION_ANIOS . ' years'));
}

/** Tablas archivables sin repetir (cotizaciones y clientes valen por dos entidades). */
function _tablasArchivables(): array
{
    return array_values(array_unique(array_column(ARCHIVABLES, 'tabla')));
}

/**
 * Cuantos registros archivados caen en (desde, hasta] por entidad, y las
 * fechas real min/max. Sirve para el texto de la alerta.
 */
function archivoRango(?string $despuesDe, string $hasta): array
{
    $porEnt = []; $min = null; $max = null; $total = 0;
    foreach (ARCHIVABLES as $ent => $cfg) {
        $cond = 'archivado_en IS NOT NULL AND archivado_en <= ?' . ($despuesDe ? ' AND archivado_en > ?' : '');
        $params = $despuesDe ? [$hasta, $despuesDe] : [$hasta];
        $st = db()->prepare("SELECT COUNT(*) n, MIN(archivado_en) mn, MAX(archivado_en) mx FROM `{$cfg['tabla']}` "
            . _archivoWhere($ent, $cond));
        $st->execute($params);
        $r = $st->fetch();
        if ((int)$r['n'] > 0) {
            $porEnt[$ent] = (int)$r['n'];
            $total += (int)$r['n'];
            $min = $min === null || $r['mn'] < $min ? $r['mn'] : $min;
            $max = $max === null || $r['mx'] > $max ? $r['mx'] : $max;
        }
    }
    return ['total' => $total, 'por_entidad' => $porEnt, 'desde' => $min, 'hasta' => $max];
}

/**
 * Revisa y mantiene las purgas:
 *  1) Si hay archivados que cumplen 2 años en los proximos 5 dias y no estan
 *     cubiertos por ninguna purga, crea una (o amplia la pendiente).
 *  2) Ejecuta las purgas APROBADAS sobre lo que ya cumplio los 2 años.
 */
function revisarPurgas(bool $forzar = false): void
{
    if (!$forzar) {
        $ultima = $_SESSION['purgas_revisadas'] ?? 0;
        if (time() - $ultima < 600) {
            return;
        }
    }
    $_SESSION['purgas_revisadas'] = time();

    try {
        $pdo = db();
        // Todo lo archivado antes de este instante cumple los 2 años en <= 5 dias.
        $corteAviso = date('Y-m-d H:i:s', strtotime('+' . ARCHIVO_AVISO_DIAS . ' days -' . ARCHIVO_RETENCION_ANIOS . ' years'));
        $cubierto = $pdo->query('SELECT MAX(corte) FROM archivo_purgas')->fetchColumn() ?: null;

        if ($cubierto === null || $cubierto < $corteAviso) {
            $rango = archivoRango($cubierto, $corteAviso);
            if ($rango['total'] > 0) {
                $pend = $pdo->query("SELECT id FROM archivo_purgas WHERE estado = 'pendiente' ORDER BY id DESC LIMIT 1")->fetchColumn();
                if ($pend) {
                    // Aun no aprobada: se amplia (el aviso muestra el rango completo).
                    $pdo->prepare('UPDATE archivo_purgas SET corte = ? WHERE id = ?')->execute([$corteAviso, $pend]);
                } else {
                    $fecha = date('Y-m-d', strtotime($rango['desde'] . ' +' . ARCHIVO_RETENCION_ANIOS . ' years'));
                    $pdo->prepare('INSERT INTO archivo_purgas (desde, corte, fecha_programada) VALUES (?,?,?)')
                        ->execute([$rango['desde'], $corteAviso, $fecha]);
                    registrarLog('estado', 'sistema', (int)$pdo->lastInsertId(),
                        "Eliminacion programada: {$rango['total']} registro(s) archivado(s) cumplen 2 años el $fecha (requiere aprobacion)");
                }
            }
        }

        ejecutarPurgasAprobadas();
    } catch (Throwable $e) {
        // BD sin migrar o tabla inexistente: el CRM sigue funcionando.
    }
}

/**
 * Elimina DEFINITIVAMENTE lo cubierto por purgas aprobadas que ya cumplio
 * los 2 años. Lo que aun no los cumple espera (la purga sigue 'aprobada').
 */
function ejecutarPurgasAprobadas(): int
{
    $pdo = db();
    $limite = archivoLimiteVencido();
    $total = 0;
    $purgas = $pdo->query("SELECT * FROM archivo_purgas WHERE estado = 'aprobada' ORDER BY corte")->fetchAll();
    foreach ($purgas as $p) {
        $hasta = min($p['corte'], $limite);
        $n = 0;
        foreach (ARCHIVABLES as $ent => $cfg) {
            $st = $pdo->prepare("SELECT id, {$cfg['resumen']} AS resumen FROM `{$cfg['tabla']}` "
                . _archivoWhere($ent, 'archivado_en IS NOT NULL AND archivado_en <= ?'));
            $st->execute([$hasta]);
            $filas = $st->fetchAll();
            if (!$filas) {
                continue;
            }
            $ids = array_map('intval', array_column($filas, 'id'));
            $in = implode(',', array_fill(0, count($ids), '?'));
            $pdo->prepare("DELETE FROM `{$cfg['tabla']}` WHERE id IN ($in)")->execute($ids);
            foreach ($filas as $f) {
                registrarLog('purgar', $ent, (int)$f['id'], (string)$f['resumen'] . " · purga #{$p['id']}");
            }
            $n += count($filas);
        }
        $terminada = $p['corte'] <= $limite;
        $pdo->prepare('UPDATE archivo_purgas SET eliminados = eliminados + ?, estado = ?, ejecutado_en = ? WHERE id = ?')
            ->execute([$n, $terminada ? 'ejecutada' : 'aprobada', $terminada ? date('Y-m-d H:i:s') : null, $p['id']]);
        $total += $n;
    }
    return $total;
}

/** Aprueba una purga programada (solo admin). Ejecuta en el acto lo que ya vencio. */
function aprobarPurga(int $id): int
{
    $u = usuarioActual();
    $st = db()->prepare("UPDATE archivo_purgas SET estado = 'aprobada', aprobado_por = ?, aprobado_nombre = ?, aprobado_en = NOW()
                          WHERE id = ? AND estado = 'pendiente'");
    $st->execute([$u['id'] ?? null, $u['nombre'] ?? null, $id]);
    if ($st->rowCount() === 0) {
        return 0;
    }
    registrarLog('estado', 'sistema', $id, 'Eliminacion programada #' . $id . ' APROBADA');
    return ejecutarPurgasAprobadas();
}

/**
 * Purgas pendientes o aprobadas aun no terminadas, con su rango y conteo
 * actual (los restaurados ya no cuentan).
 */
function purgasVigentes(): array
{
    try {
        $filas = db()->query("SELECT * FROM archivo_purgas WHERE estado IN ('pendiente','aprobada') ORDER BY corte")->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
    $out = [];
    $anterior = null;
    try {
        $prev = db()->query("SELECT MAX(corte) FROM archivo_purgas WHERE estado = 'ejecutada'")->fetchColumn();
        $anterior = $prev ?: null;
    } catch (PDOException $e) {}
    foreach ($filas as $p) {
        $rango = archivoRango($anterior, $p['corte']);
        $anterior = $p['corte'];
        if ($rango['total'] === 0) {
            continue;   // nada pendiente en ese rango (se restauro o ya se elimino)
        }
        $p['rango'] = $rango;
        // La fecha sale de los datos vivos: lo mas antiguo que aun queda + 2 años.
        if ($rango['desde']) {
            $p['fecha_programada'] = date('Y-m-d', strtotime($rango['desde'] . ' +' . ARCHIVO_RETENCION_ANIOS . ' years'));
        }
        $p['dias'] = (int)floor((strtotime($p['fecha_programada']) - strtotime(date('Y-m-d'))) / 86400);
        $out[] = $p;
    }
    return $out;
}

/** Texto de la alerta de una purga. */
function textoPurga(array $p): string
{
    $r = $p['rango'];
    $desde = $r['desde'] ? date('d/m/Y', strtotime($r['desde'])) : '—';
    $hasta = $r['hasta'] ? date('d/m/Y', strtotime($r['hasta'])) : '—';
    $cuando = $p['dias'] > 0 ? "en {$p['dias']} día(s) (" . date('d/m/Y', strtotime($p['fecha_programada'])) . ')'
        : 'desde el ' . date('d/m/Y', strtotime($p['fecha_programada']));
    return "Los datos archivados del $desde al $hasta ({$r['total']} registro(s)) se van a eliminar $cuando.";
}
