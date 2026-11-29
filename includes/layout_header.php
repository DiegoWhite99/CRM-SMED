<?php
/**
 * Cabecera y menu de navegacion  ·  CRM SMED
 * Espera la variable $titulo opcional antes de incluirlo.
 */
$u = usuarioActual();
$pagina = basename($_SERVER['PHP_SELF']);
$tituloPagina = $titulo ?? 'CRM SMED';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($tituloPagina) ?> · SMED Technology</title>

  <link rel="icon" type="image/x-icon" href="assets/img/icons/SmedOfficial.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">

  <?php // Se aplica el tema ANTES de pintar: si no, se ve un destello blanco al cargar. ?>
  <script>
    (function () {
      var t = localStorage.getItem('tema');
      if (!t) t = matchMedia('(prefers-color-scheme: dark)').matches ? 'oscuro' : 'claro';
      if (t === 'oscuro') document.documentElement.dataset.tema = 'oscuro';
    })();
  </script>

  <?php // ?v=<fecha del archivo>: obliga al navegador a recargar el CSS cuando cambia ?>
  <link rel="stylesheet" href="assets/css/app.css?v=<?= @filemtime(__DIR__ . '/../assets/css/app.css') ?: time() ?>">
</head>
<body>
<header class="topbar">
  <a class="topbar__brand" href="index.php">
    <img src="assets/img/logo-nav.png" alt="SMED Technology" class="topbar__logo" width="44" height="44">
    <span class="topbar__nombre">
      <span class="logo">SMED TECHNOLOGY</span>
      <span class="logo__sub">Plataforma CRM</span>
    </span>
  </a>

  <?php if ($u): ?>
  <nav class="sidebar" id="mainNav">
    <span class="sidebar__tit">Menú</span>
<?php $enDocs = in_array($pagina, ['cotizaciones.php','cotizacion_form.php','cotizacion_ver.php'], true);
      $esOrdenNav = ($_GET['tipo'] ?? '') === 'orden'; ?>
    <?php // El menu solo muestra lo que el usuario puede abrir. ?>
    <a href="index.php" class="<?= $pagina === 'index.php' ? 'is-active' : '' ?>">Inicio</a>

    <?php if (puede('cotizaciones')): ?>
      <a href="cotizaciones.php" class="<?= $enDocs && !$esOrdenNav ? 'is-active' : '' ?>">Cotizaciones</a>
      <a href="cotizaciones.php?tipo=orden" class="<?= $enDocs && $esOrdenNav ? 'is-active' : '' ?>">Orden de Pago</a>
    <?php endif; ?>

    <?php // Servicios y Productos comparten un solo hueco: dentro tienen su propio sub-menu.
          $enCatalogo = in_array($pagina, ['servicios.php', 'productos.php', 'catalogo_importar.php'], true); ?>
    <?php if (puede('catalogo')): ?>
      <a href="servicios.php" class="<?= $enCatalogo ? 'is-active' : '' ?>">Servicios y Productos</a>
    <?php endif; ?>

    <?php $enProy = in_array($pagina, ['proyectos.php', 'proyecto.php'], true); ?>
    <?php if (puede('proyectos')): ?>
      <a href="proyectos.php" class="<?= $enProy ? 'is-active' : '' ?>">Proyectos</a>
    <?php endif; ?>

    <?php $enCli = in_array($pagina, ['clientes.php', 'cliente.php'], true); ?>
    <?php if (puede('clientes')): ?>
      <a href="clientes.php" class="<?= $enCli ? 'is-active' : '' ?>">Clientes</a>
    <?php endif; ?>

    <?php $enProv = in_array($pagina, ['proveedores.php', 'proveedor.php'], true); ?>
    <?php if (puede('clientes')): ?>
      <a href="proveedores.php" class="<?= $enProv ? 'is-active' : '' ?>">Proveedores</a>
    <?php endif; ?>

    <?php if (puede('finanzas')): ?>
      <a href="finanzas.php" class="<?= in_array($pagina, ['finanzas.php', 'finanzas_informe.php'], true) ? 'is-active' : '' ?>">Control de Gastos</a>
    <?php endif; ?>

    <?php if (puede('sql') || puede('reportes') || puede('eventos')): ?>
      <a href="sql.php" class="<?= $pagina === 'sql.php' ? 'is-active' : '' ?>">SQL</a>
    <?php endif; ?>

    <?php if (puede('archivo')): ?>
      <a href="archivo.php" class="<?= $pagina === 'archivo.php' ? 'is-active' : '' ?>">Archivo</a>
    <?php endif; ?>

    <?php if (puede('usuarios')): ?>
      <a href="usuarios.php" class="<?= $pagina === 'usuarios.php' ? 'is-active' : '' ?>">Admin</a>
    <?php endif; ?>
    <span class="sidebar__ver">v<?= e(APP_VERSION) ?></span>
  </nav>
  <div class="sidebar__backdrop" id="navBackdrop" hidden></div>
  <div class="topbar__user">
    <button type="button" class="menu-btn" id="btnMenu" aria-expanded="false" aria-controls="mainNav"
            aria-label="Abrir menu" title="Menu">
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"
           stroke-linecap="round" aria-hidden="true">
        <path d="M3 6h18M3 12h18M3 18h18"/>
      </svg>
    </button>

    <button type="button" class="tema-btn" id="btnTema" title="Cambiar entre claro y oscuro" aria-label="Cambiar tema">
      <svg class="sol" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
           stroke-width="1.9" stroke-linecap="round" aria-hidden="true">
        <circle cx="12" cy="12" r="4.2"/>
        <path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M19.1 4.9l-1.4 1.4M6.3 17.7l-1.4 1.4"/>
      </svg>
      <svg class="luna" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
           stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>
      </svg>
    </button>

    <?php
    // Campanita: clientes en mora o que renuevan en 30 dias. Visible en todo el CRM.
    $avisosNav = [];
    try { $avisosNav = avisosSuscripciones(30); } catch (Throwable $e) { /* BD sin migrar */ }
    $nMora = count(array_filter($avisosNav, fn($a) => $a['estado'] === 'moroso'));

    // v2: alertas del sistema (no se descartan: requieren una accion).
    //  - eliminaciones programadas del archivo (aprobar o revisar)
    //  - gastos fijos por pagar (vencidos o en <= 3 dias)
    $alertasSis = [];
    if (puede('archivo') || tieneRol('admin')) {
        foreach (purgasVigentes() as $pg) {
            if ($pg['estado'] === 'pendiente') {
                $alertasSis[] = ['url' => 'archivo.php', 'urgente' => true, 'tit' => '🗑️ Eliminación programada',
                                 'txt' => textoPurga($pg) . ' Requiere aprobación.'];
            }
        }
    }
    if (puede('finanzas')) {
        foreach (alertasGastosFijos() as $gf) {
            $diasGf = (int)$gf['dias'];   // ojo: no usar $d, las paginas lo usan
            $alertasSis[] = ['url' => 'finanzas.php#fijos', 'urgente' => $diasGf < 0, 'tit' => '💸 ' . $gf['concepto'],
                             'txt' => money($gf['monto']) . ' · ' . ($diasGf < 0 ? 'vencido hace ' . abs($diasGf) . ' día(s)' : ($diasGf === 0 ? 'se paga HOY' : "se paga en $diasGf día(s)"))];
        }
    }
    $nAvisos = count($avisosNav) + count($alertasSis);
    $hayUrgente = $nMora || array_filter($alertasSis, fn($a) => $a['urgente']);
    ?>
    <div class="notif">
      <button type="button" class="notif__btn<?= $nAvisos ? ' has-avisos' : '' ?>" id="btnNotif"
              aria-label="Avisos" aria-expanded="false"
              title="<?= $nAvisos ? $nAvisos . ' aviso(s)' : 'Sin avisos' ?>">
        <svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.9"
             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
          <path d="M13.7 21a2 2 0 0 1-3.4 0"/>
        </svg>
        <?php if ($nAvisos): ?>
          <span class="notif__badge<?= $hayUrgente ? ' notif__badge--mora' : '' ?>" data-sis="<?= count($alertasSis) ?>"><?= $nAvisos ?></span>
        <?php endif; ?>
      </button>

      <div class="notif__panel" id="notifPanel" hidden>
        <header class="notif__cab">
          <strong>Avisos</strong>
          <?php if ($avisosNav): ?>
            <button type="button" class="notif__limpiar" id="btnNotifTodos">Borrar todos</button>
          <?php else: ?>
            <span class="muted">todo al dia</span>
          <?php endif; ?>
        </header>

        <?php if ($alertasSis): ?>
          <ul class="notif__lista notif__lista--sis">
            <?php foreach ($alertasSis as $al): ?>
              <li>
                <a href="<?= e($al['url']) ?>" class="notif__item">
                  <span class="notif__punto<?= $al['urgente'] ? ' es-mora' : '' ?>"></span>
                  <span class="notif__txt">
                    <strong><?= e($al['tit']) ?></strong>
                    <small class="notif__cuando<?= $al['urgente'] ? ' es-mora' : '' ?>"><?= e($al['txt']) ?></small>
                  </span>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <p class="notif__vacio" id="notifVacio"<?= $nAvisos ? ' hidden' : '' ?>>
          Sin avisos: nada vencido ni por aprobar. 👌
        </p>

        <?php if ($avisosNav): ?>
          <ul class="notif__lista" id="notifLista">
            <?php foreach ($avisosNav as $a):
              $moroso = $a['estado'] === 'moroso';
              $dias = $a['dias'] !== null ? (int)$a['dias'] : null; ?>
              <li data-aviso="<?= (int)$a['id'] ?>">
                <a href="proyecto.php?id=<?= (int)$a['proyecto_id'] ?>" class="notif__item">
                  <span class="notif__punto<?= $moroso ? ' es-mora' : '' ?>"></span>
                  <span class="notif__txt">
                    <strong><?= e($a['cliente_nombre']) ?></strong>
                    <small class="muted"><?= e(trim(($a['emoji'] ?? '') . ' ' . $a['proyecto'])) ?>
                      · <?= money($a['precio']) ?>/<?= e($a['periodicidad'] === 'anual' ? 'año' : 'mes') ?></small>
                    <small class="notif__cuando<?= $moroso ? ' es-mora' : '' ?>">
                      <?php if ($moroso): ?>En mora
                      <?php elseif ($dias !== null && $dias < 0): ?>Vencio hace <?= abs($dias) ?> dia(s)
                      <?php elseif ($dias !== null): ?>Renueva en <?= $dias ?> dia(s)
                      <?php else: ?>Sin fecha<?php endif; ?>
                    </small>
                  </span>
                </a>
                <button type="button" class="notif__x" data-borrar="<?= (int)$a['id'] ?>"
                        title="Descartar este aviso" aria-label="Descartar">&times;</button>
              </li>
            <?php endforeach; ?>
          </ul>
          <p class="notif__pie">Si la situacion cambia (p.ej. entra en mora), el aviso vuelve a salir.</p>
        <?php endif; ?>

        <input type="hidden" id="notifCsrf" value="<?= e(csrfToken()) ?>">
      </div>
    </div>

    <span class="user__name"><?= e($u['nombre']) ?></span>
    <span class="badge badge--rol"><?= e($u['rol']) ?></span>
    <a href="logout.php" class="btn btn--ghost btn--sm">Salir</a>
  </div>
  <?php endif; ?>
</header>

<script>
/* --- Tema claro / oscuro (se recuerda en el navegador) --------------- */
(function () {
  const btn = document.getElementById('btnTema');
  if (!btn) return;
  btn.addEventListener('click', () => {
    const oscuro = document.documentElement.dataset.tema === 'oscuro';
    if (oscuro) delete document.documentElement.dataset.tema;
    else document.documentElement.dataset.tema = 'oscuro';
    localStorage.setItem('tema', oscuro ? 'claro' : 'oscuro');
  });
})();

/* --- Menu lateral -----------------------------------------------------
   En escritorio la barra lateral esta SIEMPRE visible (CSS). El boton y
   este script solo actuan en movil, donde la barra entra como cajon. */
(function () {
  const btn = document.getElementById('btnMenu');
  const nav = document.getElementById('mainNav');
  const fondo = document.getElementById('navBackdrop');
  if (!btn || !nav) return;

  const cerrar = () => {
    nav.classList.remove('is-open');
    if (fondo) fondo.hidden = true;
    btn.setAttribute('aria-expanded', 'false');
  };
  const abrir = () => {
    nav.classList.add('is-open');
    if (fondo) fondo.hidden = false;
    btn.setAttribute('aria-expanded', 'true');
  };
  btn.addEventListener('click', (ev) => {
    ev.stopPropagation();
    nav.classList.contains('is-open') ? cerrar() : abrir();
  });
  fondo?.addEventListener('click', cerrar);
  nav.querySelectorAll('a').forEach((a) => a.addEventListener('click', cerrar));
  document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') cerrar(); });
})();

/* --- Campanita de avisos --------------------------------------------- */
(function () {
  const btn = document.getElementById('btnNotif');
  const panel = document.getElementById('notifPanel');
  if (!btn || !panel) return;

  const cerrar = () => { panel.hidden = true; btn.setAttribute('aria-expanded', 'false'); };
  btn.addEventListener('click', (ev) => {
    ev.stopPropagation();
    const abierto = !panel.hidden;
    panel.hidden = abierto;
    btn.setAttribute('aria-expanded', String(!abierto));
  });
  // Clic fuera o Escape: se cierra.
  document.addEventListener('click', (ev) => { if (!panel.contains(ev.target)) cerrar(); });
  document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') cerrar(); });

  /* --- Descartar avisos --------------------------------------------- */
  const lista = document.getElementById('notifLista');
  const vacio = document.getElementById('notifVacio');
  const badge = btn.querySelector('.notif__badge');
  const csrf  = document.getElementById('notifCsrf');

  function repintar(restantes) {
    restantes += parseInt(badge?.dataset.sis || '0', 10);   // las alertas del sistema no se descartan
    if (restantes > 0) {
      badge.textContent = restantes;
      // Si ya no queda nadie en mora, el contador deja de ser rojo.
      if (!panel.querySelector('.notif__punto.es-mora')) badge.classList.remove('notif__badge--mora');
    } else {
      badge?.remove();
      btn.classList.remove('has-avisos');
      lista?.remove();
      panel.querySelector('.notif__pie')?.remove();
      document.getElementById('btnNotifTodos')?.remove();
      vacio.hidden = false;
    }
  }

  async function descartar(id, todos) {
    const datos = new FormData();
    datos.append('_csrf', csrf.value);
    if (todos) datos.append('todos', '1'); else datos.append('id', id);

    try {
      const r = await fetch('aviso_ocultar.php', { method: 'POST', body: datos });
      const d = await r.json();
      if (!d.ok) return;
      if (todos) {
        lista?.querySelectorAll('li').forEach((li) => li.remove());
      } else {
        panel.querySelector(`li[data-aviso="${id}"]`)?.remove();
      }
      repintar(d.restantes);
    } catch (e) { /* sin conexion: no pasa nada, sigue el aviso */ }
  }

  panel.querySelectorAll('[data-borrar]').forEach((b) =>
    b.addEventListener('click', (ev) => {
      ev.preventDefault();
      ev.stopPropagation();   // no navegar al proyecto
      descartar(b.dataset.borrar, false);
    }));

  document.getElementById('btnNotifTodos')?.addEventListener('click', (ev) => {
    ev.stopPropagation();
    descartar(null, true);
  });
})();
</script>
<main class="container">
<?php foreach (tomarFlash() as $f): ?>
  <div class="flash flash--<?= e($f['tipo']) ?>"><?= e($f['msg']) ?></div>
<?php endforeach; ?>
