<?php
/**
 * PROYECTOS  ·  CRM SMED
 * Las plataformas SaaS que SMED desarrolla y vende (Bakery, Sports...).
 * Grid con el estado de actividad de cada una, sus clientes y su MRR.
 */
require __DIR__ . '/includes/bootstrap.php';
requierePermiso('proyectos');

$puedeEditar = tieneRol('admin', 'gerencia');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    requireRol('admin', 'gerencia');
    $op = $_POST['op'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    // Crear el espacio de un proyecto nuevo a partir de su link.
    if ($op === 'crear') {
        $nombre = trim($_POST['nombre'] ?? '');
        $url    = trim($_POST['url'] ?? '');
        $desc   = trim($_POST['descripcion'] ?? '');
        $emoji  = trim($_POST['emoji'] ?? '') ?: '🚀';
        $estado = in_array($_POST['estado'] ?? '', ['produccion','beta','desarrollo','pausado'], true)
                    ? $_POST['estado'] : 'desarrollo';

        if ($nombre === '') {
            flash('Ponle un nombre al proyecto.', 'error');
            redirect('proyectos.php');
        }
        if ($url !== '' && !filter_var($url, FILTER_VALIDATE_URL)) {
            flash('El link no es una URL valida (ej. https://algo.smedtech.com.co).', 'error');
            redirect('proyectos.php');
        }

        try {
            db()->prepare(
                'INSERT INTO proyectos (nombre, descripcion, url, emoji, estado, orden)
                 VALUES (?,?,?,?,?, (SELECT IFNULL(MAX(o.orden),0)+1 FROM (SELECT orden FROM proyectos) o))'
            )->execute([$nombre, $desc ?: null, $url ?: null, $emoji, $estado]);
            $nuevo = (int)db()->lastInsertId();

            // Primer chequeo de actividad, para que la tarjeta nazca informada.
            if ($url !== '') {
                [$ok, $codigo, $ms] = pingUrl($url);
                guardarPing($nuevo, $ok, $codigo, $ms);
            }

            registrarLog('crear', 'proyecto', $nuevo, $nombre . ($url ? " · $url" : ''));
            flash("Proyecto \"$nombre\" creado.");
        } catch (PDOException $e) {
            flash($e->getCode() === '23000' ? 'Ya existe un proyecto con ese nombre.' : 'Error al crear el proyecto.', 'error');
        }
        redirect('proyectos.php');
    }

    // Comprobar el estado de todas las plataformas ahora mismo.
    if ($op === 'ping') {
        $n = refrescarPings(true);
        flash("Estado comprobado en $n plataforma(s).");
        redirect('proyectos.php');
    }

    if ($op === 'eliminar') {
        requireRol('admin');
        $st = db()->prepare('SELECT nombre FROM proyectos WHERE id=?');
        $st->execute([$id]);
        $nom = (string)$st->fetchColumn();

        $stC = db()->prepare('SELECT COUNT(*) FROM suscripciones WHERE proyecto_id=? AND archivado_en IS NULL');
        $stC->execute([$id]);
        $nClientes = (int)$stC->fetchColumn();

        // v2: se ARCHIVA (junto con sus clientes). Se restaura desde Archivo.
        archivar('proyecto', [$id], $nom . ($nClientes ? " (y sus $nClientes cliente(s))" : ''));
        flash("Proyecto \"$nom\" archivado" . ($nClientes ? " con sus $nClientes cliente(s)" : '') . '. Se puede restaurar desde Archivo.');
        redirect('proyectos.php');
    }
}

// Estado de actividad: se refresca solo si la cache caduco (5 min).
refrescarPings();

$proyectos = proyectosConCifras();
$r = resumenGeneral();   // cifras del dashboard

$badgeEstado = [
    'produccion' => 'tag--fijo',
    'beta'       => 'tag--requerimientos',
    'desarrollo' => 'tag--variable',
    'pausado'    => 'tag--rechazada',
];

$titulo = 'Proyectos';
require __DIR__ . '/includes/layout_header.php';
?>
<div class="page-head">
  <h1>Proyectos <span class="muted">(<?= count($proyectos) ?>)</span></h1>
  <div class="acciones">
    <?php if ($puedeEditar): ?>
      <form method="post" class="inline">
        <?= csrfField() ?><input type="hidden" name="op" value="ping">
        <button class="btn btn--ghost btn--sm">Comprobar estado ahora</button>
      </form>
      <button type="button" class="btn btn--primary btn--sm" id="btnNuevoProy">+ Nuevo proyecto</button>
    <?php endif; ?>
  </div>
</div>

<?php // ============================ DASHBOARD ============================ ?>
<section class="dash">
  <?php // -- Lo primero: el dinero -- ?>
  <div class="dash__dinero">
    <div class="dash__hero">
      <span class="dash__lbl">Ingreso al mes</span>
      <span class="dash__num"><?= money($r['mrr']) ?></span>
      <span class="dash__sub">de <?= $r['activos'] ?> cliente(s) que pagan</span>
    </div>

    <div class="dash__hero dash__hero--sec">
      <span class="dash__lbl">Proyeccion al año</span>
      <span class="dash__num"><?= money($r['arr']) ?></span>
      <span class="dash__sub">si todo sigue igual (12 meses)</span>
    </div>

    <div class="dash__hero dash__hero--sec">
      <span class="dash__lbl">Podrias ganar</span>
      <span class="dash__num dash__num--pot">+<?= money($r['potencial']) ?></span>
      <span class="dash__sub">al mes, si cierras las <?= $r['negociacion'] ?> negociacion(es)</span>
    </div>

    <?php if ($r['en_riesgo'] > 0): ?>
      <div class="dash__hero dash__hero--sec">
        <span class="dash__lbl">No estas cobrando</span>
        <span class="dash__num dash__num--riesgo">−<?= money($r['en_riesgo']) ?></span>
        <span class="dash__sub">al mes · <?= $r['morosos'] ?> cliente(s) en mora</span>
      </div>
    <?php endif; ?>
  </div>

  <?php // -- Cuantas cosas hay -- ?>
  <div class="dash__conteos">
    <div class="dash__box">
      <span class="dash__box-num"><?= $r['proyectos'] ?></span>
      <span class="dash__box-lbl">Plataformas</span>
      <span class="dash__box-sub"><?= $r['en_produccion'] ?> en produccion ·
        <?= $r['publicados'] ?> publicada(s)
        <?php if ($r['caidos']): ?>
          · <strong style="color:#d83a3a"><?= $r['caidos'] ?> caida(s)</strong>
        <?php endif; ?>
      </span>
    </div>

    <div class="dash__box">
      <span class="dash__box-num"><?= $r['clientes'] ?></span>
      <span class="dash__box-lbl">Clientes en total</span>
      <span class="dash__box-sub"><?= $r['activos'] ?> pagando ·
        <?= $r['negociacion'] ?> negociando · <?= $r['prueba'] ?> en prueba</span>
    </div>

    <div class="dash__box">
      <span class="dash__box-num"><?= $r['act_b2b'] + $r['neg_b2b'] ?></span>
      <span class="dash__box-lbl">Empresas (B2B)</span>
      <span class="dash__box-sub"><?= $r['act_b2b'] ?> activa(s) ·
        <?= $r['neg_b2b'] ?> en negociacion</span>
    </div>

    <div class="dash__box">
      <span class="dash__box-num"><?= $r['act_b2c'] + $r['neg_b2c'] ?></span>
      <span class="dash__box-lbl">Personas (B2C)</span>
      <span class="dash__box-sub"><?= $r['act_b2c'] ?> activa(s) ·
        <?= $r['neg_b2c'] ?> en negociacion</span>
    </div>
  </div>

  <?php // -- El embudo: en que punto esta cada cliente -- ?>
  <?php if ($r['clientes'] > 0): ?>
    <div class="dash__embudo">
      <span class="dash__lbl">En que punto esta cada cliente</span>
      <div class="embudo">
        <?php
        $fases = [
            ['negociacion', 'En negociacion', $r['negociacion'], '#1769e0'],
            ['prueba',      'En prueba',      $r['prueba'],      '#d98a00'],
            ['activo',      'Pagando',        $r['activos'],     '#1f9d57'],
            ['moroso',      'En mora',        $r['morosos'],     '#d83a3a'],
            ['cancelado',   'Cancelados',     $r['cancelados'],  '#8a93a2'],
        ];
        foreach ($fases as [$k, $txt, $n, $color]):
            $pct = $r['clientes'] > 0 ? round($n / $r['clientes'] * 100) : 0; ?>
          <div class="embudo__f" style="flex:<?= max($n, 0.35) ?>" title="<?= e("$txt: $n cliente(s)") ?>">
            <span class="embudo__barra" style="background:<?= $color ?>"></span>
            <span class="embudo__n"><?= $n ?></span>
            <span class="embudo__t"><?= e($txt) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</section>

<h2 class="bloque-tit">Plataformas</h2>

<div class="proy-grid">
  <?php foreach ($proyectos as $p): ?>
    <article class="proy">
      <header class="proy__cab">
        <span class="proy__emoji"><?= e($p['emoji'] ?: '🚀') ?></span>
        <div class="proy__id">
          <h2><?= e($p['nombre']) ?></h2>
          <?php if ($p['url']): ?>
            <a href="<?= e($p['url']) ?>" target="_blank" rel="noopener" class="proy__url">
              <?= e(preg_replace('~^https?://~', '', rtrim($p['url'], '/'))) ?> ↗</a>
          <?php else: ?>
            <span class="muted proy__url">sin publicar</span>
          <?php endif; ?>
        </div>
        <?php // Estado de actividad: punto + TEXTO (nunca solo color) ?>
        <?php if (!$p['url']): ?>
          <span class="estado estado--na"><span class="dot"></span>Sin URL</span>
        <?php elseif ($p['ping_ok'] === null): ?>
          <span class="estado estado--na"><span class="dot"></span>Sin comprobar</span>
        <?php elseif ($p['ping_ok']): ?>
          <span class="estado estado--on" title="HTTP <?= (int)$p['ping_codigo'] ?> · <?= e(date('d/m H:i', strtotime($p['ping_en']))) ?>">
            <span class="dot"></span>En linea <span class="muted"><?= (int)$p['ping_ms'] ?>ms</span></span>
        <?php else: ?>
          <span class="estado estado--off" title="HTTP <?= (int)$p['ping_codigo'] ?> · <?= e(date('d/m H:i', strtotime($p['ping_en']))) ?>">
            <span class="dot"></span>Caida</span>
        <?php endif; ?>
      </header>

      <p class="proy__desc"><?= e($p['descripcion'] ?: '—') ?></p>

      <div class="proy__cifras">
        <div>
          <span class="proy__num"><?= (int)$p['n_activos'] ?></span>
          <span class="muted">cliente(s)</span>
          <?php if ($p['n_activos'] > 0): ?>
            <small class="muted"><?= (int)$p['n_b2b'] ?> B2B · <?= (int)$p['n_b2c'] ?> B2C</small>
          <?php endif; ?>
        </div>
        <div class="proy__mrr">
          <span class="proy__num"><?= money($p['mrr']) ?></span>
          <span class="muted">al mes</span>
        </div>
      </div>

      <footer class="proy__pie">
        <span class="tag <?= $badgeEstado[$p['estado']] ?? '' ?>"><?= e(estadoProyectoLabel($p['estado'])) ?></span>
        <div class="acciones">
          <a href="proyecto.php?id=<?= (int)$p['id'] ?>" class="btn btn--ghost btn--xs">Clientes &rarr;</a>
          <?php if (tieneRol('admin')): ?>
            <form method="post" class="inline"
                  onsubmit="return confirm('¿Archivar <?= e($p['nombre']) ?> y sus clientes? Se puede restaurar desde Archivo.');">
              <?= csrfField() ?><input type="hidden" name="op" value="eliminar">
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <button class="btn btn--danger btn--xs">Archivar</button>
            </form>
          <?php endif; ?>
        </div>
      </footer>
    </article>
  <?php endforeach; ?>

  <?php if ($puedeEditar): ?>
    <button type="button" class="proy proy--add" id="btnNuevoProy2">
      <span class="proy__mas">+</span>
      <strong>Nuevo proyecto</strong>
      <span class="muted">Pon el nombre y el link, y se crea su espacio</span>
    </button>
  <?php endif; ?>
</div>

<?php if ($puedeEditar): ?>
<div class="modal" id="proyModal" hidden>
  <div class="modal__card modal__card--sm">
    <h2>Nuevo proyecto</h2>
    <p class="muted">Se crea su espacio y se comprueba el estado de la URL al momento.</p>
    <form method="post" class="form">
      <?= csrfField() ?>
      <input type="hidden" name="op" value="crear">
      <div class="grid-2">
        <label class="field"><span>Nombre *</span>
          <input type="text" name="nombre" required placeholder="Ej: SMED Academy" autocomplete="off"></label>
        <label class="field"><span>Icono</span>
          <input type="text" name="emoji" maxlength="4" placeholder="🎓" autocomplete="off"></label>
      </div>
      <label class="field"><span>Link de la plataforma</span>
        <input type="url" name="url" placeholder="https://academy.smedtech.com.co/" autocomplete="off">
        <small class="hint">Dejalo vacio si aun no esta publicada.</small></label>
      <label class="field"><span>Descripcion</span>
        <input type="text" name="descripcion" placeholder="Que hace la plataforma"></label>
      <label class="field"><span>Estado</span>
        <select name="estado">
          <option value="desarrollo">En desarrollo</option>
          <option value="beta">Beta</option>
          <option value="produccion">Produccion</option>
          <option value="pausado">Pausado</option>
        </select></label>
      <div class="modal__acciones">
        <span style="flex:1"></span>
        <button type="button" class="btn btn--ghost" id="proyCancel">Cancelar</button>
        <button type="submit" class="btn btn--primary">Crear proyecto</button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  const m = document.getElementById('proyModal');
  const abrir = () => { m.hidden = false; document.body.style.overflow = 'hidden'; m.querySelector('input[name="nombre"]').focus(); };
  const cerrar = () => { m.hidden = true; document.body.style.overflow = ''; };
  document.getElementById('btnNuevoProy')?.addEventListener('click', abrir);
  document.getElementById('btnNuevoProy2')?.addEventListener('click', abrir);
  document.getElementById('proyCancel').addEventListener('click', cerrar);
  m.addEventListener('click', (e) => { if (e.target === m) cerrar(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !m.hidden) cerrar(); });
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
