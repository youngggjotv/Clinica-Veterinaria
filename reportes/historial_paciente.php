<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../veterinarios_lib.php';
requerirLogin(['recepcionista', 'admin', 'cliente', 'veterinario']);

$id_mascota = trim($_GET['id_mascota'] ?? '');
$rol        = $_SESSION['rol'] ?? '';
$correo     = strtolower($_SESSION['correo'] ?? '');

$mascotas = [];
$mascota_actual = null;
$citas = [];
$error_db = '';
$misCitas = []; // solo para el tutor: todas sus citas

try {
    // 1. Cargar lista de mascotas (filtrada si es cliente)
    if ($rol === 'cliente') {
        $stmt = $pdo->prepare("
            SELECT m.*, t.nombre AS tutor_nombre
            FROM mascotas m
            INNER JOIN tutores t ON m.id_tutor = t.id_tutor
            WHERE LOWER(t.correo) = ?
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

    // Tutor: todas sus citas (con acciones de confirmar / cancelar)
    if ($rol === 'cliente') {
        $stmtMis = $pdo->prepare("
            SELECT c.*, m.nombre AS mascota_nombre, m.especie
            FROM citas c
            JOIN mascotas m ON c.id_mascota = m.id_mascota
            JOIN tutores t ON m.id_tutor = t.id_tutor
            WHERE LOWER(t.correo) = ?
            ORDER BY c.fecha_hora_inicio DESC
        ");
        $stmtMis->execute([$correo]);
        $misCitas = $stmtMis->fetchAll(PDO::FETCH_ASSOC);
    }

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
            $stmtCitas = $pdo->prepare("SELECT * FROM citas WHERE id_mascota = ? ORDER BY fecha_hora_inicio DESC");
            $stmtCitas->execute([$id_mascota]);
            $citas = $stmtCitas->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (Throwable $e) {
    error_log('VetAgenda historial: ' . $e->getMessage());
    $error_db = "No se pudo consultar el historial en este momento.";
}

$volver_url = urlPanelPorRol($rol, '../');
$idVetSesion = null;
if ($rol === 'veterinario') {
    asegurarEsquemaVeterinarios($pdo);
    $miVet = veterinarioDeUsuario($pdo, (int)$_SESSION['usuario_id']);
    $idVetSesion = $miVet['id_veterinario'] ?? null;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historial por Paciente - VetAgenda</title>
    <link rel="stylesheet" href="../assets/style.css?v=7">
</head>
<body>

<header class="topbar" style="background:#029ae5;color:#fff;padding:0.9rem 2rem;display:flex;justify-content:space-between;align-items:center;">
    <div style="display:flex;align-items:center;gap:0.8rem;">
        <img src="../assets/logo.png" alt="VetAgenda" style="height:40px;border-radius:50%;background:#fff;padding:2px;">
        <strong style="font-size:1.1rem;">VetAgenda · <?= $rol === 'cliente' ? 'Mi historial clínico' : ($rol === 'veterinario' ? 'Historial clínico' : 'Historial por Paciente') ?></strong>
    </div>
    <a href="<?= htmlspecialchars($volver_url) ?>" style="color:#fff;text-decoration:none;border:1px solid rgba(255,255,255,0.6);padding:0.45rem 1rem;border-radius:999px;font-size:0.9rem;">
        ← Volver al menú
    </a>
</header>

<main style="max-width:860px;width:92%;margin:2.2rem auto;background:#fff;padding:2rem;border-radius:16px;box-shadow:0 4px 20px rgba(15,23,42,0.06);">
    <?php if ($rol === 'cliente'): ?>
        <?php $volverCitas = '/reportes/historial_paciente.php' . ($id_mascota !== '' ? '?id_mascota=' . urlencode($id_mascota) : ''); ?>
        <section id="mis-citas" style="margin-bottom:2rem;">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.8rem;margin-bottom:1rem;">
                <h2 style="margin:0;color:#0f2942;">Mis citas</h2>
                <a href="../gestores/gestionar_citas.php" style="background:#0284c7;color:#fff;padding:0.55rem 1rem;border-radius:8px;text-decoration:none;font-weight:600;font-size:0.9rem;">+ Agendar nueva cita</a>
            </div>
            <div class="tabla-wrap">
                <table>
                    <thead>
                        <tr><th>Fecha y Horario</th><th>Servicio</th><th>Veterinario</th><th>Mascota</th><th>Estado</th><th>Acciones</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($misCitas)): ?>
                            <tr><td colspan="6" class="vacio">No tienes citas registradas aún. Haz clic en <strong>"+ Agendar nueva cita"</strong> para reservar una hora.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($misCitas as $c): ?>
                            <tr>
                                <td><?= htmlspecialchars(str_replace('T', ' ', $c['fecha_hora_inicio'])) ?> - <?= htmlspecialchars(substr($c['fecha_hora_fin'], 11, 5)) ?></td>
                                <td><?= htmlspecialchars($c['tipo']) ?></td>
                                <td><?= htmlspecialchars($VETERINARIOS[$c['id_veterinario']] ?? 'Desconocido') ?></td>
                                <td><?= htmlspecialchars($c['mascota_nombre']) ?> (<?= htmlspecialchars($c['especie']) ?>)</td>
                                <td><span class="badge badge-estado"><?= htmlspecialchars($c['estado']) ?></span></td>
                                <td>
                                    <?php if ($c['estado'] === 'Pendiente'): ?>
                                        <form method="POST" action="../gestores/confirmar_cancelar_cita.php" style="display:inline;">
                                            <input type="hidden" name="id_cita" value="<?= htmlspecialchars($c['id_cita']) ?>">
                                            <input type="hidden" name="nuevo_estado" value="Confirmada">
                                            <input type="hidden" name="volver" value="<?= htmlspecialchars($volverCitas) ?>">
                                            <button class="btn-mini btn-confirmar" type="submit">Confirmar</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (!in_array($c['estado'], ['Cancelada', 'Atendida', 'No asistió'], true)): ?>
                                        <form method="POST" action="../gestores/confirmar_cancelar_cita.php" style="display:inline;">
                                            <input type="hidden" name="id_cita" value="<?= htmlspecialchars($c['id_cita']) ?>">
                                            <input type="hidden" name="nuevo_estado" value="Cancelada">
                                            <input type="hidden" name="volver" value="<?= htmlspecialchars($volverCitas) ?>">
                                            <button class="btn-mini btn-cancelar" type="submit">Cancelar</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <hr style="border:none;border-top:1px solid #e2e8f0;margin:0 0 1.8rem;">
        <h2 style="margin-top:0;color:#0f2942;">Historial clínico por mascota</h2>
    <?php else: ?>
        <h2 style="margin-top:0;color:#0f2942;"><?= $rol === 'veterinario' ? 'Historial clínico de pacientes' : 'Consultar Historial de Atenciones' ?></h2>
    <?php endif; ?>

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
                            <th style="padding:0.75rem;border-bottom:2px solid #e2e8f0;">Veterinario</th>
                            <th style="padding:0.75rem;border-bottom:2px solid #e2e8f0;">Estado</th>
                            <th style="padding:0.75rem;border-bottom:2px solid #e2e8f0;">Observaciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($citas as $c): 
                            $fecha = str_replace('T', ' ', $c['fecha_hora_inicio'] ?? '-') . ' - ' . substr($c['fecha_hora_fin'] ?? '', 11, 5);
                            $motivo = $c['tipo'] ?? 'Consulta general';
                            $estado = $c['estado'] ?? 'Pendiente';
                            $obsTexto = trim($c['observaciones'] ?? '');
                            $esMiaVet = $idVetSesion !== null && (string)$c['id_veterinario'] === (string)$idVetSesion;
                            $clase_estado = match (strtolower($estado)) {
                                'confirmada', 'atendida', 'completada' => 'estado-confirmada',
                                'cancelada' => 'estado-cancelada',
                                'no asistió' => 'estado-noasistio',
                                default => 'estado-pendiente',
                            };
                        ?>
                            <tr>
                                <td style="padding:0.75rem;border-bottom:1px solid #e2e8f0;"><?= htmlspecialchars(trim($fecha)) ?></td>
                                <td style="padding:0.75rem;border-bottom:1px solid #e2e8f0;"><?= htmlspecialchars($motivo) ?></td>
                                <td style="padding:0.75rem;border-bottom:1px solid #e2e8f0;"><?= htmlspecialchars($VETERINARIOS[$c['id_veterinario']] ?? '—') ?></td>
                                <td style="padding:0.75rem;border-bottom:1px solid #e2e8f0;">
                                    <span class="badge-estado <?= $clase_estado ?>"><?= htmlspecialchars($estado) ?></span>
                                </td>
                                <td style="padding:0.75rem;border-bottom:1px solid #e2e8f0;min-width:200px;">
                                    <?php if ($obsTexto !== ''): ?>
                                        <?= nl2br(htmlspecialchars($obsTexto)) ?>
                                    <?php else: ?>—<?php endif; ?>
                                    <?php if ($esMiaVet && $estado !== 'Cancelada' && substr($c['fecha_hora_inicio'], 0, 10) <= date('Y-m-d')): ?>
                                        <br><a href="../veterinario/atencion.php?id_cita=<?= urlencode($c['id_cita']) ?>" style="font-size:0.85rem;font-weight:600;color:#0284c7;"><?= $obsTexto !== '' ? 'Editar observación' : 'Registrar observación' ?></a>
                                    <?php endif; ?>
                                </td>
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
