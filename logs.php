<?php
/**
 * La bitacora vive ahora dentro de sql.php, en la seccion "Gestor de eventos".
 * Este archivo se queda solo para no romper enlaces antiguos.
 */
require __DIR__ . '/includes/bootstrap.php';
requireRol('admin');

$qs = $_GET;
unset($qs['tab']);
redirect('sql.php' . ($qs ? '?' . http_build_query($qs) : '') . '#eventos');
