<?php
/**
 * Permisos por usuario  ·  CRM SMED
 *
 * El rol `admin` lo puede TODO, siempre (no se le pueden quitar permisos:
 * si no, un admin podria dejarse a si mismo fuera del sistema).
 * Los demas usuarios solo pueden lo que tengan marcado en la pantalla Admin.
 */

/**
 * Catalogo de permisos, agrupado como se ve en la pantalla.
 *   clave => [etiqueta, explicacion]
 */
const PERMISOS = [
    'Cotizaciones y cobros' => [
        'cotizaciones'        => ['Ver y crear cotizaciones', 'Entrar a Cotizaciones y Ordenes de Pago, y crearlas'],
        'cotizaciones_borrar' => ['Archivar cotizaciones', 'Archivar cotizaciones y ordenes (se restauran desde Archivo)'],
    ],
    'Catalogo (precios)' => [
        'catalogo'        => ['Ver servicios y productos', 'Consultar el catalogo y sus precios'],
        'catalogo_editar' => ['Crear y editar precios', 'Dar de alta servicios/productos y cambiar precios'],
        'catalogo_borrar' => ['Archivar del catalogo', 'Archivar servicios y productos (se restauran desde Archivo)'],
    ],
    'Proyectos (plataformas)' => [
        'proyectos'        => ['Ver plataformas y clientes', 'Entrar a Proyectos y ver sus suscripciones'],
        'proyectos_editar' => ['Gestionar plataformas y clientes', 'Crear plataformas y dar de alta clientes'],
    ],
    'Clientes y proveedores (seguimiento)' => [
        'clientes'        => ['Ver clientes, proveedores y prospectos', 'Entrar a Clientes/Proveedores, los embudos y el pool de la Camara'],
        'clientes_editar' => ['Gestionar clientes y proveedores', 'Promover prospectos, convertir, cambiar estados, notas y vinculos'],
    ],
    'Finanzas (control de gastos)' => [
        'finanzas'        => ['Ver control de gastos', 'Entrar a Control de Gastos: base, egresos y proyeccion'],
        'finanzas_editar' => ['Registrar movimientos y confirmar pagos', 'Crear ingresos/egresos y confirmar ordenes de pago'],
    ],
    'Datos y reportes' => [
        'reportes' => ['Ver graficos y metricas', 'Ingresos, MRR, embudo y rankings'],
        'eventos'  => ['Ver el gestor de eventos', 'La bitacora: quien hizo que y cuando'],
        'sql'      => ['Consola SQL', 'Lanzar consultas de solo lectura contra la base de datos'],
    ],
    'Administracion' => [
        'usuarios' => ['Gestionar usuarios', 'Crear, editar y archivar usuarios y sus permisos'],
        'archivo'  => ['Ver y restaurar el archivo', 'Consultar lo archivado y devolverlo a su lugar (aprobar eliminaciones: solo admin)'],
    ],
];

/** Lista plana de todas las claves de permiso. */
function todosLosPermisos(): array
{
    $out = [];
    foreach (PERMISOS as $grupo) {
        foreach ($grupo as $clave => $_) {
            $out[] = $clave;
        }
    }
    return $out;
}

/** Etiqueta legible de un permiso. */
function permisoLabel(string $clave): string
{
    foreach (PERMISOS as $grupo) {
        if (isset($grupo[$clave])) {
            return $grupo[$clave][0];
        }
    }
    return $clave;
}

/** Permisos de un usuario (claves). */
function permisosDe(int $usuarioId): array
{
    try {
        $st = db()->prepare('SELECT permiso FROM usuario_permisos WHERE usuario_id = ?');
        $st->execute([$usuarioId]);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return [];   // BD sin migrar
    }
}

/**
 * ¿El usuario actual puede hacer esto?
 * El admin siempre puede. Los demas, solo lo que tengan marcado.
 */
function puede(string $permiso): bool
{
    $u = usuarioActual();
    if (!$u) {
        return false;
    }
    if ($u['rol'] === 'admin') {
        return true;   // el admin lo puede todo, por definicion
    }

    // Se cachean en la sesion: son varias comprobaciones por pagina.
    if (!isset($_SESSION['permisos'])) {
        $_SESSION['permisos'] = permisosDe((int)$u['id']);
    }
    return in_array($permiso, $_SESSION['permisos'], true);
}

/** Exige un permiso; si no lo tiene, corta con 403. */
function requierePermiso(string $permiso): void
{
    requireLogin();
    if (!puede($permiso)) {
        http_response_code(403);
        exit('No tienes permiso para esta seccion. Pide acceso a un administrador.');
    }
}

/** Se llama al cambiar los permisos de alguien: su sesion debe recargarlos. */
function olvidarPermisosEnSesion(): void
{
    unset($_SESSION['permisos']);
}
