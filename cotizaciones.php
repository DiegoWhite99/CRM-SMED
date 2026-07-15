<?php
require __DIR__ . '/includes/bootstrap.php';
requierePermiso('cotizaciones');

$tipo = ((($_GET['tipo'] ?? $_POST['tipo'] ?? '') === 'orden')) ? 'orden' : 'cotizacion';
$esOrden = $tipo === 'orden';
$volver = 'cotizaciones.php' . ($esOrden ? '?tipo=orden' : '');

/** Texto corto de un documento, para dejarlo en la bitacora. */
function resumenDoc(array $c): string
{
    return trim(($c['numero'] ?: 'sin numero') . ' · ' . $c['cliente_nombre'] . ' · ' . money($c['total']));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    requireRol('admin', 'gerencia');
    $op = $_POST['op'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($op === 'estado') {
        $estado = $_POST['estado'] ?? '';
        if (in_array($estado, ['borrador','enviada','aprobada','rechazada'], true)) {
            db()->prepare('UPDATE cotizaciones SET estado=? WHERE id=?')->execute([$estado, $id]);
            registrarLog('estado', $tipo, $id, 'Nuevo estado: ' . $estado);
            flash('Estado actualizado.');
        }
        redirect($volver);
    }

    // Eliminar uno o varios. Ahora tambien puede gerencia (antes solo admin).
    if ($op === 'eliminar' || $op === 'eliminar_lote') {
        $ids = $op === 'eliminar'
            ? [$id]
            : array_values(array_unique(array_map('intval', (array)($_POST['ids'] ?? []))));
        $ids = array_values(array_filter($ids, fn($n) => $n > 0));

        if (!$ids) {
            flash('No seleccionaste ningun documento.', 'error');
            redirect($volver);
        }

        // Leemos antes de borrar para poder dejar rastro de QUE se borro.
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = db()->prepare("SELECT * FROM cotizaciones WHERE id IN ($in) AND tipo = ?");
        $st->execute([...$ids, $tipo]);
        $docs = $st->fetchAll();

        if (!$docs) {
            flash('No se encontraron los documentos.', 'error');
            redirect($volver);
        }

        $idsReales = array_column($docs, 'id');
        $in2 = implode(',', array_fill(0, count($idsReales), '?'));
        db()->prepare("DELETE FROM cotizaciones WHERE id IN ($in2)")->execute($idsReales);

        foreach ($docs as $d) {
            registrarLog('eliminar', $tipo, (int)$d['id'], resumenDoc($d), [
                'numero' => $d['numero'], 'cliente' => $d['cliente_nombre'],
                'total'  => $d['total'],  'estado'  => $d['estado'],
            ]);
        }

        $n = count($docs);
        flash($n === 1 ? 'Documento eliminado.' : "$n documentos eliminados.");
        redirect($volver);
    }
}

/* ----------------------------------------------------------------- *
 *  FILTROS: texto, estado, rango de fechas y rango de total
 * ----------------------------------------------------------------- */
$fEstado = $_GET['estado'] ?? '';
$q       = trim($_GET['q'] ?? '');
$desde   = trim($_GET['desde'] ?? '');
$hasta   = trim($_GET['hasta'] ?? '');
$minTot  = trim($_GET['min'] ?? '');
$maxTot  = trim($_GET['max'] ?? '');

$esFecha = fn($f) => $f !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) === 1;

$sql = 'SELECT c.*, u.nombre AS autor FROM cotizaciones c
        LEFT JOIN usuarios u ON u.id=c.usuario_id WHERE c.tipo = ?';
$params = [$tipo];

if (in_array($fEstado, ['borrador','enviada','aprobada','rechazada'], true)) {
    $sql .= ' AND c.estado=?';
    $params[] = $fEstado;
}
if ($q !== '') {
    $sql .= ' AND (c.cliente_nombre LIKE ? OR c.numero LIKE ?)';
    $params[] = "%$q%";
    $params[] = "%$q%";
}
if ($esFecha($desde)) { $sql .= ' AND c.creado_en >= ?'; $params[] = $desde . ' 00:00:00'; }
if ($esFecha($hasta)) { $sql .= ' AND c.creado_en <= ?'; $params[] = $hasta . ' 23:59:59'; }
if ($minTot !== '')   { $sql .= ' AND c.total >= ?';     $params[] = pesosInt($minTot); }
if ($maxTot !== '')   { $sql .= ' AND c.total <= ?';     $params[] = pesosInt($maxTot); }

$sql .= ' ORDER BY c.id DESC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$cots = $stmt->fetchAll();

$sumaTotal = array_sum(array_map(fn($c) => (float)$c['total'], $cots));
$hayFiltro = $q !== '' || $fEstado !== '' || $desde !== '' || $hasta !== '' || $minTot !== '' || $maxTot !== '';

/* Exportar a Excel / CSV lo que se esta viendo (respeta el filtro). */
if (in_array($_GET['export'] ?? '', ['csv', 'xlsx'], true)) {
    require __DIR__ . '/includes/export.php';
    $columnas = ['Numero', 'Tipo', 'Cliente', 'NIT', 'Segmento', 'Estado',
                 'Subtotal', 'Recargo', 'Descuento', 'Total', 'Utilidad', 'Fecha', 'Autor'];
    $datos = array_map(fn($c) => [
        $c['numero'] ?: '',
        $c['tipo'] === 'orden' ? 'Orden de pago' : 'Cotizacion',
        $c['cliente_nombre'],
        (string)($c['cliente_nit'] ?? ''),   // texto: es un identificador, no un numero
        $c['segmento'],
        ucfirst($c['estado']),
        (int)$c['subtotal'], (int)$c['recargo'], (int)$c['descuento'],
        (int)$c['total'], (int)$c['utilidad_total'],
        date('Y-m-d', strtotime($c['creado_en'])),
        $c['autor'] ?? '',
    ], $cots);

    $base = $esOrden ? 'ordenes_de_pago' : 'cotizaciones';
    despacharExport($base, $columnas, $datos);
}

$puedeEditar   = tieneRol('admin', 'gerencia');
$puedeEliminar = tieneRol('admin', 'gerencia');
$estadoBadge = ['borrador'=>'tag--variable','enviada'=>'tag--requerimientos','aprobada'=>'tag--fijo','rechazada'=>'tag--rechazada'];

$titulo = $esOrden ? 'Ordenes de Pago' : 'Cotizaciones';
require __DIR__ . '/includes/layout_header.php';
?>
<?php // Enlaces de exportacion: arrastran los filtros actuales. ?>
<?php $qsExport = fn($fmt) => 'cotizaciones.php?' . http_build_query(array_merge($_GET, ['export' => $fmt])); ?>
<div class="page-head">
  <h1><?= e($titulo) ?> <span class="muted">(<?= count($cots) ?>)</span></h1>
  <div class="acciones">
    <?php if ($cots): ?>
      <a href="<?= e($qsExport('xlsx')) ?>" class="btn btn--ghost btn--sm" title="Descargar en Excel">Excel</a>
      <a href="<?= e($qsExport('csv')) ?>" class="btn btn--ghost btn--sm" title="Descargar en CSV">CSV</a>
    <?php endif; ?>
    <?php if ($puedeEditar): ?>
      <a href="cotizacion_form.php<?= $esOrden ? '?tipo=orden' : '' ?>" class="btn btn--primary btn--sm">
        <?= $esOrden ? '+ Nueva orden de pago' : '+ Nueva cotizacion' ?></a>
    <?php endif; ?>
  </div>
</div>

<form method="get" class="filtros filtros--grid">
  <?php if ($esOrden): ?><input type="hidden" name="tipo" value="orden"><?php endif; ?>

  <label class="filtro"><span>Buscar</span>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cliente o numero..."></label>

  <label class="filtro"><span>Estado</span>
    <select name="estado">
      <option value="">Todos</option>
      <?php foreach (['borrador'=>'Borrador','enviada'=>'Enviada','aprobada'=>'Aprobada','rechazada'=>'Rechazada'] as $v=>$t): ?>
        <option value="<?= $v ?>" <?= $fEstado===$v?'selected':'' ?>><?= $t ?></option>
      <?php endforeach; ?>
    </select></label>

  <label class="filtro"><span>Desde</span>
    <input type="date" name="desde" value="<?= e($desde) ?>"></label>

  <label class="filtro"><span>Hasta</span>
    <input type="date" name="hasta" value="<?= e($hasta) ?>"></label>

  <label class="filtro"><span>Total desde</span>
    <input type="text" inputmode="numeric" name="min" value="<?= e($minTot) ?>" placeholder="$ min"></label>

  <label class="filtro"><span>Total hasta</span>
    <input type="text" inputmode="numeric" name="max" value="<?= e($maxTot) ?>" placeholder="$ max"></label>

  <div class="filtro filtro--acciones">
    <button class="btn btn--primary btn--sm">Filtrar</button>
    <a href="<?= e($volver) ?>" class="btn btn--ghost btn--sm">Limpiar</a>
  </div>
</form>

<?php if ($hayFiltro): ?>
  <p class="muted filtro-resumen">
    <?= count($cots) ?> resultado(s) · Suma de totales: <strong><?= money($sumaTotal) ?></strong>
  </p>
<?php endif; ?>

<form method="post" id="formLote" onsubmit="return confirmarLote(this);">
  <?= csrfField() ?>
  <input type="hidden" name="op" value="eliminar_lote">
  <input type="hidden" name="tipo" value="<?= e($tipo) ?>">

  <?php if ($puedeEliminar && $cots): ?>
    <div class="lote-bar">
      <label class="lote-check">
        <input type="checkbox" id="chkTodos"> Seleccionar todo
      </label>
      <span class="muted" id="loteInfo">0 seleccionados</span>
      <button type="submit" class="btn btn--danger btn--sm" id="btnLote" disabled>Eliminar seleccionados</button>
    </div>
  <?php endif; ?>

<div class="table-wrap">
<table class="table">
  <thead>
    <tr>
      <?php if ($puedeEliminar): ?><th class="col-check"></th><?php endif; ?>
      <th>Numero</th><th>Cliente</th><th>Seg.</th><th class="num">Total</th>
      <th class="num">Utilidad</th><th>Estado</th><th>Fecha</th><th></th>
    </tr>
  </thead>
  <tbody>
    <?php $cols = $puedeEliminar ? 9 : 8; ?>
    <?php if (!$cots): ?>
      <tr><td colspan="<?= $cols ?>" class="empty">
        <?= $hayFiltro ? 'Ningun documento coincide con el filtro.' : 'Aun no hay ' . ($esOrden ? 'ordenes de pago' : 'cotizaciones') . '.' ?>
      </td></tr>
    <?php endif; ?>
    <?php foreach ($cots as $c): ?>
      <tr>
        <?php if ($puedeEliminar): ?>
          <td class="col-check">
            <input type="checkbox" class="chk-doc" name="ids[]" value="<?= (int)$c['id'] ?>">
          </td>
        <?php endif; ?>
        <td><code><?= e($c['numero'] ?: '—') ?></code></td>
        <td><?= e($c['cliente_nombre']) ?></td>
        <td><span class="badge"><?= e($c['segmento']) ?></span></td>
        <td class="num"><strong><?= money($c['total']) ?></strong></td>
        <td class="num"><?= money($c['utilidad_total']) ?></td>
        <td><span class="tag <?= $estadoBadge[$c['estado']] ?? '' ?>"><?= e(ucfirst($c['estado'])) ?></span></td>
        <td><?= e(date('d/m/Y', strtotime($c['creado_en']))) ?></td>
        <td class="acciones">
          <a href="cotizacion_ver.php?id=<?= $c['id'] ?>" class="btn btn--ghost btn--xs">Ver</a>
          <?php if ($puedeEditar): ?>
            <a href="cotizacion_form.php?id=<?= $c['id'] ?>" class="btn btn--ghost btn--xs">Editar</a>
          <?php endif; ?>
          <?php if ($puedeEliminar): ?>
            <button type="button" class="btn btn--danger btn--xs btn-del-uno"
                    data-id="<?= (int)$c['id'] ?>" data-doc="<?= e($c['numero'] ?: $c['cliente_nombre']) ?>">Eliminar</button>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
</form>

<?php if ($puedeEliminar && $cots): ?>
<!-- Borrado de una sola fila: va aparte porque no se pueden anidar formularios. -->
<form method="post" id="formUno" hidden>
  <?= csrfField() ?>
  <input type="hidden" name="op" value="eliminar">
  <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
  <input type="hidden" name="id" id="unoId" value="">
</form>

<script>
(function () {
  const todos = document.getElementById('chkTodos');
  const btn   = document.getElementById('btnLote');
  const info  = document.getElementById('loteInfo');
  const cajas = () => Array.from(document.querySelectorAll('.chk-doc'));

  document.querySelectorAll('.btn-del-uno').forEach((b) => {
    b.addEventListener('click', () => {
      if (!confirm('Eliminar "' + b.dataset.doc + '"? Esta accion no se puede deshacer.')) return;
      document.getElementById('unoId').value = b.dataset.id;
      document.getElementById('formUno').submit();
    });
  });

  function refrescar() {
    const n = cajas().filter((c) => c.checked).length;
    btn.disabled = n === 0;
    info.textContent = n === 1 ? '1 seleccionado' : n + ' seleccionados';
    todos.checked = n > 0 && n === cajas().length;
  }
  todos.addEventListener('change', () => {
    cajas().forEach((c) => { c.checked = todos.checked; });
    refrescar();
  });
  cajas().forEach((c) => c.addEventListener('change', refrescar));
  refrescar();

  window.confirmarLote = function (form) {
    const n = cajas().filter((c) => c.checked).length;
    if (n === 0) return false;
    return confirm('Eliminar ' + n + ' documento(s)? Esta accion no se puede deshacer.');
  };
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
