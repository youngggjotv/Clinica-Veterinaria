<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../db.php';
requerirLogin(['recepcionista', 'admin', 'cliente']);

$mensaje = '';
$tipoMsg = '';

function aMinutos(string $hora): int {
    $partes = explode(':', trim($hora));
    if (count($partes) < 2) {
        return 0;
    }
    return ((int)$partes[0]) * 60 + ((int)$partes[1]);
}

function aHora(int $min): string {
    return sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
}

$servicios = $pdo->query('SELECT * FROM servicios ORDER BY id_servicio ASC')->fetchAll();
$duraciones = [];
foreach ($servicios as $s) {
    $duraciones[$s['nombre_servicio']] = (int)$s['duracion_minutos'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $idMascota = $_POST['id_mascota'] ?? '';
        $idVet     = $_POST['id_veterinario'] ?? '';
        $tipo      = $_POST['cita_tipo'] ?? '';
        $fecha     = $_POST['fecha'] ?? '';
        $hora      = substr(trim($_POST['hora'] ?? ''), 0, 5);

        $f = DateTime::createFromFormat('Y-m-d', $fecha);
        $fechaValida = $f && $f->format('Y-m-d') === $fecha;
        $horaValida  = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora) === 1;

        $existeMascota = false;
        if ($idMascota !== '') {
            $q = $pdo->prepare('SELECT COUNT(*) FROM mascotas WHERE id_mascota = ?');
            $q->execute([$idMascota]);
            $existeMascota = (int)$q->fetchColumn() > 0;
        }

        if (!$fechaValida || !$horaValida) {
            $mensaje = 'Ingrese una fecha y una hora válidas.';
            $tipoMsg = 'error';
        } elseif (!$existeMascota || (esCliente() && !mascotaEsDelCliente($pdo, $idMascota))) {
            $mensaje = 'Seleccione una mascota válida de su cuenta.';
            $tipoMsg = 'error';
        } elseif (!isset($VETERINARIOS[$idVet])) {
            $mensaje = 'Seleccione un veterinario válido.';
            $tipoMsg = 'error';
        } elseif (!isset($duraciones[$tipo])) {
            $mensaje = 'Seleccione un tipo de cita válido.';
            $tipoMsg = 'error';
        } elseif (strtotime("$fecha $hora") < time()) {
            $mensaje = 'No se pueden agendar citas en una fecha u hora pasada.';
            $tipoMsg = 'error';
        } else {
            $duracion = $duraciones[$tipo];
            $iniNuevo = aMinutos($hora);
            $finNuevo = $iniNuevo + $duracion;

            // Regla RF-01: día hábil y horario de atención (Lun-Vie 09-13 / 14-18, Sáb 10-14, Dom cerrado)
            $diaSemana = (int)date('w', strtotime($fecha)); // 0 = Domingo, 6 = Sábado
            if ($diaSemana === 0) {
                $fueraDeHorario = true;
            } elseif ($diaSemana === 6) {
                $fueraDeHorario = ($iniNuevo < aMinutos('10:00') || $finNuevo > aMinutos('14:00'));
            } else {
                $enManana = ($iniNuevo >= aMinutos('09:00') && $finNuevo <= aMinutos('13:00'));
                $enTarde  = ($iniNuevo >= aMinutos('14:00') && $finNuevo <= aMinutos('18:00'));
                $fueraDeHorario = !($enManana || $enTarde);
            }

            if ($fueraDeHorario) {
                $mensaje = 'Error (RF-01): Horario fuera de atención (Lun-Vie 09:00-13:00 / 14:00-18:00, Sáb 10:00-14:00, Dom cerrado).';
                $tipoMsg = 'error';
            } else {
                // Transacción con bloqueo para evitar dobles reservas simultáneas
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("SELECT fecha_hora_inicio, fecha_hora_fin FROM citas
                                       WHERE id_veterinario = ? AND fecha_hora_inicio LIKE ? AND estado != 'Cancelada' FOR UPDATE");
                $stmt->execute([$idVet, $fecha . '%']);
                $hayConflicto = false;
                foreach ($stmt->fetchAll() as $c) {
                    $iniEx = aMinutos(substr($c['fecha_hora_inicio'], 11, 5));
                    $finEx = aMinutos(substr($c['fecha_hora_fin'], 11, 5));
                    if ($iniEx < $finNuevo && $finEx > $iniNuevo) {
                        $hayConflicto = true;
                        break;
                    }
                }

                if ($hayConflicto) {
                    $pdo->rollBack();
                    $mensaje = 'Error (RF-01): El veterinario ya tiene una cita que se solapa con ese horario.';
                    $tipoMsg = 'error';
                } else {
                    $idCita = 'CIT-' . (int)(microtime(true) * 1000);
                    $pdo->prepare("INSERT INTO citas (id_cita, id_mascota, id_veterinario, tipo, fecha_hora_inicio, fecha_hora_fin, estado)
                                   VALUES (?, ?, ?, ?, ?, ?, 'Pendiente')")
                        ->execute([$idCita, $idMascota, $idVet, $tipo, $fecha . 'T' . $hora, $fecha . 'T' . aHora($finNuevo)]);
                    $pdo->commit();
                    $mensaje = "Cita agendada con éxito ($hora - " . aHora($finNuevo) . ") en estado Pendiente.";
                    $tipoMsg = 'success';
                }
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('VetAgenda citas: ' . $e->getMessage());
        $mensaje = 'No se pudo guardar la cita. Intente nuevamente.';
        $tipoMsg = 'error';
    }
}

// Los tutores solo ven sus propias mascotas
if (esCliente()) {
    $q = $pdo->prepare("SELECT m.id_mascota, m.nombre, m.especie, t.nombre AS tutor_nombre
                        FROM mascotas m JOIN tutores t ON m.id_tutor = t.id_tutor
                        WHERE LOWER(t.correo) = ? ORDER BY m.nombre ASC");
    $q->execute([strtolower($_SESSION['correo'] ?? '')]);
    $mascotas = $q->fetchAll();
} else {
    $mascotas = $pdo->query("SELECT m.id_mascota, m.nombre, m.especie, t.nombre AS tutor_nombre
                             FROM mascotas m JOIN tutores t ON m.id_tutor = t.id_tutor
                             ORDER BY m.nombre ASC")->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestor de Citas - VetAgenda</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="../menu_principal.php">
                <img src="../assets/logo.png" alt="Logo" class="brand-img">
                <span class="brand-text"><strong>VetAgenda</strong><small>Gestor de Citas</small></span>
            </a>
            <?php $urlVolver = (($_SESSION['rol'] ?? '') === 'cliente') ? '../menu_cliente.php' : '../menu_principal.php'; ?>
            <a href="<?= $urlVolver ?>" class="topbar-note" style="color:#fff; text-decoration:none;">← Volver a Agenda</a>
        </div>
    </header>

    <main class="page" style="max-width: 640px;">
        <section class="card">
            <header class="card-head">
                <span class="tag">KAN-19 · RF-01 · D-01</span>
                <h2>Agendar nueva cita</h2>
            </header>
            <?php if ($mensaje): ?>
                <p class="mensaje <?= $tipoMsg ?>"><?= htmlspecialchars($mensaje) ?></p>
            <?php endif; ?>
            <form method="POST">
                <div class="form-group">
                    <label>Mascota (Paciente)</label>
                    <select name="id_mascota" required>
                        <option value="">Seleccione una mascota...</option>
                        <?php foreach ($mascotas as $m): ?>
                            <option value="<?= htmlspecialchars($m['id_mascota']) ?>" <?= (($_POST['id_mascota'] ?? '') === $m['id_mascota'] || count($mascotas) === 1) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($m['nombre']) ?> (<?= htmlspecialchars($m['especie']) ?>) - Tutor: <?= htmlspecialchars($m['tutor_nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Veterinario/a</label>
                        <select name="id_veterinario" required>
                            <?php foreach ($VETERINARIOS as $idV => $nomV): ?>
                                <option value="<?= htmlspecialchars($idV) ?>"><?= htmlspecialchars($nomV) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tipo de Cita</label>
                        <select name="cita_tipo" required>
                            <?php foreach ($servicios as $s): ?>
                                <option value="<?= htmlspecialchars($s['nombre_servicio']) ?>" <?= ($_POST['cita_tipo'] ?? $_GET['servicio'] ?? '') === $s['nombre_servicio'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($s['nombre_servicio']) ?> (<?= (int)$s['duracion_minutos'] ?> min)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Fecha</label>
                        <input type="date" name="fecha" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Hora de inicio</label>
                        <input type="time" name="hora" value="10:00" min="09:00" max="17:45" step="300" required>
                    </div>
                </div>
                <p class="hint">La hora de término se calcula automáticamente según la duración del servicio (D-01) y el sistema rechaza solapamientos (RF-01).</p>
                <button type="submit" class="btn btn-primary">Generar Cita</button>
            </form>
        </section>
    </main>
</body>
</html>
