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
        $codigo      = strtoupper(trim($_POST['codigo'] ?? ''));
        $descripcion = trim($_POST['descripcion'] ?? '');
        $tipo        = in_array($_POST['tipo_precio'] ?? '', ['fijo','variable','requerimientos'], true) ? $_POST['tipo_precio'] : 'fijo';
        $activo      = isset($_POST['activo']) ? 1 : 0;

        // Normaliza precios segun el tipo
        $precio = ($tipo === 'fijo' && $_POST['precio'] !== '') ? (float)$_POST['precio'] : null;
        $visita = ($tipo === 'variable' && $_POST['valor_visita'] !== '') ? (float)$_POST['valor_visita'] : null;

        if ($nombre === '' || $codigo === '' || $categoria === 0) {
            flash('Nombre, codigo y categoria son obligatorios.', 'error');
            redirect('servicios.php?accion=' . ($id ? "editar&id=$id" : 'nuevo'));
        }

        try {
            if ($id > 0) {
                db()->prepare(
                    'UPDATE servicios SET categoria_id=?, segmento=?, nombre=?, codigo=?, descripcion=?,
                        tipo_precio=?, precio=?, valor_visita=?, activo=? WHERE id=?'
                )->execute([$categoria,$segmento,$nombre,$codigo,$descripcion,$tipo,$precio,$visita,$activo,$id]);
                registrarLog('editar', 'servicio', $id, "$codigo · $nombre",
                    ['tipo_precio'=>$tipo, 'precio'=>$precio, 'valor_visita'=>$visita, 'activo'=>$activo]);
                flash('Servicio actualizado.');
            } else {
                db()->prepare(
                    'INSERT INTO servicios (categoria_id,segmento,nombre,codigo,descripcion,tipo_precio,precio,valor_visita,activo)
                     VALUES (?,?,?,?,?,?,?,?,?)'
                )->execute([$categoria,$segmento,$nombre,$codigo,$descripcion,$tipo,$precio,$visita,$activo]);
                registrarLog('crear', 'servicio', (int)db()->lastInsertId(), "$codigo · $nombre",
                    ['tipo_precio'=>$tipo, 'precio'=>$precio, 'valor_visita'=>$visita]);
                flash('Servicio creado.');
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

    if ($op === 'eliminar') {
        requireRol('admin'); // solo admin elimina
        $id = (int)($_POST['id'] ?? 0);
        $st = db()->prepare('SELECT * FROM servicios WHERE id=?');
        $st->execute([$id]);
        $s = $st->fetch();
        db()->prepare('DELETE FROM servicios WHERE id = ?')->execute([$id]);
        registrarLog('eliminar', 'servicio', $id,
            $s ? $s['codigo'] . ' · ' . $s['nombre'] : "#$id",
            $s ? ['precio'=>$s['precio'], 'tipo_precio'=>$s['tipo_precio']] : null);
        flash('Servicio eliminado.');
        redirect('servicios.php');
    }
}

$categorias = db()->query('SELECT id, nombre FROM categorias ORDER BY id')->fetchAll();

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
        <label class="field"><span>Codigo *</span>
          <input type="text" name="codigo" value="<?= e($s['codigo']) ?>" required></label>
        <label class="field"><span>Categoria *</span>
          <select name="categoria_id" required>
            <?php foreach ($categorias as $c): ?>
              <option value="<?= $c['id'] ?>" <?= $c['id']==$s['categoria_id']?'selected':'' ?>><?= e($c['nombre']) ?></option>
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
$fTipo = $_GET['tipo'] ?? '';
$q     = trim($_GET['q'] ?? '');

$sql = 'SELECT s.*, c.nombre AS categoria FROM servicios s
        JOIN categorias c ON c.id = s.categoria_id WHERE 1=1';
$params = [];
if ($fCat)              { $sql .= ' AND s.categoria_id = ?'; $params[] = $fCat; }
if (in_array($fTipo, ['fijo','variable','requerimientos'], true)) { $sql .= ' AND s.tipo_precio = ?'; $params[] = $fTipo; }
if ($q !== '')          { $sql .= ' AND (s.nombre LIKE ? OR s.codigo LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
$sql .= ' ORDER BY s.categoria_id, s.nombre';
$stmt = db()->prepare($sql); $stmt->execute($params);
$servicios = $stmt->fetchAll();

$puedeEditar = tieneRol('admin', 'gerencia');
$titulo = 'Servicios';
require __DIR__ . '/includes/layout_header.php';
require __DIR__ . '/includes/subnav_catalogo.php';
?>
<div class="page-head">
  <h1>Servicios <span class="muted">(<?= count($servicios) ?>)</span></h1>
  <?php if ($puedeEditar): ?>
    <a href="servicios.php?accion=nuevo" class="btn btn--primary btn--sm">+ Nuevo servicio</a>
  <?php endif; ?>
</div>

<form method="get" class="filtros">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar nombre o codigo...">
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
            <?php if (tieneRol('admin')): ?>
            <form method="post" class="inline" onsubmit="return confirm('Eliminar este servicio definitivamente?');">
              <?= csrfField() ?><input type="hidden" name="op" value="eliminar"><input type="hidden" name="id" value="<?= $s['id'] ?>">
              <button class="btn btn--danger btn--xs">Eliminar</button>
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
