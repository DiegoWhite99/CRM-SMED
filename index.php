<?php
require __DIR__ . '/includes/bootstrap.php';
requireLogin();

$totServicios = (int) db()->query('SELECT COUNT(*) FROM servicios WHERE activo = 1 AND archivado_en IS NULL')->fetchColumn();
$totProductos = (int) db()->query('SELECT COUNT(*) FROM productos WHERE activo = 1 AND archivado_en IS NULL')->fetchColumn();
$totCotiza    = (int) db()->query('SELECT COUNT(*) FROM cotizaciones WHERE archivado_en IS NULL')->fetchColumn();

$porCategoria = db()->query(
    'SELECT c.nombre, COUNT(s.id) AS n
       FROM categorias c
       LEFT JOIN servicios s ON s.categoria_id = c.id AND s.activo = 1 AND s.archivado_en IS NULL
      GROUP BY c.id ORDER BY c.id'
)->fetchAll();

$porTipo = db()->query(
    'SELECT tipo_precio, COUNT(*) AS n FROM servicios WHERE activo = 1 AND archivado_en IS NULL GROUP BY tipo_precio'
)->fetchAll(PDO::FETCH_KEY_PAIR);

$titulo = 'Inicio';
require __DIR__ . '/includes/layout_header.php';
?>
<div class="page-head">
  <h1>Hola, <?= e(explode(' ', usuarioActual()['nombre'])[0]) ?> 👋</h1>
  <p class="muted">Panel de la plataforma interna SMED.</p>
</div>

<div class="cards">
  <a class="card card--link" href="servicios.php">
    <span class="card__num"><?= $totServicios ?></span>
    <span class="card__label">Servicios activos</span>
  </a>
  <a class="card card--link" href="productos.php">
    <span class="card__num"><?= $totProductos ?></span>
    <span class="card__label">Productos activos</span>
  </a>
  <div class="card">
    <span class="card__num"><?= (int)($porTipo['fijo'] ?? 0) ?></span>
    <span class="card__label">Con precio fijo</span>
  </div>
  <a class="card card--link" href="cotizaciones.php">
    <span class="card__num"><?= $totCotiza ?></span>
    <span class="card__label">Cotizaciones</span>
  </a>
</div>

<div class="page-head" style="margin-bottom:8px">
  <a href="cotizacion_form.php" class="btn btn--primary">+ Nueva cotizacion</a>
</div>

<section class="panel">
  <h2>Servicios por categoria</h2>
  <table class="table">
    <thead><tr><th>Categoria</th><th class="num">Servicios</th></tr></thead>
    <tbody>
      <?php foreach ($porCategoria as $row): ?>
        <tr><td><?= e($row['nombre']) ?></td><td class="num"><?= (int)$row['n'] ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="panel panel--muted">
  <h2>Calculadora de presupuestos</h2>
  <p class="muted">
    Arma cotizaciones combinando servicios y productos del catalogo. En cada linea basada
    en costo asignas libremente el <strong>% de utilidad</strong> (margen sobre la venta);
    nace en <strong>30%</strong> como sugerencia y lo ajustas a tu criterio.
    <a href="cotizacion_form.php">Crear una cotizacion &rarr;</a>
  </p>
</section>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
