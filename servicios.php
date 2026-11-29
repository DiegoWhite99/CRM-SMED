<?php
require __DIR__ . '/includes/bootstrap.php';
requierePermiso('catalogo');

$accion = $_GET['accion'] ?? 'lista';

/* ----------------------------------------------------------------- *
 *  ACCIONES POST (crear / actualizar / eliminar / toggle)
 * ----------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    requireRol('admin', 'gerencia'); // solo admin y gerencia modifican precios
    $op = $_POST['op'] ?? '';

    if ($op === 'guardar') {
        $id          = (int)($_POST['id'] ?? 0);
        $categoria   = (int)($_POST['categoria_id'] ?? 0);
        $segmento    = in_array($_POST['segmento'] ?? '', ['B2B','B2C','BOTH'], true) ? $_POST['segmento'] : 'BOTH';
        $nombre      = trim($_POST['nombre'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');
        $tipo        = in_array($_POST['tipo_precio'] ?? '', ['fijo','variable','requerimientos'], true) ? $_POST['tipo_precio'] : 'fijo';
        $activo      = isset($_POST['activo']) ? 1 : 0;

        // Normaliza precios segun el tipo
        $precio = ($tipo === 'fijo' && $_POST['precio'] !== '') ? (float)$_POST['precio'] : null;
        $visita = ($tipo === 'variable' && $_POST['valor_visita'] !== '') ? (float)$_POST['valor_visita'] : null;

        if ($nombre === '' || $categoria === 0) {
            flash('Nombre y categoria son obligatorios.', 'error');
            redirect('servicios.php?accion=' . ($id ? "editar&id=$id" : 'nuevo'));
        }

        try {
            // Codigo estandar SD/SN/SS-###: lo asigna el sistema segun el pilar.
            $actual = null;
            if ($id > 0) {
                $stA = db()->prepare('SELECT codigo FROM servicios WHERE id=?');
                $stA->execute([$id]);
                $actual = $stA->fetchColumn() ?: null;
            }
            $codigo = codigoParaGuardar($actual, $categoria);

            if ($id > 0) {
                db()->prepare(
                    // codigo_anterior va PRIMERO: MySQL evalua el SET en orden.
                    'UPDATE servicios SET codigo_anterior = IF(? <> codigo, codigo, codigo_anterior),
                        categoria_id=?, segmento=?, nombre=?, codigo=?, descripcion=?,
                        tipo_precio=?, precio=?, valor_visita=?, activo=? WHERE id=?'
                )->execute([$codigo,$categoria,$segmento,$nombre,$codigo,$descripcion,$tipo,$precio,$visita,$activo,$id]);
                registrarLog('editar', 'servicio', $id, "$codigo · $nombre",
                    ['tipo_precio'=>$tipo, 'precio'=>$precio, 'valor_visita'=>$visita, 'activo'=>$activo]);
                flash($actual && $actual !== $codigo ? "Servicio actualizado. Cambio de pilar: nuevo codigo $codigo (antes $actual)." : 'Servicio actualizado.');
            } else {
                db()->prepare(
                    'INSERT INTO servicios (categoria_id,segmento,nombre,codigo,descripcion,tipo_precio,precio,valor_visita,activo)
                     VALUES (?,?,?,?,?,?,?,?,?)'
                )->execute([$categoria,$segmento,$nombre,$codigo,$descripcion,$tipo,$precio,$visita,$activo]);
                registrarLog('crear', 'servicio', (int)db()->lastInsertId(), "$codigo · $nombre",
                    ['tipo_precio'=>$tipo, 'precio'=>$precio, 'valor_visita'=>$visita]);
                flash("Servicio creado con el codigo $codigo.");
            }
        } catch (PDOException $e) {
            flash($e->getCode() === '23000' ? 'Ese codigo ya existe.' : 'Error al guardar.', 'error');
            redirect('servicios.php?accion=' . ($id ? "editar&id=$id" : 'nuevo'));
        }
        redirect('servicios.php');
    }

    if ($op === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        db()->prepare('UPDATE servicios SET activo = 1 - activo WHERE id = ?')->execute([$id]);
        $st = db()->prepare('SELECT codigo, nombre, activo FROM servicios WHERE id=?');
        $st->execute([$id]);
        $s = $st->fetch();
        registrarLog('estado', 'servicio', $id,
            ($s ? $s['codigo'] . ' · ' . $s['nombre'] : "#$id") . ' → ' . (($s['activo'] ?? 0) ? 'activo' : 'inactivo'));
        flash('Estado actualizado.');
        redirect('servicios.php');
    }

    // v2: nada se borra. "Eliminar" archiva (se restaura desde Archivo).
    if ($op === 'eliminar') {
        if (!tieneRol('admin') && !puede('catalogo_borrar')) { http_response_code(403); exit('Sin permiso.'); }
        $n = archivar('servicio', [(int)($_POST['id'] ?? 0)]);
        flash($n ? 'Servicio archivado. Puedes restaurarlo desde Archivo.' : 'No se encontro el servicio.');
        redirect('servicios.php');
    }
}

$categorias = categoriasCatalogo();

/* ----------------------------------------------------------------- *
 *  FORMULARIO (nuevo / editar)
 * ----------------------------------------------------------------- */
if ($accion === 'nuevo' || $accion === 'editar') {
    requireRol('admin', 'gerencia');
    $s = ['id'=>0,'categoria_id'=>1,'segmento'=>'BOTH','nombre'=>'','codigo'=>'',
          'descripcion'=>'','tipo_precio'=>'fijo','precio'=>'','valor_visita'=>'','activo'=>1];
    if ($accion === 'editar') {
        $stmt = db()->prepare('SELECT * FROM servicios WHERE id = ?');
        $stmt->execute([(int)($_GET['id'] ?? 0)]);
        $row = $stmt->fetch();
        if (!$row) { flash('Servicio no encontrado.', 'error'); redirect('servicios.php'); }
        $s = $row;
    }

    $titulo = $accion === 'nuevo' ? 'Nuevo servicio' : 'Editar servicio';
    require __DIR__ . '/includes/layout_header.php';
    ?>
    <div class="page-head">
      <h1><?= e($titulo) ?></h1>
      <a href="servicios.php" class="btn btn--ghost btn--sm">&larr; Volver</a>
    </div>
    <form method="post" class="form form--wide panel">
      <?= csrfField() ?>
      <input type="hidden" name="op" value="guardar">
      <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
      <div class="grid-2">
        <label class="field"><span>Nombre *</span>
          <input type="text" name="nombre" value="<?= e($s['nombre']) ?>" required></label>
        <label class="field"><span>Codigo (automatico)</span>
          <input type="text" value="<?= e($s['codigo'] ?: 'Se asigna al guardar') ?>" readonly class="input--ro"
                 title="S + pilar (D Dev · N Networks · S Support) + consecutivo"></label>
        <label class="field"><span>Categoria / pilar *</span>
          <select name="categoria_id" required>
            <?php foreach ($categorias as $c): ?>
              <option value="<?= $c['id'] ?>" <?= $c['id']==$s['categoria_id']?'selected':'' ?>>S<?= e($c['pilar']) ?> · <?= e($c['nombre']) ?></option>
            <?php endforeach; ?>
          </select></label>
        <label class="field"><span>Segmento</span>
          <select name="segmento">
            <?php foreach (['BOTH'=>'Ambos (B2B y B2C)','B2B'=>'B2B','B2C'=>'B2C'] as $v=>$t): ?>
              <option value="<?= $v ?>" <?= $v==$s['segmento']?'selected':'' ?>><?= $t ?></option>
            <?php endforeach; ?>
          </select></label>
      </div>
      <label class="field"><span>Descripcion</span>
        <textarea name="descripcion" rows="2"><?= e($s['descripcion']) ?></textarea></label>

      <fieldset class="fieldset">
        <legend>Precio</legend>
        <label class="field"><span>Tipo de precio</span>
          <select name="tipo_precio" id="tipo_precio">
            <option value="fijo"           <?= $s['tipo_precio']==='fijo'?'selected':'' ?>>Precio fijo</option>
            <option value="variable"       <?= $s['tipo_precio']==='variable'?'selected':'' ?>>Variable (visita + cotizacion)</option>
            <option value="requerimientos" <?= $s['tipo_precio']==='requerimientos'?'selected':'' ?>>Segun requerimientos</option>
          </select></label>
        <div class="grid-2">
          <label class="field" id="campo_precio"><span>Precio fijo (COP)</span>
            <input type="number" name="precio" min="0" step="100" value="<?= e($s['precio']) ?>"></label>
          <label class="field" id="campo_visita"><span>Valor visita valoracion (COP)</span>
            <input type="number" name="valor_visita" min="0" step="100" value="<?= e($s['valor_visita']) ?>"></label>
        </div>
        <p class="hint">El tipo "Segun requerimientos" no lleva precio: se cotiza a medida.</p>
      </fieldset>

      <?php if (!empty($s['codigo_anterior'])): ?>
        <p class="hint">Codigo anterior: <code><?= e($s['codigo_anterior']) ?></code></p>
      <?php endif; ?>
      <p class="hint">Si cambias el servicio a otro pilar, recibe un codigo nuevo de ese pilar.</p>
      <label class="check"><input type="checkbox" name="activo" <?= $s['activo']?'checked':'' ?>> Activo</label>
      <button type="submit" class="btn btn--primary">Guardar servicio</button>
    </form>
    <script>
      const tp = document.getElementById('tipo_precio');
      const cp = document.getElementById('campo_precio');
      const cv = document.getElementById('campo_visita');
      function syncPrecio() {
        cp.style.display = tp.value === 'fijo' ? '' : 'none';
        cv.style.display = tp.value === 'variable' ? '' : 'none';
      }
      tp.addEventListener('change', syncPrecio); syncPrecio();
    </script>
    <?php
    require __DIR__ . '/includes/layout_footer.php';
    exit;
}

/* ----------------------------------------------------------------- *
 *  LISTA (con filtros)
 * ----------------------------------------------------------------- */
$fCat  = (int)($_GET['cat'] ?? 0);
$fPilar = isset(PILARES[$_GET['pilar'] ?? '']) ? $_GET['pilar'] : '';
$fTipo = $_GET['tipo'] ?? '';
$q     = trim($_GET['q'] ?? '');

$sql = 'SELECT s.*, c.nombre AS categoria, c.pilar FROM servicios s
        JOIN categorias c ON c.id = s.categoria_id WHERE s.archivado_en IS NULL';
$params = [];
if ($fPilar)            { $sql .= ' AND c.pilar = ?'; $params[] = $fPilar; }
if ($fCat)              { $sql .= ' AND s.categoria_id = ?'; $params[] = $fCat; }
if (in_array($fTipo, ['fijo','variable','requerimientos'], true)) { $sql .= ' AND s.tipo_precio = ?'; $params[] = $fTipo; }
if ($q !== '')          { $sql .= ' AND (s.nombre LIKE ? OR s.codigo LIKE ? OR s.codigo_anterior LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
$sql .= ' ORDER BY s.codigo';
$stmt = db()->prepare($sql); $stmt->execute($params);
$servicios = $stmt->fetchAll();

/* Exportar lo que se esta viendo (respeta filtros): Excel, CSV o PDF.
   Mismas columnas que la importacion: se puede exportar, editar y reimportar. */
$fmtExport = $_GET['export'] ?? '';
if (in_array($fmtExport, ['csv', 'xlsx', 'pdf'], true)) {
    require __DIR__ . '/includes/export.php';
    $filas = array_map(fn($s) => [
        $s['codigo'], $s['nombre'], 'S' . $s['pilar'] . ' · ' . PILARES[$s['pilar']], $s['categoria'], $s['segmento'],
        $s['tipo_precio'], $s['precio'] === null ? '' : (int)$s['precio'],
        $s['valor_visita'] === null ? '' : (int)$s['valor_visita'],
        (string)$s['descripcion'], $s['activo'] ? 'Si' : 'No',
    ], $servicios);
    registrarLog('exportar', 'servicio', null, 'Catalogo de servicios (' . strtoupper($fmtExport) . ', ' . count($filas) . ' filas)');
    if ($fmtExport === 'pdf') {
        $pdfFilas = array_map(fn($f) => [$f[0], $f[1], $f[3], $f[4], tipoPrecioLabel($f[5]),
            $f[6] === '' ? '—' : money($f[6]), $f[7] === '' ? '—' : money($f[7]), $f[9]], $filas);
        exportarPdfTabla('catalogo_servicios', 'Catálogo de servicios',
            ['Codigo', 'Servicio', 'Categoria', 'Seg.', 'Tipo de precio', 'Precio', 'Visita', 'Activo'], $pdfFilas,
            'SD = Smed Dev · SN = Smed Networks · SS = Smed Support');
    }
    despacharExport('catalogo_servicios', COLUMNAS_SERVICIOS, $filas);
}
$qsExport = fn($fmt) => 'servicios.php?' . http_build_query(array_merge($_GET, ['export' => $fmt]));

$puedeEditar = tieneRol('admin', 'gerencia');
$titulo = 'Servicios';
require __DIR__ . '/includes/layout_header.php';
require __DIR__ . '/includes/subnav_catalogo.php';
?>
<div class="page-head">
  <h1>Servicios <span class="muted">(<?= count($servicios) ?>)</span></h1>
  <div class="acciones">
    <a href="<?= e($qsExport('xlsx')) ?>" class="btn btn--ghost btn--sm">Excel</a>
    <a href="<?= e($qsExport('pdf')) ?>" class="btn btn--ghost btn--sm">PDF</a>
    <a href="<?= e($qsExport('csv')) ?>" class="btn btn--ghost btn--sm">CSV</a>
    <?php if ($puedeEditar): ?>
      <a href="catalogo_importar.php?tipo=servicios" class="btn btn--ghost btn--sm">Importar</a>
      <a href="servicios.php?accion=nuevo" class="btn btn--primary btn--sm">+ Nuevo servicio</a>
    <?php endif; ?>
  </div>
</div>
<p class="muted" style="margin-top:-.4rem">Codigos: <strong>SD</strong> Smed Dev · <strong>SN</strong> Smed Networks (incluye Guard) ·
  <strong>SS</strong> Smed Support · seguido del consecutivo del pilar.</p>

<form method="get" class="filtros">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar nombre o codigo...">
  <select name="pilar">
    <option value="">Todos los pilares</option>
    <?php foreach (PILARES as $k => $t): ?>
      <option value="<?= $k ?>" <?= $fPilar === $k ? 'selected' : '' ?>>S<?= $k ?> · <?= e($t) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="cat">
    <option value="0">Todas las categorias</option>
    <?php foreach ($categorias as $c): ?>
      <option value="<?= $c['id'] ?>" <?= $c['id']==$fCat?'selected':'' ?>><?= e($c['nombre']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="tipo">
    <option value="">Todos los tipos</option>
    <option value="fijo"           <?= $fTipo==='fijo'?'selected':'' ?>>Precio fijo</option>
    <option value="variable"       <?= $fTipo==='variable'?'selected':'' ?>>Variable</option>
    <option value="requerimientos" <?= $fTipo==='requerimientos'?'selected':'' ?>>Requerimientos</option>
  </select>
  <button class="btn btn--ghost btn--sm">Filtrar</button>
  <a href="servicios.php" class="btn btn--ghost btn--sm">Limpiar</a>
</form>

<div class="table-wrap">
<table class="table">
  <thead>
    <tr>
      <th>Codigo</th><th>Servicio</th><th>Categoria</th><th>Seg.</th>
      <th>Tipo</th><th class="num">Precio</th><th>Estado</th><th></th>
    </tr>
  </thead>
  <tbody>
    <?php if (!$servicios): ?>
      <tr><td colspan="8" class="empty">Sin resultados.</td></tr>
    <?php endif; ?>
    <?php foreach ($servicios as $s): ?>
      <tr class="<?= $s['activo'] ? '' : 'row--off' ?>">
        <td><code><?= e($s['codigo']) ?></code></td>
        <td><?= e($s['nombre']) ?></td>
        <td><?= e($s['categoria']) ?></td>
        <td><span class="badge"><?= e($s['segmento']) ?></span></td>
        <td><span class="tag tag--<?= e($s['tipo_precio']) ?>"><?= e(tipoPrecioLabel($s['tipo_precio'])) ?></span></td>
        <td class="num">
          <?php if ($s['tipo_precio']==='fijo'): ?><?= money($s['precio']) ?>
          <?php elseif ($s['tipo_precio']==='variable'): ?><?= money($s['valor_visita']) ?> <small>visita</small>
          <?php else: ?>—<?php endif; ?>
        </td>
        <td><?= $s['activo'] ? '<span class="dot dot--on"></span>Activo' : '<span class="dot dot--off"></span>Inactivo' ?></td>
        <td class="acciones">
          <?php if ($puedeEditar): ?>
            <a href="servicios.php?accion=editar&id=<?= $s['id'] ?>" class="btn btn--ghost btn--xs">Editar</a>
            <form method="post" class="inline">
              <?= csrfField() ?><input type="hidden" name="op" value="toggle"><input type="hidden" name="id" value="<?= $s['id'] ?>">
              <button class="btn btn--ghost btn--xs"><?= $s['activo']?'Desactivar':'Activar' ?></button>
            </form>
            <?php if (tieneRol('admin') || puede('catalogo_borrar')): ?>
            <form method="post" class="inline" onsubmit="return confirm('¿Archivar este servicio? Sale del catalogo, pero se conserva y se puede restaurar.');">
              <?= csrfField() ?><input type="hidden" name="op" value="eliminar"><input type="hidden" name="id" value="<?= $s['id'] ?>">
              <button class="btn btn--danger btn--xs">Archivar</button>
            </form>
            <?php endif; ?>
          <?php else: ?>
            <span class="muted">—</span>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
