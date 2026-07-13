<?php
/**
 * SETUP INICIAL  ·  CRM SMED
 * -----------------------------------------------------------------
 * Crea el PRIMER usuario administrador.
 * Solo funciona si la tabla `usuarios` esta vacia.
 *
 * >>> IMPORTANTE: BORRA o renombra este archivo despues de usarlo. <<<
 */
require __DIR__ . '/includes/bootstrap.php';

$total = (int) db()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
if ($total > 0) {
    http_response_code(403);
    exit('Ya existe al menos un usuario. Por seguridad, borra setup.php del servidor.');
}

$error = '';
$ok = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    $nombre = trim($_POST['nombre'] ?? '');
    $email  = trim($_POST['email'] ?? '');
    $pass   = $_POST['password'] ?? '';

    if ($nombre === '' || $email === '' || strlen($pass) < 8) {
        $error = 'Completa todo. La contrasena debe tener al menos 8 caracteres.';
    } else {
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        db()->prepare(
            'INSERT INTO usuarios (nombre, email, password_hash, rol, activo) VALUES (?, ?, ?, "admin", 1)'
        )->execute([$nombre, $email, $hash]);
        $ok = true;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Setup · SMED Technology</title>
  <link rel="icon" type="image/x-icon" href="assets/img/icons/SmedOfficial.ico">
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="login-body">
  <div class="login-card">
    <div class="login-card__brand">
      <img src="assets/img/logo-nav.png" alt="SMED Technology" class="login-card__logo" width="72" height="72">
      <span class="logo">SMED TECHNOLOGY</span>
      <p>Crear administrador</p>
    </div>
    <?php if ($ok): ?>
      <div class="flash flash--ok">
        Administrador creado. <strong>Ahora BORRA setup.php del servidor</strong> y entra en
        <a href="login.php">login.php</a>.
      </div>
    <?php else: ?>
      <?php if ($error): ?><div class="flash flash--error"><?= e($error) ?></div><?php endif; ?>
      <form method="post" class="form">
        <?= csrfField() ?>
        <label class="field"><span>Nombre</span>
          <input type="text" name="nombre" required autofocus></label>
        <label class="field"><span>Correo</span>
          <input type="email" name="email" required></label>
        <label class="field"><span>Contrasena (min. 8)</span>
          <input type="password" name="password" minlength="8" required></label>
        <button type="submit" class="btn btn--primary btn--block">Crear administrador</button>
      </form>
    <?php endif; ?>
  </div>
</body>
</html>
