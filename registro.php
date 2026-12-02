<?php
require_once 'db.php';

$mensaje = '';
$tipo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = trim($_POST['nombre'] ?? '');
    $correo = trim($_POST['correo'] ?? '');
    $telefono = preg_replace('/\s+/', '', $_POST['telefono'] ?? '');
    $password = $_POST['password'] ?? '';
    $consentimiento = isset($_POST['consentimiento']) ? 1 : 0;

    if ($nombre === '') {
        $mensaje = 'Ingrese su nombre completo.';
        $tipo = 'error';
    } elseif (!$consentimiento) {
        $mensaje = 'Debe aceptar las Políticas de Privacidad (Ley N° 21.719) para registrarse.';
        $tipo = 'error';
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $mensaje = 'Ingrese un correo electrónico válido.';
        $tipo = 'error';
    } elseif (!preg_match('/^\+?[0-9]{8,15}$/', $telefono)) {
        $mensaje = 'El teléfono debe contener entre 8 y 15 dígitos.';
        $tipo = 'error';
    } elseif (strlen($password) < 6) {
        $mensaje = 'La contraseña debe tener al menos 6 caracteres.';
        $tipo = 'error';
    } else {
        try {
            // 1. Detectar columnas reales de tutores y usuarios
            $colsTutores = $pdo->query("SHOW COLUMNS FROM tutores")->fetchAll(PDO::FETCH_COLUMN);
            $colCorreoTutor = in_array('correo', $colsTutores, true) ? 'correo' : 'email';
            $colConsent = in_array('consentimiento', $colsTutores, true) ? 'consentimiento' : 'consentimiento_datos';

            $colsUsuarios = $pdo->query("SHOW COLUMNS FROM usuarios")->fetchAll(PDO::FETCH_COLUMN);
            
            // Columna de usuario/login
            $colLoginUser = 'usuario';
            foreach (['usuario', 'correo', 'email', 'username'] as $candidata) {
                if (in_array($candidata, $colsUsuarios, true)) {
                    $colLoginUser = $candidata;
                    break;
                }
            }

            // Columna de contraseña
            $colPassUser = 'clave';
            foreach (['password', 'clave', 'contrasena', 'password_hash', 'pass'] as $candidataPass) {
                if (in_array($candidataPass, $colsUsuarios, true)) {
                    $colPassUser = $candidataPass;
                    break;
                }
            }

            $tieneNombreUser = in_array('nombre', $colsUsuarios, true);

            // 2. Verificar que no exista el correo/usuario
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM tutores WHERE {$colCorreoTutor} = ?");
            $stmt->execute([$correo]);

            $stmtU = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE {$colLoginUser} = ?");
            $stmtU->execute([$correo]);

            if ((int)$stmt->fetchColumn() > 0 || (int)$stmtU->fetchColumn() > 0) {
                $mensaje = 'Este correo electrónico ya se encuentra registrado en VetAgenda.';
                $tipo = 'error';
            } else {
                $pdo->beginTransaction();

                // 3. Insertar tutor con consentimiento Ley 21.719
                $insTutor = $pdo->prepare("INSERT INTO tutores (nombre, {$colCorreoTutor}, telefono, {$colConsent}) VALUES (?, ?, ?, ?)");
                $insTutor->execute([$nombre, $correo, $telefono, 1]);

                // 4. Crear usuario asociado con rol 'cliente'
                $hash = password_hash($password, PASSWORD_DEFAULT);
                if ($tieneNombreUser) {
                    $insUser = $pdo->prepare("INSERT INTO usuarios (nombre, {$colLoginUser}, {$colPassUser}, rol) VALUES (?, ?, ?, 'cliente')");
                    $insUser->execute([$nombre, $correo, $hash]);
                } else {
                    $insUser = $pdo->prepare("INSERT INTO usuarios ({$colLoginUser}, {$colPassUser}, rol) VALUES (?, ?, 'cliente')");
                    $insUser->execute([$correo, $hash]);
                }

                $pdo->commit();

                $mensaje = '¡Cuenta creada con éxito! Ya puede iniciar sesión usando su correo como Usuario.';
                $tipo = 'success';
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $mensaje = 'No se pudo completar el registro: ' . $e->getMessage();
            $tipo = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro de Cliente - VetAgenda</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        body {
            background: #f1f5f9;
            font-family: 'Segoe UI', system-ui, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            padding: 1rem;
        }
        .register-card {
            background: #ffffff;
            padding: 2.2rem;
            border-radius: 16px;
            max-width: 440px;
            width: 100%;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.08);
            border: 1px solid #e2e8f0;
        }
        .register-header { text-align: center; margin-bottom: 1.5rem; }
        .register-header img { width: 64px; height: 64px; border-radius: 50%; object-fit: cover; }
        .register-header h2 { margin: 0.6rem 0 0.2rem; color: #0f172a; font-size: 1.45rem; }
        .register-header p { margin: 0; color: #64748b; font-size: 0.9rem; }
        .form-group { margin-bottom: 1rem; }
        .form-group label { display: block; font-size: 0.88rem; font-weight: 600; color: #334155; margin-bottom: 0.35rem; }
        .form-group input[type="text"],
        .form-group input[type="email"],
        .form-group input[type="password"] {
            width: 100%;
            padding: 0.68rem 0.85rem;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 0.95rem;
            box-sizing: border-box;
        }
        .form-group input:focus { outline: none; border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15); }
        .consent-box {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            font-size: 0.84rem;
            color: #475569;
            margin: 1.1rem 0 1.4rem;
            line-height: 1.4;
        }
        .consent-box input { margin-top: 3px; accent-color: #0284c7; }
        .consent-box a { color: #0284c7; font-weight: 600; text-decoration: none; }
        .btn-submit {
            width: 100%;
            padding: 0.78rem;
            background: #0284c7;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-size: 0.98rem;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.2s;
        }
        .btn-submit:hover { background: #0369a1; }
        .login-link { text-align: center; margin-top: 1.2rem; font-size: 0.9rem; color: #475569; }
        .login-link a { color: #0284c7; font-weight: 600; text-decoration: none; }
    </style>
</head>
<body>
    <div class="register-card">
        <div class="register-header">
            <img src="assets/logo.png?v=2" alt="Logo VetAgenda" onerror="this.style.display='none'">
            <h2>Crear Cuenta de Tutor</h2>
            <p>Regístrate para consultar tus mascotas y citas</p>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?= htmlspecialchars($tipo) ?>">
                <?= htmlspecialchars($mensaje) ?>
            </div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <div class="form-group">
                <label for="nombre">Nombre completo</label>
                <input type="text" id="nombre" name="nombre" value="<?= htmlspecialchars($_POST['nombre'] ?? '') ?>" placeholder="Ej: Camila Soto" required>
            </div>

            <div class="form-group">
                <label for="correo">Correo electrónico único</label>
                <input type="email" id="correo" name="correo" value="<?= htmlspecialchars($_POST['correo'] ?? '') ?>" placeholder="correo@ejemplo.cl" required>
            </div>

            <div class="form-group">
                <label for="telefono">Teléfono de contacto (8 a 15 dígitos)</label>
                <input type="text" id="telefono" name="telefono" value="<?= htmlspecialchars($_POST['telefono'] ?? '') ?>" placeholder="+56912345678" required>
            </div>

            <div class="form-group">
                <label for="password">Contraseña (mínimo 6 caracteres)</label>
                <input type="password" id="password" name="password" placeholder="••••••••" required>
            </div>

            <label class="consent-box">
                <input type="checkbox" name="consentimiento" value="1" required>
                <span>
                    Autorizo el tratamiento de mis datos personales en conformidad con la <strong>Ley N° 21.719</strong> y acepto las
                    <a href="privacidad.php" target="_blank">Políticas de Privacidad</a>.
                </span>
            </label>

            <button type="submit" class="btn-submit">Registrarme en VetAgenda</button>
        </form>

        <div class="login-link">
            ¿Ya tienes una cuenta? <a href="login.php">Inicia sesión aquí</a>
        </div>
    </div>
</body>
</html>
