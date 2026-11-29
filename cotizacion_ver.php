<?php
require __DIR__ . '/includes/bootstrap.php';
requierePermiso('cotizaciones');

$id = (int)($_GET['id'] ?? 0);

/* ----------------------------------------------------------------- *
 *  GENERAR LA ORDEN DE PAGO desde una cotizacion aprobada.
 *  Crea un registro REAL (tipo='orden') con su propio numero OP-,
 *  copia los items y guarda la FK origen_id -> cotizacion.
 * ----------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['op'] ?? '') === 'generar_orden') {
    verificarCsrf();
    requireRol('admin', 'gerencia');

    $st = db()->prepare('SELECT * FROM cotizaciones WHERE id=?');
    $st->execute([$id]);
    $src = $st->fetch();

    if (!$src || $src['tipo'] !== 'cotizacion') {
        flash('Solo se puede generar una orden desde una cotizacion.', 'error');
        redirect('cotizacion_ver.php?id=' . $id);
    }
    if ($src['estado'] !== 'aprobada') {
        flash('La cotizacion debe estar aprobada.', 'error');
        redirect('cotizacion_ver.php?id=' . $id);
    }

    // No duplicar: si ya existe la orden de esta cotizacion, ir a ella.
    $yaSt = db()->prepare("SELECT id FROM cotizaciones WHERE tipo='orden' AND origen_id=? LIMIT 1");
    $yaSt->execute([$id]);
    if ($yaId = $yaSt->fetchColumn()) {
        flash('Esta cotizacion ya tiene su orden de pago.', 'error');
        redirect('cotizacion_ver.php?id=' . (int)$yaId);
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Copia la cabecera cambiando tipo, estado y enlazando el origen.
        $pdo->prepare(
            "INSERT INTO cotizaciones
                (tipo, origen_id, asunto, asunto_id, cliente_nombre, cliente_nit, cliente_contacto, cliente_telefono,
                 cliente_email, cliente_direccion, cliente_ciudad, segmento, forma_pago, anticipo, notas,
                 descuento, descuento_tipo, subtotal, recargo, total, utilidad_total, estado, usuario_id)
             SELECT 'orden', id, asunto, asunto_id, cliente_nombre, cliente_nit, cliente_contacto, cliente_telefono,
                    cliente_email, cliente_direccion, cliente_ciudad, segmento, forma_pago, anticipo, notas,
                    descuento, descuento_tipo, subtotal, recargo, total, utilidad_total, 'borrador', ?
               FROM cotizaciones WHERE id = ?"
        )->execute([usuarioActual()['id'], $id]);

        $nuevoId = (int)$pdo->lastInsertId();
        $numero  = 'OP-' . date('Y') . '-' . str_pad((string)$nuevoId, 4, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE cotizaciones SET numero=? WHERE id=?')->execute([$numero, $nuevoId]);

        // Copia los items tal cual (mismos precios ya calculados).
        $pdo->prepare(
            'INSERT INTO cotizacion_items
                (cotizacion_id, tipo_origen, servicio_id, producto_id, referencia, descripcion, unidad,
                 cantidad, base_es_costo, costo_base, margen_pct, precio_unit, subtotal, orden)
             SELECT ?, tipo_origen, servicio_id, producto_id, referencia, descripcion, unidad,
                    cantidad, base_es_costo, costo_base, margen_pct, precio_unit, subtotal, orden
               FROM cotizacion_items WHERE cotizacion_id = ?'
        )->execute([$nuevoId, $id]);

        $pdo->commit();

        registrarLog('crear', 'orden', $nuevoId,
            "$numero · generada desde " . $src['numero'] . ' · ' . $src['cliente_nombre'] . ' · ' . money($src['total']),
            ['origen_id' => $id, 'origen_numero' => $src['numero'], 'total' => $src['total']]);

        // v2: a quien se le emite una orden de pago pasa a Clientes (o se actualiza).
        $cliId = sincronizarClienteDeOrden($nuevoId);

        flash("Orden de pago $numero generada desde " . $src['numero'] . '.'
            . ($cliId ? ' El cliente quedo registrado en Clientes con su seguimiento.' : ''));
        redirect('cotizacion_ver.php?id=' . $nuevoId);
    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash('No se pudo generar la orden de pago.', 'error');
        redirect('cotizacion_ver.php?id=' . $id);
    }
}

$stmt = db()->prepare('SELECT c.*, u.nombre AS autor FROM cotizaciones c LEFT JOIN usuarios u ON u.id=c.usuario_id WHERE c.id=?');
$stmt->execute([$id]);
$cot = $stmt->fetch();
if (!$cot) { flash('Cotizacion no encontrada.', 'error'); redirect('cotizaciones.php'); }

$st2 = db()->prepare('SELECT * FROM cotizacion_items WHERE cotizacion_id=? ORDER BY orden');
$st2->execute([$id]);
$items = $st2->fetchAll();

$puedeEditar = tieneRol('admin', 'gerencia');
$esOrden = $cot['tipo'] === 'orden';

// Trazabilidad en los dos sentidos:
//   - si es una ORDEN: de que cotizacion nacio.
//   - si es una COTIZACION: que orden genero (si ya la genero).
$origen = null;
$ordenGenerada = null;
if ($esOrden && $cot['origen_id']) {
    $so = db()->prepare('SELECT id, numero FROM cotizaciones WHERE id=?');
    $so->execute([$cot['origen_id']]);
    $origen = $so->fetch() ?: null;
} elseif (!$esOrden) {
    $sg = db()->prepare("SELECT id, numero FROM cotizaciones WHERE tipo='orden' AND origen_id=? LIMIT 1");
    $sg->execute([$id]);
    $ordenGenerada = $sg->fetch() ?: null;
}

// Plataformas a las que se puede convertir una cotizacion aprobada.
$proyectos = [];
try {
    $proyectos = db()->query('SELECT id, nombre, emoji FROM proyectos WHERE activo=1 AND archivado_en IS NULL ORDER BY orden')->fetchAll();
} catch (PDOException $e) { /* BD sin migrar */ }

$titulo = ($esOrden ? 'Orden de pago ' : 'Cotizacion ') . ($cot['numero'] ?: '');
require __DIR__ . '/includes/layout_header.php';
?>
<?php if (!empty($cot['archivado_en'])): ?>
  <div class="flash flash--error no-print">
    📦 Este documento está <strong>archivado</strong> desde el <?= e(date('d/m/Y', strtotime($cot['archivado_en']))) ?>:
    no cuenta en listas ni métricas.
    <?php if (puede('archivo')): ?><a href="archivo.php?ent=<?= e($cot['tipo']) ?>">Restaurar desde Archivo</a><?php endif; ?>
  </div>
<?php endif; ?>
<?php if (!empty($cot['cliente_id'])): ?>
  <p class="muted no-print" style="margin:.2rem 0 .6rem">👤 Cliente en seguimiento:
    <a href="cliente.php?id=<?= (int)$cot['cliente_id'] ?>">ver ficha del cliente</a></p>
<?php endif; ?>
<div class="page-head no-print">
  <a href="cotizaciones.php<?= $esOrden ? '?tipo=orden' : '' ?>" class="btn btn--ghost btn--sm">&larr; Volver</a>
  <div class="acciones">
    <?php if ($puedeEditar): ?>
      <a href="cotizacion_form.php?id=<?= $cot['id'] ?>" class="btn btn--ghost btn--sm">Editar</a>
    <?php endif; ?>
    <a href="cotizacion_pdf.php?id=<?= $cot['id'] ?>" class="btn btn--primary btn--sm">Descargar PDF</a>
    <a href="cotizacion_pdf.php?id=<?= $cot['id'] ?>&dl=0" target="_blank" class="btn btn--ghost btn--sm">Ver PDF</a>

    <?php if (!$esOrden && $ordenGenerada): ?>
      <a href="cotizacion_ver.php?id=<?= (int)$ordenGenerada['id'] ?>" class="btn btn--ok btn--sm">
        Ver orden <?= e($ordenGenerada['numero']) ?> &rarr;</a>
    <?php elseif (!$esOrden && $cot['estado'] === 'aprobada' && $puedeEditar): ?>
      <form method="post" class="inline"
            onsubmit="return confirm('Generar la orden de pago de esta cotizacion?');">
        <?= csrfField() ?>
        <input type="hidden" name="op" value="generar_orden">
        <button class="btn btn--ok btn--sm">Generar orden de pago</button>
      </form>
    <?php endif; ?>

    <?php if ($esOrden && $origen): ?>
      <a href="cotizacion_ver.php?id=<?= (int)$origen['id'] ?>" class="btn btn--ghost btn--sm">
        &larr; Cotizacion <?= e($origen['numero']) ?></a>
    <?php endif; ?>

    <?php // Cotizacion aprobada -> darla de alta como cliente de una plataforma.
    if (!$esOrden && $cot['estado'] === 'aprobada' && $puedeEditar && $proyectos): ?>
      <span class="add-inline">
        <select id="proySelect" class="btn--sm" style="padding:6px 10px;border:1px solid var(--linea);border-radius:8px">
          <option value="">Convertir en suscripcion...</option>
          <?php foreach ($proyectos as $pr): ?>
            <option value="<?= (int)$pr['id'] ?>"><?= e(trim(($pr['emoji'] ?? '') . ' ' . $pr['nombre'])) ?></option>
          <?php endforeach; ?>
        </select>
      </span>
      <script>
      document.getElementById('proySelect').addEventListener('change', function () {
        if (this.value) location.href = 'proyecto.php?id=' + this.value + '&desde_cotizacion=<?= (int)$cot['id'] ?>';
      });
      </script>
    <?php endif; ?>
  </div>
</div>

<?php if ($esOrden && $origen): ?>
  <p class="filtro-resumen muted">
    Esta orden nacio de la cotizacion <strong><?= e($origen['numero']) ?></strong>.
  </p>
<?php endif; ?>

<article class="doc panel">
  <header class="doc-head">
    <div>
      <div class="logo">SMED</div>
      <p class="muted">SMED Technology · smedtech.com.co</p>
    </div>
    <div class="doc-meta">
      <h1>Cotizacion</h1>
      <p><strong><?= e($cot['numero']) ?></strong></p>
      <p class="muted"><?= e(date('d/m/Y', strtotime($cot['creado_en']))) ?></p>
      <span class="tag tag--<?= $cot['estado']==='aprobada'?'fijo':'requerimientos' ?>"><?= e(ucfirst($cot['estado'])) ?></span>
    </div>
  </header>

  <section class="doc-cliente">
    <h3>Cliente</h3>
    <p><strong><?= e($cot['cliente_nombre']) ?></strong> <span class="badge"><?= e($cot['segmento']) ?></span></p>
    <?php if ($cot['cliente_contacto']): ?><p class="muted"><?= e($cot['cliente_contacto']) ?></p><?php endif; ?>
    <?php if ($cot['cliente_email']): ?><p class="muted"><?= e($cot['cliente_email']) ?></p><?php endif; ?>
  </section>

  <table class="table doc-items">
    <thead><tr><th>Descripcion</th><th class="num">Cant.</th><th class="num">P. unitario</th><th class="num">Subtotal</th></tr></thead>
    <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= e($it['descripcion']) ?></td>
          <td class="num"><?= rtrim(rtrim(number_format($it['cantidad'],2,',','.'),'0'),',') ?></td>
          <td class="num"><?= money($it['precio_unit']) ?></td>
          <td class="num"><?= money($it['subtotal']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="doc-totales">
    <div class="tot-row"><span>Subtotal</span><strong><?= money($cot['subtotal']) ?></strong></div>
    <?php if ($cot['descuento'] > 0): ?>
      <div class="tot-row"><span>Descuento</span><strong>- <?= money($cot['descuento']) ?></strong></div>
    <?php endif; ?>
    <?php if ($cot['recargo'] > 0): ?>
      <div class="tot-row"><span>Recargo empresas (3% serv / 6% prod)</span><strong><?= money($cot['recargo']) ?></strong></div>
    <?php endif; ?>
    <div class="tot-row tot-row--big"><span>TOTAL</span><strong><?= money($cot['total']) ?></strong></div>
  </div>

  <?php if ($cot['notas']): ?>
    <section class="doc-notas"><h3>Notas</h3><p><?= nl2br(e($cot['notas'])) ?></p></section>
  <?php endif; ?>

  <?php if ($puedeEditar): ?>
    <p class="doc-util no-print muted">Utilidad estimada (uso interno): <strong><?= money($cot['utilidad_total']) ?></strong></p>
  <?php endif; ?>
</article>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
