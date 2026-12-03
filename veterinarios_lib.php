<?php
// Soporte para veterinarios: tabla, columnas de observaciones clínicas y cuentas de acceso.
// Es idempotente: se puede incluir en cualquier página después de db.php.
require_once __DIR__ . '/auth.php';

/**
 * Crea (si faltan) la tabla `veterinarios` y las columnas de observaciones en `citas`.
 * También crea las cuentas iniciales si db_config.php define $VET1_CLAVE_INICIAL / $VET2_CLAVE_INICIAL.
 */
function asegurarEsquemaVeterinarios(PDO $pdo): void {
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;

    $estado = $pdo->query("
        SELECT
          (SELECT COUNT(*) FROM information_schema.TABLES  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'veterinarios') AS tabla,
          (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'citas' AND COLUMN_NAME = 'observaciones') AS columna
    ")->fetch();

    if ((int)$estado['tabla'] === 0) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS veterinarios (
                id_veterinario VARCHAR(10) PRIMARY KEY,
                nombre VARCHAR(100) NOT NULL,
                especialidad VARCHAR(120) NULL,
                id_usuario INT NULL UNIQUE,
                FOREIGN KEY (id_usuario) REFERENCES usuarios(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    if ((int)$estado['columna'] === 0) {
        $pdo->exec("ALTER TABLE citas ADD COLUMN observaciones TEXT NULL, ADD COLUMN observaciones_fecha DATETIME NULL");
    }

    // Los dos veterinarios que ya existían en el sistema (las citas antiguas usan los ids '1' y '2')
    if ((int)$pdo->query('SELECT COUNT(*) FROM veterinarios')->fetchColumn() === 0) {
        $ins = $pdo->prepare('INSERT INTO veterinarios (id_veterinario, nombre) VALUES (?, ?)');
        $ins->execute(['1', 'Jose Lagos']);
        $ins->execute(['2', 'Maria Rodriguez']);
    }

    // Cuentas iniciales opcionales (las claves viven en db_config.php, nunca en el repositorio)
    global $VET1_CLAVE_INICIAL, $VET2_CLAVE_INICIAL;
    $semillas = [
        ['1', 'jose.lagos',      $VET1_CLAVE_INICIAL ?? null],
        ['2', 'maria.rodriguez', $VET2_CLAVE_INICIAL ?? null],
    ];
    foreach ($semillas as [$idVet, $usuario, $clave]) {
        if ($clave === null || $clave === '') continue;
        $v = $pdo->prepare('SELECT nombre, id_usuario FROM veterinarios WHERE id_veterinario = ?');
        $v->execute([$idVet]);
        $vet = $v->fetch();
        if (!$vet || $vet['id_usuario'] !== null) continue;
        $e = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE usuario = ?');
        $e->execute([$usuario]);
        if ((int)$e->fetchColumn() > 0) continue;

        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO usuarios (usuario, clave, nombre, rol) VALUES (?, ?, ?, ?)')
            ->execute([$usuario, password_hash($clave, PASSWORD_DEFAULT), $vet['nombre'], 'veterinario']);
        $idUsuario = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE veterinarios SET id_usuario = ? WHERE id_veterinario = ?')->execute([$idUsuario, $idVet]);
        $pdo->commit();
    }
}

/** [id_veterinario => nombre] de todos los veterinarios. */
function cargarVeterinarios(PDO $pdo): array {
    $mapa = [];
    foreach ($pdo->query('SELECT id_veterinario, nombre FROM veterinarios ORDER BY CAST(id_veterinario AS UNSIGNED)') as $f) {
        $mapa[(string)$f['id_veterinario']] = $f['nombre'];
    }
    return $mapa;
}

/** Ficha del veterinario asociada a una cuenta de usuario, o null. */
function veterinarioDeUsuario(PDO $pdo, int $idUsuario): ?array {
    $st = $pdo->prepare('SELECT * FROM veterinarios WHERE id_usuario = ?');
    $st->execute([$idUsuario]);
    return $st->fetch() ?: null;
}

/** Exige sesión de veterinario con ficha vinculada. Devuelve la ficha. */
function requerirVeterinario(PDO $pdo): array {
    requerirLogin(['veterinario']);
    asegurarEsquemaVeterinarios($pdo);
    $vet = veterinarioDeUsuario($pdo, (int)$_SESSION['usuario_id']);
    if (!$vet) {
        http_response_code(403);
        echo '<h2>Cuenta sin ficha de veterinario</h2><p>Tu usuario no está asociado a un veterinario. Pide a administración que lo vincule.</p><a href="/logout.php">Salir</a>';
        exit;
    }
    return $vet;
}

/** Fecha y hora actual en el formato en que se guardan las citas (YYYY-MM-DDTHH:MM). */
function ahoraCita(): string {
    return date('Y-m-d\TH:i');
}

/** Estados en los que la cita ya no admite cambios de agenda. */
const ESTADOS_CERRADOS = ['Cancelada', 'Atendida', 'No asistió'];

/** Clase CSS del distintivo de estado de una cita. */
function claseEstado(string $estado): string {
    return match (mb_strtolower($estado)) {
        'confirmada', 'atendida' => 'estado-confirmada',
        'cancelada'              => 'estado-cancelada',
        'no asistió'             => 'estado-noasistio',
        default                  => 'estado-pendiente',
    };
}
