<?php
/**
 * Bootstrap  ·  CRM SMED
 * Incluir al inicio de cada pagina:  require __DIR__ . '/includes/bootstrap.php';
 */

error_reporting(E_ALL);
ini_set('display_errors', '0'); // en produccion no mostrar errores al usuario

require __DIR__ . '/db.php';
require __DIR__ . '/functions.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/audit.php';
require __DIR__ . '/permisos.php';
require __DIR__ . '/proyectos.php';   // la campanita de avisos vive en la cabecera
