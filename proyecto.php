<?php
/**
 * FICHA DE PROYECTO  ·  CRM SMED
 * Los clientes que compraron esta plataforma: quien paga, cuanto,
 * que plan, B2B o B2C, y cuando le toca renovar.
 */
require __DIR__ . '/includes/bootstrap.php';
requierePermiso('proyectos');

$id = (int)($_GET['id'] ?? 0);
$puedeEditar = tieneRol('admin', 'gerencia');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    requireRol('admin', 'gerencia');
    $op  = $_POST['op'] ?? '';
    $sid = (int)($_POST['sid'] ?? 0);

    if ($op === 'guardar') {
        $datos = [
            'cliente_nombre'   => trim($_POST['cliente_nombre'] ?? ''),
            'cliente_nit'      => trim($_POST['cliente_nit'] ?? '') ?: null,
            'cliente_contacto' => trim($_POST['cliente_contacto'] ?? '') ?: null,
            'cliente_email'    => trim($_POST['cliente_email'] ?? '') ?: null,
            'cliente_telefono' => trim($_POST['cliente_telefono'] ?? '') ?: null,
            'segmento'         => in_array($_POST['segmento'] ?? '', ['B2B','B2C'], true) ? $_POST['segmento'] : 'B2C',
            'plan'             => trim($_POST['plan'] ?? '') ?: null,
            'precio'           => max(0, pesosInt($_POST['precio'] ?? 0)),
            'periodicidad'     => ($_POST['periodicidad'] ?? '') === 'anual' ? 'anual' : 'mensual',
            'estado'           => in_array($_POST['estado'] ?? '', ESTADOS_SUSCRIPCION, true) ? $_POST['estado'] : 'activo',
            'fecha_inicio'     => ($_POST['fecha_inicio'] ?? '') !== '' ? $_POST['fecha_inicio'] : null,
            'proxima_renovacion' => ($_POST['proxima_renovacion'] ?? '') !== '' ? $_POST['proxima_renovacion'] : null,
            'url_instancia'    => trim($_POST['url_instancia'] ?? '') ?: null,
            'notas'            => trim($_POST['notas'] ?? '') ?: null,
        ];

        if ($datos['cliente_nombre'] === '') {
            flash('El nombre del cliente es obligatorio.', 'error');
            redirect("proyecto.php?id=$id");
        }

        if ($sid > 0) {
            $sets = implode(', ', array_map(fn($c) => "$c=?", array_keys($datos)));
            db()->prepare("UPDATE suscripciones SET $sets WHERE id=? AND proyecto_id=?")
                ->execute([...array_values($datos), $sid, $id]);
            registrarLog('editar', 'suscripcion', $sid,
                $datos['cliente_nombre'] . ' · ' . money($datos['precio']) . '/' . $datos['periodicidad']);
            flash('Cliente actualizado.');
        } else {
            $cols = implode(',', array_keys($datos));
            $ph   = implode(',', array_fill(0, count($datos), '?'));
            db()->prepare("INSERT INTO suscripciones (proyecto_id, $cols) VALUES (?, $ph)")
                ->execute([$id, ...array_values($datos)]);
            $sid = (int)db()->lastInsertId();
            registrarLog('crear', 'suscripcion', $sid,
                $datos['cliente_nombre'] . ' · ' . money($datos['precio']) . '/' . $datos['periodicidad']);
            flash('Cliente agregado.');
        }
        redirect("proyecto.php?id=$id");
    }

    if ($op === 'eliminar') {
        requireRol('admin');
        $st = db()->prepare('SELECT cliente_nombre FROM suscripciones WHERE id=? AND proyecto_id=?');
        $st->execute([$sid, $id]);
        $nom = (string)$st->fetchColumn();
        // v2: se archiva (no se borra).
        archivar('suscripcion', [$sid], $nom);
        flash('Cliente archivado. Se puede restaurar desde Archivo.');
        redirect("proyecto.php?id=$id");
    }
}

$st = db()->prepare('SELECT * FROM proyectos WHERE id=? AND archivado_en IS NULL');
$st->execute([$id]);
$proy = $st->fetch();
if (!$proy) { flash('Proyecto no encontrado.', 'error'); redirect('proyectos.php'); }

$fEstado = $_GET['estado'] ?? '';
$fSeg    = $_GET['segmento'] ?? '';
$q       = trim($_GET['q'] ?? '');

$sql = 'SELECT * FROM suscripciones WHERE proyecto_id = ? AND archivado_en IS NULL';
$params = [$id];
if (in_array($fEstado, ESTADOS_SUSCRIPCION, true)) { $sql .= ' AND estado=?'; $params[] = $fEstado; }
if (in_array($fSeg, ['B2B','B2C'], true)) { $sql .= ' AND segmento=?'; $params[] = $fSeg; }
if ($q !== '') { $sql .= ' AND (cliente_nombre LIKE ? OR cliente_email LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
$sql .= " ORDER BY FIELD(estado,'moroso','negociacion','activo','prueba','cancelado'), proxima_renovacion IS NULL, proxima_renovacion";

$stm = db()->prepare($sql);
$stm->execute($params);
$subs = $stm->fetchAll();

$mrr = array_sum(array_map('mrrDe', $subs));
$nActivos = count(array_filter($subs, fn($s) => $s['estado'] === 'activo'));

$badgeSus = ['activo' => 'tag--fijo', 'negociacion' => 'tag--requerimientos',
             'prueba' => 'tag--variable', 'moroso' => 'tag--rechazada', 'cancelado' => 'tag--cancel'];

// Si venimos de "convertir cotizacion en suscripcion", precargamos el cliente.
$pre = ['cliente_nombre'=>'','cliente_nit'=>'','cliente_contacto'=>'','cliente_email'=>'',
        'cliente_telefono'=>'','segmento'=>'B2C','precio'=>0,'cotizacion_id'=>0];
if ($cotId = (int)($_GET['desde_cotizacion'] ?? 0)) {
    $sc = db()->prepare('SELECT * FROM cotizaciones WHERE id=?');
    $sc->execute([$cotId]);
    if ($c = $sc->fetch()) {
        $pre = [
            'cliente_nombre'   => $c['cliente_nombre'],
            'cliente_nit'      => $c['cliente_nit'],
            'cliente_contacto' => $c['cliente_contacto'],
            'cliente_email'    => $c['cliente_email'],
            'cliente_telefono' => $c['cliente_telefono'],
            'segmento'         => $c['segmento'],
            'precio'           => (float)$c['total'],
            'cotizacion_id'    => $cotId,
        ];
    }
}

$titulo = $proy['nombre'];
require __DIR__ . '/includes/layout_header.php';
?>
<div class="page-head">
  <h1><?= e($proy['emoji'] ?: '🚀') ?> <?= e($proy['nombre']) ?>
    <span class="muted">— clientes (<?= count($subs) ?>)</span></h1>
  <div class="acciones">
    <a href="proyectos.php" class="btn btn--ghost btn--sm">&larr; Proyectos</a>
    <?php if ($puedeEditar): ?>
      <button type="button" class="btn btn--primary btn--sm" id="btnNuevoCli">+ Nuevo cliente</button>
    <?php endif; ?>
  </div>
</div>

<div class="cards">
  <div class="card">
    <span class="card__label">MRR (ingreso al mes)</span>
    <span class="card__num"><?= money($mrr) ?></span>
    <span class="muted">de <?= $nActivos ?> cliente(s) activo(s)</span>
  </div>
  <div class="card">
    <span class="card__label">Estado de la plataforma</span>
    <span class="card__num" style="font-size:1.3rem">
      <?= !$proy['url'] ? 'Sin publicar' : ($proy['ping_ok'] === null ? 'Sin comprobar' : ($proy['ping_ok'] ? 'En linea' : 'Caida')) ?>
    </span>
    <span class="muted">
      <?= $proy['url'] ? e(preg_replace('~^https?://~', '', rtrim($proy['url'], '/'))) : e(estadoProyectoLabel($proy['estado'])) ?>
    </span>
  </div>
</div>

<form method="get" class="filtros filtros--grid">
  <input type="hidden" name="id" value="<?= $id ?>">
  <label class="filtro"><span>Buscar</span>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cliente o email..."></label>
  <label class="filtro"><span>Estado</span>
    <select name="estado">
      <option value="">Todos</option>
      <?php foreach (['negociacion'=>'En negociacion','activo'=>'Activo','prueba'=>'Prueba','moroso'=>'En mora','cancelado'=>'Cancelado'] as $v=>$t): ?>
        <option value="<?= $v ?>" <?= $fEstado===$v?'selected':'' ?>><?= $t ?></option>
      <?php endforeach; ?>
    </select></label>
  <label class="filtro"><span>Segmento</span>
    <select name="segmento">
      <option value="">Todos</option>
      <option value="B2B" <?= $fSeg==='B2B'?'selected':'' ?>>B2B (empresa)</option>
      <option value="B2C" <?= $fSeg==='B2C'?'selected':'' ?>>B2C (persona)</option>
    </select></label>
  <div class="filtro filtro--acciones">
    <button class="btn btn--primary btn--sm">Filtrar</button>
    <a href="proyecto.php?id=<?= $id ?>" class="btn btn--ghost btn--sm">Limpiar</a>
  </div>
</form>

<div class="table-wrap">
<table class="table">
  <thead>
    <tr><th>Cliente</th><th>Seg.</th><th>Plan</th><th class="num">Cuota</th>
        <th class="num">MRR</th><th>Renueva</th><th>Estado</th><th></th></tr>
  </thead>
  <tbody>
    <?php if (!$subs): ?>
      <tr><td colspan="8" class="empty">Aun no hay clientes en esta plataforma.</td></tr>
    <?php endif; ?>
    <?php foreach ($subs as $s):
      $dias = $s['proxima_renovacion'] ? (int)floor((strtotime($s['proxima_renovacion']) - strtotime('today')) / 86400) : null;
      $urge = $s['estado'] === 'activo' && $dias !== null && $dias <= 30; ?>
      <tr>
        <td>
          <strong><?= e($s['cliente_nombre']) ?></strong>
          <?php if ($s['cliente_email']): ?><br><small class="muted"><?= e($s['cliente_email']) ?></small><?php endif; ?>
        </td>
        <td><span class="badge"><?= e($s['segmento']) ?></span></td>
        <td><?= e($s['plan'] ?: '—') ?></td>
        <td class="num"><?= money($s['precio']) ?><br><small class="muted">/<?= e($s['periodicidad'] === 'anual' ? 'año' : 'mes') ?></small></td>
        <td class="num"><?= $s['estado'] === 'activo' ? money(mrrDe($s)) : '<span class="muted">—</span>' ?></td>
        <td>
          <?php if ($s['proxima_renovacion']): ?>
            <?= e(date('d/m/Y', strtotime($s['proxima_renovacion']))) ?>
            <?php if ($urge): ?>
              <br><small style="color:#d83a3a;font-weight:600">
                <?= $dias < 0 ? 'vencio hace ' . abs($dias) . 'd' : "en {$dias}d" ?></small>
            <?php endif; ?>
          <?php else: ?><span class="muted">—</span><?php endif; ?>
        </td>
        <td><span class="tag <?= $badgeSus[$s['estado']] ?? '' ?>"><?= e(estadoSuscripcionLabel($s['estado'])) ?></span></td>
        <td class="acciones">
          <?php if ($puedeEditar): ?>
            <button type="button" class="btn btn--ghost btn--xs btn-edit-cli"
                    data-json="<?= e(json_encode($s, JSON_UNESCAPED_UNICODE)) ?>">Editar</button>
            <?php if (tieneRol('admin')): ?>
              <form method="post" class="inline" onsubmit="return confirm('¿Archivar a <?= e($s['cliente_nombre']) ?>? Se puede restaurar desde Archivo.');">
                <?= csrfField() ?><input type="hidden" name="op" value="eliminar">
                <input type="hidden" name="sid" value="<?= (int)$s['id'] ?>">
                <button class="btn btn--danger btn--xs">Archivar</button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>

<?php if ($puedeEditar): ?>
<div class="modal" id="cliModal" hidden>
  <div class="modal__card">
    <h2 id="cliTitulo">Nuevo cliente</h2>
    <p class="muted">Quien compro <strong><?= e($proy['nombre']) ?></strong> y que paga por ella.</p>
    <form method="post" class="form">
      <?= csrfField() ?>
      <input type="hidden" name="op" value="guardar">
      <input type="hidden" name="sid" id="cliSid" value="0">
      <div class="modal__cuerpo">
        <div class="grid-2">
          <label class="field"><span>Cliente / Empresa *</span>
            <input type="text" name="cliente_nombre" id="f_cliente_nombre" required value="<?= e($pre['cliente_nombre']) ?>"></label>
          <label class="field"><span>Segmento</span>
            <select name="segmento" id="f_segmento">
              <option value="B2C" <?= $pre['segmento']==='B2C'?'selected':'' ?>>B2C (persona)</option>
              <option value="B2B" <?= $pre['segmento']==='B2B'?'selected':'' ?>>B2B (empresa)</option>
            </select></label>
          <label class="field"><span>NIT / CIF</span>
            <input type="text" name="cliente_nit" id="f_cliente_nit" value="<?= e($pre['cliente_nit']) ?>"></label>
          <label class="field"><span>Contacto</span>
            <input type="text" name="cliente_contacto" id="f_cliente_contacto" value="<?= e($pre['cliente_contacto']) ?>"></label>
          <label class="field"><span>Email</span>
            <input type="email" name="cliente_email" id="f_cliente_email" value="<?= e($pre['cliente_email']) ?>"></label>
          <label class="field"><span>Telefono</span>
            <input type="text" name="cliente_telefono" id="f_cliente_telefono" value="<?= e($pre['cliente_telefono']) ?>"></label>

          <label class="field"><span>Plan</span>
            <input type="text" name="plan" id="f_plan" placeholder="Basico, Pro, Enterprise..."></label>
          <label class="field"><span>Estado</span>
            <select name="estado" id="f_estado">
              <option value="negociacion">En negociacion (aun no paga)</option>
              <option value="prueba">Prueba (aun no paga)</option>
              <option value="activo">Activo (paga)</option>
              <option value="moroso">En mora (deberia pagar)</option>
              <option value="cancelado">Cancelado</option>
            </select></label>

          <label class="field"><span>Cuota (COP)</span>
            <input type="text" inputmode="numeric" name="precio" id="f_precio" value="<?= $pre['precio'] ? (int)$pre['precio'] : '' ?>"></label>
          <label class="field"><span>Cada</span>
            <select name="periodicidad" id="f_periodicidad">
              <option value="mensual">Mes</option>
              <option value="anual">Año</option>
            </select></label>

          <label class="field"><span>Inicio</span>
            <input type="date" name="fecha_inicio" id="f_fecha_inicio"></label>
          <label class="field"><span>Proxima renovacion</span>
            <input type="date" name="proxima_renovacion" id="f_proxima_renovacion"></label>
        </div>

        <label class="field"><span>Instancia del cliente <span class="muted">(si tiene la suya)</span></span>
          <input type="url" name="url_instancia" id="f_url_instancia" placeholder="https://donaana.bakery.smedtech.com.co/"></label>
        <label class="field"><span>Notas</span>
          <textarea name="notas" id="f_notas" rows="2"></textarea></label>
      </div>

      <div class="modal__acciones">
        <span style="flex:1"></span>
        <button type="button" class="btn btn--ghost" id="cliCancel">Cancelar</button>
        <button type="submit" class="btn btn--primary">Guardar cliente</button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  const m = document.getElementById('cliModal');
  const campos = ['cliente_nombre','cliente_nit','cliente_contacto','cliente_email','cliente_telefono',
                  'segmento','plan','precio','periodicidad','estado','fecha_inicio','proxima_renovacion',
                  'url_instancia','notas'];

  function abrir(datos) {
    document.getElementById('cliTitulo').textContent = datos ? 'Editar cliente' : 'Nuevo cliente';
    document.getElementById('cliSid').value = datos ? datos.id : 0;
    if (datos) {
      campos.forEach((c) => {
        const el = document.getElementById('f_' + c);
        if (el) el.value = datos[c] ?? '';
      });
    }
    m.hidden = false;
    document.body.style.overflow = 'hidden';
  }
  const cerrar = () => { m.hidden = true; document.body.style.overflow = ''; };

  document.getElementById('btnNuevoCli').addEventListener('click', () => abrir(null));
  document.querySelectorAll('.btn-edit-cli').forEach((b) =>
    b.addEventListener('click', () => abrir(JSON.parse(b.dataset.json))));
  document.getElementById('cliCancel').addEventListener('click', cerrar);
  m.addEventListener('click', (e) => { if (e.target === m) cerrar(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !m.hidden) cerrar(); });

  <?php if ($pre['cotizacion_id']): ?>
  abrir(null);   // venimos de una cotizacion: el formulario ya trae el cliente
  <?php endif; ?>
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
