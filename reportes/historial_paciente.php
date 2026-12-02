<?php
require_once '../auth.php';
require_once '../db.php';

$id_mascota = isset($_GET['id_mascota']) ? (int)$_GET['id_mascota'] : 0;
$rol = $_SESSION['rol'] ?? 'recepcionista';
$correo_sesion = $_SESSION['correo'] ?? '';

// Si es cliente, solo puede listar sus propias mascotas; si es clínica, lista todas
if ($rol === 'cliente') {
    $stmtMascotas = $pdo->prepare("
        SELECT m.id_mascota, m.nombre, m.especie, t.nombre AS tutor_nombre
        FROM mascotas m
        JOIN tutores t ON m.id_tutor = t.id_tutor
        WHERE t.correo = ?
        ORDER BY m.nombre ASC
    ");
    $stmtMascotas->execute([$correo_sesion]);
} else {
    $stmtMascotas = $pdo->query("
        SELECT m.id_mascota, m.nombre, m.especie, t.nombre AS tutor_nombre
        FROM mascotas m
        JOIN tutores t ON m.id_tutor = t.id_tutor
        ORDER BY t.nombre ASC, m.nombre ASC
    ");
}
$mascotas = $stmtMascotas->fetchAll();

$historial = [];
$paciente_actual = null;

if ($id_mascota > 0) {
    foreach ($mascotas as $m) {
        if ((int)$m['id_mascota'] === $id_mascota) {
            $paciente_actual = $m;
            break;
        }
    }

    if ($paciente_actual) {
        $stmtHist = $pdo->prepare("
            SELECT c.id_cita, c.fecha_hora_inicio, c.fecha_hora_fin, c.estado,
                   s.nombre_servicio, s.duracion_minutos,
                   v.nombre AS veterinario_nombre
            FROM citas c
            LEFT JOIN servicios s ON c.id_servicio = s.id_servicio
            LEFT JOIN veterinarios v ON c.id_veterinario = v.id_veterinario
            WHERE c.id_mascota = ?
            ORDER BY c.fecha_hora_inicio DESC
        ");
        $stmtHist->execute([$id_mascota]);
        $historial = $stmtHist->fetchAll();
    }
}
$volver = ($rol === 'cliente') ? '../menu_cliente.php' : '../menu_principal.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Historial Clínico por Paciente - VetAgenda</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    <header style="background:linear-gradient(90deg,#0284c7,#0ea5e9);color:#fff;padding:1rem 2rem;display:flex;justify-content:space-between;align-items:center;">
        <div style="display:flex;align-items:center;gap:12px;">
            <img src="../assets/logo.png" alt="Logo" style="width:40px;height:40px;border-radius:50%;background:#fff;">
            <strong>VetAgenda · Historial por Paciente</strong>
        </div>
        <a href="<?= $volver ?>" style="color:#fff;text-decoration:none;background:rgba(255,255,255,0.2);padding:0.5rem 1rem;border-radius:8px;">← Volver al menú</a>
    </header>

    <main style="max-width:1000px;margin:2rem auto;padding:0 1rem;">
        <div style="background:#fff;padding:1.5rem;border-radius:14px;box-shadow:0 2px 12px rgba(0,0,0,0.05);margin-bottom:1.5rem;">
            <h2>Consultar Historial de Atenciones</h2>
            <form method="GET" style="display:flex;gap:12px;flex-wrap:wrap;margin-top:1rem;">
                <select name="id_mascota" required style="flex:1;min-width:260px;padding:0.65rem;border-radius:8px;border:1px solid #cbd5e1;">
                    <option value="">-- Seleccione un paciente (Mascota / Tutor) --</option>
                    <?php foreach ($mascotas as $m): ?>
                        <option value="<?= $m['id_mascota'] ?>" <?= $id_mascota === (int)$m['id_mascota'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($m['nombre'] . ' (' . $m['especie'] . ') — Tutor: ' . $m['tutor_nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" style="padding:0.65rem 1.4rem;background:#0284c7;color:#fff;border:none;border-radius:8px;font-weight:600;cursor:pointer;">Ver Historial</button>
            </form>
        </div>

        <?php if ($paciente_actual): ?>
            <div style="background:#fff;padding:1.5rem;border-radius:14px;box-shadow:0 2px 12px rgba(0,0,0,0.05);">
                <h3 style="margin-bottom:0.3rem;">Ficha de <?= htmlspecialchars($paciente_actual['nombre']) ?> (<?= htmlspecialchars($paciente_actual['especie']) ?>)</h3>
                <p style="color:#64748b;margin-bottom:1.2rem;">Tutor responsable: <strong><?= htmlspecialchars($paciente_actual['tutor_nombre']) ?></strong> · Total de registros: <?= count($historial) ?></p>

                <?php if (empty($historial)): ?>
                    <p style="color:#64748b;">Este paciente aún no registra citas en el historial.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table style="width:100%;border-collapse:collapse;text-align:left;">
                            <thead style="background:#f8fafc;border-bottom:2px solid #e2e8f0;">
                                <tr>
                                    <th style="padding:0.85rem;">Fecha y Hora</th>
                                    <th style="padding:0.85rem;">Servicio</th>
                                    <th style="padding:0.85rem;">Duración</th>
                                    <th style="padding:0.85rem;">Veterinario</th>
                                    <th style="padding:0.85rem;">Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($historial as $h): ?>
                                    <tr style="border-bottom:1px solid #f1f5f9;">
                                        <td style="padding:0.85rem;"><?= date('d/m/Y H:i', strtotime($h['fecha_hora_inicio'])) ?></td>
                                        <td style="padding:0.85rem;"><?= htmlspecialchars($h['nombre_servicio'] ?? 'Consulta General') ?></td>
                                        <td style="padding:0.85rem;"><?= (int)($h['duracion_minutos'] ?? 30) ?> min</td>
                                        <td style="padding:0.85rem;"><?= htmlspecialchars($h['veterinario_nombre'] ?? 'Asignado') ?></td>
                                        <td style="padding:0.85rem;">
                                            <span class="badge-estado estado-<?= strtolower($h['estado']) ?>">
                                                <?= htmlspecialchars($h['estado']) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
