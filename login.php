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
  <title>Iniciar sesion · SMED Technology</title>
  <link rel="icon" type="image/x-icon" href="assets/img/icons/SmedOfficial.ico">
  <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
  <link rel="stylesheet" href="assets/css/app.css?v=<?= @filemtime(__DIR__ . '/assets/css/app.css') ?: time() ?>">
</head>
<body class="login-body">
  <div class="login-card">
    <div class="login-card__brand">
      <img src="assets/img/logo-nav.png" alt="SMED Technology" class="login-card__logo" width="72" height="72">
      <span class="logo">SMED TECHNOLOGY</span>
      <p>Plataforma CRM</p>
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
