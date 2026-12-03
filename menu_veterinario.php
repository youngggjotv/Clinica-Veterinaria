<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/veterinarios_lib.php';
$vet = requerirVeterinario($pdo);
$user = usuarioActual();

$idVet = $vet['id_veterinario'];
$hoy   = date('Y-m-d');
$ahora = ahoraCita();

$cuenta = function (string $where, array $params) use ($pdo, $idVet): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM citas WHERE id_veterinario = ? AND $where");
    $st->execute(array_merge([$idVet], $params));
    return (int)$st->fetchColumn();
};
$citasHoy     = $cuenta("fecha_hora_inicio LIKE ? AND estado != 'Cancelada'", [$hoy . '%']);
$porRegistrar = $cuenta("fecha_hora_inicio <= ? AND estado IN ('Pendiente', 'Confirmada')", [$ahora]);
$proximas     = $cuenta("fecha_hora_inicio > ? AND estado IN ('Pendiente', 'Confirmada')", [$ahora]);

$stmt = $pdo->prepare("
    SELECT c.*, m.nombre AS mascota_nombre, m.especie, t.nombre AS tutor_nombre
    FROM citas c
    JOIN mascotas m ON c.id_mascota = m.id_mascota
    JOIN tutores t ON m.id_tutor = t.id_tutor
    WHERE c.id_veterinario = ? AND c.fecha_hora_inicio LIKE ? AND c.estado != 'Cancelada'
    ORDER BY c.fecha_hora_inicio ASC
");
$stmt->execute([$idVet, $hoy . '%']);
$agendaHoy = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel del Veterinario - VetAgenda</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="menu_veterinario.php">
                <img src="assets/logo.png" alt="Logo" class="brand-img">
                <span class="brand-text">
                    <strong>VetAgenda</strong>
                    <small>Panel del veterinario · <?= htmlspecialchars($vet['nombre']) ?></small>
                </span>
            </a>
            <a href="logout.php" class="topbar-note" style="color:#fff; text-decoration:none;">Cerrar sesión</a>
        </div>
    </header>

    <main class="page">
        <section class="intro">
            <div>
                <p class="hand">Hola, <?= htmlspecialchars(explode(' ', $vet['nombre'])[0]) ?></p>
                <h1>Tu agenda de hoy</h1>
                <p class="fecha-hoy"><?= htmlspecialchars(date('d/m/Y')) ?></p>
            </div>
            <ul class="stats">
                <li><span class="stat-num"><?= $citasHoy ?></span><span class="stat-label">citas hoy</span></li>
                <li><span class="stat-num"><?= $porRegistrar ?></span><span class="stat-label">por registrar</span></li>
                <li><span class="stat-num"><?= $proximas ?></span><span class="stat-label">próximas</span></li>
            </ul>
        </section>

        <section class="card card-ancha" style="margin-bottom:1.5rem;">
            <header class="card-head card-head-split">
                <div><h2>Citas de hoy</h2></div>
                <a class="btn btn-ghost" href="veterinario/mis_citas.php">Ver todas mis citas</a>
            </header>
            <div class="tabla-wrap">
                <table>
                    <thead><tr><th>Horario</th><th>Paciente</th><th>Tutor</th><th>Servicio</th><th>Estado</th><th></th></tr></thead>
                    <tbody>
                    <?php if (empty($agendaHoy)): ?>
                        <tr><td colspan="6" class="vacio"><strong>Sin citas para hoy</strong>Cuando se agende una hora contigo, aparecerá aquí.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($agendaHoy as $c): ?>
                        <tr>
                            <td class="hora"><?= htmlspecialchars(substr($c['fecha_hora_inicio'], 11, 5)) ?> - <?= htmlspecialchars(substr($c['fecha_hora_fin'], 11, 5)) ?></td>
                            <td class="mascota"><?= htmlspecialchars($c['mascota_nombre']) ?> (<?= htmlspecialchars($c['especie']) ?>)</td>
                            <td><?= htmlspecialchars($c['tutor_nombre']) ?></td>
                            <td><?= htmlspecialchars($c['tipo']) ?></td>
                            <td><span class="badge-estado <?= claseEstado($c['estado']) ?>"><?= htmlspecialchars($c['estado']) ?></span></td>
                            <td><a class="btn-mini btn-confirmar" href="veterinario/atencion.php?id_cita=<?= urlencode($c['id_cita']) ?>"><?= trim($c['observaciones'] ?? '') !== '' ? 'Ver ficha' : 'Atender' ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="menu-grid">
            <a class="card menu-card" href="veterinario/mis_citas.php">
                <h2>Mis citas</h2>
                <p>Citas ya creadas a tu nombre: próximas, de hoy y anteriores, con sus observaciones.</p>
            </a>
            <a class="card menu-card" href="reportes/historial_paciente.php">
                <h2>Historial clínico</h2>
                <p>Consulta las atenciones y observaciones previas de cualquier paciente.</p>
            </a>
        </div>
    </main>
    <footer class="footer-legal">
        VetAgenda © 2026 · <a href="privacidad.php">Políticas de Privacidad (Ley N° 21.719)</a>
    </footer>
</body>
</html>
