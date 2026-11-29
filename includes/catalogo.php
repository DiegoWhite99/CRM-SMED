<?php
/**
 * CATALOGO (servicios y productos)  ·  CRM SMED (v2.0.0)
 *
 * Nomenclatura estandar:  S + pilar + consecutivo  ->  SD-001
 *   S  = SMED
 *   D  = Smed Dev · N = Smed Networks (incluye Smed Guard) · S = Smed Support
 *   ### = consecutivo del pilar, COMPARTIDO por servicios y productos.
 * El pilar sale de la categoria (categorias.pilar). Los numeros nunca se
 * reutilizan (ni siquiera si el item se archiva): codigo_secuencias.
 */

const PILARES = [
    'D' => 'Smed Dev',
    'N' => 'Smed Networks',
    'S' => 'Smed Support',
];

/** Pilar (D/N/S) de una categoria. */
function pilarDeCategoria(int $categoriaId): string
{
    $st = db()->prepare('SELECT pilar FROM categorias WHERE id = ?');
    $st->execute([$categoriaId]);
    $p = (string)$st->fetchColumn();
    return isset(PILARES[$p]) ? $p : 'S';
}

/** Pilar de un codigo existente ('SD-001' -> 'D'), o null si no sigue la norma. */
function pilarDeCodigo(?string $codigo): ?string
{
    return preg_match('/^S([DNS])-\d{3,}$/', (string)$codigo, $m) ? $m[1] : null;
}

/** Reserva y devuelve el siguiente codigo del pilar de esa categoria (atomico). */
function siguienteCodigo(int $categoriaId): string
{
    $pilar = pilarDeCategoria($categoriaId);
    $pdo = db();
    $pdo->prepare('INSERT IGNORE INTO codigo_secuencias (pilar, ultimo) VALUES (?, 0)')->execute([$pilar]);
    // LAST_INSERT_ID(expr) hace el incremento atomico sin bloquear la tabla.
    $pdo->prepare('UPDATE codigo_secuencias SET ultimo = LAST_INSERT_ID(ultimo + 1) WHERE pilar = ?')->execute([$pilar]);
    $n = (int)$pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn();
    return 'S' . $pilar . '-' . str_pad((string)$n, 3, '0', STR_PAD_LEFT);
}

/**
 * Codigo que corresponde a un item al guardarlo:
 *  - nuevo: siguiente del pilar.
 *  - existente que cambia de pilar (o no seguia la norma): codigo nuevo.
 *  - si no: conserva el suyo.
 */
function codigoParaGuardar(?string $codigoActual, int $categoriaId): string
{
    $pilar = pilarDeCategoria($categoriaId);
    if ($codigoActual && pilarDeCodigo($codigoActual) === $pilar) {
        return $codigoActual;
    }
    return siguienteCodigo($categoriaId);
}

/** Categorias con su pilar, para formularios e importacion. */
function categoriasCatalogo(): array
{
    return db()->query('SELECT id, nombre, slug, pilar FROM categorias ORDER BY pilar, id')->fetchAll();
}

/**
 * Resuelve la categoria escrita en un archivo de importacion. Acepta el
 * nombre ("Smed Guard"), el slug ("smed-guard"), el id, o solo el pilar
 * ("N", "Networks"). Devuelve el id o 0.
 */
function resolverCategoria(string $valor, array $categorias): int
{
    $v = mb_strtolower(trim($valor));
    if ($v === '') {
        return 0;
    }
    foreach ($categorias as $c) {
        if ($v === (string)$c['id'] || $v === mb_strtolower($c['nombre']) || $v === $c['slug']
            || $v === mb_strtolower(str_replace('Smed ', '', $c['nombre']))) {
            return (int)$c['id'];
        }
    }
    // Solo el pilar: primera categoria de ese pilar.
    $alias = ['d' => 'D', 'dev' => 'D', 'n' => 'N', 'network' => 'N', 'networks' => 'N',
              's' => 'S', 'support' => 'S', 'sd' => 'D', 'sn' => 'N', 'ss' => 'S'];
    $p = $alias[$v] ?? null;
    if ($p) {
        foreach ($categorias as $c) {
            if ($c['pilar'] === $p) {
                return (int)$c['id'];
            }
        }
    }
    return 0;
}

/* ===================================================================== *
 *  Columnas de exportacion / importacion (el mismo formato: se puede
 *  exportar, editar en Excel y volver a importar).
 * ===================================================================== */
const COLUMNAS_SERVICIOS = ['Codigo', 'Nombre', 'Pilar', 'Categoria', 'Segmento', 'Tipo de precio',
                            'Precio', 'Valor visita', 'Descripcion', 'Activo'];
const COLUMNAS_PRODUCTOS = ['Codigo', 'Nombre', 'Pilar', 'Categoria', 'Unidad', 'Precio unitario',
                            'Costo', 'Stock', 'Descripcion', 'Activo'];

/* ===================================================================== *
 *  LECTURA DE ARCHIVOS (CSV y XLSX en PHP puro, sin ZipArchive)
 * ===================================================================== */

/** Lee un CSV (separador , o ; autodetectado, con o sin BOM). Filas como arrays. */
function leerCsv(string $ruta): array
{
    $txt = (string)file_get_contents($ruta);
    $txt = preg_replace('/^\xEF\xBB\xBF/', '', $txt);
    if (!mb_check_encoding($txt, 'UTF-8')) {
        $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
    }
    $primera = strtok($txt, "\n");
    $sep = substr_count((string)$primera, ';') > substr_count((string)$primera, ',') ? ';' : ',';
    $fh = fopen('php://temp', 'r+');
    fwrite($fh, $txt);
    rewind($fh);
    $filas = [];
    while (($f = fgetcsv($fh, 0, $sep, '"', '')) !== false) {
        $filas[] = array_map(fn($c) => trim((string)$c), $f);
    }
    fclose($fh);
    return $filas;
}

/** Extrae los archivos de un ZIP (store o deflate) leyendo el directorio central. */
function _zipLeer(string $bin): array
{
    $eocd = strrpos($bin, "PK\x05\x06");
    if ($eocd === false) {
        throw new RuntimeException('El archivo no es un Excel (.xlsx) valido.');
    }
    $d = unpack('vdisk/vdiskcd/ventradas_disco/ventradas/Vtam/Voffset', substr($bin, $eocd + 4, 16));
    $pos = $d['offset'];
    $out = [];
    for ($i = 0; $i < $d['entradas']; $i++) {
        $h = unpack('Vfirma/vver/vnec/vflags/vmetodo/vhora/vfecha/Vcrc/Vcomp/Vtam/vnlen/velen/vclen/vdisco/vint/Vext/Vlocal',
            substr($bin, $pos, 46));
        $nombre = substr($bin, $pos + 46, $h['nlen']);
        $pos += 46 + $h['nlen'] + $h['elen'] + $h['clen'];

        $l = unpack('Vfirma/vver/vflags/vmetodo/vhora/vfecha/Vcrc/Vcomp/Vtam/vnlen/velen', substr($bin, $h['local'], 30));
        $datos = substr($bin, $h['local'] + 30 + $l['nlen'] + $l['elen'], $h['comp']);
        if ($h['metodo'] === 8) {
            $datos = @gzinflate($datos);
        } elseif ($h['metodo'] !== 0) {
            continue;
        }
        if ($datos !== false) {
            $out[$nombre] = $datos;
        }
    }
    return $out;
}

/** Lee la PRIMERA hoja de un .xlsx. Filas como arrays (indice 0 = columna A). */
function leerXlsx(string $ruta): array
{
    $zip = _zipLeer((string)file_get_contents($ruta));

    // Textos compartidos
    $compartidos = [];
    if (isset($zip['xl/sharedStrings.xml'])) {
        $sx = simplexml_load_string($zip['xl/sharedStrings.xml']);
        foreach ($sx->si as $si) {
            if (isset($si->t)) {
                $compartidos[] = (string)$si->t;
            } else {
                $t = '';
                foreach ($si->r as $r) { $t .= (string)$r->t; }
                $compartidos[] = $t;
            }
        }
    }

    // Primera hoja segun el libro (o sheet1.xml)
    $hoja = 'xl/worksheets/sheet1.xml';
    if (isset($zip['xl/workbook.xml'], $zip['xl/_rels/workbook.xml.rels'])) {
        $wb = simplexml_load_string($zip['xl/workbook.xml']);
        $rels = simplexml_load_string($zip['xl/_rels/workbook.xml.rels']);
        $primera = $wb->sheets->sheet[0] ?? null;
        if ($primera) {
            $rid = (string)$primera->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            foreach ($rels->Relationship as $r) {
                if ((string)$r['Id'] === $rid) {
                    $t = ltrim((string)$r['Target'], '/');
                    $hoja = str_starts_with($t, 'xl/') ? $t : 'xl/' . $t;
                }
            }
        }
    }
    if (!isset($zip[$hoja])) {
        throw new RuntimeException('No se encontro ninguna hoja en el Excel.');
    }

    $sx = simplexml_load_string($zip[$hoja]);
    $filas = [];
    foreach ($sx->sheetData->row as $row) {
        $fila = [];
        foreach ($row->c as $c) {
            $ref = (string)$c['r'];
            $col = 0;
            if (preg_match('/^([A-Z]+)/', $ref, $m)) {
                foreach (str_split($m[1]) as $ch) { $col = $col * 26 + (ord($ch) - 64); }
                $col--;
            } else {
                $col = count($fila);
            }
            $t = (string)$c['t'];
            if ($t === 's') {
                $v = $compartidos[(int)$c->v] ?? '';
            } elseif ($t === 'inlineStr') {
                $v = (string)$c->is->t;
            } else {
                $v = (string)$c->v;
                // 80000.0 / 1.2E5 -> entero si es entero
                if (is_numeric($v) && (float)$v == (int)(float)$v) { $v = (string)(int)(float)$v; }
            }
            $fila[$col] = trim($v);
        }
        if ($fila) {
            $max = max(array_keys($fila));
            $filas[] = array_replace(array_fill(0, $max + 1, ''), $fila);
        }
    }
    return $filas;
}

/** Lee un archivo subido (CSV o XLSX) y devuelve [encabezados, filas asociativas]. */
function leerArchivoTabla(string $ruta, string $nombreOriginal): array
{
    $ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
    $filas = match ($ext) {
        'csv', 'txt' => leerCsv($ruta),
        'xlsx'       => leerXlsx($ruta),
        default      => throw new RuntimeException('Formato no soportado. Usa .xlsx o .csv.'),
    };
    $filas = array_values(array_filter($filas, fn($f) => implode('', $f) !== ''));
    if (count($filas) < 2) {
        throw new RuntimeException('El archivo no tiene filas de datos (la primera fila son los encabezados).');
    }
    $norm = fn($h) => mb_strtolower(trim(strtr($h, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u'])));
    $enc = array_map($norm, array_shift($filas));
    $out = [];
    foreach ($filas as $f) {
        $asoc = [];
        foreach ($enc as $i => $h) {
            if ($h !== '') { $asoc[$h] = trim((string)($f[$i] ?? '')); }
        }
        $out[] = $asoc;
    }
    return [$enc, $out];
}

/** "80.000", "$ 80,000", "80000" -> 80000 ; '' -> null */
function numeroImport(string $v): ?float
{
    $v = trim($v);
    if ($v === '' || $v === '-' || $v === '—') {
        return null;
    }
    $v = preg_replace('/[^\d,.\-]/', '', $v);
    // Formato colombiano: puntos de miles, coma decimal.
    if (preg_match('/^\-?\d{1,3}(\.\d{3})+(,\d+)?$/', $v)) {
        $v = str_replace(['.', ','], ['', '.'], $v);
    } else {
        $v = str_replace(',', '', $v);
    }
    return is_numeric($v) ? (float)$v : null;
}

/** "si", "1", "activo", "" -> true ; "no", "0", "inactivo" -> false */
function boolImport(string $v): bool
{
    return !in_array(mb_strtolower(trim($v)), ['no', '0', 'inactivo', 'false', 'n'], true);
}

/* ===================================================================== *
 *  PDF de una tabla (Dompdf) — export del catalogo
 * ===================================================================== */
function exportarPdfTabla(string $nombre, string $tituloDoc, array $columnas, array $filas, string $subtitulo = ''): void
{
    require_once __DIR__ . '/../lib/dompdf/autoload.inc.php';
    require_once __DIR__ . '/export.php';
    $logo = __DIR__ . '/../assets/img/logo-smed.png';
    $logoSrc = is_file($logo) ? 'data:image/png;base64,' . base64_encode((string)file_get_contents($logo)) : '';

    ob_start(); ?>
<html><head><meta charset="UTF-8"><style>
  @page { margin: 22px 24px; }
  body { font-family: Helvetica, Arial, sans-serif; font-size: 8.5px; color: #1d2433; }
  .cab { border-bottom: 2px solid #1769e0; padding-bottom: 6px; margin-bottom: 8px; }
  .cab img { height: 34px; float: left; margin-right: 10px; }
  h1 { font-size: 15px; margin: 0; color: #0f3d91; }
  .sub { color: #667085; font-size: 9px; }
  table { width: 100%; border-collapse: collapse; }
  th { background: #0f3d91; color: #fff; text-align: left; padding: 4px; font-size: 8px; }
  td { padding: 3px 4px; border-bottom: 1px solid #e4e7ec; vertical-align: top; }
  tr:nth-child(even) td { background: #f6f8fb; }
  .pie { position: fixed; bottom: -8px; left: 0; right: 0; text-align: center; color: #98a2b3; font-size: 7.5px; }
</style></head><body>
  <div class="cab">
    <?php if ($logoSrc): ?><img src="<?= $logoSrc ?>"><?php endif; ?>
    <h1><?= e($tituloDoc) ?></h1>
    <div class="sub"><?= e($subtitulo) ?> · Generado el <?= date('d/m/Y H:i') ?> · <?= count($filas) ?> registro(s)</div>
    <div style="clear:both"></div>
  </div>
  <table>
    <thead><tr><?php foreach ($columnas as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
      <?php foreach ($filas as $f): ?>
        <tr><?php foreach ($f as $v): ?><td><?= e((string)$v) ?></td><?php endforeach; ?></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <div class="pie">SMED Technology · Plataforma CRM · uso interno</div>
</body></html>
<?php
    $html = ob_get_clean();
    $opt = new \Dompdf\Options();
    $opt->set('isRemoteEnabled', false);
    $opt->set('defaultFont', 'Helvetica');
    $pdf = new \Dompdf\Dompdf($opt);
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4', 'landscape');
    $pdf->render();
    $pdf->stream(nombreExport($nombre) . '.pdf', ['Attachment' => true]);
    exit;
}
