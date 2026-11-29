<?php
/**
 * IMPORTAR servicios / productos desde Excel (.xlsx) o CSV  ·  CRM SMED (v2.0.0)
 *
 * Paso 1: subir el archivo -> se valida fila por fila y se muestra una vista previa.
 * Paso 2: confirmar -> se crean los nuevos y se actualizan los que traen un
 *         codigo existente. Los nuevos reciben su codigo SD/SN/SS-### automatico.
 * El formato es el mismo de la exportacion (Excel/CSV del catalogo).
 */
require __DIR__ . '/includes/bootstrap.php';
requierePermiso('catalogo');
if (!tieneRol('admin', 'gerencia') && !puede('catalogo_editar')) {
    http_response_code(403);
    exit('Sin permiso para importar al catalogo.');
}

$tipo = ($_GET['tipo'] ?? $_POST['tipo'] ?? '') === 'productos' ? 'productos' : 'servicios';
$esServ = $tipo === 'servicios';
$columnas = $esServ ? COLUMNAS_SERVICIOS : COLUMNAS_PRODUCTOS;
$categorias = categoriasCatalogo();
$volver = $esServ ? 'servicios.php' : 'productos.php';

/* ---- Plantilla vacia (con una fila de ejemplo) ---- */
if (in_array($_GET['plantilla'] ?? '', ['xlsx', 'csv'], true)) {
    require __DIR__ . '/includes/export.php';
    $ejemplo = $esServ
        ? [['', 'Instalacion de punto de red', 'SN', 'Smed Networks', 'BOTH', 'fijo', 90000, '', 'Punto de red certificado Cat6', 'Si']]
        : [['', 'Conector RJ45 Cat6', 'SN', 'Smed Networks', 'unidad', 1500, 800, 200, 'Bolsa x100', 'Si']];
    $_GET['export'] = $_GET['plantilla'];
    despacharExport('plantilla_' . $tipo, $columnas, $ejemplo);
}

/** Valida y normaliza una fila. Devuelve [datos, errores]. */
function validarFila(array $f, bool $esServ, array $categorias): array
{
    $g = fn($k) => $f[$k] ?? '';
    $err = [];
    $nombre = $g('nombre');
    if ($nombre === '') $err[] = 'Falta el nombre';

    // Categoria: columna "categoria" o, si no, "pilar".
    $cat = resolverCategoria($g('categoria'), $categorias) ?: resolverCategoria(explode(' ', $g('pilar'))[0], $categorias);
    if (!$cat) $err[] = 'Categoria/pilar no reconocido';

    $codigo = strtoupper(trim($g('codigo')));
    $d = ['codigo' => $codigo, 'nombre' => $nombre, 'categoria_id' => $cat,
          'descripcion' => $g('descripcion'), 'activo' => boolImport($g('activo')) ? 1 : 0];

    if ($esServ) {
        $seg = strtoupper($g('segmento')) ?: 'BOTH';
        if (in_array($seg, ['AMBOS', 'B2B Y B2C'], true)) $seg = 'BOTH';
        if (!in_array($seg, ['B2B', 'B2C', 'BOTH'], true)) { $err[] = "Segmento '$seg' invalido (B2B, B2C o BOTH)"; $seg = 'BOTH'; }
        $tp = mb_strtolower($g('tipo de precio')) ?: 'fijo';
        $tp = match (true) {
            str_starts_with($tp, 'fij') => 'fijo',
            str_starts_with($tp, 'var') => 'variable',
            str_starts_with($tp, 'req'), str_starts_with($tp, 'seg') => 'requerimientos',
            default => $tp,
        };
        if (!in_array($tp, ['fijo', 'variable', 'requerimientos'], true)) { $err[] = 'Tipo de precio invalido'; $tp = 'fijo'; }
        $precio = numeroImport($g('precio'));
        $visita = numeroImport($g('valor visita'));
        if ($tp === 'fijo' && $precio === null) $err[] = 'Precio fijo sin valor';
        $d += ['segmento' => $seg, 'tipo_precio' => $tp,
               'precio' => $tp === 'fijo' ? $precio : null, 'valor_visita' => $tp === 'variable' ? $visita : null];
    } else {
        $precio = numeroImport($g('precio unitario'));
        if ($precio === null) $err[] = 'Falta el precio unitario';
        $stock = numeroImport($g('stock'));
        $d += ['unidad' => $g('unidad') ?: 'unidad', 'precio_unitario' => $precio ?? 0,
               'costo' => numeroImport($g('costo')), 'stock' => $stock === null ? null : (int)$stock];
    }
    return [$d, $err];
}

$preview = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    $op = $_POST['op'] ?? '';

    /* ---- Paso 1: leer y validar ---- */
    if ($op === 'subir') {
        $f = $_FILES['archivo'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
            flash('No llego ningun archivo.', 'error');
            redirect("catalogo_importar.php?tipo=$tipo");
        }
        if ($f['size'] > 5 * 1024 * 1024) {
            flash('El archivo pesa mas de 5 MB.', 'error');
            redirect("catalogo_importar.php?tipo=$tipo");
        }
        try {
            [, $filas] = leerArchivoTabla($f['tmp_name'], $f['name']);
        } catch (Throwable $e) {
            flash('No se pudo leer el archivo: ' . $e->getMessage(), 'error');
            redirect("catalogo_importar.php?tipo=$tipo");
        }

        $tabla = $esServ ? 'servicios' : 'productos';
        $existentes = db()->query("SELECT codigo, id, nombre, archivado_en FROM $tabla WHERE codigo IS NOT NULL")
                          ->fetchAll(PDO::FETCH_UNIQUE);
        $preview = [];
        foreach ($filas as $i => $fila) {
            [$d, $err] = validarFila($fila, $esServ, $categorias);
            $accion = 'crear';
            if ($d['codigo'] !== '') {
                if (isset($existentes[$d['codigo']])) {
                    $accion = 'actualizar';
                    $d['id'] = (int)$existentes[$d['codigo']]['id'];
                    if ($existentes[$d['codigo']]['archivado_en']) $err[] = 'Ese codigo esta archivado: restauralo primero';
                } else {
                    $d['codigo'] = '';   // codigo desconocido: se crea con codigo nuevo
                    $d['aviso'] = 'Codigo no existe: se crea con uno nuevo';
                }
            }
            $preview[] = ['n' => $i + 2, 'datos' => $d, 'errores' => $err, 'accion' => $accion];
        }
        $_SESSION['import_catalogo'] = ['tipo' => $tipo, 'filas' => $preview, 'archivo' => $f['name']];
    }

    /* ---- Paso 2: confirmar ---- */
    if ($op === 'confirmar') {
        $imp = $_SESSION['import_catalogo'] ?? null;
        if (!$imp || $imp['tipo'] !== $tipo) {
            flash('La vista previa expiro. Sube el archivo otra vez.', 'error');
            redirect("catalogo_importar.php?tipo=$tipo");
        }
        $pdo = db();
        $creados = 0; $actualizados = 0; $omitidos = 0;
        $pdo->beginTransaction();
        try {
            foreach ($imp['filas'] as $fila) {
                if ($fila['errores']) { $omitidos++; continue; }
                $d = $fila['datos'];
                if ($esServ) {
                    $vals = [$d['categoria_id'], $d['segmento'], $d['nombre'], $d['descripcion'], $d['tipo_precio'],
                             $d['precio'], $d['valor_visita'], $d['activo']];
                    if ($fila['accion'] === 'actualizar') {
                        $codigo = codigoParaGuardar($d['codigo'], $d['categoria_id']);
                        $pdo->prepare('UPDATE servicios SET codigo_anterior = IF(? <> codigo, codigo, codigo_anterior),
                                         categoria_id=?, segmento=?, nombre=?, descripcion=?, tipo_precio=?, precio=?,
                                         valor_visita=?, activo=?, codigo=? WHERE id=?')
                            ->execute([$codigo, ...$vals, $codigo, $d['id']]);
                        $actualizados++;
                    } else {
                        $codigo = siguienteCodigo($d['categoria_id']);
                        $pdo->prepare('INSERT INTO servicios (categoria_id, segmento, nombre, descripcion, tipo_precio, precio,
                                         valor_visita, activo, codigo) VALUES (?,?,?,?,?,?,?,?,?)')
                            ->execute([...$vals, $codigo]);
                        $creados++;
                    }
                } else {
                    $vals = [$d['categoria_id'], $d['nombre'], $d['descripcion'], $d['unidad'], $d['precio_unitario'],
                             $d['costo'], $d['stock'], $d['activo']];
                    if ($fila['accion'] === 'actualizar') {
                        $codigo = codigoParaGuardar($d['codigo'], $d['categoria_id']);
                        $pdo->prepare("UPDATE productos SET codigo_anterior = IF(? <> COALESCE(codigo,''), codigo, codigo_anterior),
                                         categoria_id=?, nombre=?, descripcion=?, unidad=?, precio_unitario=?, costo=?,
                                         stock=?, activo=?, codigo=? WHERE id=?")
                            ->execute([$codigo, ...$vals, $codigo, $d['id']]);
                        $actualizados++;
                    } else {
                        $codigo = siguienteCodigo($d['categoria_id']);
                        $pdo->prepare('INSERT INTO productos (categoria_id, nombre, descripcion, unidad, precio_unitario, costo,
                                         stock, activo, codigo) VALUES (?,?,?,?,?,?,?,?,?)')
                            ->execute([...$vals, $codigo]);
                        $creados++;
                    }
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('No se importo nada (error en la base de datos): ' . $e->getMessage(), 'error');
            redirect("catalogo_importar.php?tipo=$tipo");
        }
        unset($_SESSION['import_catalogo']);
        registrarLog('importar', $esServ ? 'servicio' : 'producto', null,
            "{$imp['archivo']}: $creados nuevo(s), $actualizados actualizado(s), $omitidos con error omitido(s)");
        flash("Importacion lista: $creados nuevo(s), $actualizados actualizado(s)" . ($omitidos ? ", $omitidos fila(s) con error omitida(s)" : '') . '.');
        redirect($volver);
    }
}

$catNombre = array_column($categorias, 'nombre', 'id');
$titulo = 'Importar ' . $tipo;
require __DIR__ . '/includes/layout_header.php';
require __DIR__ . '/includes/subnav_catalogo.php';
?>
<div class="page-head">
  <h1>Importar <?= e($tipo) ?></h1>
  <a href="<?= e($volver) ?>" class="btn btn--ghost btn--sm">&larr; Volver</a>
</div>

<?php if ($preview === null): ?>
  <section class="panel form form--wide">
    <p>Sube un <strong>Excel (.xlsx)</strong> o <strong>CSV</strong> con estas columnas (la primera fila son los encabezados):</p>
    <p><code><?= e(implode(' · ', $columnas)) ?></code></p>
    <ul class="muted">
      <li><strong>Codigo vacío</strong> → se crea un ítem nuevo con su código automático (SD/SN/SS-###).</li>
      <li><strong>Codigo existente</strong> → se actualiza ese ítem.</li>
      <li><strong>Categoria</strong>: el nombre (ej. <em>Smed Guard</em>) o solo el pilar (<em>SD</em>, <em>SN</em>, <em>SS</em>).</li>
      <?php if ($esServ): ?>
        <li><strong>Tipo de precio</strong>: fijo, variable o requerimientos. <strong>Segmento</strong>: B2B, B2C o BOTH.</li>
      <?php endif; ?>
      <li>Antes de guardar verás una <strong>vista previa</strong> con los errores de cada fila.</li>
    </ul>
    <p>
      Plantilla: <a href="catalogo_importar.php?tipo=<?= e($tipo) ?>&plantilla=xlsx">Excel</a> ·
      <a href="catalogo_importar.php?tipo=<?= e($tipo) ?>&plantilla=csv">CSV</a> —
      o exporta el catálogo actual, edítalo y vuelve a subirlo.
    </p>
    <form method="post" enctype="multipart/form-data" class="form">
      <?= csrfField() ?>
      <input type="hidden" name="op" value="subir">
      <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
      <label class="field"><span>Archivo (.xlsx o .csv, máx. 5 MB)</span>
        <input type="file" name="archivo" accept=".xlsx,.csv" required></label>
      <button class="btn btn--primary">Ver vista previa</button>
    </form>
  </section>
<?php else:
  $ok = array_filter($preview, fn($f) => !$f['errores']);
  $nCrear = count(array_filter($ok, fn($f) => $f['accion'] === 'crear'));
  $nAct = count($ok) - $nCrear;
  $nErr = count($preview) - count($ok); ?>
  <p>
    <strong><?= count($preview) ?></strong> fila(s) leídas:
    <span class="tag tag--fijo"><?= $nCrear ?> nuevas</span>
    <span class="tag tag--requerimientos"><?= $nAct ?> a actualizar</span>
    <?php if ($nErr): ?><span class="tag tag--rechazada"><?= $nErr ?> con error (se omiten)</span><?php endif; ?>
  </p>
  <div class="table-wrap">
  <table class="table">
    <thead><tr><th>Fila</th><th>Acción</th><th>Codigo</th><th>Nombre</th><th>Categoria</th>
      <?php if ($esServ): ?><th>Tipo</th><th class="num">Precio</th><?php else: ?><th>Unidad</th><th class="num">Precio</th><?php endif; ?>
      <th>Observaciones</th></tr></thead>
    <tbody>
      <?php foreach ($preview as $f): $d = $f['datos']; ?>
        <tr class="<?= $f['errores'] ? 'row--off' : '' ?>">
          <td><?= (int)$f['n'] ?></td>
          <td><?= $f['errores'] ? '<span class="tag tag--rechazada">Error</span>'
                : ($f['accion'] === 'crear' ? '<span class="tag tag--fijo">Nuevo</span>' : '<span class="tag tag--requerimientos">Actualizar</span>') ?></td>
          <td><code><?= e($d['codigo'] ?: 'automático') ?></code></td>
          <td><?= e($d['nombre']) ?></td>
          <td><?= e($catNombre[$d['categoria_id']] ?? '—') ?></td>
          <?php if ($esServ): ?>
            <td><?= e(tipoPrecioLabel($d['tipo_precio'])) ?></td>
            <td class="num"><?= money($d['tipo_precio'] === 'variable' ? $d['valor_visita'] : $d['precio']) ?></td>
          <?php else: ?>
            <td><?= e($d['unidad']) ?></td>
            <td class="num"><?= money($d['precio_unitario']) ?></td>
          <?php endif; ?>
          <td><?= e(implode(' · ', $f['errores'])) ?><?= !empty($d['aviso']) ? '<small class="muted">' . e($d['aviso']) . '</small>' : '' ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <div class="acciones" style="margin-top:1rem">
    <a href="catalogo_importar.php?tipo=<?= e($tipo) ?>" class="btn btn--ghost">Subir otro archivo</a>
    <?php if ($ok): ?>
      <form method="post" class="inline">
        <?= csrfField() ?>
        <input type="hidden" name="op" value="confirmar">
        <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
        <button class="btn btn--primary">Importar <?= count($ok) ?> fila(s)</button>
      </form>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
