<?php
session_start();
require_once 'db.php';

$mensaje = '';
$tipo = '';

function siguienteId(PDO $pdo, string $tabla, string $prefijoDefault): array {
    $cols = $pdo->query("SHOW COLUMNS FROM `{$tabla}`")->fetchAll(PDO::FETCH_ASSOC);
    $pkCol = $cols[0]['Field'];
    $pkType = strtolower($cols[0]['Type']);
    $isAuto = stripos($cols[0]['Extra'] ?? '', 'auto_increment') !== false;

    foreach ($cols as $c) {
        if (($c['Key'] ?? '') === 'PRI') {
            $pkCol = $c['Field'];
            $pkType = strtolower($c['Type']);
            $isAuto = stripos($c['Extra'] ?? '', 'auto_increment') !== false;
            break;
        }
    }

    if ($isAuto) {
        return ['col' => $pkCol, 'val' => null, 'auto' => true];
    }

    $esNumerico = preg_match('/^(tiny|small|medium|big)?int/', $pkType) === 1;

    if ($esNumerico) {
        $next = (int)$pdo->query("SELECT COALESCE(MAX(`{$pkCol}`), 0) + 1 FROM `{$tabla}`")->fetchColumn();
        return ['col' => $pkCol, 'val' => $next, 'auto' => false];
    }

    // Si es VARCHAR/CHAR: inspeccionar los valores existentes para mantener el formato (ej. T-001 o 1)
    $vals = $pdo->query("SELECT `{$pkCol}` FROM `{$tabla}`")->fetchAll(PDO::FETCH_COLUMN);
    $maxNum = 0;
    $prefijo = $prefijoDefault;
    $padLen = 3;
    $tienePrefijo = false;

    foreach ($vals as $v) {
        if (preg_match('/^([A-Za-z_-]*)(\d+)$/', (string)$v, $m)) {
            $num = (int)$m[2];
            if ($num >= $maxNum) {
                $maxNum = $num;
                if ($m[1] !== '') {
                    $prefijo = $m[1];
                    $tienePrefijo = true;
                    $padLen = max(3, strlen($m[2]));
                }
            }
        }
    }

    $nuevoNum = $maxNum + 1;
    $nuevoId = $tienePrefijo
        ? $prefijo . str_pad((string)$nuevoNum, $padLen, '0', STR_PAD_LEFT)
        : (string)$nuevoNum;

    return ['col' => $pkCol, 'val' => $nuevoId, 'auto' => false];
}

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

            $colsUsuarios = $pdo->query("SHOW COLUMNS FROM usuarios")->fetchAll(PDO::FETCH_COLUMN);
            $colLoginUser = 'usuario';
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

                // 3. Insertar tutor (INT, VARCHAR o AUTO_INCREMENT)
                $pkTutor = siguienteId($pdo, 'tutores', 'T-');
                if ($pkTutor['auto']) {
                    $insTutor = $pdo->prepare("INSERT INTO tutores (nombre, {$colCorreoTutor}, telefono, {$colConsent}) VALUES (?, ?, ?, ?)");
                    $insTutor->execute([$nombre, $correo, $telefono, 1]);
                    $idTutorNuevo = $pdo->lastInsertId();
                } else {
                    $idTutorNuevo = $pkTutor['val'];
                    $insTutor = $pdo->prepare("INSERT INTO tutores (`{$pkTutor['col']}`, nombre, {$colCorreoTutor}, telefono, {$colConsent}) VALUES (?, ?, ?, ?, ?)");
                    $insTutor->execute([$idTutorNuevo, $nombre, $correo, $telefono, 1]);
                }

                // 4. Insertar mascota vinculada al tutor
                $pkMascota = siguienteId($pdo, 'mascotas', 'M-');
                if ($pkMascota['auto']) {
                    $insMascota = $pdo->prepare("INSERT INTO mascotas ({$colFkTutor}, nombre, especie) VALUES (?, ?, ?)");
                    $insMascota->execute([$idTutorNuevo, $nombre_mascota, $especie]);
                } else {
                    $insMascota = $pdo->prepare("INSERT INTO mascotas (`{$pkMascota['col']}`, {$colFkTutor}, nombre, especie) VALUES (?, ?, ?, ?)");
                    $insMascota->execute([$pkMascota['val'], $idTutorNuevo, $nombre_mascota, $especie]);
                }

                // 5. Insertar usuario con rol 'cliente'
                $pkUser = siguienteId($pdo, 'usuarios', 'U-');
                $hash = password_hash($password, PASSWORD_DEFAULT);
                if ($pkUser['auto']) {
                    if ($tieneNombreUser) {
                        $insUser = $pdo->prepare("INSERT INTO usuarios (nombre, {$colLoginUser}, {$colPassUser}, rol) VALUES (?, ?, ?, 'cliente')");
                        $insUser->execute([$nombre, $correo, $hash]);
                    } else {
                        $insUser = $pdo->prepare("INSERT INTO usuarios ({$colLoginUser}, {$colPassUser}, rol) VALUES (?, ?, 'cliente')");
                        $insUser->execute([$correo, $hash]);
                    }
                    $idUserNuevo = $pdo->lastInsertId();
                } else {
                    $idUserNuevo = $pkUser['val'];
                    if ($tieneNombreUser) {
                        $insUser = $pdo->prepare("INSERT INTO usuarios (`{$pkUser['col']}`, nombre, {$colLoginUser}, {$colPassUser}, rol) VALUES (?, ?, ?, ?, 'cliente')");
                        $insUser->execute([$idUserNuevo, $nombre, $correo, $hash]);
                    } else {
                        $insUser = $pdo->prepare("INSERT INTO usuarios (`{$pkUser['col']}`, {$colLoginUser}, {$colPassUser}, rol) VALUES (?, ?, ?, 'cliente')");
                        $insUser->execute([$idUserNuevo, $correo, $hash]);
                    }
                }

                $pdo->commit();

                // 6. Autologin inmediato y redirección a menu_cliente.php
                session_regenerate_id(true);
                $_SESSION['usuario_id']    = $idUserNuevo;
                $_SESSION['usuario']       = $correo;
                $_SESSION['nombre']        = $nombre;
                $_SESSION['correo']        = $correo;
                $_SESSION['rol']           = 'cliente';
                $_SESSION['tutor_id']      = $idTutorNuevo;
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
    <title>Gestor de Citas - VetAgenda</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="../menu_principal.php">
                <img src="../assets/logo.png" alt="Logo" class="brand-img">
                <span class="brand-text"><strong>VetAgenda</strong><small>Gestor de Citas</small></span>
            </a>
            <a href="../menu_principal.php" class="topbar-note" style="color:#fff; text-decoration:none;">← Volver al Menú</a>
        </div>
    </header>

    <main class="page" style="max-width: 640px;">
        <section class="card">
            <header class="card-head">
                <span class="tag">KAN-19 · RF-01 · D-01</span>
                <h2>Agendar nueva cita</h2>
            </header>
            <?php if ($mensaje): ?>
                <p class="mensaje <?= $tipoMsg ?>"><?= htmlspecialchars($mensaje) ?></p>
            <?php endif; ?>
            <form method="POST">
                <div class="form-group">
                    <label>Mascota (Paciente)</label>
                    <select name="id_mascota" required>
                        <option value="">Seleccione una mascota...</option>
                        <?php foreach ($mascotas as $m): ?>
                            <option value="<?= htmlspecialchars($m['id_mascota']) ?>">
                                <?= htmlspecialchars($m['nombre']) ?> (<?= htmlspecialchars($m['especie']) ?>) - Tutor: <?= htmlspecialchars($m['tutor_nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Veterinario/a</label>
                        <select name="id_veterinario" required>
                            <?php foreach ($VETERINARIOS as $idV => $nomV): ?>
                                <option value="<?= htmlspecialchars($idV) ?>"><?= htmlspecialchars($nomV) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tipo de Cita</label>
                        <select name="cita_tipo" required>
                            <?php foreach ($servicios as $s): ?>
                                <option value="<?= htmlspecialchars($s['nombre_servicio']) ?>">
                                    <?= htmlspecialchars($s['nombre_servicio']) ?> (<?= (int)$s['duracion_minutos'] ?> min)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Fecha</label>
                        <input type="date" name="fecha" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Hora de inicio</label>
                        <input type="time" name="hora" value="10:00" min="09:00" max="17:30" required>
                    </div>
                </div>
                <p class="hint">La hora de término se calcula automáticamente según la duración del servicio (D-01) y el sistema rechaza solapamientos (RF-01).</p>
                <button type="submit" class="btn btn-primary">Generar Cita</button>
            </form>
        </section>
    </main>
</body>
</html>
