<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../veterinarios_lib.php';
requerirLogin(['admin']);
asegurarEsquemaVeterinarios($pdo);

$mensaje = '';
$tipoMsg = 'success';

function usuarioLibre(PDO $pdo, string $usuario, ?int $excluirId = null): bool {
    $st = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE LOWER(usuario) = LOWER(?) AND id <> ?');
    $st->execute([$usuario, $excluirId ?? 0]);
    return (int)$st->fetchColumn() === 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    try {
        if (!csrfValido()) {
            throw new RuntimeException('Sesión expirada. Recarga la página e inténtalo de nuevo.');
        }

        if ($accion === 'crear') {
            $nombre = trim($_POST['nombre'] ?? '');
            $espec  = trim($_POST['especialidad'] ?? '');
            $usr    = trim($_POST['usuario'] ?? '');
            $clave  = $_POST['clave'] ?? '';
            if ($nombre === '' || $usr === '' || strlen($clave) < 8) {
                throw new RuntimeException('Completa nombre y usuario. La contraseña debe tener al menos 8 caracteres.');
            }
            if (!usuarioLibre($pdo, $usr)) {
                throw new RuntimeException('Ese nombre de usuario ya existe.');
            }
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO usuarios (usuario, clave, nombre, rol) VALUES (?, ?, ?, ?)')
                ->execute([$usr, password_hash($clave, PASSWORD_DEFAULT), $nombre, 'veterinario']);
            $idUsuario = (int)$pdo->lastInsertId();
            $nuevoId = (string)(1 + (int)$pdo->query('SELECT COALESCE(MAX(CAST(id_veterinario AS UNSIGNED)), 0) FROM veterinarios')->fetchColumn());
            $pdo->prepare('INSERT INTO veterinarios (id_veterinario, nombre, especialidad, id_usuario) VALUES (?, ?, ?, ?)')
                ->execute([$nuevoId, $nombre, $espec !== '' ? $espec : null, $idUsuario]);
            $pdo->commit();
            $mensaje = "Veterinario $nombre registrado con acceso al sistema.";

        } elseif ($accion === 'actualizar') {
            $idVet  = (string)($_POST['id_veterinario'] ?? '');
            $nombre = trim($_POST['nombre'] ?? '');
            $espec  = trim($_POST['especialidad'] ?? '');
            $usr    = trim($_POST['usuario'] ?? '');
            $clave  = $_POST['clave'] ?? '';

            $st = $pdo->prepare('SELECT * FROM veterinarios WHERE id_veterinario = ?');
            $st->execute([$idVet]);
            $vet = $st->fetch();
            if (!$vet) throw new RuntimeException('Veterinario no encontrado.');
            if ($nombre === '') throw new RuntimeException('El nombre no puede estar vacío.');
            if ($clave !== '' && strlen($clave) < 8) throw new RuntimeException('La nueva contraseña debe tener al menos 8 caracteres.');

            $pdo->beginTransaction();
            $pdo->prepare('UPDATE veterinarios SET nombre = ?, especialidad = ? WHERE id_veterinario = ?')
                ->execute([$nombre, $espec !== '' ? $espec : null, $idVet]);

            if ($vet['id_usuario'] !== null) {
                $idUsuario = (int)$vet['id_usuario'];
                if ($usr !== '') {
                    if (!usuarioLibre($pdo, $usr, $idUsuario)) throw new RuntimeException('Ese nombre de usuario ya existe.');
                    $pdo->prepare('UPDATE usuarios SET usuario = ?, nombre = ? WHERE id = ?')->execute([$usr, $nombre, $idUsuario]);
                }
                if ($clave !== '') {
                    $pdo->prepare('UPDATE usuarios SET clave = ? WHERE id = ?')
                        ->execute([password_hash($clave, PASSWORD_DEFAULT), $idUsuario]);
                }
            } elseif ($usr !== '' && $clave !== '') {
                // Veterinario sin cuenta: se le crea una
                if (!usuarioLibre($pdo, $usr)) throw new RuntimeException('Ese nombre de usuario ya existe.');
                $pdo->prepare('INSERT INTO usuarios (usuario, clave, nombre, rol) VALUES (?, ?, ?, ?)')
                    ->execute([$usr, password_hash($clave, PASSWORD_DEFAULT), $nombre, 'veterinario']);
                $pdo->prepare('UPDATE veterinarios SET id_usuario = ? WHERE id_veterinario = ?')
                    ->execute([(int)$pdo->lastInsertId(), $idVet]);
            }
            $pdo->commit();
            $mensaje = "Datos de $nombre actualizados.";

        } elseif ($accion === 'eliminar') {
            $idVet = (string)($_POST['id_veterinario'] ?? '');
            $st = $pdo->prepare('SELECT COUNT(*) FROM citas WHERE id_veterinario = ?');
            $st->execute([$idVet]);
            if ((int)$st->fetchColumn() > 0) {
                throw new RuntimeException('No se puede eliminar: tiene citas asociadas.');
            }
            $st = $pdo->prepare('SELECT id_usuario FROM veterinarios WHERE id_veterinario = ?');
            $st->execute([$idVet]);
            $idUsuario = $st->fetchColumn();
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM veterinarios WHERE id_veterinario = ?')->execute([$idVet]);
            if ($idUsuario) {
                $pdo->prepare("DELETE FROM usuarios WHERE id = ? AND rol = 'veterinario'")->execute([(int)$idUsuario]);
            }
            $pdo->commit();
            $mensaje = 'Veterinario eliminado.';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $tipoMsg = 'error';
        $mensaje = $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo completar la operación.';
        if (!($e instanceof RuntimeException)) error_log('VetAgenda veterinarios: ' . $e->getMessage());
    }
}

$veterinarios = $pdo->query('
    SELECT v.*, u.usuario
    FROM veterinarios v LEFT JOIN usuarios u ON u.id = v.id_usuario
    ORDER BY CAST(v.id_veterinario AS UNSIGNED)
')->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mantenedor de Veterinarios - VetAgenda</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="../menu_admin.php">
                <img src="../assets/logo.png" alt="Logo" class="brand-img">
                <span class="brand-text"><strong>VetAgenda</strong><small>Mantenedor de Veterinarios</small></span>
            </a>
            <a href="../menu_admin.php" class="topbar-note" style="color:#fff; text-decoration:none;">← Volver</a>
        </div>
    </header>

    <main class="page">
        <?php if ($mensaje): ?>
            <p class="alert alert-<?= $tipoMsg === 'error' ? 'error' : 'success' ?>"><?= htmlspecialchars($mensaje) ?></p>
        <?php endif; ?>

        <div class="layout">
            <section class="card">
                <header class="card-head">
                    <span class="tag">ACCESO DOCTORES</span>
                    <h2>Registrar veterinario</h2>
                </header>
                <form method="POST" autocomplete="off">
                    <?= csrfCampo() ?>
                    <input type="hidden" name="accion" value="crear">
                    <div class="form-group">
                        <label>Nombre completo</label>
                        <input type="text" name="nombre" required maxlength="100">
                    </div>
                    <div class="form-group">
                        <label>Especialidad (opcional)</label>
                        <input type="text" name="especialidad" maxlength="120">
                    </div>
                    <div class="form-group">
                        <label>Usuario</label>
                        <input type="text" name="usuario" required maxlength="120" placeholder="Ej. ana.perez">
                    </div>
                    <div class="form-group">
                        <label>Contraseña (mín. 8 caracteres)</label>
                        <input type="password" name="clave" required minlength="8" autocomplete="new-password">
                    </div>
                    <button type="submit" class="btn btn-primary">Registrar veterinario</button>
                </form>
            </section>

            <section class="card card-ancha">
                <header class="card-head">
                    <h2>Veterinarios registrados</h2>
                </header>
                <?php if (empty($veterinarios)): ?>
                    <p class="vacio">Aún no hay veterinarios registrados.</p>
                <?php endif; ?>
                <?php foreach ($veterinarios as $v): ?>
                    <div class="vet-item">
                        <h3><?= htmlspecialchars($v['nombre']) ?>
                            <small>(ID <?= htmlspecialchars($v['id_veterinario']) ?><?= $v['id_usuario'] === null ? ' · sin cuenta de acceso' : '' ?>)</small>
                        </h3>
                        <form method="POST" autocomplete="off">
                            <?= csrfCampo() ?>
                            <input type="hidden" name="accion" value="actualizar">
                            <input type="hidden" name="id_veterinario" value="<?= htmlspecialchars($v['id_veterinario']) ?>">
                            <div class="vet-acceso">
                                <div class="form-group">
                                    <label>Nombre</label>
                                    <input type="text" name="nombre" value="<?= htmlspecialchars($v['nombre']) ?>" required maxlength="100">
                                </div>
                                <div class="form-group">
                                    <label>Especialidad</label>
                                    <input type="text" name="especialidad" value="<?= htmlspecialchars($v['especialidad'] ?? '') ?>" maxlength="120">
                                </div>
                                <div class="form-group">
                                    <label>Usuario</label>
                                    <input type="text" name="usuario" value="<?= htmlspecialchars($v['usuario'] ?? '') ?>" maxlength="120">
                                </div>
                                <div class="form-group">
                                    <label>Nueva contraseña</label>
                                    <input type="password" name="clave" minlength="8" placeholder="Dejar vacío para no cambiar" autocomplete="new-password">
                                </div>
                                <button type="submit" class="btn-mini btn-confirmar">Guardar cambios</button>
                            </div>
                        </form>
                        <form method="POST" onsubmit="return confirm('¿Eliminar a este veterinario y su cuenta?');" style="margin-top:0.5rem;">
                            <?= csrfCampo() ?>
                            <input type="hidden" name="accion" value="eliminar">
                            <input type="hidden" name="id_veterinario" value="<?= htmlspecialchars($v['id_veterinario']) ?>">
                            <button type="submit" class="btn-mini btn-cancelar">Eliminar</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </section>
        </div>
    </main>
</body>
</html>
