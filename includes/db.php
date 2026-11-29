<?php
/**
 * Conexion PDO a MySQL  ·  CRM SMED
 * Devuelve una unica instancia compartida (singleton).
 */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $configFile = __DIR__ . '/config.php';
    if (!is_file($configFile)) {
        http_response_code(500);
        exit('Falta includes/config.php — copia config.example.php y completa los datos.');
    }
    $config = require $configFile;
    $db = $config['db'];

    if (!empty($config['app']['zona'])) {
        date_default_timezone_set($config['app']['zona']);
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        $db['host'],
        $db['name'],
        $db['charset'] ?? 'utf8mb4'
    );

    try {
        $pdo = new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        exit('No se pudo conectar a la base de datos. Revisa includes/config.php.');
    }

    return $pdo;
}

/**
 * Variables de entorno del archivo .env (raiz del proyecto). Formato KEY=valor,
 * lineas con # son comentarios. Tienen prioridad las variables reales del
 * servidor (getenv). Devuelve $defecto si no existe o esta vacia.
 */
function env(string $clave, ?string $defecto = null): ?string
{
    static $vars = null;
    if ($vars === null) {
        $vars = [];
        $ruta = __DIR__ . '/../.env';
        if (is_file($ruta)) {
            foreach (file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
                $l = trim($l);
                if ($l === '' || $l[0] === '#' || !str_contains($l, '=')) continue;
                [$k, $v] = array_map('trim', explode('=', $l, 2));
                $vars[$k] = trim($v, "\"'");
            }
        }
    }
    $real = getenv($clave);
    $v = ($real !== false && $real !== '') ? $real : ($vars[$clave] ?? '');
    return $v !== '' ? $v : $defecto;
}

/** Devuelve la configuracion completa de la app. */
function config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/config.php';
    }
    return $config;
}

/**
 * Conexion de SOLO LECTURA para la consola SQL (sql.php).
 *
 * Si config.php define un bloque 'db_ro' con un usuario MySQL que solo tenga
 * permiso SELECT, se usa ese —— es la barrera real: aunque alguien burlara la
 * validacion de sql.php, la BD rechazaria cualquier escritura.
 * Si no esta definido, cae a la conexion normal y sql.php queda protegido
 * unicamente por su validador (suficiente en local, no ideal en produccion).
 */
function dbReadOnly(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = config();
    if (empty($cfg['db_ro'])) {
        return db();
    }

    $db  = $cfg['db_ro'];
    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        $db['host'],
        $db['name'],
        $db['charset'] ?? 'utf8mb4'
    );

    try {
        $pdo = new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        return db(); // sin conexion RO, seguimos con la normal
    }

    return $pdo;
}

/** True si la consola SQL corre sobre un usuario MySQL de solo lectura. */
function tieneConexionRO(): bool
{
    return !empty(config()['db_ro']);
}
