<?php
require __DIR__ . '/includes/bootstrap.php';
requierePermiso('cotizaciones');

/* ----------------------------------------------------------------- *
 *  GUARDAR (POST)  ·  el servidor SIEMPRE recalcula precios/totales
 * ----------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    requireRol('admin', 'gerencia');

    $id        = (int)($_POST['id'] ?? 0);
    $tipo      = in_array($_POST['tipo'] ?? '', ['cotizacion','orden'], true) ? $_POST['tipo'] : 'cotizacion';
    $asuntoId    = (int)($_POST['asunto_id'] ?? 0) ?: null;
    $asuntoNuevo = trim($_POST['asunto_nuevo'] ?? '');

    // Si escribio un asunto que no estaba en la lista, se crea y queda disponible
    // para las proximas cotizaciones. Si ya existia con ese nombre, se reutiliza.
    if ($asuntoNuevo !== '') {
        $stA = db()->prepare('SELECT id, archivado_en FROM asuntos WHERE nombre = ?');
        $stA->execute([$asuntoNuevo]);
        if ($existente = $stA->fetch()) {
            $asuntoId = (int)$existente['id'];
            if ($existente['archivado_en']) restaurar('asunto', $asuntoId);   // vuelve a la lista
        } else {
            db()->prepare('INSERT INTO asuntos (nombre, activo, orden) VALUES (?, 1, 99)')
                ->execute([$asuntoNuevo]);
            $asuntoId = (int)db()->lastInsertId();
            registrarLog('crear', 'asunto', $asuntoId, $asuntoNuevo . ' (creado desde una cotizacion)');
        }
    }

    // El texto del documento es el nombre del asunto.
    $asunto = '';
    if ($asuntoId) {
        $stN = db()->prepare('SELECT nombre FROM asuntos WHERE id=?');
        $stN->execute([$asuntoId]);
        $asunto = (string)($stN->fetchColumn() ?: '');
        if ($asunto === '') $asuntoId = null;   // se borro entretanto
    }
    $cliente   = trim($_POST['cliente_nombre'] ?? '');
    $nit       = trim($_POST['cliente_nit'] ?? '');
    $contacto  = trim($_POST['cliente_contacto'] ?? '');
    $telefono  = trim($_POST['cliente_telefono'] ?? '');
    $email     = trim($_POST['cliente_email'] ?? '');
    $direccion = trim($_POST['cliente_direccion'] ?? '');
    $ciudad    = trim($_POST['cliente_ciudad'] ?? '');
    $segmento  = in_array($_POST['segmento'] ?? '', ['B2B','B2C'], true) ? $_POST['segmento'] : 'B2C';
    $formaPago = trim($_POST['forma_pago'] ?? '');
    $anticipo  = trim($_POST['anticipo'] ?? '');
    $notas     = trim($_POST['notas'] ?? '');
    $descTipo  = in_array($_POST['descuento_tipo'] ?? '', ['monto','porcentaje'], true) ? $_POST['descuento_tipo'] : 'monto';
    $descuento = $descTipo === 'porcentaje'
        ? min(100, max(0, (float)str_replace(',', '.', $_POST['descuento'] ?? 0)))
        : max(0, pesosInt($_POST['descuento'] ?? 0));
    $estado    = in_array($_POST['estado'] ?? '', ['borrador','enviada','aprobada','rechazada'], true) ? $_POST['estado'] : 'borrador';
    $items     = $_POST['items'] ?? [];

    if ($cliente === '') {
        flash('El nombre del cliente es obligatorio.', 'error');
        redirect('cotizacion_form.php' . ($id ? "?id=$id" : ''));
    }

    $esNuevo   = $id === 0;
    $tipoDoc   = $tipo; // 'cotizacion' u 'orden' — $tipo se reutiliza dentro del bucle de items

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $cols = 'tipo=?, asunto=?, asunto_id=?, cliente_nombre=?, cliente_nit=?, cliente_contacto=?, cliente_telefono=?,
                 cliente_email=?, cliente_direccion=?, cliente_ciudad=?, segmento=?, forma_pago=?,
                 anticipo=?, notas=?, descuento=?, descuento_tipo=?, estado=?';
        $vals = [$tipo,$asunto,$asuntoId,$cliente,$nit,$contacto,$telefono,$email,$direccion,$ciudad,$segmento,
                 $formaPago,$anticipo,$notas,$descuento,$descTipo,$estado];

        if ($id > 0) {
            $pdo->prepare("UPDATE cotizaciones SET $cols WHERE id=?")->execute([...$vals, $id]);
            $pdo->prepare('DELETE FROM cotizacion_items WHERE cotizacion_id=?')->execute([$id]);
        } else {
            $pdo->prepare("INSERT INTO cotizaciones SET $cols, usuario_id=?")->execute([...$vals, usuarioActual()['id']]);
            $id = (int)$pdo->lastInsertId();
            $prefijo = $tipo === 'orden' ? 'OP-' : 'COT-';
            $pdo->prepare('UPDATE cotizaciones SET numero=? WHERE id=?')
                ->execute([$prefijo . date('Y') . '-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT), $id]);
        }

        $insItem = $pdo->prepare('INSERT INTO cotizacion_items
            (cotizacion_id,tipo_origen,servicio_id,producto_id,referencia,descripcion,unidad,cantidad,base_es_costo,costo_base,margen_pct,precio_unit,subtotal,orden)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');

        $subtotal = 0; $utilidad = 0; $orden = 0; $subServicios = 0; $subProductos = 0;
        foreach ($items as $it) {
            $desc = trim($it['descripcion'] ?? '');
            if ($desc === '') continue;
            $tipo     = in_array($it['tipo_origen'] ?? '', ['servicio','producto','libre'], true) ? $it['tipo_origen'] : 'libre';
            $servId   = !empty($it['servicio_id']) ? (int)$it['servicio_id'] : null;
            $prodId   = !empty($it['producto_id']) ? (int)$it['producto_id'] : null;
            $ref      = trim($it['referencia'] ?? '');
            $unidad   = trim($it['unidad'] ?? 'UN') ?: 'UN';
            $cant     = max(0, (float)($it['cantidad'] ?? 1));
            $esCosto  = (int)($it['base_es_costo'] ?? 1) === 1;
            $base     = max(0, pesosInt($it['costo_base'] ?? 0));
            $margen   = (float)($it['margen_pct'] ?? MARGEN_SUGERIDO);

            $precioU  = precioVenta($base, $margen, $esCosto);
            $margenReal = $esCosto ? normalizarMargen($margen) : 0;
            $lineaSub = round($precioU * $cant);
            $subtotal += $lineaSub;
            if ($esCosto) $utilidad += round(($precioU - $base) * $cant);
            if ($tipo === 'producto') $subProductos += $lineaSub; else $subServicios += $lineaSub;

            $insItem->execute([$id,$tipo,$servId,$prodId,$ref,$desc,$unidad,$cant,$esCosto?1:0,$base,$margenReal,$precioU,$lineaSub,$orden++]);
        }

        // Descuento (monto efectivo) y recargo de empresas
        $descMonto = $descTipo === 'porcentaje' ? round($subtotal * $descuento / 100) : $descuento;
        $recargo = 0;
        if ($segmento === 'B2B' && ($subtotal - $descMonto) > 100000) {
            $recargo = round(0.03 * $subServicios + 0.06 * $subProductos);
            $utilidad += $recargo;
        }
        $total = max(0, $subtotal - $descMonto + $recargo);

        $pdo->prepare('UPDATE cotizaciones SET subtotal=?, recargo=?, total=?, utilidad_total=? WHERE id=?')
            ->execute([$subtotal,$recargo,$total,$utilidad,$id]);

        $pdo->commit();

        $numSt = $pdo->prepare('SELECT numero FROM cotizaciones WHERE id=?');
        $numSt->execute([$id]);
        $numero = (string)($numSt->fetchColumn() ?: "#$id");
        registrarLog($esNuevo ? 'crear' : 'editar', $tipoDoc, $id,
            "$numero · $cliente · " . money($total),
            ['total'=>$total, 'utilidad'=>$utilidad, 'estado'=>$estado, 'items'=>$orden]);

        // v2: una orden de pago emitida registra al cliente en el modulo Clientes.
        if ($tipoDoc === 'orden' && $estado !== 'rechazada') {
            sincronizarClienteDeOrden($id);
        }
        flash($tipoDoc === 'orden' ? 'Orden de pago guardada. El cliente queda en Clientes para su seguimiento.' : 'Cotizacion guardada.');
        redirect('cotizacion_ver.php?id=' . $id);
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash('Error al guardar la cotizacion.', 'error');
        redirect('cotizacion_form.php' . ($id ? "?id=$id" : ''));
    }
}

/* ----------------------------------------------------------------- *
 *  FORMULARIO (GET)  ·  nuevo o editar
 * ----------------------------------------------------------------- */
requireRol('admin', 'gerencia');
$id = (int)($_GET['id'] ?? 0);
$cot = ['id'=>0,'tipo'=>'cotizacion','asunto'=>'','asunto_id'=>null,'cliente_nombre'=>'','cliente_nit'=>'','cliente_contacto'=>'',
        'cliente_telefono'=>'','cliente_email'=>'','cliente_direccion'=>'','cliente_ciudad'=>'',
        'segmento'=>'B2C','forma_pago'=>'','anticipo'=>'','notas'=>'','descuento'=>0,
        'descuento_tipo'=>'monto','estado'=>'borrador'];
$itemsExist = [];
if ($id > 0) {
    $stmt = db()->prepare('SELECT * FROM cotizaciones WHERE id=?'); $stmt->execute([$id]);
    $cot = $stmt->fetch();
    if (!$cot) { flash('Documento no encontrado.', 'error'); redirect('cotizaciones.php'); }
    $st2 = db()->prepare('SELECT * FROM cotizacion_items WHERE cotizacion_id=? ORDER BY orden'); $st2->execute([$id]);
    $itemsExist = $st2->fetchAll();
} elseif (in_array($_GET['tipo'] ?? '', ['cotizacion','orden'], true)) {
    $cot['tipo'] = $_GET['tipo'];
}
$esOrden = $cot['tipo'] === 'orden';

$catServicios = db()->query(
    'SELECT s.id, s.nombre, s.codigo, s.tipo_precio, s.precio, s.valor_visita, c.nombre AS categoria
       FROM servicios s JOIN categorias c ON c.id=s.categoria_id WHERE s.activo=1 AND s.archivado_en IS NULL ORDER BY s.codigo'
)->fetchAll();
$catProductos = db()->query(
    'SELECT id, nombre, codigo, costo, precio_unitario FROM productos WHERE activo=1 AND archivado_en IS NULL ORDER BY codigo'
)->fetchAll();

// Asuntos (tipos de trabajo) y que lleva cada uno: el JS usa este mapa para
// filtrar el selector "Agregar del catalogo".
$catAsuntos = db()->query(
    'SELECT id, nombre FROM asuntos WHERE activo=1 AND archivado_en IS NULL ORDER BY orden, nombre'
)->fetchAll();

$asuntoItems = [];   // [asunto_id => ['serv' => [ids], 'prod' => [ids]]]
foreach (db()->query('SELECT asunto_id, servicio_id, producto_id FROM asunto_items') as $r) {
    $aid = (int)$r['asunto_id'];
    $asuntoItems[$aid] ??= ['serv' => [], 'prod' => []];
    if ($r['servicio_id']) $asuntoItems[$aid]['serv'][] = (int)$r['servicio_id'];
    if ($r['producto_id']) $asuntoItems[$aid]['prod'][] = (int)$r['producto_id'];
}

$titulo = $esOrden ? ($id ? 'Editar orden de pago' : 'Nueva orden de pago')
                   : ($id ? 'Editar cotizacion' : 'Nueva cotizacion');
$volverUrl = $esOrden ? 'cotizaciones.php?tipo=orden' : 'cotizaciones.php';
require __DIR__ . '/includes/layout_header.php';
?>
<div class="page-head">
  <h1><?= e($titulo) ?></h1>
  <a href="<?= e($volverUrl) ?>" class="btn btn--ghost btn--sm">&larr; Volver</a>
</div>

<form method="post" id="cotizador" class="form">
  <?= csrfField() ?>
  <input type="hidden" name="id" value="<?= (int)$cot['id'] ?>">
  <input type="hidden" name="tipo" value="<?= e($cot['tipo']) ?>">

  <section class="panel">
    <div class="grid-2">
      <label class="field"><span>Asunto</span>
        <span class="add-inline">
          <select name="asunto_id" id="asuntoSelect">
            <option value="">— Elegir —</option>
            <?php foreach ($catAsuntos as $a): ?>
              <option value="<?= (int)$a['id'] ?>" <?= (int)($cot['asunto_id'] ?? 0) === (int)$a['id'] ? 'selected' : '' ?>>
                <?= e($a['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="button" class="btn btn--ghost btn--sm" id="btnAsuntoCat" disabled
                  title="Ver y cambiar que servicios/productos lleva este asunto">Catalogo</button>
          <?php if (tieneRol('admin')): ?>
            <button type="button" class="btn btn--danger btn--sm" id="btnAsuntoDel"
                    title="Eliminar el asunto elegido de la lista">Eliminar</button>
          <?php endif; ?>
        </span>
      </label>

      <label class="field"><span>¿No esta en la lista?</span>
        <span class="add-inline">
          <input type="text" name="asunto_nuevo" id="asuntoNuevo" value=""
                 placeholder="Escribe uno nuevo" autocomplete="off">
          <button type="button" class="btn btn--ok btn--sm" id="btnAsuntoAdd">Guardar</button>
        </span>
        <small class="hint" id="asuntoAddMsg"></small>
      </label>
    </div>
  </section>

  <section class="panel">
    <h2>Cliente</h2>
    <div class="grid-2">
      <label class="field"><span>Cliente / Empresa *</span>
        <input type="text" name="cliente_nombre" value="<?= e($cot['cliente_nombre']) ?>" required></label>
      <label class="field"><span>CIF / NIT</span>
        <input type="text" name="cliente_nit" value="<?= e($cot['cliente_nit']) ?>"></label>
      <label class="field"><span>Contacto (persona)</span>
        <input type="text" name="cliente_contacto" value="<?= e($cot['cliente_contacto']) ?>"></label>
      <label class="field"><span>Telefono</span>
        <input type="text" name="cliente_telefono" value="<?= e($cot['cliente_telefono']) ?>"></label>
      <label class="field"><span>Email</span>
        <input type="email" name="cliente_email" value="<?= e($cot['cliente_email']) ?>"></label>
      <label class="field"><span>Direccion</span>
        <input type="text" name="cliente_direccion" value="<?= e($cot['cliente_direccion']) ?>"></label>
      <label class="field"><span>Ciudad</span>
        <input type="text" name="cliente_ciudad" value="<?= e($cot['cliente_ciudad']) ?>"></label>
      <label class="field"><span>Segmento</span>
        <select name="segmento" id="segmento">
          <option value="B2C" <?= $cot['segmento']==='B2C'?'selected':'' ?>>B2C (persona / hogar)</option>
          <option value="B2B" <?= $cot['segmento']==='B2B'?'selected':'' ?>>B2B (empresa)</option>
        </select></label>
      <label class="field"><span>Forma de pago</span>
        <input type="text" name="forma_pago" value="<?= e($cot['forma_pago']) ?>" placeholder="Ej: Transferencia, contado..."></label>
      <label class="field"><span>Anticipo</span>
        <input type="text" name="anticipo" value="<?= e($cot['anticipo']) ?>" placeholder="Ej: 70%"></label>
    </div>
  </section>

  <section class="panel">
    <div class="cot-toolbar">
      <h2 style="margin:0">Items de la cotizacion</h2>
      <div class="cot-add">
        <select id="catSelect">
          <option value="">+ Agregar del catalogo...</option>
          <?php $curCat = null; foreach ($catServicios as $s):
            if ($s['categoria'] !== $curCat): if ($curCat !== null): ?></optgroup><?php endif; $curCat = $s['categoria']; ?>
              <optgroup label="<?= e($curCat) ?>">
            <?php endif; ?>
            <option value="serv:<?= $s['id'] ?>"><?= e($s['codigo'].' · '.$s['nombre']) ?></option>
          <?php endforeach; if ($curCat !== null): ?></optgroup><?php endif; ?>
          <optgroup label="Productos">
            <?php foreach ($catProductos as $p): ?>
              <option value="prod:<?= $p['id'] ?>"><?= e(($p['codigo']?:'').' · '.$p['nombre']) ?></option>
            <?php endforeach; ?>
          </optgroup>
        </select>
        <button type="button" class="btn btn--ghost btn--sm" id="btnLibre">+ Linea libre</button>
      </div>
    </div>

    <div class="table-wrap">
      <table class="table cot-table">
        <thead>
          <tr>
            <th>Referencia</th>
            <th style="min-width:200px">Descripcion</th>
            <th>Unidad</th>
            <th class="num">Costo/Base</th>
            <th class="num">Util.%</th>
            <th class="num">P. venta</th>
            <th class="num">Cant.</th>
            <th class="num">Subtotal</th>
            <th></th>
          </tr>
        </thead>
        <tbody id="cotBody">
          <tr id="cotEmpty"><td colspan="9" class="empty">Agrega servicios, productos o lineas libres.</td></tr>
        </tbody>
      </table>
    </div>
  </section>

  <section class="panel cot-bottom">
    <label class="field"><span><?= $esOrden ? 'Trabajo realizado / observaciones' : 'Observaciones / condiciones' ?></span>
      <textarea name="notas" rows="4" placeholder="<?= $esOrden ? 'Detalle lo que se hizo y los repuestos/insumos que se usaron...' : 'Terminos de pago, vigencia de la oferta, tiempos de entrega...' ?>"><?= e($cot['notas']) ?></textarea></label>
    <div class="cot-totales">
      <div class="tot-row"><span>Subtotal</span><strong id="tSubtotal">$0</strong></div>
      <div class="tot-row">
        <span>Descuento</span>
        <span class="desc-input">
          <input type="text" inputmode="numeric" name="descuento" id="descuento" value="<?= e($cot['descuento']) ?>">
          <select name="descuento_tipo" id="descuento_tipo">
            <option value="monto"      <?= $cot['descuento_tipo']==='monto'?'selected':'' ?>>$</option>
            <option value="porcentaje" <?= $cot['descuento_tipo']==='porcentaje'?'selected':'' ?>>%</option>
          </select>
        </span>
      </div>
      <div class="tot-row" id="rowRecargo" style="display:none">
        <span title="Solo empresas (B2B) cuando el total supera $100.000">Recargo empresas (3%/6%)</span>
        <strong id="tRecargo">$0</strong>
      </div>
      <div class="tot-row tot-row--big"><span>TOTAL</span><strong id="tTotal">$0</strong></div>
      <div class="tot-row tot-row--util"><span>Utilidad estimada</span><strong id="tUtil">$0</strong></div>
    </div>
    <p class="hint" style="margin-top:8px">Recargo: solo empresas (B2B) cuando el total pasa de $100.000 — 3% servicios y 6% productos.</p>
  </section>

  <div class="cot-actions">
    <label class="field" style="max-width:220px"><span>Estado</span>
      <select name="estado">
        <?php foreach (['borrador'=>'Borrador','enviada'=>'Enviada','aprobada'=>'Aprobada','rechazada'=>'Rechazada'] as $v=>$t): ?>
          <option value="<?= $v ?>" <?= $cot['estado']===$v?'selected':'' ?>><?= $t ?></option>
        <?php endforeach; ?>
      </select></label>
    <button type="submit" class="btn btn--primary">Guardar cotizacion</button>
  </div>
</form>

<?php /* Panel para dar catalogo a un asunto recien creado.
         Va FUERA del <form> a proposito: asi sus casillas no viajan
         con el POST de la cotizacion. */ ?>
<div class="modal" id="asuntoModal" hidden>
  <div class="modal__card">
    <h2>¿Que lleva "<span id="asuntoModalNombre"></span>"?</h2>
    <p class="muted">Marca los servicios y productos de este asunto. Al elegirlo en una
      cotizacion, el catalogo se filtrara a lo que marques aqui. Puedes cambiarlo cuando
      quieras en <strong>Tipos de trabajo</strong>.</p>

    <div class="modal__cuerpo">
      <div class="chk-grid">
        <?php $cm = null; foreach ($catServicios as $s): ?>
          <?php if ($s['categoria'] !== $cm): $cm = $s['categoria']; ?>
            <h3 class="chk-grupo"><?= e($cm) ?></h3>
          <?php endif; ?>
          <label class="chk">
            <input type="checkbox" class="ai-serv" value="<?= (int)$s['id'] ?>">
            <span><?= e($s['codigo'] . ' · ' . $s['nombre']) ?></span>
          </label>
        <?php endforeach; ?>

        <h3 class="chk-grupo">Productos</h3>
        <?php foreach ($catProductos as $p): ?>
          <label class="chk">
            <input type="checkbox" class="ai-prod" value="<?= (int)$p['id'] ?>">
            <span><?= e(trim(($p['codigo'] ?: '') . ' · ' . $p['nombre'], ' ·')) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="modal__acciones">
      <small class="hint" id="asuntoModalMsg"></small>
      <button type="button" class="btn btn--ghost" id="asuntoModalSkip">Ahora no</button>
      <button type="button" class="btn btn--primary" id="asuntoModalSave">Guardar catalogo</button>
    </div>
  </div>
</div>

<script>
window.MARGEN_SUGERIDO = <?= json_encode(MARGEN_SUGERIDO) ?>;
window.MARGEN_MAXIMO   = <?= json_encode(MARGEN_MAXIMO) ?>;
// Que servicios/productos lleva cada asunto  ->  {asunto_id: {serv:[ids], prod:[ids]}}
window.ASUNTO_ITEMS = <?= json_encode($asuntoItems, JSON_UNESCAPED_UNICODE) ?: '{}' ?>;
window.ASUNTO_NOMBRES = <?= json_encode(array_column($catAsuntos, 'nombre', 'id'), JSON_UNESCAPED_UNICODE) ?>;
window.CATALOGO = {
  serv: <?= json_encode(array_column(array_map(fn($s)=>[
            'id'=>(int)$s['id'],'nombre'=>$s['nombre'],'codigo'=>$s['codigo'],
            'tipo_precio'=>$s['tipo_precio'],'precio'=>(float)$s['precio'],'valor_visita'=>(float)$s['valor_visita']
         ], $catServicios), null, 'id'), JSON_UNESCAPED_UNICODE) ?>,
  prod: <?= json_encode(array_column(array_map(fn($p)=>[
            'id'=>(int)$p['id'],'nombre'=>$p['nombre'],'codigo'=>$p['codigo'],
            'costo'=>(float)$p['costo'],'precio_unitario'=>(float)$p['precio_unitario']
         ], $catProductos), null, 'id'), JSON_UNESCAPED_UNICODE) ?>
};
window.ITEMS_EXIST = <?= json_encode(array_map(fn($i)=>[
    'tipo_origen'=>$i['tipo_origen'],'servicio_id'=>$i['servicio_id'],'producto_id'=>$i['producto_id'],
    'referencia'=>$i['referencia'],'descripcion'=>$i['descripcion'],'unidad'=>$i['unidad'],
    'cantidad'=>(float)$i['cantidad'],'base_es_costo'=>(int)$i['base_es_costo'],
    'costo_base'=>(float)$i['costo_base'],'margen_pct'=>(float)$i['margen_pct']
], $itemsExist), JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="assets/js/cotizador.js"></script>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
