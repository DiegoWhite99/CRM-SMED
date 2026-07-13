<?php
/**
 * Autenticacion y sesion  ·  CRM SMED
 * Login por usuario con roles: admin | gerencia | operaciones
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/** Intenta autenticar; devuelve true si las credenciales son validas. */
function intentarLogin(string $email, string $password): bool
{
    $stmt = db()->prepare('SELECT * FROM usuarios WHERE email = ? AND activo = 1 LIMIT 1');
    $stmt->execute([$email]);
    $u = $stmt->fetch();

    if (!$u || !password_verify($password, $u['password_hash'])) {
        registrarLogLogin('login_fallido', $u['id'] ?? null, $u['nombre'] ?? $email, 'Credenciales incorrectas');
        return false;
    }

    // Re-hash si el algoritmo cambio
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        $nuevo = password_hash($password, PASSWORD_DEFAULT);
        db()->prepare('UPDATE usuarios SET password_hash = ? WHERE id = ?')
            ->execute([$nuevo, $u['id']]);
    }

    db()->prepare('UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?')->execute([$u['id']]);

    session_regenerate_id(true);
    $_SESSION['usuario'] = [
        'id'     => (int) $u['id'],
        'nombre' => $u['nombre'],
        'email'  => $u['email'],
        'rol'    => $u['rol'],
    ];
    registrarLogLogin('login', (int) $u['id'], $u['nombre'], 'Rol: ' . $u['rol']);
    return true;
}

/** Cierra la sesion. */
function logout(): void
{
    $_SESSION = [];
    session_destroy();
}

/** Usuario autenticado (o null). */
function usuarioActual(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

/** Exige sesion iniciada; si no, manda al login. */
function requireLogin(): void
{
    if (!usuarioActual()) {
        redirect('login.php');
    }
}

/** True si el usuario actual tiene alguno de los roles dados. */
function tieneRol(string ...$roles): bool
{
    $u = usuarioActual();
    return $u !== null && in_array($u['rol'], $roles, true);
}

/** Exige uno de los roles dados; si no, corta con 403. */
function requireRol(string ...$roles): void
{
    requireLogin();
    if (!tieneRol(...$roles)) {
        http_response_code(403);
        exit('No tienes permisos para esta accion.');
    }
}
