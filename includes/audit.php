<?php
/**
 * Bitacora de auditoria  ·  CRM SMED
 * Registra quien hizo que y cuando. Se consulta en logs.php (solo admin).
 */

/** Acciones y entidades conocidas (para los filtros de logs.php). */
const AUDIT_ACCIONES = [
    'crear'         => 'Creo',
    'editar'        => 'Edito',
    'eliminar'      => 'Elimino',
    'estado'        => 'Cambio estado',
    'login'         => 'Inicio sesion',
    'login_fallido' => 'Login fallido',
    'consulta_sql'  => 'Consulta SQL',
    'archivar'      => 'Archivo',
    'restaurar'     => 'Restauro',
    'purgar'        => 'Elimino definitivamente',
    'importar'      => 'Importo',
    'exportar'      => 'Exporto',
    'consulta_ia'   => 'Consulto al agente',
];

const AUDIT_ENTIDADES = [
    'cotizacion' => 'Cotizacion',
    'orden'      => 'Orden de pago',
    'servicio'   => 'Servicio',
    'producto'   => 'Producto',
    'asunto'     => 'Tipo de trabajo',
    'proyecto'   => 'Proyecto',
    'suscripcion'=> 'Cliente de plataforma',
    'cliente'    => 'Cliente',
    'proveedor'  => 'Proveedor',
    'prospecto'  => 'Prospecto (Camara)',
    'movimiento' => 'Movimiento (finanzas)',
    'gasto_fijo' => 'Gasto fijo',
    'usuario'    => 'Usuario',
    'sistema'    => 'Sistema',
];

/**
 * Anota un evento en la bitacora.
 * Nunca interrumpe la operacion principal: si la tabla no existe todavia
 * (BD sin migrar), el fallo se traga en silencio.
 */
function registrarLog(
    string $accion,
    string $entidad = 'sistema',
    ?int $entidadId = null,
    ?string $detalle = null,
    ?array $datos = null
): void {
    $u = usuarioActual();
    try {
        db()->prepare(
            'INSERT INTO auditoria (usuario_id, usuario_nombre, accion, entidad, entidad_id, detalle, datos, ip)
             VALUES (?,?,?,?,?,?,?,?)'
        )->execute([
            $u['id']     ?? null,
            $u['nombre'] ?? null,
            $accion,
            $entidad,
            $entidadId,
            $detalle !== null ? mb_substr($detalle, 0, 500) : null,
            $datos !== null ? json_encode($datos, JSON_UNESCAPED_UNICODE) : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        // La auditoria no debe tumbar la app.
    }
}

/**
 * Igual que registrarLog pero para el login, donde todavia no hay sesion:
 * el nombre/id se pasan a mano.
 */
function registrarLogLogin(string $accion, ?int $usuarioId, string $nombre, ?string $detalle = null): void
{
    try {
        db()->prepare(
            'INSERT INTO auditoria (usuario_id, usuario_nombre, accion, entidad, detalle, ip)
             VALUES (?,?,?,?,?,?)'
        )->execute([
            $usuarioId,
            $nombre,
            $accion,
            'usuario',
            $detalle,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        // idem
    }
}

/** Etiqueta legible de una accion. */
function accionLabel(string $a): string
{
    return AUDIT_ACCIONES[$a] ?? $a;
}

/** Etiqueta legible de una entidad. */
function entidadLabel(string $e): string
{
    return AUDIT_ENTIDADES[$e] ?? $e;
}
