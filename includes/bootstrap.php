<?php
/**
 * Bootstrap  ·  CRM SMED
 * Incluir al inicio de cada pagina:  require __DIR__ . '/includes/bootstrap.php';
 */

error_reporting(E_ALL);
ini_set('display_errors', '0'); // en produccion no mostrar errores al usuario

// No cachear las paginas dinamicas en el navegador. Sin esto, al volver con el
// boton "atras" (bfcache) se ve informacion vieja: p.ej. cambias el estado de un
// proveedor en su ficha, vuelves al listado y el dashboard muestra lo de antes.
if (!headers_sent()) {
    header('Cache-Control: no-store, max-age=0');
}

require __DIR__ . '/db.php';
require __DIR__ . '/functions.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/audit.php';
require __DIR__ . '/permisos.php';
require __DIR__ . '/proyectos.php';   // la campanita de avisos vive en la cabecera
require __DIR__ . '/clientes.php';    // helpers del modulo de clientes/prospectos
require __DIR__ . '/finanzas.php';    // helpers del modulo de control de gastos
require __DIR__ . '/archivo.php';     // v2: archivado (nada se borra) + purgas programadas
require __DIR__ . '/catalogo.php';    // v2: nomenclatura SD/SN/SS-### + import/export

// Version de la plataforma (se muestra en el pie y en el menu).
const APP_VERSION = '2.0.1';

// Mantenimiento perezoso (no hay cron en hosting compartido): programa las
// eliminaciones de archivados que cumplen 2 años y ejecuta las aprobadas.
if (usuarioActual()) {
    revisarPurgas();
}
