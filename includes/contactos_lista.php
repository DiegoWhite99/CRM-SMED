<?php
/**
 * LISTA DE CONTACTOS (clientes o proveedores)  ·  CRM SMED
 *
 * Cuerpo compartido por clientes.php y proveedores.php. El rol lo fija el
 * wrapper en $ROL. Todo (embudo, dashboard, pool de la Camara, promover)
 * sale de rolConfig($rol), asi los dos modulos nunca se separan.
 */
require __DIR__ . '/bootstrap.php';
requierePermiso('clientes');

$rol = ($ROL ?? 'cliente') === 'proveedor' ? 'proveedor' : 'cliente';
$cfg = rolConfig($rol);
$estados = $cfg['estados'];

$puedeEditar = puede('clientes_editar') || tieneRol('admin', 'gerencia');
$vista = ($_GET['vista'] ?? '') === 'prospectos' ? 'prospectos' : 'lista';

/* ===================================================================== *
 *  ACCIONES POST
 * ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    if (!$puedeEditar) { http_response_code(403); exit('Sin permiso para gestionar ' . $cfg['titulo'] . '.'); }
    $op = $_POST['op'] ?? '';

    // ---- Promover un prospecto de la Camara a cliente o proveedor ----
    if ($op === 'promover') {
        $destino = ($_POST['destino'] ?? $rol) === 'proveedor' ? 'proveedor' : 'cliente';
        $dcfg = rolConfig($destino);
        $pid = (int)($_POST['prospecto_id'] ?? 0);
        $st = db()->prepare('SELECT * FROM prospectos WHERE id = ?');
        $st->execute([$pid]);
        $p = $st->fetch();
        if (!$p) { flash('Ese prospecto ya no existe.', 'error'); redirect($cfg['lista'] . '?vista=prospectos'); }

        if ($p['promovido'] && $p['cliente_id']) {
            $st = db()->prepare('SELECT rol FROM clientes WHERE id = ?');
            $st->execute([(int)$p['cliente_id']]);
            $rolExist = $st->fetchColumn() ?: 'cliente';
            flash('Ese prospecto ya estaba en la lista.', 'error');
            redirect(rolConfig($rolExist)['detalle'] . '?id=' . (int)$p['cliente_id']);
        }

        $tipo = str_contains(mb_strtolower((string)$p['org_juridica']), 'natural') ? 'natural' : 'juridica';
        db()->prepare(
            'INSERT INTO clientes
              (rol, prospecto_id, razon_social, tipo_cliente, tipo_identificacion, numero_identificacion,
               rep_legal, correo, actividad_economica, tamano_empresa, departamento, municipio, direccion,
               estado, origen, responsable_id)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?, "camara", ?)'
        )->execute([
            $destino, $pid, $p['razon_social'], $tipo, $p['tipo_identificacion'], $p['numero_identificacion'],
            $p['rep_legal'], $p['correo'], $p['actividad_economica'], $p['tamano_empresa'],
            $p['departamento'], $p['municipio'], $p['direccion'], $dcfg['inicial'],
            usuarioActual()['id'] ?? null,
        ]);
        $cid = (int)db()->lastInsertId();
        db()->prepare('UPDATE prospectos SET promovido = 1, cliente_id = ? WHERE id = ?')->execute([$cid, $pid]);

        registrarSeguimiento($cid, 'nota', 'Promovido desde el pool de la Camara de Comercio como ' . $dcfg['singular'] . '.');
        registrarLog('crear', $destino, $cid, $p['razon_social'] . ' (desde Camara)');
        flash('"' . $p['razon_social'] . '" ahora es ' . $dcfg['singular'] . '. Completa su seguimiento.');
        redirect($dcfg['detalle'] . '?id=' . $cid);
    }

    // ---- Crear manual ----
    if ($op === 'crear') {
        $razon = trim($_POST['razon_social'] ?? '');
        if ($razon === '') { flash('Ponle un nombre / razon social.', 'error'); redirect($cfg['lista']); }
        $tipo   = ($_POST['tipo_cliente'] ?? '') === 'natural' ? 'natural' : 'juridica';
        $estado = array_key_exists($_POST['estado'] ?? '', $estados) ? $_POST['estado'] : $cfg['inicial'];

        db()->prepare(
            'INSERT INTO clientes
              (rol, razon_social, tipo_cliente, tipo_identificacion, numero_identificacion, contacto,
               correo, telefono, departamento, municipio, estado, origen, responsable_id)
             VALUES (?,?,?,?,?,?,?,?,?,?,?, "manual", ?)'
        )->execute([
            $rol, $razon, $tipo,
            trim($_POST['tipo_identificacion'] ?? '') ?: null,
            trim($_POST['numero_identificacion'] ?? '') ?: null,
            trim($_POST['contacto'] ?? '') ?: null,
            trim($_POST['correo'] ?? '') ?: null,
            trim($_POST['telefono'] ?? '') ?: null,
            trim($_POST['departamento'] ?? '') ?: null,
            trim($_POST['municipio'] ?? '') ?: null,
            $estado,
            usuarioActual()['id'] ?? null,
        ]);
        $cid = (int)db()->lastInsertId();
        registrarSeguimiento($cid, 'nota', ucfirst($cfg['singular']) . ' creado manualmente.');
        registrarLog('crear', $rol, $cid, $razon);
        flash(ucfirst($cfg['singular']) . ' "' . $razon . '" creado.');
        redirect($cfg['detalle'] . '?id=' . $cid);
    }

    // ---- Cambio rapido de estado desde la lista ----
    if ($op === 'estado') {
        $cid = (int)($_POST['id'] ?? 0);
        $nuevo = $_POST['estado'] ?? '';
        if (!array_key_exists($nuevo, $estados)) { redirect($cfg['lista']); }
        db()->prepare('UPDATE clientes SET estado = ? WHERE id = ? AND rol = ?')->execute([$nuevo, $cid, $rol]);
        registrarSeguimiento($cid, 'estado', 'Estado -> ' . estadoClienteLabel($nuevo), $nuevo);
        registrarLog('estado', $rol, $cid, 'Estado: ' . estadoClienteLabel($nuevo));
        flash('Estado actualizado.');
        redirect($cfg['lista']);
    }

    // ---- Eliminar ----
    if ($op === 'eliminar') {
        requireRol('admin', 'gerencia');
        $cid = (int)($_POST['id'] ?? 0);
        $st = db()->prepare('SELECT razon_social, prospecto_id FROM clientes WHERE id = ?');
        $st->execute([$cid]);
        $c = $st->fetch();
        if ($c && $c['prospecto_id']) {
            db()->prepare('UPDATE prospectos SET promovido = 0, cliente_id = NULL WHERE id = ?')
                ->execute([(int)$c['prospecto_id']]);
        }
        db()->prepare('DELETE FROM clientes WHERE id = ?')->execute([$cid]);
        registrarLog('eliminar', $rol, $cid, $c['razon_social'] ?? "#$cid");
        flash(ucfirst($cfg['singular']) . ' eliminado. Vuelve al pool si venia de la Camara.');
        redirect($cfg['lista']);
    }
}

/* ===================================================================== *
 *  VISTA: POOL DE PROSPECTOS (Camara de Comercio) — compartido
 * ===================================================================== */
if ($vista === 'prospectos') {
    $q     = trim($_GET['q'] ?? '');
    $depto = trim($_GET['depto'] ?? '');
    $muni  = trim($_GET['muni'] ?? '');
    $soloL = ($_GET['libres'] ?? '') === '1';
    $pag   = max(1, (int)($_GET['p'] ?? 1));
    $porPag = 50;
    $off   = ($pag - 1) * $porPag;

    $where = []; $params = [];
    if ($q !== '')     { $where[] = '(p.razon_social LIKE ? OR p.correo LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
    if ($depto !== '') { $where[] = 'p.departamento = ?'; $params[] = $depto; }
    if ($muni !== '')  { $where[] = 'p.municipio LIKE ?'; $params[] = "%$muni%"; }
    if ($soloL)        { $where[] = 'p.promovido = 0'; }
    $wsql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $stC = db()->prepare("SELECT COUNT(*) FROM prospectos p $wsql");
    $stC->execute($params);
    $totalP = (int)$stC->fetchColumn();

    $st = db()->prepare(
        "SELECT p.id, p.org_juridica, p.razon_social, p.actividad_economica, p.departamento, p.municipio,
                p.direccion, p.correo, p.promovido, p.cliente_id, cl.rol AS cli_rol
         FROM prospectos p
         LEFT JOIN clientes cl ON cl.id = p.cliente_id
         $wsql
         ORDER BY p.razon_social
         LIMIT $porPag OFFSET $off"
    );
    $st->execute($params);
    $filas = $st->fetchAll();

    $deptos = db()->query('SELECT DISTINCT departamento FROM prospectos WHERE departamento IS NOT NULL
                           AND departamento <> "" ORDER BY departamento')->fetchAll(PDO::FETCH_COLUMN);

    $totalPags = max(1, (int)ceil($totalP / $porPag));

    $titulo = 'Prospectos · Camara de Comercio';
    require __DIR__ . '/layout_header.php';
    ?>
    <div class="page-head">
      <h1>Pool de prospectos <span class="muted">(<?= number_format($totalP, 0, ',', '.') ?>)</span></h1>
      <div class="acciones">
        <a href="<?= e($cfg['lista']) ?>" class="btn btn--ghost btn--sm">&larr; Volver a <?= e($cfg['titulo']) ?></a>
      </div>
    </div>
    <p class="muted" style="margin-top:-.4rem">
      Directorio crudo de la Camara de Comercio (leads en frio). Busca, filtra y
      <strong>promueve</strong> cada registro como <strong>cliente</strong> o <strong>proveedor</strong>.
    </p>

    <form method="get" class="filtros filtros--grid">
      <input type="hidden" name="vista" value="prospectos">
      <label class="filtro"><span>Buscar</span>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Razon social o correo..."></label>
      <label class="filtro"><span>Departamento</span>
        <select name="depto">
          <option value="">Todos</option>
          <?php foreach ($deptos as $d): ?>
            <option value="<?= e($d) ?>" <?= $depto === $d ? 'selected' : '' ?>><?= e($d) ?></option>
          <?php endforeach; ?>
        </select></label>
      <label class="filtro"><span>Municipio</span>
        <input type="search" name="muni" value="<?= e($muni) ?>" placeholder="Ciudad..."></label>
      <label class="filtro" style="align-self:end">
        <span style="display:flex;gap:.4rem;align-items:center">
          <input type="checkbox" name="libres" value="1" <?= $soloL ? 'checked' : '' ?>>
          Solo sin promover</span></label>
      <div class="filtro filtro--acciones">
        <button class="btn btn--primary btn--sm">Filtrar</button>
        <a href="<?= e($cfg['lista']) ?>?vista=prospectos" class="btn btn--ghost btn--sm">Limpiar</a>
      </div>
    </form>

    <div class="table-wrap">
    <table class="table">
      <thead>
        <tr><th>Razon social</th><th>Tipo</th><th>Actividad</th><th>Ubicacion</th><th>Correo</th><th>Promover como</th></tr>
      </thead>
      <tbody>
        <?php if (!$filas): ?>
          <tr><td colspan="6" class="empty">Ningun prospecto coincide con el filtro.</td></tr>
        <?php endif; ?>
        <?php foreach ($filas as $p):
          $esNatural = str_contains(mb_strtolower((string)$p['org_juridica']), 'natural'); ?>
          <tr>
            <td><strong><?= e($p['razon_social']) ?></strong></td>
            <td><span class="badge"><?= $esNatural ? 'Natural' : ($p['org_juridica'] === 'Persona Jurídica' ? 'Juridica' : e($p['org_juridica'])) ?></span></td>
            <td class="muted" style="max-width:22rem"><?= e($p['actividad_economica'] ?: '—') ?></td>
            <td><?= e(trim(($p['municipio'] ?: '') . ($p['departamento'] ? ', ' . $p['departamento'] : ''), ', ')) ?: '—' ?></td>
            <td><?= $p['correo'] ? '<a href="mailto:' . e($p['correo']) . '">' . e($p['correo']) . '</a>' : '<span class="muted">—</span>' ?></td>
            <td class="acciones">
              <?php if ($p['promovido']): ?>
                <a href="<?= e(rolConfig($p['cli_rol'] ?: 'cliente')['detalle']) ?>?id=<?= (int)$p['cliente_id'] ?>"
                   class="btn btn--ghost btn--xs">Ver ficha</a>
              <?php elseif ($puedeEditar): ?>
                <form method="post" class="promover-btns">
                  <?= csrfField() ?><input type="hidden" name="op" value="promover">
                  <input type="hidden" name="prospecto_id" value="<?= (int)$p['id'] ?>">
                  <button class="btn btn--primary btn--xs" name="destino" value="cliente">+ Cliente</button>
                  <button class="btn btn--ghost btn--xs" name="destino" value="proveedor">+ Proveedor</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>

    <?php if ($totalPags > 1):
      $qs = fn($n) => $cfg['lista'] . '?' . http_build_query(array_merge($_GET, ['vista' => 'prospectos', 'p' => $n])); ?>
      <nav class="pager">
        <a class="btn btn--ghost btn--sm<?= $pag <= 1 ? ' is-disabled' : '' ?>"
           href="<?= $pag > 1 ? e($qs($pag - 1)) : '#' ?>">&larr; Anterior</a>
        <span class="muted">Pagina <?= $pag ?> de <?= number_format($totalPags, 0, ',', '.') ?></span>
        <a class="btn btn--ghost btn--sm<?= $pag >= $totalPags ? ' is-disabled' : '' ?>"
           href="<?= $pag < $totalPags ? e($qs($pag + 1)) : '#' ?>">Siguiente &rarr;</a>
      </nav>
    <?php endif; ?>

    <?php require __DIR__ . '/layout_footer.php'; exit; ?>
<?php } ?>
<?php
/* ===================================================================== *
 *  VISTA: LISTA (embudo + dashboard + tabla) — filtrada por rol
 * ===================================================================== */
$q      = trim($_GET['q'] ?? '');
$fEstado = array_key_exists($_GET['estado'] ?? '', $estados) ? $_GET['estado'] : '';
$fTipo   = in_array($_GET['tipo'] ?? '', ['natural', 'juridica'], true) ? $_GET['tipo'] : '';

$where = ['c.rol = ?']; $params = [$rol];
if ($q !== '')       { $where[] = '(c.razon_social LIKE ? OR c.correo LIKE ? OR c.numero_identificacion LIKE ?)';
                       $params[] = "%$q%"; $params[] = "%$q%"; $params[] = "%$q%"; }
if ($fEstado !== '') { $where[] = 'c.estado = ?'; $params[] = $fEstado; }
if ($fTipo !== '')   { $where[] = 'c.tipo_cliente = ?'; $params[] = $fTipo; }
$wsql = 'WHERE ' . implode(' AND ', $where);

$st = db()->prepare(
    "SELECT c.*, u.nombre AS responsable,
            (SELECT COUNT(*) FROM cliente_vinculos v WHERE v.cliente_id = c.id) AS n_vinculos
     FROM clientes c
     LEFT JOIN usuarios u ON u.id = c.responsable_id
     $wsql
     ORDER BY (c.estado='" . $cfg['descarte'] . "') ASC, c.actualizado_en DESC"
);
$st->execute($params);
$clientes = $st->fetchAll();
$hayFiltro = $q !== '' || $fEstado !== '' || $fTipo !== '';

/* Exportar lo que se ve (respeta filtros). */
if (in_array($_GET['export'] ?? '', ['csv', 'xlsx'], true)) {
    require __DIR__ . '/export.php';
    $columnas = ['Razon social', 'Tipo', 'Identificacion', 'Contacto', 'Correo', 'Telefono',
                 'Departamento', 'Municipio', 'Estado', 'Origen', 'Vinculos', 'Proximo seguimiento'];
    $datos = array_map(fn($c) => [
        $c['razon_social'], tipoClienteLabel($c['tipo_cliente']),
        trim(($c['tipo_identificacion'] ?? '') . ' ' . ($c['numero_identificacion'] ?? '')),
        (string)($c['contacto'] ?? ''), (string)($c['correo'] ?? ''), (string)($c['telefono'] ?? ''),
        (string)($c['departamento'] ?? ''), (string)($c['municipio'] ?? ''),
        estadoClienteLabel($c['estado']), ucfirst($c['origen']),
        (int)$c['n_vinculos'], (string)($c['proximo_seguimiento'] ?? ''),
    ], $clientes);
    despacharExport(strtolower($cfg['titulo']), $columnas, $datos);
}

$r = resumenClientes($rol);

$titulo = $cfg['titulo'];
require __DIR__ . '/layout_header.php';
?>
<?php $qsExport = fn($fmt) => $cfg['lista'] . '?' . http_build_query(array_merge($_GET, ['export' => $fmt])); ?>
<div class="page-head">
  <h1><?= e($cfg['titulo']) ?> <span class="muted">(<?= $r['total'] ?>)</span></h1>
  <div class="acciones">
    <?php if ($clientes): ?>
      <a href="<?= e($qsExport('xlsx')) ?>" class="btn btn--ghost btn--sm" title="Descargar en Excel">Excel</a>
      <a href="<?= e($qsExport('csv')) ?>" class="btn btn--ghost btn--sm" title="Descargar en CSV">CSV</a>
    <?php endif; ?>
    <a href="<?= e($cfg['lista']) ?>?vista=prospectos" class="btn btn--ghost btn--sm">
      Pool Camara (<?= number_format($r['prospectos'], 0, ',', '.') ?>) &rarr;</a>
    <?php if ($puedeEditar): ?>
      <button type="button" class="btn btn--primary btn--sm" id="btnNuevoCli">+ Nuevo <?= e($cfg['singular']) ?></button>
    <?php endif; ?>
  </div>
</div>

<?php // ============================ DASHBOARD ============================ ?>
<section class="dash">
  <div class="dash__conteos">
    <div class="dash__box">
      <span class="dash__box-num"><?= $r['activos'] ?></span>
      <span class="dash__box-lbl"><?= e($cfg['titulo']) ?> activos</span>
      <span class="dash__box-sub"><?= $r['conversion'] ?>%
        <?= $rol === 'proveedor' ? 'activos de los procesados' : 'de conversion de los cerrados' ?></span>
    </div>
    <div class="dash__box">
      <span class="dash__box-num"><?= $r['en_embudo'] ?></span>
      <span class="dash__box-lbl"><?= $rol === 'proveedor' ? 'En homologacion' : 'En el embudo' ?></span>
      <span class="dash__box-sub"><?= $rol === 'proveedor' ? 'registrados / en evaluacion / aprobados' : 'en proceso, sin cerrar todavia' ?></span>
    </div>
    <div class="dash__box">
      <span class="dash__box-num"><?= $r['juridicas'] ?></span>
      <span class="dash__box-lbl">Personas juridicas</span>
      <span class="dash__box-sub"><?= $r['naturales'] ?> persona(s) natural(es)</span>
    </div>
    <div class="dash__box">
      <span class="dash__box-num<?= $r['vencidos'] ? ' dash__num--riesgo' : '' ?>"><?= $r['vencidos'] ?></span>
      <span class="dash__box-lbl">Seguimientos vencidos</span>
      <span class="dash__box-sub"><?= $r['proximos'] ?> en los proximos 7 dias</span>
    </div>
  </div>

  <?php if ($r['total'] > 0): ?>
    <div class="dash__embudo">
      <span class="dash__lbl"><?= e($cfg['embudo']) ?></span>
      <div class="embudo">
        <?php foreach ($estados as $k => [$txt, $color]):
          $n = $r['por_estado'][$k] ?? 0; ?>
          <a class="embudo__f" href="<?= e($cfg['lista']) ?>?estado=<?= $k ?>" style="flex:<?= max($n, 0.35) ?>"
             title="<?= e("$txt: $n") ?>">
            <span class="embudo__barra" style="background:<?= $color ?>"></span>
            <span class="embudo__n"><?= $n ?></span>
            <span class="embudo__t"><?= e($txt) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</section>

<form method="get" class="filtros filtros--grid">
  <label class="filtro"><span>Buscar</span>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Nombre, correo o NIT..."></label>
  <label class="filtro"><span>Estado</span>
    <select name="estado">
      <option value="">Todos</option>
      <?php foreach ($estados as $k => [$txt, $c]): ?>
        <option value="<?= $k ?>" <?= $fEstado === $k ? 'selected' : '' ?>><?= e($txt) ?></option>
      <?php endforeach; ?>
    </select></label>
  <label class="filtro"><span>Tipo</span>
    <select name="tipo">
      <option value="">Todos</option>
      <option value="juridica" <?= $fTipo === 'juridica' ? 'selected' : '' ?>>Persona juridica</option>
      <option value="natural" <?= $fTipo === 'natural' ? 'selected' : '' ?>>Persona natural</option>
    </select></label>
  <div class="filtro filtro--acciones">
    <button class="btn btn--primary btn--sm">Filtrar</button>
    <a href="<?= e($cfg['lista']) ?>" class="btn btn--ghost btn--sm">Limpiar</a>
  </div>
</form>

<div class="table-wrap">
<table class="table">
  <thead>
    <tr><th><?= e(ucfirst($cfg['singular'])) ?></th><th>Tipo</th><th>Ubicacion</th><th><?= $rol === 'proveedor' ? 'Suministra' : 'Vinculos' ?></th><th>Seguimiento</th><th>Estado</th><th></th></tr>
  </thead>
  <tbody>
    <?php if (!$clientes): ?>
      <tr><td colspan="7" class="empty">
        <?= $hayFiltro ? 'Ningun registro coincide con el filtro.'
                       : 'Aun no hay ' . e(strtolower($cfg['titulo'])) . '. Promueve alguno desde el pool de la Camara o crea uno.' ?>
      </td></tr>
    <?php endif; ?>
    <?php foreach ($clientes as $c):
      $vencido = $c['proximo_seguimiento'] && $c['proximo_seguimiento'] < date('Y-m-d')
                 && $c['estado'] !== $cfg['exito'] && $c['estado'] !== $cfg['descarte']; ?>
      <tr>
        <td>
          <a href="<?= e($cfg['detalle']) ?>?id=<?= (int)$c['id'] ?>"><strong><?= e($c['razon_social']) ?></strong></a>
          <?php if ($c['correo']): ?><br><small class="muted"><?= e($c['correo']) ?></small><?php endif; ?>
        </td>
        <td><span class="badge"><?= $c['tipo_cliente'] === 'natural' ? 'Natural' : 'Juridica' ?></span></td>
        <td><?= e(trim(($c['municipio'] ?: '') . ($c['departamento'] ? ', ' . $c['departamento'] : ''), ', ')) ?: '—' ?></td>
        <td><?= (int)$c['n_vinculos'] ? (int)$c['n_vinculos'] : '<span class="muted">—</span>' ?></td>
        <td>
          <?php if ($c['proximo_seguimiento']): ?>
            <span class="<?= $vencido ? 'txt-riesgo' : 'muted' ?>"><?= e(date('d/m/Y', strtotime($c['proximo_seguimiento']))) ?></span>
          <?php else: ?><span class="muted">—</span><?php endif; ?>
        </td>
        <td>
          <?php if ($puedeEditar): ?>
            <form method="post" class="inline js-estado">
              <?= csrfField() ?><input type="hidden" name="op" value="estado">
              <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
              <select name="estado" class="estado-sel" autocomplete="off"
                      data-orig="<?= e($c['estado']) ?>" style="border-color:<?= estadoClienteColor($c['estado']) ?>">
                <?php foreach ($estados as $k => [$txt, $col]): ?>
                  <option value="<?= $k ?>" <?= $c['estado'] === $k ? 'selected' : '' ?>><?= e($txt) ?></option>
                <?php endforeach; ?>
              </select>
            </form>
          <?php else: ?>
            <span class="tag" style="background:<?= estadoClienteColor($c['estado']) ?>;color:#fff">
              <?= e(estadoClienteLabel($c['estado'])) ?></span>
          <?php endif; ?>
        </td>
        <td class="acciones">
          <a href="<?= e($cfg['detalle']) ?>?id=<?= (int)$c['id'] ?>" class="btn btn--ghost btn--xs">Abrir</a>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>

<?php if ($puedeEditar): ?>
<div class="modal" id="cliModal" hidden>
  <div class="modal__card modal__card--sm">
    <h2>Nuevo <?= e($cfg['singular']) ?></h2>
    <p class="muted">Para un <?= e($cfg['singular']) ?> que no viene de la Camara (referido, directo, etc.).</p>
    <form method="post" class="form">
      <?= csrfField() ?>
      <input type="hidden" name="op" value="crear">
      <label class="field"><span>Nombre / Razon social *</span>
        <input type="text" name="razon_social" required autocomplete="off"></label>
      <div class="grid-2">
        <label class="field"><span>Tipo</span>
          <select name="tipo_cliente">
            <option value="juridica">Persona juridica</option>
            <option value="natural">Persona natural</option>
          </select></label>
        <label class="field"><span>Estado inicial</span>
          <select name="estado">
            <?php foreach ($estados as $k => [$txt, $c]): ?>
              <option value="<?= $k ?>"><?= e($txt) ?></option>
            <?php endforeach; ?>
          </select></label>
        <label class="field"><span>Tipo de ID</span>
          <input type="text" name="tipo_identificacion" placeholder="NIT / CC" autocomplete="off"></label>
        <label class="field"><span>Numero de ID</span>
          <input type="text" name="numero_identificacion" autocomplete="off"></label>
        <label class="field"><span>Contacto</span>
          <input type="text" name="contacto" placeholder="Persona" autocomplete="off"></label>
        <label class="field"><span>Telefono</span>
          <input type="text" name="telefono" autocomplete="off"></label>
        <label class="field"><span>Correo</span>
          <input type="email" name="correo" autocomplete="off"></label>
        <label class="field"><span>Departamento</span>
          <input type="text" name="departamento" autocomplete="off"></label>
        <label class="field"><span>Municipio</span>
          <input type="text" name="municipio" autocomplete="off"></label>
      </div>
      <div class="modal__acciones">
        <span style="flex:1"></span>
        <button type="button" class="btn btn--ghost" id="cliCancel">Cancelar</button>
        <button type="submit" class="btn btn--primary">Crear <?= e($cfg['singular']) ?></button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  const m = document.getElementById('cliModal');
  if (m) {
    const abrir = () => { m.hidden = false; document.body.style.overflow = 'hidden'; m.querySelector('input[name="razon_social"]').focus(); };
    const cerrar = () => { m.hidden = true; document.body.style.overflow = ''; };
    document.getElementById('btnNuevoCli')?.addEventListener('click', abrir);
    document.getElementById('cliCancel').addEventListener('click', cerrar);
    m.addEventListener('click', (e) => { if (e.target === m) cerrar(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !m.hidden) cerrar(); });
  }
  // Cambiar el estado desde el <select> envia el formulario al momento.
  // OJO: solo si el cambio lo hizo el usuario de verdad. Chrome puede
  // autorrellenar el <select> al cargar/volver (bfcache) y disparar 'change'
  // por su cuenta; sin esta guarda, con solo abrir la lista se cambiaria el
  // estado de un registro sin querer. Marcamos interaccion real con pointer/teclado.
  document.querySelectorAll('.js-estado .estado-sel').forEach((s) => {
    let userToco = false;
    ['pointerdown', 'keydown'].forEach((ev) => s.addEventListener(ev, () => { userToco = true; }));
    s.addEventListener('change', (e) => {
      if (!userToco || e.target.value === e.target.dataset.orig) return;
      e.target.form.submit();
    });
  });
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/layout_footer.php'; ?>
