<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../veterinarios_lib.php';
$vet = requerirVeterinario($pdo);
$idVet = $vet['id_veterinario'];

$idCita = trim($_GET['id_cita'] ?? $_POST['id_cita'] ?? '');

function cargarCita(PDO $pdo, string $idCita, string $idVet): ?array {
    $st = $pdo->prepare("
        SELECT c.*, m.nombre AS mascota_nombre, m.especie, t.nombre AS tutor_nombre
        FROM citas c
        JOIN mascotas m ON c.id_mascota = m.id_mascota
        JOIN tutores t ON m.id_tutor = t.id_tutor
        WHERE c.id_cita = ? AND c.id_veterinario = ?");
    $st->execute([$idCita, $idVet]);
    return $st->fetch() ?: null;
}

$cita = $idCita !== '' ? cargarCita($pdo, $idCita, $idVet) : null; // solo citas propias
if (!$cita) {
    http_response_code(404);
    ?><!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Cita no encontrada</title><link rel="stylesheet" href="../assets/style.css"></head>
    <body><main class="page" style="max-width:560px;"><section class="card card-ancha"><h2>Cita no encontrada</h2>
    <p>La cita no existe o no está asignada a tu agenda.</p><a class="btn btn-primary" href="mis_citas.php" style="text-decoration:none;display:inline-block;">Volver a mis citas</a></section></main></body></html><?php
    exit;
}

$cancelada  = $cita['estado'] === 'Cancelada';
$yaOcurrio  = substr($cita['fecha_hora_inicio'], 0, 10) <= date('Y-m-d');
$editable   = !$cancelada && $yaOcurrio;
$mensaje = '';
$tipoMsg = '';
$obsForm = $cita['observaciones'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $obsForm   = trim(str_replace("\r\n", "\n", $_POST['observaciones'] ?? ''));
    $resultado = $_POST['resultado'] ?? 'mantener';

    if (!csrfValido()) {
        http_response_code(400);
        $mensaje = 'La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.';
        $tipoMsg = 'error';
    } elseif (!$editable) {
        $mensaje = $cancelada ? 'La cita está cancelada y no admite observaciones.' : 'Solo puedes registrar observaciones desde el día de la cita.';
        $tipoMsg = 'error';
    } elseif (!in_array($resultado, ['mantener', 'Atendida', 'No asistió'], true)) {
        $mensaje = 'Elige un resultado válido para la cita.';
        $tipoMsg = 'error';
    } elseif (mb_strlen($obsForm) > 4000) {
        $mensaje = 'Las observaciones no pueden superar los 4000 caracteres.';
        $tipoMsg = 'error';
    } elseif ($obsForm === '' && $resultado === 'mantener') {
        $mensaje = 'Escribe una observación o cambia el resultado de la cita.';
        $tipoMsg = 'error';
    } else {
        $nuevoEstado = $resultado === 'mantener' ? $cita['estado'] : $resultado;
        $upd = $pdo->prepare("UPDATE citas SET observaciones = ?, observaciones_fecha = ?, estado = ?
                              WHERE id_cita = ? AND id_veterinario = ? AND estado != 'Cancelada'");
        $upd->execute([$obsForm === '' ? null : $obsForm, date('Y-m-d H:i:s'), $nuevoEstado, $idCita, $idVet]);
        header('Location: atencion.php?id_cita=' . urlencode($idCita) . '&guardado=1');
        exit;
    }
}

if (isset($_GET['guardado'])) {
    $mensaje = 'Observaciones guardadas en la ficha del paciente.';
    $tipoMsg = 'success';
}

// Historial clínico de la mascota (todas sus demás citas)
$h = $pdo->prepare("SELECT * FROM citas WHERE id_mascota = ? AND id_cita != ? ORDER BY fecha_hora_inicio DESC");
$h->execute([$cita['id_mascota'], $idCita]);
$historial = $h->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Atención de <?= htmlspecialchars($cita['mascota_nombre']) ?> - VetAgenda</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="../menu_veterinario.php">
                <img src="../assets/logo.png" alt="Logo" class="brand-img">
                <span class="brand-text"><strong>VetAgenda</strong><small>Atención · <?= htmlspecialchars($vet['nombre']) ?></small></span>
            </a>
            <a href="mis_citas.php" class="topbar-note" style="color:#fff; text-decoration:none;">← Mis citas</a>
        </div>
    </header>

    <main class="page" style="max-width: 820px;">
        <section class="card card-ancha" style="margin-bottom:1.5rem;">
            <header class="card-head">
                <h2><?= htmlspecialchars($cita['mascota_nombre']) ?> <small style="font-weight:400;color:var(--ink-soft);">(<?= htmlspecialchars($cita['especie']) ?>)</small></h2>
            </header>

            <dl class="vet-resumen">
                <div><dt>Fecha</dt><dd><?= htmlspecialchars(date('d/m/Y', strtotime($cita['fecha_hora_inicio']))) ?></dd></div>
                <div><dt>Horario</dt><dd><?= htmlspecialchars(substr($cita['fecha_hora_inicio'], 11, 5)) ?> - <?= htmlspecialchars(substr($cita['fecha_hora_fin'], 11, 5)) ?></dd></div>
                <div><dt>Servicio</dt><dd><?= htmlspecialchars($cita['tipo']) ?></dd></div>
                <div><dt>Tutor</dt><dd><?= htmlspecialchars($cita['tutor_nombre']) ?></dd></div>
                <div><dt>Estado</dt><dd><span class="badge-estado <?= claseEstado($cita['estado']) ?>"><?= htmlspecialchars($cita['estado']) ?></span></dd></div>
            </dl>

            <?php if ($mensaje): ?>
                <p class="mensaje <?= $tipoMsg ?>" role="status"><?= htmlspecialchars($mensaje) ?></p>
            <?php endif; ?>

            <?php if (!$editable): ?>
                <p class="hint"><?= $cancelada ? 'Esta cita fue cancelada, por eso no admite observaciones.' : 'Podrás registrar observaciones desde el día de la cita.' ?></p>
            <?php endif; ?>

            <form method="POST">
                <?= csrfCampo() ?>
                <input type="hidden" name="id_cita" value="<?= htmlspecialchars($idCita) ?>">
                <div class="form-group">
                    <label for="observaciones">Observaciones de la atención</label>
                    <textarea id="observaciones" name="observaciones" maxlength="4000" <?= $editable ? '' : 'disabled' ?>
                        placeholder="Motivo de consulta, examen físico, diagnóstico, tratamiento e indicaciones al tutor."><?= htmlspecialchars($obsForm) ?></textarea>
                    <?php if (!empty($cita['observaciones_fecha'])): ?>
                        <p class="hint">Última edición: <?= htmlspecialchars(date('d/m/Y H:i', strtotime($cita['observaciones_fecha']))) ?></p>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="resultado">Resultado de la cita</label>
                    <select id="resultado" name="resultado" <?= $editable ? '' : 'disabled' ?>>
                        <option value="mantener">Mantener estado actual (<?= htmlspecialchars($cita['estado']) ?>)</option>
                        <option value="Atendida"   <?= $cita['estado'] === 'Atendida' ? 'disabled' : '' ?>>Marcar como atendida</option>
                        <option value="No asistió" <?= $cita['estado'] === 'No asistió' ? 'disabled' : '' ?>>Marcar como no asistió</option>
                    </select>
                </div>
                <?php if ($editable): ?>
                    <button type="submit" class="btn btn-primary">Guardar observaciones</button>
                <?php endif; ?>
            </form>
        </section>

        <section class="card card-ancha">
            <header class="card-head">
                <h2>Historial clínico de <?= htmlspecialchars($cita['mascota_nombre']) ?></h2>
            </header>
            <?php if (empty($historial)): ?>
                <p class="hist-vacio">Es la primera cita registrada de este paciente.</p>
            <?php else: ?>
                <ul class="hist-lista">
                    <?php foreach ($historial as $x): $o = trim($x['observaciones'] ?? ''); ?>
                        <li>
                            <div class="hist-cab">
                                <strong><?= htmlspecialchars(date('d/m/Y', strtotime($x['fecha_hora_inicio']))) ?></strong>
                                <span><?= htmlspecialchars($x['tipo']) ?></span>
                                <span>con <?= htmlspecialchars($VETERINARIOS[$x['id_veterinario']] ?? 'veterinario') ?></span>
                                <span class="badge-estado <?= claseEstado($x['estado']) ?>"><?= htmlspecialchars($x['estado']) ?></span>
                            </div>
                            <?php if ($o !== ''): ?>
                                <p class="hist-texto"><?= htmlspecialchars($o) ?></p>
                            <?php else: ?>
                                <p class="hist-vacio">Sin observaciones registradas.</p>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
