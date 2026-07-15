<?php
/**
 * Exportar datos a CSV y Excel (.xlsx)  ·  CRM SMED
 *
 * El .xlsx se arma a mano (ZIP metodo "store", sin compresion) porque el
 * servidor puede no tener ZipArchive. Es un XLSX de verdad: Excel, LibreOffice
 * y Google Sheets lo abren sin la alerta de "el formato no coincide" que sale
 * con el viejo truco de HTML-como-xls.
 */

/** Nombre de archivo seguro (sin rutas ni caracteres raros) + fecha. */
function nombreExport(string $base): string
{
    $base = preg_replace('/[^A-Za-z0-9_-]+/', '_', $base);
    return trim($base, '_') . '_' . date('Y-m-d_Hi');
}

/* ===================================================================== *
 *  CSV
 * ===================================================================== */

/**
 * Descarga un CSV. $columnas = etiquetas de cabecera; $filas = array de
 * arrays (en el mismo orden que las columnas).
 * Lleva BOM UTF-8 para que Excel respete tildes y ñ.
 */
function exportarCsv(string $nombre, array $columnas, array $filas): void
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . nombreExport($nombre) . '.csv"');

    echo "\xEF\xBB\xBF";                 // BOM
    $out = fopen('php://output', 'w');
    fputcsv($out, $columnas, ';');       // ; = separador que Excel-ES espera
    foreach ($filas as $fila) {
        fputcsv($out, array_map(fn($v) => $v === null ? '' : (string)$v, $fila), ';');
    }
    fclose($out);
    exit;
}

/* ===================================================================== *
 *  XLSX  (ZIP metodo store, sin librerias)
 * ===================================================================== */

/** Escapa texto para XML. */
function xmlEsc(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/** Letra de columna de Excel: 1->A, 27->AA. */
function colLetra(int $n): string
{
    $s = '';
    while ($n > 0) {
        $r = ($n - 1) % 26;
        $s = chr(65 + $r) . $s;
        $n = intdiv($n - 1 - $r, 26);
    }
    return $s;
}

/**
 * Una celda de la hoja. La regla la decide QUIEN LLAMA, por el tipo PHP:
 *   - int/float  -> celda numerica (para totales, MRR...)
 *   - string     -> celda de texto, SIEMPRE (asi un NIT o telefono que
 *                   "parece numero" no pierde ceros ni se va a notacion
 *                   cientifica en Excel).
 */
function celdaXml(string $ref, $valor): string
{
    if ($valor === null || $valor === '') {
        return '<c r="' . $ref . '"/>';
    }
    if (is_int($valor) || is_float($valor)) {
        return '<c r="' . $ref . '"><v>' . $valor . '</v></c>';
    }
    return '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">'
         . xmlEsc((string)$valor) . '</t></is></c>';
}

/** Construye el XML de la hoja. */
function hojaXml(array $columnas, array $filas): string
{
    $rows = '';

    // Cabecera (fila 1)
    $c = '';
    foreach ($columnas as $i => $col) {
        $c .= celdaXml(colLetra($i + 1) . '1', (string)$col);
    }
    $rows .= '<row r="1">' . $c . '</row>';

    // Datos
    $r = 2;
    foreach ($filas as $fila) {
        $c = '';
        $i = 1;
        foreach ($fila as $valor) {
            $c .= celdaXml(colLetra($i) . $r, $valor);
            $i++;
        }
        $rows .= '<row r="' . $r . '">' . $c . '</row>';
        $r++;
    }

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetData>' . $rows . '</sheetData></worksheet>';
}

/**
 * Mete un archivo en el ZIP (metodo store = sin comprimir).
 * Va acumulando en $files la info que necesita el directorio central.
 */
function zipAgregar(string &$zip, array &$files, string $nombre, string $datos): void
{
    $crc  = crc32($datos);
    $len  = strlen($datos);
    $off  = strlen($zip);

    // Local file header
    $zip .= "\x50\x4b\x03\x04"           // firma
        . "\x14\x00\x00\x00\x00\x00"     // version, flags, metodo (0=store)
        . "\x00\x00\x00\x00"             // fecha/hora
        . pack('V', $crc)
        . pack('V', $len) . pack('V', $len)
        . pack('v', strlen($nombre)) . "\x00\x00"
        . $nombre . $datos;

    $files[] = compact('nombre', 'crc', 'len', 'off');
}

/** Devuelve los bytes de un .xlsx de una sola hoja (sin enviar nada). */
function construirXlsx(array $columnas, array $filas): string
{
    $sheet = hojaXml($columnas, $filas);

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '</Types>';

    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Datos" sheetId="1" r:id="rId1"/></sheets></workbook>';

    $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '</Relationships>';

    $zip = '';
    $files = [];
    zipAgregar($zip, $files, '[Content_Types].xml', $contentTypes);
    zipAgregar($zip, $files, '_rels/.rels', $rels);
    zipAgregar($zip, $files, 'xl/workbook.xml', $workbook);
    zipAgregar($zip, $files, 'xl/_rels/workbook.xml.rels', $wbRels);
    zipAgregar($zip, $files, 'xl/worksheets/sheet1.xml', $sheet);

    // Directorio central
    $central = '';
    foreach ($files as $f) {
        $central .= "\x50\x4b\x01\x02"                       // firma dir central
            . "\x14\x00\x14\x00\x00\x00\x00\x00"             // made-by, needed, flags, metodo
            . "\x00\x00\x00\x00"                             // hora, fecha
            . pack('V', $f['crc'])
            . pack('V', $f['len']) . pack('V', $f['len'])
            . pack('v', strlen($f['nombre']))                // long. nombre
            . "\x00\x00"                                     // long. extra
            . "\x00\x00"                                     // long. comentario
            . "\x00\x00"                                     // disco inicial
            . "\x00\x00"                                     // attrs internos
            . "\x00\x00\x00\x00"                             // attrs externos
            . pack('V', $f['off'])                           // offset del header local
            . $f['nombre'];
    }
    // Fin del directorio central (EOCD)
    return $zip . $central
        . "\x50\x4b\x05\x06\x00\x00\x00\x00"
        . pack('v', count($files)) . pack('v', count($files))
        . pack('V', strlen($central)) . pack('V', strlen($zip))
        . "\x00\x00";
}

/** Descarga un .xlsx con una sola hoja. */
function exportarXlsx(string $nombre, array $columnas, array $filas): void
{
    $zip = construirXlsx($columnas, $filas);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . nombreExport($nombre) . '.xlsx"');
    header('Content-Length: ' . strlen($zip));
    echo $zip;
    exit;
}

/**
 * Atajo: mira ?export=csv|xlsx y descarga en el formato pedido.
 * Devuelve false si no se pidio exportar (para seguir pintando la pagina).
 */
function despacharExport(string $nombre, array $columnas, array $filas): bool
{
    $f = $_GET['export'] ?? '';
    if ($f === 'csv')  { exportarCsv($nombre, $columnas, $filas); }
    if ($f === 'xlsx') { exportarXlsx($nombre, $columnas, $filas); }
    return false;
}
