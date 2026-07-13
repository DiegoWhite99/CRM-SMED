<?php
require __DIR__ . '/includes/bootstrap.php';
requierePermiso('catalogo');

$accion = $_GET['accion'] ?? 'lista';

/* ----------------------------------------------------------------- *
 *  ACCIONES POST
 * ----------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    requireRol('admin', 'gerencia');
    $op = $_POST['op'] ?? '';

    if ($op === 'guardar') {
        $id          = (int)($_POST['id'] ?? 0);
        $categoria   = (int)($_POST['categoria_id'] ?? 0) ?: null;
        $nombre      = trim($_POST['nombre'] ?? '');
        $codigo      = trim($_POST['codigo'] ?? '') ?: null;
        $descripcion = trim($_POST['descripcion'] ?? '');
        $unidad      = trim($_POST['unidad'] ?? 'unidad') ?: 'unidad';
        $precio      = $_POST['precio_unitario'] !== '' ? (float)$_POST['precio_unitario'] : 0;
        $costo       = $_POST['costo'] !== '' ? (float)$_POST['costo'] : null;
        $stock       = $_POST['stock'] !== '' ? (int)$_POST['stock'] : null;
        $activo      = isset($_POST['activo']) ? 1 : 0;

        if ($nombre === '') {
            flash('El nombre es obligatorio.', 'error');
            redirect('productos.php?accion=' . ($id ? "editar&id=$id" : 'nuevo'));
        }

        try {
            if ($id > 0) {
                db()->prepare(
                    'UPDATE productos SET categoria_id=?, nombre=?, codigo=?, descripcion=?, unidad=?,
                        precio_unitario=?, costo=?, stock=?, activo=? WHERE id=?'
                )->execute([$categoria,$nombre,$codigo,$descripcion,$unidad,$precio,$costo,$stock,$activo,$id]);
                registrarLog('editar', 'producto', $id, trim(($codigo ?: '') . ' · ' . $nombre, ' ·'),
                    ['precio_unitario'=>$precio, 'costo'=>$costo, 'stock'=>$stock, 'activo'=>$activo]);
                flash('Producto actualizado.');
            } else {
                db()->prepare(
                    'INSERT INTO productos (categoria_id,nombre,codigo,descripcion,unidad,precio_unitario,costo,stock,activo)
                     VALUES (?,?,?,?,?,?,?,?,?)'
                )->execute([$categoria,$nombre,$codigo,$descripcion,$unidad,$precio,$costo,$stock,$activo]);
                registrarLog('crear', 'producto', (int)db()->lastInsertId(), trim(($codigo ?: '') . ' · ' . $nombre, ' ·'),
                    ['precio_unitario'=>$precio, 'costo'=>$costo, 'stock'=>$stock]);
                flash('Producto creado.');
            }
        } catch (PDOException $e) {
            flash($e->getCode() === '23000' ? 'Ese codigo ya existe.' : 'Error al guardar.', 'error');
            redirect('productos.php?accion=' . ($id ? "editar&id=$id" : 'nuevo'));
        }
        redirect('productos.php');
    }

    if ($op === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        db()->prepare('UPDATE productos SET activo = 1 - activo WHERE id = ?')->execute([$id]);
        $st = db()->prepare('SELECT nombre, activo FROM productos WHERE id=?');
        $st->execute([$id]);
        $p = $st->fetch();
        registrarLog('estado', 'producto', $id,
            ($p['nombre'] ?? "#$id") . ' → ' . (($p['activo'] ?? 0) ? 'activo' : 'inactivo'));
        flash('Estado actualizado.');
        redirect('productos.php');
    }

    if ($op === 'eliminar') {
        requireRol('admin');
        $id = (int)($_POST['id'] ?? 0);
        $st = db()->prepare('SELECT * FROM productos WHERE id=?');
        $st->execute([$id]);
        $p = $st->fetch();
        db()->prepare('DELETE FROM productos WHERE id = ?')->execute([$id]);
        registrarLog('eliminar', 'producto', $id, $p['nombre'] ?? "#$id",
            $p ? ['precio_unitario'=>$p['precio_unitario'], 'costo'=>$p['costo']] : null);
        flash('Producto eliminado.');
        redirect('productos.php');
    }
}

$categorias = db()->query('SELECT id, nombre FROM categorias ORDER BY id')->fetchAll();

/* ----------------------------------------------------------------- *
 *  FORMULARIO
 * ----------------------------------------------------------------- */
if ($accion === 'nuevo' || $accion === 'editar') {
    requireRol('admin', 'gerencia');
    $p = ['id'=>0,'categoria_id'=>'','nombre'=>'','codigo'=>'','descripcion'=>'',
          'unidad'=>'unidad','precio_unitario'=>'','costo'=>'','stock'=>'','activo'=>1];
    if ($accion === 'editar') {
        $stmt = db()->prepare('SELECT * FROM productos WHERE id = ?');
        $stmt->execute([(int)($_GET['id'] ?? 0)]);
        $row = $stmt->fetch();
        if (!$row) { flash('Producto no encontrado.', 'error'); redirect('productos.php'); }
        $p = $row;
    }
    $titulo = $accion === 'nuevo' ? 'Nuevo producto' : 'Editar producto';
    require __DIR__ . '/includes/layout_header.php';
    ?>
    <div class="page-head">
      <h1><?= e($titulo) ?></h1>
      <a href="productos.php" class="btn btn--ghost btn--sm">&larr; Volver</a>
    </div>
    <form method="post" class="form form--wide panel">
      <?= csrfField() ?>
      <input type="hidden" name="op" value="guardar">
      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
      <div class="grid-2">
        <label class="field"><span>Nombre *</span>
          <input type="text" name="nombre" value="<?= e($p['nombre']) ?>" required></label>
        <label class="field"><span>Codigo</span>
          <input type="text" name="codigo" value="<?= e($p['codigo']) ?>"></label>
        <label class="field"><span>Categoria</span>
          <select name="categoria_id">
            <option value="">— Sin categoria —</option>
            <?php foreach ($categorias as $c): ?>
              <option value="<?= $c['id'] ?>" <?= $c['id']==$p['categoria_id']?'selected':'' ?>><?= e($c['nombre']) ?></option>
            <?php endforeach; ?>
          </select></label>
        <label class="field"><span>Unidad</span>
          <input type="text" name="unidad" value="<?= e($p['unidad']) ?>" placeholder="unidad, metro, hora..."></label>
        <label class="field"><span>Precio unitario (COP)</span>
          <input type="number" name="precio_unitario" min="0" step="100" value="<?= e($p['precio_unitario']) ?>"></label>
        <label class="field"><span>Costo (COP, opcional)</span>
          <input type="number" name="costo" min="0" step="100" value="<?= e($p['costo']) ?>"></label>
        <label class="field"><span>Stock (opcional)</span>
          <input type="number" name="stock" step="1" value="<?= e($p['stock']) ?>"></label>
      </div>
      <label class="field"><span>Descripcion</span>
        <textarea name="descripcion" rows="2"><?= e($p['descripcion']) ?></textarea></label>
      <label class="check"><input type="checkbox" name="activo" <?= $p['activo']?'checked':'' ?>> Activo</label>
      <button type="submit" class="btn btn--primary">Guardar producto</button>
    </form>
    <?php
    require __DIR__ . '/includes/layout_footer.php';
    exit;
}

/* ----------------------------------------------------------------- *
 *  LISTA
 * ----------------------------------------------------------------- */
$q = trim($_GET['q'] ?? '');
$sql = 'SELECT p.*, c.nombre AS categoria FROM productos p
        LEFT JOIN categorias c ON c.id = p.categoria_id WHERE 1=1';
$params = [];
if ($q !== '') { $sql .= ' AND (p.nombre LIKE ? OR p.codigo LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
$sql .= ' ORDER BY p.nombre';
$stmt = db()->prepare($sql); $stmt->execute($params);
$productos = $stmt->fetchAll();

$puedeEditar = tieneRol('admin', 'gerencia');
$titulo = 'Productos';
require __DIR__ . '/includes/layout_header.php';
require __DIR__ . '/includes/subnav_catalogo.php';
?>
<div class="page-head">
  <h1>Productos <span class="muted">(<?= count($productos) ?>)</span></h1>
  <?php if ($puedeEditar): ?>
    <a href="productos.php?accion=nuevo" class="btn btn--primary btn--sm">+ Nuevo producto</a>
  <?php endif; ?>
</div>

<form method="get" class="filtros">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar nombre o codigo...">
  <button class="btn btn--ghost btn--sm">Filtrar</button>
  <a href="productos.php" class="btn btn--ghost btn--sm">Limpiar</a>
</form>

<div class="table-wrap">
<table class="table">
  <thead>
    <tr><th>Codigo</th><th>Producto</th><th>Categoria</th><th>Unidad</th>
        <th class="num">Precio</th><th class="num">Stock</th><th>Estado</th><th></th></tr>
  </thead>
  <tbody>
    <?php if (!$productos): ?>
      <tr><td colspan="8" class="empty">Sin productos.</td></tr>
    <?php endif; ?>
    <?php foreach ($productos as $p): ?>
      <tr class="<?= $p['activo'] ? '' : 'row--off' ?>">
        <td><code><?= e($p['codigo'] ?: '—') ?></code></td>
        <td><?= e($p['nombre']) ?></td>
        <td><?= e($p['categoria'] ?: '—') ?></td>
        <td><?= e($p['unidad']) ?></td>
        <td class="num"><?= money($p['precio_unitario']) ?></td>
        <td class="num"><?= $p['stock'] === null ? '—' : (int)$p['stock'] ?></td>
        <td><?= $p['activo'] ? '<span class="dot dot--on"></span>Activo' : '<span class="dot dot--off"></span>Inactivo' ?></td>
        <td class="acciones">
          <?php if ($puedeEditar): ?>
            <a href="productos.php?accion=editar&id=<?= $p['id'] ?>" class="btn btn--ghost btn--xs">Editar</a>
            <form method="post" class="inline">
              <?= csrfField() ?><input type="hidden" name="op" value="toggle"><input type="hidden" name="id" value="<?= $p['id'] ?>">
              <button class="btn btn--ghost btn--xs"><?= $p['activo']?'Desactivar':'Activar' ?></button>
            </form>
            <?php if (tieneRol('admin')): ?>
            <form method="post" class="inline" onsubmit="return confirm('Eliminar este producto?');">
              <?= csrfField() ?><input type="hidden" name="op" value="eliminar"><input type="hidden" name="id" value="<?= $p['id'] ?>">
              <button class="btn btn--danger btn--xs">Eliminar</button>
            </form>
            <?php endif; ?>
          <?php else: ?><span class="muted">—</span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
