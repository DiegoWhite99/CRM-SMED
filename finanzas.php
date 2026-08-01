<?php
/**
 * CONTROL DE GASTOS (finanzas)  ·  CRM SMED
 * Base (ingresos reales) · Egresos (gastos operativos) · Proyeccion (ordenes
 * de pago emitidas sin confirmar). Al confirmar una orden, pasa a la base.
 */
require __DIR__ . '/includes/bootstrap.php';
requierePermiso('finanzas');

$puedeEditar = puede('finanzas_editar') || tieneRol('admin', 'gerencia');

/* ===================================================================== *
 *  ACCIONES POST
 * ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    if (!$puedeEditar) { http_response_code(403); exit('Sin permiso para registrar movimientos.'); }
    $op  = $_POST['op'] ?? '';
    $mesR = mesValido($_POST['mes'] ?? null);
    $volver = 'finanzas.php?mes=' . $mesR;

    // Registrar un ingreso o egreso manual
    if ($op === 'movimiento') {
        $tipo = ($_POST['tipo'] ?? '') === 'ingreso' ? 'ingreso' : 'egreso';
        $cats = $tipo === 'ingreso' ? CATEGORIAS_INGRESO : CATEGORIAS_EGRESO;
        $categoria = array_key_exists($_POST['categoria'] ?? '', $cats) ? $_POST['categoria'] : 'otros';
        $concepto = trim($_POST['concepto'] ?? '');
        $monto = pesosInt($_POST['monto'] ?? '');
        $fecha = trim($_POST['fecha'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) { $fecha = date('Y-m-d'); }

        if ($concepto === '' || $monto <= 0) {
            flash('Pon un concepto y un monto mayor a cero.', 'error');
            redirect($volver);
        }
        $u = usuarioActual();
        db()->prepare(
            'INSERT INTO movimientos (tipo, categoria, concepto, monto, fecha, notas, creado_por, creado_nombre)
             VALUES (?,?,?,?,?,?,?,?)'
        )->execute([
            $tipo, $categoria, $concepto, $monto, $fecha,
            trim($_POST['notas'] ?? '') ?: null,
            $u['id'] ?? null, $u['nombre'] ?? null,
        ]);
        registrarLog('crear', 'movimiento', (int)db()->lastInsertId(),
            ucfirst($tipo) . ": $concepto · " . money($monto));
        flash(ucfirst($tipo) . ' registrado.');
        redirect('finanzas.php?mes=' . substr($fecha, 0, 7));
    }

    // Eliminar un movimiento
    if ($op === 'eliminar') {
        $id = (int)($_POST['id'] ?? 0);
        $st = db()->prepare('SELECT tipo, concepto, monto FROM movimientos WHERE id=?');
        $st->execute([$id]);
        $m = $st->fetch();
        db()->prepare('DELETE FROM movimientos WHERE id=?')->execute([$id]);
        if ($m) registrarLog('eliminar', 'movimiento', $id, ucfirst($m['tipo']) . ": {$m['concepto']} · " . money($m['monto']));
        flash('Movimiento eliminado.');
        redirect($volver);
    }

    // Confirmar el pago de una orden -> pasa de proyeccion a base
    if ($op === 'confirmar') {
        $id = (int)($_POST['id'] ?? 0);
        db()->prepare("UPDATE cotizaciones SET pago_confirmado=1, fecha_pago=CURDATE() WHERE id=? AND tipo='orden'")
            ->execute([$id]);
        $st = db()->prepare('SELECT numero, total FROM cotizaciones WHERE id=?');
        $st->execute([$id]); $o = $st->fetch();
        if ($o) registrarLog('estado', 'orden', $id, 'Pago confirmado · ' . money($o['total']));
        flash('Pago confirmado. Ese monto ya cuenta en la base.');
        redirect($volver);
    }

    // Revertir la confirmacion (vuelve a proyeccion)
    if ($op === 'revertir') {
        $id = (int)($_POST['id'] ?? 0);
        db()->prepare("UPDATE cotizaciones SET pago_confirmado=0, fecha_pago=NULL WHERE id=? AND tipo='orden'")
            ->execute([$id]);
        registrarLog('estado', 'orden', $id, 'Pago revertido (vuelve a proyeccion)');
        flash('Se revirtio la confirmacion del pago.');
        redirect($volver);
    }
}

/* ===================================================================== *
 *  DATOS
 * ===================================================================== */
$mes = mesValido($_GET['mes'] ?? null);
$ini = $mes . '-01';
$fin = date('Y-m-t', strtotime($ini));
$r = resumenFinanzas($mes);

// Movimientos del mes
$st = db()->prepare('SELECT * FROM movimientos WHERE fecha BETWEEN ? AND ? ORDER BY fecha DESC, id DESC');
$st->execute([$ini, $fin]);
$movs = $st->fetchAll();

// Ordenes de pago pendientes (proyeccion) y confirmadas del mes (base)
$pend = db()->query(
    "SELECT id, numero, cliente_nombre, total, DATE(creado_en) fecha, estado
     FROM cotizaciones WHERE tipo='orden' AND pago_confirmado=0 AND estado <> 'rechazada'
     ORDER BY creado_en DESC"
)->fetchAll();

$confMes = db()->prepare(
    "SELECT id, numero, cliente_nombre, total, fecha_pago
     FROM cotizaciones WHERE tipo='orden' AND pago_confirmado=1 AND fecha_pago BETWEEN ? AND ?
     ORDER BY fecha_pago DESC"
);
$confMes->execute([$ini, $fin]);
$confMes = $confMes->fetchAll();

/* Exportar los movimientos del mes */
if (in_array($_GET['export'] ?? '', ['csv', 'xlsx'], true)) {
    require __DIR__ . '/includes/export.php';
    $columnas = ['Fecha', 'Tipo', 'Categoria', 'Concepto', 'Monto', 'Notas', 'Registro'];
    $datos = array_map(fn($m) => [
        $m['fecha'], ucfirst($m['tipo']), categoriaLabel($m['categoria']),
        $m['concepto'], (int)$m['monto'], (string)($m['notas'] ?? ''), (string)($m['creado_nombre'] ?? ''),
    ], $movs);
    despacharExport('control_gastos_' . $mes, $columnas, $datos);
}

$mesPrev = date('Y-m', strtotime($ini . ' -1 month'));
$mesNext = date('Y-m', strtotime($ini . ' +1 month'));
$mesLabel = mesEnEspanol($mes);

$titulo = 'Control de Gastos';
require __DIR__ . '/includes/layout_header.php';
?>
<?php $qsExport = fn($fmt) => 'finanzas.php?' . http_build_query(['mes' => $mes, 'export' => $fmt]); ?>
<div class="page-head">
  <h1>Control de Gastos</h1>
  <div class="acciones">
    <?php if ($movs): ?>
      <a href="<?= e($qsExport('xlsx')) ?>" class="btn btn--ghost btn--sm">Excel</a>
      <a href="<?= e($qsExport('csv')) ?>" class="btn btn--ghost btn--sm">CSV</a>
    <?php endif; ?>
    <?php if ($puedeEditar): ?>
      <button type="button" class="btn btn--primary btn--sm" id="btnNuevoMov">+ Registrar movimiento</button>
    <?php endif; ?>
  </div>
</div>

<?php // Selector de mes ?>
<div class="mes-nav">
  <a class="btn btn--ghost btn--sm" href="finanzas.php?mes=<?= $mesPrev ?>">&larr;</a>
  <form method="get" class="inline">
    <input type="month" name="mes" value="<?= e($mes) ?>" onchange="this.form.submit()">
  </form>
  <a class="btn btn--ghost btn--sm" href="finanzas.php?mes=<?= $mesNext ?>">&rarr;</a>
  <strong class="muted"><?= e($mesLabel) ?></strong>
</div>

<?php // ============================ DASHBOARD ============================ ?>
<section class="dash">
  <div class="dash__dinero">
    <div class="dash__hero">
      <span class="dash__lbl">Base · ingresos reales</span>
      <span class="dash__num"><?= money($r['base']) ?></span>
      <span class="dash__sub">manual <?= money($r['base_manual']) ?> + órdenes confirmadas <?= money($r['base_ordenes']) ?></span>
    </div>
    <div class="dash__hero dash__hero--sec">
      <span class="dash__lbl">Proyección · por cobrar</span>
      <span class="dash__num dash__num--pot"><?= money($r['proyeccion']) ?></span>
      <span class="dash__sub"><?= $r['proyeccion_n'] ?> orden(es) de pago sin confirmar</span>
    </div>
    <div class="dash__hero dash__hero--sec">
      <span class="dash__lbl">Egresos · gastos del mes</span>
      <span class="dash__num dash__num--riesgo"><?= money($r['egresos']) ?></span>
      <span class="dash__sub">licencias, comidas, viáticos, nómina...</span>
    </div>
    <div class="dash__hero dash__hero--sec">
      <span class="dash__lbl">Balance del mes</span>
      <span class="dash__num" style="color:<?= $r['balance'] >= 0 ? 'var(--ok)' : 'var(--error)' ?>">
        <?= money($r['balance']) ?></span>
      <span class="dash__sub">base − egresos</span>
    </div>
  </div>

  <?php if ($r['egresos_por_cat']): ?>
    <div class="dash__embudo">
      <span class="dash__lbl">En qué se va el dinero (<?= e($mesLabel) ?>)</span>
      <div class="embudo">
        <?php foreach ($r['egresos_por_cat'] as $cat => $suma): ?>
          <div class="embudo__f" style="flex:<?= max($suma, 1) ?>" title="<?= e(categoriaLabel($cat) . ': ' . money($suma)) ?>">
            <span class="embudo__barra" style="background:#d98a00"></span>
            <span class="embudo__n" style="font-size:.9rem"><?= money($suma) ?></span>
            <span class="embudo__t"><?= e(categoriaLabel($cat)) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</section>

<?php // ---------- Proyección: órdenes por cobrar ---------- ?>
<h2 class="bloque-tit">Por cobrar · proyección <span class="muted">(<?= count($pend) ?>)</span></h2>
<p class="muted" style="margin-top:-.4rem">Órdenes de pago emitidas y sin confirmar. Al confirmar el pago, su monto pasa a la base.</p>
<div class="table-wrap">
<table class="table">
  <thead><tr><th>Orden</th><th>Cliente</th><th>Fecha</th><th class="num">Total</th><th></th></tr></thead>
  <tbody>
    <?php if (!$pend): ?>
      <tr><td colspan="5" class="empty">No hay órdenes de pago pendientes. 👌</td></tr>
    <?php endif; ?>
    <?php foreach ($pend as $o): ?>
      <tr>
        <td><a href="cotizacion_ver.php?id=<?= (int)$o['id'] ?>"><code><?= e($o['numero'] ?: '—') ?></code></a></td>
        <td><?= e($o['cliente_nombre']) ?></td>
        <td><?= e(date('d/m/Y', strtotime($o['fecha']))) ?></td>
        <td class="num"><strong><?= money($o['total']) ?></strong></td>
        <td class="acciones">
          <?php if ($puedeEditar): ?>
            <form method="post" class="inline" onsubmit="return confirm('¿Confirmar el pago de <?= e($o['numero']) ?>? Pasará a la base.');">
              <?= csrfField() ?><input type="hidden" name="op" value="confirmar">
              <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
              <input type="hidden" name="mes" value="<?= e($mes) ?>">
              <button class="btn btn--ok btn--xs">✓ Confirmar pago</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>

<?php // ---------- Movimientos del mes ---------- ?>
<h2 class="bloque-tit" style="margin-top:1.6rem">Movimientos de <?= e($mesLabel) ?> <span class="muted">(<?= count($movs) ?>)</span></h2>
<div class="table-wrap">
<table class="table">
  <thead><tr><th>Fecha</th><th>Tipo</th><th>Categoría</th><th>Concepto</th><th class="num">Monto</th><th></th></tr></thead>
  <tbody>
    <?php if (!$movs && !$confMes): ?>
      <tr><td colspan="6" class="empty">Sin movimientos este mes. Registra el primero.</td></tr>
    <?php endif; ?>
    <?php foreach ($confMes as $o): ?>
      <tr>
        <td><?= e(date('d/m/Y', strtotime($o['fecha_pago']))) ?></td>
        <td><span class="tag tag--fijo">Ingreso</span></td>
        <td>🧾 Orden confirmada</td>
        <td><?= e(($o['numero'] ?: 'Orden') . ' · ' . $o['cliente_nombre']) ?></td>
        <td class="num" style="color:var(--ok)"><strong>+<?= money($o['total']) ?></strong></td>
        <td class="acciones">
          <?php if ($puedeEditar): ?>
            <form method="post" class="inline" onsubmit="return confirm('¿Revertir la confirmación? Vuelve a proyección.');">
              <?= csrfField() ?><input type="hidden" name="op" value="revertir">
              <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
              <input type="hidden" name="mes" value="<?= e($mes) ?>">
              <button class="btn btn--ghost btn--xs" title="Revertir">↩</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php foreach ($movs as $m): $ing = $m['tipo'] === 'ingreso'; ?>
      <tr>
        <td><?= e(date('d/m/Y', strtotime($m['fecha']))) ?></td>
        <td><span class="tag <?= $ing ? 'tag--fijo' : 'tag--rechazada' ?>"><?= $ing ? 'Ingreso' : 'Egreso' ?></span></td>
        <td><?= e(categoriaLabel($m['categoria'])) ?></td>
        <td><?= e($m['concepto']) ?><?php if ($m['notas']): ?><br><small class="muted"><?= e($m['notas']) ?></small><?php endif; ?></td>
        <td class="num" style="color:<?= $ing ? 'var(--ok)' : 'var(--error)' ?>">
          <strong><?= $ing ? '+' : '−' ?><?= money($m['monto']) ?></strong></td>
        <td class="acciones">
          <?php if ($puedeEditar): ?>
            <form method="post" class="inline" onsubmit="return confirm('¿Eliminar este movimiento?');">
              <?= csrfField() ?><input type="hidden" name="op" value="eliminar">
              <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <input type="hidden" name="mes" value="<?= e($mes) ?>">
              <button class="btn btn--danger btn--xs" title="Eliminar">&times;</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>

<?php if ($puedeEditar): ?>
<div class="modal" id="movModal" hidden>
  <div class="modal__card modal__card--sm">
    <h2>Registrar movimiento</h2>
    <form method="post" class="form">
      <?= csrfField() ?>
      <input type="hidden" name="op" value="movimiento">
      <input type="hidden" name="mes" value="<?= e($mes) ?>">
      <div class="grid-2">
        <label class="field"><span>Tipo *</span>
          <select name="tipo" id="movTipo">
            <option value="egreso">Egreso (gasto)</option>
            <option value="ingreso">Ingreso (base)</option>
          </select></label>
        <label class="field"><span>Categoría</span>
          <select name="categoria" id="movCat"></select></label>
        <label class="field"><span>Fecha *</span>
          <input type="date" name="fecha" value="<?= e(date('Y-m-d')) ?>" required></label>
        <label class="field"><span>Monto (COP) *</span>
          <input type="text" inputmode="numeric" name="monto" placeholder="$ 0" required autocomplete="off"></label>
      </div>
      <label class="field"><span>Concepto *</span>
        <input type="text" name="concepto" required placeholder="Ej: Licencia Adobe, almuerzo equipo..." autocomplete="off"></label>
      <label class="field"><span>Notas (opcional)</span>
        <input type="text" name="notas" autocomplete="off"></label>
      <div class="modal__acciones">
        <span style="flex:1"></span>
        <button type="button" class="btn btn--ghost" id="movCancel">Cancelar</button>
        <button type="submit" class="btn btn--primary">Guardar</button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  const catEgreso = <?= json_encode(CATEGORIAS_EGRESO, JSON_UNESCAPED_UNICODE) ?>;
  const catIngreso = <?= json_encode(CATEGORIAS_INGRESO, JSON_UNESCAPED_UNICODE) ?>;
  const selTipo = document.getElementById('movTipo');
  const selCat  = document.getElementById('movCat');

  function pintarCats() {
    const cats = selTipo.value === 'ingreso' ? catIngreso : catEgreso;
    selCat.innerHTML = '';
    for (const [k, v] of Object.entries(cats)) {
      const o = document.createElement('option'); o.value = k; o.textContent = v; selCat.appendChild(o);
    }
  }
  selTipo.addEventListener('change', pintarCats);
  pintarCats();

  const m = document.getElementById('movModal');
  const abrir = () => { m.hidden = false; document.body.style.overflow = 'hidden'; m.querySelector('input[name="monto"]').focus(); };
  const cerrar = () => { m.hidden = true; document.body.style.overflow = ''; };
  document.getElementById('btnNuevoMov')?.addEventListener('click', abrir);
  document.getElementById('movCancel').addEventListener('click', cerrar);
  m.addEventListener('click', (e) => { if (e.target === m) cerrar(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !m.hidden) cerrar(); });
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
