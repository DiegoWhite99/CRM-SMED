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
        <span class="field--pass">
          <input type="password" name="password" id="loginPass" autocomplete="current-password" required>
          <button type="button" class="field--pass__ojo" id="btnVerPass" aria-label="Mostrar contrasena" aria-pressed="false">
            <svg class="ojo" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M1.5 12S5 5 12 5s10.5 7 10.5 7-3.5 7-10.5 7S1.5 12 1.5 12Z"/>
              <circle cx="12" cy="12" r="3.2"/>
            </svg>
            <svg class="ojo-tachado" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M3 3l18 18"/>
              <path d="M10.6 5.2C11 5.1 11.5 5 12 5c7 0 10.5 7 10.5 7-.6 1.2-1.7 2.8-3.3 4.2M6.7 6.7C4 8.3 1.5 12 1.5 12s3.5 7 10.5 7c1.3 0 2.5-.2 3.5-.7"/>
              <path d="M9.5 9.9a3.2 3.2 0 0 0 4.6 4.6"/>
            </svg>
          </button>
        </span>
      </label>
      <button type="submit" class="btn btn--primary btn--block">Entrar</button>
    </form>
  </div>
  <script>
    (function () {
      var input = document.getElementById('loginPass');
      var btn = document.getElementById('btnVerPass');
      btn.addEventListener('click', function () {
        var mostrar = input.type === 'password';
        input.type = mostrar ? 'text' : 'password';
        btn.setAttribute('aria-pressed', String(mostrar));
        btn.setAttribute('aria-label', mostrar ? 'Ocultar contrasena' : 'Mostrar contrasena');
      });
    })();
  </script>
</body>
</html>
