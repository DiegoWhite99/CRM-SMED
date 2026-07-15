<?php
/**
 * CONSOLA SQL + GESTOR DE EVENTOS  ·  CRM SMED  (solo admin)
 * -----------------------------------------------------------------
 * Dos pestañas:
 *   ?tab=sql      Consola SQL de SOLO LECTURA (terminal).
 *   ?tab=eventos  Gestor de eventos: la bitacora de auditoria, filtrable.
 *
 * La consola nunca escribe. Barreras, de fuera hacia dentro:
 *   1. Solo rol admin.
 *   2. Validador: una sola sentencia, que empiece por SELECT/SHOW/DESCRIBE/EXPLAIN,
 *      sin comentarios SQL y sin palabras de escritura ni de acceso a ficheros.
 *   3. LIMIT forzado (SQL_MAX_FILAS) si la consulta no trae uno.
 *   4. Conexion de solo lectura si config.php define 'db_ro' (ver includes/db.php).
 *   5. Toda consulta ejecutada (o rechazada) queda registrada en el gestor de eventos.
 */
require __DIR__ . '/includes/bootstrap.php';
// Entra quien tenga alguno de los tres; cada bloque se comprueba aparte.
requireLogin();
if (!puede('sql') && !puede('reportes') && !puede('eventos')) {
    http_response_code(403);
    exit('No tienes permiso para esta seccion. Pide acceso a un administrador.');
}

const SQL_MAX_FILAS = 200;

/** Sentencias de lectura admitidas. */
const SQL_VERBOS_OK = ['select', 'show', 'describe', 'desc', 'explain'];

/** Palabras que jamas pueden aparecer: escriben, alteran o tocan ficheros. */
const SQL_PROHIBIDO = [
    'insert', 'update', 'delete', 'drop', 'alter', 'create', 'truncate',
    'replace', 'rename', 'grant', 'revoke', 'commit', 'rollback',
    'call', 'handler', 'lock', 'unlock', 'flush', 'kill', 'shutdown',
    'outfile', 'dumpfile', 'load_file', 'load', 'into',
    'sleep', 'benchmark', 'set',
];

/** Valida la consulta. Devuelve el error (string) o null si es segura. */
function validarSql(string $sql): ?string
{
    $sql = trim($sql);
    if ($sql === '') {
        return 'Escribe una consulta.';
    }
    if (preg_match('~(--|#|/\*)~', $sql)) {
        return 'No se admiten comentarios SQL (--, # o /* */).';
    }
    $sinFinal = rtrim($sql, "; \t\n\r");
    if (str_contains($sinFinal, ';')) {
        return 'Solo se admite UNA sentencia (sin ";" intermedios).';
    }
    if (!preg_match('/^\s*([a-z]+)/i', $sinFinal, $m)
        || !in_array(strtolower($m[1]), SQL_VERBOS_OK, true)) {
        return 'Solo se admiten consultas de lectura: ' . strtoupper(implode(', ', SQL_VERBOS_OK)) . '.';
    }
    foreach (SQL_PROHIBIDO as $palabra) {
        if (preg_match('/\b' . preg_quote($palabra, '/') . '\b/i', $sinFinal)) {
            return 'Palabra no permitida en una consulta de lectura: ' . strtoupper($palabra) . '.';
        }
    }
    return null;
}

/** Añade LIMIT si la consulta es un SELECT y no trae uno. */
function conLimite(string $sql): string
{
    $sql = rtrim(trim($sql), "; \t\n\r");
    if (!preg_match('/^\s*select\b/i', $sql)) {
        return $sql; // SHOW / DESCRIBE / EXPLAIN devuelven poco
    }
    if (preg_match('/\blimit\s+\d+/i', $sql)) {
        return $sql;
    }
    return $sql . ' LIMIT ' . SQL_MAX_FILAS;
}

/* ----------------------------------------------------------------- *
 *  PURGAR el ruido de la bitacora: las consultas SQL que uno mismo
 *  lanza ensucian el registro. Se borran SOLO esas.
 *
 *  NO se tocan: borrados, ediciones, logins ni los intentos de consulta
 *  RECHAZADOS (esos son señal de alarma y deben quedarse).
 *  La propia purga queda registrada: quien la hizo y cuantas borro.
 * ----------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['op'] ?? '') === 'purgar_sql') {
    verificarCsrf();
    requireRol('admin');   // borrar bitacora es cosa de admin

    $st = db()->prepare(
        "DELETE FROM auditoria
          WHERE accion = 'consulta_sql'
            AND (datos IS NULL OR datos NOT LIKE '%rechazada%')"
    );
    $st->execute();
    $n = $st->rowCount();

    registrarLog('eliminar', 'sistema', null,
        "Purga de la bitacora: $n consulta(s) SQL borradas (se conservan las rechazadas)",
        ['purgadas' => $n]);

    flash($n > 0
        ? "$n consulta(s) SQL borradas del registro."
        : 'No habia consultas SQL que borrar.');
    redirect('sql.php#eventos');
}

/* ----------------------------------------------------------------- *
 *  VACIAR todo el gestor de eventos. Borra TODA la bitacora de golpe.
 *  Es destructivo (se pierde la trazabilidad), asi que: solo admin,
 *  doble confirmacion en el navegador, y deja una unica huella nueva
 *  que dice quien la vacio, cuando y cuantos eventos habia.
 * ----------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['op'] ?? '') === 'vaciar_eventos') {
    verificarCsrf();
    requireRol('admin');

    $n = (int) db()->query('SELECT COUNT(*) FROM auditoria')->fetchColumn();
    db()->exec('DELETE FROM auditoria');

    // Esta huella queda como primer (y unico) evento tras el vaciado.
    registrarLog('eliminar', 'sistema', null,
        "Se vacio el gestor de eventos: $n evento(s) borrados",
        ['vaciados' => $n]);

    flash($n > 0
        ? "Registro vaciado: $n evento(s) borrados."
        : 'El registro ya estaba vacio.');
    redirect('sql.php#eventos');
}

/* ----------------------------------------------------------------- *
 *  EXPORTAR el resultado de una consulta a Excel / CSV.
 *  Se re-ejecuta la consulta (ya validada) por la conexion de solo
 *  lectura. Requiere el permiso de consola SQL.
 * ----------------------------------------------------------------- */
if (in_array($_GET['export'] ?? '', ['csv', 'xlsx'], true) && puede('sql')) {
    require __DIR__ . '/includes/export.php';
    $sqlExport = trim($_GET['sql'] ?? '');
    $err = validarSql($sqlExport);
    if ($err === null) {
        try {
            $st = dbReadOnly()->query(conLimite($sqlExport));
            $filasEx = $st->fetchAll();
            $cols = $filasEx ? array_keys($filasEx[0]) : [];
            // Cada valor como texto: en una consulta libre no sabemos que es
            // numero de verdad y que es un ID; el texto nunca miente.
            $datos = array_map(fn($f) => array_map(
                fn($v) => $v === null ? '' : (string)$v, array_values($f)
            ), $filasEx);
            registrarLog('consulta_sql', 'sistema', null, 'Exporto a ' . $_GET['export'] . ': ' . $sqlExport,
                ['filas' => count($filasEx), 'formato' => $_GET['export']]);
            despacharExport('consulta_sql', $cols, $datos);
        } catch (PDOException $e) {
            http_response_code(400);
            exit('La consulta no se pudo exportar: ' . e($e->getMessage()));
        }
    } else {
        http_response_code(400);
        exit('Consulta no valida para exportar: ' . e($err));
    }
}

/* ================================================================= *
 *  BLOQUE 1 · CONSOLA SQL
 * ================================================================= */
$consulta  = trim($_POST['sql'] ?? $_GET['sql'] ?? '');
$error     = null;
$filas     = [];
$columnas  = [];
$ejecutada = '';
$ms        = 0.0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $consulta !== '') {
    verificarCsrf();
    $error = validarSql($consulta);

    if ($error === null) {
        $ejecutada = conLimite($consulta);
        try {
            $t0 = microtime(true);
            $st = dbReadOnly()->query($ejecutada);
            $filas = $st->fetchAll();
            $ms = (microtime(true) - $t0) * 1000;
            $columnas = $filas ? array_keys($filas[0]) : [];

            registrarLog('consulta_sql', 'sistema', null, $ejecutada,
                ['filas' => count($filas), 'ms' => round($ms, 1)]);
        } catch (PDOException $e) {
            $error = 'La base de datos rechazo la consulta: ' . $e->getMessage();
            registrarLog('consulta_sql', 'sistema', null, $ejecutada, ['error' => $e->getMessage()]);
        }
    } else {
        // Un intento rechazado tambien deja rastro.
        registrarLog('consulta_sql', 'sistema', null, $consulta, ['rechazada' => $error]);
    }
}

$ejemplos = [
    'Ordenes de pago (vista orden_de_pago)'
        => "SELECT numero, cotizacion_origen, cliente_nombre, total, estado\nFROM orden_de_pago\nORDER BY id DESC",
    'Cotizaciones (vista cotizacion)'
        => "SELECT numero, cliente_nombre, total, estado\nFROM cotizacion\nORDER BY id DESC",
    'Trazabilidad: cotizacion -> orden'
        => "SELECT c.numero AS cotizacion, c.estado, o.numero AS orden_generada, o.total\nFROM cotizaciones c\nLEFT JOIN cotizaciones o ON o.origen_id = c.id\nWHERE c.tipo = 'cotizacion'\nORDER BY c.id DESC",
    'Cotizaciones por encima de $500.000'
        => "SELECT numero, cliente_nombre, total, estado\nFROM cotizaciones\nWHERE total > 500000\nORDER BY total DESC",
    'Total facturado por cliente'
        => "SELECT cliente_nombre, COUNT(*) AS docs, SUM(total) AS suma\nFROM cotizaciones\nGROUP BY cliente_nombre\nORDER BY suma DESC",
    'Servicios mas cotizados'
        => "SELECT i.descripcion, COUNT(*) AS veces, SUM(i.subtotal) AS vendido\nFROM cotizacion_items i\nWHERE i.tipo_origen = 'servicio'\nGROUP BY i.descripcion\nORDER BY veces DESC",
    'Margen promedio por linea'
        => "SELECT descripcion, AVG(margen_pct) AS margen_medio\nFROM cotizacion_items\nWHERE base_es_costo = 1\nGROUP BY descripcion\nORDER BY margen_medio DESC",
    'Ultimos eventos registrados'
        => "SELECT creado_en, usuario_nombre, accion, entidad, detalle\nFROM auditoria\nORDER BY id DESC",
];

/* ================================================================= *
 *  BLOQUE 2 · GESTOR DE EVENTOS  (va debajo, en la misma pagina)
 * ================================================================= */
$fUsuario = (int)($_GET['usuario'] ?? 0);
$fAccion  = $_GET['accion'] ?? '';
$fEntidad = $_GET['entidad'] ?? '';
$desde    = trim($_GET['desde'] ?? '');
$hasta    = trim($_GET['hasta'] ?? '');
$q        = trim($_GET['q'] ?? '');
$pagina   = max(1, (int)($_GET['p'] ?? 1));
$porPag   = 50;

$esFecha = fn($f) => $f !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) === 1;

$tablaLista = true;
$totalEv = 0;
$totalEvTodos = 0;   // total real sin filtros (lo que borra "Vaciar el registro")
$eventos = [];
$usuarios = [];
$paginas = 1;
$purgables = 0;

$where  = [];
$params = [];
if ($fUsuario > 0)                     { $where[] = 'a.usuario_id = ?'; $params[] = $fUsuario; }
if (isset(AUDIT_ACCIONES[$fAccion]))   { $where[] = 'a.accion = ?';     $params[] = $fAccion; }
if (isset(AUDIT_ENTIDADES[$fEntidad])) { $where[] = 'a.entidad = ?';    $params[] = $fEntidad; }
if ($esFecha($desde))                  { $where[] = 'a.creado_en >= ?'; $params[] = $desde . ' 00:00:00'; }
if ($esFecha($hasta))                  { $where[] = 'a.creado_en <= ?'; $params[] = $hasta . ' 23:59:59'; }
if ($q !== '')                         { $where[] = 'a.detalle LIKE ?'; $params[] = "%$q%"; }
$sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';

try {
    $stC = db()->prepare("SELECT COUNT(*) FROM auditoria a$sqlWhere");
    $stC->execute($params);
    $totalEv = (int)$stC->fetchColumn();

    $offset = ($pagina - 1) * $porPag;
    $st = db()->prepare(
        "SELECT a.*, u.nombre AS usuario_actual
           FROM auditoria a
           LEFT JOIN usuarios u ON u.id = a.usuario_id
           $sqlWhere
          ORDER BY a.id DESC
          LIMIT $porPag OFFSET $offset"
    );
    $st->execute($params);
    $eventos = $st->fetchAll();

    $totalEvTodos = (int) db()->query('SELECT COUNT(*) FROM auditoria')->fetchColumn();

    // Cuantas consultas SQL se pueden purgar (las rechazadas NO se cuentan).
    $purgables = (int) db()->query(
        "SELECT COUNT(*) FROM auditoria
          WHERE accion = 'consulta_sql'
            AND (datos IS NULL OR datos NOT LIKE '%rechazada%')"
    )->fetchColumn();
} catch (PDOException $e) {
    $tablaLista = false;
}

$usuarios = db()->query('SELECT id, nombre FROM usuarios ORDER BY nombre')->fetchAll();
$paginas  = max(1, (int)ceil($totalEv / $porPag));

/** Conserva los filtros al cambiar de pagina (y vuelve al bloque de eventos). */
function urlPagina(int $p): string
{
    return 'sql.php?' . http_build_query(array_merge($_GET, ['p' => $p])) . '#eventos';
}

require __DIR__ . '/includes/metricas.php';
$m = metricas(12);

$titulo = 'SQL';
require __DIR__ . '/includes/layout_header.php';
?>
<div class="page-head">
  <h1>SQL <span class="muted">(consola, metricas y eventos)</span></h1>
</div>

<nav class="subnav">
  <a href="#consola">Consola SQL</a>
  <a href="#metricas">Graficos y metricas</a>
  <a href="#eventos">Gestor de eventos</a>
</nav>

<h2 class="bloque-tit" id="consola">Consola SQL <span class="muted">(solo lectura)</span></h2>

<!-- ============================ CONSOLA SQL ============================ -->
<form method="post">
  <?= csrfField() ?>
  <textarea name="sql" class="sql-box" rows="16" spellcheck="false" autocapitalize="off"
            autocomplete="off" autocorrect="off"
            placeholder="SELECT numero, cliente_nombre, total&#10;FROM cotizaciones&#10;ORDER BY total DESC"><?= e($consulta) ?></textarea>

  <div class="sql-acciones">
    <select id="ejemplos">
      <option value="">Cargar un ejemplo...</option>
      <?php foreach ($ejemplos as $nombre => $sqlEj): ?>
        <option value="<?= e($sqlEj) ?>"><?= e($nombre) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn--primary">Ejecutar</button>
    <?php if (!$error && $filas): $qE = fn($fmt) => 'sql.php?' . http_build_query(['export' => $fmt, 'sql' => $ejecutada]); ?>
      <span class="sql-export">
        <a href="<?= e($qE('xlsx')) ?>" class="btn btn--ghost btn--sm">⬇ Excel</a>
        <a href="<?= e($qE('csv')) ?>" class="btn btn--ghost btn--sm">⬇ CSV</a>
      </span>
    <?php endif; ?>
  </div>

  <p class="sql-ayuda">
    Solo <?= strtoupper(implode(' / ', SQL_VERBOS_OK)) ?> · maximo <?= SQL_MAX_FILAS ?> filas ·
    <code>Ctrl + Enter</code> ejecuta.
    <?php if (!tieneConexionRO()): ?>
      <br>Esta consola usa el usuario normal de la BD. Para blindarla del todo en produccion,
      crea un usuario MySQL con permiso <code>SELECT</code> y declaralo como <code>db_ro</code>
      en <code>includes/config.php</code>.
    <?php endif; ?>
  </p>
</form>

<?php if ($error): ?>
  <div class="sql-error">✗ <?= e($error) ?></div>
<?php endif; ?>

<?php if (!$error && $ejecutada !== ''): ?>
  <p class="sql-meta">
    &gt; <strong><?= count($filas) ?></strong> fila(s) en <?= number_format($ms, 1, ',', '.') ?> ms
    <?php if (count($filas) === SQL_MAX_FILAS): ?> · limitado a <?= SQL_MAX_FILAS ?> filas<?php endif; ?>
    <?php if ($filas): ?> · usa los botones <strong>Excel</strong> / <strong>CSV</strong> de arriba para descargar<?php endif; ?>
  </p>

  <?php if ($filas): ?>
    <div class="sql-salida">
      <table class="table--sql">
        <thead>
          <tr><?php foreach ($columnas as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr>
        </thead>
        <tbody>
          <?php foreach ($filas as $f): ?>
            <tr><?php foreach ($columnas as $c): ?>
              <td><?= $f[$c] === null ? '<span class="nulo">NULL</span>' : e((string)$f[$c]) ?></td>
            <?php endforeach; ?></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <p class="sql-vacio">&gt; la consulta no devolvio filas.</p>
  <?php endif; ?>
<?php endif; ?>

<!-- ======================= GRAFICOS Y METRICAS ========================= -->
<?php
/** Barra horizontal con etiqueta y valor siempre visibles (nunca solo color). */
function barraH(string $etiqueta, float $valor, float $max, string $texto, string $color = '#1769e0', ?string $sub = null): void
{
    // Un cero no dibuja barra: la pista vacia ya dice "nada".
    $pct = ($valor > 0 && $max > 0) ? max(2, round($valor / $max * 100)) : 0;
    ?>
    <div class="barra">
      <div class="barra__cab">
        <span class="barra__nom" title="<?= e($etiqueta) ?>"><?= e($etiqueta) ?></span>
        <span class="barra__val"><?= e($texto) ?><?= $sub ? ' <span class="muted">' . e($sub) . '</span>' : '' ?></span>
      </div>
      <div class="barra__pista">
        <?php if ($pct > 0): ?>
          <div class="barra__fill" style="width:<?= $pct ?>%;background:<?= e($color) ?>"></div>
        <?php endif; ?>
      </div>
    </div>
    <?php
}

$kpi = $m['kpi'];
$maxMes = max(array_map(fn($x) => $x['suma'], $m['serieMes'])) ?: 1;
$totalEstados = array_sum($m['estados']);
$colorEstado = [
    'borrador'  => '#8a93a2',   // neutro: aun no es nada
    'enviada'   => '#1769e0',   // en curso
    'aprobada'  => '#1f9d57',   // bien
    'rechazada' => '#d83a3a',   // mal
];
?>
<section class="eventos" id="metricas">
  <h2>Graficos y metricas</h2>
  <p class="muted">Sobre las cotizaciones y ordenes registradas. Se actualiza solo.</p>

  <div class="cards">
    <div class="card">
      <span class="card__label">Cotizado</span>
      <span class="card__num"><?= money($kpi['cotizado']) ?></span>
      <span class="muted"><?= (int)$kpi['n_cot'] ?> cotizacion(es)</span>
    </div>
    <div class="card">
      <span class="card__label">Aprobado</span>
      <span class="card__num" style="color:#1f9d57"><?= money($kpi['aprobado']) ?></span>
      <span class="muted"><?= (int)$kpi['n_aprobadas'] ?> aprobada(s) · <?= (int)$kpi['conversion'] ?>% de conversion</span>
    </div>
    <div class="card">
      <span class="card__label">Utilidad estimada</span>
      <span class="card__num"><?= money($kpi['utilidad']) ?></span>
      <span class="muted">margen medio <?= (int)$kpi['margen'] ?>%</span>
    </div>
    <div class="card">
      <span class="card__label">Ordenes de pago</span>
      <span class="card__num"><?= (int)$kpi['n_ordenes'] ?></span>
      <span class="muted"><?= money($kpi['ordenes_suma']) ?> por cobrar</span>
    </div>
    <div class="card">
      <span class="card__label">MRR (plataformas)</span>
      <span class="card__num" style="color:#1f9d57"><?= money($m['saas']['mrr']) ?></span>
      <span class="muted">
        <?= (int)$m['saas']['activos'] ?> suscripcion(es) ·
        <?= (int)$m['saas']['b2b'] ?> B2B / <?= (int)$m['saas']['b2c'] ?> B2C
      </span>
    </div>
  </div>

  <div class="graf-grid">
    <!-- Cotizado por mes -->
    <section class="panel">
      <h3 class="graf-tit">Cotizado por mes <span class="muted">(ultimos 12)</span></h3>
      <?php if ($kpi['n_cot'] == 0): ?>
        <p class="empty">Aun no hay cotizaciones.</p>
      <?php else: ?>
        <div class="graf-mes">
          <?php foreach ($m['serieMes'] as $mes):
            $alto = $maxMes > 0 ? round($mes['suma'] / $maxMes * 100) : 0;
            $esMax = $mes['suma'] > 0 && $mes['suma'] >= $maxMes; ?>
            <div class="graf-mes__col" title="<?= e($mes['etiqueta'] . ' ' . $mes['anio']) ?>: <?= e(money($mes['suma'])) ?> · <?= (int)$mes['n'] ?> doc.">
              <span class="graf-mes__val<?= $esMax ? ' is-max' : '' ?>"><?= $mes['suma'] > 0 ? e(moneyCorto($mes['suma'])) : '' ?></span>
              <div class="graf-mes__pista">
                <div class="graf-mes__barra" style="height:<?= max($mes['suma'] > 0 ? 3 : 0, $alto) ?>%"></div>
              </div>
              <span class="graf-mes__lbl"><?= e($mes['etiqueta']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
        <p class="hint">Pasa el raton por una barra para ver el detalle.</p>
      <?php endif; ?>
    </section>

    <!-- Cotizaciones por estado -->
    <section class="panel">
      <h3 class="graf-tit">Cotizaciones por estado</h3>
      <?php if ($totalEstados === 0): ?>
        <p class="empty">Aun no hay cotizaciones.</p>
      <?php else: ?>
        <?php foreach ($m['estados'] as $est => $n):
          barraH(ucfirst($est), $n, max($m['estados']), (string)$n,
                 $colorEstado[$est], $totalEstados ? round($n / $totalEstados * 100) . '%' : null);
        endforeach; ?>
      <?php endif; ?>
    </section>

    <!-- Top clientes -->
    <section class="panel">
      <h3 class="graf-tit">Clientes que mas facturan</h3>
      <?php if (!$m['topClientes']): ?>
        <p class="empty">Sin datos todavia.</p>
      <?php else: $maxC = max(array_map(fn($c) => (float)$c['suma'], $m['topClientes'])) ?: 1; ?>
        <?php foreach ($m['topClientes'] as $c):
          barraH($c['nombre'], (float)$c['suma'], $maxC, money($c['suma']), '#1769e0',
                 $c['n'] > 1 ? $c['n'] . ' doc.' : null);
        endforeach; ?>
      <?php endif; ?>
    </section>

    <!-- Top servicios/productos -->
    <section class="panel">
      <h3 class="graf-tit">Servicios y productos mas vendidos</h3>
      <?php if (!$m['topItems']): ?>
        <p class="empty">Sin datos todavia.</p>
      <?php else: $maxI = max(array_map(fn($i) => (float)$i['suma'], $m['topItems'])) ?: 1; ?>
        <?php foreach ($m['topItems'] as $i):
          barraH($i['nombre'], (float)$i['suma'], $maxI, money($i['suma']), '#1769e0',
                 'x' . (int)$i['n']);
        endforeach; ?>
      <?php endif; ?>
    </section>

    <!-- MRR por plataforma -->
    <?php if ($m['saas']['porProyecto']): ?>
    <section class="panel">
      <h3 class="graf-tit">MRR por plataforma <span class="muted">(al mes)</span></h3>
      <?php $maxP = max(array_map(fn($p) => (float)$p['mrr'], $m['saas']['porProyecto'])) ?: 1;
        foreach ($m['saas']['porProyecto'] as $p):
          barraH(trim(($p['emoji'] ?? '') . ' ' . $p['nombre']), (float)$p['mrr'], $maxP,
                 money($p['mrr']), '#1f9d57', $p['n'] . ' cliente(s)');
        endforeach; ?>
    </section>
    <?php endif; ?>

    <!-- Top asuntos -->
    <?php if ($m['topAsuntos']): ?>
    <section class="panel">
      <h3 class="graf-tit">Asuntos que mas facturan</h3>
      <?php $maxA = max(array_map(fn($a) => (float)$a['suma'], $m['topAsuntos'])) ?: 1;
        foreach ($m['topAsuntos'] as $a):
          barraH($a['nombre'], (float)$a['suma'], $maxA, money($a['suma']), '#1769e0',
                 $a['n'] . ' doc.');
        endforeach; ?>
    </section>
    <?php endif; ?>
  </div>
</section>

<!-- ========================= GESTOR DE EVENTOS ========================= -->
<section class="eventos" id="eventos">
  <div class="page-head" style="margin-bottom:6px">
    <h2 style="margin:0">Gestor de eventos</h2>
    <?php if (tieneRol('admin')): ?>
      <div class="inline" style="display:flex;gap:8px;flex-wrap:wrap">
        <?php if ($purgables > 0): ?>
          <form method="post" class="inline"
                onsubmit="return confirm('Borrar <?= $purgables ?> consulta(s) SQL del registro?\n\nSolo se quitan las consultas de la consola. NO se tocan los borrados, ediciones, logins ni los intentos rechazados.');">
            <?= csrfField() ?>
            <input type="hidden" name="op" value="purgar_sql">
            <button class="btn btn--ghost btn--sm">🧹 Borrar consultas SQL (<?= $purgables ?>)</button>
          </form>
        <?php endif; ?>
        <?php if ($totalEvTodos > 0): ?>
          <form method="post" class="inline"
                onsubmit="return confirm('¿VACIAR TODO el gestor de eventos?\n\nSe borraran los <?= $totalEvTodos ?> evento(s): logins, creaciones, ediciones, borrados y consultas. Esto NO se puede deshacer y se pierde la trazabilidad.') &amp;&amp; confirm('Ultima confirmacion: se borran los <?= $totalEvTodos ?> eventos. ¿Seguro?');">
            <?= csrfField() ?>
            <input type="hidden" name="op" value="vaciar_eventos">
            <button class="btn btn--danger btn--sm">🗑 Vaciar el registro (<?= number_format($totalEvTodos, 0, ',', '.') ?>)</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
  <p class="muted">Quien hizo que y cuando: creaciones, ediciones, borrados, cambios de
    estado, inicios de sesion y consultas SQL.</p>

<?php if (!$tablaLista): ?>
  <div class="flash flash--error">
    Falta la tabla <code>auditoria</code>. Importa <code>database/04_logs.sql</code> en la base de datos.
  </div>
<?php else: ?>

  <form method="get" class="filtros filtros--grid" action="sql.php#eventos">
    <label class="filtro"><span>Usuario</span>
      <select name="usuario">
        <option value="">Todos</option>
        <?php foreach ($usuarios as $u): ?>
          <option value="<?= (int)$u['id'] ?>" <?= $fUsuario === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['nombre']) ?></option>
        <?php endforeach; ?>
      </select></label>

    <label class="filtro"><span>Evento</span>
      <select name="accion">
        <option value="">Todos</option>
        <?php foreach (AUDIT_ACCIONES as $v => $t): ?>
          <option value="<?= e($v) ?>" <?= $fAccion === $v ? 'selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select></label>

    <label class="filtro"><span>Entidad</span>
      <select name="entidad">
        <option value="">Todas</option>
        <?php foreach (AUDIT_ENTIDADES as $v => $t): ?>
          <option value="<?= e($v) ?>" <?= $fEntidad === $v ? 'selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select></label>

    <label class="filtro"><span>Desde</span>
      <input type="date" name="desde" value="<?= e($desde) ?>"></label>

    <label class="filtro"><span>Hasta</span>
      <input type="date" name="hasta" value="<?= e($hasta) ?>"></label>

    <label class="filtro"><span>Buscar</span>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="En el detalle..."></label>

    <div class="filtro filtro--acciones">
      <button class="btn btn--primary btn--sm">Filtrar</button>
      <a href="sql.php#eventos" class="btn btn--ghost btn--sm">Limpiar filtros</a>
    </div>
  </form>

  <p class="filtro-resumen muted"><?= number_format($totalEv, 0, ',', '.') ?> evento(s) registrados</p>

  <div class="table-wrap">
  <table class="table">
    <thead>
      <tr><th>Fecha</th><th>Usuario</th><th>Evento</th><th>Entidad</th><th>Detalle</th><th>IP</th></tr>
    </thead>
    <tbody>
      <?php if (!$eventos): ?>
        <tr><td colspan="6" class="empty">No hay eventos que coincidan con el filtro.</td></tr>
      <?php endif; ?>
      <?php foreach ($eventos as $l): ?>
        <tr>
          <td><?= e(date('d/m/Y H:i', strtotime($l['creado_en']))) ?></td>
          <td><?= e($l['usuario_actual'] ?? $l['usuario_nombre'] ?? '—') ?></td>
          <td><span class="log-accion log-<?= e($l['accion']) ?>"><?= e(accionLabel($l['accion'])) ?></span></td>
          <td><span class="badge"><?= e(entidadLabel($l['entidad'])) ?><?= $l['entidad_id'] ? ' #' . (int)$l['entidad_id'] : '' ?></span></td>
          <td<?= $l['datos'] ? ' title="' . e($l['datos']) . '"' : '' ?>><?= e($l['detalle'] ?: '—') ?></td>
          <td class="muted"><?= e($l['ip'] ?: '—') ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>

  <?php if ($paginas > 1): ?>
    <div class="filtros" style="margin-top:14px">
      <?php if ($pagina > 1): ?>
        <a href="<?= e(urlPagina($pagina - 1)) ?>" class="btn btn--ghost btn--sm">&larr; Anteriores</a>
      <?php endif; ?>
      <span class="muted">Pagina <?= $pagina ?> de <?= $paginas ?></span>
      <?php if ($pagina < $paginas): ?>
        <a href="<?= e(urlPagina($pagina + 1)) ?>" class="btn btn--ghost btn--sm">Siguientes &rarr;</a>
      <?php endif; ?>
    </div>
  <?php endif; ?>

<?php endif; ?>
</section>

<script>
document.getElementById('ejemplos').addEventListener('change', function () {
  if (this.value) document.querySelector('textarea[name="sql"]').value = this.value;
  this.value = '';
});
// Ctrl/Cmd + Enter ejecuta, como en una consola de verdad.
document.querySelector('textarea[name="sql"]').addEventListener('keydown', function (ev) {
  if ((ev.ctrlKey || ev.metaKey) && ev.key === 'Enter') this.form.submit();
});
</script>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
