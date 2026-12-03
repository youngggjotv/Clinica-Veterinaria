<?php
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

function requerirLogin(array $rolesPermitidos = []): void {
    if (empty($_SESSION['usuario_id'])) {
        header('Location: /login.php');
        exit;
    }
    if (!empty($rolesPermitidos) && !in_array($_SESSION['rol'] ?? '', $rolesPermitidos, true)) {
        http_response_code(403);
        echo '<h2>Acceso denegado</h2><p>No tienes permisos para acceder a esta sección.</p><a href="/login.php">Volver</a>';
        exit;
    }
}

function usuarioActual(): array {
    return [
        'id'     => $_SESSION['usuario_id'] ?? null,
        'nombre' => $_SESSION['nombre'] ?? 'Invitado',
        'rol'    => $_SESSION['rol'] ?? '',
    ];
}

function esCliente(): bool {
    return ($_SESSION['rol'] ?? '') === 'cliente';
}

function esVeterinario(): bool {
    return ($_SESSION['rol'] ?? '') === 'veterinario';
}

// Página de inicio de cada rol. $prefijo permite usarla desde subcarpetas (p. ej. '../')
function urlPanelPorRol(string $rol, string $prefijo = ''): string {
    return $prefijo . match ($rol) {
        'cliente'      => 'menu_cliente.php',
        'admin'        => 'menu_admin.php',
        'veterinario'  => 'menu_veterinario.php',
        'recepcionista'=> 'menu_principal.php',
        default        => 'login.php',
    };
}

// ---- Protección CSRF para los formularios nuevos ----
function csrfToken(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfCampo(): string {
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrfToken()) . '">';
}

function csrfValido(): bool {
    $enviado = $_POST['csrf'] ?? '';
    return is_string($enviado) && $enviado !== '' && hash_equals($_SESSION['csrf'] ?? '', $enviado);
}

// Solo acepta rutas internas del sitio (evita open redirect)
function rutaInterna(string $url, string $porDefecto): string {
    if ($url !== '' && $url[0] === '/' && !str_starts_with($url, '//')
        && !str_contains($url, '\\') && !preg_match('/[\r\n]/', $url)) {
        return $url;
    }
    return $porDefecto;
}

// ¿La mascota pertenece al tutor que inició sesión?
function mascotaEsDelCliente(PDO $pdo, string $idMascota): bool {
    $correo = strtolower($_SESSION['correo'] ?? '');
    if ($correo === '') return false;
    $st = $pdo->prepare('SELECT COUNT(*) FROM mascotas m JOIN tutores t ON m.id_tutor = t.id_tutor
                         WHERE m.id_mascota = ? AND LOWER(t.correo) = ?');
    $st->execute([$idMascota, $correo]);
    return (int)$st->fetchColumn() > 0;
}

// ¿La cita pertenece al tutor que inició sesión?
function citaEsDelCliente(PDO $pdo, string $idCita): bool {
    $correo = strtolower($_SESSION['correo'] ?? '');
    if ($correo === '') return false;
    $st = $pdo->prepare('SELECT COUNT(*) FROM citas c JOIN mascotas m ON c.id_mascota = m.id_mascota
                         JOIN tutores t ON m.id_tutor = t.id_tutor
                         WHERE c.id_cita = ? AND LOWER(t.correo) = ?');
    $st->execute([$idCita, $correo]);
    return (int)$st->fetchColumn() > 0;
}
