<?php
session_start();
require_once 'db.php';

$mensaje = '';
$tipo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = trim($_POST['nombre'] ?? '');
    $correo = trim($_POST['correo'] ?? '');
    $telefono = preg_replace('/\s+/', '', $_POST['telefono'] ?? '');
    $nombre_mascota = trim($_POST['nombre_mascota'] ?? '');
    $especie = trim($_POST['especie'] ?? '');
    $password = $_POST['password'] ?? '';
    $consentimiento = isset($_POST['consentimiento']) ? 1 : 0;

    if ($nombre === '') {
        $mensaje = 'Ingrese su nombre completo.';
        $tipo = 'error';
    } elseif ($nombre_mascota === '' || $especie === '') {
        $mensaje = 'Ingrese el nombre y la especie de su mascota.';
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
            // 1. Detectar columnas reales de tutores, usuarios y mascotas
            $colsTutores = $pdo->query("SHOW COLUMNS FROM tutores")->fetchAll(PDO::FETCH_COLUMN);
            $colCorreoTutor = in_array('correo', $colsTutores, true) ? 'correo' : 'email';
            $colConsent = in_array('consentimiento', $colsTutores, true) ? 'consentimiento' : 'consentimiento_datos';
            $pkTutorRow = $pdo->query("SHOW KEYS FROM tutores WHERE Key_name = 'PRIMARY'")->fetch(PDO::FETCH_ASSOC);
            $colPkTutor = $pkTutorRow['Column_name'] ?? $colsTutores[0];

            $colsUsuarios = $pdo->query("SHOW COLUMNS FROM usuarios")->fetchAll(PDO::FETCH_COLUMN);
            $pkUserRow = $pdo->query("SHOW KEYS FROM usuarios WHERE Key_name = 'PRIMARY'")->fetch(PDO::FETCH_ASSOC);
            $colPkUser = $pkUserRow['Column_name'] ?? $colsUsuarios[0];
            foreach (['usuario', 'correo', 'email', 'username'] as $candidata) {
                if (in_array($candidata, $colsUsuarios, true)) {
                    $colLoginUser = $candidata;
                    break;
                }
            }

            $colPassUser = 'clave';
            foreach (['password', 'clave', 'contrasena', 'password_hash', 'pass'] as $candidataPass) {
                if (in_array($candidataPass, $colsUsuarios, true)) {
                    $colPassUser = $candidataPass;
                    break;
                }
            }
            $tieneNombreUser = in_array('nombre', $colsUsuarios, true);

            $colsMascotas = $pdo->query("SHOW COLUMNS FROM mascotas")->fetchAll(PDO::FETCH_COLUMN);
            $pkMascotaRow = $pdo->query("SHOW KEYS FROM mascotas WHERE Key_name = 'PRIMARY'")->fetch(PDO::FETCH_ASSOC);
            $colPkMascota = $pkMascotaRow['Column_name'] ?? $colsMascotas[0];
            $colFkTutor = in_array('id_tutor', $colsMascotas, true) ? 'id_tutor' : 'tutor_id';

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

                // 3. Calcular siguiente ID para tutores (evita error 1364 si no tiene AUTO_INCREMENT)
                $nextTutorId = (int)$pdo->query("SELECT COALESCE(MAX({$colPkTutor}), 0) + 1 FROM tutores")->fetchColumn();
                $insTutor = $pdo->prepare("INSERT INTO tutores ({$colPkTutor}, nombre, {$colCorreoTutor}, telefono, {$colConsent}) VALUES (?, ?, ?, ?, ?)");
                $insTutor->execute([$nextTutorId, $nombre, $correo, $telefono, 1]);

                // 4. Calcular siguiente ID para mascotas e insertar vinculada al tutor
                $nextMascotaId = (int)$pdo->query("SELECT COALESCE(MAX({$colPkMascota}), 0) + 1 FROM mascotas")->fetchColumn();
                $insMascota = $pdo->prepare("INSERT INTO mascotas ({$colPkMascota}, {$colFkTutor}, nombre, especie) VALUES (?, ?, ?, ?)");
                $insMascota->execute([$nextMascotaId, $nextTutorId, $nombre_mascota, $especie]);

                // 5. Calcular siguiente ID para usuarios y crear cuenta con rol 'cliente'
                $nextUserId = (int)$pdo->query("SELECT COALESCE(MAX({$colPkUser}), 0) + 1 FROM usuarios")->fetchColumn();
                $hash = password_hash($password, PASSWORD_DEFAULT);
                if ($tieneNombreUser) {
                    $insUser = $pdo->prepare("INSERT INTO usuarios ({$colPkUser}, nombre, {$colLoginUser}, {$colPassUser}, rol) VALUES (?, ?, ?, ?, 'cliente')");
                    $insUser->execute([$nextUserId, $nombre, $correo, $hash]);
                } else {
                    $insUser = $pdo->prepare("INSERT INTO usuarios ({$colPkUser}, {$colLoginUser}, {$colPassUser}, rol) VALUES (?, ?, ?, 'cliente')");
                    $insUser->execute([$nextUserId, $correo, $hash]);
                }

                $pdo->commit();

               // Iniciar sesión automáticamente con el usuario recién creado
                session_regenerate_id(true);
                $_SESSION['usuario_id']    = $nextUserId;
                $_SESSION['usuario']       = $correo;
                $_SESSION['nombre']        = $nombre;
                $_SESSION['correo']        = $correo;
                $_SESSION['rol']           = 'cliente';
                $_SESSION['tutor_id']      = $nextTutorId;
                $_SESSION['mascota_nueva'] = $nombre_mascota;

                header('Location: menu_cliente.php?bienvenido=1');
                exit;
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
            max-width: 460px;
            width: 100%;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.08);
            border: 1px solid #e2e8f0;
        }
        .register-header { text-align: center; margin-bottom: 1.5rem; }
        .register-header img { width: 64px; height: 64px; border-radius: 50%; object-fit: cover; }
        .register-header h2 { margin: 0.6rem 0 0.2rem; color: #0f172a; font-size: 1.45rem; }
        .register-header p { margin: 0; color: #64748b; font-size: 0.9rem; }
        .section-title {
            font-size: 0.82rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #0284c7;
            margin: 1.2rem 0 0.7rem;
            padding-bottom: 0.3rem;
            border-bottom: 1px solid #e2e8f0;
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.75rem;
        }
        .form-group { margin-bottom: 0.95rem; }
        .form-group label { display: block; font-size: 0.88rem; font-weight: 600; color: #334155; margin-bottom: 0.35rem; }
        .form-group input[type="text"],
        .form-group input[type="email"],
        .form-group input[type="password"],
        .form-group select {
            width: 100%;
            padding: 0.68rem 0.85rem;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 0.95rem;
            background: #ffffff;
            box-sizing: border-box;
        }
        .form-group input:focus,
        .form-group select:focus { outline: none; border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15); }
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
            <p>Registra tus datos y los de tu mascota en VetAgenda</p>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?= htmlspecialchars($tipo) ?>">
                <?= htmlspecialchars($mensaje) ?>
            </div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <div class="section-title">Datos del Tutor</div>

            <div class="form-group">
                <label for="nombre">Nombre completo</label>
                <input type="text" id="nombre" name="nombre" value="<?= htmlspecialchars($_POST['nombre'] ?? '') ?>" placeholder="Ej: Camila Soto" required>
            </div>

            <div class="form-group">
                <label for="correo">Correo electrónico único (será tu Usuario)</label>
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

            <div class="section-title">Datos de la Mascota</div>

            <div class="form-row">
                <div class="form-group">
                    <label for="nombre_mascota">Nombre de la mascota</label>
                    <input type="text" id="nombre_mascota" name="nombre_mascota" value="<?= htmlspecialchars($_POST['nombre_mascota'] ?? '') ?>" placeholder="Ej: Luna" required>
                </div>

                <div class="form-group">
                    <label for="especie">Especie</label>
                    <select id="especie" name="especie" required>
                        <option value="">Seleccione...</option>
                        <option value="Perro" <?= ($_POST['especie'] ?? '') === 'Perro' ? 'selected' : '' ?>>Perro</option>
                        <option value="Gato" <?= ($_POST['especie'] ?? '') === 'Gato' ? 'selected' : '' ?>>Gato</option>
                        <option value="Ave" <?= ($_POST['especie'] ?? '') === 'Ave' ? 'selected' : '' ?>>Ave</option>
                        <option value="Conejo" <?= ($_POST['especie'] ?? '') === 'Conejo' ? 'selected' : '' ?>>Conejo</option>
                        <option value="Exótico" <?= ($_POST['especie'] ?? '') === 'Exótico' ? 'selected' : '' ?>>Exótico</option>
                        <option value="Otro" <?= ($_POST['especie'] ?? '') === 'Otro' ? 'selected' : '' ?>>Otro</option>
                    </select>
                </div>
            </div>

            <label class="consent-box">
                <input type="checkbox" name="consentimiento" value="1" required>
                <span>
                    Autorizo el tratamiento de mis datos personales en conformidad con la <strong>Ley N° 21.719</strong> y acepto las
                    <a href="privacidad.php" target="_blank">Políticas de Privacidad</a>.
                </span>
            </label>

            <button type="submit" class="btn-submit">Registrarme y Guardar Mascota</button>
        </form>

        <div class="login-link">
            ¿Ya tienes una cuenta? <a href="login.php">Inicia sesión aquí</a>
        </div>
    </div>
</body>
</html>
