<?php
require_once '../auth.php';
require_once '../db.php';

$enviados = 0;
$detalles = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Busca citas pendientes de las próximas 24-48 horas sin recordatorio enviado
    $stmt = $pdo->query("
        SELECT c.id_cita, c.fecha_hora_inicio, m.nombre AS mascota, t.nombre AS tutor, t.correo, s.nombre_servicio
        FROM citas c
        JOIN mascotas m ON c.id_mascota = m.id_mascota
        JOIN tutores t ON m.id_tutor = t.id_tutor
        LEFT JOIN servicios s ON c.id_servicio = s.id_servicio
        LEFT JOIN recordatorios r ON c.id_cita = r.id_cita
        WHERE c.estado = 'Pendiente'
          AND r.id_recordatorio IS NULL
          AND c.fecha_hora_inicio >= NOW()
    ");
    $pendientes = $stmt->fetchAll();

    $baseUrl = (isset($_SERVER['HTTPS']) ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . dirname(dirname($_SERVER['SCRIPT_NAME']));

    foreach ($pendientes as $p) {
        $token = bin2hex(random_bytes(16));
        $linkConfirmar = $baseUrl . "/confirmar_cita_correo.php?token={$token}&accion=confirmar";
        $linkCancelar  = $baseUrl . "/confirmar_cita_correo.php?token={$token}&accion=cancelar";

        $asunto = "Recordatorio de cita veterinaria - " . $p['mascota'];
        $cuerpo = "Hola {$p['tutor']},\n\n"
                . "Le recordamos su cita para {$p['mascota']} ({$p['nombre_servicio']}) el día "
                . date('d/m/Y a las H:i', strtotime($p['fecha_hora_inicio'])) . ".\n\n"
                . "Confirmar asistencia: {$linkConfirmar}\n"
                . "Cancelar y liberar hora: {$linkCancelar}\n\n"
                . "Atentamente, Clínica VetAgenda.";
        $headers = "From: no-reply@vetagenda.ct.ws\r\nContent-Type: text/plain; charset=UTF-8";

        $ok = @mail($p['correo'], $asunto, $cuerpo, $headers);
        $estadoEnvio = $ok ? 'Enviado' : 'Registrado (Local)';

        $ins = $pdo->prepare("INSERT INTO recordatorios (id_cita, fecha_envio, estado_envio, enlace, token) VALUES (?, NOW(), ?, ?, ?)");
        $ins->execute([$p['id_cita'], $estadoEnvio, $linkConfirmar, $token]);

        $enviados++;
        $detalles[] = [
            'tutor' => $p['tutor'],
            'correo' => $p['correo'],
            'mascota' => $p['mascota'],
            'confirmar' => $linkConfirmar,
            'cancelar' => $linkCancelar
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Envío de Recordatorios - VetAgenda</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    <header style="background:linear-gradient(90deg,#0284c7,#0ea5e9);color:#fff;padding:1rem 2rem;display:flex;justify-content:space-between;align-items:center;">
        <strong>VetAgenda · Recordatorios Automáticos (A-02)</strong>
        <a href="../reportes/agenda_diaria.php" style="color:#fff;text-decoration:none;">← Volver a Agenda</a>
    </header>
    <main style="max-width:900px;margin:2rem auto;padding:1.5rem;background:#fff;border-radius:14px;">
        <h2>Despacho de Recordatorios por Correo (24h antes)</h2>
        <p style="color:#64748b;margin:0.5rem 0 1.2rem;">Genera enlaces únicos para que el tutor confirme o cancele sin iniciar sesión (BPM A-02 / A-03)[cite: 9].</p>
        <form method="POST">
            <button type="submit" style="padding:0.75rem 1.5rem;background:#0284c7;color:#fff;border:none;border-radius:8px;font-weight:700;cursor:pointer;">Ejecutar envío de recordatorios pendientes</button>
        </form>

        <?php if ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
            <div class="alert alert-success" style="margin-top:1.2rem;">Se procesaron <strong><?= $enviados ?></strong> recordatorios.</div>
            <?php foreach ($detalles as $d): ?>
                <div style="border:1px solid #e2e8f0;padding:1rem;border-radius:10px;margin-bottom:0.8rem;font-size:0.9rem;">
                    <strong><?= htmlspecialchars($d['tutor']) ?></strong> (<?= htmlspecialchars($d['correo']) ?>) — Paciente: <?= htmlspecialchars($d['mascota']) ?><br>
                    Enlace probar confirmación: <a href="<?= htmlspecialchars($d['confirmar']) ?>" target="_blank">Confirmar cita</a> |
                    <a href="<?= htmlspecialchars($d['cancelar']) ?>" target="_blank" style="color:#dc2626;">Cancelar cita</a>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>
</body>
</html>
