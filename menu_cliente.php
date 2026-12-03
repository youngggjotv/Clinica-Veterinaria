<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/servicios_info.php';

requerirLogin(['cliente', 'admin', 'recepcionista']);
$user = usuarioActual();

if (($user['rol'] ?? $_SESSION['rol'] ?? '') !== 'cliente') {
    header('Location: menu_principal.php');
    exit;
}

$correo_cliente = strtolower($_SESSION['correo'] ?? '');

// El tutor solo ve las citas de sus propias mascotas
$stmt = $pdo->prepare("
    SELECT c.*, m.nombre AS mascota_nombre, m.especie, t.nombre AS tutor_nombre
    FROM citas c
    JOIN mascotas m ON c.id_mascota = m.id_mascota
    JOIN tutores t ON m.id_tutor = t.id_tutor
    WHERE LOWER(t.correo) = ?
    ORDER BY c.fecha_hora_inicio ASC
");
$stmt->execute([$correo_cliente]);
$citas = $stmt->fetchAll();

$servicios = $pdo->query('SELECT * FROM servicios ORDER BY duracion_minutos ASC, nombre_servicio ASC')->fetchAll();

// Avisos: citas pendientes de confirmar en las próximas 48 horas
$ahora = time();
$avisos = array_filter($citas, function ($c) use ($ahora) {
    $t = strtotime($c['fecha_hora_inicio']);
    return $c['estado'] === 'Pendiente' && $t >= $ahora && $t <= $ahora + 48 * 3600;
});
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal del Tutor - VetAgenda</title>
    <link rel="stylesheet" href="assets/style.css?v=7">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="menu_cliente.php">
                <img src="assets/logo.png?v=2" alt="Logo" class="brand-img">
                <span class="brand-text">
                    <strong>VetAgenda</strong>
                    <small>Portal del Tutor · <?= htmlspecialchars($user['nombre'] ?? $_SESSION['nombre'] ?? '') ?></small>
                </span>
            </a>
            <a href="logout.php" class="topbar-note" style="color:#fff; text-decoration:none;">Cerrar sesión</a>
        </div>
    </header>

    <main class="page">
        <?php if (isset($_GET['bienvenido'])): ?>
            <div class="alert alert-success" style="margin-bottom:1.2rem;">
                ¡Bienvenido/a <strong><?= htmlspecialchars($_SESSION['nombre'] ?? '') ?></strong>! Tu mascota
                <strong><?= htmlspecialchars($_SESSION['mascota_nueva'] ?? '') ?></strong> ya está registrada. Elige un servicio para agendar tu primera hora.
            </div>
        <?php endif; ?>

        <?php foreach ($avisos as $a): ?>
            <div class="alert alert-success aviso-cita">
                <span>
                    🔔 <strong><?= htmlspecialchars($a['mascota_nombre']) ?></strong> tiene cita el
                    <strong><?= htmlspecialchars(date('d/m/Y \a \l\a\s H:i', strtotime($a['fecha_hora_inicio']))) ?></strong>
                    (<?= htmlspecialchars($a['tipo']) ?>). Confírmala para reservar su horario.
                </span>
                <form method="POST" action="gestores/confirmar_cancelar_cita.php">
                    <input type="hidden" name="id_cita" value="<?= htmlspecialchars($a['id_cita']) ?>">
                    <input type="hidden" name="nuevo_estado" value="Confirmada">
                    <input type="hidden" name="volver" value="/menu_cliente.php">
                    <button class="btn-mini btn-confirmar" type="submit">Confirmar asistencia</button>
                </form>
            </div>
        <?php endforeach; ?>

        <section class="hero">
            <div>
                <p class="hand">Clínica Veterinaria</p>
                <h1>Cuidamos a tu mascota como parte de la familia</h1>
                <p class="lead">Elige el servicio que necesitas y reserva tu hora en pocos pasos.</p>
                <div class="hero-actions">
                    <a class="btn btn-primary" href="gestores/gestionar_citas.php">Agendar nueva hora</a>
                    <a class="btn btn-ghost" href="reportes/historial_paciente.php">Ver mis citas</a>
                </div>
            </div>
            <aside class="horario">
                <strong>Horario de atención</strong>
                <ul>
                    <li>Lunes a viernes: 09:00–13:00 y 14:00–18:00</li>
                    <li>Sábado: 10:00–14:00</li>
                    <li>Domingo: cerrado</li>
                </ul>
            </aside>
        </section>

        <section id="servicios">
            <h2 class="seccion-titulo">Nuestros servicios</h2>
            <div class="servicios-grid">
                <?php foreach ($servicios as $s): $info = infoServicio($s['nombre_servicio']); ?>
                    <article class="servicio-card">
                        <div class="servicio-icono"><?= $info['icono'] ?></div>
                        <h3><?= htmlspecialchars($info['titulo']) ?></h3>
                        <p><?= htmlspecialchars($info['desc']) ?></p>
                        <small>Duración aproximada: <?= (int)$s['duracion_minutos'] ?> minutos</small>
                        <a class="btn btn-primary" href="gestores/gestionar_citas.php?servicio=<?= urlencode($s['nombre_servicio']) ?>">Agendar hora</a>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    </main>
</body>
</html>
