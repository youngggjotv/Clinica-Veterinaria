<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../veterinarios_lib.php';
$vet = requerirVeterinario($pdo);
$idVet = $vet['id_veterinario'];

$vista  = $_GET['vista'] ?? 'proximas';
$estado = $_GET['estado'] ?? '';
$q      = trim($_GET['q'] ?? '');
if (!in_array($vista, ['hoy', 'proximas', 'anteriores', 'todas'], true)) $vista = 'proximas';

$hoy   = date('Y-m-d');
$ahora = ahoraCita();
$sql = "
    SELECT c.*, m.nombre AS mascota_nombre, m.especie, t.nombre AS tutor_nombre
    FROM citas c
    JOIN mascotas m ON c.id_mascota = m.id_mascota
    JOIN tutores t ON m.id_tutor = t.id_tutor
    WHERE c.id_veterinario = ?";
$params = [$idVet];

switch ($vista) {
    case 'hoy':        $sql .= " AND c.fecha_hora_inicio LIKE ?"; $params[] = $hoy . '%'; $orden = 'ASC'; break;
    case 'proximas':   $sql .= " AND c.fecha_hora_inicio >= ?";   $params[] = $hoy;        $orden = 'ASC'; break;
    case 'anteriores': $sql .= " AND c.fecha_hora_inicio < ?";    $params[] = $hoy;        $orden = 'DESC'; break;
    default:           $orden = 'DESC';
}
if ($estado !== '') { $sql .= " AND c.estado = ?"; $params[] = $estado; }
if ($q !== '') {
    $sql .= " AND (m.nombre LIKE ? OR t.nombre LIKE ?)";
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like);
}
$sql .= " ORDER BY c.fecha_hora_inicio $orden LIMIT 300";
$st = $pdo->prepare($sql);
$st->execute($params);
$citas = $st->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis citas - VetAgenda</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="../menu_veterinario.php">
                <img src="../assets/logo.png" alt="Logo" class="brand-img">
                <span class="brand-text"><strong>VetAgenda</strong><small>Mis citas · <?= htmlspecialchars($vet['nombre']) ?></small></span>
            </a>
            <a href="../menu_veterinario.php" class="topbar-note" style="color:#fff; text-decoration:none;">← Volver al panel</a>
        </div>
    </header>

    <main class="page">
        <section class="card card-ancha">
            <header class="card-head card-head-split">
                <div><h2>Mis citas</h2></div>
                <form method="GET" class="filtros">
                    <select name="vista" aria-label="Periodo">
                        <option value="proximas"   <?= $vista === 'proximas' ? 'selected' : '' ?>>Desde hoy</option>
                        <option value="hoy"        <?= $vista === 'hoy' ? 'selected' : '' ?>>Solo hoy</option>
                        <option value="anteriores" <?= $vista === 'anteriores' ? 'selected' : '' ?>>Anteriores</option>
                        <option value="todas"      <?= $vista === 'todas' ? 'selected' : '' ?>>Todas</option>
                    </select>
                    <select name="estado" aria-label="Estado">
                        <option value="">Todos los estados</option>
                        <?php foreach (['Pendiente', 'Confirmada', 'Atendida', 'No asistió', 'Cancelada'] as $e): ?>
                            <option value="<?= $e ?>" <?= $estado === $e ? 'selected' : '' ?>><?= $e ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Paciente o tutor" aria-label="Buscar paciente o tutor">
                    <button type="submit" class="btn btn-ghost">Filtrar</button>
                </form>
            </header>

            <div class="tabla-wrap">
                <table>
                    <thead><tr><th>Fecha y horario</th><th>Paciente</th><th>Tutor</th><th>Servicio</th><th>Estado</th><th>Observaciones</th><th></th></tr></thead>
                    <tbody>
                    <?php if (empty($citas)): ?>
                        <tr><td colspan="7" class="vacio"><strong>Sin citas</strong>No hay citas con estos filtros.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($citas as $c):
                        $obs = trim($c['observaciones'] ?? '');
                        $resumen = $obs === '' ? '' : (mb_strlen($obs) > 90 ? mb_substr($obs, 0, 90) . '…' : $obs);
                    ?>
                        <tr>
                            <td class="hora"><?= htmlspecialchars(date('d/m/Y', strtotime($c['fecha_hora_inicio']))) ?><br><?= htmlspecialchars(substr($c['fecha_hora_inicio'], 11, 5)) ?> - <?= htmlspecialchars(substr($c['fecha_hora_fin'], 11, 5)) ?></td>
                            <td class="mascota"><?= htmlspecialchars($c['mascota_nombre']) ?> (<?= htmlspecialchars($c['especie']) ?>)</td>
                            <td><?= htmlspecialchars($c['tutor_nombre']) ?></td>
                            <td><?= htmlspecialchars($c['tipo']) ?></td>
                            <td><span class="badge-estado <?= claseEstado($c['estado']) ?>"><?= htmlspecialchars($c['estado']) ?></span></td>
                            <td class="obs-corta"><?= $resumen !== '' ? htmlspecialchars($resumen) : '—' ?></td>
                            <td>
                                <div class="acciones-fila">
                                    <a class="btn-mini btn-confirmar" href="atencion.php?id_cita=<?= urlencode($c['id_cita']) ?>"><?= $obs !== '' ? 'Ver ficha' : ($c['estado'] === 'Cancelada' ? 'Ver' : 'Atender') ?></a>
                                    <a class="btn-mini" style="background:#e0f2fe;color:#0369a1;border-color:#bae6fd;" href="../reportes/historial_paciente.php?id_mascota=<?= urlencode($c['id_mascota']) ?>">Historial</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (count($citas) === 300): ?>
                <p class="hint">Se muestran las primeras 300 citas. Usa los filtros para acotar la búsqueda.</p>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
