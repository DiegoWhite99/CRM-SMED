<?php
/**
 * Genera el PDF de una cotizacion con el formato SMED (plantilla A-R-00052).
 * Usa Dompdf (lib/dompdf). Descarga por defecto; ?dl=0 lo muestra en el navegador.
 */
require __DIR__ . '/includes/bootstrap.php';
requierePermiso('cotizaciones');
require __DIR__ . '/lib/dompdf/autoload.inc.php';

use Dompdf\Dompdf;
use Dompdf\Options;

$id = (int)($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT c.*, u.nombre AS autor FROM cotizaciones c LEFT JOIN usuarios u ON u.id=c.usuario_id WHERE c.id=?');
$stmt->execute([$id]);
$cot = $stmt->fetch();
if (!$cot) { http_response_code(404); exit('Cotizacion no encontrada.'); }

$st2 = db()->prepare('SELECT * FROM cotizacion_items WHERE cotizacion_id=? ORDER BY orden');
$st2->execute([$id]);
$items = $st2->fetchAll();

$descMonto = $cot['descuento_tipo'] === 'porcentaje'
    ? round($cot['subtotal'] * $cot['descuento'] / 100)
    : (float)$cot['descuento'];
$descLabel = $cot['descuento_tipo'] === 'porcentaje' ? rtrim(rtrim(number_format($cot['descuento'],2,',','.'),'0'),',') . '%' : money($cot['descuento']);

$logoData = 'data:image/png;base64,' . base64_encode(file_get_contents(__DIR__ . '/assets/img/logo-smed.png'));
$firmaFile = __DIR__ . '/assets/img/firma-diego.png';
$firmaData = is_file($firmaFile) ? 'data:image/png;base64,' . base64_encode(file_get_contents($firmaFile)) : '';
$fecha = date('d/m/Y', strtotime($cot['creado_en']));

// Cada documento se imprime segun lo que ES en la BD. Una orden de pago se
// genera antes como registro real (boton "Generar orden de pago" en la ficha
// de la cotizacion), asi que aqui ya no se inventa nada al vuelo.
$doc = $cot['tipo'] === 'orden' ? 'orden' : 'cotizacion';

// Si la orden nacio de una cotizacion, se cita en el PDF.
$origen = null;
if ($doc === 'orden' && !empty($cot['origen_id'])) {
    $so = db()->prepare('SELECT numero FROM cotizaciones WHERE id=?');
    $so->execute([$cot['origen_id']]);
    $origen = $so->fetch() ?: null;
}

// Desglose de pago: si "Anticipo" trae un %, se calcula monto y saldo
$antPct = null; $antMonto = 0; $saldo = (float)$cot['total'];
if (preg_match('/(\d+(?:[.,]\d+)?)\s*%/', (string)$cot['anticipo'], $m)) {
    $antPct = (float) str_replace(',', '.', $m[1]);
    $antMonto = round($cot['total'] * $antPct / 100);
    $saldo = (float)$cot['total'] - $antMonto;
}

function cant($n) { return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ','); }

if ($doc === 'orden'):
ob_start();
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><style>
  @page { margin: 30px 34px; }
  * { font-family: Helvetica, Arial, sans-serif; }
  body { color:#1a2330; font-size:11px; }
  .head { width:100%; border-bottom:3px solid #1769e0; padding-bottom:8px; }
  .head td { vertical-align:middle; }
  .logo { width:62px; }
  .brand { font-size:19px; font-weight:bold; color:#1769e0; letter-spacing:1px; }
  .brand small { display:block; font-size:7.5px; color:#5a6573; font-weight:normal; letter-spacing:2px; }
  .doc-title { text-align:right; }
  .doc-title h1 { margin:0; font-size:18px; }
  .doc-title .num { font-size:12px; font-weight:bold; color:#1769e0; }
  .doc-title .cod { font-size:8px; color:#5a6573; }
  .ref { margin:12px 0 6px; font-size:10px; color:#5a6573; }
  table.grid { width:100%; border-collapse:collapse; margin-bottom:14px; }
  table.grid td { border:1px solid #d7deea; padding:5px 7px; font-size:10px; }
  table.grid .lbl { background:#f4f6fb; color:#5a6573; font-weight:bold; width:16%; text-transform:uppercase; font-size:8px; }
  .concepto { margin:6px 0 12px; padding:8px 10px; background:#eef3fc; border-left:3px solid #1769e0; font-size:10px; }
  table.items { width:100%; border-collapse:collapse; margin:4px 0 14px; }
  table.items th { background:#1769e0; color:#fff; font-size:9px; padding:5px; text-align:left; }
  table.items td { border-bottom:1px solid #e3e7ee; padding:5px; font-size:9px; vertical-align:top; }
  table.items .num { text-align:right; white-space:nowrap; }
  table.items tr:nth-child(even) td { background:#fafbfd; }
  .obs { margin:0 0 14px; padding:8px 10px; border:1px solid #d7deea; border-left:3px solid #1769e0; background:#fafbfd; }
  .obs h3 { margin:0 0 4px; font-size:8px; text-transform:uppercase; letter-spacing:.5px; color:#5a6573; }
  .obs p { margin:0; font-size:10px; line-height:1.45; white-space:pre-line; }
  .pay { width:100%; border-collapse:collapse; margin-top:6px; }
  .pay td { padding:8px 12px; font-size:12px; border-bottom:1px solid #e3e7ee; }
  .pay .lbl { color:#5a6573; }
  .pay .val { text-align:right; font-weight:bold; }
  .pay .total td { background:#1769e0; color:#fff; font-size:15px; }
  .pay .total .val { color:#fff; }
  .firma { margin-top:40px; width:100%; }
  .firma td { font-size:9px; color:#5a6573; text-align:center; padding:0 20px; vertical-align:bottom; width:50%; }
  .firma .sig { height:46px; text-align:center; }
  .firma .sig img { height:46px; }
  .firma .line { border-top:1px solid #8a93a2; padding-top:4px; }
  .firma .nombre { font-weight:bold; color:#1a2330; font-size:10px; }
  .firma .cargo { font-size:8px; color:#5a6573; }
  .pagefoot { margin-top:24px; text-align:center; font-size:8px; color:#8a93a2; border-top:1px solid #e3e7ee; padding-top:6px; }
</style></head>
<body>
  <table class="head"><tr>
    <td class="logo"><img src="<?= $logoData ?>" class="logo"></td>
    <td><div class="brand">SMED TECHNOLOGY<small>SOLUCIONES TECNOLOGICAS</small></div></td>
    <td class="doc-title">
      <h1>ORDEN DE PAGO</h1>
      <div class="num"><?= e($cot['numero'] ?: '—') ?></div>
      <div class="cod"><?= e($fecha) ?></div>
    </td>
  </tr></table>

  <?php if ($origen): ?>
    <div class="ref">Corresponde a la cotizacion <strong><?= e($origen['numero']) ?></strong>.</div>
  <?php endif; ?>

  <table class="grid">
    <tr><td class="lbl">Cliente</td><td><?= e($cot['cliente_nombre']) ?></td>
        <td class="lbl">CIF/NIT</td><td><?= e($cot['cliente_nit'] ?: '—') ?></td></tr>
    <tr><td class="lbl">Contacto</td><td><?= e($cot['cliente_contacto'] ?: '—') ?></td>
        <td class="lbl">Telefono</td><td><?= e($cot['cliente_telefono'] ?: '—') ?></td></tr>
    <tr><td class="lbl">Email</td><td><?= e($cot['cliente_email'] ?: '—') ?></td>
        <td class="lbl">Ciudad</td><td><?= e($cot['cliente_ciudad'] ?: '—') ?></td></tr>
  </table>

  <div class="concepto"><strong>Concepto:</strong> <?= e($cot['asunto'] ?: ('Servicios y productos segun cotizacion ' . $cot['numero'])) ?></div>

  <?php if ($cot['tipo'] === 'orden' && $items): ?>
  <table class="items">
    <thead><tr>
      <th>Item</th><th>Referencia</th><th>Descripcion</th>
      <th class="num">Cant.</th><th>Unidad</th><th class="num">V. unitario</th><th class="num">V. Total</th>
    </tr></thead>
    <tbody>
      <?php foreach ($items as $n => $it): ?>
        <tr>
          <td><?= $n + 1 ?></td>
          <td><?= e($it['referencia'] ?: '') ?></td>
          <td><?= nl2br(e($it['descripcion'])) ?></td>
          <td class="num"><?= cant($it['cantidad']) ?></td>
          <td><?= e($it['unidad']) ?></td>
          <td class="num"><?= money($it['precio_unit']) ?></td>
          <td class="num"><?= money($it['subtotal']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php if (trim((string)$cot['notas']) !== ''): ?>
    <div class="obs">
      <h3><?= $cot['tipo'] === 'orden' ? 'Trabajo realizado' : 'Observaciones' ?></h3>
      <p><?= e($cot['notas']) ?></p>
    </div>
  <?php endif; ?>

  <table class="pay">
    <?php if ($cot['forma_pago']): ?><tr><td class="lbl">Forma de pago</td><td class="val"><?= e($cot['forma_pago']) ?></td></tr><?php endif; ?>
    <?php if ($antPct !== null): ?>
      <tr><td class="lbl">Anticipo (<?= cant($antPct) ?>%)</td><td class="val"><?= money($antMonto) ?></td></tr>
      <tr><td class="lbl">Saldo pendiente</td><td class="val"><?= money($saldo) ?></td></tr>
    <?php elseif ($cot['anticipo']): ?>
      <tr><td class="lbl">Anticipo</td><td class="val"><?= e($cot['anticipo']) ?></td></tr>
    <?php endif; ?>
    <tr class="total"><td class="lbl"><strong>TOTAL A PAGAR</strong></td><td class="val"><?= money($cot['total']) ?></td></tr>
  </table>

  <table class="firma"><tr>
    <td>
      <div class="sig"><?php if ($firmaData): ?><img src="<?= $firmaData ?>"><?php endif; ?></div>
      <div class="line">
        <span class="nombre">Diego Fernando Castelblanco</span><br>
        <span class="cargo">Gerente General &middot; SMED Technology</span>
      </div>
    </td>
    <td>
      <div class="sig"></div>
      <div class="line">Recibido &middot; Cliente</div>
    </td>
  </tr></table>

  <div class="pagefoot">
    SMED TECHNOLOGY &middot; smedtech.com.co &middot; contacto@smedtech.com.co<br>
    Documento generado el <?= e(date('d/m/Y H:i')) ?> &middot; <?= e($cot['autor'] ?? '') ?>
  </div>
</body></html>
<?php
$html = ob_get_clean();
else:
ob_start();
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><style>
  @page { margin: 26px 30px; }
  * { font-family: Helvetica, Arial, sans-serif; }
  body { color: #1a2330; font-size: 10px; }
  .head { width: 100%; border-bottom: 3px solid #1769e0; padding-bottom: 8px; }
  .head td { vertical-align: middle; }
  .logo { width: 64px; }
  .brand { font-size: 20px; font-weight: bold; color: #1769e0; letter-spacing: 1px; }
  .brand small { display:block; font-size: 8px; color:#5a6573; font-weight:normal; letter-spacing:2px; }
  .doc-title { text-align: right; }
  .doc-title h1 { margin: 0; font-size: 20px; color: #1a2330; }
  .doc-title .num { font-size: 12px; font-weight: bold; color:#1769e0; }
  .doc-title .cod { font-size: 8px; color:#5a6573; }
  .asunto { margin: 10px 0; padding: 6px 8px; background:#eef3fc; border-left:3px solid #1769e0; font-size:10px; }
  table.grid { width:100%; border-collapse: collapse; margin-bottom:12px; }
  table.grid td { border:1px solid #d7deea; padding:4px 6px; font-size:9px; }
  table.grid .lbl { background:#f4f6fb; color:#5a6573; font-weight:bold; width:13%; text-transform:uppercase; font-size:8px; }
  table.items { width:100%; border-collapse: collapse; }
  table.items th { background:#1769e0; color:#fff; font-size:9px; padding:6px 5px; text-align:left; }
  table.items td { border-bottom:1px solid #e3e7ee; padding:5px; font-size:9px; vertical-align:top; }
  table.items .num { text-align:right; white-space:nowrap; }
  table.items tr:nth-child(even) td { background:#fafbfd; }
  .tot { width:46%; margin-left:54%; margin-top:10px; border-collapse:collapse; }
  .tot td { padding:5px 8px; font-size:10px; }
  .tot .lbl { color:#5a6573; }
  .tot .val { text-align:right; font-weight:bold; }
  .tot .big td { border-top:2px solid #1a2330; font-size:13px; }
  .tot .big .val { color:#1769e0; }
  .obs { margin-top:14px; border-top:1px solid #d7deea; padding-top:8px; }
  .obs h3 { margin:0 0 4px; font-size:9px; text-transform:uppercase; color:#5a6573; }
  .obs p { margin:0; font-size:9px; white-space:pre-line; }
  .foot { margin-top:18px; text-align:center; font-size:8px; color:#8a93a2; border-top:1px solid #e3e7ee; padding-top:6px; }
</style></head>
<body>
  <table class="head"><tr>
    <td class="logo"><img src="<?= $logoData ?>" class="logo"></td>
    <td><div class="brand">SMED TECHNOLOGY<small>SOLUCIONES TECNOLOGICAS</small></div></td>
    <td class="doc-title">
      <h1>COTIZACION</h1>
      <div class="num"><?= e($cot['numero']) ?></div>
      <div class="cod">Formato A-R-00052 &middot; <?= e($fecha) ?></div>
    </td>
  </tr></table>

  <?php if ($cot['asunto']): ?><div class="asunto"><strong>Asunto:</strong> <?= e($cot['asunto']) ?></div><?php endif; ?>

  <table class="grid">
    <tr>
      <td class="lbl">CIF/NIT</td><td><?= e($cot['cliente_nit'] ?: '—') ?></td>
      <td class="lbl">Cliente</td><td><?= e($cot['cliente_nombre']) ?></td>
      <td class="lbl">Contacto</td><td><?= e($cot['cliente_contacto'] ?: '—') ?></td>
    </tr>
    <tr>
      <td class="lbl">Telefono</td><td><?= e($cot['cliente_telefono'] ?: '—') ?></td>
      <td class="lbl">Email</td><td><?= e($cot['cliente_email'] ?: '—') ?></td>
      <td class="lbl">Ciudad</td><td><?= e($cot['cliente_ciudad'] ?: '—') ?></td>
    </tr>
    <tr>
      <td class="lbl">Direccion</td><td><?= e($cot['cliente_direccion'] ?: '—') ?></td>
      <td class="lbl">Fecha</td><td><?= e($fecha) ?></td>
      <td class="lbl">Segmento</td><td><?= e($cot['segmento']) ?></td>
    </tr>
    <tr>
      <td class="lbl">Forma de pago</td><td><?= e($cot['forma_pago'] ?: '—') ?></td>
      <td class="lbl">Anticipo</td><td><?= e($cot['anticipo'] ?: '—') ?></td>
      <td class="lbl">Descuento</td><td><?= $descMonto > 0 ? e($descLabel) : '—' ?></td>
    </tr>
  </table>

  <table class="items">
    <thead><tr>
      <th>Item</th><th>Referencia</th><th>Descripcion</th>
      <th class="num">Cantidad</th><th>Unidad</th><th class="num">Valor unitario</th><th class="num">Valor Total</th>
    </tr></thead>
    <tbody>
      <?php foreach ($items as $n => $it): ?>
        <tr>
          <td><?= $n + 1 ?></td>
          <td><?= e($it['referencia'] ?: '') ?></td>
          <td><?= nl2br(e($it['descripcion'])) ?></td>
          <td class="num"><?= cant($it['cantidad']) ?></td>
          <td><?= e($it['unidad']) ?></td>
          <td class="num"><?= money($it['precio_unit']) ?></td>
          <td class="num"><?= money($it['subtotal']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <table class="tot">
    <tr><td class="lbl">Subtotal</td><td class="val"><?= money($cot['subtotal']) ?></td></tr>
    <?php if ($descMonto > 0): ?><tr><td class="lbl">Descuento (<?= e($descLabel) ?>)</td><td class="val">- <?= money($descMonto) ?></td></tr><?php endif; ?>
    <?php if ($cot['recargo'] > 0): ?><tr><td class="lbl">Recargo empresas (3%/6%)</td><td class="val"><?= money($cot['recargo']) ?></td></tr><?php endif; ?>
    <tr class="big"><td class="lbl"><strong>TOTAL</strong></td><td class="val"><?= money($cot['total']) ?></td></tr>
  </table>

  <?php if ($cot['notas']): ?>
    <div class="obs"><h3>Observaciones</h3><p><?= e($cot['notas']) ?></p></div>
  <?php endif; ?>

  <div class="foot">
    SMED TECHNOLOGY &middot; smedtech.com.co &middot; contacto@smedtech.com.co<br>
    Cotizacion generada el <?= e(date('d/m/Y H:i')) ?> &middot; <?= e($cot['autor'] ?? '') ?>
  </div>
</body></html>
<?php
$html = ob_get_clean();
endif;

$options = new Options();
$options->set('isRemoteEnabled', false);
$options->set('defaultFont', 'Helvetica');
$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$nombre = ($doc === 'orden'
    ? 'OrdenPago_OP-' . date('Y') . '-' . str_pad((string)$cot['id'], 4, '0', STR_PAD_LEFT)
    : 'Cotizacion_' . ($cot['numero'] ?: $id)) . '.pdf';
$dompdf->stream($nombre, ['Attachment' => !isset($_GET['dl']) || $_GET['dl'] !== '0']);
exit;
