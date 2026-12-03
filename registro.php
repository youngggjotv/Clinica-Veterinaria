<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

$mensaje = '';
$tipo = '';
$v = ['usuario' => '', 'nombre' => '', 'correo' => '', 'telefono' => '', 'nombre_mascota' => '', 'especie' => 'Perro'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v['usuario']        = strtolower(trim($_POST['usuario'] ?? ''));
    $v['nombre']         = trim($_POST['nombre'] ?? '');
    $v['correo']         = strtolower(trim($_POST['correo'] ?? ''));
    $v['telefono']       = trim($_POST['telefono'] ?? '');
    $v['nombre_mascota'] = trim($_POST['nombre_mascota'] ?? '');
    $v['especie']        = $_POST['especie'] ?? 'Perro';
    $password            = $_POST['password'] ?? '';
    $consentimiento      = isset($_POST['consentimiento']) ? 1 : 0;
    $digitos             = preg_replace('/\D/', '', $v['telefono']);

    if ($v['nombre'] === '') {
        $mensaje = 'Ingrese su nombre completo.';
    } elseif ($v['nombre_mascota'] === '') {
        $mensaje = 'Ingrese el nombre de su mascota.';
    } elseif (!in_array($v['especie'], ['Perro', 'Gato', 'Exótico'], true)) {
        $mensaje = 'Seleccione una especie válida.';
    } elseif (!preg_match('/^[a-z][a-z0-9_]{3,19}$/', $v['usuario'])) {
        $mensaje = 'El usuario debe tener de 4 a 20 caracteres: letras minúsculas, números o _, y comenzar con una letra (ej. ana123).';
    } elseif (in_array($v['usuario'], ['admin', 'recepcion', 'root', 'administrador', 'veterinario'], true)) {
        $mensaje = 'Ese nombre de usuario está reservado. Elija otro.';
    } elseif (!$consentimiento) {
        $mensaje = 'Debe aceptar las Políticas de Privacidad (Ley N° 21.719) para registrarse.';
    } elseif (!filter_var($v['correo'], FILTER_VALIDATE_EMAIL)) {
        $mensaje = 'Ingrese un correo electrónico válido.';
    } elseif (!preg_match('/^\+?[0-9\s-]+$/', $v['telefono']) || strlen($digitos) < 8 || strlen($digitos) > 15) {
        $mensaje = 'El teléfono debe contener entre 8 y 15 dígitos.';
    } elseif (strlen($password) < 8) {
        $mensaje = 'La contraseña debe tener al menos 8 caracteres.';
    } else {
        try {
            $s1 = $pdo->prepare('SELECT COUNT(*) FROM tutores WHERE LOWER(correo) = ?');
            $s1->execute([$v['correo']]);
            $s2 = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE LOWER(usuario) = ?');
            $s2->execute([$v['usuario']]);

            if ((int)$s1->fetchColumn() > 0) {
                $mensaje = 'Este correo electrónico ya se encuentra registrado en VetAgenda.';
            } elseif ((int)$s2->fetchColumn() > 0) {
                $mensaje = 'Ese nombre de usuario ya está en uso. Pruebe con otro (ej. ' . $v['usuario'] . rand(10, 99) . ').';
            } else {
                $ts        = (int)(microtime(true) * 1000);
                $idTutor   = 'TUT-' . $ts;
                $idMascota = 'MAS-' . $ts;

                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO tutores (id_tutor, nombre, correo, telefono, consentimiento, fecha_registro) VALUES (?, ?, ?, ?, 1, ?)')
                    ->execute([$idTutor, $v['nombre'], $v['correo'], $v['telefono'], date('Y-m-d H:i:s')]);
                $pdo->prepare('INSERT INTO mascotas (id_mascota, id_tutor, nombre, especie) VALUES (?, ?, ?, ?)')
                    ->execute([$idMascota, $idTutor, $v['nombre_mascota'], $v['especie']]);
                $pdo->prepare("INSERT INTO usuarios (usuario, clave, nombre, rol, id_tutor) VALUES (?, ?, ?, 'cliente', ?)")
                    ->execute([$v['usuario'], password_hash($password, PASSWORD_DEFAULT), $v['nombre'], $idTutor]);
                $idUsuario = $pdo->lastInsertId();
                $pdo->commit();

                session_regenerate_id(true);
                $_SESSION['usuario_id']    = $idUsuario;
                $_SESSION['nombre']        = $v['nombre'];
                $_SESSION['correo']        = $v['correo'];
                $_SESSION['rol']           = 'cliente';
                $_SESSION['mascota_nueva'] = $v['nombre_mascota'];

                header('Location: menu_cliente.php?bienvenido=1');
                exit;
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('VetAgenda registro: ' . $e->getMessage());
            $mensaje = 'No se pudo completar el registro. Intente nuevamente.';
        }
    }
    $tipo = 'error';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro de Tutor - VetAgenda</title>
    <link rel="stylesheet" href="assets/style.css?v=4">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="login.php">
                <img src="assets/logo.png" alt="Logo VetAgenda" class="brand-img">
                <span class="brand-text"><strong>VetAgenda</strong><small>Clínica Veterinaria</small></span>
            </a>
            <a href="login.php" class="topbar-note" style="color:#fff; text-decoration:none;">← Volver al inicio de sesión</a>
        </div>
    </header>

    <main class="page" style="max-width: 640px;">
        <section class="card">
            <header class="card-head">
                <span class="tag">KAN-18 · RF-03 · RNF-01</span>
                <h2>Crear cuenta de tutor</h2>
            </header>
            <?php if ($mensaje): ?>
                <p class="mensaje <?= htmlspecialchars($tipo) ?>"><?= htmlspecialchars($mensaje) ?></p>
            <?php endif; ?>
            <form method="POST">
                <div class="form-group">
                    <label for="nombre">Nombre completo</label>
                    <input type="text" id="nombre" name="nombre" required value="<?= htmlspecialchars($v['nombre']) ?>">
                </div>
                <div class="form-group">
                    <label for="usuario">Nombre de usuario (para iniciar sesión)</label>
                    <input type="text" id="usuario" name="usuario" required minlength="4" maxlength="20"
                           pattern="[a-z][a-z0-9_]{3,19}" placeholder="Ej. ana123" autocapitalize="none"
                           value="<?= htmlspecialchars($v['usuario']) ?>">
                    <small style="color:#64748b;">4 a 20 caracteres: letras minúsculas, números o _. Ejemplo: ana123</small>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="correo">Correo electrónico</label>
                        <input type="email" id="correo" name="correo" required value="<?= htmlspecialchars($v['correo']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="telefono">Teléfono</label>
                        <input type="tel" id="telefono" name="telefono" required value="<?= htmlspecialchars($v['telefono']) ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="nombre_mascota">Nombre de la mascota</label>
                        <input type="text" id="nombre_mascota" name="nombre_mascota" required value="<?= htmlspecialchars($v['nombre_mascota']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="especie">Especie</label>
                        <select id="especie" name="especie">
                            <?php foreach (['Perro', 'Gato', 'Exótico'] as $e): ?>
                                <option value="<?= $e ?>" <?= $v['especie'] === $e ? 'selected' : '' ?>><?= $e ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label for="password">Contraseña (mínimo 8 caracteres)</label>
                    <input type="password" id="password" name="password" required minlength="8">
                </div>
                <div class="form-group" style="display:flex; align-items:center; gap:0.5rem;">
                    <input type="checkbox" id="consentimiento" name="consentimiento" style="width:auto;" required>
                    <label for="consentimiento" style="margin:0; font-weight:normal;">
                        Acepto las <a href="privacidad.php" target="_blank">Políticas de Privacidad</a> y el tratamiento de mis datos (Ley N° 21.719).
                    </label>
                </div>
                <button type="submit" class="btn btn-primary">Crear cuenta</button>
            </form>
        </section>
    </main>
    <script>
    // Sugiere un usuario (primer nombre + 2 dígitos) al escribir el nombre
    (function () {
        var n = document.getElementById('nombre'), u = document.getElementById('usuario');
        n.addEventListener('blur', function () {
            if (u.value.trim() !== '') return;
            var base = n.value.trim().split(/\s+/)[0].toLowerCase()
                .normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z]/g, '');
            if (base.length >= 2) u.value = base + (10 + Math.floor(Math.random() * 90));
        });
    })();
    </script>
    <footer class="footer-legal">
        VetAgenda © 2026 · <a href="privacidad.php">Políticas de Privacidad (Ley N° 21.719)</a>
    </footer>
</body>
</html>
