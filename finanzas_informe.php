<?php
/**
 * INFORME MENSUAL de Control de Gastos  ·  CRM SMED (v2.0.0)
 * Graficas y reportes por mes: KPIs vs mes anterior, ingresos vs egresos
 * (12 meses), egresos por categoria, fijos vs variables, gastos fijos,
 * top gastos, cobros y cartera pendiente, y el ultimo analisis del agente.
 *   ?mes=YYYY-MM   ·   &pdf=1 descarga PDF   ·   &export=xlsx|csv movimientos
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/agente.php';
requierePermiso('finanzas');

$mes = mesValido($_GET['mes'] ?? null);
$d = datosInforme($mes);
$r = $d['resumen'];
$rep = agenteUltimoReporte($mes);
$ini = $mes . '-01';
$mesPrev = date('Y-m', strtotime($ini . ' -1 month'));
$mesNext = date('Y-m', strtotime($ini . ' +1 month'));

/* ---- Excel / CSV: todos los movimientos del mes + ordenes cobradas ---- */
if (in_array($_GET['export'] ?? '', ['csv', 'xlsx'], true)) {
    require __DIR__ . '/includes/export.php';
    $st = db()->prepare("SELECT * FROM movimientos WHERE archivado_en IS NULL AND fecha BETWEEN ? AND ? ORDER BY fecha");
    $st->execute([$ini, date('Y-m-t', strtotime($ini))]);
    $filas = [];
    foreach ($st as $m) {
        $filas[] = [$m['fecha'], ucfirst($m['tipo']), $m['tipo'] === 'egreso' ? ucfirst($m['naturaleza']) : '',
                    categoriaLabel($m['categoria']), $m['concepto'], (int)($m['tipo'] === 'egreso' ? -$m['monto'] : $m['monto'])];
    }
    foreach ($d['cobradas'] as $o) {
        $filas[] = [$o['fecha_pago'], 'Ingreso', '', 'Orden de pago cobrada', ($o['numero'] ?: '') . ' · ' . $o['cliente_nombre'], (int)$o['total']];
    }
    usort($filas, fn($a, $b) => strcmp($a[0], $b[0]));
    despacharExport('informe_finanzas_' . $mes, ['Fecha', 'Tipo', 'Fijo/Variable', 'Categoria', 'Concepto', 'Monto'], $filas);
}

$maxSerie = max(1, ...array_map(fn($s) => max($s['base'], $s['egresos']), $d['serie']));
$maxCat = max(1, ...array_values($r['egresos_por_cat'] ?: [0]));
$totEg = max(1, $r['egresos']);
$pctFijo = round($r['egresos_fijos'] / $totEg * 100);
$coloresCat = ['#1769e0', '#d98a00', '#7a3fd0', '#1f9d57', '#d83a3a', '#0ea5a5', '#8a5a00', '#c026d3', '#64748b', '#0f4aa8'];

/** "▲ 12,5%" con color segun si subir es bueno o malo. */
function varTxt(?float $v, bool $subirEsBueno): string
{
    if ($v === null) return '<span class="muted">sin mes anterior</span>';
    if ($v == 0.0) return '<span class="muted">= igual</span>';
    $sube = $v > 0;
    $cls = $sube ? ($subirEsBueno ? 'var--sube-bien' : 'var--sube') : ($subirEsBueno ? 'var--baja-mal' : 'var--baja');
    return '<span class="' . $cls . '">' . ($sube ? '▲ ' : '▼ ') . number_format(abs($v), 1, ',', '.') . '% vs mes anterior</span>';
}

/* ===================================================================== *
 *  PDF (Dompdf no entiende flex ni gradientes: plantilla con tablas)
 * ===================================================================== */
if (isset($_GET['pdf'])) {
    require_once __DIR__ . '/lib/dompdf/autoload.inc.php';
    require_once __DIR__ . '/includes/export.php';
    $logo = __DIR__ . '/assets/img/logo-smed.png';
    $logoSrc = is_file($logo) ? 'data:image/png;base64,' . base64_encode((string)file_get_contents($logo)) : '';
    $barra = fn(float $v, float $max, string $color) => '<div style="background:#eef1f6;height:9px;width:100%">'
        . ($v > 0 ? '<div style="background:' . $color . ';height:9px;width:' . max(1, round($v / $max * 100)) . '%"></div>' : '') . '</div>';
    // Las fuentes del PDF no traen emojis: se quitan de las etiquetas.
    $sinEmoji = fn(string $t) => trim(preg_replace('/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', '', $t));
    ob_start(); ?>
<html><head><meta charset="UTF-8"><style>
  @page { margin: 26px 30px; }
  body { font-family: 'DejaVu Sans', Helvetica, sans-serif; font-size: 9px; color: #1d2433; }
  h1 { font-size: 17px; margin: 0; color: #0f3d91; } h2 { font-size: 12px; color: #0f3d91; margin: 14px 0 6px; border-bottom: 1px solid #dfe5ee; padding-bottom: 3px; }
  .cab { border-bottom: 2px solid #1769e0; padding-bottom: 6px; margin-bottom: 10px; } .cab img { height: 36px; float: left; margin-right: 10px; }
  table { width: 100%; border-collapse: collapse; } td, th { padding: 3px 5px; text-align: left; vertical-align: middle; }
  th { background: #0f3d91; color: #fff; font-size: 8.5px; } .t td { border-bottom: 1px solid #e4e7ec; }
  .kpi td { border: 1px solid #dfe5ee; padding: 7px; width: 25%; } .kpi b { font-size: 14px; display: block; }
  .num { text-align: right; } .muted { color: #667085; } .ok { color: #1f9d57; } .mal { color: #d83a3a; }
  .ia { background: #f3f7fe; border-left: 3px solid #1769e0; padding: 6px 10px; } .ia h3 { font-size: 10.5px; color: #1769e0; margin: 6px 0 2px; } .ia p, .ia li { margin: 2px 0; }
</style></head><body>
  <div class="cab"><?php if ($logoSrc): ?><img src="<?= $logoSrc ?>"><?php endif; ?>
    <h1>Informe financiero · <?= e($d['mes_label']) ?></h1>
    <div class="muted">SMED Technology · Control de Gastos · generado el <?= date('d/m/Y H:i') ?></div><div style="clear:both"></div></div>

  <table class="kpi"><tr>
    <td>Base (ingresos reales)<b class="ok"><?= money($r['base']) ?></b><span class="muted"><?= strip_tags(varTxt($d['var_base'], true)) ?></span></td>
    <td>Egresos<b class="mal"><?= money($r['egresos']) ?></b><span class="muted"><?= strip_tags(varTxt($d['var_egresos'], false)) ?></span></td>
    <td>Balance<b class="<?= $r['balance'] >= 0 ? 'ok' : 'mal' ?>"><?= money($r['balance']) ?></b><span class="muted">base − egresos</span></td>
    <td>Por cobrar<b><?= money($r['proyeccion']) ?></b><span class="muted"><?= $r['proyeccion_n'] ?> orden(es) pendientes</span></td>
  </tr></table>

  <h2>Ingresos vs egresos · últimos 12 meses</h2>
  <table class="t"><tr><th>Mes</th><th class="num">Base</th><th style="width:28%"></th><th class="num">Egresos</th><th style="width:28%"></th><th class="num">Balance</th></tr>
    <?php foreach ($d['serie'] as $s): ?>
      <tr><td><?= e($s['etiqueta']) ?></td><td class="num"><?= money($s['base']) ?></td><td><?= $barra($s['base'], $maxSerie, '#1f9d57') ?></td>
        <td class="num"><?= money($s['egresos']) ?></td><td><?= $barra($s['egresos'], $maxSerie, '#d98a00') ?></td>
        <td class="num <?= $s['balance'] >= 0 ? 'ok' : 'mal' ?>"><?= money($s['balance']) ?></td></tr>
    <?php endforeach; ?>
  </table>

  <table><tr><td style="width:50%;vertical-align:top;padding-right:10px">
    <h2>Egresos por categoría</h2>
    <table class="t"><?php foreach ($r['egresos_por_cat'] as $c => $v): ?>
      <tr><td style="width:40%"><?= e($sinEmoji(categoriaLabel($c))) ?></td><td><?= $barra($v, $maxCat, '#d98a00') ?></td><td class="num"><?= money($v) ?></td></tr>
    <?php endforeach; if (!$r['egresos_por_cat']): ?><tr><td class="muted">Sin egresos.</td></tr><?php endif; ?></table>
  </td><td style="width:50%;vertical-align:top">
    <h2>Fijos vs variables</h2>
    <table class="t">
      <tr><td>Fijos</td><td><?= $barra($r['egresos_fijos'], $totEg, '#7a3fd0') ?></td><td class="num"><?= money($r['egresos_fijos']) ?> (<?= $pctFijo ?>%)</td></tr>
      <tr><td>Variables</td><td><?= $barra($r['egresos_variables'], $totEg, '#d98a00') ?></td><td class="num"><?= money($r['egresos_variables']) ?> (<?= 100 - $pctFijo ?>%)</td></tr>
    </table>
  </td></tr></table>

  <h2>Gastos fijos</h2>
  <table class="t"><tr><th>Concepto</th><th>Categoría</th><th class="num">Monto</th><th>Vence</th><th>Estado</th></tr>
    <?php foreach ($d['fijos'] as $g): ?>
      <tr><td><?= e($g['concepto']) ?></td><td><?= e($sinEmoji(categoriaLabel($g['categoria']))) ?></td><td class="num"><?= money($g['monto']) ?></td>
        <td><?= $g['aplica'] ? e(date('d/m/Y', strtotime($g['vence']))) : '—' ?></td>
        <td><?= !$g['activo'] ? 'Pausado' : (!$g['aplica'] ? 'No aplica' : ($g['pagado'] ? 'Pagado ' . money($g['pagado']) : '<span class="mal">Pendiente</span>')) ?></td></tr>
    <?php endforeach; if (!$d['fijos']): ?><tr><td class="muted" colspan="5">Sin gastos fijos.</td></tr><?php endif; ?></table>

  <h2>Top 10 gastos del mes</h2>
  <table class="t"><tr><th>Fecha</th><th>Concepto</th><th>Categoría</th><th>Tipo</th><th class="num">Monto</th></tr>
    <?php foreach ($d['top_gastos'] as $m): ?>
      <tr><td><?= e(date('d/m', strtotime($m['fecha']))) ?></td><td><?= e($m['concepto']) ?></td><td><?= e($sinEmoji(categoriaLabel($m['categoria']))) ?></td><td><?= e($m['naturaleza']) ?></td><td class="num"><?= money($m['monto']) ?></td></tr>
    <?php endforeach; if (!$d['top_gastos']): ?><tr><td class="muted" colspan="5">Sin egresos.</td></tr><?php endif; ?></table>

  <h2>Órdenes de pago pendientes (cartera)</h2>
  <table class="t"><tr><th>Orden</th><th>Cliente</th><th>Emitida</th><th class="num">Días</th><th class="num">Total</th></tr>
    <?php foreach ($d['pendientes'] as $o): ?>
      <tr><td><?= e($o['numero']) ?></td><td><?= e($o['cliente_nombre']) ?></td><td><?= e(date('d/m/Y', strtotime($o['fecha']))) ?></td><td class="num"><?= (int)$o['dias'] ?></td><td class="num"><?= money($o['total']) ?></td></tr>
    <?php endforeach; if (!$d['pendientes']): ?><tr><td class="muted" colspan="5">Sin cartera pendiente.</td></tr><?php endif; ?></table>

  <?php if ($rep): ?>
    <h2>Análisis del asesor financiero (IA)</h2>
    <div class="ia"><?= mdSeguro($rep['respuesta']) ?></div>
  <?php endif; ?>
</body></html>
<?php
    $html = ob_get_clean();
    $opt = new \Dompdf\Options();
    $opt->set('isRemoteEnabled', false);
    $opt->set('defaultFont', 'Helvetica');
    $pdf = new \Dompdf\Dompdf($opt);
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4', 'portrait');
    $pdf->render();
    registrarLog('exportar', 'movimiento', null, "Informe financiero PDF ($mes)");
    $pdf->stream(nombreExport('informe_finanzas_' . $mes) . '.pdf', ['Attachment' => true]);
    exit;
}

$titulo = 'Informe ' . $d['mes_label'];
require __DIR__ . '/includes/layout_header.php';
?>
<div class="page-head">
  <h1>Informe financiero · <?= e($d['mes_label']) ?></h1>
  <div class="acciones">
    <a href="finanzas.php?mes=<?= e($mes) ?>" class="btn btn--ghost btn--sm">&larr; Control de Gastos</a>
    <a href="finanzas_informe.php?mes=<?= e($mes) ?>&pdf=1" class="btn btn--primary btn--sm">Descargar PDF</a>
    <a href="finanzas_informe.php?mes=<?= e($mes) ?>&export=xlsx" class="btn btn--ghost btn--sm">Excel</a>
    <button type="button" class="btn btn--ghost btn--sm" onclick="window.print()">Imprimir</button>
  </div>
</div>

<div class="mes-nav">
  <a class="btn btn--ghost btn--sm" href="finanzas_informe.php?mes=<?= $mesPrev ?>">&larr;</a>
  <form method="get" class="inline"><input type="month" name="mes" value="<?= e($mes) ?>" onchange="this.form.submit()"></form>
  <a class="btn btn--ghost btn--sm" href="finanzas_informe.php?mes=<?= $mesNext ?>">&rarr;</a>
</div>

<div class="inf-kpis">
  <div class="inf-kpi"><span class="inf-kpi__lbl">Base · ingresos reales</span>
    <span class="inf-kpi__num" style="color:var(--ok)"><?= money($r['base']) ?></span>
    <span class="inf-kpi__var"><?= varTxt($d['var_base'], true) ?></span></div>
  <div class="inf-kpi"><span class="inf-kpi__lbl">Egresos</span>
    <span class="inf-kpi__num" style="color:var(--warn)"><?= money($r['egresos']) ?></span>
    <span class="inf-kpi__var"><?= varTxt($d['var_egresos'], false) ?></span></div>
  <div class="inf-kpi"><span class="inf-kpi__lbl">Balance del mes</span>
    <span class="inf-kpi__num" style="color:<?= $r['balance'] >= 0 ? 'var(--ok)' : 'var(--error)' ?>"><?= money($r['balance']) ?></span>
    <span class="inf-kpi__var muted">mes anterior: <?= money($d['anterior']['balance']) ?></span></div>
  <div class="inf-kpi"><span class="inf-kpi__lbl">Por cobrar (cartera)</span>
    <span class="inf-kpi__num"><?= money($r['proyeccion']) ?></span>
    <span class="inf-kpi__var muted"><?= $r['proyeccion_n'] ?> orden(es) pendientes</span></div>
  <?php if ($d['mrr'] > 0): ?>
    <div class="inf-kpi"><span class="inf-kpi__lbl">SaaS · MRR</span>
      <span class="inf-kpi__num"><?= money($d['mrr']) ?></span><span class="inf-kpi__var muted">ingreso recurrente/mes</span></div>
  <?php endif; ?>
</div>

<div class="graf-grid">
  <section class="panel" style="grid-column:1/-1">
    <h3 class="graf-tit">Ingresos vs egresos · últimos 12 meses</h3>
    <div class="graf-doble">
      <?php foreach ($d['serie'] as $s): ?>
        <div class="graf-doble__col" title="<?= e($s['etiqueta'] . ' · base ' . money($s['base']) . ' · egresos ' . money($s['egresos']) . ' · balance ' . money($s['balance'])) ?>">
          <div class="graf-doble__par">
            <span class="graf-doble__b graf-doble__b--in" style="height:<?= round($s['base'] / $maxSerie * 100) ?>%"></span>
            <span class="graf-doble__b graf-doble__b--out" style="height:<?= round($s['egresos'] / $maxSerie * 100) ?>%"></span>
          </div>
          <span class="graf-mes__lbl"<?= $s['mes'] === $mes ? ' style="font-weight:700;color:var(--azul)"' : '' ?>><?php [$mm, $aa] = explode(' ', $s['etiqueta']) + [1 => '']; ?><?= e($mm) ?><span class="graf-anio"> <?= e($aa) ?></span></span>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="graf-leyenda"><span><i style="background:var(--ok)"></i>Base (ingresos reales)</span><span><i style="background:var(--warn)"></i>Egresos</span></div>
  </section>

  <section class="panel">
    <h3 class="graf-tit">En qué se fue el dinero</h3>
    <?php if (!$r['egresos_por_cat']): ?><p class="muted">Sin egresos este mes.</p><?php endif; ?>
    <?php $i = 0; foreach ($r['egresos_por_cat'] as $c => $v): ?>
      <div class="barra">
        <div class="barra__cab"><span class="barra__nom"><?= e(categoriaLabel($c)) ?></span>
          <span class="barra__val"><?= money($v) ?> <span class="muted"><?= round($v / $totEg * 100) ?>%</span></span></div>
        <div class="barra__pista"><div class="barra__fill" style="width:<?= round($v / $maxCat * 100) ?>%;background:<?= $coloresCat[$i++ % count($coloresCat)] ?>"></div></div>
      </div>
    <?php endforeach; ?>
  </section>

  <section class="panel">
    <h3 class="graf-tit">Gastos fijos vs variables</h3>
    <div class="dona" style="background:conic-gradient(#7a3fd0 0 <?= $pctFijo ?>%, var(--warn) <?= $pctFijo ?>% 100%)">
      <div class="dona__centro"><strong><?= money($r['egresos']) ?></strong>egresos</div>
    </div>
    <div class="graf-leyenda" style="justify-content:center">
      <span><i style="background:#7a3fd0"></i>Fijos <?= money($r['egresos_fijos']) ?> (<?= $pctFijo ?>%)</span>
      <span><i style="background:var(--warn)"></i>Variables <?= money($r['egresos_variables']) ?> (<?= 100 - $pctFijo ?>%)</span>
    </div>
  </section>

  <section class="panel">
    <h3 class="graf-tit">Gastos fijos del mes</h3>
    <table class="table"><tbody>
      <?php foreach ($d['fijos'] as $g): ?>
        <tr><td><?= e($g['concepto']) ?><br><small class="muted"><?= $g['aplica'] ? 'vence ' . e(date('d/m', strtotime($g['vence']))) : 'no aplica este mes' ?></small></td>
          <td class="num"><?= money($g['monto']) ?></td>
          <td><?= !$g['activo'] ? '⏸' : (!$g['aplica'] ? '—' : ($g['pagado'] ? '<span class="tag tag--fijo">Pagado</span>' : '<span class="tag tag--rechazada">Pendiente</span>')) ?></td></tr>
      <?php endforeach; if (!$d['fijos']): ?><tr><td class="empty">Sin gastos fijos.</td></tr><?php endif; ?>
    </tbody></table>
  </section>

  <section class="panel">
    <h3 class="graf-tit">Top 10 gastos del mes</h3>
    <table class="table"><tbody>
      <?php foreach ($d['top_gastos'] as $m): ?>
        <tr><td><?= e($m['concepto']) ?><br><small class="muted"><?= e(categoriaLabel($m['categoria'])) ?> · <?= e($m['naturaleza']) ?> · <?= e(date('d/m', strtotime($m['fecha']))) ?></small></td>
          <td class="num"><strong><?= money($m['monto']) ?></strong></td></tr>
      <?php endforeach; if (!$d['top_gastos']): ?><tr><td class="empty">Sin egresos.</td></tr><?php endif; ?>
    </tbody></table>
  </section>

  <section class="panel">
    <h3 class="graf-tit">Cobrado en el mes · órdenes confirmadas</h3>
    <table class="table"><tbody>
      <?php foreach ($d['cobradas'] as $o): ?>
        <tr><td><?= e($o['numero']) ?> · <?= e($o['cliente_nombre']) ?><br><small class="muted"><?= e(date('d/m/Y', strtotime($o['fecha_pago']))) ?></small></td>
          <td class="num" style="color:var(--ok)"><strong>+<?= money($o['total']) ?></strong></td></tr>
      <?php endforeach; if (!$d['cobradas']): ?><tr><td class="empty">No se confirmaron pagos este mes.</td></tr><?php endif; ?>
    </tbody></table>
  </section>

  <section class="panel">
    <h3 class="graf-tit">Órdenes de pago pendientes</h3>
    <table class="table"><tbody>
      <?php foreach ($d['pendientes'] as $o): ?>
        <tr><td><a href="cotizacion_ver.php?id=<?= (int)$o['id'] ?>"><?= e($o['numero']) ?></a> · <?= e($o['cliente_nombre']) ?><br>
            <small class="dias-pend<?= $o['dias'] > 60 ? ' dias-pend--60' : ($o['dias'] > 30 ? ' dias-pend--30' : '') ?>">pendiente hace <?= (int)$o['dias'] ?> día(s)</small></td>
          <td class="num"><strong><?= money($o['total']) ?></strong></td></tr>
      <?php endforeach; if (!$d['pendientes']): ?><tr><td class="empty">Sin cartera pendiente. 👌</td></tr><?php endif; ?>
    </tbody></table>
  </section>
</div>

<section class="panel inf-agente" style="margin-top:18px">
  <h3 class="graf-tit">🤖 Análisis del asesor financiero</h3>
  <?php if ($rep): ?>
    <div class="agente__msg agente__msg--ia"><?= mdSeguro($rep['respuesta']) ?>
      <div class="agente__meta">Generado por <?= e($rep['usuario_nombre'] ?? '') ?> el <?= e(date('d/m/Y H:i', strtotime($rep['creado_en']))) ?></div></div>
  <?php else: ?>
    <p class="muted">Aún no hay análisis de este mes. <a href="finanzas.php?mes=<?= e($mes) ?>#agente">Genéralo con el asesor</a> y aparecerá aquí y en el PDF.</p>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
