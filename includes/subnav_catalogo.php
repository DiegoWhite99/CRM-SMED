<?php
/**
 * Sub-menu del catalogo: Servicios | Productos.
 * Se incluye en la vista de lista de servicios.php y productos.php, para que
 * ambos vivan bajo un unico enlace del menu principal y no gasten dos huecos.
 */
$_p = basename($_SERVER['PHP_SELF']);
?>
<nav class="subnav">
  <a href="servicios.php" class="<?= $_p === 'servicios.php' ? 'is-active' : '' ?>">Servicios</a>
  <a href="productos.php" class="<?= $_p === 'productos.php' ? 'is-active' : '' ?>">Productos</a>
</nav>
