<?php
require __DIR__ . '/includes/bootstrap.php';

if (usuarioActual()) {
    redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    if ($email === '' || $pass === '') {
        $error = 'Escribe tu correo y contrasena.';
    } elseif (intentarLogin($email, $pass)) {
        redirect('index.php');
    } else {
        $error = 'Credenciales incorrectas o usuario inactivo.';
    }
}

$titulo = 'Iniciar sesion';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Iniciar sesion · CRM SMED</title>
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="login-body">
  <div class="login-card">
    <div class="login-card__brand">
      <span class="logo">SMED</span>
      <p>Plataforma interna</p>
    </div>
    <?php if ($error): ?>
      <div class="flash flash--error"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post" class="form">
      <?= csrfField() ?>
      <label class="field">
        <span>Correo</span>
        <input type="email" name="email" autocomplete="username" required autofocus>
      </label>
      <label class="field">
        <span>Contrasena</span>
        <input type="password" name="password" autocomplete="current-password" required>
      </label>
      <button type="submit" class="btn btn--primary btn--block">Entrar</button>
    </form>
  </div>
</body>
</html>
