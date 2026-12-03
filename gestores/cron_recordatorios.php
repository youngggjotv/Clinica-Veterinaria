<?php
// Disparador automático de recordatorios, pensado para un servicio de "cron" externo
// (por ejemplo cron-job.org) que llame a esta URL cada hora:
//   https://SU-SITIO/gestores/cron_recordatorios.php?clave=SU_CLAVE&i=1
// La clave se define en db_config.php ($CRON_CLAVE). Sin clave configurada, el acceso queda cerrado.
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../correo.php';

header('Content-Type: text/plain; charset=UTF-8');

$clave = $_GET['clave'] ?? '';
if (empty($CRON_CLAVE) || !hash_equals((string)$CRON_CLAVE, (string)$clave)) {
    http_response_code(403);
    exit('Prohibido');
}

$resultado = procesarRecordatorios($pdo);
$enviados  = count(array_filter($resultado, fn($r) => $r['estado'] === 'Enviado'));
$fallidos  = count($resultado) - $enviados;
echo date('Y-m-d H:i:s') . " OK procesados=" . count($resultado) . " enviados=$enviados fallidos=$fallidos";
