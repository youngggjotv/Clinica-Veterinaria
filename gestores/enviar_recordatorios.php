<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../db.php';
requerirLogin(['recepcionista', 'admin']);

$enviados = 0;
$detalles = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Citas Pendientes que ocurren en las próximas 24 horas y aún sin recordatorio enviado
    $desde = date('Y-m-d\TH:i');
    $hasta = date('Y-m-d\TH:i', strtotime('+24 hours'));

    $stmt = $pdo->prepare("
        SELECT c.id_cita, c.fecha_hora_inicio, c.tipo, m.nombre AS mascota, t.nombre AS tutor, t.correo
        FROM citas c
        JOIN mascotas m ON c.id_mascota = m.id_mascota
        JOIN tutores t ON m.id_tutor = t.id_tutor
        LEFT JOIN recordatorios r ON r.id_cita = c.id_cita AND r.estado_envio = 'Enviado'
        WHERE c.estado = 'Pendiente'
          AND r.id_recordatorio IS NULL
          AND c.fecha_hora_inicio >= ? AND c.fecha_hora_inicio <= ?
    ");
    $stmt->execute([$desde, $hasta]);
    $pendientes = $stmt->fetchAll();

    $esquema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    // Este script vive en /gestores/, igual que confirmar_cita_correo.php
    $baseUrl = $esquema . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');

    foreach ($pendientes as $p) {
        $token = bin2hex(random_bytes(16));
        $enlace = $baseUrl . '/confirmar_cita_correo.php?token=' . $token;

        $asunto = 'Recordatorio de cita veterinaria - ' . $p['mascota'];
        $cuerpo = "Hola {$p['tutor']},\n\n"
                . "Le recordamos su cita para {$p['mascota']} ({$p['tipo']}) el día "
                . date('d/m/Y a las H:i', strtotime($p['fecha_hora_inicio'])) . ".\n\n"
                . "Para confirmar o cancelar su asistencia ingrese aquí:\n{$enlace}\n\n"
                . "Atentamente, Clínica VetAgenda.";
        $headers = "From: no-reply@vetagenda.ct.ws\r\nContent-Type: text/plain; charset=UTF-8";

        $ok = @mail($p['correo'], $asunto, $cuerpo, $headers);
        $estadoEnvio = $ok ? 'Enviado' : 'Fallido';

        // Si había un intento fallido previo, se reemplaza para permitir el reintento
        $pdo->prepare("DELETE FROM recordatorios WHERE id_cita = ? AND estado_envio != 'Enviado'")->execute([$p['id_cita']]);
        $pdo->prepare("INSERT INTO recordatorios (id_cita, fecha_envio, estado_envio, enlace, token) VALUES (?, NOW(), ?, ?, ?)")
            ->execute([$p['id_cita'], $estadoEnvio, $enlace, $token]);

        $enviados++;
        $detalles[] = [
            'tutor'   => $p['tutor'],
            'correo'  => $p['correo'],
            'mascota' => $p['mascota'],
            'estado'  => $estadoEnvio,
            'enlace'  => $enlace,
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
        <p style="color:#64748b;margin:0.5rem 0 1.2rem;">Genera enlaces únicos para que el tutor confirme o cancele sin iniciar sesión.</p>
        <form method="POST">
            <button type="submit" style="padding:0.75rem 1.5rem;background:#0284c7;color:#fff;border:none;border-radius:8px;font-weight:700;cursor:pointer;">Ejecutar envío de recordatorios pendientes</button>
        </form>

        <?php if ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
            <div class="alert alert-success" style="margin-top:1.2rem;">Se procesaron <strong><?= $enviados ?></strong> recordatorios (citas pendientes de las próximas 24 h).</div>
            <?php foreach ($detalles as $d): ?>
                <div style="border:1px solid #e2e8f0;padding:1rem;border-radius:10px;margin-bottom:0.8rem;font-size:0.9rem;">
                    <strong><?= htmlspecialchars($d['tutor']) ?></strong> (<?= htmlspecialchars($d['correo']) ?>) — Paciente: <?= htmlspecialchars($d['mascota']) ?><br>
                    Estado: <strong><?= htmlspecialchars($d['estado']) ?></strong> |
                    <a href="<?= htmlspecialchars($d['enlace']) ?>" target="_blank">Probar enlace del tutor</a><br>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>
</body>
</html>
