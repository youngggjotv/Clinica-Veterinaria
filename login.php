<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/veterinarios_lib.php';

$error = '';

// Garantiza la tabla de veterinarios y sus cuentas iniciales aunque db.php no se haya actualizado en el servidor
try { asegurarEsquemaVeterinarios($pdo); } catch (Throwable $e) { error_log('VetAgenda login: ' . $e->getMessage()); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = trim($_POST['usuario'] ?? '');
    $clave   = $_POST['clave'] ?? '';

    
    $stmt = $pdo->prepare('SELECT u.*, t.correo AS tutor_correo
                           FROM usuarios u LEFT JOIN tutores t ON t.id_tutor = u.id_tutor
                           WHERE LOWER(u.usuario) = LOWER(?) OR LOWER(t.correo) = LOWER(?)
                           ORDER BY (LOWER(u.usuario) = LOWER(?)) DESC LIMIT 1');
    $stmt->execute([$usuario, $usuario, $usuario]);
    $user = $stmt->fetch();

    if ($user && password_verify($clave, $user['clave'])) {
        session_regenerate_id(true);
        $_SESSION['usuario_id'] = $user['id'];
        $_SESSION['nombre']     = $user['nombre'];
        $_SESSION['rol']        = $user['rol'];
        // El portal del tutor filtra por el correo de su ficha de tutor
        $correoTutor = $user['tutor_correo'] ?? '';
        if ($correoTutor === '' && strpos($user['usuario'], '@') !== false) {
            $correoTutor = $user['usuario']; // cuentas antiguas
        }
        $_SESSION['correo'] = $user['rol'] === 'cliente' ? $correoTutor : '';

        header('Location: ' . urlPanelPorRol($user['rol']));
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
            <a class="brand" href="quienes_somos.php">
                <img src="assets/logo.png" alt="Logo VetAgenda" class="brand-img">
                <span class="brand-text">
                    <strong>VetAgenda</strong>
                    <small>Clínica Veterinaria</small>
                </span>
            </a>
            <a href="quienes_somos.php" class="topbar-note" style="color:#fff; text-decoration:none;">← Volver al inicio</a>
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
                    <label for="usuario">Usuario (o correo registrado)</label>
                    <input type="text" id="usuario" name="usuario" required placeholder="Ej. ana123">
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
