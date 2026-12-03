<?php
session_start();
$rolSesion = $_SESSION['rol'] ?? '';
$volver = empty($_SESSION['usuario_id']) ? 'login.php' : ($rolSesion === 'cliente' ? 'menu_cliente.php' : ($rolSesion === 'admin' ? 'menu_admin.php' : 'menu_principal.php'));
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
        <p style="color:#475569;margin-bottom:1.5rem;">En cumplimiento de la <strong>Ley N° 21.719</strong> sobre protección de datos personales de Chile, VetAgenda resguarda la información personal de tutores y pacientes.</p>

        <h3>1. Responsable del tratamiento</h3>
        <p>Clínica Veterinaria <em>VETAGENDA</em>, RUT <em>76.543.210-3</em>, domicilio <em>Av. San Miguel 3450, Talca, Región del Maule, Chile</em>. Contacto en materia de datos: <em>privacidad@vetagenda.cl</em>.</p>

        <h3>2. Datos que tratamos y finalidad</h3>
        <p>Nombre, correo electrónico, teléfono y datos de las mascotas (nombre y especie). Se usan exclusivamente para agendar citas, enviar recordatorios de citas y mantener el historial veterinario.</p>

        <h3>3. Base de licitud: consentimiento</h3>
        <p>Todo registro requiere autorización explícita del tutor. Sin consentimiento el sistema no almacena los datos. Puede retirarlo en cualquier momento.</p>

        <h3>4. Plazo de conservación</h3>
        <p>Conservamos sus datos mientras mantenga una relación con la clínica o hasta que solicite su supresión, salvo obligación legal de conservarlos.</p>

        <h3>5. Destinatarios y alojamiento</h3>
        <p>Los datos se almacenan en el servicio de hosting y base de datos contratado por la clínica (<em>Hostinger (Estados Unidos)</em>). No se venden ni se ceden a terceros con fines comerciales.</p>

        <h3>6. Sus derechos</h3>
        <p>Puede solicitar acceso, rectificación, supresión, oposición, bloqueo y portabilidad de sus datos, escribiendo a <em>privacidad@vetagenda.cl</em> o en recepción. Si considera que sus derechos no fueron respetados, puede reclamar ante la Agencia de Protección de Datos Personales.</p>

        <h3>7. Seguridad</h3>
        <p>Las contraseñas se almacenan cifradas y el acceso a la información está limitado según el rol de cada usuario.</p>
    </main>
</body>
</html>
