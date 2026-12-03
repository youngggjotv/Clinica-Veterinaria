<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = trim($_POST['usuario'] ?? '');
    $clave   = $_POST['clave'] ?? '';

    $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE usuario = ?');
    $stmt->execute([$usuario]);
    $user = $stmt->fetch();

    if ($user && password_verify($clave, $user['clave'])) {
        session_regenerate_id(true);
        $_SESSION['usuario_id'] = $user['id'];
        $_SESSION['nombre']     = $user['nombre'];
        $_SESSION['rol']        = $user['rol'];
        // Para tutores el usuario de acceso es su correo
        $_SESSION['correo']     = $user['rol'] === 'cliente' ? $user['usuario'] : '';

        if ($user['rol'] === 'cliente') {
            header('Location: menu_cliente.php');
        } elseif ($user['rol'] === 'admin') {
            header('Location: menu_admin.php');
        } else {
            header('Location: menu_principal.php');
        }
        exit;
    }
    $error = 'Usuario o contraseña incorrectos.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - VetAgenda</title>
    <link rel="stylesheet" href="assets/style.css?v=4">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="login.php">
                <img src="assets/logo.png" alt="Logo VetAgenda" class="brand-img">
                <span class="brand-text">
                    <strong>VetAgenda</strong>
                    <small>Clínica Veterinaria</small>
                </span>
            </a>
            <p class="topbar-note">Acceso al Sistema</p>
        </div>
    </header>

    <main class="page" style="max-width: 440px;">
        <section class="card">
            <header class="card-head">
                <span class="tag">AUTENTICACIÓN</span>
                <h2>Iniciar sesión</h2>
            </header>
            <?php if ($error): ?>
                <p class="mensaje error"><?= htmlspecialchars($error) ?></p>
            <?php endif; ?>
            <form method="POST">
                <div class="form-group">
                    <label for="usuario">Usuario</label>
                    <input type="text" id="usuario" name="usuario" required placeholder="Usuario o correo">
                </div>
                <div class="form-group">
                    <label for="clave">Contraseña</label>
                    <input type="password" id="clave" name="clave" required placeholder="••••••••">
                </div>
                <button type="submit" class="btn btn-primary">Ingresar</button>
                <p style="text-align:center;margin-top:1rem;font-size:0.9rem;">
    ¿Eres tutor nuevo? <a href="registro.php" style="color:#0284c7;font-weight:600;">Regístrate aquí</a>
</p>
            </form>
        </section>
    </main>
    <footer class="footer-legal">
        VetAgenda © 2026 · <a href="privacidad.php">Políticas de Privacidad (Ley N° 21.719)</a>
    </footer>
</body>
</html>
