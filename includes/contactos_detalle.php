<?php
/**
 * FICHA DE CONTACTO (cliente o proveedor)  ·  CRM SMED
 *
 * Cuerpo compartido por cliente.php y proveedor.php. El rol REAL se toma del
 * propio registro (columna `rol`), no del wrapper, para que la ficha funcione
 * aunque se llegue por la url del otro rol. Incluye "convertir" cliente<->proveedor.
 */
require __DIR__ . '/bootstrap.php';
requierePermiso('clientes');

$puedeEditar = puede('clientes_editar') || tieneRol('admin', 'gerencia');
$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);

// El rol lo manda el registro. Si no existe, fuera.
$stRol = db()->prepare('SELECT rol FROM clientes WHERE id = ?');
$stRol->execute([$id]);
$rolActual = $stRol->fetchColumn();
if ($rolActual === false) { flash('Registro no encontrado.', 'error'); redirect('clientes.php'); }
$cfg = rolConfig($rolActual);
$estados = $cfg['estados'];

// Si se abrio por la url del otro rol, corrige la URL (solo en GET).
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($ROL ?? $rolActual) !== $rolActual) {
    redirect($cfg['detalle'] . '?id=' . $id);
}

/* ---- POST ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    if (!$puedeEditar) { http_response_code(403); exit('Sin permiso para gestionar ' . $cfg['titulo'] . '.'); }
    $op = $_POST['op'] ?? '';

    // Guardar cambios de la ficha
    if ($op === 'guardar') {
        $razon = trim($_POST['razon_social'] ?? '');
        if ($razon === '') { flash('El nombre no puede quedar vacio.', 'error'); redirect($cfg['detalle'] . "?id=$id"); }
        $tipo = ($_POST['tipo_cliente'] ?? '') === 'natural' ? 'natural' : 'juridica';
        $prox = trim($_POST['proximo_seguimiento'] ?? '');
        $calif = (int)($_POST['calificacion'] ?? 0);
        $calif = ($calif >= 1 && $calif <= 5) ? $calif : null;   // solo proveedores
        db()->prepare(
            'UPDATE clientes SET razon_social=?, tipo_cliente=?, tipo_identificacion=?, numero_identificacion=?,
                contacto=?, rep_legal=?, correo=?, telefono=?, actividad_economica=?, departamento=?,
                municipio=?, direccion=?, categoria_suministro=?, condiciones_pago=?, calificacion=?,
                notas=?, proximo_seguimiento=? WHERE id=?'
        )->execute([
            $razon, $tipo,
            trim($_POST['tipo_identificacion'] ?? '') ?: null,
            trim($_POST['numero_identificacion'] ?? '') ?: null,
            trim($_POST['contacto'] ?? '') ?: null,
            trim($_POST['rep_legal'] ?? '') ?: null,
            trim($_POST['correo'] ?? '') ?: null,
            trim($_POST['telefono'] ?? '') ?: null,
            trim($_POST['actividad_economica'] ?? '') ?: null,
            trim($_POST['departamento'] ?? '') ?: null,
            trim($_POST['municipio'] ?? '') ?: null,
            trim($_POST['direccion'] ?? '') ?: null,
            trim($_POST['categoria_suministro'] ?? '') ?: null,
            trim($_POST['condiciones_pago'] ?? '') ?: null,
            $calif,
            trim($_POST['notas'] ?? '') ?: null,
            $prox !== '' ? $prox : null,
            $id,
        ]);
        registrarLog('editar', $rolActual, $id, $razon);
        flash('Ficha actualizada.');
        redirect($cfg['detalle'] . "?id=$id");
    }

    // Convertir de cliente a proveedor (o viceversa)
    if ($op === 'convertir') {
        $nuevoRol = $rolActual === 'cliente' ? 'proveedor' : 'cliente';
        $ncfg = rolConfig($nuevoRol);
        db()->prepare('UPDATE clientes SET rol=?, estado=? WHERE id=?')->execute([$nuevoRol, $ncfg['inicial'], $id]);
        registrarSeguimiento($id, 'nota', 'Convertido de ' . $cfg['singular'] . ' a ' . $ncfg['singular'] . '.');
        registrarLog('editar', $nuevoRol, $id, 'Convertido a ' . $ncfg['singular']);
        flash('Ahora es ' . $ncfg['singular'] . '. Se reinicio su embudo.');
        redirect($ncfg['detalle'] . "?id=$id");
    }

    // Registrar seguimiento, con posible cambio de estado
    if ($op === 'seguimiento') {
        $tipo   = $_POST['tipo'] ?? 'nota';
        $detalle = trim($_POST['detalle'] ?? '');
        $nuevoEstado = $_POST['estado'] ?? '';
        $prox   = trim($_POST['proximo_seguimiento'] ?? '');

        if ($detalle === '' && $nuevoEstado === '') {
            flash('Escribe algo o cambia el estado.', 'error'); redirect($cfg['detalle'] . "?id=$id");
        }
        if ($detalle !== '') {
            registrarSeguimiento($id, $tipo, $detalle);
        }
        if (array_key_exists($nuevoEstado, $estados)) {
            $st = db()->prepare('SELECT estado FROM clientes WHERE id=?'); $st->execute([$id]);
            if ($st->fetchColumn() !== $nuevoEstado) {
                db()->prepare('UPDATE clientes SET estado=? WHERE id=?')->execute([$nuevoEstado, $id]);
                registrarSeguimiento($id, 'estado', 'Estado -> ' . estadoClienteLabel($nuevoEstado), $nuevoEstado);
                registrarLog('estado', $rolActual, $id, 'Estado: ' . estadoClienteLabel($nuevoEstado));
            }
        }
        if ($prox !== '') {
            db()->prepare('UPDATE clientes SET proximo_seguimiento=? WHERE id=?')->execute([$prox, $id]);
        }
        flash('Seguimiento registrado.');
        redirect($cfg['detalle'] . "?id=$id");
    }

    // Vincular servicio/producto/proyecto/cotizacion
    if ($op === 'vincular') {
        [$tipoV, $refId] = array_pad(explode(':', $_POST['ref'] ?? '', 2), 2, '');
        $tipoV = in_array($tipoV, ['servicio', 'producto', 'proyecto', 'cotizacion'], true) ? $tipoV : '';
        $refId = (int)$refId;
        if ($tipoV && $refId) {
            $etq = match ($tipoV) {
                'servicio'   => (string)db()->query("SELECT CONCAT(codigo,' · ',nombre) FROM servicios WHERE id=$refId")->fetchColumn(),
                'producto'   => (string)db()->query("SELECT nombre FROM productos WHERE id=$refId")->fetchColumn(),
                'proyecto'   => (string)db()->query("SELECT nombre FROM proyectos WHERE id=$refId")->fetchColumn(),
                'cotizacion' => (string)db()->query("SELECT CONCAT(numero,' · ',cliente_nombre) FROM cotizaciones WHERE id=$refId")->fetchColumn(),
                default      => '',
            };
            try {
                db()->prepare('INSERT INTO cliente_vinculos (cliente_id, tipo, ref_id, etiqueta, nota) VALUES (?,?,?,?,?)')
                    ->execute([$id, $tipoV, $refId, $etq ?: null, trim($_POST['nota'] ?? '') ?: null]);
                registrarSeguimiento($id, 'nota', "Vinculado $tipoV: " . ($etq ?: "#$refId"));
                flash('Vinculo agregado.');
            } catch (PDOException $e) {
                flash($e->getCode() === '23000' ? 'Ese vinculo ya existe.' : 'No se pudo vincular.', 'error');
            }
        }
        redirect($cfg['detalle'] . "?id=$id");
    }

    if ($op === 'desvincular') {
        db()->prepare('DELETE FROM cliente_vinculos WHERE id=? AND cliente_id=?')
            ->execute([(int)($_POST['vinculo_id'] ?? 0), $id]);
        flash('Vinculo quitado.');
        redirect($cfg['detalle'] . "?id=$id");
    }
}

/* ---- Cargar el registro ---- */
$st = db()->prepare(
    'SELECT c.*, u.nombre AS responsable, p.razon_social AS prospecto_nombre
     FROM clientes c
     LEFT JOIN usuarios u ON u.id = c.responsable_id
     LEFT JOIN prospectos p ON p.id = c.prospecto_id
     WHERE c.id = ?'
);
$st->execute([$id]);
$c = $st->fetch();
if (!$c) { flash('Registro no encontrado.', 'error'); redirect($cfg['lista']); }

$vinculos = vinculosDe($id);

$stT = db()->prepare('SELECT * FROM cliente_seguimiento WHERE cliente_id = ? ORDER BY creado_en DESC, id DESC');
$stT->execute([$id]);
$timeline = $stT->fetchAll();

$catServicios = $catProductos = $catProyectos = $catCotis = [];
if ($puedeEditar) {
    $catServicios = db()->query('SELECT id, CONCAT(codigo," · ",nombre) t FROM servicios WHERE activo=1 AND archivado_en IS NULL ORDER BY codigo')->fetchAll();
    $catProductos = db()->query('SELECT id, CONCAT(COALESCE(codigo,"")," · ",nombre) t FROM productos WHERE activo=1 AND archivado_en IS NULL ORDER BY codigo')->fetchAll();
    $catProyectos = db()->query('SELECT id, nombre t FROM proyectos WHERE archivado_en IS NULL ORDER BY nombre')->fetchAll();
    $catCotis     = db()->query('SELECT id, CONCAT(COALESCE(numero,"s/n")," · ",cliente_nombre) t FROM cotizaciones WHERE archivado_en IS NULL ORDER BY id DESC LIMIT 100')->fetchAll();
}

$otro = rolConfig($cfg['otro_rol']);
$esProv = $rolActual === 'proveedor';
$vencido = $c['proximo_seguimiento'] && $c['proximo_seguimiento'] < date('Y-m-d')
           && $c['estado'] !== $cfg['exito'] && $c['estado'] !== $cfg['descarte'];

$titulo = $c['razon_social'];
require __DIR__ . '/layout_header.php';
?>
<div class="page-head">
  <div>
    <h1 style="margin-bottom:.25rem"><?= e($c['razon_social']) ?></h1>
    <span class="tag" style="background:<?= estadoClienteColor($c['estado']) ?>;color:#fff">
      <?= e(estadoClienteLabel($c['estado'])) ?></span>
    <span class="badge badge--rol"><?= e(ucfirst($cfg['singular'])) ?></span>
    <span class="badge"><?= e(tipoClienteLabel($c['tipo_cliente'])) ?></span>
    <span class="badge">Origen: <?= e(ucfirst($c['origen'])) ?></span>
  </div>
  <?php if (!empty($c['archivado_en'])): ?>
    <div class="flash flash--error" style="flex-basis:100%">📦 Registro <strong>archivado</strong> el
      <?= e(date('d/m/Y', strtotime($c['archivado_en']))) ?>. No aparece en listas.
      <?php if (puede('archivo')): ?><a href="archivo.php?ent=<?= e($cfg['rol']) ?>">Restaurar desde Archivo</a><?php endif; ?></div>
  <?php endif; ?>
  <div class="acciones">
    <a href="<?= e($cfg['lista']) ?>" class="btn btn--ghost btn--sm">&larr; <?= e($cfg['titulo']) ?></a>
    <?php if ($puedeEditar): ?>
      <form method="post" class="inline"
            onsubmit="return confirm('¿Convertir a <?= e($c['razon_social']) ?> en <?= e($otro['singular']) ?>? Su embudo se reinicia.');">
        <?= csrfField() ?><input type="hidden" name="op" value="convertir">
        <input type="hidden" name="id" value="<?= $id ?>">
        <button class="btn btn--ghost btn--sm">Convertir en <?= e($otro['singular']) ?></button>
      </form>
      <form method="post" class="inline"
            onsubmit="return confirm('¿Archivar a <?= e($c['razon_social']) ?>? Se conserva con su seguimiento y se puede restaurar desde Archivo.');">
        <?= csrfField() ?><input type="hidden" name="op" value="eliminar">
        <input type="hidden" name="id" value="<?= $id ?>">
        <button formaction="<?= e($cfg['lista']) ?>" class="btn btn--danger btn--sm">Archivar</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if ($vencido): ?>
  <div class="flash flash--error">⏰ El seguimiento de este <?= e($cfg['singular']) ?> esta vencido
    (era para el <?= e(date('d/m/Y', strtotime($c['proximo_seguimiento']))) ?>).</div>
<?php endif; ?>

<div class="cli-grid">
  <?php // ---------- Columna izquierda: ficha ---------- ?>
  <section class="panel">
    <h2 class="bloque-tit">Ficha del <?= e($cfg['singular']) ?></h2>
    <?php if ($puedeEditar): ?>
    <form method="post" class="form">
      <?= csrfField() ?>
      <input type="hidden" name="op" value="guardar">
      <input type="hidden" name="id" value="<?= $id ?>">
      <label class="field"><span>Nombre / Razon social *</span>
        <input type="text" name="razon_social" value="<?= e($c['razon_social']) ?>" required></label>
      <div class="grid-2">
        <label class="field"><span>Tipo</span>
          <select name="tipo_cliente">
            <option value="juridica" <?= $c['tipo_cliente']==='juridica'?'selected':'' ?>>Persona juridica</option>
            <option value="natural" <?= $c['tipo_cliente']==='natural'?'selected':'' ?>>Persona natural</option>
          </select></label>
        <label class="field"><span>Proximo seguimiento</span>
          <input type="date" name="proximo_seguimiento" value="<?= e($c['proximo_seguimiento']) ?>"></label>
        <label class="field"><span>Tipo de ID</span>
          <input type="text" name="tipo_identificacion" value="<?= e($c['tipo_identificacion']) ?>" placeholder="NIT / CC"></label>
        <label class="field"><span>Numero de ID</span>
          <input type="text" name="numero_identificacion" value="<?= e($c['numero_identificacion']) ?>"></label>
        <label class="field"><span>Contacto</span>
          <input type="text" name="contacto" value="<?= e($c['contacto']) ?>"></label>
        <label class="field"><span>Rep. legal</span>
          <input type="text" name="rep_legal" value="<?= e($c['rep_legal']) ?>"></label>
        <label class="field"><span>Correo</span>
          <input type="email" name="correo" value="<?= e($c['correo']) ?>"></label>
        <label class="field"><span>Telefono</span>
          <input type="text" name="telefono" value="<?= e($c['telefono']) ?>"></label>
        <label class="field"><span>Departamento</span>
          <input type="text" name="departamento" value="<?= e($c['departamento']) ?>"></label>
        <label class="field"><span>Municipio</span>
          <input type="text" name="municipio" value="<?= e($c['municipio']) ?>"></label>
      </div>
      <label class="field"><span>Direccion</span>
        <input type="text" name="direccion" value="<?= e($c['direccion']) ?>"></label>
      <label class="field"><span>Actividad economica</span>
        <input type="text" name="actividad_economica" value="<?= e($c['actividad_economica']) ?>"></label>
      <?php if ($esProv): ?>
        <div class="grid-2 panel--muted" style="padding:12px;border-radius:10px;margin:4px 0">
          <label class="field" style="grid-column:1/-1"><span>¿Qué nos suministra?</span>
            <input type="text" name="categoria_suministro" value="<?= e($c['categoria_suministro']) ?>"
                   placeholder="Ej: Camaras y CCTV, cableado, papeleria..."></label>
          <label class="field"><span>Condiciones de pago</span>
            <input type="text" name="condiciones_pago" value="<?= e($c['condiciones_pago']) ?>"
                   placeholder="Ej: Credito 30 dias / transferencia"></label>
          <label class="field"><span>Calificacion (1-5)</span>
            <select name="calificacion">
              <option value="">— sin calificar —</option>
              <?php for ($n = 5; $n >= 1; $n--): ?>
                <option value="<?= $n ?>" <?= (int)$c['calificacion'] === $n ? 'selected' : '' ?>>
                  <?= str_repeat('★', $n) . str_repeat('☆', 5 - $n) ?> (<?= $n ?>)</option>
              <?php endfor; ?>
            </select></label>
        </div>
      <?php endif; ?>
      <label class="field"><span>Notas generales</span>
        <textarea name="notas" rows="3"><?= e($c['notas']) ?></textarea></label>
      <div class="modal__acciones">
        <span style="flex:1"></span>
        <button class="btn btn--primary">Guardar ficha</button>
      </div>
    </form>
    <?php else: ?>
      <dl class="ficha">
        <dt>Identificacion</dt><dd><?= e(trim(($c['tipo_identificacion'] ?? '') . ' ' . ($c['numero_identificacion'] ?? ''))) ?: '—' ?></dd>
        <dt>Contacto</dt><dd><?= e($c['contacto'] ?: '—') ?></dd>
        <dt>Correo</dt><dd><?= e($c['correo'] ?: '—') ?></dd>
        <dt>Telefono</dt><dd><?= e($c['telefono'] ?: '—') ?></dd>
        <dt>Ubicacion</dt><dd><?= e(trim(($c['municipio'] ?: '') . ' ' . ($c['departamento'] ?: ''))) ?: '—' ?></dd>
        <dt>Actividad</dt><dd><?= e($c['actividad_economica'] ?: '—') ?></dd>
        <?php if ($esProv): ?>
          <dt>Suministra</dt><dd><?= e($c['categoria_suministro'] ?: '—') ?></dd>
          <dt>Pago</dt><dd><?= e($c['condiciones_pago'] ?: '—') ?></dd>
          <dt>Calificacion</dt><dd><?= $c['calificacion'] ? str_repeat('★', (int)$c['calificacion']) . str_repeat('☆', 5 - (int)$c['calificacion']) : '—' ?></dd>
        <?php endif; ?>
        <dt>Notas</dt><dd><?= nl2br(e($c['notas'] ?: '—')) ?></dd>
      </dl>
    <?php endif; ?>

    <?php // ---- Vinculos ---- ?>
    <h2 class="bloque-tit" style="margin-top:1.5rem">
      <?= $esProv ? 'Qué nos suministra' : 'Vinculos' ?> (<?= count($vinculos) ?>)</h2>
    <p class="muted" style="margin-top:-.4rem">
      <?= $esProv
          ? 'Servicios o productos del catalogo que este proveedor nos provee.'
          : 'Que servicios, productos, proyectos o cotizaciones tiene ligados.' ?></p>
    <?php if ($vinculos): ?>
      <ul class="vinculos">
        <?php foreach ($vinculos as $v): $url = vinculoUrl($v); ?>
          <li>
            <span><?= vinculoIcono($v['tipo']) ?>
              <?php if ($url): ?><a href="<?= e($url) ?>"><?= e($v['etiqueta'] ?: ucfirst($v['tipo']) . ' #' . $v['ref_id']) ?></a>
              <?php else: ?><?= e($v['etiqueta'] ?: ucfirst($v['tipo'])) ?><?php endif; ?>
              <small class="muted">· <?= e($v['tipo']) ?></small>
              <?php if ($v['nota']): ?><small class="muted">— <?= e($v['nota']) ?></small><?php endif; ?>
            </span>
            <?php if ($puedeEditar): ?>
              <form method="post" class="inline">
                <?= csrfField() ?><input type="hidden" name="op" value="desvincular">
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="vinculo_id" value="<?= (int)$v['id'] ?>">
                <button class="btn btn--danger btn--xs" title="Quitar">&times;</button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="muted">Sin vinculos todavia.</p>
    <?php endif; ?>

    <?php if ($puedeEditar): ?>
      <form method="post" class="form form--inline-add">
        <?= csrfField() ?><input type="hidden" name="op" value="vincular">
        <input type="hidden" name="id" value="<?= $id ?>">
        <label class="field" style="flex:2"><span><?= $esProv ? 'Agregar bien/servicio que nos provee' : 'Agregar vinculo' ?></span>
          <select name="ref" required>
            <option value="">— elegir —</option>
            <?php if ($catServicios): ?><optgroup label="Servicios">
              <?php foreach ($catServicios as $o): ?><option value="servicio:<?= (int)$o['id'] ?>"><?= e($o['t']) ?></option><?php endforeach; ?>
            </optgroup><?php endif; ?>
            <?php if ($catProductos): ?><optgroup label="Productos">
              <?php foreach ($catProductos as $o): ?><option value="producto:<?= (int)$o['id'] ?>"><?= e($o['t']) ?></option><?php endforeach; ?>
            </optgroup><?php endif; ?>
            <?php if (!$esProv && $catProyectos): ?><optgroup label="Proyectos">
              <?php foreach ($catProyectos as $o): ?><option value="proyecto:<?= (int)$o['id'] ?>"><?= e($o['t']) ?></option><?php endforeach; ?>
            </optgroup><?php endif; ?>
            <?php if (!$esProv && $catCotis): ?><optgroup label="Cotizaciones (ultimas 100)">
              <?php foreach ($catCotis as $o): ?><option value="cotizacion:<?= (int)$o['id'] ?>"><?= e($o['t']) ?></option><?php endforeach; ?>
            </optgroup><?php endif; ?>
          </select></label>
        <label class="field" style="flex:2"><span>Nota (opcional)</span>
          <input type="text" name="nota" placeholder="<?= $esProv ? 'Ej: nos surte camaras Hikvision, entrega 3 dias' : 'Ej: contrato anual firmado' ?>"></label>
        <button class="btn btn--primary btn--sm" style="align-self:end"><?= $esProv ? 'Agregar' : 'Vincular' ?></button>
      </form>
    <?php endif; ?>
  </section>

  <?php // ---------- Columna derecha: seguimiento ---------- ?>
  <section class="panel">
    <h2 class="bloque-tit">Seguimiento</h2>
    <?php if ($puedeEditar): ?>
      <form method="post" class="form seg-add">
        <?= csrfField() ?><input type="hidden" name="op" value="seguimiento">
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="grid-2">
          <label class="field"><span>Tipo</span>
            <select name="tipo">
              <?php foreach (SEGUIMIENTO_TIPOS as $k => $t): if ($k === 'estado') continue; ?>
                <option value="<?= $k ?>"><?= e($t) ?></option>
              <?php endforeach; ?>
            </select></label>
          <label class="field"><span>Mover a estado (opcional)</span>
            <select name="estado">
              <option value="">— sin cambio —</option>
              <?php foreach ($estados as $k => [$txt, $col]): ?>
                <option value="<?= $k ?>" <?= $c['estado'] === $k ? 'disabled' : '' ?>><?= e($txt) ?></option>
              <?php endforeach; ?>
            </select></label>
        </div>
        <label class="field"><span>Detalle</span>
          <textarea name="detalle" rows="2" placeholder="Que paso en este contacto..."></textarea></label>
        <label class="field"><span>Agendar proximo seguimiento (opcional)</span>
          <input type="date" name="proximo_seguimiento"></label>
        <div class="modal__acciones">
          <span style="flex:1"></span>
          <button class="btn btn--primary">Registrar</button>
        </div>
      </form>
    <?php endif; ?>

    <?php if ($timeline): ?>
      <ul class="timeline">
        <?php foreach ($timeline as $t): ?>
          <li class="timeline__it">
            <span class="timeline__dot"<?= $t['tipo'] === 'estado' && $t['estado_nuevo'] ? ' style="background:' . estadoClienteColor($t['estado_nuevo']) . '"' : '' ?>></span>
            <div class="timeline__body">
              <div class="timeline__cab">
                <strong><?= e(SEGUIMIENTO_TIPOS[$t['tipo']] ?? $t['tipo']) ?></strong>
                <small class="muted"><?= e(date('d/m/Y H:i', strtotime($t['creado_en']))) ?>
                  <?= $t['usuario_nombre'] ? '· ' . e($t['usuario_nombre']) : '' ?></small>
              </div>
              <?php if ($t['detalle']): ?><p><?= nl2br(e($t['detalle'])) ?></p><?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="muted">Aun no hay movimientos. Registra el primer contacto.</p>
    <?php endif; ?>
  </section>
</div>

<?php require __DIR__ . '/layout_footer.php'; ?>
