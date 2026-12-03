<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../db.php';

$id_mascota = trim($_GET['id_mascota'] ?? '');
$rol        = $_SESSION['rol'] ?? '';
$correo     = $_SESSION['correo'] ?? '';

$mascotas = [];
$mascota_actual = null;
$citas = [];
$error_db = '';

try {
    // 1. Cargar lista de mascotas (filtrada si es cliente)
    if ($rol === 'cliente' && $correo !== '') {
        $stmt = $pdo->prepare("
            SELECT m.*, t.nombre AS tutor_nombre
            FROM mascotas m
            INNER JOIN tutores t ON m.id_tutor = t.id_tutor
            WHERE t.correo = ?
            ORDER BY m.nombre ASC
        ");
        $stmt->execute([$correo]);
    } else {
        $stmt = $pdo->query("
            SELECT m.*, t.nombre AS tutor_nombre
            FROM mascotas m
            LEFT JOIN tutores t ON m.id_tutor = t.id_tutor
            ORDER BY m.nombre ASC
        ");
    }
    $mascotas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Si se seleccionó una mascota, buscar sus datos y su historial de citas
    if ($id_mascota !== '') {
        foreach ($mascotas as $m) {
            $id_actual = (string)($m['id_mascota'] ?? $m['id'] ?? '');
            if ($id_actual === $id_mascota) {
                $mascota_actual = $m;
                break;
            }
        }

        if ($mascota_actual) {
            // Detectar columna de ordenamiento disponible en tabla citas
            $cols_stmt = $pdo->query("SHOW COLUMNS FROM citas");
            $columnas = $cols_stmt->fetchAll(PDO::FETCH_COLUMN);

            $col_fecha = in_array('fecha_hora', $columnas) ? 'fecha_hora'
                       : (in_array('fecha', $columnas) ? 'fecha' : $columnas[0]);

            $stmtCitas = $pdo->prepare("SELECT * FROM citas WHERE id_mascota = ? ORDER BY {$col_fecha} DESC");
            $stmtCitas->execute([$id_mascota]);
            $citas = $stmtCitas->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (Throwable $e) {
    $error_db = "No se pudo consultar el historial en este momento: " . $e->getMessage();
}

$volver_url = ($rol === 'cliente') ? '../menu_cliente.php' : '../menu_principal.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historial por Paciente - VetAgenda</title>
    <link rel="stylesheet" href="../assets/style.css?v=6">
</head>
<body>

<header class="topbar" style="background:#029ae5;color:#fff;padding:0.9rem 2rem;display:flex;justify-content:space-between;align-items:center;">
    <div style="display:flex;align-items:center;gap:0.8rem;">
        <img src="../assets/logo.png" alt="VetAgenda" style="height:40px;border-radius:50%;background:#fff;padding:2px;">
        <strong style="font-size:1.1rem;">VetAgenda · Historial por Paciente</strong>
    </div>
    <a href="<?= htmlspecialchars($volver_url) ?>" style="color:#fff;text-decoration:none;border:1px solid rgba(255,255,255,0.6);padding:0.45rem 1rem;border-radius:999px;font-size:0.9rem;">
        ← Volver al menú
    </a>
</header>

<main style="max-width:860px;width:92%;margin:2.2rem auto;background:#fff;padding:2rem;border-radius:16px;box-shadow:0 4px 20px rgba(15,23,42,0.06);">
    <h2 style="margin-top:0;color:#0f2942;">Consultar Historial de Atenciones</h2>

    <?php if ($error_db !== ''): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error_db) ?></div>
    <?php endif; ?>

    <?php if (empty($mascotas)): ?>
        <div class="alert alert-error">
            Aún no hay mascotas registradas asociadas a tu cuenta para consultar historial.
        </div>
    <?php else: ?>
        <form method="GET" action="historial_paciente.php" style="display:flex;gap:0.8rem;align-items:center;flex-wrap:wrap;">
            <select name="id_mascota" required style="flex:1;min-width:240px;padding:0.75rem 1rem;border:1px solid #cbd5e1;border-radius:10px;font-size:0.95rem;font-family:inherit;background:#fff;">
                <option value="">-- Selecciona una mascota --</option>
                <?php foreach ($mascotas as $m): 
                    $mid = (string)($m['id_mascota'] ?? $m['id'] ?? '');
                    $especie = $m['especie'] ?? 'Mascota';
                    $tutor = $m['tutor_nombre'] ?? 'Sin tutor';
                ?>
                    <option value="<?= htmlspecialchars($mid) ?>" <?= ($id_mascota === $mid) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($m['nombre']) ?> (<?= htmlspecialchars($especie) ?>) — Tutor: <?= htmlspecialchars($tutor) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" style="background:#0284c7;color:#fff;border:none;padding:0.78rem 1.4rem;border-radius:10px;font-weight:600;font-size:0.95rem;cursor:pointer;">
                Ver Historial
            </button>
        </form>
    <?php endif; ?>

    <?php if ($id_mascota !== '' && !$mascota_actual && $error_db === ''): ?>
        <div class="alert alert-error" style="margin-top:1.5rem;">
            La mascota seleccionada no existe o no tienes permisos para ver su ficha.
        </div>
    <?php elseif ($mascota_actual): ?>
        <hr style="border:none;border-top:1px solid #e2e8f0;margin:1.8rem 0;">

        <div style="background:#f8fafc;padding:1rem 1.2rem;border-radius:12px;border:1px solid #e2e8f0;margin-bottom:1.5rem;">
            <strong style="color:#0f2942;font-size:1.05rem;">Ficha de <?= htmlspecialchars($mascota_actual['nombre']) ?></strong>
            <p style="margin:0.35rem 0 0;color:#475569;font-size:0.9rem;">
                Especie: <strong><?= htmlspecialchars($mascota_actual['especie'] ?? '-') ?></strong> ·
                Raza: <strong><?= htmlspecialchars($mascota_actual['raza'] ?? '-') ?></strong> ·
                Tutor: <strong><?= htmlspecialchars($mascota_actual['tutor_nombre'] ?? '-') ?></strong>
            </p>
        </div>

        <?php if (empty($citas)): ?>
            <div style="text-align:center;padding:2rem 1rem;background:#f8fafc;border-radius:12px;border:1px dashed #cbd5e1;color:#475569;">
                <p style="margin:0;font-weight:600;color:#0f2942;">Sin atenciones registradas</p>
                <p style="margin:0.4rem 0 0;font-size:0.9rem;">Esta mascota aún no tiene citas agendadas ni historial clínico en el sistema.</p>
            </div>
        <?php else: ?>
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:0.92rem;">
                    <thead>
                        <tr style="background:#f1f5f9;color:#0f2942;text-align:left;">
                            <th style="padding:0.75rem;border-bottom:2px solid #e2e8f0;">Fecha / Hora</th>
                            <th style="padding:0.75rem;border-bottom:2px solid #e2e8f0;">Motivo / Servicio</th>
                            <th style="padding:0.75rem;border-bottom:2px solid #e2e8f0;">Estado</th>
                            <th style="padding:0.75rem;border-bottom:2px solid #e2e8f0;">Observaciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($citas as $c): 
                            $fecha = $c['fecha_hora'] ?? (($c['fecha'] ?? '-') . ' ' . ($c['hora'] ?? ''));
                            $motivo = $c['motivo'] ?? $c['servicio'] ?? $c['tipo_servicio'] ?? 'Consulta general';
                            $estado = $c['estado'] ?? 'Pendiente';
                            $obs = $c['observaciones'] ?? $c['notas'] ?? $c['diagnostico'] ?? '—';
                            $clase_estado = match (strtolower($estado)) {
                                'confirmada', 'atendida', 'completada' => 'estado-confirmada',
                                'cancelada' => 'estado-cancelada',
                                default => 'estado-pendiente',
                            };
                        ?>
                            <tr>
                                <td style="padding:0.75rem;border-bottom:1px solid #e2e8f0;"><?= htmlspecialchars(trim($fecha)) ?></td>
                                <td style="padding:0.75rem;border-bottom:1px solid #e2e8f0;"><?= htmlspecialchars($motivo) ?></td>
                                <td style="padding:0.75rem;border-bottom:1px solid #e2e8f0;">
                                    <span class="badge-estado <?= $clase_estado ?>"><?= htmlspecialchars($estado) ?></span>
                                </td>
                                <td style="padding:0.75rem;border-bottom:1px solid #e2e8f0;"><?= htmlspecialchars($obs) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</main>

<footer class="footer-legal">
    VetAgenda © 2026 · <a href="../privacidad.php">Políticas de Privacidad (Ley N° 21.719)</a>
</footer>

</body>
</html>
