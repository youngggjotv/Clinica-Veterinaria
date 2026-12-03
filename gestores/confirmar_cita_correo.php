<?php
require_once 'db.php';

$token = $_GET['token'] ?? '';
$accion = $_GET['accion'] ?? '';
$mensaje = 'Enlace inválido o expirado.';
$tipo = 'error';

if ($token !== '' && in_array($accion, ['confirmar', 'cancelar'], true)) {
    $stmt = $pdo->prepare("
        SELECT r.id_cita, c.estado, c.fecha_hora_inicio, m.nombre AS mascota
        FROM recordatorios r
        JOIN citas c ON r.id_cita = c.id_cita
        JOIN mascotas m ON c.id_mascota = m.id_mascota
        WHERE r.token = ?
    ");
    $stmt->execute([$token]);
    $cita = $stmt->fetch();

    if ($cita) {
        if ($cita['estado'] === 'Cancelada') {
            $mensaje = 'Esta cita ya fue cancelada previamente y su bloque horario fue liberado (RF-02).';
            $tipo = 'error';
        } elseif ($accion === 'confirmar') {
            $upd = $pdo->prepare("UPDATE citas SET estado = 'Confirmada' WHERE id_cita = ?");
            $upd->execute([$cita['id_cita']]);
            $mensaje = '¡Cita confirmada con éxito para ' . htmlspecialchars($cita['mascota']) . ' (' . date('d/m/Y H:i', strtotime($cita['fecha_hora_inicio'])) . ')!';
            $tipo = 'success';
        } elseif ($accion === 'cancelar') {
            $upd = $pdo->prepare("UPDATE citas SET estado = 'Cancelada' WHERE id_cita = ?");
            $upd->execute([$cita['id_cita']]);
            $mensaje = 'La cita ha sido cancelada y el bloque horario quedó disponible para otros pacientes.';
            $tipo = 'success';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Confirmación de Cita - VetAgenda</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body style="background:#f1f5f9;display:flex;justify-content:center;align-items:center;min-height:100vh;padding:1rem;">
    <div style="background:#fff;padding:2.5rem;border-radius:16px;max-width:480px;width:100%;text-align:center;box-shadow:0 4px 20px rgba(0,0,0,0.08);">
        <img src="assets/logo.png" alt="VetAgenda" style="width:64px;height:64px;border-radius:50%;margin-bottom:1rem;">
        <h2>Gestión de Cita VetAgenda</h2>
        <div class="alert alert-<?= $tipo ?>" style="margin-top:1.2rem;"><?= $mensaje ?></div>
        <a href="login.php" style="display:inline-block;margin-top:1rem;color:#0284c7;font-weight:600;text-decoration:none;">Ir al portal VetAgenda →</a>
    </div>
</body>
</html>
