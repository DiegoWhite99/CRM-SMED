<?php
/**
 * CONFIGURACION DE EJEMPLO  ·  CRM SMED
 * -----------------------------------------------------------------
 * 1) Copia este archivo como  config.php  (en la misma carpeta).
 * 2) Pon los datos reales de la base de datos de Hostinger.
 * 3) config.php NO se sube a git (esta en .gitignore); vive solo
 *    en el servidor.
 */

return [
    // --- Base de datos (Hostinger -> Administracion de MySQL) ---
    'db' => [
        'host'    => 'localhost',
        'name'    => 'u938972921_crm',
        'user'    => 'u938972921_smed',
        'pass'    => 'PON_AQUI_TU_CONTRASENA',
        'charset' => 'utf8mb4',
    ],

    // --- Usuario de SOLO LECTURA para la consola SQL (sql.php) --------
    // OPCIONAL pero MUY recomendado en produccion. Crea en MySQL un usuario
    // con permiso unicamente de SELECT y ponlo aqui: aunque alguien burlara
    // la validacion de sql.php, la BD rechazaria cualquier escritura.
    //   CREATE USER 'u938972921_ro'@'localhost' IDENTIFIED BY '...';
    //   GRANT SELECT ON u938972921_crm.* TO 'u938972921_ro'@'localhost';
    // Si se omite este bloque, sql.php usa la conexion normal.
    // 'db_ro' => [
    //     'host'    => 'localhost',
    //     'name'    => 'u938972921_crm',
    //     'user'    => 'u938972921_ro',
    //     'pass'    => 'PON_AQUI_LA_CONTRASENA_DE_SOLO_LECTURA',
    //     'charset' => 'utf8mb4',
    // ],

    // --- Agente financiero (Groq): la clave va en el archivo .env -----
    //     (copia .env.example como .env y pega GROQ_API_KEY=...)

    // --- Aplicacion ---
    'app' => [
        'nombre'   => 'CRM SMED',
        'base_url' => '',          // ej. '' si esta en la raiz del subdominio
        'zona'     => 'America/Bogota',
    ],
];
