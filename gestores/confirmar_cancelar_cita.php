<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../db.php';
requerirLogin(['recepcionista', 'admin', 'cliente']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idCita      = $_POST['id_cita'] ?? '';
    $nuevoEstado = $_POST['nuevo_estado'] ?? '';
    $volver      = rutaInterna($_POST['volver'] ?? '', '/reportes/agenda_diaria.php');

    // Un tutor solo puede modificar sus propias citas
    if (esCliente() && !citaEsDelCliente($pdo, $idCita)) {
        http_response_code(403);
        exit('Acceso denegado: la cita no pertenece a su cuenta.');
    }

    if (in_array($nuevoEstado, ['Confirmada', 'Cancelada'], true) && $idCita !== '') {
        if ($nuevoEstado === 'Confirmada') {
            // RF-02: solo se confirma si sigue Pendiente
            $stmt = $pdo->prepare("UPDATE citas SET estado = 'Confirmada' WHERE id_cita = ? AND estado = 'Pendiente'");
        } else {
            // Al cancelar, el bloque queda libre para reprogramar (A-05)
            $stmt = $pdo->prepare("UPDATE citas SET estado = 'Cancelada' WHERE id_cita = ? AND estado != 'Cancelada'");
        }
        $stmt->execute([$idCita]);
    }
    header('Location: ' . $volver);
    exit;
}

header('Location: /menu_principal.php');
exit;
