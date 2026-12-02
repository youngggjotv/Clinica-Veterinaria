<?php
session_start();
$volver = isset($_SESSION['usuario_id']) ? 'menu_principal.php' : 'login.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Políticas de Privacidad - VetAgenda</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="topbar" style="background:linear-gradient(90deg,#0284c7,#0ea5e9);color:#fff;padding:1rem 2rem;display:flex;justify-content:space-between;align-items:center;">
        <div style="display:flex;align-items:center;gap:12px;">
            <img src="assets/logo.png" alt="Logo VetAgenda" style="width:42px;height:42px;border-radius:50%;background:#fff;object-fit:cover;">
            <div>
                <strong style="font-size:1.15rem;">VetAgenda</strong><br>
                <small>Cumplimiento Ley N° 21.719</small>
            </div>
        </div>
        <a href="<?= htmlspecialchars($volver) ?>" style="color:#fff;text-decoration:none;background:rgba(255,255,255,0.2);padding:0.5rem 1rem;border-radius:8px;font-weight:600;">← Volver</a>
    </header>
    <main style="max-width:860px;margin:2rem auto;padding:2rem;background:#fff;border-radius:16px;box-shadow:0 4px 16px rgba(0,0,0,0.06);">
        <h1 style="color:#0f172a;margin-bottom:0.5rem;">Políticas de Privacidad y Protección de Datos</h1>
        <p style="color:#475569;margin-bottom:1.5rem;">En cumplimiento con la <strong>Ley N° 21.719</strong> (Chile), VetAgenda resguarda la información personal de tutores y pacientes.</p>
        <h3>1. Finalidad del Tratamiento</h3>
        <p>Los datos solicitados (nombre, correo único, teléfono de 8 a 15 dígitos y datos de mascotas) se utilizan exclusivamente para agendamiento clínico, envío de recordatorios de citas e historial médico veterinario[cite: 11, 13].</p>
        <h3>2. Consentimiento Informado</h3>
        <p>Todo registro requiere autorización explícita del tutor[cite: 11, 13]. Sin consentimiento activo el sistema bloquea el almacenamiento de datos.</p>
        <h3>3. Derechos ARCO (Acceso, Rectificación, Cancelación y Oposición)</h3>
        <p>El tutor puede solicitar la actualización o supresión definitiva de sus registros en recepción o desde su portal de cliente (RNF-01 / KAN-26)[cite: 13, 14].</p>
    </main>
</body>
</html>
