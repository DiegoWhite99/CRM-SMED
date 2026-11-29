<?php
/**
 * ADMIN · Usuarios y permisos  ·  CRM SMED
 * Crear usuarios, activarlos/desactivarlos, eliminarlos y decidir con
 * casillas a que puede entrar cada uno.
 */
require __DIR__ . '/includes/bootstrap.php';
requierePermiso('usuarios');

$yo = (int) usuarioActual()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    $op = $_POST['op'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    /* --- Crear / editar --------------------------------------------- */
    if ($op === 'guardar') {
        $nombre = trim($_POST['nombre'] ?? '');
        $email  = trim($_POST['email'] ?? '');
        $pass   = $_POST['password'] ?? '';
        $rol    = in_array($_POST['rol'] ?? '', ['admin','gerencia','operaciones'], true) ? $_POST['rol'] : 'operaciones';
        $activo = isset($_POST['activo']) ? 1 : 0;
        $perms  = array_intersect((array)($_POST['permisos'] ?? []), todosLosPermisos());

        if ($nombre === '' || $email === '') {
            flash('Nombre y correo son obligatorios.', 'error');
            redirect('usuarios.php');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('Ese correo no es valido.', 'error');
            redirect('usuarios.php');
        }
        if ($id === 0 && strlen($pass) < 8) {
            flash('La contrasena debe tener al menos 8 caracteres.', 'error');
            redirect('usuarios.php');
        }
        if ($id > 0 && $pass !== '' && strlen($pass) < 8) {
            flash('La contrasena nueva debe tener al menos 8 caracteres.', 'error');
            redirect('usuarios.php');
        }
        // Un admin no puede quitarse a si mismo el rol ni desactivarse:
        // seria la forma mas rapida de quedarse fuera del sistema.
        if ($id === $yo && ($rol !== 'admin' || !$activo)) {
            flash('No puedes quitarte a ti mismo el rol de admin ni desactivarte.', 'error');
            redirect('usuarios.php');
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($id > 0) {
                $pdo->prepare('UPDATE usuarios SET nombre=?, email=?, rol=?, activo=? WHERE id=?')
                    ->execute([$nombre, $email, $rol, $activo, $id]);
                if ($pass !== '') {
                    $pdo->prepare('UPDATE usuarios SET password_hash=? WHERE id=?')
                        ->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
                }
                $accion = 'editar';
            } else {
                $pdo->prepare('INSERT INTO usuarios (nombre, email, password_hash, rol, activo) VALUES (?,?,?,?,?)')
                    ->execute([$nombre, $email, password_hash($pass, PASSWORD_DEFAULT), $rol, $activo]);
                $id = (int)$pdo->lastInsertId();
                $accion = 'crear';
            }

            // Se reescribe la lista de permisos. El admin no los necesita
            // (lo puede todo), pero se guardan igual por si se le cambia el rol.
            $pdo->prepare('DELETE FROM usuario_permisos WHERE usuario_id=?')->execute([$id]);
            $ins = $pdo->prepare('INSERT INTO usuario_permisos (usuario_id, permiso) VALUES (?,?)');
            foreach ($perms as $p) {
                $ins->execute([$id, $p]);
            }

            $pdo->commit();

            if ($id === $yo) {
                olvidarPermisosEnSesion();
            }
            registrarLog($accion, 'usuario', $id,
                "$nombre <$email> · rol $rol · " . count($perms) . ' permiso(s)' . ($activo ? '' : ' · INACTIVO'),
                ['rol' => $rol, 'activo' => $activo, 'permisos' => array_values($perms)]);
            flash($accion === 'crear' ? "Usuario \"$nombre\" creado." : 'Usuario actualizado.');
        } catch (PDOException $e) {
            $pdo->rollBack();
            flash($e->getCode() === '23000' ? 'Ya existe un usuario con ese correo.' : 'Error al guardar.', 'error');
        }
        redirect('usuarios.php');
    }

    /* --- Activar / desactivar (la casilla de la lista) ---------------- */
    if ($op === 'toggle') {
        if ($id === $yo) {
            flash('No puedes desactivarte a ti mismo.', 'error');
            redirect('usuarios.php');
        }
        db()->prepare('UPDATE usuarios SET activo = 1 - activo WHERE id=?')->execute([$id]);
        $st = db()->prepare('SELECT nombre, activo FROM usuarios WHERE id=?');
        $st->execute([$id]);
        $u = $st->fetch();
        registrarLog('estado', 'usuario', $id,
            ($u['nombre'] ?? "#$id") . ' → ' . (($u['activo'] ?? 0) ? 'activo' : 'INACTIVO'));
        flash('Estado actualizado.');
        redirect('usuarios.php');
    }

    /* --- Eliminar ---------------------------------------------------- */
    if ($op === 'eliminar') {
        if ($id === $yo) {
            flash('No puedes eliminarte a ti mismo.', 'error');
            redirect('usuarios.php');
        }
        // Nunca dejar el sistema sin ningun admin activo.
        $admins = (int) db()->query("SELECT COUNT(*) FROM usuarios WHERE rol='admin' AND activo=1")->fetchColumn();
        $st = db()->prepare('SELECT nombre, rol, activo FROM usuarios WHERE id=?');
        $st->execute([$id]);
        $u = $st->fetch();
        if (!$u) { redirect('usuarios.php'); }
        if ($u['rol'] === 'admin' && $u['activo'] && $admins <= 1) {
            flash('No puedes eliminar al unico administrador activo.', 'error');
            redirect('usuarios.php');
        }

        // v2: se ARCHIVA (queda inactivo y fuera de la lista). Se restaura desde Archivo.
        archivar('usuario', [$id]);
        flash("Usuario \"{$u['nombre']}\" archivado: ya no puede entrar. Se puede restaurar desde Archivo.");
        redirect('usuarios.php');
    }
}

$usuarios = db()->query(
    'SELECT u.*, (SELECT COUNT(*) FROM usuario_permisos p WHERE p.usuario_id = u.id) AS n_perms
       FROM usuarios u WHERE u.archivado_en IS NULL ORDER BY u.activo DESC, u.nombre'
)->fetchAll();

// Permisos de cada uno, para precargar las casillas al editar.
$permsPorUsuario = [];
foreach ($usuarios as $u) {
    $permsPorUsuario[(int)$u['id']] = permisosDe((int)$u['id']);
}

$rolBadge = ['admin' => 'tag--rechazada', 'gerencia' => 'tag--fijo', 'operaciones' => 'tag--requerimientos'];

$titulo = 'Admin · Usuarios';
require __DIR__ . '/includes/layout_header.php';
?>
<div class="page-head">
  <h1>Usuarios <span class="muted">(<?= count($usuarios) ?>)</span></h1>
  <button type="button" class="btn btn--primary btn--sm" id="btnNuevoUsr">+ Nuevo usuario</button>
</div>

<p class="muted filtro-resumen">
  Cada usuario entra solo a lo que tenga marcado. El rol <strong>admin</strong> lo puede todo
  siempre (no se le pueden quitar permisos).
</p>

<div class="table-wrap">
<table class="table">
  <thead>
    <tr><th>Usuario</th><th>Rol</th><th>Permisos</th><th>Ultimo acceso</th><th>Activo</th><th></th></tr>
  </thead>
  <tbody>
    <?php foreach ($usuarios as $u):
      $esYo = (int)$u['id'] === $yo;
      $esAdmin = $u['rol'] === 'admin'; ?>
      <tr class="<?= $u['activo'] ? '' : 'row--off' ?>">
        <td>
          <strong><?= e($u['nombre']) ?></strong>
          <?php if ($esYo): ?><span class="badge">tu</span><?php endif; ?>
          <br><small class="muted"><?= e($u['email']) ?></small>
        </td>
        <td><span class="tag <?= $rolBadge[$u['rol']] ?? '' ?>"><?= e(ucfirst($u['rol'])) ?></span></td>
        <td>
          <?php if ($esAdmin): ?>
            <span class="muted">Acceso total</span>
          <?php elseif ((int)$u['n_perms'] === 0): ?>
            <span class="muted">Sin permisos</span>
          <?php else: ?>
            <?= (int)$u['n_perms'] ?> de <?= count(todosLosPermisos()) ?>
          <?php endif; ?>
        </td>
        <td class="muted"><?= $u['ultimo_acceso'] ? e(date('d/m/Y H:i', strtotime($u['ultimo_acceso']))) : '—' ?></td>
        <td>
          <form method="post" class="inline">
            <?= csrfField() ?><input type="hidden" name="op" value="toggle">
            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <label class="switch" title="<?= $esYo ? 'No puedes desactivarte a ti mismo' : 'Activar / desactivar' ?>">
              <input type="checkbox" <?= $u['activo'] ? 'checked' : '' ?> <?= $esYo ? 'disabled' : '' ?>
                     onchange="this.form.submit()">
              <span class="switch__pista"></span>
            </label>
          </form>
        </td>
        <td class="acciones">
          <button type="button" class="btn btn--ghost btn--xs btn-edit-usr"
                  data-json="<?= e(json_encode([
                      'id' => (int)$u['id'], 'nombre' => $u['nombre'], 'email' => $u['email'],
                      'rol' => $u['rol'], 'activo' => (int)$u['activo'],
                      'permisos' => $permsPorUsuario[(int)$u['id']],
                  ], JSON_UNESCAPED_UNICODE)) ?>">Editar</button>
          <?php if (!$esYo): ?>
            <form method="post" class="inline" onsubmit="return confirm('¿Archivar a <?= e($u['nombre']) ?>? Queda sin acceso; se puede restaurar desde Archivo.');">
              <?= csrfField() ?><input type="hidden" name="op" value="eliminar">
              <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
              <button class="btn btn--danger btn--xs">Archivar</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>

<!-- Panel de alta / edicion -->
<div class="modal" id="usrModal" hidden>
  <div class="modal__card">
    <h2 id="usrTitulo">Nuevo usuario</h2>
    <form method="post" class="form">
      <?= csrfField() ?>
      <input type="hidden" name="op" value="guardar">
      <input type="hidden" name="id" id="u_id" value="0">

      <div class="modal__cuerpo">
        <div class="grid-2">
          <label class="field"><span>Nombre *</span>
            <input type="text" name="nombre" id="u_nombre" required></label>
          <label class="field"><span>Correo *</span>
            <input type="email" name="email" id="u_email" required autocomplete="off"></label>
          <label class="field"><span id="u_passLbl">Contrasena * (min. 8)</span>
            <input type="password" name="password" id="u_password" minlength="8" autocomplete="new-password"></label>
          <label class="field"><span>Rol</span>
            <select name="rol" id="u_rol">
              <option value="operaciones">Operaciones</option>
              <option value="gerencia">Gerencia</option>
              <option value="admin">Admin (acceso total)</option>
            </select></label>
        </div>

        <label class="chk" style="margin:6px 0 2px">
          <input type="checkbox" name="activo" id="u_activo" checked>
          <span><strong>Activo</strong> — puede iniciar sesion</span>
        </label>

        <div id="u_permisosBox">
          <h3 class="chk-grupo" style="border:0;margin-top:16px">A que puede entrar</h3>
          <p class="hint" id="u_avisoAdmin" hidden>
            El rol <strong>Admin</strong> tiene acceso total: las casillas no se aplican.
          </p>

          <?php foreach (PERMISOS as $grupo => $items): ?>
            <h3 class="chk-grupo"><?= e($grupo) ?></h3>
            <div class="chk-grid">
              <?php foreach ($items as $clave => [$lbl, $ayuda]): ?>
                <label class="chk" title="<?= e($ayuda) ?>">
                  <input type="checkbox" name="permisos[]" value="<?= e($clave) ?>" class="u-perm">
                  <span><?= e($lbl) ?><br><small class="muted"><?= e($ayuda) ?></small></span>
                </label>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>

          <div class="filtros" style="margin-top:12px">
            <button type="button" class="btn btn--ghost btn--sm" id="u_todos">Marcar todos</button>
            <button type="button" class="btn btn--ghost btn--sm" id="u_ninguno">Desmarcar todos</button>
          </div>
        </div>
      </div>

      <div class="modal__acciones">
        <span style="flex:1"></span>
        <button type="button" class="btn btn--ghost" id="usrCancel">Cancelar</button>
        <button type="submit" class="btn btn--primary">Guardar usuario</button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  const m = document.getElementById('usrModal');
  const rol = document.getElementById('u_rol');
  const aviso = document.getElementById('u_avisoAdmin');
  const perms = () => Array.from(document.querySelectorAll('.u-perm'));

  function pintarRol() {
    const esAdmin = rol.value === 'admin';
    aviso.hidden = !esAdmin;
    perms().forEach((c) => { c.disabled = esAdmin; });
  }
  rol.addEventListener('change', pintarRol);

  function abrir(u) {
    document.getElementById('usrTitulo').textContent = u ? 'Editar usuario' : 'Nuevo usuario';
    document.getElementById('u_id').value      = u ? u.id : 0;
    document.getElementById('u_nombre').value  = u ? u.nombre : '';
    document.getElementById('u_email').value   = u ? u.email : '';
    document.getElementById('u_activo').checked = u ? !!u.activo : true;
    rol.value = u ? u.rol : 'operaciones';

    // Al editar, la contrasena es opcional: vacia = no se cambia.
    const pass = document.getElementById('u_password');
    pass.value = '';
    pass.required = !u;
    document.getElementById('u_passLbl').textContent = u
      ? 'Contrasena nueva (dejar vacia para no cambiarla)'
      : 'Contrasena * (min. 8)';

    const marcados = u ? (u.permisos || []) : [];
    perms().forEach((c) => { c.checked = marcados.includes(c.value); });

    pintarRol();
    m.hidden = false;
    document.body.style.overflow = 'hidden';
  }
  const cerrar = () => { m.hidden = true; document.body.style.overflow = ''; };

  document.getElementById('btnNuevoUsr').addEventListener('click', () => abrir(null));
  document.querySelectorAll('.btn-edit-usr').forEach((b) =>
    b.addEventListener('click', () => abrir(JSON.parse(b.dataset.json))));
  document.getElementById('usrCancel').addEventListener('click', cerrar);
  document.getElementById('u_todos').addEventListener('click', () =>
    perms().forEach((c) => { if (!c.disabled) c.checked = true; }));
  document.getElementById('u_ninguno').addEventListener('click', () =>
    perms().forEach((c) => { c.checked = false; }));
  m.addEventListener('click', (e) => { if (e.target === m) cerrar(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !m.hidden) cerrar(); });
})();
</script>
<?php require __DIR__ . '/includes/layout_footer.php'; ?>
