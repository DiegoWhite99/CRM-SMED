<?php
/**
 * CONTROL DE GASTOS (finanzas)  ·  CRM SMED
 * Base (ingresos reales) · Egresos (gastos operativos) · Proyeccion (ordenes
 * de pago emitidas sin confirmar). Al confirmar una orden, pasa a la base.
 *
 * v2.0.0: gastos FIJOS (dia de pago + alerta en la campanita) y VARIABLES;
 * un variable que se repite 3 meses se vuelve fijo solo; informe mensual
 * (finanzas_informe.php) y agente financiero con Groq (finanzas_agente.php).
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/agente.php';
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
        // Egreso: variable, o pago de un gasto fijo existente.
        $gastoFijoId = $tipo === 'egreso' ? ((int)($_POST['gasto_fijo_id'] ?? 0) ?: null) : null;
        $naturaleza = $gastoFijoId ? 'fijo' : 'variable';

        if ($concepto === '' || $monto <= 0) {
            flash('Pon un concepto y un monto mayor a cero.', 'error');
            redirect($volver);
        }
        $u = usuarioActual();
        db()->prepare(
            'INSERT INTO movimientos (tipo, naturaleza, gasto_fijo_id, categoria, concepto, monto, fecha, notas, creado_por, creado_nombre)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $tipo, $naturaleza, $gastoFijoId, $categoria, $concepto, $monto, $fecha,
            trim($_POST['notas'] ?? '') ?: null,
            $u['id'] ?? null, $u['nombre'] ?? null,
        ]);
        registrarLog('crear', 'movimiento', (int)db()->lastInsertId(),
            ucfirst($tipo) . ": $concepto · " . money($monto));
        flash(ucfirst($tipo) . ' registrado.');
        redirect('finanzas.php?mes=' . substr($fecha, 0, 7));
    }

    // Archivar un movimiento (v2: nada se borra)
    if ($op === 'eliminar') {
        $n = archivar('movimiento', [(int)($_POST['id'] ?? 0)]);
        flash($n ? 'Movimiento archivado. Se puede restaurar desde Archivo.' : 'No se encontro el movimiento.');
        redirect($volver);
    }

    // ---- GASTOS FIJOS ----
    if ($op === 'fijo_guardar') {
        $gid = (int)($_POST['gid'] ?? 0);
        $concepto = trim($_POST['concepto'] ?? '');
        $monto = pesosInt($_POST['monto'] ?? '');
        $cat = array_key_exists($_POST['categoria'] ?? '', CATEGORIAS_EGRESO) ? $_POST['categoria'] : 'otros';
        $per = ($_POST['periodicidad'] ?? '') === 'anual' ? 'anual' : 'mensual';
        $dia = min(31, max(1, (int)($_POST['dia_pago'] ?? 1)));
        $mesPago = $per === 'anual' ? min(12, max(1, (int)($_POST['mes_pago'] ?? 1))) : null;
        $notas = trim($_POST['notas'] ?? '') ?: null;
        if ($concepto === '' || $monto <= 0) { flash('Pon concepto y monto del gasto fijo.', 'error'); redirect($volver . '#fijos'); }
        if ($gid) {
            db()->prepare('UPDATE gastos_fijos SET concepto=?, categoria=?, monto=?, periodicidad=?, dia_pago=?, mes_pago=?, notas=? WHERE id=?')
                ->execute([$concepto, $cat, $monto, $per, $dia, $mesPago, $notas, $gid]);
            registrarLog('editar', 'gasto_fijo', $gid, "$concepto · " . money($monto) . "/$per · dia $dia");
            flash('Gasto fijo actualizado.');
        } else {
            db()->prepare('INSERT INTO gastos_fijos (concepto, categoria, monto, periodicidad, dia_pago, mes_pago, notas, creado_por)
                           VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$concepto, $cat, $monto, $per, $dia, $mesPago, $notas, usuarioActual()['id'] ?? null]);
            registrarLog('crear', 'gasto_fijo', (int)db()->lastInsertId(), "$concepto · " . money($monto) . "/$per · dia $dia");
            flash('Gasto fijo creado. Te avisaremos ' . GASTO_FIJO_AVISO_DIAS . ' días antes de cada pago.');
        }
        redirect($volver . '#fijos');
    }

    // Registrar el pago de un gasto fijo (crea el egreso enlazado)
    if ($op === 'fijo_pagar') {
        $gid = (int)($_POST['gid'] ?? 0);
        $st = db()->prepare('SELECT * FROM gastos_fijos WHERE id=? AND archivado_en IS NULL');
        $st->execute([$gid]);
        $g = $st->fetch();
        if (!$g) { flash('Gasto fijo no encontrado.', 'error'); redirect($volver); }
        $monto = pesosInt($_POST['monto'] ?? '') ?: (int)$g['monto'];
        $fecha = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['fecha'] ?? '') ? $_POST['fecha'] : date('Y-m-d');
        $u = usuarioActual();
        db()->prepare("INSERT INTO movimientos (tipo, naturaleza, gasto_fijo_id, categoria, concepto, monto, fecha, notas, creado_por, creado_nombre)
                       VALUES ('egreso','fijo',?,?,?,?,?,?,?,?)")
            ->execute([$gid, $g['categoria'], $g['concepto'], $monto, $fecha, 'Pago de gasto fijo', $u['id'] ?? null, $u['nombre'] ?? null]);
        registrarLog('crear', 'movimiento', (int)db()->lastInsertId(), "Pago gasto fijo: {$g['concepto']} · " . money($monto));
        flash('Pago registrado: ' . $g['concepto'] . ' · ' . money($monto) . '.');
        redirect('finanzas.php?mes=' . substr($fecha, 0, 7) . '#fijos');
    }

    if ($op === 'fijo_toggle') {
        $gid = (int)($_POST['gid'] ?? 0);
        db()->prepare('UPDATE gastos_fijos SET activo = 1 - activo WHERE id=?')->execute([$gid]);
        registrarLog('estado', 'gasto_fijo', $gid, 'Pausado/reactivado');
        flash('Estado del gasto fijo actualizado.');
        redirect($volver . '#fijos');
    }

    if ($op === 'fijo_archivar') {
        $n = archivar('gasto_fijo', [(int)($_POST['gid'] ?? 0)]);
        flash($n ? 'Gasto fijo archivado (sus pagos se conservan). Se puede restaurar desde Archivo.' : 'No encontrado.');
        redirect($volver . '#fijos');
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
// Gastos variables que se repiten -> pasan solos a fijos.
$detectados = detectarGastosRecurrentes();

$r = resumenFinanzas($mes);

// Gastos fijos y su estado en el mes elegido
$fijos = [];
foreach (gastosFijos() as $g) {
    $fijos[] = $g + estadoGastoFijo($g, $mes);
}

// Movimientos del mes
$st = db()->prepare('SELECT * FROM movimientos WHERE fecha BETWEEN ? AND ? AND archivado_en IS NULL ORDER BY fecha DESC, id DESC');
$st->execute([$ini, $fin]);
$movs = $st->fetchAll();

// Ordenes de pago pendientes (proyeccion) y confirmadas del mes (base)
$pend = ordenesPendientes();

$confMes = db()->prepare(
    "SELECT id, numero, cliente_nombre, total, fecha_pago
     FROM cotizaciones WHERE tipo='orden' AND pago_confirmado=1 AND fecha_pago BETWEEN ? AND ? AND archivado_en IS NULL
     ORDER BY fecha_pago DESC"
);
$confMes->execute([$ini, $fin]);
$confMes = $confMes->fetchAll();

/* Exportar los movimientos del mes */
if (in_array($_GET['export'] ?? '', ['csv', 'xlsx'], true)) {
    require __DIR__ . '/includes/export.php';
    $columnas = ['Fecha', 'Tipo', 'Fijo/Variable', 'Categoria', 'Concepto', 'Monto', 'Notas', 'Registro'];
    $datos = array_map(fn($m) => [
        $m['fecha'], ucfirst($m['tipo']), $m['tipo'] === 'egreso' ? ucfirst($m['naturaleza']) : '', categoriaLabel($m['categoria']),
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
    <a href="finanzas_informe.php?mes=<?= e($mes) ?>" class="btn btn--ghost btn--sm">📊 Informe mensual</a>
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
      <span class="dash__sub">fijos <?= money($r['egresos_fijos']) ?> · variables <?= money($r['egresos_variables']) ?></span>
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

<?php // ---------- Gastos fijos ---------- ?>
<h2 class="bloque-tit" id="fijos" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
  <span>Gastos fijos <span class="muted">(<?= count($fijos) ?>)</span></span>
  <?php if ($puedeEditar): ?><button type="button" class="btn btn--primary btn--sm" id="btnNuevoFijo">+ Gasto fijo</button><?php endif; ?>
</h2>
<p class="muted" style="margin-top:-.4rem">Se pagan cada mes (o cada año). Te avisamos en la campanita
  <?= GASTO_FIJO_AVISO_DIAS ?> días antes y si se vencen. Un gasto variable que se repite 3 meses pasa solo a fijo.</p>
<?php foreach ($detectados as $dt): ?>
  <div class="sugerencia">🔁 <strong><?= e($dt['concepto']) ?></strong> se repitió en <?= (int)$dt['meses'] ?> meses:
    lo pasé a <strong>gasto fijo</strong> (<?= money($dt['monto']) ?>/mes). Si no lo es, archívalo abajo.</div>
<?php endforeach; ?>
<?php if (!$fijos): ?>
  <p class="empty panel">Aún no hay gastos fijos. Agrega arriendo, nómina, internet, licencias…</p>
<?php else: ?>
  <div class="fijos-grid">
    <?php foreach ($fijos as $g):
      $clase = !$g['activo'] ? 'off' : (!$g['aplica'] ? '' : ($g['pagado'] ? 'pagado' : ($g['dias'] < 0 ? 'vencido' : ($g['dias'] <= GASTO_FIJO_AVISO_DIAS ? 'pronto' : '')))); ?>
      <div class="fijo-card fijo-card--<?= $clase ?>">
        <strong><?= e($g['concepto']) ?><?php if ($g['auto_detectado']): ?> <span class="badge" title="Detectado automaticamente">auto</span><?php endif; ?></strong>
        <span class="muted" style="font-size:.82rem"><?= e(categoriaLabel($g['categoria'])) ?></span>
        <span class="fijo-card__monto"><?= money($g['monto']) ?><small>/<?= $g['periodicidad'] === 'anual' ? 'año' : 'mes' ?></small></span>
        <span style="font-size:.85rem">
          <?php if (!$g['activo']): ?>⏸ Pausado
          <?php elseif (!$g['aplica']): $px = proximoPagoFijo($g); ?>No se paga en <?= e($mesLabel) ?><?= $px ? ' · próximo pago: ' . e(date('d/m/Y', strtotime($px['fecha']))) : '' ?>
          <?php elseif ($g['pagado']): ?>✅ Pagado <?= money($g['pagado']) ?>
          <?php elseif ($g['dias'] < 0): ?><strong style="color:var(--error)">Vencido hace <?= abs($g['dias']) ?> día(s)</strong> · día <?= (int)$g['dia_pago'] ?>
          <?php elseif ($g['dias'] === 0): ?><strong style="color:var(--warn)">Se paga HOY</strong>
          <?php else: ?>Se paga el <?= e(date('d/m', strtotime($g['vence']))) ?> (en <?= $g['dias'] ?> día(s))<?php endif; ?>
        </span>
        <?php if ($puedeEditar): ?>
          <div class="fijo-card__acc">
            <?php if ($g['activo'] && $g['aplica'] && !$g['pagado']): ?>
              <button type="button" class="btn btn--ok btn--xs" data-pagar='<?= e(json_encode(['id' => (int)$g['id'], 'concepto' => $g['concepto'], 'monto' => (int)$g['monto'], 'fecha' => date('Y-m') === $mes ? date('Y-m-d') : $g['vence']], JSON_UNESCAPED_UNICODE)) ?>'>✓ Registrar pago</button>
            <?php endif; ?>
            <button type="button" class="btn btn--ghost btn--xs" data-editar-fijo='<?= e(json_encode($g, JSON_UNESCAPED_UNICODE)) ?>'>Editar</button>
            <form method="post" class="inline"><?= csrfField() ?><input type="hidden" name="op" value="fijo_toggle">
              <input type="hidden" name="gid" value="<?= (int)$g['id'] ?>"><input type="hidden" name="mes" value="<?= e($mes) ?>">
              <button class="btn btn--ghost btn--xs"><?= $g['activo'] ? 'Pausar' : 'Reactivar' ?></button></form>
            <form method="post" class="inline" onsubmit="return confirm('¿Archivar este gasto fijo? Sus pagos se conservan.');">
              <?= csrfField() ?><input type="hidden" name="op" value="fijo_archivar">
              <input type="hidden" name="gid" value="<?= (int)$g['id'] ?>"><input type="hidden" name="mes" value="<?= e($mes) ?>">
              <button class="btn btn--danger btn--xs" title="Archivar">&times;</button></form>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php // ---------- Proyección: órdenes de pago pendientes ---------- ?>
<h2 class="bloque-tit" style="margin-top:1.6rem">Órdenes de pago pendientes · por cobrar <span class="muted">(<?= count($pend) ?> · <?= money($r['proyeccion']) ?>)</span></h2>
<p class="muted" style="margin-top:-.4rem">Órdenes de pago emitidas y sin confirmar, de la más antigua a la más reciente. Al confirmar el pago, su monto pasa a la base.</p>
<div class="table-wrap">
<table class="table">
  <thead><tr><th>Orden</th><th>Cliente</th><th>Emitida</th><th>Pendiente hace</th><th class="num">Total</th><th></th></tr></thead>
  <tbody>
    <?php if (!$pend): ?>
      <tr><td colspan="6" class="empty">No hay órdenes de pago pendientes. 👌</td></tr>
    <?php endif; ?>
    <?php foreach ($pend as $o): ?>
      <tr>
        <td><a href="cotizacion_ver.php?id=<?= (int)$o['id'] ?>"><code><?= e($o['numero'] ?: '—') ?></code></a></td>
        <td><?php if ($o['cliente_id']): ?><a href="cliente.php?id=<?= (int)$o['cliente_id'] ?>"><?= e($o['cliente_nombre']) ?></a><?php else: ?><?= e($o['cliente_nombre']) ?><?php endif; ?></td>
        <td><?= e(date('d/m/Y', strtotime($o['fecha']))) ?></td>
        <td><span class="dias-pend<?= $o['dias'] > 60 ? ' dias-pend--60' : ($o['dias'] > 30 ? ' dias-pend--30' : '') ?>"><?= (int)$o['dias'] ?> día(s)</span></td>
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
        <td><span class="tag <?= $ing ? 'tag--fijo' : 'tag--rechazada' ?>"><?= $ing ? 'Ingreso' : 'Egreso' ?></span>
          <?php if (!$ing): ?><small class="muted"><?= $m['naturaleza'] === 'fijo' ? 'fijo' : 'variable' ?></small><?php endif; ?></td>
        <td><?= e(categoriaLabel($m['categoria'])) ?></td>
        <td><?= e($m['concepto']) ?><?php if ($m['notas']): ?><br><small class="muted"><?= e($m['notas']) ?></small><?php endif; ?></td>
        <td class="num" style="color:<?= $ing ? 'var(--ok)' : 'var(--error)' ?>">
          <strong><?= $ing ? '+' : '−' ?><?= money($m['monto']) ?></strong></td>
        <td class="acciones">
          <?php if ($puedeEditar): ?>
            <form method="post" class="inline" onsubmit="return confirm('¿Archivar este movimiento? Deja de contar en el mes; se puede restaurar desde Archivo.');">
              <?= csrfField() ?><input type="hidden" name="op" value="eliminar">
              <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <input type="hidden" name="mes" value="<?= e($mes) ?>">
              <button class="btn btn--danger btn--xs" title="Archivar">&times;</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>

<?php // ---------- Agente financiero (Groq) ---------- ?>
<?php $histAg = agenteHistorial($mes, 8); $agOk = groqConfig() !== null; ?>
<section class="agente" id="agente">
  <div class="agente__cab">
    <h2>🤖 Asesor financiero <small class="muted">· criterio de administrador de empresas · <?= e($mesLabel) ?></small></h2>
    <button type="button" class="btn btn--primary btn--sm" id="agReporte" <?= $agOk ? '' : 'disabled' ?>>Generar reporte del mes</button>
  </div>
  <?php if (!$agOk): ?>
    <p class="flash flash--error">El agente no está configurado: pega tu clave de Groq en el archivo <code>.env</code> (<code>GROQ_API_KEY=...</code>).</p>
  <?php endif; ?>
  <div class="agente__chat" id="agChat">
    <?php if (!$histAg): ?>
      <p class="muted" id="agVacio">Pídele un reporte del mes o pregúntale lo que necesites: “¿en qué estoy gastando de más?”, “¿cuánto necesito facturar para cubrir los fijos?”…</p>
    <?php endif; ?>
    <?php foreach ($histAg as $h): ?>
      <?php if ($h['tipo'] === 'pregunta'): ?><div class="agente__msg agente__msg--yo"><?= e($h['pregunta']) ?></div><?php endif; ?>
      <div class="agente__msg agente__msg--ia"><?= mdSeguro($h['respuesta']) ?>
        <div class="agente__meta"><?= $h['tipo'] === 'reporte' ? 'Reporte' : 'Respuesta' ?> · <?= e($h['usuario_nombre'] ?? '') ?> · <?= e(date('d/m/Y H:i', strtotime($h['creado_en']))) ?></div></div>
    <?php endforeach; ?>
  </div>
  <form class="agente__form" id="agForm">
    <input type="text" id="agPregunta" placeholder="Pregúntale al asesor sobre tus números..." autocomplete="off" <?= $agOk ? '' : 'disabled' ?>>
    <button class="btn btn--primary" <?= $agOk ? '' : 'disabled' ?>>Preguntar</button>
  </form>
  <div class="agente__chips">
    <?php foreach (['¿En qué estoy gastando de más este mes?', '¿Cuánto necesito facturar para cubrir los gastos fijos?',
                    '¿Qué cobros debo priorizar?', '¿Qué gastos puedo recortar sin afectar la operación?'] as $chip): ?>
      <button type="button" class="btn btn--ghost btn--xs" data-chip="<?= e($chip) ?>" <?= $agOk ? '' : 'disabled' ?>><?= e($chip) ?></button>
    <?php endforeach; ?>
  </div>
  <input type="hidden" id="agCsrf" value="<?= e(csrfToken()) ?>">
</section>
<script>
(function () {
  const chat = document.getElementById('agChat');
  const form = document.getElementById('agForm');
  const inp = document.getElementById('agPregunta');
  const btnRep = document.getElementById('agReporte');
  const mes = <?= json_encode($mes) ?>;
  const historial = [];
  let ocupado = false;

  const esc = (t) => t.replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  function burbuja(html, clase) {
    document.getElementById('agVacio')?.remove();
    const d = document.createElement('div');
    d.className = 'agente__msg ' + clase;
    d.innerHTML = html;
    chat.appendChild(d);
    chat.scrollTop = chat.scrollHeight;
    return d;
  }
  async function enviar(op, pregunta) {
    if (ocupado) return;
    ocupado = true;
    if (pregunta) burbuja(esc(pregunta), 'agente__msg--yo');
    const espera = burbuja('<span class="agente__pensando">Analizando tus números…</span>', 'agente__msg--ia');
    const datos = new FormData();
    datos.append('_csrf', document.getElementById('agCsrf').value);
    datos.append('op', op);
    datos.append('mes', mes);
    datos.append('pregunta', pregunta || '');
    datos.append('historial', JSON.stringify(historial));
    try {
      const r = await fetch('finanzas_agente.php', { method: 'POST', body: datos });
      const d = await r.json();
      if (!d.ok) throw new Error(d.error || 'Error');
      espera.innerHTML = d.html;
      if (pregunta) historial.push({ role: 'user', content: pregunta });
      historial.push({ role: 'assistant', content: d.texto });
    } catch (e) {
      espera.className = 'agente__msg agente__msg--err';
      espera.textContent = '⚠️ ' + e.message;
    }
    ocupado = false;
    chat.scrollTop = chat.scrollHeight;
  }
  btnRep?.addEventListener('click', () => enviar('reporte', ''));
  form?.addEventListener('submit', (ev) => {
    ev.preventDefault();
    const q = inp.value.trim();
    if (!q) return;
    inp.value = '';
    enviar('pregunta', q);
  });
  document.querySelectorAll('[data-chip]').forEach((b) => b.addEventListener('click', () => enviar('pregunta', b.dataset.chip)));
  chat.scrollTop = chat.scrollHeight;
})();
</script>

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
        <label class="field" id="movNatWrap" style="grid-column:1/-1"><span>¿Gasto fijo o variable?</span>
          <select name="gasto_fijo_id" id="movFijo">
            <option value="">Variable (gasto puntual)</option>
            <?php foreach ($fijos as $g): if ($g['archivado_en'] ?? null) continue; ?>
              <option value="<?= (int)$g['id'] ?>" data-cat="<?= e($g['categoria']) ?>" data-monto="<?= (int)$g['monto'] ?>" data-concepto="<?= e($g['concepto']) ?>">Pago de gasto fijo: <?= e($g['concepto']) ?></option>
            <?php endforeach; ?>
          </select></label>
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

  // Fijo/variable: solo para egresos; elegir un fijo precarga sus datos.
  const selFijo = document.getElementById('movFijo');
  const natWrap = document.getElementById('movNatWrap');
  const syncNat = () => { natWrap.style.display = selTipo.value === 'egreso' ? '' : 'none'; if (selTipo.value !== 'egreso') selFijo.value = ''; };
  selTipo.addEventListener('change', syncNat); syncNat();
  selFijo.addEventListener('change', () => {
    const o = selFijo.selectedOptions[0];
    if (!o.value) return;
    selCat.value = o.dataset.cat;
    const f = document.querySelector('#movModal [name="concepto"]'); if (!f.value) f.value = o.dataset.concepto;
    const mo = document.querySelector('#movModal [name="monto"]'); if (!mo.value) mo.value = o.dataset.monto;
  });

  const m = document.getElementById('movModal');
  const abrir = () => { m.hidden = false; document.body.style.overflow = 'hidden'; m.querySelector('input[name="monto"]').focus(); };
  const cerrar = () => { m.hidden = true; document.body.style.overflow = ''; };
  document.getElementById('btnNuevoMov')?.addEventListener('click', abrir);
  document.getElementById('movCancel').addEventListener('click', cerrar);
  m.addEventListener('click', (e) => { if (e.target === m) cerrar(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !m.hidden) cerrar(); });
})();
</script>

<?php // Modal: crear / editar gasto fijo ?>
<div class="modal" id="fijoModal" hidden>
  <div class="modal__card modal__card--sm">
    <h2 id="fijoTit">Nuevo gasto fijo</h2>
    <form method="post" class="form">
      <?= csrfField() ?>
      <input type="hidden" name="op" value="fijo_guardar">
      <input type="hidden" name="gid" value="0">
      <input type="hidden" name="mes" value="<?= e($mes) ?>">
      <label class="field"><span>Concepto *</span>
        <input type="text" name="concepto" required placeholder="Ej: Arriendo oficina, Internet, Nómina..." autocomplete="off"></label>
      <div class="grid-2">
        <label class="field"><span>Monto (COP) *</span>
          <input type="text" inputmode="numeric" name="monto" required autocomplete="off"></label>
        <label class="field"><span>Categoría</span>
          <select name="categoria"><?php foreach (CATEGORIAS_EGRESO as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>Se paga</span>
          <select name="periodicidad" id="fijoPer"><option value="mensual">Cada mes</option><option value="anual">Cada año</option></select></label>
        <label class="field"><span>Día de pago (1-31)</span>
          <input type="number" name="dia_pago" min="1" max="31" value="5" required></label>
        <label class="field" id="fijoMesWrap"><span>Mes de pago (anual)</span>
          <select name="mes_pago"><?php for ($i = 1; $i <= 12; $i++): ?><option value="<?= $i ?>"><?= e(explode(' ', mesEnEspanol(sprintf('2000-%02d', $i)))[0]) ?></option><?php endfor; ?></select></label>
      </div>
      <label class="field"><span>Notas</span><input type="text" name="notas" autocomplete="off"></label>
      <div class="modal__acciones"><span style="flex:1"></span>
        <button type="button" class="btn btn--ghost" data-cerrar>Cancelar</button>
        <button type="submit" class="btn btn--primary">Guardar</button></div>
    </form>
  </div>
</div>

<?php // Modal: registrar pago de un gasto fijo ?>
<div class="modal" id="pagoModal" hidden>
  <div class="modal__card modal__card--sm">
    <h2>Registrar pago</h2>
    <p class="muted" id="pagoTxt"></p>
    <form method="post" class="form">
      <?= csrfField() ?>
      <input type="hidden" name="op" value="fijo_pagar">
      <input type="hidden" name="gid" value="">
      <input type="hidden" name="mes" value="<?= e($mes) ?>">
      <div class="grid-2">
        <label class="field"><span>Monto pagado</span><input type="text" inputmode="numeric" name="monto" required></label>
        <label class="field"><span>Fecha</span><input type="date" name="fecha" required></label>
      </div>
      <div class="modal__acciones"><span style="flex:1"></span>
        <button type="button" class="btn btn--ghost" data-cerrar>Cancelar</button>
        <button type="submit" class="btn btn--ok">✓ Registrar pago</button></div>
    </form>
  </div>
</div>
<script>
(function () {
  const abrir = (m) => { m.hidden = false; document.body.style.overflow = 'hidden'; };
  const cerrar = (m) => { m.hidden = true; document.body.style.overflow = ''; };
  ['fijoModal', 'pagoModal'].forEach((id) => {
    const m = document.getElementById(id);
    m.addEventListener('click', (e) => { if (e.target === m || e.target.hasAttribute('data-cerrar')) cerrar(m); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !m.hidden) cerrar(m); });
  });
  const fm = document.getElementById('fijoModal');
  const f = fm.querySelector('form');
  const per = document.getElementById('fijoPer');
  const syncPer = () => { document.getElementById('fijoMesWrap').style.display = per.value === 'anual' ? '' : 'none'; };
  per.addEventListener('change', syncPer);
  document.getElementById('btnNuevoFijo')?.addEventListener('click', () => {
    f.reset(); f.gid.value = 0; document.getElementById('fijoTit').textContent = 'Nuevo gasto fijo'; syncPer(); abrir(fm); f.concepto.focus();
  });
  document.querySelectorAll('[data-editar-fijo]').forEach((b) => b.addEventListener('click', () => {
    const g = JSON.parse(b.dataset.editarFijo);
    f.gid.value = g.id; f.concepto.value = g.concepto; f.monto.value = g.monto; f.categoria.value = g.categoria;
    f.periodicidad.value = g.periodicidad; f.dia_pago.value = g.dia_pago; f.mes_pago.value = g.mes_pago || 1; f.notas.value = g.notas || '';
    document.getElementById('fijoTit').textContent = 'Editar gasto fijo'; syncPer(); abrir(fm);
  }));
  const pm = document.getElementById('pagoModal');
  const pf = pm.querySelector('form');
  document.querySelectorAll('[data-pagar]').forEach((b) => b.addEventListener('click', () => {
    const g = JSON.parse(b.dataset.pagar);
    pf.gid.value = g.id; pf.monto.value = g.monto; pf.fecha.value = g.fecha;
    document.getElementById('pagoTxt').textContent = g.concepto;
    abrir(pm);
  }));
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
