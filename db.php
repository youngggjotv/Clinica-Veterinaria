<?php
// Conexión a MySQL. Las credenciales viven en db_config.php (NO se sube a Git).
date_default_timezone_set('America/Santiago');

$configPath = __DIR__ . '/db_config.php';
if (!file_exists($configPath)) {
    http_response_code(500);
    die('Falta db_config.php. Copie db.example.php como db_config.php y complete sus datos.');
}
require $configPath;

try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    // Crea las tablas si aún no existen
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS usuarios (
            id INT AUTO_INCREMENT PRIMARY KEY,
            usuario VARCHAR(120) UNIQUE NOT NULL,
            clave VARCHAR(255) NOT NULL,
            nombre VARCHAR(100) NOT NULL,
            rol VARCHAR(30) NOT NULL,
            id_tutor VARCHAR(40) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS tutores (
            id_tutor VARCHAR(40) PRIMARY KEY,
            nombre VARCHAR(120) NOT NULL,
            correo VARCHAR(120) NOT NULL UNIQUE,
            telefono VARCHAR(30) NOT NULL,
            consentimiento TINYINT(1) NOT NULL DEFAULT 0,
            fecha_registro DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS mascotas (
            id_mascota VARCHAR(40) PRIMARY KEY,
            id_tutor VARCHAR(40) NOT NULL,
            nombre VARCHAR(100) NOT NULL,
            especie VARCHAR(30) NOT NULL,
            FOREIGN KEY (id_tutor) REFERENCES tutores(id_tutor) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS servicios (
            id_servicio INT AUTO_INCREMENT PRIMARY KEY,
            nombre_servicio VARCHAR(80) UNIQUE NOT NULL,
            duracion_minutos INT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS citas (
            id_cita VARCHAR(40) PRIMARY KEY,
            id_mascota VARCHAR(40) NOT NULL,
            id_veterinario VARCHAR(10) NOT NULL,
            tipo VARCHAR(60) NOT NULL,
            fecha_hora_inicio VARCHAR(25) NOT NULL,
            fecha_hora_fin VARCHAR(25) NOT NULL,
            estado VARCHAR(30) NOT NULL DEFAULT 'Pendiente',
            FOREIGN KEY (id_mascota) REFERENCES mascotas(id_mascota) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS recordatorios (
            id_recordatorio INT AUTO_INCREMENT PRIMARY KEY,
            id_cita VARCHAR(40) NOT NULL,
            fecha_envio DATETIME NOT NULL,
            estado_envio VARCHAR(30) NOT NULL,
            enlace VARCHAR(255) NOT NULL,
            token VARCHAR(64) NOT NULL UNIQUE,
            FOREIGN KEY (id_cita) REFERENCES citas(id_cita) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");

    // Migración: vincular cada cuenta de tutor con su ficha (así el usuario ya no depende del correo)
    if (!$pdo->query("SHOW COLUMNS FROM usuarios LIKE 'id_tutor'")->fetch()) {
        $pdo->exec("ALTER TABLE usuarios ADD COLUMN id_tutor VARCHAR(40) NULL");
        // Cuentas antiguas: su usuario era el correo del tutor
        $pdo->exec("UPDATE usuarios u JOIN tutores t ON LOWER(t.correo) = LOWER(u.usuario)
                    SET u.id_tutor = t.id_tutor WHERE u.rol = 'cliente' AND u.id_tutor IS NULL");
    }

    // Cuentas de staff: solo si se definieron claves en db_config.php y la cuenta no existe
    $semillas = [
        ['admin',     $ADMIN_CLAVE_INICIAL     ?? null, 'Administración', 'admin'],
        ['recepcion', $RECEPCION_CLAVE_INICIAL ?? null, 'Recepcionista',  'recepcionista'],
    ];
    $existe = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE usuario = ?');
    $crear  = $pdo->prepare('INSERT INTO usuarios (usuario, clave, nombre, rol) VALUES (?, ?, ?, ?)');
    foreach ($semillas as [$u, $clave, $nombre, $rol]) {
        if ($clave === null || $clave === '') continue;
        $existe->execute([$u]);
        if ((int)$existe->fetchColumn() === 0) {
            $crear->execute([$u, password_hash($clave, PASSWORD_DEFAULT), $nombre, $rol]);
        }
    }

    // Servicios iniciales (Decisión D-01)
    if ((int)$pdo->query("SELECT COUNT(*) FROM servicios")->fetchColumn() === 0) {
        $stmtS = $pdo->prepare("INSERT INTO servicios (nombre_servicio, duracion_minutos) VALUES (?, ?)");
        $stmtS->execute(['Consulta general', 30]);
        $stmtS->execute(['Vacunación', 30]);
        $stmtS->execute(['Control', 20]);
        $stmtS->execute(['Cirugía menor', 60]);
    }
} catch (PDOException $e) {
    error_log('VetAgenda DB: ' . $e->getMessage());
    http_response_code(500);
    die('No se pudo conectar con la base de datos. Intente más tarde.');
}

$VETERINARIOS = [
    '1' => 'Jose Lagos',
    '2' => 'Maria Rodriguez',
];

// Veterinarios con cuenta propia: la lista vive en la tabla `veterinarios` (se administra en mantenedores/veterinarios.php)
require_once __DIR__ . '/veterinarios_lib.php';
try {
    asegurarEsquemaVeterinarios($pdo);
    $desdeBd = cargarVeterinarios($pdo);
    if ($desdeBd) {
        $VETERINARIOS = $desdeBd;
    }
} catch (Throwable $e) {
    error_log('VetAgenda veterinarios: ' . $e->getMessage()); // se mantiene la lista fija de arriba
}
