<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../correo.php';
requerirLogin(['recepcionista', 'admin']);

$ejecutado = false;
$detalles = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $detalles = procesarRecordatorios($pdo);
    $ejecutado = true;
}

// Historial de los últimos envíos
$historial = $pdo->query("
    SELECT r.fecha_envio, r.estado_envio, c.fecha_hora_inicio, c.estado AS estado_cita,
           m.nombre AS mascota, t.nombre AS tutor, t.correo
    FROM recordatorios r
    JOIN citas c ON r.id_cita = c.id_cita
    JOIN mascotas m ON c.id_mascota = m.id_mascota
    JOIN tutores t ON m.id_tutor = t.id_tutor
    ORDER BY r.id_recordatorio DESC LIMIT 20
")->fetchAll();

$modoEnvio = !empty($BREVO_API_KEY) ? 'Brevo (API)' : 'mail() de PHP (poco fiable en hosting gratuito)';
$cronActivo = !empty($CRON_CLAVE);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notificaciones - VetAgenda</title>
    <link rel="stylesheet" href="../assets/style.css?v=7">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="../menu_principal.php">
                <img src="../assets/logo.png" alt="Logo" class="brand-img">
                <span class="brand-text"><strong>VetAgenda</strong><small>Notificaciones y recordatorios (A-02)</small></span>
            </a>
            <a href="../reportes/agenda_diaria.php" class="topbar-note" style="color:#fff; text-decoration:none;">← Volver a Agenda</a>
        </div>
    </header>

    <main class="page" style="max-width:960px;">
        <section class="card">
            <header class="card-head">
                <span class="tag">KAN-21 · A-02</span>
                <h2>Recordatorios por correo (24 h antes)</h2>
            </header>
            <p style="color:#64748b;margin:0 0 1rem;">
                Envía un correo a los tutores con citas <strong>Pendientes</strong> en las próximas 24 horas, con un enlace único para confirmar o cancelar sin iniciar sesión.
            </p>
            <p style="font-size:0.9rem;margin:0 0 1rem;">
                Servicio de envío: <strong><?= htmlspecialchars($modoEnvio) ?></strong> ·
                Envío automático: <strong><?= $cronActivo ? 'habilitado (cron configurado)' : 'no configurado' ?></strong>
            </p>
            <form method="POST">
                <button type="submit" class="btn btn-primary">Enviar recordatorios ahora</button>
            </form>

            <?php if ($ejecutado): ?>
                <div class="alert alert-success" style="margin-top:1.2rem;">
                    Se procesaron <strong><?= count($detalles) ?></strong> recordatorio(s).
                    <?= count($detalles) === 0 ? 'No hay citas pendientes en las próximas 24 horas sin recordatorio.' : '' ?>
                </div>
                <?php foreach ($detalles as $d): ?>
                    <div style="border:1px solid #e2e8f0;padding:0.9rem;border-radius:10px;margin-bottom:0.6rem;font-size:0.9rem;">
                        <strong><?= htmlspecialchars($d['tutor']) ?></strong> (<?= htmlspecialchars($d['correo']) ?>) — <?= htmlspecialchars($d['mascota']) ?><br>
                        Estado: <strong><?= htmlspecialchars($d['estado']) ?></strong> · <?= htmlspecialchars($d['detalle']) ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="card" style="margin-top:1.2rem;">
            <header class="card-head"><h2>Últimos envíos</h2></header>
            <div class="tabla-wrap">
                <table>
                    <thead><tr><th>Enviado</th><th>Tutor</th><th>Mascota</th><th>Cita</th><th>Correo</th><th>Estado cita</th></tr></thead>
                    <tbody>
                    <?php if (!$historial): ?>
                        <tr><td colspan="6" class="vacio">Aún no se han enviado recordatorios.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($historial as $h): ?>
                        <tr>
                            <td><?= htmlspecialchars($h['fecha_envio']) ?></td>
                            <td><?= htmlspecialchars($h['tutor']) ?><br><small><?= htmlspecialchars($h['correo']) ?></small></td>
                            <td><?= htmlspecialchars($h['mascota']) ?></td>
                            <td><?= htmlspecialchars(str_replace('T', ' ', $h['fecha_hora_inicio'])) ?></td>
                            <td><span class="badge badge-estado"><?= htmlspecialchars($h['estado_envio']) ?></span></td>
                            <td><span class="badge badge-estado"><?= htmlspecialchars($h['estado_cita']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</body>
</html>
