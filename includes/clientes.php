<?php
/**
 * Clientes y seguimiento comercial  ·  CRM SMED
 *
 * Dos mundos (ver database/12_clientes.sql):
 *   - prospectos: pool crudo de la Camara de Comercio (leads en frio).
 *   - clientes:   los que SI se trabajan, con embudo de estados y bitacora.
 *
 * Aqui viven las etiquetas del embudo, el dashboard de seguimiento y las
 * consultas que comparten clientes.php y cliente.php.
 */

/** Embudo de CLIENTES: estados en orden, con etiqueta y color. */
const CLIENTE_ESTADOS = [
    'prospecto'  => ['Posible cliente', '#8a93a2'],
    'contactado' => ['Contactado',      '#1769e0'],
    'interesado' => ['Interesado',      '#7a3fd0'],
    'cotizado'   => ['Cotizado',        '#d98a00'],
    'cliente'    => ['Cliente',         '#1f9d57'],
    'descartado' => ['Descartado',      '#d83a3a'],
];

/** Ciclo de REGISTRO de proveedores (homologacion, no venta). */
const PROVEEDOR_ESTADOS = [
    'registrado' => ['Registrado',    '#8a93a2'],
    'evaluacion' => ['En evaluación', '#1769e0'],
    'aprobado'   => ['Aprobado',      '#7a3fd0'],
    'activo'     => ['Activo',         '#1f9d57'],
    'inactivo'   => ['Inactivo',       '#d83a3a'],
];

/**
 * Config por rol ('cliente' | 'proveedor'): paginas, etiquetas, embudo y
 * estado terminal de exito. Un solo juego de páginas sirve a los dos.
 */
function rolConfig(string $rol): array
{
    if ($rol === 'proveedor') {
        return [
            'rol'      => 'proveedor',
            'lista'    => 'proveedores.php',
            'detalle'  => 'proveedor.php',
            'titulo'   => 'Proveedores',
            'singular' => 'proveedor',
            'estados'  => PROVEEDOR_ESTADOS,
            'inicial'  => 'registrado',  // estado al registrar / promover
            'exito'    => 'activo',      // proveedor habilitado y en uso
            'descarte' => 'inactivo',    // terminal negativo
            'embudo'   => 'Estado de homologacion',
            'otro_rol' => 'cliente',
        ];
    }
    return [
        'rol'      => 'cliente',
        'lista'    => 'clientes.php',
        'detalle'  => 'cliente.php',
        'titulo'   => 'Clientes',
        'singular' => 'cliente',
        'estados'  => CLIENTE_ESTADOS,
        'inicial'  => 'prospecto',
        'exito'    => 'cliente',
        'descarte' => 'descartado',
        'embudo'   => 'En que punto esta cada cliente',
        'otro_rol' => 'proveedor',
    ];
}

/** Estados del embudo segun el rol. */
function estadosDe(string $rol): array
{
    return $rol === 'proveedor' ? PROVEEDOR_ESTADOS : CLIENTE_ESTADOS;
}

/** Tipos de accion de la bitacora de seguimiento. */
const SEGUIMIENTO_TIPOS = [
    'nota'     => '📝 Nota',
    'llamada'  => '📞 Llamada',
    'correo'   => '✉️ Correo',
    'whatsapp' => '💬 WhatsApp',
    'reunion'  => '🤝 Reunion',
    'estado'   => '🔀 Cambio de estado',
];

/** Etiqueta legible de un estado (busca en los dos embudos). */
function estadoClienteLabel(string $estado): string
{
    return (CLIENTE_ESTADOS[$estado] ?? PROVEEDOR_ESTADOS[$estado] ?? [ucfirst($estado)])[0];
}

/** Color de un estado (busca en los dos embudos). */
function estadoClienteColor(string $estado): string
{
    return (CLIENTE_ESTADOS[$estado] ?? PROVEEDOR_ESTADOS[$estado] ?? [1 => '#8a93a2'])[1] ?? '#8a93a2';
}

/** Etiqueta legible del tipo de cliente. */
function tipoClienteLabel(string $tipo): string
{
    return $tipo === 'natural' ? 'Persona natural' : 'Persona juridica';
}

/**
 * Adivina si un registro es persona natural o juridica a partir de su
 * razon social. Es una heuristica: si termina en SAS/LTDA/S.A./etc. es
 * juridica; los establecimientos de comercio suelen ser de personas
 * naturales, pero no siempre. Sirve como valor por defecto editable.
 */
function adivinarTipoCliente(?string $razon, ?string $orgJuridica = null): string
{
    $r = mb_strtoupper((string)$razon);
    $marcas = [' SAS', ' S.A.S', ' SA ', ' S.A', ' LTDA', ' LTD', ' E.U', ' EU ',
               ' S.A.S.', ' SAS.', ' & CIA', ' Y CIA', ' S EN C', ' BIC', ' ESP'];
    foreach ($marcas as $m) {
        if (str_contains($r . ' ', $m)) {
            return 'juridica';
        }
    }
    return 'juridica'; // por defecto en Camara casi todo es empresa; se puede cambiar
}

/**
 * Dashboard de seguimiento para un rol ('cliente' | 'proveedor'): cuenta por
 * estado y por tipo, mas el pool de prospectos y los seguimientos vencidos.
 */
function resumenClientes(string $rol = 'cliente'): array
{
    $pdo = db();
    $cfg = rolConfig($rol);
    $exito = $cfg['exito'];
    $descarte = $cfg['descarte'];

    $porEstado = array_fill_keys(array_keys($cfg['estados']), 0);
    $st = $pdo->prepare('SELECT estado, COUNT(*) n FROM clientes WHERE rol = ? GROUP BY estado');
    $st->execute([$rol]);
    foreach ($st as $row) {
        if (array_key_exists($row['estado'], $porEstado)) {
            $porEstado[$row['estado']] = (int)$row['n'];
        }
    }

    $total    = array_sum($porEstado);
    $activos  = $porEstado[$exito] ?? 0;
    $enEmbudo = $total - $activos - ($porEstado[$descarte] ?? 0);

    $q = fn($sql) => (function ($s, $r) { $s->execute([$r]); return (int)$s->fetchColumn(); })($pdo->prepare($sql), $rol);
    $naturales = $q("SELECT COUNT(*) FROM clientes WHERE rol=? AND tipo_cliente='natural'");
    $juridicas = $q("SELECT COUNT(*) FROM clientes WHERE rol=? AND tipo_cliente='juridica'");

    $prospectos = (int)$pdo->query('SELECT COUNT(*) FROM prospectos')->fetchColumn();
    $sinTrabajar = (int)$pdo->query('SELECT COUNT(*) FROM prospectos WHERE promovido = 0')->fetchColumn();

    // Seguimientos con fecha: vencidos (ya pasaron) y proximos 7 dias.
    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM clientes
         WHERE rol=? AND proximo_seguimiento IS NOT NULL AND proximo_seguimiento < CURDATE()
           AND estado NOT IN (?, ?)"
    );
    $st->execute([$rol, $exito, $descarte]);
    $vencidos = (int)$st->fetchColumn();
    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM clientes
         WHERE rol=? AND proximo_seguimiento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
           AND estado NOT IN (?, ?)"
    );
    $st->execute([$rol, $exito, $descarte]);
    $proximos = (int)$st->fetchColumn();

    // Tasa de cierre: de los que salieron del ciclo, cuantos quedaron activos.
    $cerrados = $activos + ($porEstado[$descarte] ?? 0);
    $conversion = $cerrados > 0 ? round($activos / $cerrados * 100) : 0;

    return [
        'por_estado'   => $porEstado,
        'total'        => $total,
        'activos'      => $activos,
        'en_embudo'    => $enEmbudo,
        'naturales'    => $naturales,
        'juridicas'    => $juridicas,
        'prospectos'   => $prospectos,
        'sin_trabajar' => $sinTrabajar,
        'vencidos'     => $vencidos,
        'proximos'     => $proximos,
        'conversion'   => $conversion,
    ];
}

/**
 * Registra una entrada en la bitacora de un cliente.
 * No interrumpe la operacion principal si algo falla.
 */
function registrarSeguimiento(int $clienteId, string $tipo, ?string $detalle, ?string $estadoNuevo = null): void
{
    $u = usuarioActual();
    if (!array_key_exists($tipo, SEGUIMIENTO_TIPOS)) {
        $tipo = 'nota';
    }
    try {
        db()->prepare(
            'INSERT INTO cliente_seguimiento (cliente_id, usuario_id, usuario_nombre, tipo, detalle, estado_nuevo)
             VALUES (?,?,?,?,?,?)'
        )->execute([
            $clienteId,
            $u['id']     ?? null,
            $u['nombre'] ?? null,
            $tipo,
            $detalle !== null ? mb_substr($detalle, 0, 1000) : null,
            $estadoNuevo,
        ]);
    } catch (Throwable $e) {
        // la bitacora no debe tumbar la operacion
    }
}

/** Los vinculos de un cliente (servicios/productos/proyectos/cotizaciones). */
function vinculosDe(int $clienteId): array
{
    $st = db()->prepare('SELECT * FROM cliente_vinculos WHERE cliente_id = ? ORDER BY tipo, id');
    $st->execute([$clienteId]);
    return $st->fetchAll();
}

/** URL interna para abrir el origen de un vinculo (o null si no aplica). */
function vinculoUrl(array $v): ?string
{
    return match ($v['tipo']) {
        'servicio'   => 'servicios.php',
        'producto'   => 'productos.php',
        'proyecto'   => 'proyecto.php?id=' . (int)$v['ref_id'],
        'cotizacion' => 'cotizacion_ver.php?id=' . (int)$v['ref_id'],
        default      => null,
    };
}

/** Icono corto para el tipo de vinculo. */
function vinculoIcono(string $tipo): string
{
    return ['servicio' => '🛠️', 'producto' => '📦', 'proyecto' => '🚀', 'cotizacion' => '🧾'][$tipo] ?? '🔗';
}
