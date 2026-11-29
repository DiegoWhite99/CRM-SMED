<?php
/**
 * ARCHIVO  ·  CRM SMED (v2.0.0)
 * Todo lo "eliminado" vive aqui: se consulta y se restaura. A los 2 años de
 * archivado se programa su eliminacion definitiva (aviso 5 dias antes) y
 * solo se ejecuta si un admin la APRUEBA.
 */
require __DIR__ . '/includes/bootstrap.php';
requierePermiso('archivo');

$esAdmin = tieneRol('admin');
$ent = isset(ARCHIVABLES[$_GET['ent'] ?? '']) ? $_GET['ent'] : 'cotizacion';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    $op = $_POST['op'] ?? '';
    $entPost = isset(ARCHIVABLES[$_POST['ent'] ?? '']) ? $_POST['ent'] : $ent;

    if ($op === 'restaurar') {
        try {
            $ok = restaurar($entPost, (int)($_POST['id'] ?? 0));
            flash($ok ? 'Registro restaurado: ya aparece de nuevo en su lista.' : 'Ese registro ya no esta archivado.', $ok ? 'ok' : 'error');
        } catch (RuntimeException $e) {
            flash($e->getMessage(), 'error');
        } catch (PDOException $e) {
            flash('No se pudo restaurar: hay otro registro activo con el mismo nombre o codigo.', 'error');
        }
        redirect('archivo.php?ent=' . $entPost);
    }

    if ($op === 'aprobar') {
        if (!$esAdmin) { http_response_code(403); exit('Solo un administrador aprueba eliminaciones.'); }
        $n = aprobarPurga((int)($_POST['purga_id'] ?? 0));
        flash($n ? "Eliminacion aprobada: se eliminaron definitivamente $n registro(s) que ya cumplieron 2 años."
                 : 'Eliminacion aprobada. Se ejecutara sola el dia programado (cuando los registros cumplan 2 años).');
        redirect('archivo.php?ent=' . $entPost);
    }
}

$purgas = purgasVigentes();

/* Respaldo (Excel) de lo que cubre una purga, para revisarlo antes de aprobar. */
if (isset($_GET['respaldo'])) {
    require __DIR__ . '/includes/export.php';
    $pid = (int)$_GET['respaldo'];
    $p = current(array_filter($purgas, fn($x) => (int)$x['id'] === $pid));
    if (!$p) { flash('Esa eliminacion programada ya no existe.', 'error'); redirect('archivo.php'); }
    $filas = [];
    foreach (ARCHIVABLES as $e => $cfg) {
        $st = db()->prepare("SELECT id, {$cfg['resumen']} AS resumen, archivado_en FROM `{$cfg['tabla']}` WHERE "
            . ($cfg['filtro'] ? "({$cfg['filtro']}) AND " : '') . 'archivado_en IS NOT NULL AND archivado_en <= ? ORDER BY archivado_en');
        $st->execute([$p['corte']]);
        foreach ($st as $r) {
            $filas[] = [$cfg['titulo'], (int)$r['id'], (string)$r['resumen'], $r['archivado_en'],
                        date('Y-m-d', strtotime($r['archivado_en'] . ' +' . ARCHIVO_RETENCION_ANIOS . ' years'))];
        }
    }
    $_GET['export'] = 'xlsx';
    registrarLog('exportar', 'sistema', $pid, 'Respaldo de la eliminacion programada #' . $pid);
    despacharExport('respaldo_eliminacion_' . $pid, ['Tipo', 'ID', 'Registro', 'Archivado el', 'Se elimina desde'], $filas);
}

$q = trim($_GET['q'] ?? '');
$conteo = conteoArchivados();
$filas = archivados($ent, $q);

$titulo = 'Archivo';
require __DIR__ . '/includes/layout_header.php';
?>
<div class="page-head">
  <h1>Archivo <span class="muted">(<?= array_sum($conteo) ?>)</span></h1>
</div>
<p class="muted" style="margin-top:-.4rem">
  En el CRM <strong>nada se borra</strong>: lo que se "elimina" queda aquí y se puede <strong>restaurar</strong>.
  A los <strong><?= ARCHIVO_RETENCION_ANIOS ?> años</strong> de archivado se programa su eliminación definitiva,
  con aviso <?= ARCHIVO_AVISO_DIAS ?> días antes, y <strong>solo se ejecuta si un administrador la aprueba</strong>.
</p>

<?php if ($purgas): ?>
  <h2 class="bloque-tit">Eliminaciones programadas</h2>
  <?php foreach ($purgas as $p): $pend = $p['estado'] === 'pendiente'; ?>
    <div class="aviso-purga<?= $pend ? '' : ' aviso-purga--ok' ?>">
      <div>
        <strong><?= $pend ? '⚠️ Requiere aprobación' : '✅ Aprobada' ?></strong> — <?= e(textoPurga($p)) ?>
        <div class="muted" style="font-size:.85rem;margin-top:.25rem">
          <?php foreach ($p['rango']['por_entidad'] as $e => $n): ?>
            <span class="badge"><?= e(ARCHIVABLES[$e]['titulo']) ?>: <?= (int)$n ?></span>
          <?php endforeach; ?>
          <?php if (!$pend): ?>
            · Aprobada por <?= e($p['aprobado_nombre'] ?? '—') ?> el <?= e(date('d/m/Y H:i', strtotime($p['aprobado_en']))) ?>.
            Se ejecuta sola cuando cada registro cumple <?= ARCHIVO_RETENCION_ANIOS ?> años.
          <?php else: ?>
            · Si nadie aprueba, <strong>no se elimina nada</strong> y este aviso sigue activo.
          <?php endif; ?>
        </div>
      </div>
      <div class="acciones">
        <a href="archivo.php?respaldo=<?= (int)$p['id'] ?>" class="btn btn--ghost btn--sm">Descargar respaldo (Excel)</a>
        <?php if ($pend && $esAdmin): ?>
          <form method="post" class="inline"
                onsubmit="return confirm('¿Aprobar la eliminación DEFINITIVA de <?= (int)$p['rango']['total'] ?> registro(s) archivado(s)? Esto sí no se puede deshacer. Descarga antes el respaldo si lo necesitas.');">
            <?= csrfField() ?><input type="hidden" name="op" value="aprobar">
            <input type="hidden" name="purga_id" value="<?= (int)$p['id'] ?>">
            <input type="hidden" name="ent" value="<?= e($ent) ?>">
            <button class="btn btn--danger btn--sm">Aprobar eliminación</button>
          </form>
        <?php elseif ($pend): ?>
          <span class="muted">Solo un administrador puede aprobar.</span>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<nav class="subnav" style="flex-wrap:wrap">
  <?php foreach (ARCHIVABLES as $e => $cfg): ?>
    <a href="archivo.php?ent=<?= e($e) ?>" class="<?= $e === $ent ? 'is-active' : '' ?>">
      <?= e($cfg['titulo']) ?> <span class="muted">(<?= (int)$conteo[$e] ?>)</span></a>
  <?php endforeach; ?>
</nav>

<form method="get" class="filtros">
  <input type="hidden" name="ent" value="<?= e($ent) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar en <?= e(mb_strtolower(ARCHIVABLES[$ent]['titulo'])) ?> archivados...">
  <button class="btn btn--ghost btn--sm">Buscar</button>
  <?php if ($q !== ''): ?><a href="archivo.php?ent=<?= e($ent) ?>" class="btn btn--ghost btn--sm">Limpiar</a><?php endif; ?>
</form>

<div class="table-wrap">
<table class="table">
  <thead><tr><th>Registro</th><th>Archivado</th><th>Por</th><th>Se puede eliminar desde</th><th></th></tr></thead>
  <tbody>
    <?php if (!$filas): ?>
      <tr><td colspan="5" class="empty">No hay <?= e(mb_strtolower(ARCHIVABLES[$ent]['titulo'])) ?> archivados.</td></tr>
    <?php endif; ?>
    <?php foreach ($filas as $f):
      $vence = strtotime($f['archivado_en'] . ' +' . ARCHIVO_RETENCION_ANIOS . ' years');
      $url = ARCHIVABLES[$ent]['url']; ?>
      <tr>
        <td><?php if ($url): ?><a href="<?= e($url . (int)$f['id']) ?>"><?= e($f['resumen']) ?></a><?php else: ?><?= e($f['resumen']) ?><?php endif; ?></td>
        <td><?= e(date('d/m/Y H:i', strtotime($f['archivado_en']))) ?></td>
        <td><?= e($f['archivado_por_nombre'] ?? '—') ?></td>
        <td><?= e(date('d/m/Y', $vence)) ?> <small class="muted">(con aprobación)</small></td>
        <td class="acciones">
          <form method="post" class="inline">
            <?= csrfField() ?><input type="hidden" name="op" value="restaurar">
            <input type="hidden" name="ent" value="<?= e($ent) ?>">
            <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
            <button class="btn btn--ok btn--xs">↩ Restaurar</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
