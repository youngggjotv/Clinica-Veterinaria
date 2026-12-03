<?php
require_once __DIR__ . '/../db.php';

$token  = $_GET['token'] ?? ($_POST['token'] ?? '');
$accion = $_POST['accion'] ?? '';
$mensaje = '';
$tipo = 'error';
$cita = null;
$mostrarBotones = false;

if ($token !== '' && preg_match('/^[a-f0-9]{32}$/', $token)) {
    $stmt = $pdo->prepare("
        SELECT r.id_cita, c.estado, c.fecha_hora_inicio, m.nombre AS mascota
        FROM recordatorios r
        JOIN citas c ON r.id_cita = c.id_cita
        JOIN mascotas m ON c.id_mascota = m.id_mascota
        WHERE r.token = ?
    ");
    $stmt->execute([$token]);
    $cita = $stmt->fetch();
}

if (!$cita) {
    $mensaje = 'Enlace inválido.';
} elseif (strtotime($cita['fecha_hora_inicio']) < time()) {
    $mensaje = 'Este enlace expiró porque la cita ya pasó.';
} elseif ($cita['estado'] === 'Cancelada') {
    $mensaje = 'Esta cita ya fue cancelada y su bloque horario fue liberado.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($accion, ['confirmar', 'cancelar'], true)) {
    // La acción se hace por POST: los escáneres de correo que abren enlaces (GET) no modifican la cita
    if ($accion === 'confirmar') {
        $upd = $pdo->prepare("UPDATE citas SET estado = 'Confirmada' WHERE id_cita = ? AND estado = 'Pendiente'");
        $upd->execute([$cita['id_cita']]);
        $mensaje = '¡Cita confirmada con éxito!';
    } else {
        $upd = $pdo->prepare("UPDATE citas SET estado = 'Cancelada' WHERE id_cita = ? AND estado NOT IN ('Cancelada', 'Atendida', 'No asistió')");
        $upd->execute([$cita['id_cita']]);
        $mensaje = 'La cita fue cancelada y el bloque horario quedó disponible.';
    }
    $tipo = 'success';
} else {
    $mensaje = 'Cita de ' . $cita['mascota'] . ' el ' . date('d/m/Y \a \l\a\s H:i', strtotime($cita['fecha_hora_inicio']))
             . ' (estado actual: ' . $cita['estado'] . '). ¿Qué desea hacer?';
    $tipo = 'success';
    $mostrarBotones = true;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirmación de Cita - VetAgenda</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body style="background:#f1f5f9;display:flex;justify-content:center;align-items:center;min-height:100vh;padding:1rem;">
    <div style="background:#fff;padding:2.5rem;border-radius:16px;max-width:480px;width:100%;text-align:center;box-shadow:0 4px 20px rgba(0,0,0,0.08);">
        <img src="../assets/logo.png" alt="VetAgenda" style="width:64px;height:64px;border-radius:50%;margin-bottom:1rem;">
        <h2>Gestión de Cita VetAgenda</h2>
        <div class="alert alert-<?= $tipo ?>" style="margin-top:1.2rem;"><?= htmlspecialchars($mensaje) ?></div>
        <?php if ($mostrarBotones): ?>
            <form method="POST" style="display:flex;gap:0.6rem;justify-content:center;margin-top:1rem;">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                <button type="submit" name="accion" value="confirmar" class="btn-mini btn-confirmar">Confirmar asistencia</button>
                <button type="submit" name="accion" value="cancelar" class="btn-mini btn-cancelar">Cancelar cita</button>
            </form>
        <?php endif; ?>
        <a href="../login.php" style="display:inline-block;margin-top:1rem;color:#0284c7;font-weight:600;text-decoration:none;">Ir al portal VetAgenda →</a>
    </div>
</body>
</html>
