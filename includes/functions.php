<?php
/**
 * Funciones de ayuda compartidas  ·  CRM SMED
 */

/** Escapa texto para HTML (anti-XSS). */
function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** Formatea un valor como moneda colombiana. NULL -> '—'. */
function money($valor): string
{
    if ($valor === null || $valor === '') {
        return '—';
    }
    return '$' . number_format((float) $valor, 0, ',', '.');
}

/** Etiqueta legible para el tipo de precio de un servicio. */
function tipoPrecioLabel(string $tipo): string
{
    return [
        'fijo'           => 'Precio fijo',
        'variable'       => 'Variable (visita + cotizacion)',
        'requerimientos' => 'Segun requerimientos',
    ][$tipo] ?? $tipo;
}

/** Redirige a una ruta y termina la ejecucion. */
function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/** Guarda un mensaje flash para mostrar tras un redirect. */
function flash(string $msg, string $tipo = 'ok'): void
{
    $_SESSION['flash'][] = ['msg' => $msg, 'tipo' => $tipo];
}

/** Devuelve y limpia los mensajes flash pendientes. */
function tomarFlash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/**
 * Margen sugerido al crear una linea nueva (margen sobre la venta).
 * Es solo un valor por defecto: el usuario puede subirlo o bajarlo libremente.
 */
const MARGEN_SUGERIDO = 30.0;

/** Margen maximo admitido (evita la division por cero en precioVenta). */
const MARGEN_MAXIMO = 99.0;

/** Convierte un texto de pesos colombianos a entero. "50.000" -> 50000. */
function pesosInt($v): int
{
    return (int) preg_replace('/[^\d]/', '', (string) $v);
}

/**
 * Normaliza un margen: cualquier valor entre 0 y MARGEN_MAXIMO.
 * No hay minimo obligatorio — el margen lo asigna quien cotiza.
 */
function normalizarMargen(float $margen): float
{
    return min(max($margen, 0.0), MARGEN_MAXIMO);
}

/**
 * Precio de venta unitario.
 *   - Si la base ya es precio final (esCosto=false): se devuelve tal cual.
 *   - Si la base es costo: precio = costo / (1 - margen/100).
 * El margen se acota a 0-99% (por encima de 99 la division se dispara).
 */
function precioVenta(float $base, float $margen, bool $esCosto): float
{
    if (!$esCosto) {
        return round($base);
    }
    $margen = normalizarMargen($margen);
    return round($base / (1 - $margen / 100)); // pesos enteros (sin decimales)
}

/** Token CSRF para los formularios. */
function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Campo oculto con el token CSRF. */
function csrfField(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrfToken()) . '">';
}

/** Valida el token CSRF enviado en POST; corta si es invalido. */
function verificarCsrf(): void
{
    $enviado = $_POST['_csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', $enviado)) {
        http_response_code(419);
        exit('Token de seguridad invalido. Recarga la pagina e intenta de nuevo.');
    }
}
