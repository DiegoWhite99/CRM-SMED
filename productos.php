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
        $categoria   = (int)($_POST['categoria_id'] ?? 0);
        $nombre      = trim($_POST['nombre'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');
        $unidad      = trim($_POST['unidad'] ?? 'unidad') ?: 'unidad';
        $precio      = $_POST['precio_unitario'] !== '' ? (float)$_POST['precio_unitario'] : 0;
        $costo       = $_POST['costo'] !== '' ? (float)$_POST['costo'] : null;
        $stock       = $_POST['stock'] !== '' ? (int)$_POST['stock'] : null;
        $activo      = isset($_POST['activo']) ? 1 : 0;

        if ($nombre === '' || $categoria === 0) {
            flash('Nombre y categoria (pilar) son obligatorios.', 'error');
            redirect('productos.php?accion=' . ($id ? "editar&id=$id" : 'nuevo'));
        }

        try {
            // Codigo estandar SD/SN/SS-###, compartido con los servicios del pilar.
            $actual = null;
            if ($id > 0) {
                $stA = db()->prepare('SELECT codigo FROM productos WHERE id=?');
                $stA->execute([$id]);
                $actual = $stA->fetchColumn() ?: null;
            }
            $codigo = codigoParaGuardar($actual, $categoria);

            if ($id > 0) {
                db()->prepare(
                    // codigo_anterior va PRIMERO: MySQL evalua el SET en orden.
                    'UPDATE productos SET codigo_anterior = IF(? <> COALESCE(codigo, \'\'), codigo, codigo_anterior),
                        categoria_id=?, nombre=?, codigo=?, descripcion=?, unidad=?,
                        precio_unitario=?, costo=?, stock=?, activo=? WHERE id=?'
                )->execute([$codigo,$categoria,$nombre,$codigo,$descripcion,$unidad,$precio,$costo,$stock,$activo,$id]);
                registrarLog('editar', 'producto', $id, trim(($codigo ?: '') . ' · ' . $nombre, ' ·'),
                    ['precio_unitario'=>$precio, 'costo'=>$costo, 'stock'=>$stock, 'activo'=>$activo]);
                flash($actual && $actual !== $codigo ? "Producto actualizado. Nuevo codigo $codigo (antes $actual)." : 'Producto actualizado.');
            } else {
                db()->prepare(
                    'INSERT INTO productos (categoria_id,nombre,codigo,descripcion,unidad,precio_unitario,costo,stock,activo)
                     VALUES (?,?,?,?,?,?,?,?,?)'
                )->execute([$categoria,$nombre,$codigo,$descripcion,$unidad,$precio,$costo,$stock,$activo]);
                registrarLog('crear', 'producto', (int)db()->lastInsertId(), trim(($codigo ?: '') . ' · ' . $nombre, ' ·'),
                    ['precio_unitario'=>$precio, 'costo'=>$costo, 'stock'=>$stock]);
                flash("Producto creado con el codigo $codigo.");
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

    // v2: nada se borra. "Eliminar" archiva (se restaura desde Archivo).
    if ($op === 'eliminar') {
        if (!tieneRol('admin') && !puede('catalogo_borrar')) { http_response_code(403); exit('Sin permiso.'); }
        $n = archivar('producto', [(int)($_POST['id'] ?? 0)]);
        flash($n ? 'Producto archivado. Puedes restaurarlo desde Archivo.' : 'No se encontro el producto.');
        redirect('productos.php');
    }
}

$categorias = categoriasCatalogo();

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
        <label class="field"><span>Codigo (automatico)</span>
          <input type="text" value="<?= e($p['codigo'] ?: 'Se asigna al guardar') ?>" readonly class="input--ro"
                 title="S + pilar (D Dev · N Networks · S Support) + consecutivo"></label>
        <label class="field"><span>Categoria / pilar *</span>
          <select name="categoria_id" required>
            <option value="">— Elige —</option>
            <?php foreach ($categorias as $c): ?>
              <option value="<?= $c['id'] ?>" <?= $c['id']==$p['categoria_id']?'selected':'' ?>>S<?= e($c['pilar']) ?> · <?= e($c['nombre']) ?></option>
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
      <?php if (!empty($p['codigo_anterior'])): ?>
        <p class="hint">Codigo anterior: <code><?= e($p['codigo_anterior']) ?></code></p>
      <?php endif; ?>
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
$fPilar = isset(PILARES[$_GET['pilar'] ?? '']) ? $_GET['pilar'] : '';
$sql = 'SELECT p.*, c.nombre AS categoria, c.pilar FROM productos p
        LEFT JOIN categorias c ON c.id = p.categoria_id WHERE p.archivado_en IS NULL';
$params = [];
if ($fPilar)   { $sql .= ' AND c.pilar = ?'; $params[] = $fPilar; }
if ($q !== '') { $sql .= ' AND (p.nombre LIKE ? OR p.codigo LIKE ? OR p.codigo_anterior LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
$sql .= ' ORDER BY p.codigo';
$stmt = db()->prepare($sql); $stmt->execute($params);
$productos = $stmt->fetchAll();

/* Exportar lo que se esta viendo: Excel, CSV o PDF (mismo formato que la importacion). */
$fmtExport = $_GET['export'] ?? '';
if (in_array($fmtExport, ['csv', 'xlsx', 'pdf'], true)) {
    require __DIR__ . '/includes/export.php';
    $filas = array_map(fn($p) => [
        (string)$p['codigo'], $p['nombre'], $p['pilar'] ? 'S' . $p['pilar'] . ' · ' . PILARES[$p['pilar']] : '',
        (string)$p['categoria'], $p['unidad'], (int)$p['precio_unitario'],
        $p['costo'] === null ? '' : (int)$p['costo'], $p['stock'] === null ? '' : (int)$p['stock'],
        (string)$p['descripcion'], $p['activo'] ? 'Si' : 'No',
    ], $productos);
    registrarLog('exportar', 'producto', null, 'Catalogo de productos (' . strtoupper($fmtExport) . ', ' . count($filas) . ' filas)');
    if ($fmtExport === 'pdf') {
        $pdfFilas = array_map(fn($f) => [$f[0], $f[1], $f[3], $f[4], money($f[5]),
            $f[6] === '' ? '—' : money($f[6]), $f[7] === '' ? '—' : (string)$f[7], $f[9]], $filas);
        exportarPdfTabla('catalogo_productos', 'Catálogo de productos',
            ['Codigo', 'Producto', 'Categoria', 'Unidad', 'Precio', 'Costo', 'Stock', 'Activo'], $pdfFilas,
            'SD = Smed Dev · SN = Smed Networks · SS = Smed Support');
    }
    despacharExport('catalogo_productos', COLUMNAS_PRODUCTOS, $filas);
}
$qsExport = fn($fmt) => 'productos.php?' . http_build_query(array_merge($_GET, ['export' => $fmt]));

$puedeEditar = tieneRol('admin', 'gerencia');
$titulo = 'Productos';
require __DIR__ . '/includes/layout_header.php';
require __DIR__ . '/includes/subnav_catalogo.php';
?>
<div class="page-head">
  <h1>Productos <span class="muted">(<?= count($productos) ?>)</span></h1>
  <div class="acciones">
    <a href="<?= e($qsExport('xlsx')) ?>" class="btn btn--ghost btn--sm">Excel</a>
    <a href="<?= e($qsExport('pdf')) ?>" class="btn btn--ghost btn--sm">PDF</a>
    <a href="<?= e($qsExport('csv')) ?>" class="btn btn--ghost btn--sm">CSV</a>
    <?php if ($puedeEditar): ?>
      <a href="catalogo_importar.php?tipo=productos" class="btn btn--ghost btn--sm">Importar</a>
      <a href="productos.php?accion=nuevo" class="btn btn--primary btn--sm">+ Nuevo producto</a>
    <?php endif; ?>
  </div>
</div>

<form method="get" class="filtros">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar nombre o codigo...">
  <select name="pilar">
    <option value="">Todos los pilares</option>
    <?php foreach (PILARES as $k => $t): ?>
      <option value="<?= $k ?>" <?= $fPilar === $k ? 'selected' : '' ?>>S<?= $k ?> · <?= e($t) ?></option>
    <?php endforeach; ?>
  </select>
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
            <?php if (tieneRol('admin') || puede('catalogo_borrar')): ?>
            <form method="post" class="inline" onsubmit="return confirm('¿Archivar este producto? Sale del catalogo, pero se conserva y se puede restaurar.');">
              <?= csrfField() ?><input type="hidden" name="op" value="eliminar"><input type="hidden" name="id" value="<?= $p['id'] ?>">
              <button class="btn btn--danger btn--xs">Archivar</button>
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
